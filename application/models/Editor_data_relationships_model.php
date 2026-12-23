<?php

/**
 * Links between the data files of a microdata project (table editor_data_relationships).
 *
 * Storage: one row per column pair. Rows sharing sid + relationship_id form one link;
 * cardinality and notes repeat on each row and are always written together, because a
 * link is only ever saved or deleted as a whole.
 *
 * Interchange shape (API, project JSON export/import):
 *   {
 *     "relationship_id": "R1",
 *     "from_file_id": "F1",            referencing (child) file
 *     "to_file_id": "F4",              referenced (parent) file
 *     "cardinality": "many_to_one",    one_to_one | many_to_one | one_to_many
 *     "notes": "",
 *     "columns": [ { "from_vid": "V12", "to_vid": "V401" }, ... ]   ordered pairs
 *   }
 *
 * Variables are referenced by vid (unique per project). A link whose files or
 * variables are deleted is removed with them (remove_for_files / remove_for_vids).
 */
class Editor_data_relationships_model extends CI_Model {

	const TABLE = 'editor_data_relationships';

	const CARDINALITIES = array('one_to_one', 'many_to_one', 'one_to_many');

	const DEFAULT_CARDINALITY = 'many_to_one';

	const MAX_COLUMNS = 20;

	public function __construct()
	{
		parent::__construct();
	}

	public function table_ready()
	{
		return $this->db->table_exists(self::TABLE);
	}

	/**
	 * Every link of a project, ordered by link ID (R1, R2, R10) then pair order.
	 *
	 * @param int $sid
	 * @param array|null $only_relationship_ids limit to these links
	 * @return array list of links in interchange shape
	 */
	public function get_all($sid, $only_relationship_ids = null)
	{
		if (!$this->table_ready()) {
			return array();
		}
		$this->db->where('sid', (int) $sid);
		if (is_array($only_relationship_ids)) {
			if (!$only_relationship_ids) {
				return array();
			}
			$this->db->where_in('relationship_id', $only_relationship_ids);
		}
		$this->db->order_by('relationship_id', 'ASC');
		$this->db->order_by('sort_order', 'ASC');
		$rows = $this->db->get(self::TABLE)->result_array();
		return $this->group_rows($rows);
	}

	/**
	 * @param int $sid
	 * @param string $relationship_id
	 * @return array|null link in interchange shape
	 */
	public function get($sid, $relationship_id)
	{
		$links = $this->get_all($sid, array((string) $relationship_id));
		return $links ? $links[0] : null;
	}

	/**
	 * Links that use a data file, on either side.
	 *
	 * @param int $sid
	 * @param string $file_id
	 * @return array
	 */
	public function get_for_file($sid, $file_id)
	{
		$out = array();
		foreach ($this->get_all($sid) as $link) {
			if ($link['from_file_id'] === (string) $file_id || $link['to_file_id'] === (string) $file_id) {
				$out[] = $link;
			}
		}
		return $out;
	}

	/**
	 * Create or replace one link. Validates against the project's files and variables.
	 *
	 * @param int $sid
	 * @param array $input interchange shape; relationship_id is ignored on create
	 * @param string|null $relationship_id null to create (next free R{n})
	 * @param int|null $user_id
	 * @return array the saved link
	 * @throws Exception with every validation error joined, when the link is invalid
	 */
	public function save($sid, array $input, $relationship_id = null, $user_id = null, $set_parent_key = false)
	{
		$this->require_table();
		$sid = (int) $sid;

		$existing = null;
		if ($relationship_id !== null) {
			$existing = $this->get($sid, $relationship_id);
			if (!$existing) {
				throw new Exception('Relationship not found: ' . $relationship_id);
			}
		}

		$link = $this->canonicalize_ids($sid, $this->normalize($input));
		$errors = $this->validate($sid, $link, $relationship_id);
		if ($errors) {
			throw new Exception(implode(' ', $errors));
		}

		$rel_id = $relationship_id !== null ? (string) $relationship_id : $this->next_relationship_id($sid);
		$created = $existing ? $this->first_row_value($sid, $rel_id, 'created') : null;
		$created_by = $existing ? $this->first_row_value($sid, $rel_id, 'created_by') : null;

		$this->db->trans_start();
		$this->delete_rows($sid, array($rel_id));
		$this->insert_rows($sid, $rel_id, $link, $user_id, $created, $created_by);
		if ($set_parent_key) {
			// The "one" side: the to file, or the from file for one_to_many.
			if ($link['cardinality'] === 'one_to_many') {
				$this->set_file_key($sid, $link['from_file_id'], array_column($link['columns'], 'from_vid'), $user_id);
			} else {
				$this->set_file_key($sid, $link['to_file_id'], array_column($link['columns'], 'to_vid'), $user_id);
			}
		}
		$this->db->trans_complete();
		if ($this->db->trans_status() === false) {
			$err = $this->db->error();
			throw new Exception('Failed to save relationship: ' . $err['message']);
		}

		return $this->get($sid, $rel_id);
	}

