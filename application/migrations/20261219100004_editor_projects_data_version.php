<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Per-project storage layout version (editor_projects.data_version).
 *
 *   1 (or NULL) = variable metadata in editor_variables.metadata (blob)
 *   2 = variable tables (variable_stats, variable_categories, ...)
 *
 * Existing rows use DEFAULT 1; NULL is treated the same as 1 via
 * Editor_model::effective_data_version_value(). New projects are created at
 * Editor_model::PROJECT_DATA_VERSION. Upgrade: `php index.php cli/migrate_variables/all`.
 *
 * Replaces the unreleased editor_projects.variables_migrated flag; on databases that
 * have it, migrated projects carry over as version 2 and the flag is dropped.
 */
class Migration_Editor_projects_data_version extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('editor_projects')) {
			throw new Exception('Migration_Editor_projects_data_version: editor_projects table missing');
		}

		if (!$this->db->field_exists('data_version', 'editor_projects')) {
			$this->db->query("
				ALTER TABLE `editor_projects`
				ADD COLUMN `data_version` SMALLINT NOT NULL DEFAULT 1
			");
		}

		$this->add_index_if_missing('editor_projects', 'idx_editor_projects_data_version', 'data_version');

		if ($this->db->field_exists('variables_migrated', 'editor_projects')) {
			$this->db->query("UPDATE `editor_projects` SET `data_version` = 2 WHERE `variables_migrated` = 1 AND `data_version` < 2");
			$this->drop_index_if_exists('editor_projects', 'idx_editor_projects_variables_migrated');
			$this->db->query("ALTER TABLE `editor_projects` DROP COLUMN `variables_migrated`");
		}

		log_message('info', 'Migration_Editor_projects_data_version: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}

	private function add_index_if_missing($table, $index_name, $column)
	{
		if ($this->index_exists($table, $index_name)) {
			return;
		}
		$this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$index_name}` (`{$column}`)");
	}

	private function drop_index_if_exists($table, $index_name)
	{
		if (!$this->index_exists($table, $index_name)) {
			return;
		}
		$this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$index_name}`");
	}

	private function index_exists($table, $index_name)
	{
		return (bool) $this->db->query(
			'SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($index_name)
		)->row_array();
	}
}
