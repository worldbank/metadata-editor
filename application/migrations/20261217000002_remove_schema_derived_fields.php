<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Remove metadata_options.derived_fields from schema rows.
 *
 * The install seed stored country/year paths under derived_fields for the
 * microdata and indicator schemas, but nothing reads them: country and years
 * come from Metadata_helper (or from core_fields when a schema maps them).
 */
class Migration_Remove_schema_derived_fields extends MY_Migration {

	private $table = 'metadata_schemas';

	public function up()
	{
		if (!$this->db->table_exists($this->table)) {
			return;
		}

		$rows = $this->db->select('id, metadata_options')
			->like('metadata_options', 'derived_fields')
			->get($this->table)
			->result_array();

		foreach ($rows as $row) {
			$options = json_decode($row['metadata_options'], true);
			if (!is_array($options) || !array_key_exists('derived_fields', $options)) {
				continue;
			}

			unset($options['derived_fields']);

			$this->db->where('id', (int)$row['id']);
			$this->db->update($this->table, array('metadata_options' => json_encode($options)));
		}

		log_message('info', 'Migration_Remove_schema_derived_fields: updated ' . count($rows) . ' schema(s)');
	}

	public function down()
	{
		// No-op: derived_fields was never read.
	}
}
