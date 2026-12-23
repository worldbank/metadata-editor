<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');
require_once(APPPATH . 'libraries/Date_formats.php');

/**
 * Application-neutral date settings (Date_formats): every variable with a date category
 * gets var_format.pattern (YYYY-MM-DD, YYYY-MM, ...), taken from its display format name
 * (field_format) or, failing that, from the data file's format (source_name). A format
 * that says nothing usable gives the category's default pattern. Variables that already
 * have one are left alone.
 *
 * (This migration first wrote precision + display; databases that ran that version are
 * converted by 20261222000003.)
 */
class Migration_Variable_date_precision extends MY_Migration {

	const BATCH = 1000;

	public function up()
	{
		$last_uid = 0;
		$changed = 0;
		while (true) {
			$rows = $this->db->query(
				"SELECT uid, field_format, doc FROM editor_variables
				WHERE uid > ? AND doc IS NOT NULL
				AND JSON_EXTRACT(doc, '$.var_format.category') IS NOT NULL
				AND JSON_EXTRACT(doc, '$.var_format.precision') IS NULL
				AND JSON_EXTRACT(doc, '$.var_format.pattern') IS NULL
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
				if (Date_formats::normalize_category(isset($format['category']) ? $format['category'] : null) === null) {
					continue;
				}
				$format['name'] = $row['field_format'];
				$doc['var_format']['pattern'] = Date_formats::effective_pattern($format);
				$this->db->where('uid', $last_uid)->update('editor_variables', array(
					'doc' => json_encode($doc, JSON_UNESCAPED_UNICODE),
				));
				$changed++;
			}
			$this->db->trans_complete();
			if ($this->db->trans_status() === false) {
				$error = $this->db->error();
				throw new Exception('Migration_Variable_date_precision: update failed near uid ' . $last_uid . ': ' . $error['message']);
			}
		}

		$message = "Migration_Variable_date_precision: {$changed} date variables updated";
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