	/**
	 * Make the given variables the key of a data file: is_key = 1 on them and 0 on the
	 * file's other variables. Runs inside the caller's transaction.
	 *
	 * @param int $sid
	 * @param string $file_id
	 * @param string[] $vids canonical vids in that file
	 * @param int|null $user_id
	 */
	protected function set_file_key($sid, $file_id, array $vids, $user_id = null)
	{
		$vids = array_values(array_unique(array_map('strval', $vids)));
		if (!$vids) {
			return;
		}
		$now = date('U');
		$this->db->set('is_key', 0);
		$this->db->where('sid', (int) $sid);
		$this->db->where('fid', (string) $file_id);
		$this->db->where('is_key', 1);
		$this->db->where_not_in('vid', $vids);
		$this->db->update('editor_variables');

		$this->db->set('is_key', 1);
		$this->db->set('changed', $now);
		$this->db->set('changed_by', $user_id);
		$this->db->where('sid', (int) $sid);
		$this->db->where('fid', (string) $file_id);
		$this->db->where_in('vid', $vids);
		$this->db->update('editor_variables');
	}

	/**
	 * @param int $sid
	 * @param string $relationship_id
	 * @return bool false when the link does not exist
	 */
	public function delete($sid, $relationship_id)
	{
		if (!$this->table_ready()) {
			return false;
		}
		return $this->delete_rows((int) $sid, array((string) $relationship_id)) > 0;
	}

	/**
	 * Remove every link of a project (project delete, replace on import).
	 *
	 * @param int $sid
	 * @return int rows deleted
	 */
	public function delete_all($sid)
	{
		if (!$this->table_ready()) {
			return 0;
		}
		$this->db->where('sid', (int) $sid);
		$this->db->delete(self::TABLE);
		return $this->db->affected_rows();
	}

	/**
	 * Remove the links that use any of these data files, on either side.
	 *
	 * @param int $sid
	 * @param string[] $file_ids
	 * @return string[] relationship_ids removed
	 */
	public function remove_for_files($sid, array $file_ids)
	{
		$file_ids = $this->clean_list($file_ids);
		if (!$file_ids || !$this->table_ready()) {
			return array();
		}
		$this->db->select('relationship_id');
		$this->db->distinct();
		$this->db->where('sid', (int) $sid);
		$this->db->group_start();
		$this->db->where_in('from_file_id', $file_ids);
		$this->db->or_where_in('to_file_id', $file_ids);
		$this->db->group_end();
		$ids = array_column($this->db->get(self::TABLE)->result_array(), 'relationship_id');
		$this->delete_rows((int) $sid, $ids);
		return $ids;
	}

