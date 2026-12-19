<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Indicator data notes: one row per note (replaces project metadata `data_notes`).
 *
 * - dims NULL: the note is attached through a footnote column in the data, which holds note_idno.
 * - dims '{}' and no time range: dataset note.
 * - otherwise: the note applies to the rows matching dims (column => codes) and the time range.
 *
 * Also seeds the NADA:CL_NOTE_TYPE codelist (note categories). The codelist only suggests codes
 * and labels; notes may use codes that are not in it.
 */
class Migration_Indicator_notes extends MY_Migration {

	public function up()
	{
		if (!$this->db->table_exists('indicator_notes')) {
			$this->db->query("
				CREATE TABLE `indicator_notes` (
				  `id` int NOT NULL AUTO_INCREMENT,
				  `sid` int NOT NULL COMMENT 'editor_projects.id',
				  `note_idno` varchar(50) DEFAULT NULL COMMENT 'Value used in the data footnote column; only for notes attached through the data',
				  `type` varchar(50) DEFAULT NULL COMMENT 'Note type code (CL_NOTE_TYPE); empty = GENERAL',
				  `note` text NOT NULL,
				  `dims` text DEFAULT NULL COMMENT 'JSON {column: [codes]}; NULL = attached through the data',
				  `time_from` varchar(30) DEFAULT NULL COMMENT 'Period as entered, e.g. 2020 or 2020-Q3',
				  `time_to` varchar(30) DEFAULT NULL,
				  `time_start` date DEFAULT NULL COMMENT 'First day of time_from',
				  `time_end` date DEFAULT NULL COMMENT 'Last day of time_to',
				  `source` varchar(20) NOT NULL DEFAULT 'manual' COMMENT 'manual or data_import',
				  `sort_order` int NOT NULL DEFAULT 0,
				  `created` int DEFAULT NULL,
				  `changed` int DEFAULT NULL,
				  `created_by` int DEFAULT NULL,
				  `changed_by` int DEFAULT NULL,
				  PRIMARY KEY (`id`),
				  UNIQUE KEY `uq_indicator_notes_idno` (`sid`, `note_idno`),
				  KEY `idx_indicator_notes_sid` (`sid`, `sort_order`),
				  CONSTRAINT `fk_indicator_notes_project` FOREIGN KEY (`sid`) REFERENCES `editor_projects` (`id`) ON DELETE CASCADE
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
			");
		}

		$this->seed_note_types();
		log_message('info', 'Migration_Indicator_notes: completed');
	}

	/**
	 * Create NADA:CL_NOTE_TYPE 1.0 with English labels, unless a CL_NOTE_TYPE codelist exists.
	 * Failures are logged, not raised: notes work without the codelist.
	 */
	private function seed_note_types()
	{
		if (!$this->db->table_exists('codelists') || !$this->db->table_exists('codelist_items')) {
			return;
		}
		if ($this->db->where('name', 'CL_NOTE_TYPE')->count_all_results('codelists') > 0) {
			return;
		}

		try {
			$this->load->model('Codelists_model');
			$this->load->library('Indicator_notes_service');
			$id = $this->Codelists_model->create_or_throw(array(
				'agency' => 'NADA',
				'name' => 'CL_NOTE_TYPE',
				'version' => '1.0',
				'title' => 'Indicator note types',
				'description' => 'Categories of indicator data notes. Notes may also use codes that are not in this list.',
			));
			$this->Codelists_model->set_codelist_translation($id, 'en', 'Indicator note types');

			$order = 0;
			foreach (Indicator_notes_service::$default_types as $code => $label) {
				$order++;
				$item_id = $this->Codelists_model->add_code_or_throw($id, array('code' => $code, 'sort_order' => $order));
				$this->Codelists_model->set_code_label($item_id, 'en', $label[0], $label[1]);
			}
		} catch (Throwable $e) {
			log_message('error', 'Migration_Indicator_notes: CL_NOTE_TYPE not seeded: ' . $e->getMessage());
		}
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}
}
