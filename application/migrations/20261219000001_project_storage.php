<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Size of each project folder (project_storage), and an index to find the projects of one owner.
 *
 * Fill the table afterwards with: php index.php cli/project_storage/update
 */
class Migration_Project_storage extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('project_storage')) {
			$this->db->query(
				"CREATE TABLE `project_storage` (
				  `sid` int NOT NULL,
				  `size_bytes` bigint unsigned NOT NULL DEFAULT '0',
				  `file_count` int unsigned NOT NULL DEFAULT '0',
				  `changed_at` int NOT NULL,
				  PRIMARY KEY (`sid`),
				  KEY `idx_project_storage_size` (`size_bytes`)
				) DEFAULT CHARSET=utf8mb4"
			);
		}

		$found = $this->db->query(
			"SHOW INDEX FROM `editor_projects` WHERE Column_name = 'created_by' AND Seq_in_index = 1"
		)->row_array();
		if (!$found) {
			$this->db->query('ALTER TABLE `editor_projects` ADD INDEX `idx_editor_projects_created_by` (`created_by`)');
		}

		log_message('info', 'Migration_Project_storage: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
