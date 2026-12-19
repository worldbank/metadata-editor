<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Indicator data notes (table indicator_notes): validation, period parsing, matching, note types and the notes CSV.
 *
 * A note is attached in one of three ways:
 * - data:    dims = null. Cells reference the note by note_idno in a footnote column of the data.
 * - dataset: dims = {} and no time range. Applies to all data.
 * - scoped:  dims = { COLUMN: [codes] } and/or a time range. Applies to every row that matches:
 *            all listed columns match (any listed code), a column that is not listed matches all
 *            values, and the row's period overlaps the time range (either end may be open).
 *
 * Several notes can match a row; all of them apply.
 */
class Indicator_notes_service {

	const KIND_DATA = 'data';
	const KIND_DATASET = 'dataset';
	const KIND_SCOPED = 'scoped';

	const SOURCE_MANUAL = 'manual';
	const SOURCE_DATA_IMPORT = 'data_import';

	/** Codelist with note type codes and labels (optional). */
	const TYPE_CODELIST_NAME = 'CL_NOTE_TYPE';
	const TYPE_DEFAULT = 'GENERAL';

	const MAX_TYPE_LENGTH = 50;
	const MAX_IDNO_LENGTH = 50;
	const MAX_NOTE_LENGTH = 5000;
	const MAX_PERIOD_LENGTH = 30;

	/** Separates several codes in one notes-CSV cell. */
	const CODE_SEPARATOR = ';';

	/** Cap on code combinations per note (product of the list sizes), to keep matching cheap. */
	const MAX_COMBINATIONS = 5000;

	/** DSD column types a note may be scoped by (observation key, without time). */
	public static $key_column_types = array('geography', 'dimension', 'measure', 'periodicity');

	/** Seed for CL_NOTE_TYPE: code => [label, description]. */
	public static $default_types = array(
		'GENERAL' => array('General', 'General explanation'),
		'ANOMALY' => array('Anomaly', 'Unusual value, outlier or unexpected change'),
		'METHODOLOGY' => array('Methodology', 'Calculation or estimation method'),
		'METHODOLOGY_CHANGE' => array('Methodology change', 'Change in statistical methods'),
		'BREAK_IN_SERIES' => array('Break in series', 'Discontinuity affecting comparisons over time'),
		'DEFINITION' => array('Definition', 'Clarification of the statistical concept'),
		'COVERAGE' => array('Coverage', 'Geographic, population or sectoral coverage'),
		'LIMITATION' => array('Limitation', 'Known limitation of the data'),
		'QUALITY' => array('Quality', 'Reliability or accuracy concern'),
		'COMPARABILITY' => array('Comparability', 'Comparability across periods or countries'),
		'REVISION' => array('Revision', 'Change to previously published values'),
		'SOURCE' => array('Source', 'Information about the data source'),
		'MISSING_DATA' => array('Missing data', 'Explanation for unavailable data'),
		'CONFIDENTIALITY' => array('Confidentiality', 'Explanation of suppressed values'),
		'OTHER' => array('Other', 'Other explanation'),
	);

	/** @var CI_Controller */
	protected $ci;

	/** @var array|null code => label (per request) */
	protected $type_labels = null;

	public function __construct()
	{
		$this->ci =& get_instance();
	}

	/* ------------------------------------------------------------------ */
	/* Normalization                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Type code: trimmed, upper case, spaces and hyphens as '_', only A-Z 0-9 _. Empty => null.
	 *
	 * @param mixed $value
	 * @return string|null
	 */
	public static function normalize_type($value)
	{
		if ($value === null) {
			return null;
		}
		$t = strtoupper(trim((string) $value));
		$t = preg_replace('/[\s\-]+/', '_', $t);
		$t = preg_replace('/[^A-Z0-9_]/', '', $t);
		$t = trim(preg_replace('/_+/', '_', $t), '_');
		if ($t === '') {
			return null;
		}
		return substr($t, 0, self::MAX_TYPE_LENGTH);
	}

	/**
	 * Dims from an array, object or JSON string. Values become lists of unique trimmed codes; columns
	 * with no codes are dropped. null stays null (note attached through the data).
	 *
	 * @param mixed $value
	 * @param array $errors appended
	 * @return array|null column => string[]
	 */
	public static function normalize_dims($value, array &$errors = array())
	{
		if ($value === null) {
			return null;
		}
		if (is_string($value)) {
			$value = trim($value);
			if ($value === '') {
				return array();
			}
			$decoded = json_decode($value, true);
			if (!is_array($decoded)) {
				$errors[] = 'Scope must be a JSON object of column => codes.';
				return array();
			}
			$value = $decoded;
		}
		if (is_object($value)) {
			$value = json_decode(json_encode($value), true);
		}
		if (!is_array($value)) {
			$errors[] = 'Scope must be an object of column => codes.';
			return array();
		}

		$out = array();
		foreach ($value as $col => $codes) {
			$col = trim((string) $col);
			if ($col === '' || is_int($col)) {
				$errors[] = 'Scope has a value without a column name.';
				continue;
			}
			if (!is_array($codes)) {
				$codes = explode(self::CODE_SEPARATOR, (string) $codes);
			}
			$list = array();
			foreach ($codes as $code) {
				if (is_array($code)) {
					continue;
				}
				$code = trim((string) $code);
				if ($code !== '' && !in_array($code, $list, true)) {
					$list[] = $code;
				}
			}
			if (!empty($list)) {
				$out[$col] = $list;
			}
		}
		return $out;
	}