	/**
	 * Remove the whole links that use any of these variables: a composite link that
	 * lost one pair no longer identifies the parent record.
	 *
	 * @param int $sid
	 * @param string[] $vids
	 * @return string[] relationship_ids removed
	 */
	public function remove_for_vids($sid, array $vids)
	{
		$vids = $this->clean_list($vids);
		if (!$vids || !$this->table_ready()) {
			return array();
		}
		$ids = array();
		foreach (array_chunk($vids, 500) as $chunk) {
			$this->db->select('relationship_id');
			$this->db->distinct();
			$this->db->where('sid', (int) $sid);
			$this->db->group_start();
			$this->db->where_in('from_vid', $chunk);
			$this->db->or_where_in('to_vid', $chunk);
			$this->db->group_end();
			foreach ($this->db->get(self::TABLE)->result_array() as $row) {
				$ids[$row['relationship_id']] = true;
			}
		}
		$ids = array_keys($ids);
		$this->delete_rows((int) $sid, $ids);
		return $ids;
	}

	/**
	 * Same as remove_for_vids, for variables given by uid. Call before the variable
	 * rows are deleted: the vids are read from editor_variables.
	 *
	 * @param int $sid
	 * @param int[] $uids
	 * @return string[] relationship_ids removed
	 */
	public function remove_for_variable_uids($sid, array $uids)
	{
		$uids = array_values(array_filter(array_map('intval', $uids)));
		if (!$uids || !$this->table_ready()) {
			return array();
		}
		$vids = array();
		foreach (array_chunk($uids, 500) as $chunk) {
			$this->db->select('vid');
			$this->db->where('sid', (int) $sid);
			$this->db->where_in('uid', $chunk);
			foreach ($this->db->get('editor_variables')->result_array() as $row) {
				$vids[] = $row['vid'];
			}
		}
		return $this->remove_for_vids($sid, $vids);
	}

	/**
	 * Remove links whose files or variables no longer exist, or whose variable is now
	 * in another file. Run after operations that recreate variables in bulk.
	 *
	 * @param int $sid
	 * @return string[] relationship_ids removed
	 */
	public function prune_dangling($sid)
	{
		if (!$this->table_ready()) {
			return array();
		}
		$sid = (int) $sid;
		$links = $this->get_all($sid);
		if (!$links) {
			return array();
		}
		$files = $this->project_file_ids($sid);
		$vid_file = $this->project_vid_files($sid);
		$remove = array();
		foreach ($links as $link) {
			if (!$this->link_resolves($link, $files, $vid_file)) {
				$remove[] = $link['relationship_id'];
			}
		}
		$this->delete_rows($sid, $remove);
		return $remove;
	}

	/**
	 * Links whose files and variables all exist (export filter; never writes).
	 *
	 * @param int $sid
	 * @return array
	 */
	public function get_all_resolved($sid)
	{
		$links = $this->get_all($sid);
		if (!$links) {
			return array();
		}
		$files = $this->project_file_ids((int) $sid);
		$vid_file = $this->project_vid_files((int) $sid);
		$out = array();
		foreach ($links as $link) {
			if ($this->link_resolves($link, $files, $vid_file)) {
				$out[] = $link;
			}
		}
		return $out;
	}

	/**
	 * Copy every link to another project (project versions, duplicate). vids and
	 * file IDs are kept by the variable and data file copies, so rows copy as is.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return int rows copied
	 */
	public function copy_all($source_sid, $target_sid)
	{
		if (!$this->table_ready()) {
			return 0;
		}
		$rows = $this->db->where('sid', (int) $source_sid)->get(self::TABLE)->result_array();
		foreach ($rows as $row) {
			unset($row['id']);
			$row['sid'] = (int) $target_sid;
			if (!$this->db->insert(self::TABLE, $row)) {
				$err = $this->db->error();
				throw new Exception('FAILED_TO_COPY_DATA_RELATIONSHIPS: ' . $err['message']);
			}
		}
		return count($rows);
	}

