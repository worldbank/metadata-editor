<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

class Datafiles extends MY_REST_Controller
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
	 * 
	 * list study data files
	 * 
	 */
	function index_get($id=null, $file_id=null)
	{
		try{

			if (!$id){
				throw new Exception("Missing required parameter: id");
			}

			if ($file_id){
				$this->file_get($id,$file_id);
				return;
			}

			$this->editor_acl->user_has_project_access($id,$permission='view', $this->api_user);
			
			$user_id=$this->get_api_user_id();
			$survey_datafiles=$this->Editor_datafile_model->select_all($id,true);
			
			$response=array(
				'datafiles'=>$survey_datafiles
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}


	function file_get($sid=null,$file_id=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='view', $this->api_user);
			
			$user_id=$this->get_api_user_id();
			$survey_datafiles=$this->Editor_datafile_model->data_file_by_id($sid,$file_id);

			if (!$survey_datafiles){
				throw new Exception("Data file not found");
			}

			$varcounts=$this->Editor_datafile_model->get_varcount($sid);
			$survey_datafiles['var_count']=isset($varcounts[$file_id]) ? $varcounts[$file_id] : 0;
			$survey_datafiles['file_info']=$this->Editor_datafile_model->get_files_info($sid,$file_id);
			$survey_datafiles=$this->enrich_datafile_source_info($survey_datafiles);
			
			$response=array(
				'datafile'=>$survey_datafiles
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Get columns diff between DB variables and CSV for a data file.
	 * 
	 * GET api/datafiles/columns_diff/{sid}/{file_id}
	 * 
	 * @param bool $include_names Include all variable names from db and csv in the result
	 */
	function columns_diff_get($sid=null, $file_id=null, $include_names=false)
	{
		try{
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission='view', $this->api_user);

			if (!$file_id) {
				throw new Exception("Missing required parameter: file_id");
			}

			$datafile = $this->Editor_datafile_model->data_file_by_id($sid, $file_id);
			if (!$datafile) {
				throw new Exception("Data file not found");
			}

			$result=$this->Editor_datafile_model->get_columns_out_of_sync($sid, $file_id, $include_names);
			$result= array(
				'status'=>'success',
				'columns_diff'=>$result
			);			 
			
			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Variables-vs-CSV status for every data file in a project (reads each CSV header row).
	 *
	 * GET api/datafiles/columns_sync/{sid}
	 * Returns { columns_sync: { F1: {csv_exists, csv_readable, missing_count, extra_count, case_only_count}, ... } }
	 */
	function columns_sync_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, 'view', $this->api_user);

			$output = array();
			foreach ($this->Editor_datafile_model->list($sid) as $file_id) {
				try {
					$output[$file_id] = $this->Editor_datafile_model->get_columns_sync_summary($sid, $file_id);
				} catch (Exception $e) {
					$output[$file_id] = null;
				}
			}

			$this->set_response(array(
				'status' => 'success',
				'columns_sync' => (object) $output
			), REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Remove variables that are no longer in the data (CSV) for one or more data files.
	 *
	 * POST api/datafiles/remove_unmatched_variables/{sid}
	 * Body: { "file_ids": ["F1","F2"], "dry_run": true|false }
	 *
	 * Variables whose name matches an unmatched CSV column ignoring case, and
	 * variables still used as weights, are skipped and reported.
	 */
	function remove_unmatched_variables_post($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$options = (array) $this->raw_json_input();
			$dry_run = !isset($options['dry_run']) || !empty($options['dry_run']);
			$this->editor_acl->user_has_project_access($sid, $dry_run ? 'view' : 'edit', $this->api_user);
			if (!$dry_run) {
				$this->project_editable_or_throw($sid);
			}
			$this->project_data_current_or_throw($sid);

			if (empty($options['file_ids']) || !is_array($options['file_ids'])) {
				throw new Exception("`file_ids` is required and must be an array");
			}

			$results = array();
			foreach (array_unique($options['file_ids']) as $file_id) {
				$file_id = (string) $file_id;
				try {
					if (!$this->Editor_datafile_model->data_file_by_id($sid, $file_id)) {
						$results[] = array('file_id' => $file_id, 'status' => 'failed', 'message' => 'Data file not found',
							'removed' => array(), 'skipped_case' => array(), 'skipped_weight' => array());
						continue;
					}
					$results[] = $this->Editor_datafile_model->remove_variables_not_in_csv($sid, $file_id, $dry_run);
				} catch (Exception $e) {
					$results[] = array('file_id' => $file_id, 'status' => 'failed', 'message' => $e->getMessage(),
						'removed' => array(), 'skipped_case' => array(), 'skipped_weight' => array());
				}
			}

			$this->set_response(array(
				'status' => 'success',
				'dry_run' => $dry_run,
				'results' => $results
			), REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), $this->project_write_error_code($e));
		}
	}

	/**
	 * Get invalid variable names (Stata/SPSS rules) for a data file.
	 * GET api/datafiles/invalid_variable_names/{sid}/{file_id}
	 */
	function invalid_variable_names_get($sid = null, $file_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);

			if (!$file_id) {
				throw new Exception("Missing required parameter: file_id");
			}

			$datafile = $this->Editor_datafile_model->data_file_by_id($sid, $file_id);
			if (!$datafile) {
				throw new Exception("Data file not found");
			}

			$invalid_names = $this->Editor_variable_model->get_invalid_variable_names($sid, $file_id);

			$result = array(
				'status' => 'success',
				'invalid_names' => $invalid_names
			);
			$this->set_response($result, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), $this->project_write_error_code($e));
		}
	}

	/**
	 * 
	 * 
	 * Create or update a data file
	 * 
	 */
	function index_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user);
			$this->project_editable_or_throw($sid);

			$options=$this->raw_json_input();
			$user_id=$this->get_api_user_id();
			$pk_id=isset($options['id']) ? (int)$options['id'] : 0;
			$options=$this->Editor_datafile_model->strip_internal_fields((array)$options);
			$options=$this->Editor_datafile_model->trim_text_fields($options);
			$options['changed_by']=$user_id;
			$options['sid']=$sid;

			/*$required_fields=array("file_id","file_name");

			foreach($required_fields as $field_){
				if(!isset($options[$field_])){
					throw new Exception("Required field is missing: ".$field_);
				}
			}*/

			//validate 
			if ($this->Editor_datafile_model->validate_data_file($options)){
				$options['file_uri']=$options['file_name'];
				$options['file_name']=trim((string)$options['file_name']);
				$options['file_name']=$this->Editor_datafile_model->data_file_filename_part($options['file_name']);

				$save=array(
					'file_name'=>$options['file_name'],
					'changed_by'=>$user_id,
				);
				foreach (array('description', 'producer', 'data_checks', 'missing_data', 'version', 'notes') as $field) {
					if (array_key_exists($field, $options)) {
						$save[$field]=$options[$field];
					}
				}

				if ($pk_id > 0){
					$data_file=$this->Editor_datafile_model->data_file_by_pk_id($pk_id,$sid);

					if (!$data_file){
						throw new Exception("Data file not found");
					}

					// file_id is the variable join key; keep the stored value.
					$save['file_id']=$data_file['file_id'];

					if ($data_file['file_name'] !== $save['file_name']){
						$data_file_by_name=$this->Editor_datafile_model->data_file_by_name($sid,$save['file_name']);

						if($data_file_by_name && (int)$data_file_by_name['id'] !== $pk_id){
							throw new Exception("Data file name already exists");
						}
					}

					$this->Editor_datafile_model->data_file_update($pk_id,$save);
				}else{

					//check if file name exists
					$data_file=$this->Editor_datafile_model->data_file_by_name($sid,$save['file_name']);

					if ($data_file){
						throw new Exception("Data file name already exists");
					}

					$save['file_id']=$options['file_id'];
					$save['created_by']=$user_id;
					$this->Editor_datafile_model->assert_file_id_available($sid, $save['file_id']);
					$this->Editor_datafile_model->data_file_insert($sid,$save);					
				}
				
				$response=array(
					'status'=>'success',
					'datafile'=>$save
				);

				$this->set_response($response, REST_Controller::HTTP_OK);
			}
		}
		catch(ValidationException $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage(),
				'errors'=>$e->GetValidationErrors()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}


	/**
	 * 
	 * 
	 * Update data files sequence
	 * 
	 */
	function sequence_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='edit', $this->api_user);
			$this->project_editable_or_throw($sid);

			$options=$this->raw_json_input();
			$user_id=$this->get_api_user_id();			
			$options['sid']=$sid;

			$required_fields=array("wght","id");

			if (!isset($options['options'])){
				throw new Exception("Required field is missing: options");
			}

			$options=$options['options'];
			if (!is_array($options)){
				throw new Exception("options must be a list");
			}

			// Validate every row first: each id must be a data file of this project, so edit
			// access on one project cannot reorder another project's files (FINDINGS F-33).
			foreach($options as $row){
				if (!isset($row['id'])){
					throw new Exception("Required field is missing: id");
				}

				if (!isset($row['wght'])){
					throw new Exception("Required field is missing: wght");
				}

				if (!$this->Editor_datafile_model->data_file_by_pk_id((int)$row['id'], $sid)){
					throw new Exception("DATA_FILE_NOT_FOUND: data file " . (int)$row['id'] . " is not in project " . $sid);
				}
			}

			$this->db->trans_begin();
			try{
				foreach($options as $row){
					$this->Editor_datafile_model->data_file_update((int)$row['id'],array('wght'=>$row['wght']));
				}
				if ($this->db->trans_status() === false){
					throw new Exception("Failed to update data file order");
				}
				$this->db->trans_commit();
			}
			catch(Exception $e){
				$this->db->trans_rollback();
				throw $e;
			}
			
				
			$response=array(
				'status'=>'success',
				'datafile'=>$options
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(ValidationException $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage(),
				'errors'=>$e->GetValidationErrors()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Duplicate a data file: creates a new data file with a new file_id and file_name,
	 * copies all variables, and copies the CSV data file.
	 *
	 * POST api/datafiles/duplicate/{sid}/{file_id}
	 */
	function duplicate_post($sid = null, $file_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->project_editable_or_throw($sid);

			if (!$file_id) {
				throw new Exception("Missing required parameter: file_id");
			}

			$user_id = $this->get_api_user_id();
			$new_datafile = $this->Editor_datafile_model->duplicate_datafile($sid, $file_id, $user_id);

			$response = array(
				'status' => 'success',
				'datafile' => $new_datafile
			);
			$this->set_response($response, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * 
	 * Export metadata for a single data file and its variables as JSON download.
	 * 
	 * 
	 * Response: attachment {file_name}_metadata.json
	 */
	function export_metadata_get($sid = null, $file_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			if (!$file_id) {
				throw new Exception("Missing required parameter: file_id");
			}
			$this->editor_acl->user_has_project_access($sid, $permission = 'view', $this->api_user);
			$this->project_data_current_or_throw($sid);

			$this->load->library('Project_json_writer');
			$this->project_json_writer->download_datafile_metadata_json($sid, $file_id);			
			return;
		} catch (Exception $e) {
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Replace metadata for an existing data file and its variables.
	 * POST api/datafiles/replace_metadata/{sid}/{file_id}
	 * Body: multipart with 'file' = JSON file, or raw JSON { "datafile": {...}, "variables": [...] }
	 */
	function replace_metadata_post($sid = null, $file_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			if (!$file_id) {
				throw new Exception("Missing required parameter: file_id");
			}
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->project_editable_or_throw($sid);

			$payload = null;
			if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
				$this->load->model('Editor_resource_model');
				$allowed = 'json';
				$uploaded = $this->Editor_resource_model->upload_temporary_file($allowed, $file_field_name = 'file', $temp_upload_folder = null);
				if (!file_exists($uploaded)) {
					throw new Exception("Failed to upload file");
				}
				$json = file_get_contents($uploaded);
				$payload = json_decode($json, true);
			} else {
				$payload = $this->raw_json_input();
			}

			if (!$payload || !is_array($payload)) {
				throw new Exception("Invalid or missing JSON payload. Expected { \"datafile\": {...}, \"variables\": [...] }");
			}

			$this->load->library('ImportJsonMetadata');
			$user_id = $this->get_api_user_id();
			$result = $this->importjsonmetadata->replace_datafile_metadata($sid, $file_id, $payload, $validate = true, $user_id);

			$output = array(
				'status' => 'success',
				'datafile' => $result['datafile'],
				'variables_count' => $result['variables_count']
			);
			if (!empty($result['variable_warnings'])) {
				$output['variable_warnings'] = $result['variable_warnings'];
			}
			$this->set_response($output, REST_Controller::HTTP_OK);
		} catch (ValidationException $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage(),
				'errors' => $e->GetValidationErrors()
			), REST_Controller::HTTP_BAD_REQUEST);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), $this->project_write_error_code($e));
		}
	}

	/**
	 * Delete only the physical CSV/data file; keep the datafile record (definition).
	 * Use this to clear data while keeping the file entry in the project.
	 *
	 * POST /api/datafiles/delete_file/{sid}/{file_id}
	 */
	function delete_file_post($sid = null, $file_id = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->project_editable_or_throw($sid);

			if ($this->Editor_datafile_model->delete_physical_file($sid, $file_id) === false) {
				throw new Exception("Failed to delete the data file or file not found.");
			}

			$response = array(
				'status' => 'success',
				'message' => 'Data deleted: original file and working CSV. File definition and variables kept.'
			);
			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch (Exception $e) {
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Delete a data file (physical file + database record and variables).
	 *
	 * POST /api/datafiles/delete/{sid}/{file_id}
	 */
	function delete_post($sid=null,$file_id=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user);
			$this->project_editable_or_throw($sid);
			//$this->Editor_datafile_model->cleanup($sid,$file_id);
			$this->Editor_datafile_model->delete_physical_file($sid,$file_id);
			$this->Editor_datafile_model->delete($sid,$file_id);
				
			$response=array(
				'status'=>'success'					
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}
	


	function download_get($sid=null,$fid=null,$type=null)
	{
		try{			
			if (!$sid || !$fid){
				throw new Exception("Missing required parameters");
			}

			$this->load->helper("download");
			$valid_types=array('original','csv');

			$this->editor_acl->user_has_project_access($sid,$permission='edit', $this->api_user);
			$files=$this->Editor_datafile_model->get_files_info($sid,$fid);

			if (!$type || !in_array($type,$valid_types)){
				$type='original';
			}

			if (!isset($files[$type]['filepath'])){
				throw new Exception("File not found");
			}

			$file_path=$files[$type]['filepath'];

			if (file_exists($file_path)){				
				force_download2($file_path);
			}
			else{
				throw new Exception("File not found");
			}
			
		}
		catch(Exception $e){
			$error=array(
				'error'=>$e->getMessage()
			);
			$this->set_response($error, REST_Controller::HTTP_BAD_REQUEST);
		}
	}



	/**
	 * 
	 * Exported temporary files
	 * 
	 */
	function download_tmp_file_get($sid=null,$fid=null,$type=null)
	{
		try{
			if (!$sid || !$fid || !$type){
				throw new Exception("Missing required parameters");
			}

			$this->load->helper("download");
			$valid_types=array('dta','csv','sav','json', 'sas','xpt');

			if (!in_array($type,$valid_types)){
				throw new Exception("Invalid file type");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user);

			$filename_param = $this->input->get('filename');
			if ($filename_param !== null && $filename_param !== '') {
				$this->load->library('Export_storage');
				$filepath = $this->export_storage->find_file($sid, $filename_param);
				if (!$filepath) {
					throw new Exception("File not found");
				}
				force_download2($filepath);
				return;
			}

			$tmp_file_info = $this->Editor_datafile_model->get_tmp_file_info($sid, $fid, $type);

			if (file_exists($tmp_file_info['filepath'])){
				force_download2($tmp_file_info['filepath']);
			}
			else{
				throw new Exception("File not found");
			}
		}
		catch(Exception $e){
			$error=array(
				'error'=>$e->getMessage()
			);
			$this->set_response($error, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Download an exported file by name, e.g. the ZIP created by batch_export_zip.
	 *
	 * GET /api/datafiles/export_file/{sid}?filename=survey_CSV.zip
	 */
	function export_file_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user);

			$this->load->helper("download");
			$this->load->library('Export_storage');
			$filepath=$this->export_storage->find_file($sid,$this->input->get('filename'));

			if (!$filepath){
				throw new Exception("File not found. Exported files are kept for a short time; please export it again.");
			}

			force_download2($filepath);
		}
		catch(Exception $e){
			$this->set_response(array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			), REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Compute default ZIP filename for export zip: study_idno or idno + format rules.
	 * Rules: multiple formats -> {idno}.zip; single format -> {idno}_{FORMAT}.zip (CSV, DTA, SPSS, JSON, SAS);
	 * Stata only with stata_version in body -> {idno}_STATA{version}.zip.
	 *
	 * @param int $sid Project id
	 * @param array $files_to_add Array of ['full' => path, 'entry' => basename]
	 * @param array $body Request body (may contain stata_version)
	 * @return string Safe zip basename including .zip
	 */
	private function compute_export_zip_filename($sid, $files_to_add, $body)
	{
		$ext_to_format = array(
			'dta' => 'dta',
			'csv' => 'csv',
			'sav' => 'sav',
			'json' => 'json',
			'xpt' => 'xpt',
		);
		$format_to_label = array(
			'dta' => 'DTA',
			'csv' => 'CSV',
			'sav' => 'SPSS',
			'json' => 'JSON',
			'xpt' => 'SAS',
		);
		$formats = array();
		foreach ($files_to_add as $f) {
			$ext = strtolower(pathinfo($f['entry'], PATHINFO_EXTENSION));
			if (isset($ext_to_format[$ext])) {
				$formats[$ext_to_format[$ext]] = true;
			}
		}
		$formats = array_keys($formats);
		$format_count = count($formats);

		$idno = $this->Editor_model->get_project_primary_idno($sid);
		if ($idno === null || $idno === '') {
			$idno = 'batch_export_' . date('Ymd_His');
		} else {
			$idno = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $idno);
			if ($idno === '') {
				$idno = 'batch_export_' . date('Ymd_His');
			}
		}

		$stata_version = null;
		if (isset($body['stata_version']) && is_numeric($body['stata_version'])) {
			$v = (int) $body['stata_version'];
			if ($v >= 8 && $v <= 15) {
				$stata_version = $v;
			}
		}

		if ($format_count > 1) {
			return $idno . '.zip';
		}
		if ($format_count === 1) {
			$format = $formats[0];
			if ($format === 'dta' && $stata_version !== null) {
				return $idno . '_STATA' . $stata_version . '.zip';
			}
			return $idno . '_' . $format_to_label[$format] . '.zip';
		}
		return $idno . '.zip';
	}

	/**
	 * 
	 * Create a zip of exported files. Download it with export_file/{sid}?filename={zip_filename}.
	 * 
	 * POST /api/datafiles/batch_export_zip/{sid}
	 * Body: { "filenames": [ "survey1.csv", "survey1.dta", ... ], "zip_filename": "optional.zip", "stata_version": 14 }
	 * zip_filename: optional; if omitted, computed from project idno and formats (see compute_export_zip_filename).
	 * remove_files: optional, true to delete the individual files once they are in the zip
	 * stata_version: optional, 8-15; used when zip contains only Stata (.dta) files for naming {idno}_STATA{version}.zip
	 * 
	 */
	function batch_export_zip_post($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			$exists = $this->Editor_model->check_id_exists($sid);
			if (!$exists) {
				throw new Exception("Project not found");
			}
			$this->editor_acl->user_has_project_access($sid, $permission = 'edit', $this->api_user);
			$this->project_data_current_or_throw($sid);

			$body = $this->raw_json_input();
			if (!is_array($body)) {
				$body = array();
			}
			$filenames = isset($body['filenames']) ? $body['filenames'] : array();
			if (!is_array($filenames) || empty($filenames)) {
				throw new Exception("Missing or empty filenames array");
			}

			$this->load->library('Export_storage');
			$tmp_folder_real = $this->export_storage->get_write_folder($sid);

			// Set time limit to 5 minutes (300 seconds)
			set_time_limit(300);

			$files_to_add = array();
			foreach ($filenames as $name) {
				$base = basename($name);
				if ($base === '' || strpos($name, '..') !== false) {
					continue;
				}
				$full = $this->export_storage->find_file($sid, $base);
				if (!$full) {
					throw new Exception("Exported file not found: " . $base);
				}
				$files_to_add[] = array('full' => $full, 'entry' => $base);
			}
			if (empty($files_to_add)) {
				throw new Exception("No valid files to add to zip");
			}

			$zip_filename = isset($body['zip_filename']) && is_string($body['zip_filename']) && trim($body['zip_filename']) !== ''
				? trim($body['zip_filename'])
				: '';
			if ($zip_filename !== '') {
				$zip_filename = basename($zip_filename);
				if ($zip_filename === '' || strpos($body['zip_filename'], '..') !== false) {
					$zip_filename = '';
				}
				if ($zip_filename !== '' && strtolower(pathinfo($zip_filename, PATHINFO_EXTENSION)) !== 'zip') {
					$zip_filename = $zip_filename . '.zip';
				}
			}
			if ($zip_filename === '') {
				$zip_filename = $this->compute_export_zip_filename($sid, $files_to_add, $body);
			}
			$zip_path_full = $tmp_folder_real . DIRECTORY_SEPARATOR . $zip_filename;

			if (extension_loaded('zip')) {
				$zip = new ZipArchive();
				if ($zip->open($zip_path_full, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
					throw new Exception("Could not create zip file");
				}
				foreach ($files_to_add as $f) {
					$zip->addFile($f['full'], $f['entry']);
				}
				if (!$zip->close()) {
					throw new Exception("Could not create zip file");
				}
			} else {
				$zipFile = new \PhpZip\ZipFile();
				try {
					foreach ($files_to_add as $f) {
						$zipFile->addFile($f['full'], $f['entry']);
					}
					$zipFile->saveAsFile($zip_path_full)->close();
				} catch (\PhpZip\Exception\ZipException $e) {
					throw new Exception("Could not create zip file: " . $e->getMessage());
				} finally {
					$zipFile->close();
				}
			}

			if (!empty($body['remove_files'])) {
				foreach ($files_to_add as $f) {
					@unlink($f['full']);
				}
			}

			$output = array(
				'status' => 'success',
				'zip_filename' => $zip_filename
			);
			$this->set_response($output, REST_Controller::HTTP_OK);
		} catch (Exception $e) {
			$this->set_response(array(
				'status' => 'failed',
				'message' => $e->getMessage()
			), $this->project_write_error_code($e));
		}
	}

	/**
	 * 
	 * Get data file by name
	 * 
	 */
	function by_name_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='view', $this->api_user);
			$filename=$this->input->get("filename");

			if(!$filename){
				throw new Exception("Missing required parameter: filename");
			}
			
			$user_id=$this->get_api_user_id();
			$survey_datafiles=$this->Editor_datafile_model->data_file_by_name($sid,$filename);

			if (!$survey_datafiles){
				throw new Exception("Data file not found");
			}
			
			$response=array(
				'datafile'=>$survey_datafiles
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}



	/**
	 * 
	 * Get a new file id 
	 * 
	 */
	function generate_fid_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$this->editor_acl->user_has_project_access($sid,$permission='view',$this->api_user);
			
			$user_id=$this->get_api_user_id();
			$file_id=$this->Editor_datafile_model->data_file_generate_fileid($sid);

			$response=array(
				'file_id'=>$file_id
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}



	/**
	 * 
	 * Clean up temporary data files
	 * 
	 *  - removes original data files [keep only the csv version]
	 * 
	 */
	function cleanup_post($sid=null, $file_id=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$user_id=$this->get_api_user_id();

			$this->editor_acl->user_has_project_access($sid,$permission='edit', $this->api_user);
			$this->project_editable_or_throw($sid);
			$result=$this->Editor_datafile_model->cleanup($sid, $file_id);

			$response=array(
				'status'=>'success',
				'files_removed'=>$result
			);

			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, $this->project_write_error_code($e));
		}
	}

	/**
	 * Fill missing source_format / source_format_version from the on-disk source file via FastAPI.
	 * Does not persist — only enriches the API response for display.
	 *
	 * @param array $datafile
	 * @return array
	 */
	private function enrich_datafile_source_info($datafile)
	{
		if (!is_array($datafile) || empty($datafile['file_info']['original']['file_exists'])) {
			return $datafile;
		}

		$orig_path = isset($datafile['file_info']['original']['filepath'])
			? $datafile['file_info']['original']['filepath']
			: null;
		if (!$orig_path || !is_file($orig_path)) {
			return $datafile;
		}

		$ext = strtolower(pathinfo($orig_path, PATHINFO_EXTENSION));
		if (!in_array($ext, array('dta', 'sav'), true)) {
			return $datafile;
		}

		$needs_version = empty($datafile['source_format_version']);
		$needs_format = empty($datafile['source_format']);
		if (!$needs_version && !$needs_format) {
			return $datafile;
		}

		try {
			$this->load->library('DataUtils');
			$name_labels = $this->datautils->get_file_name_labels($orig_path, array(
				'include_file_info' => true,
				'columns_only' => true,
			));
			if (empty($name_labels['file_info']) || !is_array($name_labels['file_info'])) {
				return $datafile;
			}
			$patch = $this->Editor_datafile_model->source_fields_from_file_info($name_labels['file_info']);
			foreach ($patch as $key => $value) {
				if ($value === null || $value === '') {
					continue;
				}
				if (empty($datafile[$key])) {
					$datafile[$key] = $value;
				}
			}
		} catch (Exception $e) {
			log_message('debug', 'enrich_datafile_source_info: ' . $e->getMessage());
		}

		return $datafile;
	}

}
