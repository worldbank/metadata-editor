<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * variable_categories (user), variable_categories_source (extract), variable_frequencies (data).
 * No product rules — Variable_service decides who may write which table.
 */
class Editor_variable_category_model extends CI_Model {

	private $table_categories = 'variable_categories';
	private $table_source = 'variable_categories_source';
	private $table_frequencies = 'variable_frequencies';

	/**
	 * Whether a category row carries documentation beyond the value itself.
	 * Used when translating exchange payloads (var_catgry), where frequencies and labels
	 * share one list — blank entries there are usually frequency-only rows, not user work.
	 * User upserts may store a value with an empty label on purpose; that path does not
	 * call this.
	 *
	 * @param array $row value/labl/txt
	 * @return bool
	 */
	public static function has_authored_content(array $row)
	{
		if (isset($row['labl']) && trim((string) $row['labl']) !== '') {
			return true;
		}
		// Missing declarations live in variable_missing, not on category rows.
		return isset($row['txt']) && trim((string) $row['txt']) !== '';
	}

	public function list_categories_all($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->order_by('sort_order', 'ASC');
		$this->db->order_by('id', 'ASC');
		return $this->db->get($this->table_categories)->result_array();
	}

	public function replace_categories($variable_uid, $sid, array $rows)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$this->db->where('variable_uid', $variable_uid);
		$this->db->delete($this->table_categories);