	/**
	 * Replace every link of a project with an imported list. Links that do not
	 * validate against the project are skipped, each with a warning; the rest are kept.
	 * relationship_id from the document is kept when free and well-formed.
	 *
	 * @param int $sid
	 * @param array $links interchange shape, already mapped to this project's file IDs and vids
	 * @param int|null $user_id
	 * @return array{imported:int, warnings:string[]}
	 */
	public function replace_all($sid, array $links, $user_id = null)
	{
		$this->require_table();
		$sid = (int) $sid;
		$warnings = array();
		$valid = array();
		$used_ids = array();
		$signatures = array();

		foreach ($links as $idx => $input) {
			if (!is_array($input)) {
				$warnings[] = 'Relationship #' . ($idx + 1) . ' skipped: not an object.';
				continue;
			}
			$link = $this->canonicalize_ids($sid, $this->normalize($input));
			$label = $link['relationship_id'] !== '' ? $link['relationship_id'] : '#' . ($idx + 1);
			// Stored links are replaced, so duplicates are checked within the list only.
			$errors = $this->validate($sid, $link, null, false);
			if (!$errors) {
				$sig = $this->signature($link);
				$reverse_sig = $this->signature($this->reverse_link($link));
				if (isset($signatures[$sig])) {
					$errors[] = 'same link as ' . $signatures[$sig] . '.';
				} else {
					if (isset($signatures[$reverse_sig])) {
						// Kept: a warning only, like the API.
						$warnings[] = 'Relationship ' . $label . ' is the reverse of ' . $signatures[$reverse_sig] . '.';
					}
					$signatures[$sig] = $label;
				}
			}
			if ($errors) {
				$warnings[] = 'Relationship ' . $label . ' skipped: ' . implode(' ', $errors);
				continue;
			}
			$doc_id = $link['relationship_id'];
			if ($doc_id === '' || !$this->valid_relationship_id($doc_id) || isset($used_ids[$doc_id])) {
				$doc_id = '';
			}
			if ($doc_id !== '') {
				$used_ids[$doc_id] = true;
			}
			$valid[] = array('id' => $doc_id, 'link' => $link);
		}

		// Links without a usable document ID get the next free R{n}.
		$n = 1;
		foreach ($valid as &$entry) {
			if ($entry['id'] === '') {
				while (isset($used_ids['R' . $n])) {
					$n++;
				}
				$entry['id'] = 'R' . $n;
				$used_ids[$entry['id']] = true;
			}
		}
		unset($entry);

		$this->db->trans_start();
		$this->delete_all($sid);
		foreach ($valid as $entry) {
			$this->insert_rows($sid, $entry['id'], $entry['link'], $user_id);
		}
		$this->db->trans_complete();
		if ($this->db->trans_status() === false) {
			$err = $this->db->error();
			throw new Exception('Failed to import relationships: ' . $err['message']);
		}

		return array('imported' => count($valid), 'warnings' => $warnings);
	}

	/**
	 * Trim and default the fields of an input link. Does not validate.
	 *
	 * @param array $input
	 * @return array
	 */
	public function normalize(array $input)
	{
		$str = function ($v) {
			return is_scalar($v) ? trim((string) $v) : '';
		};
		$cardinality = isset($input['cardinality']) ? strtolower($str($input['cardinality'])) : '';
		$columns = array();
		if (isset($input['columns']) && is_array($input['columns'])) {
			foreach ($input['columns'] as $pair) {
				if (!is_array($pair)) {
					$columns[] = array('from_vid' => '', 'to_vid' => '');
					continue;
				}
				$columns[] = array(
					'from_vid' => isset($pair['from_vid']) ? $str($pair['from_vid']) : '',
					'to_vid' => isset($pair['to_vid']) ? $str($pair['to_vid']) : '',
				);
			}
		}
		$notes = isset($input['notes']) && is_scalar($input['notes']) ? trim((string) $input['notes']) : '';
		return array(
			'relationship_id' => isset($input['relationship_id']) ? $str($input['relationship_id']) : '',
			'from_file_id' => isset($input['from_file_id']) ? $str($input['from_file_id']) : '',
			'to_file_id' => isset($input['to_file_id']) ? $str($input['to_file_id']) : '',
			'cardinality' => $cardinality === '' ? self::DEFAULT_CARDINALITY : $cardinality,
			'notes' => $notes,
			'columns' => $columns,
		);
	}

