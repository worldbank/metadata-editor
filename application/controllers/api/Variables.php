<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

class Variables extends MY_REST_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->helper("date");
		$this->load->model("Editor_model");
		$this->load->model("Editor_datafile_model");
		$this->load->model("Editor_variable_model");
		
		$this->load->library("Editor_acl");
		$this->is_authenticated_or_die();
		$this->api_user=$this->api_user();
	}

	//override authentication to support both session authentication + api keys
	function _auth_override_check()
	{
		if ($this->session->userdata('user_id')){
			return true;
		}
		parent::_auth_override_check();
	}

	/**
	 * @param Exception $e
	 * @return int
	 */
	private function variables_exception_http_code(Exception $e)
	{
		// P2-2: same mapper as other write controllers (404/403/409).
		return $this->project_write_error_code($e);
	}

	
	/**
	 * 
	 * List dataset variables
	 * 
	 * Pagination with offset, limit (default 200, max 500), and q (name/labl search).
	 * Optional filters (1/0 each): is_weight, weighted, is_key, has_categories,
	 * has_frequencies, stale, frequency_issue, has_warnings (stale stats, frequency issue,
	 * or an empty/invalid/duplicate name), empty_label; type=numeric|character;
	 * interval_type=discrete|contin; and uids=1,2,3 (only these variables, at most 500).
	 * Default: compact rows (no categories). detailed=1 returns paged assembled variables.
	 * Response includes has_more when more rows exist past this page.
	 * 
	 */
	function index_get($sid=null,$file_id=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='view', $this->api_user);
			$user_id=$this->get_api_user_id();
			
			$offset=(int)$this->input->get("offset");
			$limit=$this->input->get("limit");
			$q=$this->input->get("q");
			$detailed = $this->input->get('detailed');
			$want_detailed = ($detailed === '1' || $detailed === 1 || $detailed === true
				|| (is_string($detailed) && strtolower($detailed) === 'true'));

			if($limit !== null){
				$limit=(int)$limit;
			}

			$this->load->library('Variable_service');
			// Grid filters, each optional: type=numeric|character, and 1/0 for the flags
			// in Variable_service::LIST_FILTER_KEYS. Unknown values are ignored (= any).
			$filters = array();
			foreach (array_merge(Variable_service::LIST_FILTER_KEYS, array('type', 'interval_type', 'uids')) as $filter_key) {
				$filter_value = $this->input->get($filter_key);
				if ($filter_value !== null && $filter_value !== '') {
					$filters[$filter_key] = $filter_value;
				}
			}
			$response = $this->variable_service->list($sid, $file_id, array(
				'offset' => $offset,
				'limit' => $limit,
				'q' => $q,
				'filters' => $filters,
			));
			if ($want_detailed && !empty($response['variables'])) {
				$uids = array();
				foreach ($response['variables'] as $row) {
					$uids[] = (int) $row['uid'];
				}
				$assembled = $this->variable_service->assembleMany($uids);
				$detailed_rows = array();
				foreach ($uids as $uid) {
					if (isset($assembled[$uid])) {
						$detailed_rows[] = $assembled[$uid];
					}
				}
				$response['variables'] = $detailed_rows;
				$response['compact'] = false;
			} else {
				$response['compact'] = true;
			}
			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	/**
	 * 
	 * Get single variable by UID or variable name
	 * 
	 * @uid - variable UID
	 * @name - variable name
	 * @file_id - file ID [required for name]
	 * 
	 */
	function single_get($sid=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='view',$this->api_user);
			$user_id=$this->get_api_user_id();

			$uid=(int)$this->input->get("uid");
			$name=$this->input->get("name");
			$file_id=$this->input->get("file_id");

			if (!$uid && !$name){
				throw new Exception("Invalid `uid` or `name` parameter");
			}

			$this->load->library('Variable_service');
			if (!$uid) {
				if (!$file_id) {
					throw new Exception("Invalid `file_id` parameter");
				}
				$row = $this->Editor_variable_model->variable_by_name($sid, $file_id, $name, false);
				if (empty($row['uid'])) {
					throw new Exception("Variable not found");
				}
				$uid = (int) $row['uid'];
			}

			$include = $this->requested_includes();

			if (in_array('all', $include, true)) {
				$variable = $this->variable_service->assemble($uid);
				if (!$variable || (int) $variable['sid'] !== (int) $sid) {
					throw new Exception("Variable not found");
				}
				$this->set_response(array('variable' => $variable), REST_Controller::HTTP_OK);
				return;
			}

			$detail = $this->variable_service->detail($sid, $uid, array(
				'include' => $include,
				'limit' => $this->input->get('limit'),
				'freq_limit' => $this->input->get('freq_limit'),
				'cat_sort' => $this->input->get('cat_sort'),
				'cat_dir' => $this->input->get('cat_dir'),
				'freq_sort' => $this->input->get('freq_sort'),
				'freq_dir' => $this->input->get('freq_dir'),
			));
			if (!$detail) {
				throw new Exception("Variable not found");
			}

			$this->set_response($detail, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	/**
	 * `?include=categories,frequencies` or `?include=all` on GET single.
	 *
	 * @return string[]
	 */
	private function requested_includes()
	{
		$include = $this->input->get('include');
		if ($include === null || $include === '') {
			return array();
		}
		return array_filter(array_map('trim', explode(',', strtolower((string) $include))));
	}

	/**
	 * GET /api/variables/{sid}/{uid}/full
	 * The complete variable in exchange shape, no pagination. Use this for round-trips
	 * (export, DDI, edit-and-post-back), not the paged detail payload.
	 */
	function full_get($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$variable = $this->variable_service->assemble((int) $uid);
			if (!$variable || (int) $variable['sid'] !== (int) $sid) {
				throw new Exception("Variable not found");
			}

			$this->set_response(array('variable' => $variable), REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * 
	 * Get all key variables by project or data file
	 * 
	 * @sid - project ID
	 * @file_id - (optional) file ID
	 * 
	 * 
	 * 
	 */
	function key_get($sid=null,$file_id=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='view',$this->api_user);

			$survey_variables=$this->Editor_variable_model->key_variables($sid,$file_id);
			// Load vid_uid mapping for weight info update
			$vid_uid_cache=null;
			if(count($survey_variables) > 0){
				$vid_uid_cache = $this->Editor_variable_model->vid_uid_list($sid);
			}
			$this->update_variable_weight_info($sid,$survey_variables,$vid_uid_cache);
			
			$response=array(
				'variables'=>$survey_variables
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}
	


	function by_name_post($sid=null,$file_id=null)
	{
		try{

			$options=(array)$this->raw_json_input();

			if (!isset($options['var_names']) || !is_array($options['var_names'])){
				throw new Exception("Invalid var_names parameter");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='view',$this->api_user);
			$user_id=$this->get_api_user_id();
			
			$variable_detailed=1;//(int)$this->input->get("detailed");
			$survey_variables=$this->Editor_variable_model->variables_by_name($sid,$file_id,$options['var_names'],$variable_detailed);
			
			$response=array(
				'variables'=>$survey_variables
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}		
	}


	/**
	 * Create one or more variables (exchange / variable-schema JSON).
	 *
	 * POST /api/variables/{sid}
	 * Body: one variable object, or { "variables": [ … ] }, or a numeric-keyed list.
	 * Required: name, file_id or fid. vid is minted server-side. Optional fields are passed
	 * through persist (categories, frequencies, sum stats) with import rules.
	 * Do not send uid — use PATCH /api/variables/{sid}/{uid} for documentation updates.
	 */
	function index_post($sid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$options = (array) $this->raw_json_input();
			$items = $this->normalize_variable_create_input($options);
			if (!$items) {
				throw new Exception('Request body must be a variable object or a list of variables');
			}

			$valid_data_files = $this->Editor_datafile_model->list($sid);
			$this->load->library('Variable_service');
			$created = array();
			foreach ($items as $variable) {
				$created[] = $this->create_one_variable($sid, $variable, $valid_data_files);
			}

			if (count($created) === 1) {
				$this->set_response(array(
					'status' => 'success',
					'uid' => $created[0]['uid'],
					'vid' => $created[0]['vid'],
					'variable' => $created[0]['variable'],
				), REST_Controller::HTTP_CREATED);
				return;
			}

			$this->set_response(array(
				'status' => 'success',
				'variables' => $created,
			), REST_Controller::HTTP_CREATED);
		} catch (ValidationException $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
				'errors' => $e->GetValidationErrors(),
			), REST_Controller::HTTP_BAD_REQUEST);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * Update documentation / show_* / weight / format for one variable.
	 *
	 * PATCH /api/variables/{sid}/{uid}
	 * var_catgry and var_sumstat in the body are ignored.
	 */
	function index_patch($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$uid = (int) $uid;
			if ($uid < 1) {
				throw new Exception('Invalid variable uid');
			}

			$patch = (array) $this->raw_json_input();
			$result = $this->apply_documentation_patch($sid, $uid, $patch);

			$this->set_response(array(
				'status' => 'success',
				'uid' => $uid,
				'vid' => $result['vid'],
				'variable' => $result['variable'],
				'documentation_only' => true,
			), REST_Controller::HTTP_OK);
		} catch (ValidationException $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
				'errors' => $e->GetValidationErrors(),
			), REST_Controller::HTTP_BAD_REQUEST);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * @return array[] list of variable payloads
	 */
	private function normalize_variable_create_input(array $options)
	{
		if (isset($options['variables']) && is_array($options['variables'])) {
			return array_values($options['variables']);
		}
		$key = key($options);
		if ($key === null) {
			return array();
		}
		if (!is_numeric($key)) {
			return array($options);
		}
		return array_values($options);
	}

	/**
	 * @return array{uid: int, vid: string, variable: array}
	 */
	private function create_one_variable($sid, array $variable, array $valid_data_files)
	{
		if (!empty($variable['uid'])) {
			throw new Exception('`uid` must not be sent on create; use PATCH /api/variables/{sid}/{uid} to update');
		}

		$fid = null;
		if (isset($variable['fid']) && $variable['fid'] !== '') {
			$fid = $variable['fid'];
		} elseif (isset($variable['file_id']) && $variable['file_id'] !== '') {
			$fid = $variable['file_id'];
		}
		if ($fid === null || $fid === '') {
			throw new Exception('`file_id` or `fid` is required');
		}
		if (!in_array($fid, $valid_data_files, true)) {
			throw new Exception('Invalid `file_id`: valid values are: ' . implode(', ', $valid_data_files));
		}

		$variable['fid'] = $fid;
		$variable['file_id'] = $fid;
		if (!empty($variable['name_auto'])) {
			// First free "<base>", "<base>1", … in the file (review P1-13: the UI used to load
			// every variable of the file to pick one).
			$base = isset($variable['name']) && preg_match('/^[_a-zA-Z][_a-zA-Z0-9]{0,27}$/', (string) $variable['name'])
				? (string) $variable['name'] : 'untitled';
			$this->db->select('LOWER(name) AS n', false);
			$this->db->where('sid', (int) $sid);
			$this->db->where('fid', $fid);
			$this->db->like('name', $base, 'after');
			$taken = array_flip(array_column($this->db->get('editor_variables')->result_array(), 'n'));
			$candidate = $base;
			for ($n = 1; isset($taken[strtolower($candidate)]); $n++) {
				$candidate = $base . $n;
			}
			$variable['name'] = $candidate;
			if (!isset($variable['labl']) || $variable['labl'] === '' || !empty($variable['labl_auto'])) {
				$variable['labl'] = $candidate;
			}
		}
		unset($variable['name_auto'], $variable['labl_auto']);
		if (!isset($variable['name']) || trim((string) $variable['name']) === '') {
			throw new Exception('`name` is required');
		}
		$variable['name'] = trim((string) $variable['name']);
		$valid_name = $this->Editor_variable_model->validate_variable_name_for_rename($variable['name']);
		if (empty($valid_name['valid'])) {
			throw new Exception(isset($valid_name['message']) ? $valid_name['message'] : 'Invalid variable name');
		}
		$this->variable_service->assert_name_available($sid, $fid, $variable['name']);

		// Locked before validation, so a locked project says so instead of a schema error.
		$this->Editor_model->check_project_editable($sid);
		$variable['vid'] = $this->variable_service->mint_vid($sid);
		$this->Editor_model->validate_variable($variable, true);
		$this->Editor_variable_model->validate_schema(array_remove_empty($variable));

		$insert_opts = $variable;
		$insert_opts['metadata'] = $variable;
		$uid = $this->Editor_variable_model->insert($sid, $insert_opts);
		if (!$uid) {
			throw new Exception('Failed to create variable');
		}
		$uid = (int) $uid;

		$out = $this->Editor_model->is_microdata_sid($sid)
			? $this->variable_service->assemble($uid)
			: $this->Editor_variable_model->variable($sid, $uid, true);

		return array(
			'uid' => $uid,
			'vid' => isset($out['vid']) ? $out['vid'] : $variable['vid'],
			'variable' => $out,
		);
	}

	/**
	 * @return array{vid: string, variable: array}
	 */
	private function apply_documentation_patch($sid, $uid, array $patch)
	{
		$existing = $this->Editor_variable_model->variable($sid, $uid, false);
		if (empty($existing)) {
			throw new Exception('Variable not found for the given uid.');
		}

		$fid = isset($patch['fid']) ? $patch['fid'] : (isset($patch['file_id']) ? $patch['file_id'] : $existing['fid']);
		if ($fid !== $existing['fid']) {
			throw new Exception('Variable uid does not match the given file (fid).');
		}
		$patch['fid'] = $fid;

		$old_name = isset($existing['name']) ? trim($existing['name']) : '';
		if (isset($patch['name'])) {
			$patch['name'] = trim((string) $patch['name']);
			$new_name = $patch['name'];
			if ($new_name !== $old_name) {
				$valid = $this->Editor_variable_model->validate_variable_name_for_rename($new_name);
				if (!$valid['valid']) {
					throw new Exception($valid['message']);
				}
				$other = $this->Editor_variable_model->variable_by_name($sid, $fid, $new_name, false);
				if (!empty($other) && (int) $other['uid'] !== (int) $uid) {
					throw new Exception('Another variable already has this name.');
				}
			}
		} else {
			$patch['name'] = $old_name;
		}
		$new_name = $patch['name'];

		$this->load->library('Variable_service');
		$assembled = $this->variable_service->update_documentation($sid, $uid, $patch);
		if ($new_name !== $old_name && $old_name !== '') {
			$this->Editor_datafile_model->rewrite_csv_header($sid, $fid, array($old_name => $new_name));
		}

		return array(
			'vid' => isset($assembled['vid']) ? $assembled['vid'] : $existing['vid'],
			'variable' => $assembled,
		);
	}


	/**
	 * 
	 * 
	 * Delete variables by UID
	 * 
	 *  
	 */
	function index_delete($sid=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='edit');
			$options=(array)$this->raw_json_input();
			$user_id=$this->get_api_user_id();

			if (!isset($options['uid']) || !is_array($options['uid'])){
				throw new Exception("`uid` is required and must be an array");
			}

			$this->load->model("Editor_variable_model");

			$result=$this->Editor_variable_model->delete($sid,$options['uid']);
			
			$response=array(
				'status'=>'success',
				'variables'=>$result
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(ValidationException $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage(),
				'errors'=>$e->GetValidationErrors()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}

	function delete_post($sid=null)
	{
		return $this->index_delete($sid);
	}



	/**
	 * GET /api/variables/{sid}/{fid}/duplicate-names
	 */
	function duplicate_names_get($sid = null, $fid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			if (!$sid || !$fid) {
				throw new Exception('Project ID and file ID are required');
			}
			$this->load->library('Variable_service');
			$result = $this->variable_service->duplicate_names_in_file($sid, $fid);
			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * POST /api/variables/{sid}/{fid}/move
	 * Body: { "uid": moved, "before_uid": target or null to append }
	 */
	function move_post($sid = null, $fid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$options = $this->raw_json_input();
			if (!$sid || !$fid) {
				throw new Exception('Project ID and file ID are required');
			}
			if (!isset($options['uid'])) {
				throw new Exception('`uid` is required');
			}
			$before_uid = array_key_exists('before_uid', $options) ? $options['before_uid'] : null;
			if ($before_uid !== null && $before_uid !== '') {
				$before_uid = (int) $before_uid;
			} else {
				$before_uid = null;
			}
			// after_uid: put it right after that variable (drop on the last slot of a page).
			$after_uid = isset($options['after_uid']) && $options['after_uid'] !== '' ? (int) $options['after_uid'] : null;
			$this->load->library('Variable_service');
			$result = $this->variable_service->move_variable_in_file($sid, $fid, (int) $options['uid'], $before_uid, $after_uid);
			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	function order_post($sid=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='edit');
			$options=$this->raw_json_input();
			$user_id=$this->get_api_user_id();

			if (!isset($options['sorted_uid']) || !is_array($options['sorted_uid'])){
				throw new Exception("`sorted_uid` is required");
			}

			// Prefer per-file reorder when fid is supplied (avoids project-wide renumber bugs).
			if (!empty($options['fid'])) {
				$this->Editor_variable_model->reorder_file($sid, $options['fid'], $options['sorted_uid']);
				$result = $options['sorted_uid'];
			} else {
				$result=$this->Editor_variable_model->set_sort_order($sid,$options['sorted_uid']);
			}
			
			$response=array(
				'status'=>'success',
				'result'=>$result
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(ValidationException $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage(),
				'errors'=>$e->GetValidationErrors()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	/**
	 * Apply change case (title / upper / lower) to variable name and/or label for all variables in a data file.
	 *
	 * POST /api/variables/change_case/{sid}/{fid}
	 * Body: { "case_type": "title"|"upper"|"lower", "fields": ["name"] and/or ["labl"] }
	 */
	function change_case_post($sid=null, $fid=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid, $permission='edit', $this->api_user);
			$user_id = $this->get_api_user_id();

			$options = $this->raw_json_input();
			if (!is_array($options)){
				$options = array();
			}

			$case_type = isset($options['case_type']) ? $options['case_type'] : '';
			$allowed_case = array('title', 'upper', 'lower');
			if (!in_array($case_type, $allowed_case)){
				throw new Exception("`case_type` is required and must be one of: " . implode(', ', $allowed_case));
			}

			$fields = isset($options['fields']) && is_array($options['fields']) ? $options['fields'] : array();
			$allowed_fields = array('name', 'labl');
			$fields = array_intersect($fields, $allowed_fields);
			if (empty($fields)){
				throw new Exception("`fields` is required and must contain at least one of: name, labl");
			}

			$valid_data_files = $this->Editor_datafile_model->list($sid);
			if (!in_array($fid, $valid_data_files)){
				throw new Exception("Invalid `fid`: valid values are: " . implode(", ", $valid_data_files));
			}

			$this->load->library('Variable_service');
			$result = $this->variable_service->change_case_in_file($sid, $fid, $case_type, $fields);

			$response = array(
				'status' => 'success',
				'updated' => (int) $result['updated'],
			);
			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	/**
	 * Rename variables for a data file. Accepts an array of renames; updates DB and CSV header.
	 *
	 * POST /api/variables/rename/{sid}/{fid}
	 * Body: { "renames": [ {"old_name": "var1", "new_name": "var1_renamed"}, ... ] }
	 */
	function rename_post($sid = null, $fid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$valid_data_files = $this->Editor_datafile_model->list($sid);
			if (!in_array($fid, $valid_data_files)) {
				throw new Exception("Invalid `fid`: valid values are: " . implode(", ", $valid_data_files));
			}

			$body = $this->raw_json_input();
			$renames = isset($body['renames']) && is_array($body['renames']) ? $body['renames'] : array();
			if (empty($renames)) {
				throw new Exception("`renames` is required and must be a non-empty array of { old_name, new_name }.");
			}

			$result = $this->Editor_variable_model->rename_variables($sid, $fid, $renames);

			if (!empty($result['rename_map'])) {
				$this->Editor_datafile_model->rewrite_csv_header($sid, $fid, $result['rename_map']);
			}

			$response = array(
				'status' => 'success',
				'applied' => $result['applied'],
				'errors' => $result['errors']
			);
			$this->set_response($response, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), $this->variables_exception_http_code($e));
		}
	}


	/**
	 * Batch set sum_stats_options for variables by interval type (discrete or contin).
	 *
	 * POST /api/variables/batch_sum_stats_options/{sid}/{fid}
	 * Body: { "interval_type": "discrete"|"contin", "sum_stats_options": { "freq": true, "missing": false, ... } }
	 * Only keys present in sum_stats_options are applied; others are left unchanged per variable.
	 */
	function batch_sum_stats_options_post($sid = null, $fid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$valid_data_files = $this->Editor_datafile_model->list($sid);
			if (!in_array($fid, $valid_data_files)) {
				throw new Exception("Invalid `fid`: valid values are: " . implode(", ", $valid_data_files));
			}

			$body = $this->raw_json_input();
			$interval_type = isset($body['interval_type']) ? trim((string) $body['interval_type']) : '';
			$sum_stats_options = isset($body['sum_stats_options']) && is_array($body['sum_stats_options']) ? $body['sum_stats_options'] : array();

			if ($interval_type !== 'discrete' && $interval_type !== 'contin') {
				throw new Exception("`interval_type` must be 'discrete' or 'contin'");
			}
			if (empty($sum_stats_options)) {
				throw new Exception("`sum_stats_options` must be a non-empty object");
			}

			$this->load->library('Variable_service');
			$result = $this->variable_service->batch_sum_stats_options($sid, $fid, $interval_type, $sum_stats_options);
			$this->set_response(array(
				'status' => 'success',
				'updated' => isset($result['count']) ? $result['count'] : 0,
				'matched' => isset($result['matched']) ? $result['matched'] : 0,
			), REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	//fix variable-weight from VID to UID
	private function update_variable_weight_info($sid,&$variables,&$vid_uid_cache=null)
    {
        // use cache if provided
        if($vid_uid_cache === null){
            $vid_uid_cache = $this->Editor_variable_model->vid_uid_list($sid);
        }

        foreach($variables as $idx=>$variable)
        {
            //if variable var_wgt_id is set
            if (isset($variable['var_wgt_id']))
            {
                if (isset($vid_uid_cache[$variable['var_wgt_id']])){
                    $variables[$idx]['var_wgt_id']=$vid_uid_cache[$variable['var_wgt_id']];
                }
            }
        }
    }


	/**
	 * 
	 * Export data dictionary as CSV (info rows then category rows).
	 * 
	 * @sid - project ID
	 * @fid - file ID
	 * 
	 * Query: download=1 — Content-Disposition attachment (default for browsers)
	 * 
	 */
	function export_csv_get($sid=null, $fid=null)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='view', $this->api_user);
			$this->project_data_current_or_throw($sid);
			$user_id=$this->get_api_user_id();

			if (!$sid || !$fid) {
				throw new Exception('Project ID and file ID are required');
			}

			$datafile = $this->Editor_datafile_model->data_file_by_id($sid, $fid);
			if (!$datafile) {
				throw new Exception('Data file not found');
			}

			$this->load->library('Data_dictionary_csv');
			$csv = $this->data_dictionary_csv->export_csv($sid, $fid);

			$download = $this->input->get('download');
			if ($download === null || $download === '') {
				$download = true;
			} else {
				$download = filter_var($download, FILTER_VALIDATE_BOOLEAN);
			}

			if ($download) {
				$filename = $this->data_dictionary_csv->dictionary_filename_for_datafile($datafile);
				header('Content-Type: text/csv; charset=UTF-8');
				header('Content-Disposition: attachment; filename="' . $filename . '"');
				header('Cache-Control: no-store, no-cache');
				echo $csv;
				exit();
			}

			$this->set_response(array(
				'status' => 'success',
				'csv' => $csv,
				'format_version' => Data_dictionary_csv::FORMAT_VERSION,
			), REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->variables_exception_http_code($e));
		}
	}


	/**
	 * Export variable documentation as CSV (one row per variable).
	 *
	 * GET /api/variables/export_documentation_csv/{sid}/{fid}
	 * Query: download=1, profile=documentation|full
	 */
	function export_documentation_csv_get($sid=null, $fid=null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission='view', $this->api_user);
			$this->project_data_current_or_throw($sid);

			if (!$sid || !$fid) {
				throw new Exception('Project ID and file ID are required');
			}

			$datafile = $this->Editor_datafile_model->data_file_by_id($sid, $fid);
			if (!$datafile) {
				throw new Exception('Data file not found');
			}

			$this->load->library('Variable_documentation_csv');
			$profile = $this->input->get('profile');
			$csv = $this->variable_documentation_csv->export_csv($sid, $fid, array(
				'profile' => $profile,
			));

			$download = $this->input->get('download');
			if ($download === null || $download === '') {
				$download = true;
			} else {
				$download = filter_var($download, FILTER_VALIDATE_BOOLEAN);
			}

			if ($download) {
				$filename = $this->variable_documentation_csv->documentation_filename_for_datafile($datafile);
				header('Content-Type: text/csv; charset=UTF-8');
				header('Content-Disposition: attachment; filename="' . $filename . '"');
				header('Cache-Control: no-store, no-cache');
				echo $csv;
				exit();
			}

			$this->set_response(array(
				'status' => 'success',
				'csv' => $csv,
				'format_version' => Variable_documentation_csv::FORMAT_VERSION,
				'profile' => $this->variable_documentation_csv->normalize_profile($profile),
			), REST_Controller::HTTP_OK);
		}
		catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}


	/**
	 * Import variable documentation from CSV. Empty cells are not applied.
	 *
	 * POST /api/variables/import_documentation_csv/{sid}/{fid}
	 * Multipart field file, or raw CSV body. Query: dry_run=1, profile=documentation|full
	 */
	function import_documentation_csv_post($sid=null, $fid=null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission='edit', $this->api_user);
			if (!$sid || !$fid) {
				throw new Exception('Project ID and file ID are required');
			}

			$csv = $this->_import_documentation_csv_read_body();
			if ($csv === null || trim($csv) === '') {
				throw new Exception('Send CSV body or multipart "file" with variable rows');
			}

			$dry_run = filter_var($this->input->get('dry_run'), FILTER_VALIDATE_BOOLEAN);
			$profile = $this->input->get('profile');

			$this->load->library('Variable_documentation_csv');
			$result = $this->variable_documentation_csv->import_csv($sid, $fid, $csv, array(
				'dry_run' => $dry_run,
				'profile' => $profile,
			));

			if (empty($result['ok'])) {
				$this->set_response(array(
					'status' => 'failed',
					'message' => isset($result['message']) ? $result['message'] : 'Import failed',
					'dry_run' => !empty($result['dry_run']),
					'profile' => isset($result['profile']) ? $result['profile'] : null,
					'rows_parsed' => isset($result['rows_parsed']) ? $result['rows_parsed'] : 0,
					'updated' => isset($result['updated']) ? $result['updated'] : 0,
					'skipped' => isset($result['skipped']) ? $result['skipped'] : 0,
					'errors' => isset($result['errors']) ? $result['errors'] : array(),
				), REST_Controller::HTTP_BAD_REQUEST);
				return;
			}

			$this->set_response(array(
				'status' => 'success',
				'dry_run' => !empty($result['dry_run']),
				'profile' => isset($result['profile']) ? $result['profile'] : null,
				'rows_parsed' => isset($result['rows_parsed']) ? $result['rows_parsed'] : 0,
				'updated' => isset($result['updated']) ? $result['updated'] : 0,
				'skipped' => isset($result['skipped']) ? $result['skipped'] : 0,
				'errors' => isset($result['errors']) ? $result['errors'] : array(),
			), REST_Controller::HTTP_OK);
		}
		catch (ValidationException $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
				'errors' => $e->GetValidationErrors(),
			), REST_Controller::HTTP_BAD_REQUEST);
		}
		catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}


	/**
	 * @return string|null
	 */
	private function _import_documentation_csv_read_body()
	{
		if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
			$data = file_get_contents($_FILES['file']['tmp_name']);
			return ($data === false) ? null : $data;
		}

		$raw = $this->input->raw_input_stream;
		if ($raw === null || trim($raw) === '') {
			return null;
		}

		return $raw;
	}


	/**
	 * GET /api/variables/{sid}/{uid}/categories
	 * Query: after, limit, q, missing
	 */
	function categories_get($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$response = $this->variable_service->list_categories($sid, $uid, array(
				'after' => $this->input->get('after'),
				'cursor' => $this->input->get('cursor'),
				'sort' => $this->input->get('sort'),
				'dir' => $this->input->get('dir'),
				'limit' => $this->input->get('limit'),
				'q' => $this->input->get('q'),
				'value_q' => $this->input->get('value_q'),
				'labl_q' => $this->input->get('labl_q'),
				'missing' => $this->input->get('missing'),
			));
			$this->set_response($response, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * PATCH/POST /api/variables/{sid}/{uid}/categories
	 * Body: { upsert: [...], delete: [...] }
	 */
	function categories_post($sid = null, $uid = null)
	{
		$this->categories_write($sid, $uid);
	}

	function categories_patch($sid = null, $uid = null)
	{
		$this->categories_write($sid, $uid);
	}

	private function categories_write($sid, $uid)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$body = (array) $this->raw_json_input();
			$result = $this->variable_service->patch_categories($sid, $uid, $body);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * GET /api/variables/{sid}/{uid}/frequencies
	 * Query: unlabelled=1, after, limit
	 */
	function frequencies_get($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$response = $this->variable_service->list_frequencies($sid, $uid, array(
				'unlabelled' => $this->input->get('unlabelled'),
				'with_labels' => $this->input->get('with_labels'),
				'after' => $this->input->get('after'),
				'cursor' => $this->input->get('cursor'),
				'sort' => $this->input->get('sort'),
				'dir' => $this->input->get('dir'),
				'limit' => $this->input->get('limit'),
			));
			$this->set_response($response, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * GET /api/variables/{sid}/{uid}/stats
	 */
	function stats_get($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$response = $this->variable_service->get_stats($sid, $uid);
			$this->set_response($response, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * GET /api/variables/{sid}/{uid}/categories/fill-counts
	 * Counts for the add-categories dialog. Existing categories are excluded.
	 */
	function categories_fill_counts_get($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$result = $this->variable_service->category_fill_counts($sid, $uid);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * POST /api/variables/{sid}/{uid}/categories/restore-source
	 * Insert original import labels that are missing. Does not update existing rows.
	 */
	function categories_restore_source_post($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$result = $this->variable_service->restore_categories_from_source($sid, $uid);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * POST /api/variables/{sid}/{uid}/categories/from-frequencies
	 * Create category rows for every observed value that is not yet a category.
	 */
	function categories_from_frequencies_post($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$result = $this->variable_service->create_categories_from_frequencies($sid, $uid);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * POST /api/variables/{sid}/{uid}/categories/copy-to
	 * Body: { target_uids: [..], mode?: "replace"|"merge" }
	 */
	function categories_copy_to_post($sid = null, $uid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$body = (array) $this->raw_json_input();
			$targets = isset($body['target_uids']) && is_array($body['target_uids']) ? $body['target_uids'] : array();
			if (!$targets && isset($body['uids']) && is_array($body['uids'])) {
				$targets = $body['uids'];
			}
			if (!$targets) {
				throw new Exception('`target_uids` is required');
			}
			if (count($targets) > 500) {
				throw new Exception('Copy-to is limited to 500 target variables.');
			}
			$mode = isset($body['mode']) ? $body['mode'] : 'replace';
			$result = $this->variable_service->copy_categories_to($sid, $uid, $targets, $mode);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

	/**
	 * POST /api/variables/{sid}/spread/matches
	 * Body: { source_uids: [int, ...] }
	 * Same-name variables in other data files. Compact rows only.
	 */
	function spread_matches_post($sid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->load->library('Variable_service');
			$body = (array) $this->raw_json_input();
			$uids = isset($body['source_uids']) && is_array($body['source_uids']) ? $body['source_uids'] : array();
			$result = $this->variable_service->spread_matches($sid, $uids);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * POST /api/variables/{sid}/spread
	 * Body: { items: [{source_uid, target_uid}], groups: ["info","documentation","question","categories"] }
	 * Copies the chosen groups. Categories replace user labels and do not touch frequencies.
	 */
	function spread_post($sid = null)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$body = (array) $this->raw_json_input();
			$items = isset($body['items']) && is_array($body['items']) ? $body['items'] : array();
			$groups = isset($body['groups']) && is_array($body['groups']) ? $body['groups'] : array();
			$result = $this->variable_service->spread_apply($sid, $items, $groups);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $this->variables_exception_http_code($e));
		}
	}

	/**
	 * POST/PATCH /api/variables/{sid}/batch
	 * Body: { items: [{uid, ...fields}] } or { uids: [], patch: {...} }
	 */
	function batch_post($sid = null)
	{
		$this->batch_write($sid);
	}

	function batch_patch($sid = null)
	{
		$this->batch_write($sid);
	}

	private function batch_write($sid)
	{
		try {
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->load->library('Variable_service');
			$body = (array) $this->raw_json_input();
			$items = array();
			if (!empty($body['items']) && is_array($body['items'])) {
				$items = $body['items'];
			} elseif (!empty($body['uids']) && is_array($body['uids']) && !empty($body['patch']) && is_array($body['patch'])) {
				foreach ($body['uids'] as $uid) {
					$item = $body['patch'];
					$item['uid'] = $uid;
					$items[] = $item;
				}
			} else {
				throw new Exception('Provide `items` or `uids` + `patch`');
			}
			if (count($items) > 500) {
				throw new Exception('Batch is limited to 500 items.');
			}
			$result = $this->variable_service->batch_update($sid, $items);
			$result['status'] = 'success';
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$code = $this->variables_exception_http_code($e);
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
			), $code);
		}
	}

}
