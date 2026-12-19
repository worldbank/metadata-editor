<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Indicator notes attached through the data.
 *
 * - Data: footnote columns (DSD component metadata.display_role = footnote) hold note IDs, several separated by ';'.
 * - Text: table indicator_notes, one row per note with dims = NULL and note_idno = the ID used in the data.
 *
 * Note text can come with the data CSV: a text column next to a footnote column (NOTE_ID -> NOTE_ID_LABEL,
 * NOTE_ID_LABEL2, … or NOTE_ID_TEXT). Notes read this way are saved with source = data_import; a later data
 * import replaces them. Scoped and dataset notes are handled by the Indicator_notes_service library.
 */
class Indicator_data_notes {

	const ID_SEPARATOR = ';';

	/** Separates several note texts in one text column (note text itself may contain ';'). */
	const TEXT_SEPARATOR = '||';

	/**
	 * Suffixes of the optional text columns paired with a footnote column in the data CSV:
	 * <COL>_LABEL, <COL>_LABEL2, <COL>_LABEL3 … (or _TEXT, _TEXT2 …). The k-th text column holds the
	 * text of the k-th ID in the cell. The first family found (LABEL before TEXT) is used.
	 */
	public static $text_column_suffixes = array('_LABEL', '_TEXT');

	/** Distinct footnote cell values read from DuckDB per column for reference checks. */
	const CHECK_DISTINCT_LIMIT = 20000;

	/** Cells per note ID, counted at data import (project folder, relative path). */
	const USAGE_FILE = 'data/indicator_note_usage.json';

	/** @var CI_Controller */
	protected $ci;