	/**
	 * First and last day of a period: YYYY, YYYY-S1, YYYY-Q1, YYYY-MM, YYYY-W01, YYYY-MM-DD, a date-time
	 * (date part used) or a year range (YYYY/YYYY). Anything else is not a period (null).
	 *
	 * @param mixed $period
	 * @return array|null { start: 'Y-m-d', end: 'Y-m-d' }
	 */
	public static function parse_period($period)
	{
		$p = strtoupper(trim((string) $period));
		if ($p === '') {
			return null;
		}
		$m = array();
		if (preg_match('/^(\d{4})$/', $p, $m)) {
			return self::period_range((int) $m[1], 1, (int) $m[1], 12);
		}
		if (preg_match('/^(\d{4})-?S([12])$/', $p, $m)) {
			$first = ((int) $m[2] - 1) * 6 + 1;
			return self::period_range((int) $m[1], $first, (int) $m[1], $first + 5);
		}
		if (preg_match('/^(\d{4})-?Q([1-4])$/', $p, $m)) {
			$first = ((int) $m[2] - 1) * 3 + 1;
			return self::period_range((int) $m[1], $first, (int) $m[1], $first + 2);
		}
		if (preg_match('/^(\d{4})-?W(\d{1,2})$/', $p, $m)) {
			$week = (int) $m[2];
			if ($week < 1 || $week > 53) {
				return null;
			}
			$d = new DateTime();
			$d->setISODate((int) $m[1], $week, 1);
			if ((int) $d->format('o') !== (int) $m[1] || (int) $d->format('W') !== $week) {
				return null; // e.g. week 53 in a year with 52 ISO weeks
			}
			$start = $d->format('Y-m-d');
			$d->modify('+6 days');
			return array('start' => $start, 'end' => $d->format('Y-m-d'));
		}
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $p, $m)) {
			if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
				return null;
			}
			$day = $m[1] . '-' . $m[2] . '-' . $m[3];
			return array('start' => $day, 'end' => $day);
		}
		if (preg_match('/^(\d{4})-?M?(\d{2})$/', $p, $m)) {
			$month = (int) $m[2];
			if ($month < 1 || $month > 12) {
				return null;
			}
			return self::period_range((int) $m[1], $month, (int) $m[1], $month);
		}
		if (preg_match('/^(\d{4})\s*[\/-]\s*(\d{4})$/', $p, $m) && (int) $m[1] <= (int) $m[2]) {
			return self::period_range((int) $m[1], 1, (int) $m[2], 12); // year range, e.g. 2019/2020
		}
		return null;
	}

	protected static function period_range($y1, $m1, $y2, $m2)
	{
		$last = (int) date('t', mktime(0, 0, 0, $m2, 1, $y2));
		return array(
			'start' => sprintf('%04d-%02d-01', $y1, $m1),
			'end' => sprintf('%04d-%02d-%02d', $y2, $m2, $last),
		);
	}

	/**
	 * Kind of a note row: data (dims null), dataset (no dims, no time), scoped.
	 *
	 * @param array $note row with decoded dims
	 * @return string
	 */
	public static function kind_of(array $note)
	{
		if (!array_key_exists('dims', $note) || $note['dims'] === null) {
			return self::KIND_DATA;
		}
		$has_time = (isset($note['time_from']) && trim((string) $note['time_from']) !== '')
			|| (isset($note['time_to']) && trim((string) $note['time_to']) !== '');
		if (empty($note['dims']) && !$has_time) {
			return self::KIND_DATASET;
		}
		return self::KIND_SCOPED;
	}

	/**
	 * Validate and normalize a note for saving.
	 *
	 * @param array $input { note, type?, note_idno?, dims? (null = attached through the data), time_from?, time_to?, sort_order? }
	 * @param array $columns key columns: upper name => [ name, label, codes: code => label ] (from key_columns())
	 * @param array $errors   appended (note is not valid when not empty)
	 * @param array $warnings appended
	 * @return array row fields: note, type, note_idno, dims (array|null), time_from, time_to, time_start, time_end
	 */
	public static function normalize_note(array $input, array $columns, array &$errors, array &$warnings)
	{
		$row = array();

		$row['note'] = isset($input['note']) ? trim((string) $input['note']) : '';
		if ($row['note'] === '') {
			$errors[] = 'Note text is required.';
		} elseif (mb_strlen($row['note']) > self::MAX_NOTE_LENGTH) {
			$errors[] = 'Note text is longer than ' . self::MAX_NOTE_LENGTH . ' characters.';
		}

		$row['type'] = self::normalize_type(isset($input['type']) ? $input['type'] : null);

		$dims = array_key_exists('dims', $input) ? self::normalize_dims($input['dims'], $errors) : array();
		$idno = isset($input['note_idno']) ? trim((string) $input['note_idno']) : '';

		if ($dims === null) {
			if ($idno === '') {
				$errors[] = 'A note attached through the data needs a note ID (the value used in the footnote column).';
			} elseif (strlen($idno) > self::MAX_IDNO_LENGTH) {
				$errors[] = 'Note ID is longer than ' . self::MAX_IDNO_LENGTH . ' characters.';
			} elseif (strpos($idno, ';') !== false) {
				$errors[] = "Note ID '{$idno}' must not contain ';'.";
			}
			$row['note_idno'] = $idno !== '' ? $idno : null;
			$row['dims'] = null;
			$row['time_from'] = null;
			$row['time_to'] = null;
			$row['time_start'] = null;
			$row['time_end'] = null;
			return $row;
		}

		// Scoped and dataset notes are matched, not referenced from the data: no note ID.
		$row['note_idno'] = null;

		$clean = array();
		$combinations = 1;
		foreach ($dims as $col => $codes) {
			$key = strtoupper($col);
			if (!isset($columns[$key])) {
				$errors[] = "'{$col}' is not a dimension of this indicator's data structure.";
				continue;
			}
			$info = $columns[$key];
			if (!empty($info['codes'])) {
				$unknown = array();
				foreach ($codes as $code) {
					if (!isset($info['codes'][$code])) {
						$unknown[] = $code;
					}
				}
				if (!empty($unknown)) {
					$warnings[] = "Code(s) not in the codelist of {$info['name']}: " . implode(', ', $unknown) . '.';
				}
			}
			$clean[$info['name']] = $codes;
			$combinations *= count($codes);
		}
		if ($combinations > self::MAX_COMBINATIONS) {
			$errors[] = 'The scope has ' . $combinations . ' code combinations (maximum ' . self::MAX_COMBINATIONS
				. '). Leave out a dimension the note applies to entirely.';
		}
		$row['dims'] = $clean;

		foreach (array('time_from', 'time_to') as $f) {
			$v = isset($input[$f]) ? trim((string) $input[$f]) : '';
			if (strlen($v) > self::MAX_PERIOD_LENGTH) {
				$errors[] = "Period '{$v}' is too long.";
				$v = '';
			}
			$row[$f] = $v !== '' ? $v : null;
		}
		$row['time_start'] = null;
		$row['time_end'] = null;
		if ($row['time_from'] !== null) {
			$r = self::parse_period($row['time_from']);
			if ($r === null) {
				$errors[] = "'{$row['time_from']}' is not a recognized period (e.g. 2020, 2020-Q3, 2020-05).";
			} else {
				$row['time_start'] = $r['start'];
			}
		}
		if ($row['time_to'] !== null) {
			$r = self::parse_period($row['time_to']);
			if ($r === null) {
				$errors[] = "'{$row['time_to']}' is not a recognized period (e.g. 2020, 2020-Q3, 2020-05).";
			} else {
				$row['time_end'] = $r['end'];
			}
		}
		if ($row['time_start'] !== null && $row['time_end'] !== null && $row['time_start'] > $row['time_end']) {
			$errors[] = 'The time range ends before it starts.';
		}

		return $row;
	}

	/* ------------------------------------------------------------------ */
	/* Matching                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Index scoped notes by the set of columns they use, then by code combination.
	 *
	 * @param array $notes rows (decoded dims); data and dataset notes are skipped
	 * @return array matcher
	 */
	public static function build_matcher(array $notes)
	{
		$groups = array();
		foreach ($notes as $n) {
			if (self::kind_of($n) !== self::KIND_SCOPED) {
				continue;
			}
			$dims = array();
			foreach ($n['dims'] as $col => $codes) {
				$dims[strtoupper($col)] = array_values($codes);
			}
			ksort($dims);
			$cols = array_keys($dims);
			$sig = implode("\x1f", $cols);
			if (!isset($groups[$sig])) {
				$groups[$sig] = array('columns' => $cols, 'keys' => array());
			}
			$entry = array(
				'id' => (int) $n['id'],
				'start' => isset($n['time_start']) && $n['time_start'] !== '' ? (string) $n['time_start'] : null,
				'end' => isset($n['time_end']) && $n['time_end'] !== '' ? (string) $n['time_end'] : null,
			);
			foreach (self::combinations(array_values($dims)) as $combo) {
				$groups[$sig]['keys'][json_encode($combo)][] = $entry;
			}
		}
		return array_values($groups);
	}

	/** Cartesian product of code lists: [[a,b],[c]] => [[a,c],[b,c]]. */
	protected static function combinations(array $lists)
	{
		$out = array(array());
		foreach ($lists as $list) {
			$next = array();
			foreach ($out as $prefix) {
				foreach ($list as $code) {
					$next[] = array_merge($prefix, array((string) $code));
				}
			}
			$out = $next;
		}
		return $out;
	}

	/**
	 * Scoped note IDs matching one row.
	 *
	 * @param array       $matcher build_matcher()
	 * @param array       $dims    upper column name => code
	 * @param array|null  $range   parse_period() of the row's period
	 * @return int[]
	 */
	public static function match_row(array $matcher, array $dims, $range)
	{
		$ids = array();
		foreach ($matcher as $group) {
			$combo = array();
			foreach ($group['columns'] as $col) {
				if (!isset($dims[$col]) || $dims[$col] === '') {
					continue 2;
				}
				$combo[] = (string) $dims[$col];
			}
			$key = json_encode($combo);
			if (!isset($group['keys'][$key])) {
				continue;
			}
			foreach ($group['keys'][$key] as $entry) {
				if ($entry['start'] !== null || $entry['end'] !== null) {
					if ($range === null) {
						continue;
					}
					if ($entry['end'] !== null && $range['start'] > $entry['end']) {
						continue;
					}
					if ($entry['start'] !== null && $range['end'] < $entry['start']) {
						continue;
					}
				}
				if (!in_array($entry['id'], $ids, true)) {
					$ids[] = $entry['id'];
				}
			}
		}
		sort($ids);
		return $ids;
	}

	/* ------------------------------------------------------------------ */
	/* Display                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Readable scope, e.g. "Country: India, Pakistan; 2015–2020".
	 *
	 * @param array $note
	 * @param array $columns key_columns() (labels of columns and codes); optional
	 * @return string
	 */
	public static function describe_scope(array $note, array $columns = array())
	{
		$kind = self::kind_of($note);
		if ($kind === self::KIND_DATA) {
			return 'Cells with note ID ' . (isset($note['note_idno']) ? $note['note_idno'] : '');
		}
		if ($kind === self::KIND_DATASET) {
			return 'All data';
		}
		$parts = array();
		foreach ($note['dims'] as $col => $codes) {
			$info = isset($columns[strtoupper($col)]) ? $columns[strtoupper($col)] : null;
			$label = $info && !empty($info['label']) ? $info['label'] : $col;
			$names = array();
			foreach ($codes as $code) {
				$names[] = $info && !empty($info['codes'][$code]) && $info['codes'][$code] !== $code
					? $info['codes'][$code] . ' (' . $code . ')'
					: $code;
			}
			$parts[] = $label . ': ' . implode(', ', $names);
		}
		$from = isset($note['time_from']) ? trim((string) $note['time_from']) : '';
		$to = isset($note['time_to']) ? trim((string) $note['time_to']) : '';
		if ($from !== '' && $to !== '') {
			$parts[] = $from === $to ? $from : $from . '–' . $to;
		} elseif ($from !== '') {
			$parts[] = 'from ' . $from;
		} elseif ($to !== '') {
			$parts[] = 'up to ' . $to;
		}
		return implode('; ', $parts);
	}

	/* ------------------------------------------------------------------ */
	/* Note types                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Type labels from the CL_NOTE_TYPE codelist (latest active version, NADA agency first).
	 * Empty when the codelist is missing; never throws.
	 *
	 * @param string $language
	 * @return array code => label
	 */
	public function get_type_labels($language = 'en')
	{
		if ($this->type_labels !== null) {
			return $this->type_labels;
		}
		$this->type_labels = array();
		try {
			if (!$this->ci->db->table_exists('codelists')) {
				return $this->type_labels;
			}
			$row = $this->ci->db->select('id')
				->where('name', self::TYPE_CODELIST_NAME)
				->where_in('status', array('active', 'locked'))
				->order_by("agency = 'NADA'", 'DESC', false)
				->order_by('version_seq', 'DESC')
				->limit(1)
				->get('codelists')->row_array();
			if (!$row) {
				return $this->type_labels;
			}
			$this->ci->load->model('Codelists_model');
			foreach ($this->ci->Codelists_model->get_codes((int) $row['id']) as $item) {
				$code = self::normalize_type(isset($item['code']) ? $item['code'] : '');
				if ($code === null) {
					continue;
				}
				$label = '';
				$first = '';
				foreach ((isset($item['labels']) ? $item['labels'] : array()) as $l) {
					if ($first === '' && !empty($l['label'])) {
						$first = (string) $l['label'];
					}
					if (isset($l['language']) && $l['language'] === $language && !empty($l['label'])) {
						$label = (string) $l['label'];
					}
				}
				$this->type_labels[$code] = $label !== '' ? $label : ($first !== '' ? $first : $code);
			}
		} catch (Throwable $e) {
			log_message('error', 'Indicator_notes_service: could not read ' . self::TYPE_CODELIST_NAME . ': ' . $e->getMessage());
		}
		return $this->type_labels;
	}

	/**
	 * Label of a type code: codelist label, or the code itself. Empty type => GENERAL.
	 *
	 * @param string|null $type
	 * @return string
	 */
	public function type_label($type)
	{
		$code = self::normalize_type($type);
		if ($code === null) {
			$code = self::TYPE_DEFAULT;
		}
		$labels = $this->get_type_labels();
		if (isset($labels[$code])) {
			return $labels[$code];
		}
		if ($code === self::TYPE_DEFAULT) {
			return 'General';
		}
		return $code;
	}

	/**
	 * Note row for API output: decoded fields plus kind, scope label, type label and whether the type is in the codelist.
	 *
	 * @param array $note
	 * @param array $columns key_columns()
	 * @return array
	 */
	public function present(array $note, array $columns = array())
	{
		$labels = $this->get_type_labels();
		$type = self::normalize_type(isset($note['type']) ? $note['type'] : null);
		$out = array(
			'id' => (int) $note['id'],
			'note_idno' => isset($note['note_idno']) ? $note['note_idno'] : null,
			'type' => $type,
			'type_label' => $this->type_label($type),
			'type_in_codelist' => $type === null || empty($labels) || isset($labels[$type]),
			'note' => (string) $note['note'],
			'dims' => $note['dims'],
			'time_from' => isset($note['time_from']) ? $note['time_from'] : null,
			'time_to' => isset($note['time_to']) ? $note['time_to'] : null,
			'source' => isset($note['source']) ? $note['source'] : self::SOURCE_MANUAL,
			'sort_order' => isset($note['sort_order']) ? (int) $note['sort_order'] : 0,
			'kind' => self::kind_of($note),
			'scope' => self::describe_scope($note, $columns),
			'changed' => isset($note['changed']) ? $note['changed'] : null,
		);
		if (is_array($out['dims']) && empty($out['dims'])) {
			$out['dims'] = new stdClass();
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Key columns of the indicator's data structure                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Columns a note can be scoped by, with codelist labels.
	 *
	 * @param int $sid
	 * @param bool $with_codes include codes from the resolved codelists
	 * @return array upper name => { name, label, column_type, codes: code => label }
	 */
	public function key_columns($sid, $with_codes = true)
	{
		$this->ci->load->model('Indicator_dsd_model');
		$columns = $this->ci->Indicator_dsd_model->select_all($sid, false);
		$out = array();
		foreach ($columns as $col) {
			$type = isset($col['column_type']) ? (string) $col['column_type'] : '';
			if (!in_array($type, self::$key_column_types, true) || empty($col['name'])) {
				continue;
			}
			$codes = array();
			if ($with_codes) {
				foreach ($this->ci->Indicator_dsd_model->resolve_column_code_list_items_for_ui($sid, $col) as $item) {
					$code = isset($item['code']) ? trim((string) $item['code']) : '';
					if ($code !== '') {
						$codes[$code] = isset($item['label']) && trim((string) $item['label']) !== '' ? trim((string) $item['label']) : $code;
					}
				}
			}
			$out[strtoupper((string) $col['name'])] = array(
				'name' => (string) $col['name'],
				'label' => !empty($col['label']) ? (string) $col['label'] : (string) $col['name'],
				'column_type' => $type,
				'codes' => $codes,
			);
		}
		return $out;
	}

	/**
	 * Frequency of a period as written (see parse_period()), or null when it is not a period.
	 *
	 * @param string $period
	 * @return string|null annual, semester, quarterly, monthly, weekly, daily or multi-year
	 */
	public static function period_frequency($period)
	{
		$p = strtoupper(trim((string) $period));
		if (self::parse_period($p) === null) {
			return null;
		}
		if (preg_match('/^\d{4}$/', $p)) {
			return 'annual';
		}
		if (preg_match('/^\d{4}-?S[12]$/', $p)) {
			return 'semester';
		}
		if (preg_match('/^\d{4}-?Q[1-4]$/', $p)) {
			return 'quarterly';
		}
		if (preg_match('/^\d{4}-?W\d{1,2}$/', $p)) {
			return 'weekly';
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $p)) {
			return 'daily';
		}
		if (preg_match('/^\d{4}-?M?\d{2}$/', $p)) {
			return 'monthly';
		}
		return 'multi-year';
	}

	/**
	 * First and last period in the data, for the period fields of the notes form.
	 *
	 * @param array $periods distinct period values
	 * @return array|null { from, to, frequencies[] } or null when no value is a period
	 */
	public static function time_range_of(array $periods)
	{
		$first = null;
		$last = null;
		$frequencies = array();
		foreach ($periods as $period) {
			$period = trim((string) $period);
			$range = self::parse_period($period);
			if ($range === null) {
				continue;
			}
			if ($first === null || $range['start'] < $first['start']) {
				$first = array('period' => $period, 'start' => $range['start']);
			}
			if ($last === null || $range['end'] > $last['end']) {
				$last = array('period' => $period, 'end' => $range['end']);
			}
			$frequencies[self::period_frequency($period)] = true;
		}
		if ($first === null) {
			return null;
		}
		return array('from' => $first['period'], 'to' => $last['period'], 'frequencies' => array_keys($frequencies));
	}

	/**
	 * Time range of the indicator's data (one distinct-values read of the time column).
	 * Null when there is no time column, no data, the data cannot be read, or it has too many periods.
	 *
	 * @param int $sid
	 * @return array|null time_range_of()
	 */
	public function data_time_range($sid)
	{
		$time_col = $this->time_column_name($sid);
		if ($time_col === null) {
			return null;
		}
		try {
			$this->ci->load->library('indicator_duckdb_service');
			$phys = $this->ci->Indicator_dsd_model->normalize_duckdb_staging_column_names(array($time_col));
			$res = $this->ci->indicator_duckdb_service->timeseries_distinct_pairs($sid, $phys[0], null, self::PREVIEW_MAX_PERIODS);
		} catch (Throwable $e) {
			return null;
		}
		if (!is_array($res) || !empty($res['error']) || !empty($res['truncated'])) {
			return null;
		}
		$periods = array();
		foreach ((isset($res['items']) ? $res['items'] : array()) as $item) {
			$periods[] = isset($item['code']) ? (string) $item['code'] : '';
		}
		return self::time_range_of($periods);
	}

	/**
	 * Time column name of the data structure (for CSV headers and labels), or null.
	 *
	 * @param int $sid
	 * @return string|null
	 */
	public function time_column_name($sid)
	{
		$this->ci->load->model('Indicator_dsd_model');
		foreach ($this->ci->Indicator_dsd_model->select_all($sid, false) as $col) {
			if (isset($col['column_type']) && $col['column_type'] === 'time_period' && !empty($col['name'])) {
				return (string) $col['name'];
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ */
	/* Saving                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Validate and save one note (create when $id is null).
	 *
	 * @param int        $sid
	 * @param array      $input see normalize_note()
	 * @param int|null   $id
	 * @param int|null   $user_id
	 * @param array|null $columns key_columns(); loaded when null
	 * @return array { id|null, errors[], warnings[] }
	 */
	public function save($sid, array $input, $id = null, $user_id = null, $columns = null)
	{
		$this->ci->load->model('Indicator_notes_model');
		if ($columns === null) {
			$columns = $this->key_columns($sid);
		}
		$errors = array();
		$warnings = array();
		$fields = self::normalize_note($input, $columns, $errors, $warnings);
		if (isset($input['sort_order']) && is_numeric($input['sort_order'])) {
			$fields['sort_order'] = (int) $input['sort_order'];
		}

		$existing = null;
		if ($id !== null) {
			$existing = $this->ci->Indicator_notes_model->get($sid, $id);
			if (!$existing) {
				$errors[] = 'Note not found.';
			}
		}
		if (empty($errors) && $fields['note_idno'] !== null) {
			$other = $this->ci->Indicator_notes_model->get_by_idno($sid, $fields['note_idno']);
			if ($other && ($existing === null || (int) $other['id'] !== (int) $existing['id'])) {
				$errors[] = "Note ID '{$fields['note_idno']}' is already used by another note.";
			}
		}
		if (!empty($errors)) {
			return array('id' => null, 'errors' => $errors, 'warnings' => $warnings);
		}

		if ($existing) {
			$this->ci->Indicator_notes_model->update($sid, $existing['id'], $fields, $user_id);
			return array('id' => (int) $existing['id'], 'errors' => array(), 'warnings' => $warnings);
		}
		$fields['source'] = isset($input['source']) && $input['source'] === self::SOURCE_DATA_IMPORT
			? self::SOURCE_DATA_IMPORT : self::SOURCE_MANUAL;
		$new_id = $this->ci->Indicator_notes_model->insert($sid, $fields, $user_id);
		return array('id' => $new_id, 'errors' => array(), 'warnings' => $warnings);
	}

	/** Comparable content of a normalized note (type, note, dims, time, note_idno). */
	protected static function content_key(array $fields)
	{
		$dims = $fields['dims'];
		if (is_array($dims)) {
			$dims = array_change_key_case($dims, CASE_UPPER);
			ksort($dims);
		}
		return json_encode(array(
			isset($fields['type']) ? self::normalize_type($fields['type']) : null,
			isset($fields['note']) ? (string) $fields['note'] : '',
			$dims,
			isset($fields['time_from']) && $fields['time_from'] !== '' ? (string) $fields['time_from'] : null,
			isset($fields['time_to']) && $fields['time_to'] !== '' ? (string) $fields['time_to'] : null,
			isset($fields['note_idno']) && $fields['note_idno'] !== '' ? (string) $fields['note_idno'] : null,
		));
	}

	/**
	 * Import a notes CSV (parse_notes_csv format). Rows with ID update that note; rows with NOTE_IDNO update
	 * the note attached through the data with that ID; a row identical to an existing note is unchanged;
	 * other rows are added. Nothing is saved when any row has an error.
	 *
	 * @param int    $sid
	 * @param string $csv_path
	 * @param array  $options { delimiter, dry_run, replace (delete notes not in the file), user_id,
	 *                         ignore_ids (ignore the ID column: the file comes from another project, e.g. a package) }
	 * @return array { status, errors[], warnings[], summary: { added, updated, unchanged, removed }, unknown_columns[] }
	 */
	public function import_csv($sid, $csv_path, array $options = array())
	{
		$delimiter = isset($options['delimiter']) ? $options['delimiter'] : ',';
		$columns = $this->key_columns($sid);
		$parsed = self::parse_notes_csv($csv_path, $columns, $delimiter);
		$warnings = array();
		if (!empty($parsed['unknown_columns'])) {
			$warnings[] = 'Columns ignored (not a dimension of this indicator): ' . implode(', ', $parsed['unknown_columns']) . '.';
		}
		$rows = $parsed['rows'];
		if (!empty($options['ignore_ids'])) {
			foreach ($rows as &$r) {
				$r['id'] = null;
			}
			unset($r);
		}
		$result = $this->import_rows($sid, $rows, $columns, $options, $parsed['errors'], $warnings);
		$result['unknown_columns'] = $parsed['unknown_columns'];
		return $result;
	}

	/**
	 * Import notes from a project JSON indicator_notes block (see Project_json_writer::export_indicator_notes).
	 * Items: { note, type, dims ({} all data, null attached through the data), note_idno, time_from, time_to,
	 * source, sort_order }. Same rules as import_csv(); source and sort_order are kept.
	 *
	 * @param int   $sid
	 * @param array $notes
	 * @param array $options { dry_run, replace, user_id }
	 * @return array see import_csv()
	 */
	public function import_notes_array($sid, array $notes, array $options = array())
	{
		$columns = $this->key_columns($sid);
		$rows = array();
		$errors = array();
		foreach (array_values($notes) as $i => $n) {
			$line = $i + 1;
			if (is_object($n)) {
				$n = json_decode(json_encode($n), true);
			}
			if (!is_array($n)) {
				$errors[] = "Note {$line}: must be an object.";
				continue;
			}
			$input = array(
				'note' => isset($n['note']) ? $n['note'] : '',
				'type' => isset($n['type']) ? $n['type'] : null,
				'dims' => array_key_exists('dims', $n) ? $n['dims'] : array(),
				'note_idno' => isset($n['note_idno']) ? $n['note_idno'] : null,
				'time_from' => isset($n['time_from']) ? $n['time_from'] : null,
				'time_to' => isset($n['time_to']) ? $n['time_to'] : null,
			);
			$row = array('line' => $line, 'id' => null, 'input' => $input);
			if (isset($n['source']) && in_array($n['source'], array(self::SOURCE_MANUAL, self::SOURCE_DATA_IMPORT), true)) {
				$row['source'] = $n['source'];
			}
			if (isset($n['sort_order']) && is_numeric($n['sort_order'])) {
				$row['sort_order'] = (int) $n['sort_order'];
			}
			$rows[] = $row;
		}
		$warnings = array();
		return $this->import_rows($sid, $rows, $columns, $options, $errors, $warnings, 'Note');
	}

	/**
	 * Plan and apply parsed note rows (shared by the CSV and JSON imports). Nothing is saved when any row has an error.
	 *
	 * @param int    $sid
	 * @param array  $rows [ {line, id|null, input, source?, sort_order?} ]
	 * @param array  $columns key_columns()
	 * @param array  $options { dry_run, replace, user_id }
	 * @param array  $errors errors found while parsing
	 * @param array  $warnings warnings found while parsing
	 * @param string $line_label prefix for row messages
	 * @return array { status, dry_run, replace, errors[], warnings[], summary }
	 */
	protected function import_rows($sid, array $rows, array $columns, array $options, array $errors, array $warnings, $line_label = 'Line')
	{
		$this->ci->load->model('Indicator_notes_model');
		$dry_run = !empty($options['dry_run']);
		$replace = !empty($options['replace']);
		$user_id = isset($options['user_id']) ? $options['user_id'] : null;

		$existing = $this->ci->Indicator_notes_model->get_all($sid);
		$by_id = array();
		$by_idno = array();
		$by_content = array();
		foreach ($existing as $n) {
			$by_id[$n['id']] = $n;
			if ($n['note_idno'] !== null && $n['note_idno'] !== '') {
				$by_idno[$n['note_idno']] = $n['id'];
			}
			$by_content[self::content_key($n)] = $n['id'];
		}

		$plan = array();
		$touched = array();
		$seen_idno = array();
		foreach ($rows as $r) {
			$row_errors = array();
			$row_warnings = array();
			$fields = self::normalize_note($r['input'], $columns, $row_errors, $row_warnings);
			foreach ($row_warnings as $w) {
				$warnings[] = "{$line_label} {$r['line']}: {$w}";
			}
			if (!empty($row_errors)) {
				foreach ($row_errors as $e) {
					$errors[] = "{$line_label} {$r['line']}: {$e}";
				}
				continue;
			}
			if ($fields['note_idno'] !== null) {
				if (isset($seen_idno[$fields['note_idno']])) {
					$errors[] = "{$line_label} {$r['line']}: note ID '{$fields['note_idno']}' appears more than once in the file.";
					continue;
				}
				$seen_idno[$fields['note_idno']] = true;
			}

			$target = null;
			if ($r['id'] !== null) {
				if (!isset($by_id[$r['id']])) {
					$errors[] = "{$line_label} {$r['line']}: note ID {$r['id']} does not exist in this indicator (leave ID empty to add a note).";
					continue;
				}
				$target = $r['id'];
			} elseif ($fields['note_idno'] !== null && isset($by_idno[$fields['note_idno']])) {
				$target = $by_idno[$fields['note_idno']];
			} elseif (isset($by_content[self::content_key($fields)])) {
				$target = $by_content[self::content_key($fields)];
			}
			if ($target !== null && $fields['note_idno'] !== null && isset($by_idno[$fields['note_idno']])
				&& $by_idno[$fields['note_idno']] !== $target) {
				$errors[] = "{$line_label} {$r['line']}: note ID '{$fields['note_idno']}' is already used by another note.";
				continue;
			}

			if ($target !== null) {
				$touched[$target] = true;
				$same = self::content_key($by_id[$target]) === self::content_key($fields);
				$plan[] = array('op' => $same ? 'unchanged' : 'update', 'id' => $target, 'fields' => $fields, 'line' => $r['line']);
			} else {
				if (isset($r['source'])) {
					$fields['source'] = $r['source'];
				}
				if (isset($r['sort_order'])) {
					$fields['sort_order'] = $r['sort_order'];
				}
				$plan[] = array('op' => 'add', 'id' => null, 'fields' => $fields, 'line' => $r['line']);
			}
		}

		$summary = array('added' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0);
		$remove = array();
		if ($replace) {
			foreach ($by_id as $id => $n) {
				if (!isset($touched[$id])) {
					$remove[] = $id;
				}
			}
		}
		foreach ($plan as $p) {
			$summary[$p['op'] === 'add' ? 'added' : ($p['op'] === 'update' ? 'updated' : 'unchanged')]++;
		}
		$summary['removed'] = count($remove);

		$result = array(
			'status' => empty($errors) ? 'success' : 'failed',
			'dry_run' => $dry_run,
			'replace' => $replace,
			'errors' => $errors,
			'warnings' => $warnings,
			'summary' => $summary,
		);
		if (!empty($errors) || $dry_run) {
			return $result;
		}

		$this->ci->db->trans_start();
		if (!empty($remove)) {
			$this->ci->Indicator_notes_model->delete_ids($sid, $remove);
		}
		foreach ($plan as $p) {
			if ($p['op'] === 'update') {
				$this->ci->Indicator_notes_model->update($sid, $p['id'], $p['fields'], $user_id);
			} elseif ($p['op'] === 'add') {
				$fields = $p['fields'];
				if (!isset($fields['source'])) {
					$fields['source'] = self::SOURCE_MANUAL;
				}
				$this->ci->Indicator_notes_model->insert($sid, $fields, $user_id);
			}
		}
		$this->ci->db->trans_complete();
		if ($this->ci->db->trans_status() === false) {
			throw new Exception('Notes could not be saved; nothing was imported.');
		}
		return $result;
	}

	/** Distinct time periods read to count a time-limited scope; above this the count ignores the time range. */
	const PREVIEW_MAX_PERIODS = 20000;


	/**
	 * Number of data rows a note applies to (DuckDB timeseries).
	 *
	 * @param int   $sid
	 * @param array $input see normalize_note()
	 * @return array { rows|null, exact, kind, errors[], warnings[], message? }
	 */
	public function preview($sid, array $input)
	{
		$columns = $this->key_columns($sid, false);
		$errors = array();
		$warnings = array();
		// The text is not needed to count rows.
		$fields = self::normalize_note(array_merge($input, array('note' => 'preview')), $columns, $errors, $warnings);
		$fields['id'] = 0;
		$kind = self::kind_of($fields);
		$out = array('rows' => null, 'exact' => true, 'kind' => $kind, 'errors' => $errors, 'warnings' => $warnings);
		if (!empty($errors)) {
			return $out;
		}

		$this->ci->load->model('Indicator_dsd_model');
		$this->ci->load->library('indicator_duckdb_service');
		$svc = $this->ci->indicator_duckdb_service;

		if ($kind === self::KIND_DATA) {
			$this->ci->load->library('Indicator_data_notes');
			$checks = $this->ci->indicator_data_notes->check_references($sid);
			$used = false;
			foreach ($checks['used'] as $ids) {
				if (in_array((string) $fields['note_idno'], $ids, true)) {
					$used = true;
				}
			}
			$out['used_in_data'] = $used;
			$out['message'] = $used
				? 'The note ID is used in the footnote column of the data.'
				: 'The note ID is not used in the footnote column of the data yet.';
			return $out;
		}

		$filters = array();
		foreach ($fields['dims'] as $name => $codes) {
			$phys = $this->ci->Indicator_dsd_model->normalize_duckdb_staging_column_names(array($name));
			$filters[$phys[0]] = array_values($codes);
		}
		$page = $svc->timeseries_page($sid, 0, 1, $filters);
		if (!is_array($page) || !empty($page['error'])) {
			$out['rows'] = null;
			$out['message'] = 'The data could not be read (has data been imported?).';
			return $out;
		}
		$total = isset($page['total_row_count']) ? (int) $page['total_row_count'] : 0;
		if ($kind === self::KIND_DATASET || ($fields['time_start'] === null && $fields['time_end'] === null)) {
			$out['rows'] = $total;
			return $out;
		}

		$time_col = $this->time_column_name($sid);
		if ($time_col === null) {
			$out['message'] = 'The data structure has no time period column.';
			return $out;
		}
		// Count with the periods that overlap the note's time range as an extra filter.
		$phys_time = $this->ci->Indicator_dsd_model->normalize_duckdb_staging_column_names(array($time_col));
		$res = $svc->timeseries_distinct_pairs($sid, $phys_time[0], null, self::PREVIEW_MAX_PERIODS);
		if (!is_array($res) || !empty($res['error']) || !empty($res['truncated'])) {
			$out['rows'] = $total;
			$out['exact'] = false;
			$out['message'] = 'The time range was not checked (too many periods to read).';
			return $out;
		}
		$periods = array();
		foreach ((isset($res['items']) ? $res['items'] : array()) as $item) {
			$period = isset($item['code']) ? (string) $item['code'] : '';
			$range = self::parse_period($period);
			if ($range === null) {
				continue;
			}
			if ($fields['time_end'] !== null && $range['start'] > $fields['time_end']) {
				continue;
			}
			if ($fields['time_start'] !== null && $range['end'] < $fields['time_start']) {
				continue;
			}
			$periods[] = $period;
		}
		if (empty($periods)) {
			$out['rows'] = 0;
			return $out;
		}
		$filters[$phys_time[0]] = $periods;
		$page = $svc->timeseries_page($sid, 0, 1, $filters);
		if (!is_array($page) || !empty($page['error'])) {
			$out['message'] = 'The data could not be read.';
			return $out;
		}
		$count = isset($page['total_row_count']) ? (int) $page['total_row_count'] : 0;
		$out['rows'] = $count;
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Notes CSV                                                           */
	/* ------------------------------------------------------------------ */

	/** Fixed notes-CSV columns; every other column is read as a dimension column. */
	public static $csv_fixed_columns = array('ID', 'NOTE_IDNO', 'NOTE_TYPE', 'TIME_FROM', 'TIME_TO', 'NOTE');

	/**
	 * Read a notes CSV.
	 *
	 * Columns: NOTE (required); optional ID (updates that note), NOTE_IDNO (note attached through the data),
	 * NOTE_TYPE, TIME_FROM, TIME_TO, and one column per dimension with codes separated by ';' (empty = all).
	 * A row with NOTE_IDNO and no dimension or time values is attached through the data.
	 *
	 * @param string $csv_path
	 * @param array  $columns key_columns()
	 * @param string $delimiter
	 * @return array { rows: [ {line, id|null, input} ], errors[], unknown_columns[] }
	 */
	public static function parse_notes_csv($csv_path, array $columns, $delimiter = ',')
	{
		$fh = @fopen($csv_path, 'r');
		if (!$fh) {
			throw new Exception('Could not read notes CSV');
		}
		$header = fgetcsv($fh, 0, $delimiter, '"', '\\');
		if (!$header) {
			fclose($fh);
			throw new Exception('Notes CSV is empty');
		}
		$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);

		$idx = array();
		$dim_idx = array();
		$unknown = array();
		foreach ($header as $i => $h) {
			$name = strtoupper(trim((string) $h));
			if ($name === '') {
				continue;
			}
			if (in_array($name, self::$csv_fixed_columns, true)) {
				$idx[$name] = $i;
			} elseif (isset($columns[$name])) {
				$dim_idx[$columns[$name]['name']] = $i;
			} else {
				$unknown[] = trim((string) $h);
			}
		}
		if (!isset($idx['NOTE'])) {
			fclose($fh);
			throw new Exception('Notes CSV must have a NOTE column.');
		}
		$upper = array_map(function ($h) {
			return strtoupper(trim((string) $h));
		}, $header);
		if (!isset($idx['NOTE_IDNO']) && (in_array('SCOPE', $upper, true) || (in_array('NOTE_ID', $upper, true) && !isset($columns['NOTE_ID'])))) {
			fclose($fh);
			throw new Exception('This file uses the old notes format (note_id, scope). Use NOTE_IDNO for notes the data refers to, '
				. 'leave the dimension and time columns empty for notes on all data, and drop the scope column.');
		}

		$out = array('rows' => array(), 'errors' => array(), 'unknown_columns' => $unknown);
		$get = function ($row, $name) use ($idx) {
			return isset($idx[$name]) && isset($row[$idx[$name]]) ? trim((string) $row[$idx[$name]]) : '';
		};
		$line = 1;
		while (($row = fgetcsv($fh, 0, $delimiter, '"', '\\')) !== false) {
			$line++;
			if ($row === array(null)) {
				continue;
			}
			$dims = array();
			foreach ($dim_idx as $name => $i) {
				$v = isset($row[$i]) ? trim((string) $row[$i]) : '';
				if ($v !== '') {
					$dims[$name] = $v;
				}
			}
			$note = $get($row, 'NOTE');
			$idno = $get($row, 'NOTE_IDNO');
			$time_from = $get($row, 'TIME_FROM');
			$time_to = $get($row, 'TIME_TO');
			$type = $get($row, 'NOTE_TYPE');
			$id = $get($row, 'ID');
			if ($note === '' && $idno === '' && $id === '' && empty($dims) && $time_from === '' && $time_to === '') {
				continue;
			}
			if ($id !== '' && !ctype_digit($id)) {
				$out['errors'][] = "Line {$line}: ID '{$id}' must be a number (leave it empty for new notes).";
				continue;
			}
			$input = array('note' => $note, 'type' => $type, 'time_from' => $time_from, 'time_to' => $time_to);
			if ($idno !== '' && empty($dims) && $time_from === '' && $time_to === '') {
				$input['dims'] = null;
				$input['note_idno'] = $idno;
			} else {
				if ($idno !== '') {
					$out['errors'][] = "Line {$line}: NOTE_IDNO is only for notes attached through the data; leave the dimension and time columns empty.";
					continue;
				}
				$input['dims'] = $dims;
			}
			$out['rows'][] = array('line' => $line, 'id' => $id !== '' ? (int) $id : null, 'input' => $input);
		}
		fclose($fh);
		return $out;
	}

	/**
	 * Notes as CSV text (same format as parse_notes_csv).
	 *
	 * @param array $notes rows (decoded dims)
	 * @param array $columns key_columns()
	 * @return string
	 */
	public static function notes_to_csv(array $notes, array $columns)
	{
		$dim_names = array();
		foreach ($columns as $info) {
			$dim_names[] = $info['name'];
		}
		$fh = fopen('php://temp', 'r+');
		fputcsv($fh, array_merge(array('ID', 'NOTE_IDNO', 'NOTE_TYPE'), $dim_names, array('TIME_FROM', 'TIME_TO', 'NOTE')), ',', '"', '\\');
		foreach ($notes as $n) {
			$line = array((string) $n['id'], (string) $n['note_idno'], (string) $n['type']);
			$dims = is_array($n['dims']) ? array_change_key_case($n['dims'], CASE_UPPER) : array();
			foreach ($dim_names as $name) {
				$key = strtoupper($name);
				$line[] = isset($dims[$key]) ? implode(self::CODE_SEPARATOR, $dims[$key]) : '';
			}
			$line[] = (string) $n['time_from'];
			$line[] = (string) $n['time_to'];
			$line[] = (string) $n['note'];
			fputcsv($fh, $line, ',', '"', '\\');
		}
		rewind($fh);
		$csv = stream_get_contents($fh);
		fclose($fh);
		return $csv;
	}
}
