<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * editor_data_files.import_status: whether an import is still in progress for the file.
 *
 *   importing  the row was created by an upload whose import has not finished; a failed
 *              import removes the row and its files (Editor_datafile_model::fail_import).
 *   replacing  an upload overwrites the file: the new file waits in the staging folder and
 *              replaces the old source and CSV only when its import succeeds.
 *   NULL       no import in progress.
 */
class Migration_Datafile_import_status extends MY_Migration {

	public function up()
	{
		if (!$this->db->field_exists('import_status', 'editor_data_files')) {
			$this->db->query("ALTER TABLE editor_data_files ADD COLUMN import_status varchar(20) DEFAULT NULL"
				. " COMMENT 'importing|replacing|NULL' AFTER source_attached_by");
		}
	}

	public function down()
	{
		if ($this->db->field_exists('import_status', 'editor_data_files')) {
			$this->db->query("ALTER TABLE editor_data_files DROP COLUMN import_status");
		}
	}
}
