<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');
require_once(APPPATH . 'libraries/Date_formats.php');

/**
 * Date variables stored with precision + display (migration 20261222000002 as first
 * written, and the editor until 2026-12-22) get the one var_format.pattern those stand
 * for (Date_formats::effective_pattern): day + standard -> YYYY-MM-DD, day + m_d_y ->
 * MM/DD/YYYY, month + standard -> YYYY-MM, ... precision and display are removed.
 */
class Migration_Variable_date_pattern extends MY_Migration {

	const BATCH = 1000;

	public function up()
	{
		$last_uid = 0;
		$changed = 0;
		while (true) {
			$rows = $this->db->query(
				"SELECT uid, field_format, doc FROM editor_variables
				WHERE uid > ? AND doc IS NOT NULL
				AND JSON_CONTAINS_PATH(doc, 'one', '$.var_format.precision', '$.var_format.display')
				ORDER BY uid LIMIT " . self::BATCH,
				array($last_uid)
			)->result_array();
			if (!$rows) {
				break;
			}

			$this->db->trans_start();
			foreach ($rows as $row) {
				$last_uid = (int) $row['uid'];
				$doc = json_decode($row['doc'], true);
				if (!is_array($doc) || !isset($doc['var_format']) || !is_array($doc['var_format'])) {
					continue;
				}
				$format = $doc['var_format'];
				$format['name'] = $row['field_format'];
				$pattern = Date_formats::effective_pattern($format);
				unset($doc['var_format']['precision'], $doc['var_format']['display']);
				if ($pattern !== null) {
					$doc['var_format']['pattern'] = $pattern;
				}
				$this->db->where('uid', $last_uid)->update('editor_variables', array(
					'doc' => json_encode($doc, JSON_UNESCAPED_UNICODE),
				));
				$changed++;
			}
			$this->db->trans_complete();
			if ($this->db->trans_status() === false) {
				$error = $this->db->error();
				throw new Exception('Migration_Variable_date_pattern: update failed near uid ' . $last_uid . ': ' . $error['message']);
			}
		}

		$message = "Migration_Variable_date_pattern: {$changed} date variables converted to a pattern";
		log_message('info', $message);
		if (php_sapi_name() === 'cli') {
			echo $message . "\n";
		}
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
