<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Why a variable has no frequency distribution.
 *
 * An empty frequency list has several causes and the editor should not have to guess
 * between them: the user switched frequencies off, the value labels covered too little
 * of the data to compute them unasked, the variable has more distinct values than the
 * configured limits allow, or the file's response budget ran out. Each needs a different
 * message and a different next step.
 *
 * NULL means the list was computed (or the variable has nothing to count).
 */
class Migration_Variable_stats_frequencies_skipped_reason extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('variable_stats')) {
			throw new Exception('Migration_Variable_stats_frequencies_skipped_reason: variable_stats table missing');
		}

		if (!$this->db->field_exists('frequencies_skipped_reason', 'variable_stats')) {
			$this->db->query("
				ALTER TABLE `variable_stats`
				ADD COLUMN `frequencies_skipped_reason` VARCHAR(40) NULL AFTER `labelled_value_count`
			");
		}

		log_message('info', 'Migration_Variable_stats_frequencies_skipped_reason: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
