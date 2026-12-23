<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * variable_missing: what a variable declares missing (docs/variable-subsystem/missing-values-model.md).
 *
 * Rows are one of:
 *   kind=value     value = ValueKey of a data value (98, "NA")
 *   kind=extended  value = Stata extended missing letter, lower case, no dot ("a" for .a)
 *   kind=range     range_min / range_max, inclusive; NULL end = open (SPSS LO / HI)
 *
 * No product rules — Variable_service normalises input and derives everything else.
 */
class Editor_variable_missing_model extends CI_Model {

	private $table = 'variable_missing';

	/**
	 * @return array<int, array> rows for one variable, in declaration order
	 */
	public function list_for_uid($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->order_by('sort_order', 'ASC');
		$this->db->order_by('id', 'ASC');
		return $this->decode($this->db->get($this->table)->result_array());
	}

	/**
	 * @return array<int, array<int, array>> rows keyed by variable uid (uids without rows are absent)
	 */
	public function list_for_uids(array $variable_uids)
	{
		$variable_uids = array_values(array_unique(array_filter(array_map('intval', $variable_uids))));
		if (!$variable_uids) {
			return array();
		}
		$out = array();
		foreach (array_chunk($variable_uids, 1000) as $chunk) {
			$this->db->where_in('variable_uid', $chunk);
			$this->db->order_by('variable_uid', 'ASC');
			$this->db->order_by('sort_order', 'ASC');
			$this->db->order_by('id', 'ASC');
			foreach ($this->decode($this->db->get($this->table)->result_array()) as $row) {
				$out[(int) $row['variable_uid']][] = $row;
			}
		}
		return $out;
	}

	/**
	 * Rows for every variable of a data file, keyed by variable uid.
	 */
	public function list_for_file($sid, $fid)
	{
		$this->db->select('m.*');
		$this->db->from($this->table . ' m');
		$this->db->join('editor_variables v', 'v.uid = m.variable_uid');
		$this->db->where('v.sid', (int) $sid);
		$this->db->where('v.fid', (string) $fid);
		$this->db->order_by('m.variable_uid', 'ASC');
		$this->db->order_by('m.sort_order', 'ASC');
		$this->db->order_by('m.id', 'ASC');
		$out = array();
		foreach ($this->decode($this->db->get()->result_array()) as $row) {
			$out[(int) $row['variable_uid']][] = $row;
		}
		return $out;
	}

	/**
	 * Replace all declarations of one variable.
	 *
	 * @param array $rows normalised rows (kind, value, range_min, range_max)
	 */
	public function replace_for_variable($variable_uid, $sid, array $rows)
	{
		$variable_uid = (int) $variable_uid;
		$this->db->where('variable_uid', $variable_uid);
		$this->db->delete($this->table);
		$this->insert_rows($variable_uid, $sid, $rows, 0);
	}

	/**
	 * Add rows that are not declared yet (same kind + value, or same range).
	 */
	public function add_rows($variable_uid, $sid, array $rows)
	{
		$existing = $this->list_for_uid($variable_uid);
		$new = array();
		foreach ($rows as $row) {
			$found = false;
			foreach ($existing as $e) {
				if (self::same($e, $row)) {
					$found = true;
					break;
				}
			}
			if (!$found) {
				$new[] = $row;
				$existing[] = $row;
			}
		}
		$order = 0;
		foreach ($existing as $e) {
			if (isset($e['sort_order'])) {
				$order = max($order, (int) $e['sort_order'] + 1);
			}
		}
		$this->insert_rows((int) $variable_uid, $sid, $new, $order);
		return count($new);
	}

	/**
	 * Remove value / extended rows by their stored value.
	 */
	public function remove_codes($variable_uid, array $kind_values)
	{
		$removed = 0;
		foreach ($kind_values as $kv) {
			$this->db->where('variable_uid', (int) $variable_uid);
			$this->db->where('kind', $kv['kind']);
			$this->db->where('value', (string) $kv['value']);
			$this->db->delete($this->table);
			$removed += (int) $this->db->affected_rows();
		}
		return $removed;
	}

	public static function same(array $a, array $b)
	{
		if ($a['kind'] !== $b['kind']) {
			return false;
		}
		if ($a['kind'] === 'range') {
			return self::num_eq(isset($a['range_min']) ? $a['range_min'] : null, isset($b['range_min']) ? $b['range_min'] : null)
				&& self::num_eq(isset($a['range_max']) ? $a['range_max'] : null, isset($b['range_max']) ? $b['range_max'] : null);
		}
		return (string) $a['value'] === (string) $b['value'];
	}

	private static function num_eq($a, $b)
	{
		if ($a === null || $b === null) {
			return $a === null && $b === null;
		}
		return (float) $a === (float) $b;
	}

	private function insert_rows($variable_uid, $sid, array $rows, $order)
	{
		if (!$rows) {
			return;
		}
		$now = (int) date('U');
		$batch = array();
		foreach ($rows as $row) {
			$batch[] = array(
				'variable_uid' => (int) $variable_uid,
				'sid' => (int) $sid,
				'kind' => $row['kind'],
				'value' => $row['kind'] === 'range' ? null : (string) $row['value'],
				'range_min' => $row['kind'] === 'range' ? $row['range_min'] : null,
				'range_max' => $row['kind'] === 'range' ? $row['range_max'] : null,
				'sort_order' => $order++,
				'created' => $now,
				'changed' => $now,
			);
		}
		$this->db->insert_batch($this->table, $batch);
	}

	private function decode(array $rows)
	{
		foreach ($rows as $i => $row) {
			$rows[$i]['range_min'] = $row['range_min'] === null ? null : (float) $row['range_min'];
			$rows[$i]['range_max'] = $row['range_max'] === null ? null : (float) $row['range_max'];
		}
		return $rows;
	}
}
