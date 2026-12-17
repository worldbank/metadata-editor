<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Index for the number of projects using each template (templates list, delete check).
 */
class Migration_Project_template_index extends MY_Migration {

	public function up()
	{
		$found = $this->db->query("SHOW INDEX FROM `editor_projects` WHERE Key_name = 'idx_editor_projects_template_uid'")->row_array();
		if (!$found) {
			$this->db->query('ALTER TABLE `editor_projects` ADD INDEX `idx_editor_projects_template_uid` (template_uid)');
		}

		log_message('info', 'Migration_Project_template_index: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
