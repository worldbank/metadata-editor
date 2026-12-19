<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Indexes for the people shown in the projects list:
 * collaborators by project, and first / last names by user.
 */
class Migration_Project_list_indexes extends MY_Migration {

	public function up()
	{
		$this->add_index_if_missing('editor_project_owners', 'idx_epo_sid_user', 'sid, user_id');
		$this->add_index_if_missing('meta', 'idx_meta_user', 'user_id');

		log_message('info', 'Migration_Project_list_indexes: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}

	private function add_index_if_missing($table, $index_name, $columns)
	{
		$found = $this->db->query(
			'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($index_name)
		)->row_array();
		if ($found) {
			return;
		}
		$this->db->query('ALTER TABLE `' . $table . '` ADD INDEX `' . $index_name . '` (' . $columns . ')');
	}
}
