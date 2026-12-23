<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Variable subsystem rules: ValueKey, assemble/persist, show_* defaults, same-file weights.
 * Does not read editor_variables.metadata except in migrate_project (blob → tables).
 * After migrate, serving uses assemble / assembleMany only (no dual-write to the leftover blob).
 */
class Variable_service
{
	private $ci;

	private static $show_keys = array(
		'show_wgt' => 'wgt',
		'show_freq' => 'freq',
		'show_missing' => 'missing',
		'show_vald' => 'vald',
		'show_invd' => 'invd',
		'show_min' => 'min',
		'show_max' => 'max',
		'show_mean' => 'mean',
		'show_mean_wgt' => 'mean_wgt',
		'show_stdev' => 'stdev',
		'show_stdev_wgt' => 'stdev_wgt',
	);

	public function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_variable_model');
		$this->ci->load->model('Editor_variable_stats_model');
		$this->ci->load->model('Editor_variable_category_model');
		$this->ci->load->model('Editor_variable_missing_model');
		$this->ci->load->model('Editor_model');
	}

	/**
	 * Load existing vids for a project into a set map (vid => true).
	 *
	 * @param int $sid
	 * @return array
	 */
	public function load_used_vids($sid)
	{
		$sid = (int) $sid;
		$used = array();
		$this->ci->db->select('vid');
		$this->ci->db->where('sid', $sid);
		$rows = $this->ci->db->get('editor_variables')->result_array();
		foreach ($rows as $row) {
			$vid = trim((string) $row['vid']);
			if ($vid !== '') {
				$used[$vid] = true;
			}
		}
		return $used;
	}

	/**
	 * Next free V{n} for the project. Updates $used when provided.
	 *
	 * @param int $sid
	 * @param array|null $used vid => true
	 * @return string
	 */
	public function mint_vid($sid, ?array &$used = null)
	{
		$sid = (int) $sid;
		if ($used === null) {
			$used = $this->load_used_vids($sid);
		}
		$max = $this->ci->Editor_variable_model->get_max_vid($sid);
		do {
			$max++;
			$candidate = 'V' . $max;
		} while (isset($used[$candidate]));
		$used[$candidate] = true;
		return $candidate;
	}

	/**
	 * Resolve a document/import vid at write time. Never rewrite on export.
	 * Keep $desired if free; else F{n}_desired if free; else mint.
	 *
	 * @param int $sid
	 * @param string $desired
	 * @param string|null $fid
	 * @param array|null $used
	 * @return string
	 */
	public function resolve_import_vid($sid, $desired, $fid = null, ?array &$used = null)
	{
		$sid = (int) $sid;
		$desired = trim((string) $desired);
		if ($used === null) {
			$used = $this->load_used_vids($sid);
		}
		if ($desired === '') {
			return $this->mint_vid($sid, $used);
		}
		if (!isset($used[$desired])) {
			$used[$desired] = true;
			return $desired;
		}
		$this->ci->load->library('DDI_Utils');
		$prefixed = DDI_Utils::prefix_vid($fid, $desired);
		if ($prefixed !== '' && $prefixed !== $desired && !isset($used[$prefixed])) {
			$used[$prefixed] = true;
			return $prefixed;
		}
		$base = ($prefixed !== '' && $prefixed !== $desired) ? $prefixed : (trim((string) $fid) . '_' . $desired);
		$base = trim($base, '_');
		if ($base === '') {
			$base = $desired;
		}
		$candidate = $base;
		$n = 2;
		while (isset($used[$candidate])) {
			$candidate = $base . '_' . $n;
			$n++;
		}
		$used[$candidate] = true;
		return $candidate;
	}

	/**
	 * Give every variable a vid that is unique in its project (review P0-11). Within a
	 * duplicate group the first variable (data file, then file order) keeps its vid; the
	 * others are renamed the way imports resolve a clash (file-prefixed F2_V5, then a
	 * suffix). An empty vid gets the next free V{n}. Run by the migration that adds
	 * UNIQUE(sid, vid) and by `cli/migrate_variables/repair_vids` (dry run).
	 *
	 * @param int|null $sid one project, or null for all
	 * @param bool $dry_run report only
	 * @return array list of renames: sid, uid, fid, name, old, new
	 */
	public function repair_duplicate_vids($sid = null, $dry_run = false)
	{
		$db = $this->ci->db;
		$filter = $sid !== null ? ' AND sid = ' . (int) $sid : '';
		$sids = array();
		foreach ($db->query("SELECT DISTINCT sid FROM editor_variables WHERE (vid IS NULL OR TRIM(vid) = '')" . $filter)->result_array() as $r) {
			$sids[(int) $r['sid']] = true;
		}
		foreach ($db->query("SELECT sid FROM editor_variables WHERE vid IS NOT NULL AND TRIM(vid) <> ''" . $filter . ' GROUP BY sid, vid HAVING COUNT(*) > 1')->result_array() as $r) {
			$sids[(int) $r['sid']] = true;
		}
		ksort($sids);

		$renames = array();
		foreach (array_keys($sids) as $project) {
			$rows = $db->select('uid, fid, vid, name')->where('sid', $project)
				->order_by('fid, sort_order, uid')->get('editor_variables')->result_array();
			$used = array();
			$fix = array();
			foreach ($rows as $row) {
				$vid = trim((string) $row['vid']);
				if ($vid === '' || isset($used[$vid])) {
					$fix[] = $row;
				} else {
					$used[$vid] = true;
				}
			}
			$project_renames = array();
			foreach ($fix as $row) {
				$old = trim((string) $row['vid']);
				$new = $old === '' ? $this->mint_vid($project, $used) : $this->resolve_import_vid($project, $old, $row['fid'], $used);
				$project_renames[] = array(
					'sid' => $project, 'uid' => (int) $row['uid'], 'fid' => $row['fid'],
					'name' => $row['name'], 'old' => $old, 'new' => $new,
				);
			}
			if (!$dry_run && $project_renames) {
				$db->trans_begin();
				foreach ($project_renames as $r) {
					$db->where('uid', $r['uid'])->update('editor_variables', array('vid' => $r['new']));
				}
				if ($db->trans_status() === false) {
					$err = $db->error();
					$db->trans_rollback();
					throw new Exception('VID_REPAIR_FAILED: project ' . $project . ': ' . $err['message']);
				}
				$db->trans_commit();
			}
			$renames = array_merge($renames, $project_renames);
		}
		return $renames;
	}

	/**
	 * Fail if the project has duplicate vids. Export must not rewrite.
	 *
	 * @param int $sid
	 * @throws Exception
	 */
	public function assert_vids_unique($sid)
	{
		$sid = (int) $sid;
		$this->ci->db->select('vid, COUNT(*) AS c');
		$this->ci->db->where('sid', $sid);
		$this->ci->db->where("vid IS NOT NULL AND vid != ''", null, false);
		$this->ci->db->group_by('vid');
		$this->ci->db->having('c >', 1);
		$dupes = $this->ci->db->get('editor_variables')->result_array();
		if (!$dupes) {
			return;
		}
		// Name the variables behind each duplicate so the user can find them (P0-11).
		$vids = array_slice(array_column($dupes, 'vid'), 0, 20);
		$who = array();
		$rows = $this->ci->db->select('vid, fid, name')->where('sid', $sid)->where_in('vid', $vids)
			->order_by('vid, fid, sort_order, uid')->get('editor_variables')->result_array();
		foreach ($rows as $r) {
			$who[$r['vid']][] = $r['fid'] . '/' . $r['name'];
		}
		$names = array();
		foreach ($dupes as $row) {
			$names[] = $row['vid'] . ' (' . (isset($who[$row['vid']]) ? implode(', ', $who[$row['vid']]) : 'x' . (int) $row['c']) . ')';
		}
		throw new Exception(
			'DUPLICATE_VID: Project has duplicate variable IDs (vid must be unique per project). '
			. 'Fix at import/create time; export will not rewrite. Duplicates: '
			. implode(', ', array_slice($names, 0, 20))
		);
	}

	/**
	 * @see variable_numeric_to_stored_string()
	 * @param mixed $value
	 * @return string|null
	 */
	public static function numeric_to_stored_string($value)
	{
		$ci =& get_instance();
		$ci->load->helper('variable_limits');
		return variable_numeric_to_stored_string($value);
	}

	/**
	 * Canonical join key for category / source / frequency `value`.
	 * Returns null when the string is longer than 255 (do not truncate).
	 *
	 * @param mixed $value
	 * @return string|null
	 */
	public static function value_key($value)
	{
		if ($value === null) {
			return '';
		}
		$s = trim((string) $value);
		if (strlen($s) > 255) {
			return null;
		}
		if ($s === '') {
			return '';
		}
		if (preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/', $s)) {
			if (strpos($s, '.') !== false) {
				$s = rtrim(rtrim($s, '0'), '.');
				if ($s === '' || $s === '-') {
					$s = '0';
				}
				if ($s === '-0') {
					$s = '0';
				}
			}
		}
		return $s;
	}

	/* -----------------------------------------------------------------------
	 * Missing values (docs/variable-subsystem/missing-values-model.md)
	 *
	 * variable_missing is the only store. Rows: kind value | extended | range.
	 * Everything else — var_invalrng, category / frequency missing flags, what the
	 * stats job and data exports receive — is derived here, nowhere else.
	 * --------------------------------------------------------------------- */

	/**
	 * Canonical stored form of a category / frequency / missing code. Same as value_key(),
	 * plus Stata extended missings written ".a" / ".A" become the bare letter "a" on
	 * non-string variables, and numeric variables drop leading zeros ("02" -> "2"), so
	 * labels, data and declarations join.
	 *
	 * @return string|null
	 */
	public static function canonical_code($value, $field_dtype = null)
	{
		$key = self::value_key($value);
		if ($key === null || $field_dtype === 'character') {
			return $key;
		}
		if (preg_match('/^\.([a-zA-Z])$/', $key, $m)) {
			return strtolower($m[1]);
		}
		// Numeric variables: "02", "0100" and "-01" are the numbers 2, 100 and -1, which is
		// how the data and its frequencies hold them. Without this, labels imported as "02"
		// never meet the observed value 2. Text keeps its zeros ("02" and "2" differ there),
		// and so does a variable whose type is unknown.
		if ($field_dtype === 'numeric' && preg_match('/^(-?)0+(\d+(?:\.\d+)?)$/', $key, $m)) {
			$key = self::value_key($m[1] . $m[2]);
			if ($key === '-0') {
				$key = '0';
			}
		}
		return $key;
	}

	/**
	 * Exchange `var_invalrng` (plus codes flagged on categories) → declaration rows.
	 *
	 * values: data codes; ".a"–".z" (or a bare letter on a numeric variable) → extended.
	 * ranges: [{min, max}] or [{lo, hi}]; a null end is open. Non-numeric bounds are dropped.
	 *
	 * @param array|null $invalrng {values: [...], ranges: [...]}
	 * @param string|null $field_dtype
	 * @param array $flagged_codes extra codes marked missing (e.g. catgry is_missing)
	 * @return array<int, array{kind: string, value: string|null, range_min: float|null, range_max: float|null}>
	 */
	public static function normalize_missing(array $invalrng = null, $field_dtype = null, array $flagged_codes = array())
	{
		$rows = array();
		$values = array();
		if (isset($invalrng['values']) && is_array($invalrng['values'])) {
			$values = $invalrng['values'];
		}
		foreach (array_merge($values, $flagged_codes) as $code) {
			$row = self::missing_row_for_code($code, $field_dtype);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		$ranges = array();
		if (isset($invalrng['ranges']) && is_array($invalrng['ranges'])) {
			$ranges = $invalrng['ranges'];
		}
		foreach ($ranges as $r) {
			if (!is_array($r)) {
				continue;
			}
			$min = array_key_exists('min', $r) ? $r['min'] : (array_key_exists('lo', $r) ? $r['lo'] : null);
			$max = array_key_exists('max', $r) ? $r['max'] : (array_key_exists('hi', $r) ? $r['hi'] : null);
			$min = ($min === null || $min === '' || !is_numeric($min)) ? null : (float) $min;
			$max = ($max === null || $max === '' || !is_numeric($max)) ? null : (float) $max;
			if ($min === null && $max === null) {
				continue;
			}
			if ($min !== null && $max !== null && $min > $max) {
				list($min, $max) = array($max, $min);
			}
			$rows[] = array('kind' => 'range', 'value' => null, 'range_min' => $min, 'range_max' => $max);
		}

		$out = array();
		foreach ($rows as $row) {
			$dup = false;
			foreach ($out as $o) {
				if (self::same_missing_row($o, $row)) {
					$dup = true;
					break;
				}
			}
			if (!$dup) {
				$out[] = $row;
			}
		}
		return $out;
	}

	private static function same_missing_row(array $a, array $b)
	{
		if ($a['kind'] !== $b['kind']) {
			return false;
		}
		if ($a['kind'] === 'range') {
			return $a['range_min'] === $b['range_min'] && $a['range_max'] === $b['range_max'];
		}
		return (string) $a['value'] === (string) $b['value'];
	}

	/**
	 * One code → a value or extended row, or null when the code is empty / too long.
	 */
	private static function missing_row_for_code($code, $field_dtype)
	{
		$raw = trim((string) $code);
		// "Sysmiss" (export pseudo-category) and "." are system missing, not declarations.
		if ($raw === '.' || strcasecmp($raw, 'sysmiss') === 0) {
			return null;
		}
		$key = self::canonical_code($code, $field_dtype);
		if ($key === null || $key === '') {
			return null;
		}
		$numeric_var = $field_dtype !== null && $field_dtype !== '' && $field_dtype !== 'character';
		$dotted = $field_dtype !== 'character' && preg_match('/^\.[a-zA-Z]$/', $raw);
		if ($dotted || ($numeric_var && preg_match('/^[a-z]$/', $key))) {
			return array('kind' => 'extended', 'value' => $key, 'range_min' => null, 'range_max' => null);
		}
		return array('kind' => 'value', 'value' => $key, 'range_min' => null, 'range_max' => null);
	}

	/**
	 * Declaration rows → exchange `var_invalrng`. Extended letters are written ".a".
	 * `ranges` appears only when there are ranges.
	 */
	public static function missing_to_invalrng(array $rows)
	{
		$values = array();
		$ranges = array();
		foreach ($rows as $row) {
			if ($row['kind'] === 'range') {
				$ranges[] = array('min' => $row['range_min'], 'max' => $row['range_max']);
			} elseif ($row['kind'] === 'extended') {
				$values[] = '.' . $row['value'];
			} else {
				$values[] = (string) $row['value'];
			}
		}
		$out = array('values' => $values);
		if ($ranges) {
			$out['ranges'] = $ranges;
		}
		return $out;
	}

	/**
	 * Whether a stored code (canonical form) is declared missing by these rows.
	 */
	public static function is_missing_code($code, array $rows)
	{
		$code = (string) $code;
		foreach ($rows as $row) {
			if ($row['kind'] === 'range') {
				if (!is_numeric($code)) {
					continue;
				}
				$v = (float) $code;
				if (($row['range_min'] === null || $v >= (float) $row['range_min'])
					&& ($row['range_max'] === null || $v <= (float) $row['range_max'])) {
					return true;
				}
			} elseif ((string) $row['value'] === $code) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why a code is missing: 'code' (declared itself), 'range' (inside a declared range
	 * only), or null. The editor locks the checkbox for 'range'.
	 */
	public static function missing_reason($code, array $rows)
	{
		$code = (string) $code;
		foreach ($rows as $row) {
			if ($row['kind'] !== 'range' && (string) $row['value'] === $code) {
				return 'code';
			}
		}
		return self::is_missing_code($code, $rows) ? 'range' : null;
	}

	/**
	 * How a stored code is shown and exported: ".a" for a declared Stata extended missing.
	 */
	public static function display_code($code, array $rows)
	{
		$code = (string) $code;
		if (preg_match('/^[a-z]$/', $code)) {
			foreach ($rows as $row) {
				if ($row['kind'] === 'extended' && $row['value'] === $code) {
					return '.' . $code;
				}
			}
		}
		return $code;
	}

	/**
	 * Declaration rows in the shape the stats service and data export take:
	 * numbers for numeric codes of non-string variables (pandas does not match "98" to
	 * 98.0), bare letters for Stata extended missings, {lo, hi} for ranges.
	 */
	public static function missing_for_data_api(array $rows, $field_dtype)
	{
		$out = array();
		foreach ($rows as $row) {
			if ($row['kind'] === 'range') {
				$out[] = array('lo' => $row['range_min'], 'hi' => $row['range_max']);
				continue;
			}
			$code = (string) $row['value'];
			if ($row['kind'] === 'value' && $field_dtype !== 'character' && preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/', $code)) {
				$out[] = strpos($code, '.') === false ? (int) $code : (float) $code;
			} else {
				$out[] = $code;
			}
		}
		return $out;
	}

	/**
	 * Comparable form of a declaration list, for change detection.
	 */
	private static function missing_signature(array $rows)
	{
		$keys = array();
		foreach ($rows as $row) {
			$keys[] = $row['kind'] === 'range'
				? 'range:' . json_encode(array($row['range_min'], $row['range_max']))
				: $row['kind'] . ':' . $row['value'];
		}
		sort($keys, SORT_STRING);
		return $keys;
	}

	/**
	 * Refuse writes to a locked project (PROJECT_IS_LOCKED) or to one whose variables
	 * are still in the old layout (PROJECT_NEEDS_DATA_UPGRADE, F-17). Used by every
	 * user-facing write; not by the data-layout upgrade or project copy / version, which
	 * must still write to locked or not-yet-upgraded projects.
	 */
	private function assert_editable($sid)
	{
		$this->ci->Editor_model->check_project_editable((int) $sid);
		$this->ci->Editor_model->check_project_data_current((int) $sid);
	}

	/**
	 * @return array declaration rows of one variable
	 */
	public function missing_declarations($uid)
	{
		return $this->ci->Editor_variable_missing_model->list_for_uid((int) $uid);
	}

	/**
	 * Declarations for every variable of a data file, keyed by variable name — what the
	 * stats job and data exports use.
	 *
	 * @return array<string, array{field_dtype: string|null, rows: array}>
	 */
	public function missing_declarations_by_name($sid, $fid)
	{
		$this->ci->db->select('uid, name, field_dtype');
		$this->ci->db->where('sid', (int) $sid);
		$this->ci->db->where('fid', (string) $fid);
		$vars = $this->ci->db->get('editor_variables')->result_array();
		$by_uid = $this->ci->Editor_variable_missing_model->list_for_file($sid, $fid);
		$out = array();
		foreach ($vars as $v) {
			$out[trim((string) $v['name'])] = array(
				'field_dtype' => $v['field_dtype'],
				'rows' => isset($by_uid[(int) $v['uid']]) ? $by_uid[(int) $v['uid']] : array(),
			);
		}
		return $out;
	}

	/**
	 * Replace a variable's declarations. Stats exclude missing values, so a change marks
	 * the stored stats stale.
	 */
	public function replace_missing($sid, $uid, array $rows)
	{
		$before = self::missing_signature($this->missing_declarations($uid));
		$this->ci->Editor_variable_missing_model->replace_for_variable((int) $uid, (int) $sid, $rows);
		$this->mark_stale_if_missing_changed($sid, $uid, $before);
	}

	private function mark_stale_if_missing_changed($sid, $uid, array $before_signature)
	{
		if (self::missing_signature($this->missing_declarations($uid)) !== $before_signature) {
			$this->ci->Editor_variable_stats_model->mark_stale((int) $uid, (int) $sid);
		}
	}

	/**
	 * @param int $uid
	 * @return array|false
	 */
	public function assemble($uid)
	{
		$uid = (int) $uid;
		$row = $this->ci->Editor_variable_model->get_by_uid($uid);
		if (!$row) {
			return false;
		}
		$stats = $this->ci->Editor_variable_stats_model->get($uid);
		$categories = $this->ci->Editor_variable_category_model->list_categories_all($uid);
		$frequencies = $this->ci->Editor_variable_category_model->list_frequencies($uid);
		$missing = $this->missing_declarations($uid);
		return $this->assemble_from_parts($row, $stats, $categories, $frequencies, $missing);
	}

	/**
	 * Detail without the category/frequency lists: typed columns, show_*, docs, stats summary.
	 * Categories come from the paginated endpoints instead, so cost does not grow with cardinality.
	 *
	 * @param int $uid
	 * @return array|false
	 */
	public function assemble_summary($uid)
	{
		$uid = (int) $uid;
		$row = $this->ci->Editor_variable_model->get_by_uid($uid);
		if (!$row) {
			return false;
		}
		$stats = $this->ci->Editor_variable_stats_model->get($uid);
		// Missing declarations are part of the variable's own fields: the editor opens a
		// variable with this summary, and a missing list absent here would look empty and
		// be saved back over the real declarations.
		$out = $this->assemble_from_parts($row, $stats, array(), array(), $this->missing_declarations($uid));
		unset($out['var_catgry'], $out['var_catgry_labels']);
		$out['category_count'] = $this->ci->Editor_variable_category_model->category_count($uid);
		$out['frequency_count'] = $this->ci->Editor_variable_category_model->frequency_count($uid);
		return $out;
	}

	/**
	 * @param int[] $uids
	 * @return array keyed by uid
	 */
	public function assembleMany(array $uids)
	{
		$uids = array_values(array_unique(array_map('intval', $uids)));
		$out = array();
		if (!$uids) {
			return $out;
		}
		$rows = $this->ci->Editor_variable_model->get_by_uids($uids);
		$stats = $this->ci->Editor_variable_stats_model->get_many($uids);
		$missing = $this->ci->Editor_variable_missing_model->list_for_uids($uids);
		foreach ($uids as $uid) {
			if (!isset($rows[$uid])) {
				continue;
			}
			$categories = $this->ci->Editor_variable_category_model->list_categories_all($uid);
			$frequencies = $this->ci->Editor_variable_category_model->list_frequencies($uid);
			$out[$uid] = $this->assemble_from_parts(
				$rows[$uid],
				isset($stats[$uid]) ? $stats[$uid] : false,
				$categories,
				$frequencies,
				isset($missing[$uid]) ? $missing[$uid] : array()
			);
		}
		return $out;
	}

	/**
	 * Write tables from exchange-shaped JSON. Does not write editor_variables.metadata.
	 *
	 * One transaction: any failed query rolls every table back and throws
	 * VARIABLE_PERSIST_FAILED (review P0-7). On an update only the parts the payload
	 * carries are replaced — value labels when it has var_catgry or var_catgry_labels,
	 * frequencies when it has var_catgry, missing-value declarations when it has
	 * var_invalrng or a category with is_missing, statistics when it has any stats field —
	 * so a partial payload never wipes what it leaves out. Two entries for the same value
	 * ("1" and "1.0") are merged when identical and refused when they disagree.
	 *
	 * @param int $sid
	 * @param int|null $uid existing uid, or null to insert
	 * @param array $payload
	 * @return int uid
	 */
	public function persist($sid, $uid, array $payload)
	{
		$sid = (int) $sid;
		$fid = isset($payload['fid']) ? $payload['fid'] : (isset($payload['file_id']) ? $payload['file_id'] : null);
		if ($fid === null || $fid === '') {
			throw new Exception('fid / file_id is required');
		}
		if (!isset($payload['name']) || trim((string) $payload['name']) === '') {
			throw new Exception('Variable name is required');
		}
		$payload['name'] = trim((string) $payload['name']);
		if (isset($payload['labl'])) {
			$payload['labl'] = trim((string) $payload['labl']);
		}
		if (isset($payload['labl']) && strlen((string) $payload['labl']) > 300) {
			throw new Exception('Variable label cannot be longer than 300 characters.');
		}

		$stats_payload = $this->payload_to_stats($payload);
		$freq_rows = $this->payload_to_frequencies($payload);
		// The stats service enforces this too, but a variable can also arrive straight from
		// an R or Python client. A list is refused whole rather than trimmed: a partial
		// distribution is indistinguishable from a real one once stored.
		$max = variable_frequency_max_limit();
		if ($max > 0 && count($freq_rows) > $max) {
			log_message('error', 'Variable_service: refused ' . count($freq_rows)
				. ' frequencies for uid ' . ($uid ? $uid : 'new') . ' (limit ' . $max . ')');
			$freq_rows = array();
			$stats_payload = is_array($stats_payload) ? $stats_payload : array();
			$stats_payload['frequencies_skipped_reason'] = 'over_max_limit';
		}

		$show_freq = $this->resolve_show_freq($payload, count($freq_rows), $stats_payload);
		$row = $this->payload_to_row($sid, $fid, $payload, $show_freq);
		$this->assert_weight_same_file($sid, $fid, $row, $uid ? (int) $uid : null);

		// Everything that can be refused is worked out before the first write.
		$is_update = (bool) $uid;
		$old_wgt = 0;
		if ($is_update) {
			$existing_row = $this->require_variable_row($sid, (int) $uid);
			$old_wgt = !empty($existing_row['var_wgt_id']) ? (int) $existing_row['var_wgt_id'] : 0;
		}
		$this->assert_name_available($sid, $fid, $payload['name'], $is_update ? (int) $uid : null);
		if ($is_update && is_array($stats_payload) && isset($stats_payload['sum_stats']) && is_array($stats_payload['sum_stats'])) {
			$stats_payload['sum_stats'] = $this->keep_hidden_sum_stats((int) $uid, $payload, $stats_payload['sum_stats']);
		}
		if ($is_update) {
			$row = $this->row_columns_in_payload($row, $payload, array_key_exists('var_catgry', $payload));
		}
		$cat_rows = $this->payload_to_categories($payload);
		$missing_rows = $this->payload_to_missing($payload);
		$write_categories = !$is_update || array_key_exists('var_catgry', $payload) || array_key_exists('var_catgry_labels', $payload);
		$write_frequencies = !$is_update || array_key_exists('var_catgry', $payload);
		$write_missing = !$is_update || array_key_exists('var_invalrng', $payload) || self::payload_has_missing_flags($payload);

		$db = $this->ci->db;
		// db_debug is off, so a failed query only flips trans_status; stop at the first
		// one while its error message is still the current one.
		$check = function ($step) use ($db) {
			if ($db->trans_status() === false) {
				$err = $db->error();
				throw new Exception($step . ': ' . ($err['message'] !== '' ? $err['message'] : 'database write failed'));
			}
		};
		$db->trans_begin();
		try {
			if ($is_update) {
				// Updates never change vid from the client payload.
				unset($row['vid']);
				$this->ci->Editor_variable_model->update_row($sid, (int) $uid, $row);
			} else {
				$row['vid'] = $this->mint_vid($sid);
				$uid = $this->ci->Editor_variable_model->insert_row($sid, $row);
				if (!$uid) {
					$check('variable row');
					throw new Exception('variable row: insert failed');
				}
			}
			$check('variable row');
			$uid = (int) $uid;

			if ($write_categories) {
				$this->ci->Editor_variable_category_model->replace_categories($uid, $sid, $cat_rows);
				$check('value labels');
			}
			if ($write_frequencies) {
				$this->ci->Editor_variable_category_model->replace_frequencies($uid, $sid, $freq_rows);
				$check('frequencies');
			}
			if ($write_missing) {
				// Same payload carries the stats, so no stale marking here.
				$this->ci->Editor_variable_missing_model->replace_for_variable($uid, $sid, $missing_rows);
				$check('missing values');
			}

			if ($stats_payload) {
				$this->ci->Editor_variable_stats_model->upsert($uid, $sid, $stats_payload);
				$check('statistics');
			}

			if (isset($payload['categories_source']) && is_array($payload['categories_source'])) {
				$this->persist_source_labels($sid, $uid, $payload['categories_source']);
				$check('original value labels');
			}

			$db->trans_commit();
		} catch (Exception $e) {
			$db->trans_rollback();
			$msg = $e->getMessage();
			if (strpos($msg, 'VARIABLE_PERSIST_FAILED') !== 0) {
				$msg = 'VARIABLE_PERSIST_FAILED: variable ' . trim((string) $payload['name']) . ': ' . $msg;
			}
			throw new Exception($msg, 0, $e);
		}

		// P2-14: weight change without a stats rewrite leaves numbers for the old weight.
		if ($is_update && !$stats_payload) {
			$new_wgt = array_key_exists('var_wgt_id', $row) ? (int) $row['var_wgt_id'] : $old_wgt;
			if ($new_wgt !== $old_wgt) {
				$this->ci->Editor_variable_stats_model->mark_stale($uid, $sid);
			}
		}

		return $uid;
	}

	/**
	 * For an update: keep only the editor_variables columns the payload actually carries,
	 * so a partial payload (say name + label) does not reset type, interval, weight,
	 * display options or documentation to defaults (P0-7). Documentation is replaced when
	 * the payload has at least one documentation field; a show_* flag changes when
	 * sum_stats_options names it; show_freq also follows when frequencies are written.
	 */
	private function row_columns_in_payload(array $row, array $payload, $frequencies_written)
	{
		$has = function ($key) use ($payload) {
			return array_key_exists($key, $payload);
		};
		$keep = array('sid', 'fid', 'name');
		$map = array(
			'labl' => $has('labl'),
			'sort_order' => $has('sort_order'),
			'is_weight' => $has('var_wgt'),
			'is_key' => $has('is_key'),
			'field_dtype' => isset($payload['var_format']['type']) || $has('field_dtype'),
			'field_format' => isset($payload['var_format']['name']) || $has('field_format'),
			'var_wgt_id' => $has('var_wgt_id') || (isset($payload['var_format']['type']) && $payload['var_format']['type'] === 'character'),
			'interval_type' => $has('var_intrvl') || $has('interval_type'),
			'var_dcml' => $has('var_dcml'),
			'doc' => $row['doc'] !== null,
		);
		foreach ($map as $col => $present) {
			if ($present) {
				$keep[] = $col;
			}
		}
		// Display options follow from the type, the interval and sum_stats_options
		// (default_show_options). A payload that carries any of those is a description of
		// the variable: all show_* are written, as before. A payload with none of them
		// (name + label, say) keeps them; show_freq still follows written frequencies.
		$describes_display = (isset($payload['sum_stats_options']) && is_array($payload['sum_stats_options']))
			|| isset($payload['var_format']['type']) || $has('field_dtype')
			|| $has('var_intrvl') || $has('interval_type');
		foreach (self::$show_keys as $col => $opt) {
			if ($describes_display || ($opt === 'freq' && $frequencies_written)) {
				$keep[] = $col;
			}
		}
		return array_intersect_key($row, array_flip($keep));
	}

	/**
	 * Exports and the API show only the summary statistics whose display option is on
	 * (filter_sum_stats). Writing such a payload back must not delete the hidden ones
	 * (F-38): a stored statistic the payload does not carry, and whose option is off,
	 * is kept. Visible statistics follow the payload (replaced, or removed when absent).
	 * Options come from the payload's sum_stats_options, else from the stored variable.
	 */
	private function keep_hidden_sum_stats($uid, array $payload, array $incoming)
	{
		$stored = $this->ci->Editor_variable_stats_model->get_many(array($uid));
		$stored = isset($stored[$uid]['sum_stats']) && is_array($stored[$uid]['sum_stats']) ? $stored[$uid]['sum_stats'] : array();
		if (!$stored) {
			return $incoming;
		}
		if (isset($payload['sum_stats_options']) && is_array($payload['sum_stats_options'])) {
			$options = $payload['sum_stats_options'];
		} else {
			$row = $this->ci->Editor_variable_model->get_by_uid($uid);
			$options = $row ? $this->show_to_sum_stats_options($row) : array();
		}
		$have = array();
		foreach ($incoming as $stat) {
			if (isset($stat['type'])) {
				$have[$stat['type'] . '|' . (empty($stat['wgtd']) ? 0 : 1)] = true;
			}
		}
		foreach ($stored as $stat) {
			if (!isset($stat['type'])) {
				continue;
			}
			$key = $stat['type'] . '|' . (empty($stat['wgtd']) ? 0 : 1);
			if (isset($have[$key])) {
				continue;
			}
			// Same rule as filter_sum_stats: hidden when the option for its type is off.
			if (isset($options[$stat['type']]) && !$options[$stat['type']]) {
				$incoming[] = $stat;
				$have[$key] = true;
			}
		}
		return $incoming;
	}

	/**
	 * True when a category list in the payload says which codes are missing.
	 */
	private static function payload_has_missing_flags(array $payload)
	{
		foreach (array('var_catgry', 'var_catgry_labels') as $list) {
			if (!isset($payload[$list]) || !is_array($payload[$list])) {
				continue;
			}
			foreach ($payload[$list] as $cat) {
				if (is_array($cat) && array_key_exists('is_missing', $cat)) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Store a stats-service result for an existing variable (recompute, whole file or per
	 * variable). Writes only what the data owns: summary stats, distinct / labelled counts,
	 * skip reason, frequencies and the file's own value labels (variable_categories_source).
	 * Leaves everything the user owns untouched: label, documentation, categories (labels,
	 * descriptions, missing flags), missing codes, weight, key flag, measurement level,
	 * format and show_* options — except show_freq, which follows the same rule as persist().
	 *
	 * @param int $sid
	 * @param int $uid existing variable
	 * @param array $computed one variable as returned by the stats service
	 * @return array|false assembled variable
	 */
	public function persist_computed($sid, $uid, array $computed)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$uid = (int) $uid;
		$row = $this->require_variable_row($sid, $uid);
		$this->ci->load->helper('variable_limits');

		$stats_payload = $this->payload_to_stats($computed);
		$stats_payload = is_array($stats_payload) ? $stats_payload : array();
		$freq_rows = $this->payload_to_frequencies($computed);
		$max = variable_frequency_max_limit();
		if ($max > 0 && count($freq_rows) > $max) {
			log_message('error', 'Variable_service: refused ' . count($freq_rows)
				. ' frequencies for uid ' . $uid . ' (limit ' . $max . ')');
			$freq_rows = array();
			$stats_payload['frequencies_skipped_reason'] = 'over_max_limit';
		}

		$current = $this->assemble($uid);
		$weight_uid = !empty($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : null;

		$stats_payload['source'] = 'computed';
		$stats_payload['is_stale'] = 0;
		$stats_payload['computed_weight_uid'] = $weight_uid;
		$this->ci->Editor_variable_stats_model->upsert($uid, $sid, $stats_payload);
		$this->ci->Editor_variable_category_model->replace_frequencies($uid, $sid, $freq_rows);

		// Judge show_freq against the user's own categories and frequency choice, not the
		// labels the file carries. $current was assembled before the upsert above, so its
		// skip reason and value counts belong to the replaced stats row: drop them and let
		// only the new result speak (F-53: an old not_labelled reason undid a ticked box).
		$current = is_array($current) ? $current : array();
		unset($current['frequencies_skipped_reason'], $current['distinct_value_count'], $current['labelled_value_count']);
		$show_freq = $this->resolve_show_freq($current, count($freq_rows), $stats_payload);
		$update = array(
			'show_freq' => $show_freq,
		);
		// A variable documented before its data was attached (DDI / JSON import) may have no
		// type or measurement level yet: fill those from the data, never overwrite them.
		if (empty($row['field_dtype']) && !empty($computed['var_format']['type'])) {
			$update['field_dtype'] = $computed['var_format']['type'];
		}
		// Display format and date category from the file, unless the user changed them
		// (Date_formats::refresh_from_file). A CSV recompute carries no format: nothing changes.
		if (!empty($computed['var_format']) && is_array($computed['var_format'])) {
			$this->ci->load->library('Date_formats');
			$doc = is_array($row['doc']) ? $row['doc'] : array();
			$doc_format = isset($doc['var_format']) && is_array($doc['var_format']) ? $doc['var_format'] : array();
			$refreshed = Date_formats::refresh_from_file($row['field_format'], $doc_format, $computed['var_format']);
			if ($refreshed !== null) {
				if ($refreshed['field_format'] !== $row['field_format']) {
					$update['field_format'] = $refreshed['field_format'];
				}
				$doc['var_format'] = $refreshed['doc_format'];
				unset($doc['var_format_original']);
				$update['doc'] = $doc;
			}
		}
		if (empty($row['interval_type']) && isset($computed['var_intrvl'])
			&& in_array($computed['var_intrvl'], array('discrete', 'contin'), true)) {
			$update['interval_type'] = $computed['var_intrvl'];
		}
		$this->ci->Editor_variable_model->update_row($sid, $uid, $update);

		$source = $this->attach_categories_source($computed);
		if (isset($source['categories_source'])) {
			$this->persist_source_labels($sid, $uid, $source['categories_source']);
		}

		return $this->assemble($uid);
	}

	/**
	 * Record the name the variable has in the data file when the import had to rename it
	 * (Variable_name_resolver), or clear it when the names match again.
	 *
	 * @param string|null $name_in_file
	 */
	public function set_name_in_file($sid, $uid, $name_in_file)
	{
		$row = $this->require_variable_row($sid, $uid);
		$doc = is_array($row['doc']) ? $row['doc'] : array();
		$current = isset($doc['name_in_file']) ? (string) $doc['name_in_file'] : null;
		$name_in_file = ($name_in_file === null || (string) $name_in_file === '') ? null : (string) $name_in_file;
		if ($current === $name_in_file) {
			return;
		}
		if ($name_in_file === null) {
			unset($doc['name_in_file']);
		} else {
			$doc['name_in_file'] = $name_in_file;
		}
		$this->ci->Editor_variable_model->update_row($sid, $uid, array('doc' => $doc ? $doc : null));
	}

	/**
	 * Replace the file's own value labels for a variable (variable_categories_source).
	 */
	private function persist_source_labels($sid, $uid, array $labels)
	{
		$rows = array();
		foreach ($labels as $src) {
			$key = self::value_key(isset($src['value']) ? $src['value'] : null);
			if ($key === null) {
				continue;
			}
			$rows[] = array(
				'value' => $key,
				'labl' => isset($src['labl']) ? $src['labl'] : null,
			);
		}
		$this->ci->Editor_variable_category_model->replace_source_labels((int) $uid, (int) $sid, $rows);
	}

	/**
	 * Whether summary-stats refresh should pass this variable to FastAPI as categorical
	 * (editor_variables.show_freq / sum_stats_options.freq).
	 *
	 * @param array $payload exchange-shaped variable
	 * @param int $freq_row_count rows that will be stored in variable_frequencies
	 * @param array|null $stats_payload stats row payload (skip reason, distinct/labelled counts)
	 * @return int 0 or 1
	 */
	public function count_payload_frequencies(array $payload)
	{
		return count($this->payload_to_frequencies($payload));
	}

	public function resolve_show_freq(array $payload, $freq_row_count, array $stats_payload = null)
	{
		$this->ci->load->helper('variable_limits');

		$stats = is_array($stats_payload) ? $stats_payload : array();
		$skip = !empty($stats['frequencies_skipped_reason'])
			|| !empty($payload['frequencies_skipped_reason']);
		if ($skip) {
			return 0;
		}

		// P2-12: explicit Frequencies intent wins (show_freq or sum_stats_options.freq,
		// including false/0). Only infer when the payload left the choice unset.
		$explicit = null;
		if (array_key_exists('show_freq', $payload) && $payload['show_freq'] !== null && $payload['show_freq'] !== '') {
			$explicit = !empty($payload['show_freq']) ? 1 : 0;
		} elseif (isset($payload['sum_stats_options']) && is_array($payload['sum_stats_options'])
			&& array_key_exists('freq', $payload['sum_stats_options'])) {
			$explicit = !empty($payload['sum_stats_options']['freq']) ? 1 : 0;
		}
		if ($explicit !== null) {
			return $explicit;
		}

		if ((int) $freq_row_count > 0) {
			return 1;
		}

		$authored = count($this->payload_to_categories($payload));
		if ($authored === 0) {
			return 0;
		}

		$distinct = null;
		if (isset($stats['distinct_value_count']) && $stats['distinct_value_count'] !== null && $stats['distinct_value_count'] !== '') {
			$distinct = (int) $stats['distinct_value_count'];
		} elseif (isset($payload['distinct_value_count']) && $payload['distinct_value_count'] !== null && $payload['distinct_value_count'] !== '') {
			$distinct = (int) $payload['distinct_value_count'];
		}
		$labelled = null;
		if (isset($stats['labelled_value_count']) && $stats['labelled_value_count'] !== null && $stats['labelled_value_count'] !== '') {
			$labelled = (int) $stats['labelled_value_count'];
		} elseif (isset($payload['labelled_value_count']) && $payload['labelled_value_count'] !== null && $payload['labelled_value_count'] !== '') {
			$labelled = (int) $payload['labelled_value_count'];
		}

		if ($distinct !== null && $labelled !== null) {
			if ($labelled <= 0) {
				return 0;
			}
			if ($labelled >= $distinct) {
				return 1;
			}
			$auto = variable_frequency_auto_limit();
			if ($auto > 0 && $distinct > $auto) {
				return 0;
			}
			return 0;
		}

		// Documented value labels without cardinality hints: allow refresh to compute.
		return 1;
	}

	/**
	 * Compact variable list for the UI. No blob, no var_catgry.
	 *
	 * @param int $sid
	 * @param string|null $fid
	 * @param array $options offset, limit (default 200, max 500), q, filters (see
	 *   normalize_list_filters), is_weight (1/true: weight-flagged vars only; same as filters.is_weight)
	 * @return array{variables: array, total: int, offset: int, limit: int, q: string|null, filters: array, is_weight: int|null}
	 */
	public function list($sid, $fid = null, $options = array())
	{
		$offset = isset($options['offset']) ? max(0, (int) $options['offset']) : 0;
		$limit = isset($options['limit']) && $options['limit'] !== null && $options['limit'] !== ''
			? (int) $options['limit'] : 200;
		if ($limit < 1) {
			$limit = 200;
		}
		if ($limit > 500) {
			$limit = 500;
		}
		$q = isset($options['q']) ? $options['q'] : null;
		$filter_input = isset($options['filters']) && is_array($options['filters']) ? $options['filters'] : array();
		// Older callers pass is_weight at the top level (weights dialog: is_weight=1).
		if (isset($options['is_weight']) && !array_key_exists('is_weight', $filter_input)) {
			$filter_input['is_weight'] = $options['is_weight'];
		}
		$filters = self::normalize_list_filters($filter_input);

		$this->ci->load->library('Date_formats');
		$page = $this->ci->Editor_variable_model->list_rows($sid, $fid, $offset, $limit, $q, $filters);
		$variables = array();
		foreach ($page['rows'] as $row) {
			$dtype = isset($row['field_dtype']) ? $row['field_dtype'] : null;
			$row_is_weight = !empty($row['is_weight']) ? 1 : 0;
			$is_stale = !empty($row['is_stale']) ? 1 : 0;
			$item = array(
				'uid' => (int) $row['uid'],
				'sid' => (int) $row['sid'],
				'fid' => $row['fid'],
				'file_id' => $row['fid'],
				'vid' => $row['vid'],
				'name' => $row['name'],
				'labl' => isset($row['labl']) ? $row['labl'] : '',
				'field_dtype' => $dtype,
				// The batch sum-stats dialog counts variables per interval type (P1-1).
				'interval_type' => isset($row['interval_type']) && $row['interval_type'] !== '' ? $row['interval_type'] : null,
				'var_intrvl' => isset($row['interval_type']) && $row['interval_type'] !== '' ? $row['interval_type'] : null,
				'is_weight' => $row_is_weight,
				'var_wgt' => $row_is_weight,
				'var_wgt_id' => !empty($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : 0,
				'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : 0,
				'is_key' => !empty($row['is_key']) ? 1 : 0,
				'is_stale' => $is_stale,
				'update_required' => $is_stale,
				'category_count' => isset($row['category_count']) ? (int) $row['category_count'] : 0,
				'frequency_count' => isset($row['frequency_count']) ? (int) $row['frequency_count'] : 0,
				'frequencies_skipped_reason' => !empty($row['frequencies_skipped_reason'])
					? (string) $row['frequencies_skipped_reason']
					: null,
				'distinct_value_count' => isset($row['distinct_value_count']) && $row['distinct_value_count'] !== null
					? (int) $row['distinct_value_count']
					: null,
				'labelled_value_count' => isset($row['labelled_value_count']) && $row['labelled_value_count'] !== null
					? (int) $row['labelled_value_count']
					: null,
			);
			if ($dtype) {
				$item['var_format'] = array('type' => $dtype);
			}
			$date_category = isset($row['date_category']) ? Date_formats::normalize_category($row['date_category']) : null;
			if ($date_category !== null) {
				$item['var_format']['category'] = $date_category;
			}
			$variables[] = $item;
		}

		$total = (int) $page['total'];
		$q_out = ($q !== null && trim((string) $q) !== '') ? trim((string) $q) : null;
		return array(
			'variables' => $variables,
			'total' => $total,
			'offset' => $offset,
			'limit' => $limit,
			'has_more' => ($offset + count($variables)) < $total,
			'q' => $q_out,
			'filters' => $filters ? $filters : new stdClass(),
			'is_weight' => (isset($filters['is_weight']) && $filters['is_weight'] === 1) ? 1 : null,
		);
	}

	/** Grid filters the list accepts: 0/1 flags, plus `type`. */
	const LIST_FILTER_KEYS = array(
		'is_weight', 'weighted', 'is_key', 'has_categories', 'has_frequencies',
		'stale', 'frequency_issue', 'has_warnings', 'empty_label',
	);

	/**
	 * Keep known filter keys with a usable value. Flags accept 1/0/true/false (strings
	 * too); anything else, and `type` other than numeric/character, is dropped (= any).
	 *
	 * @param array $input
	 * @return array
	 */
	public static function normalize_list_filters(array $input)
	{
		$out = array();
		foreach (self::LIST_FILTER_KEYS as $key) {
			if (!array_key_exists($key, $input)) {
				continue;
			}
			$raw = $input[$key];
			if (is_string($raw)) {
				$raw = strtolower(trim($raw));
			}
			if ($raw === 1 || $raw === true || $raw === '1' || $raw === 'true') {
				$out[$key] = 1;
			} elseif ($raw === 0 || $raw === false || $raw === '0' || $raw === 'false') {
				$out[$key] = 0;
			}
		}
		if (isset($input['type']) && in_array($input['type'], array('numeric', 'character'), true)) {
			$out['type'] = $input['type'];
		}
		// interval_type: same column batch_sum_stats_options matches on, so the batch
		// dialog's counts (limit=1, read total) agree with what it will update.
		if (isset($input['interval_type']) && in_array($input['interval_type'], array('discrete', 'contin'), true)) {
			$out['interval_type'] = $input['interval_type'];
		}
		// uids: only these variables (comma list or array; at most one page, 500). Used by
		// the variable groups page to show a group's members without loading the project.
		if (isset($input['uids']) && $input['uids'] !== '' && $input['uids'] !== null) {
			$raw = is_array($input['uids']) ? $input['uids'] : explode(',', (string) $input['uids']);
			$uids = array();
			foreach ($raw as $uid) {
				$uid = (int) trim((string) $uid);
				if ($uid > 0) {
					$uids[$uid] = $uid;
				}
			}
			// An unusable list still filters (matches nothing) rather than meaning "any".
			$out['uids'] = array_slice(array_values($uids), 0, 500);
		}
		return $out;
	}

	public function duplicate_names_in_file($sid, $fid)
	{
		return $this->ci->Editor_variable_model->duplicate_variable_names_in_file($sid, $fid);
	}

	public function move_variable_in_file($sid, $fid, $moved_uid, $before_uid = null, $after_uid = null)
	{
		$this->assert_editable($sid);
		$this->ci->Editor_variable_model->move_variable_in_file($sid, $fid, $moved_uid, $before_uid, $after_uid);
		return array('status' => 'success');
	}

	/**
	 * Apply title / upper / lower to variable name and/or label for all rows in a file.
	 * Does not assemble variables or touch categories, frequencies, or stats.
	 *
	 * @param int $sid
	 * @param string $fid
	 * @param string $case_type title|upper|lower
	 * @param array $fields subset of name, labl
	 * @return array{updated: int}
	 */
	public function change_case_in_file($sid, $fid, $case_type, array $fields)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$allowed_case = array('title', 'upper', 'lower');
		if (!in_array($case_type, $allowed_case, true)) {
			throw new Exception('`case_type` must be one of: ' . implode(', ', $allowed_case));
		}
		$fields = array_values(array_intersect($fields, array('name', 'labl')));
		if (!$fields) {
			throw new Exception('`fields` must contain at least one of: name, labl');
		}

		$this->ci->db->select('uid, name, labl');
		$this->ci->db->where('sid', $sid);
		$this->ci->db->where('fid', $fid);
		$this->ci->db->order_by('sort_order, uid', 'asc');
		$rows = $this->ci->db->get('editor_variables')->result_array();

		$renames = array();
		$labl_by_uid = array();
		$uids_touched = array();

		foreach ($rows as $row) {
			$uid = (int) $row['uid'];
			$old_name = isset($row['name']) ? trim((string) $row['name']) : '';
			$old_labl = isset($row['labl']) ? $row['labl'] : '';
			$row_changed = false;

			if (in_array('name', $fields, true) && $old_name !== '') {
				$new_name = trim($this->apply_case_to_string($old_name, $case_type));
				if ($new_name !== $old_name) {
					$renames[] = array('old_name' => $old_name, 'new_name' => $new_name);
					$row_changed = true;
				}
			}

			if (in_array('labl', $fields, true) && is_string($old_labl) && $old_labl !== '') {
				$new_labl = $this->apply_case_to_string($old_labl, $case_type);
				if ($new_labl !== $old_labl) {
					$labl_by_uid[$uid] = $new_labl;
					$row_changed = true;
				}
			}

			if ($row_changed) {
				$uids_touched[$uid] = true;
			}
		}

		if ($renames) {
			$result = $this->ci->Editor_variable_model->rename_variables($sid, $fid, $renames);
			if (!empty($result['errors'])) {
				$first = $result['errors'][0];
				$message = isset($first['message']) ? $first['message'] : 'Rename failed during change case';
				throw new Exception($message);
			}
			if (!empty($result['rename_map'])) {
				$this->ci->Editor_datafile_model->rewrite_csv_header($sid, $fid, $result['rename_map']);
			}
		}

		foreach ($labl_by_uid as $uid => $new_labl) {
			$this->update_documentation($sid, (int) $uid, array('fid' => $fid, 'labl' => $new_labl));
		}

		return array('updated' => count($uids_touched));
	}

	/**
	 * @param string $str
	 * @param string $case_type
	 * @return string
	 */
	private function apply_case_to_string($str, $case_type)
	{
		if ($case_type === 'title') {
			if (function_exists('mb_convert_case')) {
				return mb_convert_case($str, MB_CASE_TITLE, 'UTF-8');
			}
			return ucwords(strtolower($str));
		}
		if ($case_type === 'upper') {
			return mb_strtoupper($str, 'UTF-8');
		}
		return mb_strtolower($str, 'UTF-8');
	}

	/**
	 * Documentation / show_* / weight save for migrated projects.
	 * Never writes variable_categories, variable_frequencies, or variable_stats values.
	 * Categories in $patch are ignored.
	 *
	 * @param int $sid
	 * @param int $uid
	 * @param array $patch
	 * @param bool $import JSON/DDI import writes the incoming weight fields and
	 *   leaves invalid references for sanitize_imported_weights() to drop.
	 * @return array assembled variable
	 */
	public function update_documentation($sid, $uid, array $patch, $import = false)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$uid = (int) $uid;
		$row = $this->ci->Editor_variable_model->get_by_uid($uid, $sid);
		if (!$row) {
			throw new Exception('Variable not found for the given uid.');
		}

		$ignore = array(
			'uid', 'sid', 'fid', 'file_id', 'vid', 'metadata',
			'var_catgry', 'var_catgry_labels', 'var_sumstat', 'var_valrng',
			'categories_source', 'update_required', 'is_stale', 'category_count',
			'sort_order', 'user_missings', 'var_wgt_id_vid',
			'created', 'changed', 'created_by', 'changed_by',
			'created_utc', 'changed_utc',
		);
		foreach ($ignore as $key) {
			unset($patch[$key]);
		}

		$old_wgt = !empty($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : 0;
		$old_name = isset($row['name']) ? trim((string) $row['name']) : '';
		$fid = $row['fid'];
		$update = array();
		$rename_map = null;

		if (array_key_exists('name', $patch)) {
			$name = trim((string) $patch['name']);
			if ($name === '') {
				throw new Exception('Variable name is required');
			}
			// P2-15: uniqueness per file, Stata rename rules (max 32), no silent truncate.
			if ($name !== $old_name) {
				$valid = $this->ci->Editor_variable_model->validate_variable_name_for_rename($name);
				if (empty($valid['valid'])) {
					throw new Exception(isset($valid['message']) ? $valid['message'] : 'Invalid variable name');
				}
				$other = $this->ci->Editor_variable_model->variable_by_name($sid, $fid, $name, false);
				if (!empty($other) && (int) $other['uid'] !== $uid) {
					throw new Exception('Another variable already has this name.');
				}
				if ($old_name !== '') {
					$rename_map = array($old_name => $name);
				}
			}
			$update['name'] = $name;
		}
		if (array_key_exists('labl', $patch)) {
			$labl = trim(is_string($patch['labl']) ? $patch['labl'] : (string) $patch['labl']);
			if (strlen($labl) > 300) {
				throw new Exception('Variable label cannot be longer than 300 characters.');
			}
			$update['labl'] = $labl;
		}
		if (array_key_exists('is_key', $patch)) {
			$update['is_key'] = !empty($patch['is_key']) ? 1 : 0;
		}
		if (array_key_exists('var_wgt', $patch)) {
			$update['is_weight'] = !empty($patch['var_wgt']) ? 1 : 0;
			if (!$import && empty($update['is_weight']) && !empty($row['is_weight'])) {
				$this->assert_weight_flag_clearable($sid, $uid);
			}
		}
		if (array_key_exists('var_intrvl', $patch) || array_key_exists('interval_type', $patch)) {
			$interval = array_key_exists('var_intrvl', $patch) ? $patch['var_intrvl'] : $patch['interval_type'];
			$update['interval_type'] = ($interval === '') ? null : $interval;
		}
		if (array_key_exists('var_dcml', $patch)) {
			$update['var_dcml'] = $patch['var_dcml'];
		}

		$dtype = isset($row['field_dtype']) ? $row['field_dtype'] : '';
		if (isset($patch['var_format']['type'])) {
			$dtype = $patch['var_format']['type'];
			$update['field_dtype'] = $dtype !== '' ? $dtype : null;
		} elseif (array_key_exists('field_dtype', $patch)) {
			$dtype = $patch['field_dtype'];
			$update['field_dtype'] = $dtype !== '' ? $dtype : null;
		}
		if (isset($patch['var_format']['name'])) {
			$update['field_format'] = $patch['var_format']['name'];
		} elseif (array_key_exists('field_format', $patch)) {
			$update['field_format'] = $patch['field_format'];
		}

		if (array_key_exists('var_wgt_id', $patch) || array_key_exists('var_wgt', $patch) || isset($patch['var_format']['type'])) {
			$effective_dtype = array_key_exists('field_dtype', $update) ? $update['field_dtype'] : $dtype;
			if ($effective_dtype === 'character') {
				$update['var_wgt_id'] = 0;
			} elseif (array_key_exists('var_wgt_id', $patch)) {
				$raw = $patch['var_wgt_id'];
				$update['var_wgt_id'] = (is_numeric($raw) && (int) $raw > 0) ? (int) $raw : 0;
			}
		}
		if (!$import && isset($update['var_wgt_id']) && (int) $update['var_wgt_id'] > 0) {
			$check = $row;
			$check['var_wgt_id'] = $update['var_wgt_id'];
			$this->assert_weight_same_file($sid, $row['fid'], $check, $uid);
		}

		if (isset($patch['sum_stats_options']) && is_array($patch['sum_stats_options'])) {
			foreach (self::$show_keys as $col => $opt) {
				if (array_key_exists($opt, $patch['sum_stats_options'])) {
					$update[$col] = !empty($patch['sum_stats_options'][$opt]) ? 1 : 0;
				}
			}
		}

		// Missing values: `values` replaces the declared codes, `ranges` the declared ranges.
		// A part the patch leaves out is kept, so a client that only edits codes cannot
		// wipe ranges it does not know about.
		$missing_rows = null;
		if (isset($patch['var_invalrng']) && is_array($patch['var_invalrng'])) {
			$inval = $patch['var_invalrng'];
			$missing_dtype = array_key_exists('field_dtype', $update) ? $update['field_dtype'] : $dtype;
			$current = $this->missing_declarations($uid);
			$keep = array();
			foreach ($current as $c) {
				$is_range = $c['kind'] === 'range';
				if (($is_range && !array_key_exists('ranges', $inval)) || (!$is_range && !array_key_exists('values', $inval))) {
					$keep[] = $c;
				}
			}
			$missing_rows = array_merge(self::normalize_missing($inval, $missing_dtype), $keep);
		}

		$doc_patch = $this->payload_to_doc($patch);
		if ($doc_patch) {
			$doc = is_array($row['doc']) ? $row['doc'] : array();
			foreach ($doc_patch as $k => $v) {
				if ($k === 'var_format' && is_array($v)) {
					// Merge, so a client sending only {type} keeps the stored category and
					// source; a key sent as null (category: null) is removed.
					$merged = isset($doc['var_format']) && is_array($doc['var_format']) ? $doc['var_format'] : array();
					foreach ($v as $fk => $fv) {
						if ($fv === null) {
							unset($merged[$fk]);
						} else {
							$merged[$fk] = $fv;
						}
					}
					// The date pattern says what the values record, so a new pattern sets the
					// category. A client that changes only the category (sending the old pattern
					// back) gets a pattern valid for the new category instead: whichever of the
					// two changed wins, the pattern when both did. A missing pattern comes from
					// the format name or the file's format.
					$this->ci->load->library('Date_formats');
					$stored_format = isset($doc['var_format']) && is_array($doc['var_format']) ? $doc['var_format'] : array();
					$stored_pattern = isset($stored_format['pattern']) ? $stored_format['pattern'] : null;
					$stored_category = isset($stored_format['category']) ? $stored_format['category'] : null;
					$pattern_changed = isset($v['pattern']) && $v['pattern'] !== $stored_pattern;
					$category_changed = array_key_exists('category', $v) && $v['category'] !== $stored_category;
					if (isset($v['pattern']) && Date_formats::pattern_category($v['pattern']) !== null
						&& ($pattern_changed || !$category_changed)
						&& Date_formats::normalize_category(isset($merged['category']) ? $merged['category'] : null) !== null) {
						$merged['category'] = Date_formats::pattern_category($v['pattern']);
					}
					if (Date_formats::normalize_category(isset($merged['category']) ? $merged['category'] : null) === null) {
						unset($merged['pattern']);
					} else {
						$with_name = $merged;
						$with_name['name'] = isset($update['field_format']) ? $update['field_format'] : $row['field_format'];
						$merged['pattern'] = Date_formats::effective_pattern($with_name);
					}
					unset($merged['precision'], $merged['display']);
					if ($merged) {
						$doc['var_format'] = $merged;
					} else {
						unset($doc['var_format']);
					}
					continue;
				}
				$doc[$k] = $v;
			}
			$update['doc'] = $doc;
		}

		$update = array_merge($update, $this->ci->Editor_variable_model->edit_stamp());
		$this->ci->Editor_variable_model->update_row($sid, $uid, $update);

		if ($missing_rows !== null) {
			$this->replace_missing($sid, $uid, $missing_rows);
		}

		if ($rename_map) {
			$this->ci->load->model('Editor_datafile_model');
			$this->ci->Editor_datafile_model->rewrite_csv_header($sid, $fid, $rename_map);
		}

		$new_wgt = array_key_exists('var_wgt_id', $update) ? (int) $update['var_wgt_id'] : $old_wgt;
		// Frequencies turned on: the stored stats have no frequencies until they are
		// recomputed. Turning them off needs no refresh (display only).
		$freq_turned_on = array_key_exists('show_freq', $update)
			&& (int) $update['show_freq'] === 1
			&& empty($row['show_freq']);
		if ($new_wgt !== $old_wgt || $freq_turned_on) {
			$this->ci->Editor_variable_stats_model->mark_stale($uid, $sid);
		}

		return $this->assemble($uid);
	}

	/**
	 * Merge documentation fields into leftover editor_variables.metadata without touching blob categories/stats.
	 * @deprecated Slice 8: dual-write removed; leftover blob is ignored for migrated projects.
	 */
	private function dual_write_blob_documentation($sid, $uid, array $patch, array $column_update)
	{
		return;
	}

	/**
	 * Data step 1 → 2: copy editor_variables.metadata into the variable tables and set
	 * data_version = 2 in the same transaction. Leaves the blob in place.
	 *
	 * Rows with an empty blob were written by the table store already and are left alone.
	 * A variable whose table rows already exist is not overwritten from its (older) blob
	 * unless `force` is set; the project is reported as failed instead.
	 *
	 * @param int $sid
	 * @param array $options dry_run (bool), force (bool), verify (bool, default true)
	 * @return array report; status is ok | skipped | failed
	 */
	public function migrate_project($sid, $options = array())
	{
		$sid = (int) $sid;
		$dry_run = !empty($options['dry_run']);
		$force = !empty($options['force']);
		$repersist = !empty($options['repersist']);
		if ($repersist) {
			$force = true;
		}
		$verify = !isset($options['verify']) || $options['verify'];
		$to_version = 2;

		$project = $this->ci->Editor_model->get_row($sid);
		if (!$project) {
			throw new Exception("PROJECT_NOT_FOUND: Project with ID $sid not found");
		}
		$from_version = $this->ci->Editor_model->get_data_version($sid);

		$report = array(
			'sid' => $sid,
			'from_version' => $from_version,
			'to_version' => $to_version,
			'data_version' => $from_version,
			'status' => 'ok',
			'reason' => $repersist ? 'repersist' : null,
			'dry_run' => $dry_run,
			'repersist' => $repersist,
		);

		if (!$repersist && $from_version >= $to_version) {
			$report['status'] = 'skipped';
			$report['reason'] = 'current';
			return $report;
		}

		if ($repersist && $from_version < $to_version) {
			$report['status'] = 'failed';
			$report['reason'] = 'not_migrated';
			$report['message'] = 'Project is below data_version ' . $to_version . '; run migrate_variables/project first';
			return $report;
		}

		if (!$this->ci->Editor_model->is_microdata_project_type($project['type'])) {
			$report['reason'] = 'not_applicable';
			if (!$dry_run) {
				$this->ci->Editor_model->set_data_version($sid, $to_version);
				$report['data_version'] = $to_version;
			}
			return $report;
		}

		// Every per-variable problem is decided here, before any write (review P0-12, P0-13,
		// F-40, F-42): weights that point outside the variable's file are dropped (warning);
		// a missing file id / name is taken from the blob (warning); a variable that still
		// cannot be stored (blob unreadable, no file / name, refused by persist) is "bad":
		// the project fails naming them, or with skip_bad they are left out and reported.
		$skip_bad = !empty($options['skip_bad']);
		$rows = $this->ci->Editor_variable_model->rows_with_blob($sid, true);
		$file_of = array();
		foreach ($rows as $row) {
			$fid = $row['fid'];
			if (($fid === null || $fid === '') && is_array($row['metadata'])) {
				$fid = isset($row['metadata']['fid']) ? $row['metadata']['fid'] : (isset($row['metadata']['file_id']) ? $row['metadata']['file_id'] : null);
			}
			$file_of[(int) $row['uid']] = $fid;
		}
		$payloads = array();
		$empty_blob = 0;
		$bad = array();
		$warnings = array();
		foreach ($rows as $row) {
			$uid = (int) $row['uid'];
			$label = $uid . (isset($row['name']) && $row['name'] !== null && $row['name'] !== '' ? ' (' . $row['name'] . ')' : '');
			if (!empty($row['blob_error'])) {
				$bad[] = array('uid' => $uid, 'name' => $row['name'], 'reason' => $row['blob_error']);
				continue;
			}
			if ($row['metadata'] === null) {
				$empty_blob++;
				continue;
			}
			$payload = $this->blob_row_to_payload($row);
			foreach (array('fid', 'name') as $key) {
				$row_value = $key === 'fid' ? $row['fid'] : $row['name'];
				if (($row_value === null || trim((string) $row_value) === '') && $payload[$key] !== null && trim((string) $payload[$key]) !== '') {
					$warnings[] = array('uid' => $uid, 'warning' => $key . '_from_blob', 'value' => $payload[$key]);
				}
			}
			if ($payload['fid'] === null || trim((string) $payload['fid']) === '' || $payload['name'] === null || trim((string) $payload['name']) === '') {
				$bad[] = array('uid' => $uid, 'name' => $row['name'], 'reason' => 'no data file or name in the row or the blob');
				continue;
			}
			if (!empty($payload['var_wgt_id'])) {
				$w = (int) $payload['var_wgt_id'];
				if ($w === (int) $uid) {
					$warnings[] = array('uid' => $uid, 'warning' => 'weight_dropped', 'value' => $w,
						'detail' => 'variable cannot be weighted by itself');
					$payload['var_wgt_id'] = 0;
				} elseif (!array_key_exists($w, $file_of) || (string) $file_of[$w] !== (string) $payload['fid']) {
					$warnings[] = array('uid' => $uid, 'warning' => 'weight_dropped', 'value' => $w,
						'detail' => array_key_exists($w, $file_of) ? 'weight is in another data file' : 'weight variable not in this project');
					$payload['var_wgt_id'] = 0;
				}
			}
			if (!isset($payload['categories_source'])) {
				// Original value labels (F-40): legacy blobs never stored them; their labels
				// are the best "as imported" record there is.
				$payload = $this->attach_categories_source($payload);
			}
			try {
				// The checks persist() makes before writing (duplicate codes, P0-7).
				$this->payload_to_categories($payload);
				$this->payload_to_frequencies($payload);
			} catch (Exception $e) {
				$bad[] = array('uid' => $uid, 'name' => $row['name'], 'reason' => $e->getMessage());
				continue;
			}
			$payloads[] = $payload;
		}

		$report += array(
			'variables' => count($payloads),
			'variables_empty_blob' => $empty_blob,
			'categories' => 0,
			'frequencies' => 0,
			'source_labels' => 0,
			'warning_count' => count($warnings),
			'warnings' => array_slice($warnings, 0, 50),
			'bad_count' => count($bad),
			'bad_variables' => array_slice($bad, 0, 50),
			'skipped_count' => 0,
			'diffs' => array(),
		);

		foreach ($payloads as $payload) {
			$report['categories'] += count($this->payload_to_categories($payload));
			$report['frequencies'] += count($this->payload_to_frequencies($payload));
			$report['source_labels'] += isset($payload['categories_source']) ? count($payload['categories_source']) : 0;
		}

		if ($bad && !$skip_bad) {
			$report['status'] = 'failed';
			$report['reason'] = 'bad_variables';
			$report['message'] = count($bad) . ' variable(s) cannot be stored; fix them or run with skip-bad (they stay in the old blob and are reported)';
			return $report;
		}
		$report['skipped_count'] = count($bad);

		if (!$force && $payloads) {
			$conflicts = $this->uids_with_table_rows($sid, array_column($payloads, 'uid'));
			if ($conflicts) {
				$report['status'] = 'failed';
				$report['reason'] = 'tables_not_empty';
				$report['conflict_count'] = count($conflicts);
				$report['conflict_uids'] = array_slice($conflicts, 0, 10);
				return $report;
			}
		}

		if ($dry_run) {
			return $report;
		}

		$this->ci->db->trans_begin();
		try {
			foreach ($payloads as $payload) {
				$this->persist($sid, (int) $payload['uid'], $payload);
			}

			if ($verify && $payloads) {
				$assembled = $this->assembleMany(array_column($payloads, 'uid'));
				foreach ($payloads as $payload) {
					$uid = (int) $payload['uid'];
					$got = isset($assembled[$uid]) ? $assembled[$uid] : array();
					$diff = $this->diff_blob_vs_assemble($payload, $got);
					if ($diff) {
						$report['diffs'][] = $diff;
						if (count($report['diffs']) >= 10) {
							break;
						}
					}
				}
				if ($report['diffs']) {
					$this->ci->db->trans_rollback();
					$report['status'] = 'failed';
					$report['reason'] = 'verify_diff';
					return $report;
				}
			}

			if (!$repersist) {
				$this->ci->Editor_model->set_data_version($sid, $to_version);
			}

			// F-50: drop a stale project-level variables key left in study metadata
			// (JSON import already unsets it; upgrade must too so export / AI review stay clean).
			$meta = $this->ci->Editor_model->get_metadata($sid);
			if (is_array($meta) && array_key_exists('variables', $meta)) {
				unset($meta['variables']);
				$this->ci->db->where('id', $sid);
				$this->ci->db->update('editor_projects', array(
					'metadata' => $this->ci->Editor_model->encode_metadata($meta),
				));
			}

			if ($this->ci->db->trans_status() === false) {
				throw new Exception('VARIABLES_MIGRATE_TX: database transaction failed');
			}
			$this->ci->db->trans_commit();
		} catch (Exception $e) {
			$this->ci->db->trans_rollback();
			throw $e;
		}

		$report['data_version'] = $to_version;
		return $report;
	}

	/**
	 * Data step 2 → 3: move missing-value declarations into variable_missing.
	 *
	 * Copies editor_variables.missing_codes and codes of categories flagged is_missing
	 * (deduplicated, Stata letters as kind=extended), verifies that every old code is
	 * still declared, then clears the old stores (missing_codes, categories.is_missing,
	 * the unused user_missings) and sets data_version = 3, all in one transaction.
	 * Columns are dropped later, once every project is at 3.
	 *
	 * @return array report (same shape as migrate_project)
	 */
	public function migrate_missing_v3($sid, $options = array())
	{
		$sid = (int) $sid;
		$dry_run = !empty($options['dry_run']);
		$to_version = 3;
		$project = $this->ci->Editor_model->get_row($sid);
		if (!$project) {
			throw new Exception("PROJECT_NOT_FOUND: Project with ID $sid not found");
		}
		$from_version = $this->ci->Editor_model->get_data_version($sid);
		$report = array(
			'sid' => $sid,
			'from_version' => $from_version,
			'to_version' => $to_version,
			'data_version' => $from_version,
			'status' => 'ok',
			'reason' => null,
			'dry_run' => $dry_run,
		);
		if ($from_version >= $to_version) {
			$report['status'] = 'skipped';
			$report['reason'] = 'current';
			return $report;
		}
		if ($from_version < 2) {
			$report['status'] = 'failed';
			$report['reason'] = 'not_migrated';
			return $report;
		}
		if (!$this->ci->Editor_model->is_microdata_project_type($project['type'])) {
			$report['reason'] = 'not_applicable';
			if (!$dry_run) {
				$this->ci->Editor_model->set_data_version($sid, $to_version);
				$report['data_version'] = $to_version;
			}
			return $report;
		}

		$this->ci->db->select('uid, field_dtype, missing_codes');
		$this->ci->db->where('sid', $sid);
		$vars = $this->ci->db->get('editor_variables')->result_array();
		$flagged = array();
		$this->ci->db->select('variable_uid, value');
		$this->ci->db->where('sid', $sid);
		$this->ci->db->where('is_missing', 1);
		foreach ($this->ci->db->get('variable_categories')->result_array() as $c) {
			$flagged[(int) $c['variable_uid']][] = $c['value'];
		}

		$plan = array();
		$old_codes = 0;
		foreach ($vars as $v) {
			$uid = (int) $v['uid'];
			$codes = array();
			if (!empty($v['missing_codes'])) {
				$decoded = json_decode($v['missing_codes'], true);
				if (is_array($decoded)) {
					$codes = $decoded;
				}
			}
			$cats = isset($flagged[$uid]) ? $flagged[$uid] : array();
			if (!$codes && !$cats) {
				continue;
			}
			$old_codes += count($codes) + count($cats);
			$plan[$uid] = array(
				'dtype' => $v['field_dtype'],
				'old' => array_merge($codes, $cats),
				'rows' => self::normalize_missing(array('values' => $codes), $v['field_dtype'], $cats),
			);
		}
		$report['variables'] = count($vars);
		$report['variables_with_missing'] = count($plan);
		$report['old_codes'] = $old_codes;
		$report['diffs'] = array();
		if ($dry_run) {
			return $report;
		}

		$this->ci->db->trans_begin();
		try {
			$added = 0;
			foreach ($plan as $uid => $p) {
				$added += $this->ci->Editor_variable_missing_model->add_rows($uid, $sid, $p['rows']);
			}
			// Verify: every old code is declared now.
			$now = $this->ci->Editor_variable_missing_model->list_for_uids(array_keys($plan));
			foreach ($plan as $uid => $p) {
				$rows = isset($now[$uid]) ? $now[$uid] : array();
				foreach ($p['old'] as $code) {
					$key = self::canonical_code($code, $p['dtype']);
					if ($key === null || $key === '' || $key === '.' || strcasecmp($key, 'sysmiss') === 0) {
						continue;
					}
					if (!self::is_missing_code($key, $rows)) {
						$report['diffs'][] = array('uid' => $uid, 'code' => (string) $code);
					}
				}
			}
			if ($report['diffs']) {
				$this->ci->db->trans_rollback();
				$report['status'] = 'failed';
				$report['reason'] = 'verify_diff';
				$report['diffs'] = array_slice($report['diffs'], 0, 10);
				return $report;
			}
			$report['declarations_added'] = $added;

			$this->ci->db->where('sid', $sid);
			$this->ci->db->update('editor_variables', array('missing_codes' => null, 'user_missings' => null));
			$this->ci->db->where('sid', $sid);
			$this->ci->db->update('variable_categories', array('is_missing' => 0));
			$this->ci->Editor_model->set_data_version($sid, $to_version);

			if ($this->ci->db->trans_status() === false) {
				throw new Exception('VARIABLES_MISSING_V3_TX: database transaction failed');
			}
			$this->ci->db->trans_commit();
		} catch (Exception $e) {
			$this->ci->db->trans_rollback();
			throw $e;
		}
		$report['data_version'] = $to_version;
		return $report;
	}

	/**
	 * Variables that already have rows in any variable table.
	 *
	 * @param int $sid
	 * @param int[] $uids
	 * @return int[]
	 */
	private function uids_with_table_rows($sid, array $uids)
	{
		$found = array();
		foreach (array('variable_stats', 'variable_categories', 'variable_frequencies', 'variable_categories_source', 'variable_missing') as $table) {
			foreach (array_chunk(array_map('intval', $uids), 1000) as $chunk) {
				$this->ci->db->distinct();
				$this->ci->db->select('variable_uid');
				$this->ci->db->where('sid', (int) $sid);
				$this->ci->db->where_in('variable_uid', $chunk);
				foreach ($this->ci->db->get($table)->result_array() as $row) {
					$found[(int) $row['variable_uid']] = true;
				}
			}
		}
		$out = array_keys($found);
		sort($out);
		return $out;
	}

	private function blob_row_to_payload(array $row)
	{
		$payload = (isset($row['metadata']) && is_array($row['metadata'])) ? $row['metadata'] : array();
		// The row wins; a row that lost its file id / name / vid falls back to the blob (F-42).
		$blank = function ($v) {
			return $v === null || trim((string) $v) === '';
		};
		$blob_fid = isset($payload['fid']) ? $payload['fid'] : (isset($payload['file_id']) ? $payload['file_id'] : null);
		$payload['uid'] = (int) $row['uid'];
		$payload['sid'] = (int) $row['sid'];
		$payload['fid'] = $blank($row['fid']) ? $blob_fid : $row['fid'];
		$payload['file_id'] = $payload['fid'];
		$payload['vid'] = $blank($row['vid']) ? (isset($payload['vid']) ? $payload['vid'] : $row['vid']) : $row['vid'];
		$payload['name'] = $blank($row['name']) ? (isset($payload['name']) ? $payload['name'] : $row['name']) : $row['name'];
		$payload['labl'] = isset($row['labl']) ? $row['labl'] : '';
		if (isset($row['sort_order'])) {
			$payload['sort_order'] = (int) $row['sort_order'];
		}
		if (empty($payload['var_wgt_id']) && !empty($row['var_wgt_id'])) {
			$payload['var_wgt_id'] = (int) $row['var_wgt_id'];
		}
		return $payload;
	}

	private function extract_source_labels(array $payload)
	{
		$from_catgry = array();
		if (isset($payload['var_catgry']) && is_array($payload['var_catgry'])) {
			foreach ($payload['var_catgry'] as $cat) {
				if (!isset($cat['value'])) {
					continue;
				}
				$labl = isset($cat['labl']) ? trim((string) $cat['labl']) : '';
				if ($labl === '') {
					continue;
				}
				$key = self::value_key($cat['value']);
				if ($key === null) {
					continue;
				}
				$from_catgry[] = array('value' => $key, 'labl' => $cat['labl']);
			}
		}
		if ($from_catgry) {
			return $from_catgry;
		}
		$from_labels = array();
		if (isset($payload['var_catgry_labels']) && is_array($payload['var_catgry_labels'])) {
			foreach ($payload['var_catgry_labels'] as $cat) {
				if (!isset($cat['value'])) {
					continue;
				}
				$labl = isset($cat['labl']) ? trim((string) $cat['labl']) : '';
				if ($labl === '') {
					continue;
				}
				$key = self::value_key($cat['value']);
				if ($key === null) {
					continue;
				}
				$from_labels[] = array('value' => $key, 'labl' => $cat['labl']);
			}
		}
		return $from_labels;
	}

	/**
	 * Compare blob payload vs assemble on identity, labels, frequencies, and sum stats.
	 * Allowlist: uid/sid/sort_order, var_catgry_labels, derived percent, sum_stats_options, update_required.
	 *
	 * @return array|null mismatch or null if ok
	 */
	/**
	 * Drop the counts, keeping the authored part, for comparing a variable whose frequency
	 * list was refused.
	 */
	private function strip_freq_for_diff(array $rows)
	{
		foreach ($rows as $key => $row) {
			unset($row['freq'], $row['freq_wgtd']);
			$rows[$key] = $row;
		}
		return $rows;
	}

	private function diff_blob_vs_assemble(array $blob, array $assembled)
	{
		$name = isset($blob['name']) ? $blob['name'] : '';
		$fields = array();
		foreach (array('name', 'labl', 'vid') as $key) {
			$a = isset($blob[$key]) ? (string) $blob[$key] : '';
			$b = isset($assembled[$key]) ? (string) $assembled[$key] : '';
			if ($a !== $b) {
				$fields[$key] = array('blob' => $a, 'assembled' => $b);
			}
		}
		$fid_a = isset($blob['fid']) ? $blob['fid'] : (isset($blob['file_id']) ? $blob['file_id'] : '');
		$fid_b = isset($assembled['fid']) ? $assembled['fid'] : '';
		if ((string) $fid_a !== (string) $fid_b) {
			$fields['fid'] = array('blob' => $fid_a, 'assembled' => $fid_b);
		}

		$wgt_a = !empty($blob['var_wgt_id']) ? (int) $blob['var_wgt_id'] : 0;
		$wgt_b = !empty($assembled['var_wgt_id']) ? (int) $assembled['var_wgt_id'] : 0;
		if ($wgt_a !== $wgt_b) {
			$fields['var_wgt_id'] = array('blob' => $wgt_a, 'assembled' => $wgt_b);
		}

		// A refused frequency list is a decision, not data loss, so it is not a mismatch.
		// The blob's own labels are still expected to survive.
		if (!empty($assembled['frequencies_skipped_reason'])) {
			$cats_a = $this->strip_freq_for_diff($this->expected_catgry_from_blob($blob));
			$cats_b = $this->strip_freq_for_diff(
				$this->normalize_catgry_for_diff(isset($assembled['var_catgry']) ? $assembled['var_catgry'] : array())
			);
			$cats_a = array_intersect_key($cats_a, $cats_b);
		} else {
			$cats_a = $this->expected_catgry_from_blob($blob);
			$cats_b = $this->normalize_catgry_for_diff(isset($assembled['var_catgry']) ? $assembled['var_catgry'] : array());
		}
		if ($cats_a !== $cats_b) {
			$fields['var_catgry'] = $this->assoc_diff($cats_a, $cats_b);
		}

		$opts = $this->default_show_options($blob);
		if (isset($blob['sum_stats_options']) && is_array($blob['sum_stats_options'])) {
			$opts = array_merge($opts, $blob['sum_stats_options']);
		}
		$blob_stats = isset($blob['var_sumstat']) && is_array($blob['var_sumstat']) ? $blob['var_sumstat'] : array();
		$stats_a = $this->normalize_sumstat_for_diff($this->filter_sum_stats($blob_stats, $opts));
		$stats_b = $this->normalize_sumstat_for_diff(isset($assembled['var_sumstat']) ? $assembled['var_sumstat'] : array());
		if ($stats_a !== $stats_b) {
			$fields['var_sumstat'] = $this->assoc_diff($stats_a, $stats_b);
		}

		if (!$fields) {
			return null;
		}
		return array('name' => $name, 'uid' => isset($blob['uid']) ? $blob['uid'] : null, 'fields' => $fields);
	}

	private function expected_catgry_from_blob(array $blob)
	{
		// Match persist: authored categories only, plus frequencies that carry a numeric freq.
		$out = array();
		foreach ($this->payload_to_categories($blob) as $row) {
			$key = $row['value'];
			$out[$key] = array(
				'labl' => isset($row['labl']) ? (string) $row['labl'] : '',
				'freq' => null,
				'freq_wgtd' => null,
			);
		}
		foreach ($this->payload_to_frequencies($blob) as $row) {
			$key = $row['value'];
			if (!isset($out[$key])) {
				$out[$key] = array('labl' => '', 'freq' => null, 'freq_wgtd' => null);
			}
			$out[$key]['freq'] = is_numeric($row['freq']) ? (int) $row['freq'] : $row['freq'];
			if (isset($row['freq_wgtd']) && $row['freq_wgtd'] !== null) {
				$out[$key]['freq_wgtd'] = is_numeric($row['freq_wgtd'])
					? round((float) $row['freq_wgtd'], 4)
					: $row['freq_wgtd'];
			}
		}
		ksort($out);
		return $out;
	}

	private function normalize_catgry_for_diff($cats)
	{
		if (!is_array($cats)) {
			return array();
		}
		$out = array();
		foreach ($cats as $cat) {
			if (!is_array($cat) || !isset($cat['value'])) {
				continue;
			}
			$key = self::canonical_code($cat['value']);
			if ($key === null) {
				continue;
			}
			$freq = null;
			$freq_wgtd = null;
			if (isset($cat['stats']) && is_array($cat['stats'])) {
				foreach ($cat['stats'] as $stat) {
					if (!isset($stat['type']) || $stat['type'] !== 'freq') {
						continue;
					}
					if (!empty($stat['wgtd'])) {
						$freq_wgtd = is_numeric($stat['value']) ? round((float) $stat['value'], 4) : $stat['value'];
					} else {
						$freq = is_numeric($stat['value']) ? (int) $stat['value'] : $stat['value'];
					}
				}
			}
			$out[$key] = array(
				'labl' => isset($cat['labl']) ? (string) $cat['labl'] : '',
				'freq' => $freq,
				'freq_wgtd' => $freq_wgtd,
			);
		}
		ksort($out);
		return $out;
	}

	private function assoc_diff(array $a, array $b)
	{
		$out = array();
		$keys = array_unique(array_merge(array_keys($a), array_keys($b)));
		sort($keys);
		foreach ($keys as $key) {
			$left = isset($a[$key]) ? $a[$key] : null;
			$right = isset($b[$key]) ? $b[$key] : null;
			if ($left !== $right) {
				$out[$key] = array('blob' => $left, 'assembled' => $right);
			}
		}
		return $out;
	}

	private function normalize_sumstat_for_diff($stats)
	{
		if (!is_array($stats)) {
			return array();
		}
		$out = array();
		foreach ($stats as $stat) {
			if (!is_array($stat) || !isset($stat['type'])) {
				continue;
			}
			if (isset($stat['value']) && ($stat['value'] === '' || $stat['value'] === 'None')) {
				continue;
			}
			$key = $stat['type'] . (empty($stat['wgtd']) ? '' : '_wgtd');
			$val = isset($stat['value']) ? $stat['value'] : null;
			if (is_numeric($val)) {
				// Relative sig-figs so large means/stdevs (1e19) don't fail verify on ulp noise.
				$val = sprintf('%.12g', (float) $val);
			}
			$out[$key] = $val;
		}
		ksort($out);
		return $out;
	}

	public function default_show_options(array $variable)
	{
		$data_type = '';
		if (isset($variable['var_format']['type'])) {
			$data_type = $variable['var_format']['type'];
		} elseif (isset($variable['field_dtype'])) {
			$data_type = $variable['field_dtype'];
		}
		$var_intrvl = null;
		if (isset($variable['var_intrvl'])) {
			$var_intrvl = $variable['var_intrvl'];
		} elseif (isset($variable['interval_type'])) {
			$var_intrvl = $variable['interval_type'];
		}
		$has_labels = $this->payload_has_labels($variable);
		$enable_freq = $has_labels;

		$numeric = array('wgt' => true, 'freq' => $enable_freq, 'missing' => true, 'vald' => true, 'invd' => true, 'min' => true, 'max' => true, 'mean' => true, 'mean_wgt' => true, 'stdev' => true, 'stdev_wgt' => true);
		$character = array('wgt' => false, 'freq' => $enable_freq, 'missing' => true, 'vald' => true, 'invd' => true, 'min' => false, 'max' => false, 'mean' => false, 'mean_wgt' => false, 'stdev' => false, 'stdev_wgt' => false);
		$date = array('wgt' => false, 'freq' => $enable_freq, 'missing' => true, 'vald' => true, 'invd' => true, 'min' => true, 'max' => true, 'mean' => false, 'mean_wgt' => false, 'stdev' => false, 'stdev_wgt' => false);

		if ($data_type === 'numeric') {
			return $numeric;
		}
		if ($data_type === 'date') {
			return $date;
		}
		return $character;
	}

	private function assemble_from_parts(array $row, $stats, array $categories, array $frequencies, array $missing_rows = array())
	{
		$out = array(
			'uid' => (int) $row['uid'],
			'sid' => (int) $row['sid'],
			'fid' => $row['fid'],
			'file_id' => $row['fid'],
			'vid' => $row['vid'],
			'name' => $row['name'],
			'labl' => $row['labl'],
			'var_intrvl' => $row['interval_type'] !== null && $row['interval_type'] !== '' ? $row['interval_type'] : null,
			'var_dcml' => $row['var_dcml'],
			'var_wgt' => !empty($row['is_weight']) ? 1 : 0,
			'is_key' => (int) $row['is_key'],
			'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : 0,
		);

		if (!empty($row['var_wgt_id'])) {
			$out['var_wgt_id'] = (int) $row['var_wgt_id'];
		}

		$var_format = array();
		if (!empty($row['field_dtype'])) {
			$var_format['type'] = $row['field_dtype'];
		}
		if (!empty($row['field_format'])) {
			$var_format['name'] = $row['field_format'];
		}
		if (!empty($row['doc']['var_format']) && is_array($row['doc']['var_format'])) {
			$var_format = array_merge($row['doc']['var_format'], $var_format);
		}
		// Read-only, not stored: the pattern the file's own format stands for, so the editor
		// can tell when export keeps that format (Date_formats::export_formats).
		if (!empty($var_format['source_name'])) {
			$this->ci->load->library('Date_formats');
			$source_category = !empty($var_format['source_category']) ? $var_format['source_category'] : null;
			$source_pattern = Date_formats::pattern_from_format($var_format['source_name'], $source_category);
			if ($source_pattern !== null) {
				$var_format['source_pattern'] = $source_pattern;
			}
		}
		// Variables stored by earlier versions: show the pattern their settings stand for.
		if (!empty($var_format['category']) && empty($var_format['pattern'])) {
			$this->ci->load->library('Date_formats');
			$var_format['pattern'] = Date_formats::effective_pattern($var_format);
			unset($var_format['precision'], $var_format['display']);
		}
		if ($var_format) {
			$out['var_format'] = $var_format;
		}

		$out['sum_stats_options'] = $this->show_to_sum_stats_options($row);

		if (is_array($stats) && !empty($stats['sum_stats'])) {
			$out['var_sumstat'] = $this->filter_sum_stats($stats['sum_stats'], $out['sum_stats_options']);
		}
		if (is_array($stats) && ($stats['min_value'] !== null || $stats['max_value'] !== null)) {
			$out['var_valrng'] = array(
				'range' => array(
					'min' => $stats['min_value'],
					'max' => $stats['max_value'],
				),
			);
		}
		if (is_array($stats)) {
			$out['update_required'] = !empty($stats['is_stale']) ? 1 : 0;
			// How much the variable holds versus how much is documented, and why there is
			// no distribution. Reported even — especially — when frequencies were skipped.
			if (isset($stats['distinct_value_count'])) {
				$out['distinct_value_count'] = (int) $stats['distinct_value_count'];
			}
			if (isset($stats['labelled_value_count'])) {
				$out['labelled_value_count'] = (int) $stats['labelled_value_count'];
			}
			if (isset($stats['sysmiss_count']) && $stats['sysmiss_count'] !== null) {
				$out['sysmiss_count'] = (int) $stats['sysmiss_count'];
			}
			if (array_key_exists('frequencies_skipped_reason', $stats)) {
				$out['frequencies_skipped_reason'] = $stats['frequencies_skipped_reason'] !== null
					&& $stats['frequencies_skipped_reason'] !== ''
					? (string) $stats['frequencies_skipped_reason']
					: null;
			}
		}

		$freq_by_value = array();
		$freq_total = 0;
		foreach ($frequencies as $f) {
			$freq_by_value[$f['value']] = $f;
			$freq_total += (int) $f['freq'];
		}

		$catgry = array();
		$used = array();
		// Missing flags and the ".a" spelling come from the declarations (variable_missing).
		foreach ($categories as $cat) {
			$item = array(
				'value' => self::display_code($cat['value'], $missing_rows),
				'labl' => isset($cat['labl']) ? $cat['labl'] : '',
			);
			if (!empty($cat['txt'])) {
				$item['txt'] = $cat['txt'];
			}
			if (self::is_missing_code($cat['value'], $missing_rows)) {
				$item['is_missing'] = 1;
			}
			if (isset($freq_by_value[$cat['value']])) {
				$item['stats'] = $this->freq_stats($freq_by_value[$cat['value']], $freq_total);
			}
			$catgry[] = $item;
			$used[$cat['value']] = true;
		}

		$tail = array();
		foreach ($freq_by_value as $value => $f) {
			if (isset($used[$value])) {
				continue;
			}
			$item = array(
				'value' => self::display_code($value, $missing_rows),
				'stats' => $this->freq_stats($f, $freq_total),
			);
			if (self::is_missing_code($value, $missing_rows)) {
				$item['is_missing'] = 1;
			}
			$tail[] = $item;
		}
		usort($tail, function ($a, $b) {
			return strcmp((string) $a['value'], (string) $b['value']);
		});
		$out['var_catgry'] = array_merge($catgry, $tail);

		$labels = array();
		foreach ($categories as $cat) {
			$labels[] = array(
				'value' => self::display_code($cat['value'], $missing_rows),
				'labl' => isset($cat['labl']) ? $cat['labl'] : '',
			);
		}
		if ($labels) {
			$out['var_catgry_labels'] = $labels;
		}

		if ($missing_rows) {
			$out['var_invalrng'] = self::missing_to_invalrng($missing_rows);
		}

		// Original value labels (variable_categories_source) for JSON round trip (P2-13).
		$source_rows = $this->ci->Editor_variable_category_model->list_source_labels((int) $row['uid']);
		if ($source_rows) {
			$source = array();
			foreach ($source_rows as $src) {
				if (!isset($src['value'])) {
					continue;
				}
				$source[] = array(
					'value' => $src['value'],
					'labl' => isset($src['labl']) ? $src['labl'] : '',
				);
			}
			if ($source) {
				$out['categories_source'] = $source;
			}
		}

		if (!empty($row['doc']) && is_array($row['doc'])) {
			$internal = array(
				'uid', 'sid', 'fid', 'file_id', 'vid', 'created', 'changed',
				'created_by', 'changed_by', 'created_utc', 'changed_utc', 'sort_order',
			);
			foreach ($row['doc'] as $k => $v) {
				if ($k === 'var_format' || in_array($k, $internal, true)) {
					continue;
				}
				if (!array_key_exists($k, $out)) {
					$out[$k] = $v;
				}
			}
		}

		return $out;
	}

	private function freq_stats(array $f, $total)
	{
		$stats = array(
			array('type' => 'freq', 'value' => (int) $f['freq']),
		);
		if ($total > 0) {
			$stats[] = array('type' => 'percent', 'value' => ((int) $f['freq'] / $total) * 100);
		}
		if (isset($f['freq_wgtd']) && $f['freq_wgtd'] !== null) {
			$stats[] = array('type' => 'freq', 'value' => $f['freq_wgtd'], 'wgtd' => 'wgtd');
		}
		return $stats;
	}

	private function filter_sum_stats(array $sum_stats, array $options)
	{
		$out = array();
		foreach ($sum_stats as $stat) {
			if (!isset($stat['type'])) {
				continue;
			}
			$type = $stat['type'];
			if (isset($options[$type]) && !$options[$type]) {
				continue;
			}
			$out[] = $stat;
		}
		return $out;
	}

	private function show_to_sum_stats_options(array $row)
	{
		$out = array();
		foreach (self::$show_keys as $col => $opt) {
			$out[$opt] = !empty($row[$col]);
		}
		return $out;
	}

	private function payload_to_row($sid, $fid, array $payload, $show_freq = null)
	{
		$defaults = $this->default_show_options($payload);
		if (isset($payload['sum_stats_options']) && is_array($payload['sum_stats_options'])) {
			$defaults = array_merge($defaults, $payload['sum_stats_options']);
		}
		if ($show_freq !== null) {
			$defaults['freq'] = (int) $show_freq ? 1 : 0;
		}

		$dtype = '';
		if (isset($payload['var_format']['type'])) {
			$dtype = $payload['var_format']['type'];
		} elseif (isset($payload['field_dtype'])) {
			$dtype = $payload['field_dtype'];
		}

		$var_wgt_id = 0;
		if ($dtype !== 'character' && isset($payload['var_wgt_id'])) {
			$raw = $payload['var_wgt_id'];
			if (is_numeric($raw) && (int) $raw > 0) {
				$var_wgt_id = (int) $raw;
			}
		}

		$interval = isset($payload['var_intrvl']) ? $payload['var_intrvl'] : (isset($payload['interval_type']) ? $payload['interval_type'] : null);
		if ($interval === '') {
			$interval = null;
		}

		$row = array(
			'sid' => (int) $sid,
			'fid' => $fid,
			'vid' => isset($payload['vid']) ? $payload['vid'] : '',
			'name' => trim((string) $payload['name']),
			'labl' => isset($payload['labl']) ? trim((string) $payload['labl']) : '',
			'sort_order' => isset($payload['sort_order']) ? (int) $payload['sort_order'] : 0,
			'is_weight' => !empty($payload['var_wgt']) ? 1 : 0,
			'is_key' => !empty($payload['is_key']) ? 1 : 0,
			'field_dtype' => $dtype !== '' ? $dtype : null,
			'field_format' => isset($payload['var_format']['name']) ? $payload['var_format']['name'] : (isset($payload['field_format']) ? $payload['field_format'] : null),
			'var_wgt_id' => $var_wgt_id,
			'interval_type' => $interval,
			'var_dcml' => isset($payload['var_dcml']) ? $payload['var_dcml'] : null,
			'doc' => $this->payload_to_doc($payload),
		);
		foreach (self::$show_keys as $col => $opt) {
			$row[$col] = !empty($defaults[$opt]) ? 1 : 0;
		}
		return $row;
	}

	private function payload_to_doc(array $payload)
	{
		$skip = array(
			'uid', 'sid', 'fid', 'file_id', 'vid', 'name', 'labl', 'sort_order',
			'var_intrvl', 'interval_type', 'var_dcml', 'var_wgt', 'is_key', 'var_wgt_id',
			'var_format', 'field_dtype', 'field_format', 'sum_stats_options',
			'var_sumstat', 'var_valrng', 'var_invalrng', 'var_catgry', 'var_catgry_labels',
			'categories_source', 'metadata', 'update_required', 'user_missings',
			'is_weight', 'var_wgt_id_vid',
			'created', 'changed', 'created_by', 'changed_by',
			'created_utc', 'changed_utc',
			'show_wgt', 'show_freq', 'show_missing', 'show_vald', 'show_invd',
			'show_min', 'show_max', 'show_mean', 'show_mean_wgt', 'show_stdev', 'show_stdev_wgt',
			'missing_codes', 'doc', 'name_auto', 'labl_auto',
			// Computed by assemble(); stored in variable_stats, not documentation (P2-8).
			'frequencies_skipped_reason', 'distinct_value_count', 'labelled_value_count',
			'sysmiss_count', 'category_count', 'is_stale',
		);
		$doc = array();
		foreach ($payload as $k => $v) {
			if (in_array($k, $skip, true)) {
				continue;
			}
			$doc[$k] = $this->trim_text_value($v);
		}
		if (isset($payload['var_format']) && is_array($payload['var_format'])) {
			$extra = $payload['var_format'];
			// source_pattern is computed on read (assemble), never stored.
			unset($extra['type'], $extra['name'], $extra['source_pattern']);
			if ($extra) {
				$doc['var_format'] = $this->trim_text_value($extra);
			}
		}
		return $doc ? $doc : null;
	}

	/**
	 * Trim leading and trailing whitespace on text, including nested documentation.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	private function trim_text_value($value)
	{
		if (is_string($value)) {
			return trim($value);
		}
		if (is_array($value)) {
			foreach ($value as $k => $item) {
				$value[$k] = $this->trim_text_value($item);
			}
		}
		return $value;
	}

	private function payload_to_stats(array $payload)
	{
		$has = isset($payload['var_sumstat'])
			|| isset($payload['var_valrng'])
			|| isset($payload['distinct_value_count']);
		if (!$has) {
			return null;
		}
		$out = array();
		if (isset($payload['var_sumstat'])) {
			$out['sum_stats'] = $payload['var_sumstat'];
		}
		// How many distinct values the data holds and how many of them are labelled. Kept
		// even when no frequencies were computed — that is exactly when the editor needs
		// them, to show what it skipped and offer to compute it.
		if (isset($payload['distinct_value_count'])) {
			$out['distinct_value_count'] = (int) $payload['distinct_value_count'];
		}
		if (isset($payload['labelled_value_count'])) {
			$out['labelled_value_count'] = (int) $payload['labelled_value_count'];
		}
		// System missing cases: from the stats service, or from a "Sysmiss" category row
		// in imported DDI / JSON (never stored as a frequency; see payload_to_frequencies).
		$sysmiss = self::payload_sysmiss_count($payload);
		if ($sysmiss !== null) {
			$out['sysmiss_count'] = $sysmiss;
		}
		if (array_key_exists('frequencies_skipped_reason', $payload)) {
			$out['frequencies_skipped_reason'] = $payload['frequencies_skipped_reason'] !== null
				? (string) $payload['frequencies_skipped_reason']
				: null;
		}
		if (isset($payload['var_valrng']['range']['min'])) {
			$out['min_value'] = self::numeric_to_stored_string($payload['var_valrng']['range']['min']);
		}
		if (isset($payload['var_valrng']['range']['max'])) {
			$out['max_value'] = self::numeric_to_stored_string($payload['var_valrng']['range']['max']);
		}
		$out['is_stale'] = !empty($payload['update_required']) ? 1 : 0;
		$out['source'] = 'imported';
		return $out;
	}

	private function payload_to_categories(array $payload)
	{
		$source = array();
		if (isset($payload['var_catgry_labels']) && is_array($payload['var_catgry_labels']) && $payload['var_catgry_labels']) {
			$source = $payload['var_catgry_labels'];
		} elseif (isset($payload['var_catgry']) && is_array($payload['var_catgry'])) {
			$source = $payload['var_catgry'];
		}
		$dtype = self::payload_dtype($payload);
		// Labels rebuilt on import often omit txt; the description stays on var_catgry.
		$txt_by_key = array();
		if (isset($payload['var_catgry']) && is_array($payload['var_catgry'])) {
			foreach ($payload['var_catgry'] as $cat) {
				if (!isset($cat['value']) || !isset($cat['txt']) || trim((string) $cat['txt']) === '') {
					continue;
				}
				$key = self::canonical_code($cat['value'], $dtype);
				if ($key !== null) {
					$txt_by_key[$key] = $cat['txt'];
				}
			}
		}
		$rows = array();
		$seen = array(); // value key => index in $rows
		$order = 0;
		foreach ($source as $cat) {
			if (!isset($cat['value'])) {
				continue;
			}
			$key = self::canonical_code($cat['value'], $dtype);
			if ($key === null) {
				continue;
			}
			// Missing flags are not stored on categories; see payload_to_missing().
			$cat_labl = isset($cat['labl']) ? trim((string) $cat['labl']) : '';
			if (strlen($cat_labl) > 300) {
				throw new Exception('Category label cannot be longer than 300 characters.');
			}
			$txt = isset($cat['txt']) ? $cat['txt'] : null;
			if (($txt === null || trim((string) $txt) === '') && isset($txt_by_key[$key])) {
				$txt = $txt_by_key[$key];
			}
			$row = array(
				'value' => $key,
				'labl' => $cat_labl,
				'txt' => $txt,
				'sort_order' => $order,
			);
			// Exchange formats merge labels and frequencies into one var_catgry list. Only the
			// authored part belongs here; the rest is already in variable_frequencies.
			if (!Editor_variable_category_model::has_authored_content($row)) {
				continue;
			}
			// "1" and "1.0" are the same code. The same label twice is merged; two different
			// labels for one code are refused rather than one silently dropped (P0-7).
			if (isset($seen[$key])) {
				$first = $rows[$seen[$key]];
				if (trim((string) $first['labl']) !== trim((string) $row['labl'])
					|| trim((string) $first['txt']) !== trim((string) $row['txt'])) {
					throw new Exception('VARIABLE_PERSIST_FAILED: variable ' . (isset($payload['name']) ? trim((string) $payload['name']) : '')
						. ': value ' . $key . ' has two different labels ("' . $first['labl'] . '" and "' . $row['labl'] . '")');
				}
				continue;
			}
			$seen[$key] = count($rows);
			$rows[] = $row;
			$order++;
		}
		return $rows;
	}

	/**
	 * Missing declarations carried by an exchange payload: var_invalrng (values, ranges)
	 * plus codes flagged missing on var_catgry / var_catgry_labels (DDI catgry@missing="Y",
	 * JSON is_missing).
	 */
	private function payload_to_missing(array $payload)
	{
		$flagged = array();
		foreach (array('var_catgry', 'var_catgry_labels') as $list) {
			if (!isset($payload[$list]) || !is_array($payload[$list])) {
				continue;
			}
			foreach ($payload[$list] as $cat) {
				if (!isset($cat['value'], $cat['is_missing'])) {
					continue;
				}
				$m = $cat['is_missing'];
				if ($m === true || $m === 1 || $m === '1' || $m === 'Y' || $m === 'y') {
					$flagged[] = $cat['value'];
				}
			}
		}
		$inval = isset($payload['var_invalrng']) && is_array($payload['var_invalrng']) ? $payload['var_invalrng'] : null;
		return self::normalize_missing($inval, self::payload_dtype($payload), $flagged);
	}

	/**
	 * System missing count carried by a payload: `sysmiss_count` from the stats service,
	 * else the unweighted freq of a "Sysmiss" category (DDI / JSON exports), else null.
	 */
	private static function payload_sysmiss_count(array $payload)
	{
		if (isset($payload['sysmiss_count']) && is_numeric($payload['sysmiss_count'])) {
			return (int) $payload['sysmiss_count'];
		}
		foreach (isset($payload['var_catgry']) && is_array($payload['var_catgry']) ? $payload['var_catgry'] : array() as $cat) {
			if (!isset($cat['value']) || strcasecmp(trim((string) $cat['value']), 'sysmiss') !== 0) {
				continue;
			}
			foreach (isset($cat['stats']) && is_array($cat['stats']) ? $cat['stats'] : array() as $st) {
				if (isset($st['type']) && $st['type'] === 'freq' && empty($st['wgtd']) && is_numeric($st['value'])) {
					return (int) $st['value'];
				}
			}
		}
		return null;
	}

	private static function payload_dtype(array $payload)
	{
		if (isset($payload['var_format']['type']) && $payload['var_format']['type'] !== '') {
			return $payload['var_format']['type'];
		}
		if (isset($payload['field_dtype']) && $payload['field_dtype'] !== '') {
			return $payload['field_dtype'];
		}
		return null;
	}

	private function payload_to_frequencies(array $payload)
	{
		if (!isset($payload['var_catgry']) || !is_array($payload['var_catgry'])) {
			return array();
		}
		$dtype = self::payload_dtype($payload);
		$rows = array();
		foreach ($payload['var_catgry'] as $cat) {
			if (!isset($cat['value']) || empty($cat['stats']) || !is_array($cat['stats'])) {
				continue;
			}
			// "Sysmiss" is the system-missing count, not a data value (sysmiss_count).
			if (strcasecmp(trim((string) $cat['value']), 'sysmiss') === 0) {
				continue;
			}
			$key = self::canonical_code($cat['value'], $dtype);
			if ($key === null) {
				continue;
			}
			$freq = null;
			$freq_wgtd = null;
			foreach ($cat['stats'] as $stat) {
				if (!isset($stat['type']) || $stat['type'] !== 'freq') {
					continue;
				}
				if (!empty($stat['wgtd'])) {
					$freq_wgtd = $stat['value'];
				} else {
					$freq = $stat['value'];
				}
			}
			if ($freq === null) {
				continue;
			}
			// Same code twice: identical counts are merged, different counts refused (P0-7).
			if (isset($rows[$key])) {
				if ((string) $rows[$key]['freq'] !== (string) $freq || (string) $rows[$key]['freq_wgtd'] !== (string) $freq_wgtd) {
					throw new Exception('VARIABLE_PERSIST_FAILED: variable ' . (isset($payload['name']) ? trim((string) $payload['name']) : '')
						. ': value ' . $key . ' has two different frequencies (' . $rows[$key]['freq'] . ' and ' . $freq . ')');
				}
				continue;
			}
			$rows[$key] = array(
				'value' => $key,
				'freq' => $freq,
				'freq_wgtd' => $freq_wgtd,
			);
		}
		return array_values($rows);
	}

	private function payload_has_labels(array $variable)
	{
		foreach (array('var_catgry_labels', 'var_catgry') as $key) {
			if (empty($variable[$key]) || !is_array($variable[$key])) {
				continue;
			}
			foreach ($variable[$key] as $entry) {
				if (is_array($entry) && isset($entry['labl']) && trim((string) $entry['labl']) !== '') {
					return true;
				}
			}
		}
		return false;
	}

	private function assert_weight_same_file($sid, $fid, array $row, $uid = null)
	{
		if (empty($row['var_wgt_id'])) {
			return;
		}
		$weight_uid = (int) $row['var_wgt_id'];
		if ($uid && $weight_uid === (int) $uid) {
			throw new Exception('A variable cannot be weighted by itself');
		}
		$weight = $this->ci->Editor_variable_model->get_by_uid($weight_uid);
		if (!$weight || (int) $weight['sid'] !== (int) $sid) {
			throw new Exception('Weight variable not found in this project');
		}
		if ((string) $weight['fid'] !== (string) $fid) {
			throw new Exception('Weight variable must be in the same data file');
		}
	}

	/**
	 * A weight flag cannot be cleared while another variable still points at it.
	 */
	private function assert_weight_flag_clearable($sid, $uid)
	{
		$users = $this->weight_variable_users($sid, $uid);
		if (!$users) {
			return;
		}
		throw new Exception('Cannot clear the weight flag while other variables use this weight: ' . implode(', ', $users));
	}

	/**
	 * Names of variables whose var_wgt_id is $uid.
	 *
	 * @return string[]
	 */
	private function weight_variable_users($sid, $uid)
	{
		$this->ci->db->select('name');
		$this->ci->db->where('sid', (int) $sid);
		$this->ci->db->where('var_wgt_id', (int) $uid);
		$this->ci->db->order_by('name', 'asc');
		$names = array();
		foreach ($this->ci->db->get('editor_variables')->result_array() as $row) {
			$name = isset($row['name']) ? trim((string) $row['name']) : '';
			if ($name !== '') {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Drop weight references that JSON/DDI import must not keep, and return warnings.
	 *
	 * Dropped: a character variable, a variable weighted by itself, a missing or
	 * other-file weight, and a reference to a variable that is not marked as a weight.
	 *
	 * @param int $sid
	 * @return array[] each {vid, name, files, message}
	 */
	public function sanitize_imported_weights($sid)
	{
		$sid = (int) $sid;
		$rows = $this->ci->db->select('uid, fid, vid, name, field_dtype, is_weight, var_wgt_id')
			->where('sid', $sid)
			->get('editor_variables')
			->result_array();
		$by_uid = array();
		foreach ($rows as $row) {
			$by_uid[(int) $row['uid']] = $row;
		}

		$warnings = array();
		foreach ($rows as $row) {
			$uid = (int) $row['uid'];
			$weight_uid = !empty($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : 0;
			if ($weight_uid < 1) {
				continue;
			}

			$reason = null;
			if (isset($row['field_dtype']) && $row['field_dtype'] === 'character') {
				$reason = 'a character variable cannot use a weight';
			} elseif ($weight_uid === $uid) {
				$reason = 'a variable cannot be weighted by itself';
			} elseif (!isset($by_uid[$weight_uid])) {
				$reason = 'the weight variable is not in this project';
			} elseif ((string) $by_uid[$weight_uid]['fid'] !== (string) $row['fid']) {
				$reason = 'the weight variable is in another data file';
			} elseif (empty($by_uid[$weight_uid]['is_weight'])) {
				$reason = 'the referenced variable is not marked as a weight';
			}

			if ($reason === null) {
				continue;
			}

			$this->ci->Editor_variable_model->update_row($sid, $uid, array('var_wgt_id' => 0));
			$this->ci->Editor_variable_stats_model->mark_stale($uid, $sid);
			$warnings[] = array(
				'vid' => isset($row['vid']) ? $row['vid'] : '',
				'name' => isset($row['name']) ? $row['name'] : '',
				'files' => isset($row['fid']) ? $row['fid'] : '',
				'message' => 'Weight dropped: ' . $reason . '.',
			);
		}

		return $warnings;
	}

	/**
	 * User labels for one variable, paged. The cursor is built from the same columns as the sort,
	 * so paging cannot skip or repeat rows.
	 *
	 * @param array $options sort (value|sort_order), dir, cursor, after (legacy value cursor), limit, q, missing
	 * @return array{items: array, total: int, limit: int, sort: string, dir: string, next_cursor: string|null, truncated: bool}
	 */
	public function list_categories($sid, $uid, $options = array())
	{
		$this->require_variable_row($sid, $uid);
		$limit = $this->page_limit($options);
		// Codebook order is the durable default; value order is a view the client can request.
		$sort = (isset($options['sort']) && $options['sort'] === 'value') ? 'value' : 'sort_order';
		$dir = (isset($options['dir']) && strtolower((string) $options['dir']) === 'desc') ? 'desc' : 'asc';
		$cursor = $this->decode_cursor(isset($options['cursor']) ? $options['cursor'] : null);
		if ($cursor === null && isset($options['after']) && $options['after'] !== '') {
			$cursor = array('value' => $options['after']);
			$sort = 'value';
		}

		$filters = array();
		$q = isset($options['q']) ? trim((string) $options['q']) : '';
		if ($q !== '') {
			$filters['q'] = $q;
		}
		// Per-column filters (grid header): contains-match on value and on label.
		foreach (array('value_q', 'labl_q') as $col_filter) {
			$v = isset($options[$col_filter]) ? trim((string) $options[$col_filter]) : '';
			if ($v !== '') {
				$filters[$col_filter] = $v;
			}
		}
		// Stata codes are shown ".a" but stored "a".
		if (isset($filters['value_q']) && preg_match('/^\.([a-zA-Z])$/', $filters['value_q'], $m)) {
			$filters['value_q'] = strtolower($m[1]);
		}
		$missing_rows = $this->missing_declarations($uid);
		$missing = isset($options['missing']) ? $options['missing'] : null;
		if ($missing !== null && $missing !== '') {
			// Declared codes and ranges, matched in SQL so cursor paging still works.
			$codes = array();
			$ranges = array();
			foreach ($missing_rows as $m) {
				if ($m['kind'] === 'range') {
					$ranges[] = array($m['range_min'], $m['range_max']);
				} else {
					$codes[] = (string) $m['value'];
				}
			}
			$filters['missing'] = array(
				'is' => ($missing === '1' || $missing === 1 || $missing === true || $missing === 'true'),
				'codes' => $codes,
				'ranges' => $ranges,
			);
		}

		$total = $this->ci->Editor_variable_category_model->category_count_filtered($uid, $filters);
		$rows = $this->ci->Editor_variable_category_model->list_categories_sorted($uid, $sort, $dir, $cursor, $limit, $filters);

		$page_values = array();
		foreach ($rows as $row) {
			$page_values[] = $row['value'];
		}
		$freqs = $this->ci->Editor_variable_category_model->frequencies_by_values($uid, $page_values);
		$freq_by = array();
		foreach ($freqs as $f) {
			$freq_by[$f['value']] = $f;
		}

		$out = array();
		foreach ($rows as $row) {
			$item = array(
				'value' => self::display_code($row['value'], $missing_rows),
				'labl' => isset($row['labl']) ? $row['labl'] : '',
				'txt' => isset($row['txt']) ? $row['txt'] : null,
				'is_missing' => self::is_missing_code($row['value'], $missing_rows) ? 1 : 0,
				'missing_by' => self::missing_reason($row['value'], $missing_rows),
				'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : 0,
			);
			if (isset($freq_by[$row['value']])) {
				$item['freq'] = (int) $freq_by[$row['value']]['freq'];
				if ($freq_by[$row['value']]['freq_wgtd'] !== null) {
					$item['freq_wgtd'] = $freq_by[$row['value']]['freq_wgtd'];
				}
			}
			$out[] = $item;
		}

		$next = null;
		if (count($rows) === $limit) {
			$last = $rows[count($rows) - 1];
			$next = ($sort === 'sort_order')
				? $this->encode_cursor(array('sort_order' => (int) $last['sort_order'], 'id' => (int) $last['id']))
				: $this->encode_cursor(array('value' => $last['value']));
		}

		return array(
			'items' => $out,
			'total' => $total,
			'limit' => $limit,
			'sort' => $sort,
			'dir' => $dir,
			'next_cursor' => $next,
			'truncated' => $next !== null,
		);
	}

	/**
	 * Page size shared by the value listings. Capped so one click can never pull an unbounded set.
	 */
	private function page_limit($options, $default = 200)
	{
		$limit = isset($options['limit']) && $options['limit'] !== null && $options['limit'] !== ''
			? (int) $options['limit'] : $default;
		if ($limit < 1) {
			$limit = $default;
		}
		return min($limit, 500);
	}

	/**
	 * Cursors are opaque to clients: they must be echoed back, not constructed.
	 */
	private function encode_cursor(array $parts)
	{
		return rtrim(strtr(base64_encode(json_encode($parts)), '+/', '-_'), '=');
	}

	private function decode_cursor($cursor)
	{
		if (!is_string($cursor) || $cursor === '') {
			return null;
		}
		$padded = str_pad(strtr($cursor, '-_', '+/'), strlen($cursor) % 4 ? strlen($cursor) + 4 - strlen($cursor) % 4 : strlen($cursor), '=');
		$decoded = base64_decode($padded, true);
		if ($decoded === false) {
			return null;
		}
		$parts = json_decode($decoded, true);
		return is_array($parts) ? $parts : null;
	}

	/**
	 * @param array $body upsert[], delete[]
	 * @return array
	 */
	public function patch_categories($sid, $uid, array $body)
	{
		$this->assert_editable($sid);
		$var = $this->require_variable_row($sid, $uid);
		$dtype = isset($var['field_dtype']) ? $var['field_dtype'] : null;
		$upserted = 0;
		$deleted = 0;
		// `is_missing` on a category edits the variable's missing declarations; categories
		// themselves only hold labels. Deleting a label never un-declares the code.
		$declare = array();
		$undeclare = array();

		if (!empty($body['upsert']) && is_array($body['upsert']) && count($body['upsert']) > 500) {
			throw new Exception('Category upsert is limited to 500 rows.');
		}
		if (!empty($body['delete']) && is_array($body['delete']) && count($body['delete']) > 500) {
			throw new Exception('Category delete is limited to 500 values.');
		}

		if (!empty($body['upsert']) && is_array($body['upsert'])) {
			$rows = array();
			foreach ($body['upsert'] as $row) {
				if (!isset($row['value'])) {
					continue;
				}
				$key = self::canonical_code($row['value'], $dtype);
				if ($key === null) {
					continue;
				}
				if (array_key_exists('is_missing', $row)) {
					$decl = self::missing_row_for_code($row['value'], $dtype);
					if ($decl !== null) {
						if (!empty($row['is_missing'])) {
							$declare[] = $decl;
						} else {
							$undeclare[] = $decl;
						}
					}
					unset($row['is_missing']);
				}
				$row['value'] = $key;
				if (isset($row['labl'])) {
					$row['labl'] = trim((string) $row['labl']);
				}
				if (isset($row['labl']) && strlen((string) $row['labl']) > 300) {
					throw new Exception('Category label cannot be longer than 300 characters.');
				}
				$rows[] = $row;
			}
			$upserted = $this->ci->Editor_variable_category_model->upsert_categories($uid, $sid, $rows);
		}

		if (!empty($body['delete']) && is_array($body['delete'])) {
			$values = array();
			foreach ($body['delete'] as $value) {
				$key = self::canonical_code($value, $dtype);
				if ($key !== null) {
					$values[] = $key;
				}
			}
			$deleted = $this->ci->Editor_variable_category_model->delete_category_values($uid, $values);
		}

		if (!empty($body['delete_all'])) {
			$deleted = $this->ci->Editor_variable_category_model->delete_all_categories($uid);
		}

		if ($declare || $undeclare) {
			$rows = array();
			foreach ($this->missing_declarations($uid) as $current) {
				$drop = false;
				foreach ($undeclare as $u) {
					if ($current['kind'] !== 'range' && self::same_missing_row($current, $u)) {
						$drop = true;
						break;
					}
				}
				if (!$drop) {
					$rows[] = $current;
				}
			}
			foreach ($declare as $d) {
				$found = false;
				foreach ($rows as $r) {
					if (self::same_missing_row($r, $d)) {
						$found = true;
						break;
					}
				}
				if (!$found) {
					$rows[] = $d;
				}
			}
			$this->replace_missing($sid, $uid, $rows);
		}

		if ($upserted || $deleted || $declare || $undeclare) {
			$this->ci->Editor_variable_model->touch($sid, $uid);
		}

		return array(
			'upserted' => $upserted,
			'deleted' => $deleted,
			'total' => $this->ci->Editor_variable_category_model->category_count($uid),
			// So the editor can refresh the variable's missing values after a tick.
			'var_invalrng' => self::missing_to_invalrng($this->missing_declarations($uid)),
		);
	}

	/**
	 * Create a category row for every observed value that does not yet have one.
	 * Labels are left empty for the user to fill in. Does nothing when frequencies
	 * were never stored (skipped / refused).
	 *
	 * @return array{inserted: int, total: int, unlabelled_remaining: int}
	 */
	public function create_categories_from_frequencies($sid, $uid)
	{
		$this->assert_editable($sid);
		$this->require_variable_row($sid, $uid);
		$inserted = $this->ci->Editor_variable_category_model->insert_categories_from_frequencies($uid, $sid);
		if ($inserted) {
			$this->ci->Editor_variable_model->touch($sid, $uid);
		}
		return array(
			'inserted' => $inserted,
			'total' => $this->ci->Editor_variable_category_model->category_count($uid),
			'unlabelled_remaining' => $this->ci->Editor_variable_category_model->unlabelled_count($uid),
		);
	}

	/**
	 * How many categories each fill action would add. Neither count includes
	 * values the user already has.
	 *
	 * @return array{source_missing: int, frequency_missing: int}
	 */
	public function category_fill_counts($sid, $uid)
	{
		$this->require_variable_row($sid, $uid);
		$uid = (int) $uid;
		return array(
			'source_missing' => $this->ci->Editor_variable_category_model->source_missing_count($uid),
			'frequency_missing' => $this->ci->Editor_variable_category_model->unlabelled_count($uid),
		);
	}

	/**
	 * Insert original import labels that are missing from the working categories.
	 * Does not change rows the user already has.
	 *
	 * @return array{inserted: int, total: int, source_missing: int}
	 */
	public function restore_categories_from_source($sid, $uid)
	{
		$this->assert_editable($sid);
		$this->require_variable_row($sid, $uid);
		$uid = (int) $uid;
		$sid = (int) $sid;
		$inserted = $this->ci->Editor_variable_category_model->insert_categories_from_source($uid, $sid);
		if ($inserted) {
			$this->ci->Editor_variable_model->touch($sid, $uid);
		}
		return array(
			'inserted' => $inserted,
			'total' => $this->ci->Editor_variable_category_model->category_count($uid),
			'source_missing' => $this->ci->Editor_variable_category_model->source_missing_count($uid),
		);
	}

	/**
	 * Copy non-empty value labels from a data-file import onto the payload so
	 * persist stores them as the original snapshot. Does not read user labels.
	 *
	 * @param array $payload
	 * @return array
	 */
	public function attach_categories_source(array $payload)
	{
		$labels = array();
		// Older blobs keep the labels in var_catgry_labels; otherwise the labelled
		// entries of var_catgry are the labels.
		$list = (isset($payload['var_catgry_labels']) && is_array($payload['var_catgry_labels']) && $payload['var_catgry_labels'])
			? $payload['var_catgry_labels']
			: (isset($payload['var_catgry']) && is_array($payload['var_catgry']) ? $payload['var_catgry'] : null);
		if ($list !== null) {
			foreach ($list as $cat) {
				if (!isset($cat['value'])) {
					continue;
				}
				$labl = isset($cat['labl']) ? trim((string) $cat['labl']) : '';
				if ($labl === '') {
					continue;
				}
				$key = self::value_key($cat['value']);
				if ($key === null) {
					continue;
				}
				$labels[] = array('value' => $key, 'labl' => $cat['labl']);
			}
		}
		if ($labels) {
			$payload['categories_source'] = $labels;
		}
		return $payload;
	}

	/**
	 * Observed values for one variable, paged. Defaults to the most frequent values first, which is
	 * what matters once a variable has more distinct values than one page.
	 *
	 * @param array $options sort (freq|value), dir, cursor, after (legacy value cursor), limit, unlabelled, with_labels
	 * @return array{items: array, total: int, unlabelled_total?: int, limit: int, sort: string, dir: string, next_cursor: string|null, truncated: bool}
	 */
	public function list_frequencies($sid, $uid, $options = array())
	{
		$this->require_variable_row($sid, $uid);
		$limit = $this->page_limit($options);
		$unlabelled = !empty($options['unlabelled']);
		$with_labels = !empty($options['with_labels']) && !$unlabelled;

		$sort = (isset($options['sort']) && $options['sort'] === 'value') ? 'value' : 'freq';
		$dir = isset($options['dir']) ? strtolower((string) $options['dir']) : null;
		$cursor = $this->decode_cursor(isset($options['cursor']) ? $options['cursor'] : null);
		if ($cursor === null && isset($options['after']) && $options['after'] !== '') {
			// Legacy callers paged by value; keep that meaning when no explicit sort was asked for.
			$cursor = array('value' => $options['after']);
			if (!isset($options['sort'])) {
				$sort = 'value';
			}
		}
		if ($dir !== 'asc' && $dir !== 'desc') {
			$dir = ($sort === 'value') ? 'asc' : 'desc';
		}

		if ($unlabelled) {
			$rows = $this->ci->Editor_variable_category_model->unlabelled_sorted($uid, $sort, $dir, $cursor, $limit);
			$total = $this->ci->Editor_variable_category_model->unlabelled_count($uid);
		} else {
			$rows = $this->ci->Editor_variable_category_model->list_frequencies_sorted($uid, $sort, $dir, $cursor, $limit, $with_labels);
			$total = $this->ci->Editor_variable_category_model->frequency_count($uid);
		}

		$missing_rows = $this->missing_declarations($uid);
		$out = array();
		foreach ($rows as $row) {
			$item = array(
				'value' => self::display_code($row['value'], $missing_rows),
				'freq' => (int) $row['freq'],
				'is_missing' => self::is_missing_code($row['value'], $missing_rows) ? 1 : 0,
			);
			if (isset($row['freq_wgtd']) && $row['freq_wgtd'] !== null) {
				$item['freq_wgtd'] = $row['freq_wgtd'];
			}
			if ($with_labels) {
				$item['labl'] = isset($row['labl']) ? $row['labl'] : null;
			}
			$out[] = $item;
		}

		$next = null;
		if (count($rows) === $limit) {
			$last = $rows[count($rows) - 1];
			$next = ($sort === 'value')
				? $this->encode_cursor(array('value' => $last['value']))
				: $this->encode_cursor(array('freq' => (int) $last['freq'], 'value' => $last['value']));
		}

		$result = array(
			'items' => $out,
			'total' => $total,
			'limit' => $limit,
			'sort' => $sort,
			'dir' => $dir,
			'next_cursor' => $next,
			'truncated' => $next !== null,
			'unlabelled' => $unlabelled ? 1 : 0,
		);
		if ($with_labels) {
			$result['freq_total'] = $this->ci->Editor_variable_category_model->frequency_total($uid);
		}
		if ($unlabelled) {
			$result['unlabelled_total'] = $total;
		}
		// Percentages in the paged grid are shares of every valid (non-missing) case of the
		// variable, not of the rows on one page (review P1-6).
		$valid = 0;
		$valid_wgtd = 0.0;
		$has_wgtd = false;
		foreach ($this->ci->Editor_variable_category_model->list_frequencies($uid) as $row) {
			if (self::is_missing_code($row['value'], $missing_rows)) {
				continue;
			}
			$valid += (int) $row['freq'];
			if ($row['freq_wgtd'] !== null && $row['freq_wgtd'] !== '') {
				$valid_wgtd += (float) $row['freq_wgtd'];
				$has_wgtd = true;
			}
		}
		$result['valid_freq_total'] = $valid;
		$result['valid_freq_wgtd_total'] = $has_wgtd ? $valid_wgtd : null;
		return $result;
	}

	/**
	 * One click in the editor: the variable plus a first page of each value list, so the panels
	 * never issue their own follow-up requests for the common case. Nothing is cached — the counts
	 * and truncation flags describe the state at read time.
	 *
	 * @param array $options limit (categories), freq_limit (frequencies; defaults to limit), include (categories|frequencies), sort/dir per list
	 */
	public function detail($sid, $uid, $options = array())
	{
		$sid = (int) $sid;
		$uid = (int) $uid;
		$variable = $this->assemble_summary($uid);
		if (!$variable || (int) $variable['sid'] !== $sid) {
			return false;
		}

		$out = array('variable' => $variable);
		$limit = $this->page_limit($options, 500);
		$freq_limit = (isset($options['freq_limit']) && $options['freq_limit'] !== null && $options['freq_limit'] !== '')
			? $this->page_limit(array('limit' => $options['freq_limit']), 50)
			: $limit;
		$include = isset($options['include']) && is_array($options['include']) ? $options['include'] : array();

		if (in_array('categories', $include, true)) {
			$out['categories'] = $this->list_categories($sid, $uid, array(
				'limit' => $limit,
				'sort' => isset($options['cat_sort']) ? $options['cat_sort'] : 'sort_order',
				'dir' => isset($options['cat_dir']) ? $options['cat_dir'] : 'asc',
			));
		}
		if (in_array('frequencies', $include, true)) {
			$out['frequencies'] = $this->list_frequencies($sid, $uid, array(
				'limit' => $freq_limit,
				'with_labels' => 1,
				'sort' => isset($options['freq_sort']) ? $options['freq_sort'] : 'freq',
				'dir' => isset($options['freq_dir']) ? $options['freq_dir'] : 'desc',
			));
		}

		return $out;
	}

	/**
	 * @return array
	 */
	public function get_stats($sid, $uid)
	{
		$this->require_variable_row($sid, $uid);
		$row = $this->ci->Editor_variable_model->get_by_uid($uid, $sid);
		$stats = $this->ci->Editor_variable_stats_model->get($uid);
		$out = array(
			'uid' => $uid,
			'sid' => (int) $sid,
			'is_stale' => $stats ? !empty($stats['is_stale']) : 0,
			'update_required' => $stats ? !empty($stats['is_stale']) : 0,
			'source' => $stats && isset($stats['source']) ? $stats['source'] : null,
			'computed_weight_uid' => $stats && !empty($stats['computed_weight_uid']) ? (int) $stats['computed_weight_uid'] : null,
			'var_wgt_id' => !empty($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : 0,
			'min_value' => $stats && isset($stats['min_value']) ? $stats['min_value'] : null,
			'max_value' => $stats && isset($stats['max_value']) ? $stats['max_value'] : null,
			'distinct_value_count' => $stats && isset($stats['distinct_value_count']) ? (int) $stats['distinct_value_count'] : null,
			'labelled_value_count' => $stats && isset($stats['labelled_value_count']) ? (int) $stats['labelled_value_count'] : null,
			'sysmiss_count' => $stats && isset($stats['sysmiss_count']) ? (int) $stats['sysmiss_count'] : null,
			'frequencies_skipped_reason' => $stats && isset($stats['frequencies_skipped_reason']) ? $stats['frequencies_skipped_reason'] : null,
			'sum_stats_options' => $this->show_to_sum_stats_options($row),
			'var_sumstat' => array(),
		);
		if ($stats && !empty($stats['sum_stats']) && is_array($stats['sum_stats'])) {
			$out['var_sumstat'] = $this->filter_sum_stats($stats['sum_stats'], $out['sum_stats_options']);
		}
		return $out;
	}

	/**
	 * Copy user category labels from one variable onto others. Does not touch frequencies.
	 *
	 * @param int $sid
	 * @param int $from_uid
	 * @param int[] $to_uids
	 * @param string $mode replace|merge
	 * @return array
	 */
	public function copy_categories_to($sid, $from_uid, array $to_uids, $mode = 'replace')
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$from_uid = (int) $from_uid;
		$this->require_variable_row($sid, $from_uid);
		if ($mode !== 'merge') {
			$mode = 'replace';
		}

		$source = $this->ci->Editor_variable_category_model->list_categories_all($from_uid);
		$rows = array();
		$order = 0;
		foreach ($source as $cat) {
			$key = self::value_key(isset($cat['value']) ? $cat['value'] : null);
			if ($key === null) {
				continue;
			}
			$rows[] = array(
				'value' => $key,
				'labl' => isset($cat['labl']) ? $cat['labl'] : '',
				'txt' => isset($cat['txt']) ? $cat['txt'] : null,
				'sort_order' => isset($cat['sort_order']) ? (int) $cat['sort_order'] : $order,
			);
			$order++;
		}
		// The missing declarations travel with the code list: replace copies them, merge adds.
		$source_missing = $this->missing_declarations($from_uid);

		$updated = array();
		$skipped = array();
		foreach ($to_uids as $uid) {
			$uid = (int) $uid;
			if ($uid < 1 || $uid === $from_uid) {
				continue;
			}
			try {
				$this->require_variable_row($sid, $uid);
			} catch (Exception $e) {
				$skipped[] = array('uid' => $uid, 'reason' => $e->getMessage());
				continue;
			}
			if ($mode === 'merge') {
				$this->ci->Editor_variable_category_model->upsert_categories($uid, $sid, $rows);
				$merged = $this->missing_declarations($uid);
				foreach ($source_missing as $m) {
					$found = false;
					foreach ($merged as $t) {
						if (self::same_missing_row($t, $m)) {
							$found = true;
							break;
						}
					}
					if (!$found) {
						$merged[] = $m;
					}
				}
				$this->replace_missing($sid, $uid, $merged);
			} else {
				$this->ci->Editor_variable_category_model->replace_categories($uid, $sid, $rows);
				$this->replace_missing($sid, $uid, $source_missing);
			}
			$this->ci->Editor_variable_model->touch($sid, $uid);
			$updated[] = $uid;
		}

		return array(
			'from_uid' => $from_uid,
			'mode' => $mode,
			'label_count' => count($rows),
			'updated' => $updated,
			'skipped' => $skipped,
		);
	}

	/**
	 * Field groups the spread-metadata dialog can copy.
	 * Categories are user labels only (copy_categories_to), not frequencies.
	 *
	 * @return array
	 */
	public static function spread_group_fields()
	{
		return array(
			'info' => array('labl'),
			'documentation' => array(
				'var_txt', 'var_notes', 'var_universe', 'var_respunit', 'var_concept', 'var_imputation',
				'var_derivation', 'var_security', 'var_codinstr', 'var_forward', 'var_backward',
			),
			'question' => array(
				'var_qstn_preqtxt', 'var_qstn_qstnlit', 'var_qstn_postqtxt', 'var_qstn_ivulnstr',
			),
		);
	}

	/**
	 * Same-name variables in other data files for the given source uids.
	 *
	 * @param int $sid
	 * @param array $source_uids
	 * @return array{matches: array}
	 */
	public function spread_matches($sid, array $source_uids)
	{
		$sid = (int) $sid;
		$source_uids = array_values(array_unique(array_filter(array_map('intval', $source_uids))));
		if (!$source_uids) {
			throw new Exception('source_uids is required');
		}
		if (count($source_uids) > 500) {
			throw new Exception('source_uids exceeds 500');
		}

		$this->ci->db->select(
			's.uid AS source_uid, s.name AS source_name, s.field_dtype AS source_dtype, '
			. 't.uid, t.vid, t.name, t.fid, t.field_dtype, d.file_name',
			false
		);
		$this->ci->db->from('editor_variables s');
		$this->ci->db->join(
			'editor_variables t',
			't.sid = s.sid AND t.fid <> s.fid AND LOWER(t.name) = LOWER(s.name)',
			'inner',
			false
		);
		$this->ci->db->join(
			'editor_data_files d',
			'd.sid = t.sid AND d.file_id = t.fid',
			'left',
			false
		);
		$this->ci->db->where('s.sid', $sid);
		$this->ci->db->where_in('s.uid', $source_uids);
		$this->ci->db->order_by('t.fid', 'asc');
		$this->ci->db->order_by('t.name', 'asc');
		$this->ci->db->order_by('t.uid', 'asc');
		$rows = $this->ci->db->get()->result_array();

		$matches = array();
		foreach ($rows as $row) {
			$source_dtype = isset($row['source_dtype']) ? (string) $row['source_dtype'] : '';
			$target_dtype = isset($row['field_dtype']) ? (string) $row['field_dtype'] : '';
			$matches[] = array(
				'source_uid' => (int) $row['source_uid'],
				'source_name' => $row['source_name'],
				'uid' => (int) $row['uid'],
				'vid' => $row['vid'],
				'name' => $row['name'],
				'fid' => $row['fid'],
				'file_name' => isset($row['file_name']) ? $row['file_name'] : '',
				'field_dtype' => $target_dtype !== '' ? $target_dtype : null,
				'type_match' => $source_dtype === $target_dtype,
			);
		}

		return array('matches' => $matches);
	}

	/**
	 * Copy selected documentation groups and/or category labels onto target variables.
	 * Each item must be a same-name variable in a different data file.
	 * Categories use replace and do not change frequencies.
	 *
	 * @param int $sid
	 * @param array $items [{source_uid, target_uid}]
	 * @param array $groups info|documentation|question|categories
	 * @return array
	 */
	public function spread_apply($sid, array $items, array $groups)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$allowed = self::spread_group_fields();
		$allowed['categories'] = array();
		$groups = array_values(array_unique(array_map('strval', $groups)));
		$groups = array_values(array_filter($groups, function ($group) use ($allowed) {
			return isset($allowed[$group]);
		}));
		if (!$groups) {
			throw new Exception('groups must include at least one of info, documentation, question, categories');
		}
		if (!$items) {
			throw new Exception('items is required');
		}
		if (count($items) > 2000) {
			throw new Exception('items exceeds 2000');
		}

		$doc_fields = array();
		foreach ($groups as $group) {
			if ($group === 'categories') {
				continue;
			}
			foreach ($allowed[$group] as $field) {
				$doc_fields[] = $field;
			}
		}
		$copy_categories = in_array('categories', $groups, true);

		$uids = array();
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			if (!empty($item['source_uid'])) {
				$uids[] = (int) $item['source_uid'];
			}
			if (!empty($item['target_uid'])) {
				$uids[] = (int) $item['target_uid'];
			}
		}
		$rows = $this->ci->Editor_variable_model->get_by_uids($uids);

		$updated = array();
		$skipped = array();
		$categories_by_source = array();

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			$source_uid = isset($item['source_uid']) ? (int) $item['source_uid'] : 0;
			$target_uid = isset($item['target_uid']) ? (int) $item['target_uid'] : 0;
			$source = isset($rows[$source_uid]) ? $rows[$source_uid] : null;
			$target = isset($rows[$target_uid]) ? $rows[$target_uid] : null;
			if (!$source || (int) $source['sid'] !== $sid || !$target || (int) $target['sid'] !== $sid) {
				$skipped[] = array('target_uid' => $target_uid, 'reason' => 'not_found');
				continue;
			}
			if ($source_uid === $target_uid || (string) $source['fid'] === (string) $target['fid']) {
				$skipped[] = array('target_uid' => $target_uid, 'reason' => 'same_file');
				continue;
			}
			if (mb_strtolower((string) $source['name'], 'UTF-8') !== mb_strtolower((string) $target['name'], 'UTF-8')) {
				$skipped[] = array('target_uid' => $target_uid, 'reason' => 'name_mismatch');
				continue;
			}

			if ($doc_fields) {
				$patch = array('fid' => $target['fid']);
				$source_doc = (isset($source['doc']) && is_array($source['doc'])) ? $source['doc'] : array();
				foreach ($doc_fields as $field) {
					if ($field === 'labl') {
						$patch['labl'] = isset($source['labl']) ? $source['labl'] : '';
						continue;
					}
					if (array_key_exists($field, $source_doc)) {
						$patch[$field] = $source_doc[$field];
					}
				}
				$this->update_documentation($sid, $target_uid, $patch);
			}
			if ($copy_categories) {
				if (!isset($categories_by_source[$source_uid])) {
					$categories_by_source[$source_uid] = array();
				}
				$categories_by_source[$source_uid][] = $target_uid;
			}
			$updated[] = $target_uid;
		}

		$categories = array();
		foreach ($categories_by_source as $from_uid => $to_uids) {
			$categories[] = $this->copy_categories_to($sid, (int) $from_uid, $to_uids, 'replace');
		}

		return array(
			'updated' => $updated,
			'count' => count($updated),
			'skipped' => $skipped,
			'groups' => $groups,
			'categories' => $categories,
		);
	}

	/**
	 * Apply documentation patches to many variables.
	 * Body item shape: {uid, ...documentation fields}. Categories ignored.
	 *
	 * @param int $sid
	 * @param array $items
	 * @return array
	 */
	public function batch_update($sid, array $items)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		$updated = array();
		$errors = array();
		foreach ($items as $item) {
			if (!is_array($item) || empty($item['uid'])) {
				continue;
			}
			$uid = (int) $item['uid'];
			try {
				$this->update_documentation($sid, $uid, $item);
				$updated[] = $uid;
			} catch (Exception $e) {
				$errors[] = array('uid' => $uid, 'message' => $e->getMessage());
			}
		}
		return array(
			'updated' => $updated,
			'errors' => $errors,
			'count' => count($updated),
		);
	}

	/**
	 * Batch set show_* / sum_stats_options by interval_type for a file.
	 *
	 * @return array
	 */
	public function batch_sum_stats_options($sid, $fid, $interval_type, array $sum_stats_options)
	{
		$this->assert_editable($sid);
		$sid = (int) $sid;
		if ($interval_type !== 'discrete' && $interval_type !== 'contin') {
			throw new Exception("`interval_type` must be 'discrete' or 'contin'");
		}
		if (!$sum_stats_options) {
			throw new Exception("`sum_stats_options` must be a non-empty object");
		}

		$this->ci->db->select('uid, interval_type');
		$this->ci->db->where('sid', $sid);
		$this->ci->db->where('fid', $fid);
		$this->ci->db->where('interval_type', $interval_type);
		$rows = $this->ci->db->get('editor_variables')->result_array();

		$items = array();
		foreach ($rows as $row) {
			$items[] = array(
				'uid' => (int) $row['uid'],
				'sum_stats_options' => $sum_stats_options,
			);
		}
		$result = $this->batch_update($sid, $items);
		$result['matched'] = count($rows);
		return $result;
	}

	private function require_variable_row($sid, $uid)
	{
		$sid = (int) $sid;
		$uid = (int) $uid;
		$row = $this->ci->Editor_variable_model->get_by_uid($uid, $sid);
		if (!$row) {
			throw new Exception('Variable not found for the given uid.');
		}
		return $row;
	}

	/**
	 * Variable names are unique inside a data file.
	 *
	 * @param int $sid
	 * @param string $fid
	 * @param string $name
	 * @param int|null $except_uid Existing row allowed to keep this name
	 */
	public function assert_name_available($sid, $fid, $name, $except_uid = null)
	{
		$name = trim((string) $name);
		if ($name === '') {
			throw new Exception('Variable name is required');
		}
		$other = $this->ci->Editor_variable_model->variable_by_name($sid, $fid, $name, false);
		if ($other && ($except_uid === null || (int) $other['uid'] !== (int) $except_uid)) {
			throw new Exception('Another variable already has this name.');
		}
	}

	private function dual_write_blob_categories($sid, $uid)
	{
		return;
	}

	/**
	 * After editor_variables rows are copied to a new project, remap weights and
	 * copy variable_* child tables when the source is migrated.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @param array $uid_map old_uid => new_uid
	 * @return array
	 */
	public function copy_project_variable_tables($source_sid, $target_sid, array $uid_map)
	{
		$source_sid = (int) $source_sid;
		$target_sid = (int) $target_sid;
		if (!$uid_map) {
			return array('copied' => false, 'reason' => 'empty_uid_map');
		}

		// Remap var_wgt_id on the copied rows only (source uids were copied as-is). Limited to
		// the new uids so a copy inside one project never rewrites the source's weights.
		$new_uids = array_values(array_filter(array_map('intval', $uid_map)));
		foreach ($uid_map as $old_uid => $new_uid) {
			$old_uid = (int) $old_uid;
			$new_uid = (int) $new_uid;
			if ($old_uid < 1 || $new_uid < 1) {
				continue;
			}
			foreach (array_chunk($new_uids, 1000) as $chunk) {
				$this->ci->db->where('sid', $target_sid);
				$this->ci->db->where('var_wgt_id', $old_uid);
				$this->ci->db->where_in('uid', $chunk);
				$this->ci->db->update('editor_variables', array('var_wgt_id' => $new_uid));
			}
		}

		// The copy takes the source's layout: a legacy source's blobs were copied with the
		// rows, so the copy is migrated by the CLI like the source.
		$source_version = $this->ci->Editor_model->get_data_version($source_sid);
		$this->ci->Editor_model->set_data_version($target_sid, $source_version);
		if ($source_version < 2) {
			return array('copied' => false, 'reason' => 'source_legacy', 'weights_remapped' => true, 'data_version' => $source_version);
		}

		return array(
			'copied' => true,
			'counts' => $this->copy_variable_children($source_sid, $target_sid, $uid_map),
			'weights_remapped' => true,
			'data_version' => $source_version,
		);
	}

	/**
	 * Copy the child rows (stats, frequencies, value labels, original labels, missing-value
	 * declarations) of the variables in $uid_map onto their copies. Used by project copy /
	 * version and by data-file duplicate; source and target may be the same project.
	 * Does not touch editor_variables, weights or data_version, and does no lock check
	 * (callers check what applies to them).
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @param array $uid_map old_uid => new_uid
	 * @return array rows copied per table
	 */
	public function copy_variable_children($source_sid, $target_sid, array $uid_map)
	{
		$source_sid = (int) $source_sid;
		$target_sid = (int) $target_sid;
		$counts = array(
			'variable_stats' => 0,
			'variable_frequencies' => 0,
			'variable_categories' => 0,
			'variable_categories_source' => 0,
			'variable_missing' => 0,
		);
		$old_uids = array_values(array_filter(array_map('intval', array_keys($uid_map))));
		if (!$old_uids) {
			return $counts;
		}

		foreach (array_keys($counts) as $table) {
			if (!$this->ci->db->table_exists($table)) {
				continue;
			}
			foreach (array_chunk($old_uids, 500) as $chunk) {
				$rows = $this->ci->db
					->where('sid', $source_sid)
					->where_in('variable_uid', $chunk)
					->get($table)
					->result_array();
				$batch = array();
				foreach ($rows as $row) {
					$old = (int) $row['variable_uid'];
					if (!isset($uid_map[$old])) {
						continue;
					}
					unset($row['id']);
					$row['variable_uid'] = (int) $uid_map[$old];
					$row['sid'] = $target_sid;
					if ($table === 'variable_stats' && !empty($row['computed_weight_uid'])) {
						$w = (int) $row['computed_weight_uid'];
						$row['computed_weight_uid'] = isset($uid_map[$w]) ? (int) $uid_map[$w] : null;
					}
					$batch[] = $row;
				}
				if (!$batch) {
					continue;
				}
				// variable_stats has one row per variable; replace keeps a re-run idempotent.
				if ($table === 'variable_stats') {
					foreach ($batch as $row) {
						$this->ci->db->replace($table, $row);
					}
				} else {
					foreach (array_chunk($batch, 500) as $part) {
						if (!$this->ci->db->insert_batch($table, $part)) {
							$err = $this->ci->db->error();
							throw new Exception('VARIABLE_COPY_FAILED: ' . $table . ': ' . $err['message']);
						}
					}
				}
				$counts[$table] += count($batch);
			}
		}

		return $counts;
	}
}