	/**
	 * Spell file IDs and vids the way the project stores them. The database compares
	 * them without case, so "v12" names the stored "V12". Unknown IDs are left as given
	 * for validate() to report.
	 *
	 * @param int $sid
	 * @param array $link normalized
	 * @return array
	 */
	public function canonicalize_ids($sid, array $link)
	{
		$files = array();
		foreach (array_keys($this->project_file_ids($sid)) as $file_id) {
			$files[strtoupper($file_id)] = $file_id;
		}
		$vids = array();
		foreach (array_keys($this->project_vid_files($sid)) as $vid) {
			$vids[strtoupper($vid)] = $vid;
		}
		foreach (array('from_file_id', 'to_file_id') as $field) {
			$key = strtoupper($link[$field]);
			if (isset($files[$key])) {
				$link[$field] = $files[$key];
			}
		}
		foreach ($link['columns'] as &$pair) {
			foreach (array('from_vid', 'to_vid') as $field) {
				$key = strtoupper($pair[$field]);
				if (isset($vids[$key])) {
					$pair[$field] = $vids[$key];
				}
			}
		}
		unset($pair);
		return $link;
	}

	/**
	 * Check a normalized link against the project.
	 *
	 * @param int $sid
	 * @param array $link normalized
	 * @param string|null $relationship_id the link being replaced, excluded from the duplicate check
	 * @param bool $check_stored_duplicates false when the stored links are about to be replaced
	 * @return string[] errors; empty when valid
	 */
	public function validate($sid, array $link, $relationship_id = null, $check_stored_duplicates = true)
	{
		$errors = array();
		$files = $this->project_file_ids($sid);

		if ($link['from_file_id'] === '') {
			$errors[] = 'from_file_id is required.';
		} elseif (!isset($files[$link['from_file_id']])) {
			$errors[] = 'Data file not found: ' . $link['from_file_id'] . '.';
		}
		if ($link['to_file_id'] === '') {
			$errors[] = 'to_file_id is required.';
		} elseif (!isset($files[$link['to_file_id']])) {
			$errors[] = 'Data file not found: ' . $link['to_file_id'] . '.';
		}
		if (!in_array($link['cardinality'], self::CARDINALITIES, true)) {
			$errors[] = 'cardinality must be one of ' . implode(', ', self::CARDINALITIES) . '.';
		}
		if (!$link['columns']) {
			$errors[] = 'At least one column pair is required.';
		} elseif (count($link['columns']) > self::MAX_COLUMNS) {
			$errors[] = 'A relationship can have at most ' . self::MAX_COLUMNS . ' column pairs.';
		}
		if ($errors) {
			return $errors;
		}

		$vid_file = $this->project_vid_files($sid);
		$seen = array();
		$from_seen = array();
		foreach ($link['columns'] as $i => $pair) {
			$n = $i + 1;
			if ($pair['from_vid'] === '' || $pair['to_vid'] === '') {
				$errors[] = 'Column pair ' . $n . ' needs from_vid and to_vid.';
				continue;
			}
			if (!isset($vid_file[$pair['from_vid']])) {
				$errors[] = 'Variable not found: ' . $pair['from_vid'] . '.';
			} elseif ($vid_file[$pair['from_vid']] !== $link['from_file_id']) {
				$errors[] = 'Variable ' . $pair['from_vid'] . ' is not in data file ' . $link['from_file_id'] . '.';
			}
			if (!isset($vid_file[$pair['to_vid']])) {
				$errors[] = 'Variable not found: ' . $pair['to_vid'] . '.';
			} elseif ($vid_file[$pair['to_vid']] !== $link['to_file_id']) {
				$errors[] = 'Variable ' . $pair['to_vid'] . ' is not in data file ' . $link['to_file_id'] . '.';
			}
			$key = $pair['from_vid'] . '|' . $pair['to_vid'];
			if (isset($seen[$key])) {
				$errors[] = 'Column pair ' . $pair['from_vid'] . ' → ' . $pair['to_vid'] . ' is listed twice.';
			}
			$seen[$key] = true;
			if (isset($from_seen[$pair['from_vid']])) {
				$errors[] = 'Variable ' . $pair['from_vid'] . ' is used in more than one column pair.';
			}
			$from_seen[$pair['from_vid']] = true;
		}
		// A link within one file may repeat a column (hhid -> hhid next to mother_pid -> pid),
		// but not consist only of columns joined to themselves.
		if (!$errors) {
			$identity_only = true;
			foreach ($link['columns'] as $pair) {
				if ($pair['from_vid'] !== $pair['to_vid']) {
					$identity_only = false;
					break;
				}
			}
			if ($identity_only) {
				$errors[] = 'Every column pair joins a variable to itself.';
			}
		}
		if ($errors || !$check_stored_duplicates) {
			return $errors;
		}

		// The same pairs between the same files would be a second copy of one link.
		$signature = $this->signature($link);
		foreach ($this->get_all($sid) as $other) {
			if ($relationship_id !== null && $other['relationship_id'] === (string) $relationship_id) {
				continue;
			}
			if ($this->signature($other) === $signature) {
				$errors[] = 'The same link already exists as ' . $other['relationship_id'] . '.';
				break;
			}
		}
		return $errors;
	}

