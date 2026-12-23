<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Links between data files (editor_data_relationships).
 * Applies install/schema.mysql-update-data-relationships.sql. New table only; no data to move.
 */
class Migration_Data_relationships_table extends MY_Migration {

	public function up()
	{
		$sql_file = $this->get_sql_file_path('schema.mysql-update-data-relationships');
		if (!file_exists($sql_file)) {
			throw new Exception('SQL file not found: ' . $sql_file);
		}
		$this->execute_sql_file($sql_file);
		log_message('info', 'Migration_Data_relationships_table: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