		$now = (int) date('U');
		$batch = array();
		$order = 0;
		foreach ($rows as $row) {
			if (!isset($row['value']) || !self::has_authored_content($row)) {
				continue;
			}
			if (isset($row['labl'])) {
				$row['labl'] = trim((string) $row['labl']);
			}
			if (isset($row['labl']) && strlen((string) $row['labl']) > 300) {
				throw new Exception('Category label cannot be longer than 300 characters.');
			}
			$batch[] = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $row['value'],
				'labl' => isset($row['labl']) ? $row['labl'] : null,
				'txt' => isset($row['txt']) ? $row['txt'] : null,
				'is_missing' => !empty($row['is_missing']) ? 1 : 0,
				'sort_order' => isset($row['sort_order']) ? (int) $row['sort_order'] : $order,
				'created' => $now,
				'changed' => $now,
			);
			$order++;
		}
		if ($batch) {
			$this->db->insert_batch($this->table_categories, $batch);
		}
		return count($batch);
	}

	public function delete_category_values($variable_uid, array $values)
	{
		if (!$values) {
			return 0;
		}
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->where_in('value', $values);
		$this->db->delete($this->table_categories);
		return $this->db->affected_rows();
	}

	public function delete_all_categories($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->delete($this->table_categories);
		return (int) $this->db->affected_rows();
	}

	public function list_source_labels($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->order_by('value', 'ASC');
		return $this->db->get($this->table_source)->result_array();
	}

	public function replace_source_labels($variable_uid, $sid, array $rows)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$this->db->where('variable_uid', $variable_uid);
		$this->db->delete($this->table_source);

		$batch = array();
		foreach ($rows as $row) {
			if (!isset($row['value'])) {
				continue;
			}
			$batch[] = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $row['value'],
				'labl' => isset($row['labl']) ? $row['labl'] : null,
			);
		}
		if ($batch) {
			$this->db->insert_batch($this->table_source, $batch);
		}
		return count($batch);
	}

	public function list_frequencies($variable_uid)
	{
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->order_by('value', 'ASC');
		return $this->db->get($this->table_frequencies)->result_array();
	}

	public function replace_frequencies($variable_uid, $sid, array $rows)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$this->db->where('variable_uid', $variable_uid);
		$this->db->delete($this->table_frequencies);

		$this->load->helper('variable_limits');
		$batch = array();
		foreach ($rows as $row) {
			if (!isset($row['value']) || !isset($row['freq'])) {
				continue;
			}
			$freq_wgtd = null;
			if (isset($row['freq_wgtd']) && $row['freq_wgtd'] !== null && $row['freq_wgtd'] !== '') {
				// Full-precision string so CI/mysqli insert does not (string)$float at precision 14 (F-08).
				$freq_wgtd = variable_numeric_to_stored_string($row['freq_wgtd']);
			}
			$batch[] = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $row['value'],
				'freq' => (int) $row['freq'],
				'freq_wgtd' => $freq_wgtd,
			);
		}
		if ($batch) {
			$this->db->insert_batch($this->table_frequencies, $batch);
		}
		return count($batch);
	}

	/**
	 * User vs source label diff. Empty source → has_source false (do not treat as all-added).
	 *
	 * @return array
	 */
	public function drift_counts($variable_uid)
	{
		$variable_uid = (int) $variable_uid;
		$source_n = $this->db->where('variable_uid', $variable_uid)->count_all_results($this->table_source);
		if ((int) $source_n === 0) {
			return array(
				'has_source' => false,
				'relabelled' => 0,
				'user_added' => 0,
				'source_only' => 0,
			);
		}

		$relabelled = $this->db->query(
			'SELECT COUNT(*) AS n
			FROM `' . $this->table_categories . '` c
			INNER JOIN `' . $this->table_source . '` s
				ON s.variable_uid = c.variable_uid AND s.value = c.value
			WHERE c.variable_uid = ?
				AND NOT (c.labl <=> s.labl)',
			array($variable_uid)
		)->row_array();

		$user_added = $this->db->query(
			'SELECT COUNT(*) AS n
			FROM `' . $this->table_categories . '` c
			LEFT JOIN `' . $this->table_source . '` s
				ON s.variable_uid = c.variable_uid AND s.value = c.value
			WHERE c.variable_uid = ? AND s.value IS NULL',
			array($variable_uid)
		)->row_array();

		$source_only = $this->db->query(
			'SELECT COUNT(*) AS n
			FROM `' . $this->table_source . '` s
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = s.variable_uid AND c.value = s.value
			WHERE s.variable_uid = ? AND c.value IS NULL',
			array($variable_uid)
		)->row_array();

		return array(
			'has_source' => true,
			'relabelled' => (int) $relabelled['n'],
			'user_added' => (int) $user_added['n'],
			'source_only' => (int) $source_only['n'],
		);
	}

	public function upsert_categories($variable_uid, $sid, array $rows)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$now = (int) date('U');
		$n = 0;
		foreach ($rows as $row) {
			if (!isset($row['value'])) {
				continue;
			}
			$value = $row['value'];
			if (array_key_exists('labl', $row)) {
				$row['labl'] = trim((string) $row['labl']);
			}
			if (array_key_exists('labl', $row) && strlen((string) $row['labl']) > 300) {
				throw new Exception('Category label cannot be longer than 300 characters.');
			}
			$existing = $this->db->where('variable_uid', $variable_uid)->where('value', $value)->get($this->table_categories)->row_array();
			$data = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $value,
				'labl' => array_key_exists('labl', $row) ? $row['labl'] : (isset($existing['labl']) ? $existing['labl'] : null),
				'txt' => array_key_exists('txt', $row) ? $row['txt'] : (isset($existing['txt']) ? $existing['txt'] : null),
				'is_missing' => array_key_exists('is_missing', $row)
					? (!empty($row['is_missing']) ? 1 : 0)
					: (isset($existing['is_missing']) ? (int) $existing['is_missing'] : 0),
				'sort_order' => array_key_exists('sort_order', $row)
					? (int) $row['sort_order']
					: (isset($existing['sort_order']) ? (int) $existing['sort_order'] : $n),
				'changed' => $now,
			);
			// A value with an empty label is still a category the user claimed. Removal is
			// explicit via delete_category_values(), not by clearing the label.
			if ($existing) {
				$this->db->where('id', (int) $existing['id']);
				$this->db->update($this->table_categories, $data);
			} else {
				$data['created'] = $now;
				$this->db->insert($this->table_categories, $data);
			}
			$n++;
		}
		return $n;
	}

	/**
	 * Claim every observed value that does not yet have a category row. Labels stay empty —
	 * the user fills them in. Import paths must not call this; they use payload_to_categories,
	 * which still skips frequency-only blanks.
	 *
	 * @return int rows inserted
	 */
	/**
	 * Snapshot values that are not already categories. 0 when the snapshot is empty.
	 */
	public function source_missing_count($variable_uid)
	{
		$variable_uid = (int) $variable_uid;
		$row = $this->db->query(
			'SELECT COUNT(*) AS n
			FROM `' . $this->table_source . '` s
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = s.variable_uid AND c.value = s.value
			WHERE s.variable_uid = ? AND c.value IS NULL',
			array($variable_uid)
		)->row_array();
		return $row ? (int) $row['n'] : 0;
	}

	/**
	 * Insert snapshot rows whose value is not already a category. Existing rows,
	 * including labels the user edited, are not updated.
	 *
	 * @return int rows inserted
	 */
	public function insert_categories_from_source($variable_uid, $sid)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$values = $this->db->query(
			'SELECT s.value AS value, s.labl AS labl
			FROM `' . $this->table_source . '` s
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = s.variable_uid AND c.value = s.value
			WHERE s.variable_uid = ? AND c.value IS NULL
			ORDER BY s.value ASC',
			array($variable_uid)
		)->result_array();

		if (!$values) {
			return 0;
		}

		$now = (int) date('U');
		$order = $this->category_count($variable_uid);
		$batch = array();
		foreach ($values as $row) {
			$batch[] = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $row['value'],
				'labl' => isset($row['labl']) ? $row['labl'] : '',
				'txt' => null,
				'is_missing' => 0,
				'sort_order' => $order,
				'created' => $now,
				'changed' => $now,
			);
			$order++;
		}
		$this->db->insert_batch($this->table_categories, $batch);
		return count($batch);
	}

	public function insert_categories_from_frequencies($variable_uid, $sid)
	{
		$variable_uid = (int) $variable_uid;
		$sid = (int) $sid;
		$values = $this->db->query(
			'SELECT f.value AS value
			FROM `' . $this->table_frequencies . '` f
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = f.variable_uid AND c.value = f.value
			WHERE f.variable_uid = ? AND c.id IS NULL
			ORDER BY f.value ASC',
			array($variable_uid)
		)->result_array();

		if (!$values) {
			return 0;
		}

		$now = (int) date('U');
		$order = $this->category_count($variable_uid);
		$batch = array();
		foreach ($values as $row) {
			$batch[] = array(
				'variable_uid' => $variable_uid,
				'sid' => $sid,
				'value' => $row['value'],
				'labl' => '',
				'txt' => null,
				'is_missing' => 0,
				'sort_order' => $order,
				'created' => $now,
				'changed' => $now,
			);
			$order++;
		}
		$this->db->insert_batch($this->table_categories, $batch);
		return count($batch);
	}

	/**
	 * One page of user labels. Keyset cursor derives from the same columns as the sort, so paging
	 * cannot skip or repeat rows. Only index-backed sorts are accepted (see uq_cat_value / idx_cat_order).
	 *
	 * @param string $sort value|sort_order
	 * @param string $dir  asc|desc
	 * @param array|null $cursor {value} or {sort_order, id} from the previous page
	 */
	public function list_categories_sorted($variable_uid, $sort = 'value', $dir = 'asc', $cursor = null, $limit = 200, $filters = array())
	{
		$variable_uid = (int) $variable_uid;
		$limit = max(1, (int) $limit);
		$desc = ($dir === 'desc');
		$cmp = $desc ? '<' : '>';
		$order = $desc ? 'DESC' : 'ASC';

		$sql = 'SELECT id, value, labl, txt, is_missing, sort_order
			FROM `' . $this->table_categories . '`
			WHERE variable_uid = ?';
		$params = array($variable_uid);
		$this->append_category_filters($sql, $params, $filters);

		if ($sort === 'sort_order') {
			if (is_array($cursor) && isset($cursor['sort_order'], $cursor['id'])) {
				$sql .= ' AND (sort_order ' . $cmp . ' ? OR (sort_order = ? AND id ' . $cmp . ' ?))';
				$params[] = (int) $cursor['sort_order'];
				$params[] = (int) $cursor['sort_order'];
				$params[] = (int) $cursor['id'];
			}
			$sql .= ' ORDER BY sort_order ' . $order . ', id ' . $order;
		} else {
			if (is_array($cursor) && isset($cursor['value'])) {
				$sql .= ' AND value ' . $cmp . ' ?';
				$params[] = $cursor['value'];
			}
			$sql .= ' ORDER BY value ' . $order;
		}

		$sql .= ' LIMIT ' . $limit;

		return $this->db->query($sql, $params)->result_array();
	}

	/**
	 * One page of observed values, optionally with labels joined.
	 * Sorting by freq uses idx_freq_top; the cursor carries (freq, value) because many values
	 * can share a frequency.
	 *
	 * @param string $sort freq|value
	 * @param string $dir  asc|desc
	 * @param array|null $cursor {value} or {freq, value} from the previous page
	 */
	public function list_frequencies_sorted($variable_uid, $sort = 'freq', $dir = 'desc', $cursor = null, $limit = 200, $with_labels = false)
	{
		$variable_uid = (int) $variable_uid;
		$limit = max(1, (int) $limit);
		$desc = ($dir === 'desc');
		$cmp = $desc ? '<' : '>';
		$order = $desc ? 'DESC' : 'ASC';

		$select = 'f.value, f.freq, f.freq_wgtd';
		$join = '';
		if ($with_labels) {
			$select .= ', c.labl, c.is_missing';
			$join = ' LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = f.variable_uid AND c.value = f.value';
		}

		$sql = 'SELECT ' . $select . ' FROM `' . $this->table_frequencies . '` f' . $join . ' WHERE f.variable_uid = ?';
		$params = array($variable_uid);

		if ($sort === 'value') {
			if (is_array($cursor) && isset($cursor['value'])) {
				$sql .= ' AND f.value ' . $cmp . ' ?';
				$params[] = $cursor['value'];
			}
			$sql .= ' ORDER BY f.value ' . $order;
		} else {
			// Value always ascends within a frequency so the tiebreak is stable in both directions.
			if (is_array($cursor) && isset($cursor['freq'], $cursor['value'])) {
				$sql .= ' AND (f.freq ' . $cmp . ' ? OR (f.freq = ? AND f.value > ?))';
				$params[] = (int) $cursor['freq'];
				$params[] = (int) $cursor['freq'];
				$params[] = $cursor['value'];
			}
			$sql .= ' ORDER BY f.freq ' . $order . ', f.value ASC';
		}

		$sql .= ' LIMIT ' . $limit;

		return $this->db->query($sql, $params)->result_array();
	}

	/**
	 * One page of observed values that have no user label (anti-join).
	 * Same sort/cursor contract as list_frequencies_sorted.
	 */
	public function unlabelled_sorted($variable_uid, $sort = 'freq', $dir = 'desc', $cursor = null, $limit = 200)
	{
		$variable_uid = (int) $variable_uid;
		$limit = max(1, (int) $limit);
		$desc = ($dir === 'desc');
		$cmp = $desc ? '<' : '>';
		$order = $desc ? 'DESC' : 'ASC';

		$sql = 'SELECT f.value, f.freq, f.freq_wgtd
			FROM `' . $this->table_frequencies . '` f
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = f.variable_uid AND c.value = f.value
			WHERE f.variable_uid = ? AND c.id IS NULL';
		$params = array($variable_uid);

		if ($sort === 'value') {
			if (is_array($cursor) && isset($cursor['value'])) {
				$sql .= ' AND f.value ' . $cmp . ' ?';
				$params[] = $cursor['value'];
			}
			$sql .= ' ORDER BY f.value ' . $order;
		} else {
			if (is_array($cursor) && isset($cursor['freq'], $cursor['value'])) {
				$sql .= ' AND (f.freq ' . $cmp . ' ? OR (f.freq = ? AND f.value > ?))';
				$params[] = (int) $cursor['freq'];
				$params[] = (int) $cursor['freq'];
				$params[] = $cursor['value'];
			}
			$sql .= ' ORDER BY f.freq ' . $order . ', f.value ASC';
		}

		$sql .= ' LIMIT ' . $limit;

		return $this->db->query($sql, $params)->result_array();
	}

	/**
	 * Frequency rows for an explicit set of values (page-scoped join, no full scan).
	 */
	public function frequencies_by_values($variable_uid, array $values)
	{
		if (!$values) {
			return array();
		}
		$this->db->where('variable_uid', (int) $variable_uid);
		$this->db->where_in('value', $values);
		return $this->db->get($this->table_frequencies)->result_array();
	}

	public function frequency_count($variable_uid)
	{
		return (int) $this->db->where('variable_uid', (int) $variable_uid)->count_all_results($this->table_frequencies);
	}

	public function frequency_total($variable_uid)
	{
		$row = $this->db->query(
			'SELECT SUM(freq) AS total FROM `' . $this->table_frequencies . '` WHERE variable_uid = ?',
			array((int) $variable_uid)
		)->row_array();
		return $row && $row['total'] !== null ? (int) $row['total'] : 0;
	}

	public function unlabelled_count($variable_uid)
	{
		$row = $this->db->query(
			'SELECT COUNT(*) AS n
			FROM `' . $this->table_frequencies . '` f
			LEFT JOIN `' . $this->table_categories . '` c
				ON c.variable_uid = f.variable_uid AND c.value = f.value
			WHERE f.variable_uid = ?
				AND c.id IS NULL',
			array((int) $variable_uid)
		)->row_array();
		return $row ? (int) $row['n'] : 0;
	}

	public function category_count($variable_uid)
	{
		return (int) $this->db->where('variable_uid', (int) $variable_uid)->count_all_results($this->table_categories);
	}

	/**
	 * Rows with nothing but a value, left behind by projects that auto-imported every
	 * frequency as a blank category before import stopped doing that. Intentional
	 * empty-label rows the user created later look the same — run only as a one-off
	 * cleanup of that historical pollution.
	 *
	 * @param int|null $sid null for every project
	 */
	public function count_blank_categories($sid = null)
	{
		$row = $this->db->query(
			'SELECT COUNT(*) AS n FROM `' . $this->table_categories . '` WHERE ' . $this->blank_category_where($sid),
			$sid === null ? array() : array((int) $sid)
		)->row_array();
		return $row ? (int) $row['n'] : 0;
	}

	/**
	 * @param int|null $sid null for every project
	 * @return int rows removed
	 */
	public function delete_blank_categories($sid = null)
	{
		$this->db->query(
			'DELETE FROM `' . $this->table_categories . '` WHERE ' . $this->blank_category_where($sid),
			$sid === null ? array() : array((int) $sid)
		);
		return (int) $this->db->affected_rows();
	}

	private function blank_category_where($sid = null)
	{
		$where = "(labl IS NULL OR TRIM(labl) = '')"
			. " AND (txt IS NULL OR TRIM(txt) = '')";
		if ($sid !== null) {
			$where .= ' AND sid = ?';
		}
		return $where;
	}

	/**
	 * Count matching the same filters as list_categories_sorted, so `total` describes the
	 * filtered set the cursor walks rather than the whole variable.
	 */
	public function category_count_filtered($variable_uid, $filters = array())
	{
		if (empty($filters['q']) && empty($filters['value_q']) && empty($filters['labl_q']) && !isset($filters['missing'])) {
			return $this->category_count($variable_uid);
		}
		$sql = 'SELECT COUNT(*) AS n FROM `' . $this->table_categories . '` WHERE variable_uid = ?';
		$params = array((int) $variable_uid);
		$this->append_category_filters($sql, $params, $filters);
		$row = $this->db->query($sql, $params)->row_array();
		return $row ? (int) $row['n'] : 0;
	}

	/**
	 * Contains-search on value/label is a scan of one variable's rows; callers keep it bounded
	 * by only offering it per variable.
	 */
	private function append_category_filters(&$sql, array &$params, $filters)
	{
		if (!is_array($filters)) {
			return;
		}
		$escape = function ($text) {
			return '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\%', '\_'), (string) $text) . '%';
		};
		if (isset($filters['q']) && $filters['q'] !== '') {
			$like = $escape($filters['q']);
			$sql .= ' AND (value LIKE ? OR labl LIKE ?)';
			$params[] = $like;
			$params[] = $like;
		}
		if (isset($filters['value_q']) && $filters['value_q'] !== '') {
			$sql .= ' AND value LIKE ?';
			$params[] = $escape($filters['value_q']);
		}
		if (isset($filters['labl_q']) && $filters['labl_q'] !== '') {
			$sql .= ' AND labl LIKE ?';
			$params[] = $escape($filters['labl_q']);
		}
		// Declared missing codes / ranges (variable_missing), passed in by Variable_service.
		if (isset($filters['missing']) && is_array($filters['missing'])) {
			$parts = array();
			$params_missing = array();
			if (!empty($filters['missing']['codes'])) {
				$parts[] = 'value IN (' . implode(',', array_fill(0, count($filters['missing']['codes']), '?')) . ')';
				foreach ($filters['missing']['codes'] as $code) {
					$params_missing[] = (string) $code;
				}
			}
			foreach (isset($filters['missing']['ranges']) ? $filters['missing']['ranges'] : array() as $r) {
				$cond = "value REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$'";
				if ($r[0] !== null) {
					$cond .= ' AND CAST(value AS DOUBLE) >= ?';
					$params_missing[] = (float) $r[0];
				}
				if ($r[1] !== null) {
					$cond .= ' AND CAST(value AS DOUBLE) <= ?';
					$params_missing[] = (float) $r[1];
				}
				$parts[] = '(' . $cond . ')';
			}
			$match = $parts ? '(' . implode(' OR ', $parts) . ')' : '0';
			$sql .= !empty($filters['missing']['is']) ? ' AND ' . $match : ' AND NOT ' . $match;
			foreach ($params_missing as $p) {
				$params[] = $p;
			}
		}
	}

	public function category_counts_many(array $variable_uids)
	{
		$variable_uids = array_values(array_unique(array_map('intval', $variable_uids)));
		if (!$variable_uids) {
			return array();
		}
		$this->db->select('variable_uid, COUNT(*) AS n');
		$this->db->where_in('variable_uid', $variable_uids);
		$this->db->group_by('variable_uid');
		$rows = $this->db->get($this->table_categories)->result_array();
		$out = array();
		foreach ($rows as $row) {
			$out[(int) $row['variable_uid']] = (int) $row['n'];
		}
		return $out;
	}
}
