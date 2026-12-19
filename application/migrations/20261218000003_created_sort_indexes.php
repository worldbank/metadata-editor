<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Indexes on created for "newest first" lists (dashboard recent activity and projects,
 * audit log history).
 *
 * Without them MySQL sorts whole rows, including large JSON metadata; one row larger
 * than sort_buffer_size fails the query with "Out of sort memory".
 */
class Migration_Created_sort_indexes extends MY_Migration {

	public function up()
	{
		$this->add_index_if_missing('audit_logs', 'idx_audit_logs_created', 'created');
		$this->add_index_if_missing('editor_projects', 'idx_editor_projects_created', 'created');

		// Refresh statistics so the optimizer uses the new indexes right away
		foreach (array('audit_logs', 'editor_projects') as $table) {
			if ($this->db->table_exists($table)) {
				$this->db->query('ANALYZE TABLE `' . $table . '`');
			}
		}

		log_message('info', 'Migration_Created_sort_indexes: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}

	private function add_index_if_missing($table, $index_name, $columns)
	{
		if (!$this->db->table_exists($table)) {
			return;
		}
		$found = $this->db->query(
			'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($index_name)
		)->row_array();
		if ($found) {
			return;
		}
		$this->db->query('ALTER TABLE `' . $table . '` ADD INDEX `' . $index_name . '` (' . $columns . ')');
	}
}
