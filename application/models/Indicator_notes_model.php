<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Storage for indicator data notes (table indicator_notes). Rows come back with `dims` decoded:
 * null (attached through the data), array() (dataset note) or column => codes.
 * Validation lives in the Indicator_notes library.
 */
class Indicator_notes_model extends CI_Model {

	protected $table = 'indicator_notes';

	protected $write_fields = array(
		'note_idno', 'type', 'note', 'dims', 'time_from', 'time_to', 'time_start', 'time_end', 'source', 'sort_order',
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->database();
	}

	/** True when the notes table exists (migration has run). */
	public function table_ready()
	{
		return $this->db->table_exists($this->table);
	}

	/**
	 * All notes of an indicator in display order.
	 *
	 * @param int $sid
	 * @return array
	 */
	public function get_all($sid)
	{
		if (!$this->table_ready()) {
			return array();
		}
		$rows = $this->db->where('sid', (int) $sid)
			->order_by('sort_order', 'ASC')
			->order_by('id', 'ASC')
			->get($this->table)->result_array();
		return array_map(array($this, 'decode'), $rows);
	}

	/**
	 * Number of notes of an indicator.
	 *
	 * @param int $sid
	 * @return int
	 */
	public function count($sid)
	{
		if (!$this->table_ready()) {
			return 0;
		}
		return (int) $this->db->where('sid', (int) $sid)->count_all_results($this->table);
	}

	/**
	 * @param int $sid
	 * @param int $id
	 * @return array|null
	 */
	public function get($sid, $id)
	{
		if (!$this->table_ready()) {
			return null;
		}
		$row = $this->db->where('sid', (int) $sid)->where('id', (int) $id)->get($this->table)->row_array();
		return $row ? $this->decode($row) : null;
	}

	/**
	 * Note attached through the data with this note_idno.
	 *
	 * @param int    $sid
	 * @param string $note_idno
	 * @return array|null
	 */
	public function get_by_idno($sid, $note_idno)
	{
		if (!$this->table_ready()) {
			return null;
		}
		$row = $this->db->where('sid', (int) $sid)->where('note_idno', (string) $note_idno)->get($this->table)->row_array();
		return $row ? $this->decode($row) : null;
	}

	/**
	 * @param int   $sid
	 * @param array $fields normalized fields (dims as array|null)
	 * @param int|null $user_id
	 * @return int new id
	 */
	public function insert($sid, array $fields, $user_id = null)
	{
		$row = $this->encode($fields);
		$row['sid'] = (int) $sid;
		if (!isset($row['sort_order'])) {
			$row['sort_order'] = $this->next_sort_order($sid);
		}
		if (!isset($row['source'])) {
			$row['source'] = 'manual';
		}
		$row['created'] = $row['changed'] = time();
		$row['created_by'] = $row['changed_by'] = $user_id;
		if (!$this->db->insert($this->table, $row)) {
			$err = $this->db->error();
			throw new Exception('Could not save the note: ' . $err['message']);
		}
		return (int) $this->db->insert_id();
	}

	/**
	 * @param int   $sid
	 * @param int   $id
	 * @param array $fields
	 * @param int|null $user_id
	 */
	public function update($sid, $id, array $fields, $user_id = null)
	{
		$row = $this->encode($fields);
		$row['changed'] = time();
		$row['changed_by'] = $user_id;
		$this->db->where('sid', (int) $sid)->where('id', (int) $id);
		if (!$this->db->update($this->table, $row)) {
			$err = $this->db->error();
			throw new Exception('Could not save the note: ' . $err['message']);
		}
	}

	/**
	 * @param int $sid
	 * @param int $id
	 * @return bool true when a row was deleted
	 */
	public function delete($sid, $id)
	{
		$this->db->where('sid', (int) $sid)->where('id', (int) $id)->delete($this->table);
		return $this->db->affected_rows() > 0;
	}

	/**
	 * Delete several notes of one indicator.
	 *
	 * @param int   $sid
	 * @param int[] $ids
	 * @return int rows deleted
	 */
	public function delete_ids($sid, array $ids)
	{
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (empty($ids) || !$this->table_ready()) {
			return 0;
		}
		$this->db->where('sid', (int) $sid)->where_in('id', $ids)->delete($this->table);
		return $this->db->affected_rows();
	}

	/**
	 * Delete all notes of an indicator.
	 *
	 * @param int $sid
	 * @return int rows deleted
	 */
	public function delete_all($sid)
	{
		if (!$this->table_ready()) {
			return 0;
		}
		$this->db->where('sid', (int) $sid)->delete($this->table);
		return $this->db->affected_rows();
	}

	/**
	 * Copy all notes from one project to another (note_idno kept).
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return int notes copied
	 */
	public function copy_all($source_sid, $target_sid)
	{
		if (!$this->table_ready()) {
			return 0;
		}
		$rows = $this->db->where('sid', (int) $source_sid)->get($this->table)->result_array();
		foreach ($rows as $row) {
			unset($row['id']);
			$row['sid'] = (int) $target_sid;
			if (!$this->db->insert($this->table, $row)) {
				$err = $this->db->error();
				throw new Exception('FAILED_TO_COPY_INDICATOR_NOTES: ' . $err['message']);
			}
		}
		return count($rows);
	}

	/**
	 * @param int $sid
	 * @return int
	 */
	public function next_sort_order($sid)
	{
		$row = $this->db->select_max('sort_order', 'm')->where('sid', (int) $sid)->get($this->table)->row_array();
		return $row && $row['m'] !== null ? (int) $row['m'] + 1 : 1;
	}

	/** Decode a DB row: dims JSON => array|null; numeric fields as ints. */
	public function decode(array $row)
	{
		if ($row['dims'] === null || $row['dims'] === '') {
			$row['dims'] = $row['dims'] === null ? null : array();
		} else {
			$d = json_decode($row['dims'], true);
			$row['dims'] = is_array($d) ? $d : array();
		}
		$row['id'] = (int) $row['id'];
		$row['sid'] = (int) $row['sid'];
		$row['sort_order'] = (int) $row['sort_order'];
		return $row;
	}

	/** Only writable fields; dims as JSON ('{}' for a dataset note, NULL when attached through the data). */
	protected function encode(array $fields)
	{
		$row = array();
		foreach ($this->write_fields as $f) {
			if (array_key_exists($f, $fields)) {
				$row[$f] = $fields[$f];
			}
		}
		if (array_key_exists('dims', $row)) {
			$row['dims'] = $row['dims'] === null ? null : json_encode((object) $row['dims'], JSON_UNESCAPED_UNICODE);
		}
		return $row;
	}
}