	/**
	 * Warnings that do not stop a save: the link is the reverse of a stored link (files
	 * swapped, each column pair flipped), so both describe one relationship.
	 *
	 * @param int $sid
	 * @param array $link canonical link (as returned by save or get)
	 * @param string|null $relationship_id the link itself, left out of the comparison
	 * @return string[]
	 */
	public function warnings($sid, array $link, $relationship_id = null)
	{
		$warnings = array();
		$reverse_signature = $this->signature($this->reverse_link($link));
		foreach ($this->get_all($sid) as $other) {
			if ($relationship_id !== null && $other['relationship_id'] === (string) $relationship_id) {
				continue;
			}
			if ($this->signature($other) === $reverse_signature) {
				$warnings[] = 'This link is the reverse of ' . $other['relationship_id']
					. ' (' . $other['from_file_id'] . ' → ' . $other['to_file_id'] . ').';
			}
		}
		return $warnings;
	}

	/**
	 * Next free R{n} in the project.
	 *
	 * @param int $sid
	 * @return string
	 */
	public function next_relationship_id($sid)
	{
		$this->db->select('relationship_id');
		$this->db->distinct();
		$this->db->where('sid', (int) $sid);
		$max = 0;
		foreach ($this->db->get(self::TABLE)->result_array() as $row) {
			if (preg_match('/^R(\d+)$/', $row['relationship_id'], $m)) {
				$max = max($max, (int) $m[1]);
			}
		}
		return 'R' . ($max + 1);
	}

