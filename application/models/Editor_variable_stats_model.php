<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * variable_stats — data-owned summary statistics. No product rules.
 */
class Editor_variable_stats_model extends CI_Model {

	private $table = 'variable_stats';

	private $fields = array(
		'variable_uid',
		'sid',
		'sum_stats',
		'min_value',
		'max_value',
		'distinct_value_count',
		'labelled_value_count',
		'sysmiss_count',
		'frequencies_skipped_reason',
		'source',
		'computed_weight_uid',
		'is_stale',
		'created',
		'changed',
	);

	public function get($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$row = $this->db->get($this->table)->row_array();
		if (!$row) {
			return false;
		}
		return $this->decode_row($row);
	}

	public function get_many(array $variable_uids)
	{
		$variable_uids = array_values(array_unique(array_map('intval', $variable_uids)));
		if (!$variable_uids) {
			return array();
		}
		$this->db->where_in('variable_uid', $variable_uids);
		$rows = $this->db->get($this->table)->result_array();
		$out = array();
		foreach ($rows as $row) {
			$row = $this->decode_row($row);
			$out[(int) $row['variable_uid']] = $row;
		}
		return $out;
	}

	public function upsert($variable_uid, $sid, array $options)
	{
		$variable_uid = (int) $variable_uid;
		$now = (int) date('U');
		$row = array(
			'variable_uid' => $variable_uid,
			'sid' => (int) $sid,
			'changed' => $now,
		);
		foreach ($this->fields as $key) {
			if ($key === 'variable_uid' || $key === 'sid' || $key === 'changed' || $key === 'created') {
				continue;
			}
			if (!array_key_exists($key, $options)) {
				continue;
			}
			$row[$key] = $this->encode_field($key, $options[$key]);
		}

		$existing = $this->get($variable_uid);
		if ($existing) {
			$this->db->where('variable_uid', $variable_uid);
			$this->db->update($this->table, $row);
		} else {
			$row['created'] = $now;
			if (!isset($row['is_stale'])) {
				$row['is_stale'] = 0;
			}
			$this->db->insert($this->table, $row);
		}
		return $this->get($variable_uid);
	}

	public function mark_stale($variable_uid, $sid = null)
	{
		$variable_uid = (int) $variable_uid;
		$existing = $this->get($variable_uid);
		if ($existing) {
			$this->db->where('variable_uid', $variable_uid);
			$this->db->update($this->table, array(
				'is_stale' => 1,
				'changed' => (int) date('U'),
			));
			return true;
		}
		if ($sid === null) {
			return false;
		}
		$this->db->insert($this->table, array(
			'variable_uid' => $variable_uid,
			'sid' => (int) $sid,
			'is_stale' => 1,
			'created' => (int) date('U'),
			'changed' => (int) date('U'),
		));
		return true;
	}

	/**
	 * Mark every variable in a data file stale (P2-14: data replace / data_changed bump).
	 * Upserts a stats row when one is missing so the UI can show the banner.
	 *
	 * @return int number of variables marked
	 */
	public function mark_stale_for_file($sid, $fid)
	{
		$sid = (int) $sid;
		$fid = (string) $fid;
		$this->load->model('Editor_variable_model');
		$uids = $this->Editor_variable_model->list_uids_ordered_for_file($sid, $fid);
		$n = 0;
		foreach ($uids as $uid) {
			if ($this->mark_stale((int) $uid, $sid)) {
				$n++;
			}
		}
		return $n;
	}

	private function decode_row(array $row)
	{
		if (isset($row['sum_stats'])) {
			$row['sum_stats'] = $this->decode_json($row['sum_stats']);
		}
		$row['is_stale'] = (int) $row['is_stale'];
		$row['variable_uid'] = (int) $row['variable_uid'];
		$row['sid'] = (int) $row['sid'];
		return $row;
	}

	private function encode_field($key, $value)
	{
		if ($key === 'sum_stats') {
			if ($value === null) {
				return null;
			}
			if (is_string($value)) {
				return $value;
			}
			// Keep float digits past PHP's default precision=14 (F-08 / P2-5).
			$prev = ini_get('serialize_precision');
			if ((string) $prev !== '-1') {
				ini_set('serialize_precision', '-1');
			}
			$encoded = json_encode($value);
			if ((string) $prev !== '-1') {
				ini_set('serialize_precision', $prev);
			}
			return $encoded;
		}
		if ($key === 'min_value' || $key === 'max_value') {
			$this->load->helper('variable_limits');
			return variable_numeric_to_stored_string($value);
		}
		if ($key === 'is_stale') {
			return $value ? 1 : 0;
		}
		return $value;
	}

	private function decode_json($value)
	{
		if ($value === null || $value === '') {
			return null;
		}
		if (is_array($value)) {
			return $value;
		}
		$decoded = json_decode($value, true);
		return is_array($decoded) ? $decoded : null;
	}
}
