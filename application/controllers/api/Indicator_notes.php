<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

/**
 * Indicator data notes (table indicator_notes).
 *
 * GET    /api/indicator_notes/{sid}                list (filters: kind, type, q, column, code; offset, limit)
 * GET    /api/indicator_notes/options/{sid}        dimensions with codes, note types, footnote columns
 * GET    /api/indicator_notes/single/{sid}/{id}    one note
 * POST   /api/indicator_notes/{sid}                create (JSON)
 * POST   /api/indicator_notes/update/{sid}/{id}    update (JSON)
 * POST   /api/indicator_notes/delete/{sid}/{id}    delete
 * POST   /api/indicator_notes/preview/{sid}        number of data rows a scope applies to (JSON)
 * POST   /api/indicator_notes/import/{sid}         notes CSV (multipart file or upload_id; dry_run, replace, delimiter)
 * GET    /api/indicator_notes/export/{sid}         notes CSV download
 *
 * Note JSON: { note, type?, note_idno?, dims?, time_from?, time_to?, sort_order? }
 * - dims null: attached through the data (note_idno required; the value used in the footnote column)
 * - dims {} and no time: dataset note
 * - dims { COLUMN: [codes] } and/or time_from/time_to: applies to the matching rows
 */
class Indicator_notes extends MY_REST_Controller
{
	/** Codes returned per dimension in options (codelists can be large). */
	const OPTIONS_MAX_CODES = 5000;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Editor_model');
		$this->load->model('Indicator_notes_model');
		$this->load->library('Indicator_notes_service', null, 'notes_lib');
		$this->load->library('Editor_acl');
		$this->is_authenticated_or_die();
		$this->api_user = $this->api_user();
	}

	//override authentication to support both session authentication + api keys
	function _auth_override_check()
	{
		if ($this->session->userdata('user_id')) {
			return true;
		}
		parent::_auth_override_check();
	}

	/**
	 * List notes.
	 *
	 * Query: kind (data|dataset|scoped), type, q (text), column + code (scope contains the code),
	 * offset, limit (default all).
	 */
	function index_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->require_table();

			$columns = $this->notes_lib->key_columns($sid);
			$kind = trim((string) $this->input->get('kind'));
			$type = Indicator_notes_service::normalize_type($this->input->get('type'));
			$q = trim((string) $this->input->get('q'));
			$column = strtoupper(trim((string) $this->input->get('column')));
			$code = trim((string) $this->input->get('code'));
			$offset = max(0, (int) $this->input->get('offset'));
			$limit = $this->input->get('limit') !== null ? max(0, (int) $this->input->get('limit')) : 0;

			$all = $this->Indicator_notes_model->get_all($sid);
			$counts = array('data' => 0, 'dataset' => 0, 'scoped' => 0);
			$list = array();
			foreach ($all as $n) {
				$k = Indicator_notes_service::kind_of($n);
				$counts[$k]++;
				if ($kind !== '' && $k !== $kind) {
					continue;
				}
				if ($type !== null && Indicator_notes_service::normalize_type($n['type']) !== $type
					&& !($type === Indicator_notes_service::TYPE_DEFAULT && Indicator_notes_service::normalize_type($n['type']) === null)) {
					continue;
				}
				if ($q !== '' && stripos($n['note'], $q) === false && stripos((string) $n['note_idno'], $q) === false) {
					continue;
				}
				if ($column !== '') {
					$dims = is_array($n['dims']) ? array_change_key_case($n['dims'], CASE_UPPER) : array();
					if (!isset($dims[$column]) || ($code !== '' && !in_array($code, $dims[$column], true))) {
						continue;
					}
				}
				$list[] = $n;
			}
			$total = count($list);
			if ($limit > 0) {
				$list = array_slice($list, $offset, $limit);
			}
			$out = array();
			foreach ($list as $n) {
				$out[] = $this->notes_lib->present($n, $columns);
			}

			// Cells per note ID, counted at the last data import (null = not counted yet).
			$this->load->library('Indicator_data_notes');
			$this->set_response(array(
				'status' => 'success',
				'notes' => $out,
				'total' => $total,
				'counts' => $counts,
				'usage' => $this->indicator_data_notes->get_usage($sid),
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/**
	 * Dimensions (with codes), note types and footnote columns for the notes form.
	 */
	function options_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);

			$dimensions = array();
			foreach ($this->notes_lib->key_columns($sid) as $info) {
				$codes = array();
				foreach ($info['codes'] as $code => $label) {
					if (count($codes) >= self::OPTIONS_MAX_CODES) {
						break;
					}
					$codes[] = array('code' => (string) $code, 'label' => (string) $label);
				}
				$dimensions[] = array(
					'name' => $info['name'],
					'label' => $info['label'],
					'column_type' => $info['column_type'],
					'codes' => $codes,
					'codes_truncated' => count($info['codes']) > self::OPTIONS_MAX_CODES,
				);
			}

			$labels = $this->notes_lib->get_type_labels();
			$types = array();
			foreach ($labels as $code => $label) {
				$types[] = array('code' => $code, 'label' => $label, 'in_codelist' => true);
			}
			if ($this->Indicator_notes_model->table_ready()) {
				foreach ($this->Indicator_notes_model->get_all($sid) as $n) {
					$t = Indicator_notes_service::normalize_type($n['type']);
					if ($t !== null && !isset($labels[$t])) {
						$labels[$t] = $t;
						$types[] = array('code' => $t, 'label' => $t, 'in_codelist' => false);
					}
				}
			}

			$this->load->library('Indicator_data_notes');
			$this->set_response(array(
				'status' => 'success',
				'dimensions' => $dimensions,
				'time_column' => $this->notes_lib->time_column_name($sid),
				// First and last period in the data (hint for the period fields); null when not known.
				'time_range' => $this->notes_lib->data_time_range($sid),
				'footnote_columns' => $this->indicator_data_notes->get_footnote_columns($sid),
				'types' => $types,
				'type_codelist' => !empty($this->notes_lib->get_type_labels()),
				'table_ready' => $this->Indicator_notes_model->table_ready(),
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	function single_get($sid = null, $id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->require_table();
			$note = $this->Indicator_notes_model->get($sid, (int) $id);
			if (!$note) {
				throw new Exception('Note not found');
			}
			$this->set_response(array(
				'status' => 'success',
				'note' => $this->notes_lib->present($note, $this->notes_lib->key_columns($sid)),
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/** Create a note. */
	function index_post($sid = null)
	{
		$this->save_note($sid, null);
	}

	/** Update a note. */
	function update_post($sid = null, $id = null)
	{
		if (!$id) {
			$this->fail(new Exception('Note ID is required'));
			return;
		}
		$this->save_note($sid, (int) $id);
	}

	/**
	 * Delete several notes. Body: { ids: [note id, …] }. Response: { deleted }.
	 */
	function delete_batch_post($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_table();
			$input = $this->raw_json_input();
			$ids = is_array($input) && isset($input['ids']) && is_array($input['ids']) ? $input['ids'] : array();
			if (empty($ids)) {
				throw new Exception('No notes selected');
			}
			$deleted = $this->Indicator_notes_model->delete_ids($sid, $ids);
			$this->set_response(array('status' => 'success', 'deleted' => (int) $deleted), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	function delete_post($sid = null, $id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_table();
			if (!$this->Indicator_notes_model->delete($sid, (int) $id)) {
				throw new Exception('Note not found');
			}
			$this->set_response(array('status' => 'success', 'id' => (int) $id), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/** Number of data rows a scope applies to. Body: note JSON (text not required). */
	function preview_post($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$input = $this->raw_json_input();
			if (!is_array($input)) {
				throw new Exception('JSON body is required');
			}
			$result = $this->notes_lib->preview($sid, $input);
			$result['status'] = empty($result['errors']) ? 'success' : 'failed';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/**
	 * Import a notes CSV. Columns: NOTE (required); optional ID, NOTE_IDNO, NOTE_TYPE, TIME_FROM, TIME_TO and
	 * one column per dimension (codes separated by ';', empty = all). Nothing is saved when a row has an error.
	 */
	function import_post($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_table();

			$delimiter = $this->input->post('delimiter');
			if ($delimiter === null || $delimiter === '' || strlen($delimiter) !== 1) {
				$delimiter = ',';
			}
			$path = $this->save_csv_upload($sid, 'data/indicator_notes_upload.csv');
			$result = $this->notes_lib->import_csv($sid, $path, array(
				'delimiter' => $delimiter,
				'dry_run' => $this->bool_flag($this->input->post('dry_run')),
				'replace' => $this->bool_flag($this->input->post('replace')),
				'user_id' => $this->get_api_user_id(),
			));
			@unlink($path);
			$result['notes_count'] = count($this->Indicator_notes_model->get_all($sid));
			if ($result['status'] !== 'success') {
				$result['message'] = 'The notes file has errors; nothing was imported.';
			}
			$this->set_response($result, $result['status'] === 'success' ? REST_Controller::HTTP_OK : REST_Controller::HTTP_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/** Notes as CSV (same format as the import). */
	function export_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->require_table();
			$csv = Indicator_notes_service::notes_to_csv(
				$this->Indicator_notes_model->get_all($sid),
				$this->notes_lib->key_columns($sid, false)
			);
			header('Content-Type: text/csv; charset=UTF-8');
			header('Content-Disposition: attachment; filename="indicator_notes_' . (int) $sid . '.csv"');
			header('Cache-Control: no-store, no-cache');
			echo "\xEF\xBB\xBF" . $csv;
			exit();
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	protected function save_note($sid, $id)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_table();
			$input = $this->raw_json_input();
			if (!is_array($input)) {
				throw new Exception('JSON body is required');
			}
			unset($input['source']);
			$columns = $this->notes_lib->key_columns($sid);
			$result = $this->notes_lib->save($sid, $input, $id, $this->get_api_user_id(), $columns);
			if (!empty($result['errors'])) {
				$this->set_response(array(
					'status' => 'failed',
					'message' => implode(' ', $result['errors']),
					'errors' => $result['errors'],
					'warnings' => $result['warnings'],
				), REST_Controller::HTTP_BAD_REQUEST);
				return;
			}
			$note = $this->Indicator_notes_model->get($sid, $result['id']);
			$this->set_response(array(
				'status' => 'success',
				'note' => $this->notes_lib->present($note, $columns),
				'warnings' => $result['warnings'],
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	protected function require_table()
	{
		if (!$this->Indicator_notes_model->table_ready()) {
			throw new Exception('Indicator notes are not available: run the database migration (indicator_notes).');
		}
	}

	protected function bool_flag($value)
	{
		return $value !== null && $value !== '' && filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}

	protected function fail($e)
	{
		$this->set_response(array(
			'status' => 'failed',
			'message' => $e->getMessage(),
		), REST_Controller::HTTP_BAD_REQUEST);
	}

	/**
	 * Save an uploaded CSV (upload_id or multipart file) to a project path, unchanged.
	 *
	 * @param int    $sid
	 * @param string $relative_path
	 * @return string Absolute path
	 * @throws Exception
	 */
	protected function save_csv_upload($sid, $relative_path)
	{
		$upload_id_raw = $this->input->post('upload_id');
		$upload_id = is_string($upload_id_raw) ? trim($upload_id_raw) : '';
		$has_file = isset($_FILES['file']) && is_uploaded_file($_FILES['file']['tmp_name']);

		if ($upload_id !== '' && $has_file) {
			throw new Exception('Provide either a file upload or upload_id, not both');
		}

		$this->Editor_model->create_project_folder($sid);
		$dest = $this->Editor_model->resolve_project_file_path($sid, $relative_path);
		if (!$dest) {
			throw new Exception('Project folder not available');
		}

		$data_dir = dirname($dest);
		if (!is_dir($data_dir)) {
			@mkdir($data_dir, 0777, true);
		}

		if ($upload_id !== '') {
			$this->load->library('Resumable_upload', null, 'uploader');
			$this->uploader->assert_upload_access($upload_id, $this->get_api_user_id());
			$completed = $this->uploader->get_completed_upload($upload_id);
			if (!$completed) {
				throw new Exception('Resumable upload not found or not yet complete');
			}
			$ext = strtolower(pathinfo($completed['filename'], PATHINFO_EXTENSION));
			if ($ext !== 'csv') {
				throw new Exception('Only CSV files are supported');
			}
			if (!@copy($completed['file_path'], $dest)) {
				throw new Exception('Failed to save uploaded CSV');
			}
			$this->uploader->delete_upload($upload_id);
		} elseif ($has_file) {
			$ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
			if ($ext !== 'csv') {
				throw new Exception('Only CSV files are supported');
			}
			if (!@move_uploaded_file($_FILES['file']['tmp_name'], $dest)) {
				throw new Exception('Failed to save uploaded CSV');
			}
		} else {
			throw new Exception('CSV file is required');
		}

		$real_path = $this->Editor_model->resolve_absolute_file_path($dest);
		if ($real_path === null || $real_path === '') {
			throw new Exception('Could not resolve CSV path');
		}

		return $real_path;
	}
}