	public function valid_relationship_id($id)
	{
		return is_string($id) && preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,44}$/', $id) === 1;
	}

	// ------------------------------------------------------------------ internals

	protected function require_table()
	{
		if (!$this->table_ready()) {
			throw new Exception('Data file relationships are not available: run the database migration (editor_data_relationships).');
		}
	}

	protected function group_rows(array $rows)
	{
		$links = array();
		foreach ($rows as $row) {
			$id = $row['relationship_id'];
			if (!isset($links[$id])) {
				$links[$id] = array(
					'relationship_id' => $id,
					'from_file_id' => $row['from_file_id'],
					'to_file_id' => $row['to_file_id'],
					'cardinality' => $row['cardinality'],
					'notes' => (string) $row['notes'],
					'columns' => array(),
				);
			}
			$links[$id]['columns'][] = array(
				'from_vid' => $row['from_vid'],
				'to_vid' => $row['to_vid'],
			);
		}
		uksort($links, 'strnatcasecmp');
		return array_values($links);
	}

	protected function insert_rows($sid, $rel_id, array $link, $user_id = null, $created = null, $created_by = null)
	{
		$now = time();
		$order = 1;
		foreach ($link['columns'] as $pair) {
			$row = array(
				'sid' => (int) $sid,
				'relationship_id' => $rel_id,
				'sort_order' => $order++,
				'from_file_id' => $link['from_file_id'],
				'from_vid' => $pair['from_vid'],
				'to_file_id' => $link['to_file_id'],
				'to_vid' => $pair['to_vid'],
				'cardinality' => $link['cardinality'],
				'notes' => $link['notes'] !== '' ? $link['notes'] : null,
				'created' => $created !== null ? (int) $created : $now,
				'changed' => $now,
				'created_by' => $created_by !== null ? (int) $created_by : ($user_id ? (int) $user_id : null),
				'changed_by' => $user_id ? (int) $user_id : null,
			);
			if (!$this->db->insert(self::TABLE, $row)) {
				$err = $this->db->error();
				throw new Exception('Failed to save relationship ' . $rel_id . ': ' . $err['message']);
			}
		}
	}

	protected function delete_rows($sid, array $relationship_ids)
	{
		$relationship_ids = $this->clean_list($relationship_ids);
		if (!$relationship_ids) {
			return 0;
		}
		$this->db->where('sid', (int) $sid);
		$this->db->where_in('relationship_id', $relationship_ids);
		$this->db->delete(self::TABLE);
		return $this->db->affected_rows();
	}

	protected function first_row_value($sid, $rel_id, $field)
	{
		$this->db->select($field);
		$this->db->where('sid', (int) $sid);
		$this->db->where('relationship_id', $rel_id);
		$this->db->order_by('sort_order', 'ASC');
		$this->db->limit(1);
		$row = $this->db->get(self::TABLE)->row_array();
		return $row && $row[$field] !== null ? $row[$field] : null;
	}

	/** @return array file_id => true */
	protected function project_file_ids($sid)
	{
		$this->db->select('file_id');
		$this->db->where('sid', (int) $sid);
		$out = array();
		foreach ($this->db->get('editor_data_files')->result_array() as $row) {
			$out[(string) $row['file_id']] = true;
		}
		return $out;
	}

	/** @return array vid => file_id */
	protected function project_vid_files($sid)
	{
		$this->db->select('vid, fid');
		$this->db->where('sid', (int) $sid);
		$out = array();
		foreach ($this->db->get('editor_variables')->result_array() as $row) {
			$vid = trim((string) $row['vid']);
			if ($vid !== '') {
				$out[$vid] = (string) $row['fid'];
			}
		}
		return $out;
	}

	protected function link_resolves(array $link, array $files, array $vid_file)
	{
		if (!isset($files[$link['from_file_id']]) || !isset($files[$link['to_file_id']])) {
			return false;
		}
		foreach ($link['columns'] as $pair) {
			if (!isset($vid_file[$pair['from_vid']]) || $vid_file[$pair['from_vid']] !== $link['from_file_id']) {
				return false;
			}
			if (!isset($vid_file[$pair['to_vid']]) || $vid_file[$pair['to_vid']] !== $link['to_file_id']) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The same link read the other way: files swapped and each column pair flipped.
	 */
	protected function reverse_link(array $link)
	{
		$columns = array();
		foreach ($link['columns'] as $pair) {
			$columns[] = array('from_vid' => $pair['to_vid'], 'to_vid' => $pair['from_vid']);
		}
		return array(
			'from_file_id' => $link['to_file_id'],
			'to_file_id' => $link['from_file_id'],
			'columns' => $columns,
		);
	}

	protected function signature(array $link)
	{
		$pairs = array();
		foreach ($link['columns'] as $pair) {
			$pairs[] = $pair['from_vid'] . '>' . $pair['to_vid'];
		}
		sort($pairs);
		return $link['from_file_id'] . '>' . $link['to_file_id'] . ':' . implode(',', $pairs);
	}

	protected function clean_list(array $values)
	{
		$out = array();
		foreach ($values as $v) {
			if (is_scalar($v) && trim((string) $v) !== '') {
				$out[trim((string) $v)] = true;
			}
		}
		return array_keys($out);
	}
}
