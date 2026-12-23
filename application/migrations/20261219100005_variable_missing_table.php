<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Missing-value declarations table (variable_missing).
 * Applies install/schema.mysql-update-variable-missing.sql.
 * Existing projects fill it in the data upgrade step 2 -> 3.
 */
class Migration_Variable_missing_table extends MY_Migration {

	public function up()
	{
		$sql_file = $this->get_sql_file_path('schema.mysql-update-variable-missing');
		if (!file_exists($sql_file)) {
			throw new Exception('SQL file not found: ' . $sql_file);
		}
		if (!$this->db->table_exists('editor_variables')) {
			throw new Exception('Migration_Variable_missing_table: editor_variables table missing');
		}
		$this->execute_sql_file($sql_file);
		log_message('info', 'Migration_Variable_missing_table: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
