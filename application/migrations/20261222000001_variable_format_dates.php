<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');
require_once(APPPATH . 'libraries/Date_formats.php');

/**
 * Display format and date category in the DDI-aligned var_format (Date_formats).
 *
 * Imports kept the file's format only as doc.var_format.data_format with an is_date flag
 * (and a copy of it all in doc.var_format_original), so field_format stayed empty and
 * nothing could use it. This moves the format into field_format (var_format.name), names
 * the date category (date / datetime / time, now also for Stata %tC), records both as
 * the file's source, and drops the old keys. A field_format already set is kept.
 */
class Migration_Variable_format_dates extends MY_Migration {

	const BATCH = 1000;

	public function up()
	{
		$last_uid = 0;
		$changed = 0;
		$dates = 0;
		while (true) {
			$rows = $this->db->query(
				"SELECT uid, field_dtype, field_format, doc FROM editor_variables
				WHERE uid > ? AND doc IS NOT NULL
				AND JSON_CONTAINS_PATH(doc, 'one', '$.var_format.data_format', '$.var_format.is_date', '$.var_format_original')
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
				if (!is_array($doc)) {
					continue;
				}
				$result = Date_formats::backfill($row['field_format'], $row['field_dtype'], $doc);
				if ($result === null) {
					continue;
				}
				$update = array('doc' => json_encode($result['doc'], JSON_UNESCAPED_UNICODE));
				if ($result['field_format'] !== $row['field_format']) {
					$update['field_format'] = $result['field_format'];
				}
				$this->db->where('uid', $last_uid)->update('editor_variables', $update);
				$changed++;
				if (isset($result['doc']['var_format']['category'])) {
					$dates++;
				}
			}
			$this->db->trans_complete();
			if ($this->db->trans_status() === false) {
				$error = $this->db->error();
				throw new Exception('Migration_Variable_format_dates: update failed near uid ' . $last_uid . ': ' . $error['message']);
			}
		}

		$message = "Migration_Variable_format_dates: {$changed} variables updated, {$dates} with a date category";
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
