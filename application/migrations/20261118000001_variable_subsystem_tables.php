<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Variable subsystem slice 1: additive columns and new tables.
 *
 * App code does not read these tables yet.
 * Applies install/schema.mysql-update-variable-subsystem.sql.
 */
class Migration_Variable_subsystem_tables extends MY_Migration {

	public function up()
	{
		$sql_file = $this->get_sql_file_path('schema.mysql-update-variable-subsystem');

		if (!file_exists($sql_file)) {
			throw new Exception('SQL file not found: ' . $sql_file);
		}

		if (!$this->db->table_exists('editor_variables')) {
			throw new Exception('Migration_Variable_subsystem_tables: editor_variables table missing');
		}

		log_message('info', 'Migration_Variable_subsystem_tables: applying schema...');
		$this->execute_sql_file($sql_file);
		log_message('info', 'Migration_Variable_subsystem_tables: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
