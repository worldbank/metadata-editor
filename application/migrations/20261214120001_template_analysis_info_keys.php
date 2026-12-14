<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Correct the keys of the analysis_info fields in custom templates.
 *
 * Bundled IHSN microdata templates had "Other data appraisal", and in older versions also
 * "Sampling error estimates", under method.data_collection.analysis_info instead of
 * method.analysis_info. Templates copied from them have the same keys.
 *
 * Only the key text is replaced, so the rest of the template is kept as it is stored.
 * Project metadata is not changed.
 */
class Migration_Template_analysis_info_keys extends MY_Migration {

	private $fields = array('response_rate', 'sampling_error_estimates', 'data_appraisal');

	public function up()
	{
		if (!$this->db->table_exists('editor_templates')) {
			return;
		}

		$rows = $this->db->select('id, uid, template')
			->like('template', 'study_desc.method.data_collection.analysis_info.')
			->get('editor_templates')
			->result_array();

		foreach ($rows as $row) {
			$template = $row['template'];

			foreach ($this->fields as $field) {
				$old_key = '"study_desc.method.data_collection.analysis_info.' . $field . '"';
				$new_key = '"study_desc.method.analysis_info.' . $field . '"';

				if (strpos($template, $old_key) === false) {
					continue;
				}

				// the field would be in the template twice
				if (strpos($template, $new_key) !== false) {
					log_message('error', 'Migration_Template_analysis_info_keys: template ' . $row['uid'] . ' already has '
						. $field . ' with the correct key, not changed. Remove the duplicate field in the template editor.');
					continue;
				}

				$template = str_replace($old_key, $new_key, $template);
			}

			if ($template === $row['template']) {
				continue;
			}

			$this->db->where('id', (int) $row['id']);
			if (!$this->db->update('editor_templates', array('template' => $template))) {
				throw new Exception('Failed to update template ' . $row['uid']);
			}
			log_message('info', 'Migration_Template_analysis_info_keys: updated template ' . $row['uid']);
		}
	}

	public function down()
	{
		// No-op: the old keys are not valid metadata fields.
	}
}
