<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * System missing count per variable (variable_stats.sysmiss_count).
 *
 * sumStat invd counts every missing case. The stats service now also reports how many
 * were system missing in the file, so exports and the editor can show system missing
 * and declared missing separately instead of inventing a "Sysmiss" row from invd
 * (docs/variable-subsystem/missing-values-model.md, FINDINGS F-09).
 */
class Migration_Variable_stats_sysmiss_count extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('variable_stats')) {
			throw new Exception('Migration_Variable_stats_sysmiss_count: variable_stats table missing');
		}
		if (!$this->db->field_exists('sysmiss_count', 'variable_stats')) {
			$this->db->query("
				ALTER TABLE `variable_stats`
				ADD COLUMN `sysmiss_count` BIGINT NULL AFTER `labelled_value_count`
			");
		}
		log_message('info', 'Migration_Variable_stats_sysmiss_count: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
