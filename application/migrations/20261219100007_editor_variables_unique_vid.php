<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Variable IDs (vid) unique per project: UNIQUE(sid, vid) on editor_variables
 * (review P0-11, FINDINGS F-41).
 *
 * Existing duplicates are repaired first, in every project (upgraded or not): the first
 * variable of each duplicate keeps its vid, the others are renamed the way imports
 * resolve a clash (F2_V5, then a suffix), and empty vids get the next free V{n}. Every
 * rename is written to {storage}/data-migrations/data-migrations.jsonl
 * (event "vid_repair"). Preview with: php index.php cli/migrate_variables/repair_vids dry-run
 */
class Migration_Editor_variables_unique_vid extends MY_Migration {

	const INDEX = 'uq_var_sid_vid';

	public function up()
	{
		if (!$this->db->table_exists('editor_variables')) {
			throw new Exception('Migration_Editor_variables_unique_vid: editor_variables table missing');
		}

		$this->load->library('Variable_service');
		$this->load->library('Project_data_migrator');
		$renames = $this->variable_service->repair_duplicate_vids(null, false);
		foreach ($renames as $r) {
			$this->project_data_migrator->log_event(array(
				'event' => 'vid_repair',
				'sid' => $r['sid'],
				'uid' => $r['uid'],
				'fid' => $r['fid'],
				'name' => $r['name'],
				'old_vid' => $r['old'],
				'new_vid' => $r['new'],
			));
		}
		log_message('info', 'Migration_Editor_variables_unique_vid: renamed ' . count($renames) . ' vids');

		$left = $this->db->query("SELECT COUNT(*) AS c FROM (SELECT sid, vid FROM editor_variables WHERE vid IS NOT NULL GROUP BY sid, vid HAVING COUNT(*) > 1) x")->row_array();
		if ((int) $left['c'] > 0) {
			throw new Exception('Migration_Editor_variables_unique_vid: ' . $left['c'] . ' duplicate vids remain after repair');
		}

		$exists = $this->db->query("SHOW INDEX FROM editor_variables WHERE Key_name = '" . self::INDEX . "'")->result_array();
		if (!$exists) {
			$this->db->query('ALTER TABLE `editor_variables` ADD UNIQUE KEY `' . self::INDEX . '` (`sid`, `vid`)');
		}
		log_message('info', 'Migration_Editor_variables_unique_vid: completed');
	}

	public function down()
	{
		$exists = $this->db->query("SHOW INDEX FROM editor_variables WHERE Key_name = '" . self::INDEX . "'")->result_array();
		if ($exists) {
			$this->db->query('ALTER TABLE `editor_variables` DROP INDEX `' . self::INDEX . '`');
		}
	}
}
