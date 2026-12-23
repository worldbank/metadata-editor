<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * How much of a variable is documented, recorded next to how much of it exists.
 *
 * variable_stats.distinct_value_count already holds the number of distinct values
 * observed in the data. This adds the number of those that carry a value label, so
 * the editor can tell the difference between "2 values, both labelled" and "1,941
 * values, 1 labelled" without having to compute a frequency list first — and can
 * offer the user the choice instead of guessing.
 */
class Migration_Variable_stats_labelled_value_count extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('variable_stats')) {
			throw new Exception('Migration_Variable_stats_labelled_value_count: variable_stats table missing');
		}

		if (!$this->db->field_exists('labelled_value_count', 'variable_stats')) {
			$this->db->query("
				ALTER TABLE `variable_stats`
				ADD COLUMN `labelled_value_count` BIGINT NULL AFTER `distinct_value_count`
			");
		}

		log_message('info', 'Migration_Variable_stats_labelled_value_count: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
