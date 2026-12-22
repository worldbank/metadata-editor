<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

/**
 * Links between the data files of a microdata project (table editor_data_relationships).
 *
 * GET    /api/data_relationships/{sid}                  list (optional ?file_id= for links using that file)
 * GET    /api/data_relationships/single/{sid}/{rid}     one link
 * POST   /api/data_relationships/{sid}                  create (JSON); the server assigns relationship_id
 * POST   /api/data_relationships/update/{sid}/{rid}     replace one link (JSON)
 * POST   /api/data_relationships/delete/{sid}/{rid}     delete one link
 *
 * Link JSON:
 *   {
 *     "from_file_id": "F1", "to_file_id": "F4",
 *     "cardinality": "many_to_one",            one_to_one | many_to_one | one_to_many
 *     "notes": "optional",
 *     "columns": [ { "from_vid": "V12", "to_vid": "V401" } ]
 *   }
 * Responses add file and variable names for display (from_file_name, columns[].from_name, ...).
 * Exports carry only IDs.
 */
class Data_relationships extends MY_REST_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('Editor_model');
		$this->load->model('Editor_data_relationships_model');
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

	function index_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->require_microdata($sid);

			$file_id = trim((string) $this->input->get('file_id'));
			$links = $file_id !== ''
				? $this->Editor_data_relationships_model->get_for_file($sid, $file_id)
				: $this->Editor_data_relationships_model->get_all($sid);

			$this->set_response(array(
				'status' => 'success',
				'relationships' => $this->present($sid, $links),
				'total' => count($links),
				'cardinalities' => Editor_data_relationships_model::CARDINALITIES,
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	function single_get($sid = null, $relationship_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->require_microdata($sid);

			$link = $this->Editor_data_relationships_model->get($sid, (string) $relationship_id);
			if (!$link) {
				$this->set_response(array(
					'status' => 'failed',
					'message' => 'Relationship not found',
				), REST_Controller::HTTP_NOT_FOUND);
				return;
			}
			$presented = $this->present($sid, array($link));
			$this->set_response(array(
				'status' => 'success',
				'relationship' => $presented[0],
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	function index_post($sid = null)
	{
		$this->save_link($sid, null);
	}

	function update_post($sid = null, $relationship_id = null)
	{
		if ($relationship_id === null || trim((string) $relationship_id) === '') {
			$this->fail(new Exception('relationship_id is required'));
			return;
		}
		$this->save_link($sid, (string) $relationship_id);
	}

	function delete_post($sid = null, $relationship_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_microdata($sid);

			if (!$this->Editor_data_relationships_model->delete($sid, (string) $relationship_id)) {
				$this->set_response(array(
					'status' => 'failed',
					'message' => 'Relationship not found',
				), REST_Controller::HTTP_NOT_FOUND);
				return;
			}
			$this->touch_project($sid);
			$this->set_response(array(
				'status' => 'success',
				'relationship_id' => (string) $relationship_id,
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	protected function save_link($sid, $relationship_id)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->Editor_model->check_project_editable($sid);
			$this->require_microdata($sid);

			$input = $this->raw_json_input();
			if (!is_array($input)) {
				throw new Exception('JSON body is required');
			}
			// set_parent_key: make the link's columns on the "one" side (the to file, or the
			// from file for one_to_many) that file's key.
			$set_parent_key = !empty($input['set_parent_key']);
			unset($input['set_parent_key']);
			$link = $this->Editor_data_relationships_model->save($sid, $input, $relationship_id, $this->get_api_user_id(), $set_parent_key);
			$this->touch_project($sid);
			$presented = $this->present($sid, array($link));
			$this->set_response(array(
				'status' => 'success',
				'relationship' => $presented[0],
				// Saved either way; e.g. the link is the reverse of another link.
				'warnings' => $this->Editor_data_relationships_model->warnings($sid, $link, $link['relationship_id']),
			), REST_Controller::HTTP_OK);
		} catch (Throwable $e) {
			$this->fail($e);
		}
	}

	/**
	 * Add file and variable names for display.
	 */
	protected function present($sid, array $links)
	{
		if (!$links) {
			return array();
		}
		$file_names = array();
		$this->db->select('file_id, file_name');
		$this->db->where('sid', (int) $sid);
		foreach ($this->db->get('editor_data_files')->result_array() as $row) {
			$file_names[(string) $row['file_id']] = $row['file_name'];
		}
		$var = array();
		$this->db->select('vid, name, labl');
		$this->db->where('sid', (int) $sid);
		foreach ($this->db->get('editor_variables')->result_array() as $row) {
			$var[(string) $row['vid']] = $row;
		}
		foreach ($links as &$link) {
			$link['from_file_name'] = isset($file_names[$link['from_file_id']]) ? $file_names[$link['from_file_id']] : null;
			$link['to_file_name'] = isset($file_names[$link['to_file_id']]) ? $file_names[$link['to_file_id']] : null;
			foreach ($link['columns'] as &$pair) {
				$pair['from_name'] = isset($var[$pair['from_vid']]) ? $var[$pair['from_vid']]['name'] : null;
				$pair['to_name'] = isset($var[$pair['to_vid']]) ? $var[$pair['to_vid']]['name'] : null;
			}
			unset($pair);
		}
		unset($link);
		return $links;
	}

	protected function require_microdata($sid)
	{
		$project = $this->Editor_model->get_basic_info($sid);
		$type = $project && isset($project['type']) ? $project['type'] : '';
		if (!in_array($type, array('survey', 'microdata'), true)) {
			throw new Exception('Data file relationships are only available for microdata projects.');
		}
		if (!$this->Editor_data_relationships_model->table_ready()) {
			throw new Exception('Data file relationships are not available: run the database migration (editor_data_relationships).');
		}
	}

	protected function touch_project($sid)
	{
		$this->Editor_model->update_project_changed_timestamp($sid, $this->get_api_user_id(), time());
	}

	protected function fail($e)
	{
		$this->set_response(array(
			'status' => 'failed',
			'message' => $e->getMessage(),
		), REST_Controller::HTTP_BAD_REQUEST);
	}
}