	public function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->library('Indicator_notes_service');
	}

	/**
	 * Cells per note ID from the import job's note tuples (distinct footnote cells with row counts).
	 * A cell with several IDs ("N01;N03") counts for each of them.
	 *
	 * @param array $note_tuples [ { column, rows: [ {id, count} ], truncated } ]
	 * @return array { columns: { column: { id: cells } }, incomplete: bool, computed_at: int }
	 */
	public static function usage_from_tuples(array $note_tuples)
	{
		$columns = array();
		$incomplete = false;
		foreach ($note_tuples as $group) {
			$column = isset($group['column']) ? (string) $group['column'] : '';
			if ($column === '') {
				continue;
			}
			if (!empty($group['truncated'])) {
				$incomplete = true;
			}
			$counts = isset($columns[$column]) ? $columns[$column] : array();
			foreach ((isset($group['rows']) && is_array($group['rows']) ? $group['rows'] : array()) as $row) {
				$n = isset($row['count']) ? max(0, (int) $row['count']) : 0;
				foreach (self::split_ids(isset($row['id']) ? $row['id'] : '') as $id) {
					$counts[$id] = (isset($counts[$id]) ? $counts[$id] : 0) + $n;
				}
			}
			$columns[$column] = $counts;
		}
		return array('columns' => $columns, 'incomplete' => $incomplete, 'computed_at' => time());
	}

	/**
	 * Saved note ID usage, or null when it was never counted (data imported before usage was recorded, or no data).
	 *
	 * @param int $sid
	 * @return array|null usage_from_tuples() shape
	 */
	public function get_usage($sid)
	{
		$path = $this->usage_path($sid);
		if (!$path || !is_file($path)) {
			return null;
		}
		$data = json_decode((string) @file_get_contents($path), true);
		return is_array($data) && isset($data['columns']) && is_array($data['columns']) ? $data : null;
	}

	/**
	 * @param int        $sid
	 * @param array|null $usage null removes the saved usage
	 */
	public function save_usage($sid, $usage)
	{
		$path = $this->usage_path($sid);
		if (!$path) {
			return;
		}
		if ($usage === null) {
			if (is_file($path)) {
				@unlink($path);
			}
			return;
		}
		$dir = dirname($path);
		if (!is_dir($dir)) {
			@mkdir($dir, 0777, true);
		}
		$tmp = $path . '.tmp_' . bin2hex(random_bytes(4));
		if (@file_put_contents($tmp, json_encode($usage, JSON_UNESCAPED_SLASHES)) === false || !@rename($tmp, $path)) {
			@unlink($tmp);
			log_message('error', 'Could not save note usage sid=' . (int) $sid);
		}
	}

	/**
	 * @param int $sid
	 * @return string|null
	 */
	protected function usage_path($sid)
	{
		$this->ci->load->model('Editor_model');
		$path = $this->ci->Editor_model->resolve_project_file_path($sid, self::USAGE_FILE);
		return $path ? $path : null;
	}

	/**
	 * Split a footnote cell into unique, trimmed note IDs (order kept).
	 *
	 * @param mixed $value
	 * @return string[]
	 */
	public static function split_ids($value)
	{
		if ($value === null) {
			return array();
		}
		$out = array();
		foreach (explode(self::ID_SEPARATOR, (string) $value) as $part) {
			$id = trim($part);
			if ($id !== '' && !in_array($id, $out, true)) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Names of DSD columns marked as footnote columns.
	 *
	 * @param array $columns DSD rows with decoded metadata
	 * @return string[]
	 */
	public static function footnote_column_names(array $columns)
	{
		$names = array();
		foreach ($columns as $col) {
			$meta = isset($col['metadata']) && is_array($col['metadata']) ? $col['metadata'] : array();
			$role = isset($meta['display_role']) ? strtolower(trim((string) $meta['display_role'])) : '';
			if ($role === 'footnote' && !empty($col['name'])) {
				$names[] = (string) $col['name'];
			}
		}
		return $names;
	}

	/**
	 * Footnote column names for a bound project.
	 *
	 * @param int $sid
	 * @return string[]
	 */
	public function get_footnote_columns($sid)
	{
		$this->ci->load->model('Indicator_dsd_model');
		return self::footnote_column_names($this->ci->Indicator_dsd_model->select_all($sid, true));
	}

	/**
	 * Text columns for one footnote column: position (1-based) => header index.
	 *
	 * @param array  $idx    upper-cased header => index
	 * @param string $fc_key upper-cased footnote column name
	 * @return array { suffix, columns{position=>index} } or null when there is no text column
	 */
	public static function text_columns_for(array $idx, $fc_key)
	{
		foreach (self::$text_column_suffixes as $suffix) {
			$base = $fc_key . $suffix;
			if (!isset($idx[$base])) {
				continue;
			}
			$cols = array(1 => $idx[$base]);
			foreach ($idx as $name => $i) {
				if (strpos($name, $base) === 0 && preg_match('/^\d+$/', substr($name, strlen($base)))) {
					$pos = (int) substr($name, strlen($base));
					if ($pos >= 2) {
						$cols[$pos] = $i;
					}
				}
			}
			ksort($cols);
			return array('suffix' => $suffix, 'columns' => $cols);
		}
		return null;
	}

	/**
	 * IDs as written in a cell, trimmed, empty parts dropped, duplicates kept (used for positional pairing).
	 *
	 * @param mixed $value
	 * @return string[]
	 */
	public static function split_ids_positional($value)
	{
		$out = array();
		foreach (explode(self::ID_SEPARATOR, (string) $value) as $part) {
			$id = trim($part);
			if ($id !== '') {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Pair the IDs of one footnote cell with its texts.
	 *
	 * - Several text columns (<COL>_LABEL, <COL>_LABEL2, …): the k-th column is the text of the k-th ID.
	 * - One text column: one ID (or the same ID repeated) takes the whole text; several IDs take the text
	 *   split on '||' when the number of parts matches the number of IDs; no IDs take one part each.
	 * Positions with text but no ID come back with id = null (to be generated).
	 *
	 * @param string[] $ids   positional IDs (split_ids_positional)
	 * @param array    $texts position (1-based) => raw text, from the text columns of the row
	 * @return array { pairs: [ {position, id|null, note} ], skipped: bool }  skipped = texts could not be matched to IDs
	 */
	public static function pair_cell(array $ids, array $texts)
	{
		$clean = array();
		foreach ($texts as $pos => $t) {
			$t = trim((string) $t);
			if ($t !== '') {
				$clean[(int) $pos] = $t;
			}
		}
		$result = array('pairs' => array(), 'skipped' => false);
		if (empty($clean)) {
			return $result;
		}

		if (count($texts) === 1) {
			$text = reset($clean);
			$distinct = array_values(array_unique($ids));
			if (count($distinct) === 1) {
				$result['pairs'][] = array('position' => 1, 'id' => $distinct[0], 'note' => $text);
				return $result;
			}
			$parts = array_values(array_filter(array_map('trim', explode(self::TEXT_SEPARATOR, $text)), 'strlen'));
			if (empty($ids)) {
				foreach ($parts as $k => $part) {
					$result['pairs'][] = array('position' => $k + 1, 'id' => null, 'note' => $part);
				}
				return $result;
			}
			if (count($parts) !== count($ids)) {
				$result['skipped'] = true;
				return $result;
			}
			foreach ($ids as $k => $id) {
				$result['pairs'][] = array('position' => $k + 1, 'id' => $id, 'note' => $parts[$k]);
			}
			return $result;
		}

		foreach ($clean as $pos => $text) {
			$result['pairs'][] = array('position' => $pos, 'id' => isset($ids[$pos - 1]) ? $ids[$pos - 1] : null, 'note' => $text);
		}
		return $result;
	}

	/**
	 * Footnote columns of a header list with their note text columns (for the FastAPI import job).
	 *
	 * @param string[] $footnote_columns DSD footnote column names
	 * @param string[] $csv_headers normalized CSV header names
	 * @return array [ { column, text_columns: string[], positions: int[] } ] (text columns in position order)
	 */
	public static function note_column_specs(array $footnote_columns, array $csv_headers)
	{
		$idx = array();
		foreach ($csv_headers as $i => $h) {
			$idx[strtoupper(trim((string) $h))] = $i;
		}
		$out = array();
		foreach ($footnote_columns as $fc) {
			$tc = self::text_columns_for($idx, strtoupper($fc));
			if ($tc === null) {
				continue;
			}
			$names = array();
			$positions = array();
			foreach ($tc['columns'] as $pos => $i) {
				$names[] = (string) $csv_headers[$i];
				$positions[] = (int) $pos;
			}
			$out[] = array('column' => (string) $fc, 'text_columns' => $names, 'positions' => $positions);
		}
		return $out;
	}

	/**
	 * Notes from distinct (note ID cell, note text cells) tuples returned by the import job.
	 * Same rules as extract_notes_from_data_csv(); also lists note texts that have no ID.
	 *
	 * @param array $note_tuples job result note_tuples: [ { column, text_columns[], rows: [ {id, texts[], count} ], truncated } ]
	 * @param array $specs note_column_specs() for the same header (gives text positions)
	 * @return array { notes[], text_columns{}, skipped_multi_id, conflicts[], missing_ids: [ {column, note, rows} ], truncated[] }
	 */
	public static function extract_notes_from_tuples(array $note_tuples, array $specs)
	{
		$out = array('notes' => array(), 'text_columns' => array(), 'skipped_multi_id' => 0, 'conflicts' => array(),
			'missing_ids' => array(), 'truncated' => array());
		$positions_by_column = array();
		foreach ($specs as $spec) {
			$positions_by_column[strtoupper($spec['column'])] = $spec;
		}

		$by_id = array();
		$missing = array();
		foreach ($note_tuples as $group) {
			$column = isset($group['column']) ? (string) $group['column'] : '';
			$spec = isset($positions_by_column[strtoupper($column)]) ? $positions_by_column[strtoupper($column)] : null;
			if ($spec === null) {
				continue;
			}
			$out['text_columns'][$column] = implode(', ', $spec['text_columns']);
			if (!empty($group['truncated'])) {
				$out['truncated'][] = $column;
			}
			foreach ((isset($group['rows']) && is_array($group['rows']) ? $group['rows'] : array()) as $row) {
				$count = isset($row['count']) ? max(1, (int) $row['count']) : 1;
				$texts = array();
				$values = isset($row['texts']) && is_array($row['texts']) ? array_values($row['texts']) : array();
				foreach ($spec['positions'] as $k => $pos) {
					$texts[$pos] = isset($values[$k]) ? (string) $values[$k] : '';
				}
				$ids = self::split_ids_positional(isset($row['id']) ? $row['id'] : '');
				$paired = self::pair_cell($ids, $texts);
				if (!empty($ids) && $paired['skipped']) {
					$out['skipped_multi_id'] += $count;
					continue;
				}
				foreach ($paired['pairs'] as $pair) {
					if ($pair['id'] !== null) {
						self::collect_note($by_id, $out['conflicts'], array('id' => $pair['id'], 'note' => $pair['note'], 'column' => $column));
						continue;
					}
					$key = $column . "\n" . self::normalize_text($pair['note']);
					if (!isset($missing[$key])) {
						$missing[$key] = array('column' => $column, 'note' => self::normalize_text($pair['note']), 'rows' => 0);
					}
					$missing[$key]['rows'] += $count;
				}
			}
		}
		$out['notes'] = array_values($by_id);
		$out['missing_ids'] = array_values($missing);
		return $out;
	}

	/**
	 * Footnote columns that may be absent from a data CSV because their IDs will be generated from a text column.
	 *
	 * @param string[] $footnote_columns
	 * @param string[] $csv_headers
	 * @return string[]
	 */
	public static function generatable_footnote_columns(array $footnote_columns, array $csv_headers)
	{
		$idx = array();
		foreach ($csv_headers as $i => $h) {
			$idx[strtoupper(trim((string) $h))] = $i;
		}
		$out = array();
		foreach ($footnote_columns as $fc) {
			if (self::text_columns_for($idx, strtoupper($fc)) !== null) {
				$out[] = $fc;
			}
		}
		return $out;
	}


	/**
	 * @param array $row
	 * @param array $text_cols position => header index
	 * @return array position => text
	 */
	protected static function row_texts(array $row, array $text_cols)
	{
		$texts = array();
		foreach ($text_cols as $pos => $i) {
			$texts[$pos] = isset($row[$i]) ? (string) $row[$i] : '';
		}
		return $texts;
	}

	/** Text key for matching notes: trimmed, internal whitespace collapsed. */
	public static function normalize_text($text)
	{
		return trim(preg_replace('/\s+/u', ' ', (string) $text));
	}


	/**
	 * @param array $by_id     id => entry (updated)
	 * @param array $conflicts appended with { id, previous, used }
	 * @param array $entry
	 */
	protected static function collect_note(array &$by_id, array &$conflicts, array $entry)
	{
		$id = $entry['id'];
		if (isset($by_id[$id]) && $by_id[$id]['note'] !== $entry['note']) {
			$conflicts[] = array('id' => $id, 'previous' => $by_id[$id]['note'], 'used' => $entry['note']);
		}
		$by_id[$id] = $entry;
	}


	/**
	 * All notes of the indicator (decoded rows of indicator_notes).
	 *
	 * @param int $sid
	 * @return array
	 */
	public function get_notes($sid)
	{
		$this->ci->load->model('Indicator_notes_model');
		return $this->ci->Indicator_notes_model->get_all($sid);
	}

	/**
	 * Notes attached through the data: note_idno => row.
	 *
	 * @param array $notes get_notes()
	 * @return array
	 */
	public static function data_notes_by_idno(array $notes)
	{
		$out = array();
		foreach ($notes as $n) {
			if ((!array_key_exists('dims', $n) || $n['dims'] === null) && isset($n['note_idno']) && $n['note_idno'] !== '') {
				$out[(string) $n['note_idno']] = $n;
			}
		}
		return $out;
	}

	/**
	 * After a FastAPI import: save the notes read from the data CSV and check references, using the job's note tuples.
	 *
	 * - A note ID with text in the data creates or updates the note with that note_idno (the data's text wins).
	 * - Notes that came from an earlier data import and are no longer used by the data are removed.
	 * - Texts without an ID are reported: note IDs are not generated during import.
	 *
	 * Never throws: problems are returned as warnings so the data import result is not affected.
	 *
	 * @param int        $sid
	 * @param array|null $note_tuples job result note_tuples (null when no footnote column had text columns)
	 * @param array      $specs note_column_specs() used for the import
	 * @param int|null   $user_id
	 * @return array|null
	 */
	public function process_after_import_tuples($sid, $note_tuples, array $specs, $user_id = null)
	{
		try {
			$this->ci->load->model('Indicator_notes_model');
			if (!$this->ci->Indicator_notes_model->table_ready()) {
				return array('warning' => 'Notes are not available: run the database migration (indicator_notes).');
			}
			$columns = $this->get_footnote_columns($sid);
			$notes = $this->get_notes($sid);
			$by_idno = self::data_notes_by_idno($notes);
			if (empty($columns) && empty($by_idno)) {
				return null;
			}

			$report = array('from_data_csv' => null);
			$warnings = array();
			$imported_idnos = array();
			if (!empty($columns) && is_array($note_tuples) && !empty($specs)) {
				$extracted = self::extract_notes_from_tuples($note_tuples, $specs);
				$summary = array('added' => array(), 'updated' => array(), 'unchanged' => array());
				foreach ($extracted['notes'] as $n) {
					$idno = (string) $n['id'];
					$imported_idnos[$idno] = true;
					if (strlen($idno) > Indicator_notes_service::MAX_IDNO_LENGTH) {
						$warnings[] = "Note ID '{$idno}' is longer than " . Indicator_notes_service::MAX_IDNO_LENGTH . ' characters and was not saved.';
						continue;
					}
					if (isset($by_idno[$idno])) {
						$existing = $by_idno[$idno];
						if ((string) $existing['note'] === (string) $n['note']) {
							$summary['unchanged'][] = $idno;
							continue;
						}
						$this->ci->Indicator_notes_model->update($sid, $existing['id'], array('note' => $n['note']), $user_id);
						$summary['updated'][] = array('id' => $idno, 'before' => (string) $existing['note'], 'after' => (string) $n['note']);
						continue;
					}
					$this->ci->Indicator_notes_model->insert($sid, array(
						'note_idno' => $idno,
						'note' => $n['note'],
						'dims' => null,
						'source' => Indicator_notes_service::SOURCE_DATA_IMPORT,
					), $user_id);
					$summary['added'][] = $idno;
				}
				if (!empty($extracted['text_columns'])) {
					$report['from_data_csv'] = array(
						'text_columns' => $extracted['text_columns'],
						'added' => $summary['added'],
						'updated' => $summary['updated'],
						'unchanged' => $summary['unchanged'],
						'skipped_multi_id' => $extracted['skipped_multi_id'],
						'conflicts' => $extracted['conflicts'],
					);
				}
				if (!empty($extracted['missing_ids'])) {
					$rows = 0;
					$texts = array();
					foreach ($extracted['missing_ids'] as $m) {
						$rows += $m['rows'];
						if (count($texts) < 10) {
							$texts[] = '"' . $m['note'] . '"';
						}
					}
					$warnings[] = $rows . ' row(s) have note text but no note ID, so the note is not linked to those cells: '
						. implode(', ', $texts) . (count($extracted['missing_ids']) > 10 ? ', …' : '')
						. '. Add the note IDs to the data file and import it again.';
				}
				if (!empty($extracted['truncated'])) {
					$warnings[] = 'Too many different note values in column(s) ' . implode(', ', $extracted['truncated'])
						. '; notes were read only partly.';
				}
			}

			$checks = $this->check_references($sid);

			// Notes from an earlier data import that the new data no longer uses.
			$used = array();
			foreach ($checks['used'] as $ids) {
				foreach ($ids as $id) {
					$used[$id] = true;
				}
			}
			$stale = array();
			$complete = empty($checks['incomplete']);
			foreach ($this->get_notes($sid) as $n) {
				if ($complete && $n['dims'] === null && $n['source'] === Indicator_notes_service::SOURCE_DATA_IMPORT
					&& !isset($used[$n['note_idno']]) && !isset($imported_idnos[$n['note_idno']])) {
					$stale[$n['id']] = $n['note_idno'];
				}
			}
			if (!empty($stale)) {
				$this->ci->Indicator_notes_model->delete_ids($sid, array_keys($stale));
				if ($report['from_data_csv'] === null) {
					$report['from_data_csv'] = array('added' => array(), 'updated' => array(), 'unchanged' => array());
				}
				$report['from_data_csv']['removed'] = array_values($stale);
				$checks = $this->check_references($sid);
			}

			if (!empty($warnings)) {
				// Shown inside the import report (a top-level 'warning' replaces the report).
				$report['generated_ids'] = array(
					'generated' => array(),
					'reused' => 0,
					'added_columns' => array(),
					'warning' => implode(' ', $warnings),
				);
			}
			$report['checks'] = $checks;
			$report['notes_count'] = count($this->get_notes($sid));
			return $report;
		} catch (Throwable $e) {
			log_message('error', 'Data notes processing failed sid=' . (int) $sid . ': ' . $e->getMessage());
			return array('warning' => 'Data notes could not be processed: ' . $e->getMessage());
		}
	}

	/**
	 * Check note IDs used in the data against the notes attached through the data.
	 *
	 * @param int        $sid
	 * @param array|null $notes defaults to get_notes()
	 * @return array { footnote_columns[], errors[], warnings[], used{column=>ids[]}, unknown[], unused[], incomplete }
	 */
	public function check_references($sid, $notes = null)
	{
		$columns = $this->get_footnote_columns($sid);
		if ($notes === null) {
			$notes = $this->get_notes($sid);
		}
		$result = array('footnote_columns' => $columns, 'errors' => array(), 'warnings' => array(), 'used' => array(), 'incomplete' => false);
		$by_idno = self::data_notes_by_idno($notes);
		if (empty($columns)) {
			if (!empty($by_idno)) {
				$result['warnings'][] = 'The indicator has notes attached through the data, but its data structure has no footnote column (set Display as: Footnote on the note column).';
			}
			return $result + array('unknown' => array(), 'unused' => array());
		}

		$this->ci->load->model('Indicator_dsd_model');
		$this->ci->load->library('indicator_duckdb_service');
		$physical = array_combine($columns, $this->ci->Indicator_dsd_model->normalize_duckdb_staging_column_names($columns));

		foreach ($columns as $col) {
			$res = $this->ci->indicator_duckdb_service->timeseries_distinct_pairs($sid, $physical[$col], null, self::CHECK_DISTINCT_LIMIT);
			if (is_array($res) && !empty($res['error'])) {
				$hc = isset($res['http_code']) ? (int) $res['http_code'] : 0;
				if ($hc !== 404) {
					$result['warnings'][] = "Could not read values of footnote column '{$col}': " . (isset($res['message']) ? $res['message'] : 'unknown error');
				}
				$result['incomplete'] = true;
				$result['used'][$col] = array();
				continue;
			}
			if (!empty($res['truncated'])) {
				$result['warnings'][] = "Footnote column '{$col}' has more than " . self::CHECK_DISTINCT_LIMIT . ' distinct values; reference checks are incomplete.';
				$result['incomplete'] = true;
			}
			$ids = array();
			foreach ((isset($res['items']) ? $res['items'] : array()) as $item) {
				foreach (self::split_ids(isset($item['code']) ? $item['code'] : '') as $id) {
					$ids[$id] = true;
				}
			}
			$result['used'][$col] = array_keys($ids);
		}

		return array_merge($result, self::compare_references($result['used'], array_keys($by_idno), $result['errors'], $result['warnings']));
	}

	/**
	 * Compare IDs used per footnote column with the note IDs defined for the indicator.
	 *
	 * @param array    $used     column => ids[]
	 * @param string[] $defined  note_idno of the notes attached through the data
	 * @param array    $errors   appended
	 * @param array    $warnings appended
	 * @return array { errors, warnings, unknown[ {column, id} ], unused[] }
	 */
	public static function compare_references(array $used, array $defined, array $errors = array(), array $warnings = array())
	{
		$defined = array_fill_keys(array_map('strval', $defined), true);
		$unknown = array();
		$used_ids = array();
		foreach ($used as $col => $ids) {
			foreach ($ids as $id) {
				$used_ids[$id] = true;
				if (!isset($defined[$id])) {
					$unknown[] = array('column' => $col, 'id' => $id);
					$errors[] = "Note ID '{$id}' used in column '{$col}' has no note text.";
				}
			}
		}
		$unused = array();
		foreach (array_keys($defined) as $id) {
			if (!isset($used_ids[$id])) {
				$unused[] = $id;
				$warnings[] = "Note '{$id}' is not used by any cell.";
			}
		}
		return array('errors' => $errors, 'warnings' => $warnings, 'unknown' => $unknown, 'unused' => $unused);
	}

	/**
	 * Dataset notes (shown under every chart and table): [ { id, note, type } ].
	 *
	 * @param array $notes get_notes()
	 * @return array
	 */
	public static function dataset_notes(array $notes)
	{
		$out = array();
		foreach ($notes as $n) {
			if (Indicator_notes_service::kind_of($n) === Indicator_notes_service::KIND_DATASET) {
				$out[] = $n;
			}
		}
		return $out;
	}
}
