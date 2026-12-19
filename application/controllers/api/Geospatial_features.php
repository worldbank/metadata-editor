<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

class Geospatial_features extends MY_REST_Controller
{
    private $api_user;
    private $user_id;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper("date");
        $this->load->model("Geospatial_features_model");
        $this->load->model("Geospatial_feature_chars_model");
        $this->load->model("Editor_model");
        $this->load->library("Form_validation");
        $this->load->library("Audit_log");
        $this->load->library("Editor_acl");
        $this->load->library("Geospatial_api_client");
        
        $this->is_authenticated_or_die();
        $this->api_user = $this->api_user();
        $this->user_id = $this->get_api_user_id();
    }

    function _auth_override_check()
    {
        if ($this->session->userdata('user_id')){
            return true;
        }
        parent::_auth_override_check();
    }

    /**
     * Get geospatial features for a specific project or single feature by ID
     */
    function index_get($sid = null, $id = null)
    {
        try{
            if($id){
                return $this->single_get($id);
            }

            if(!$sid){
                throw new Exception("Missing parameter: project ID (sid)");
            }

            $this->editor_acl->user_has_project_access($sid, 'view', $this->api_user);
            $result = $this->Geospatial_features_model->select_by_project($sid);
            foreach ($result as $i => $feature) {
                $result[$i]['source_file_exists'] = $this->Geospatial_features_model->source_file_exists($feature);
            }
            
            $response = array(
                'status' => 'success',
                'project_id' => $sid,
                'total' => count($result),
                'found' => count($result),
                'features' => $result
            );
                        
            $this->set_response($response, REST_Controller::HTTP_OK);
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Get single geospatial feature by ID
     */
    function single_get($id = null)
    {
        try{
            if(!$id){
                throw new Exception("Missing parameter: ID");
            }

            $result = $this->Geospatial_features_model->select_single($id);

            if(!$result){
                throw new Exception("FEATURE_NOT_FOUND");
            }

            $this->editor_acl->user_has_project_access($result['sid'], 'view', $this->api_user);
            array_walk($result, 'unix_date_to_gmt', array('created','changed'));
            
            $response = array(
                'status' => 'success',
                'feature' => $result
            );			
            $this->set_response($response, REST_Controller::HTTP_OK);
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Get geospatial feature by code
     */
    function code_get($code = null)
    {
        try{
            if(!$code){
                throw new Exception("Missing parameter: code");
            }

            $result = $this->Geospatial_features_model->select_by_code($code);

            if(!$result){
                throw new Exception("FEATURE_NOT_FOUND");
            }

            $this->editor_acl->user_has_project_access($result['sid'], 'view', $this->api_user);
            array_walk($result, 'unix_date_to_gmt', array('created','changed'));
            
            $response = array(
                'status' => 'success',
                'feature' => $result
            );			
            $this->set_response($response, REST_Controller::HTTP_OK);
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Create new geospatial feature
     */
    function index_post()
    {		
        try{			
            $options = $this->raw_json_input();
            
            if (!isset($options['sid'])) {
                throw new Exception("Missing parameter: project ID (sid)");
            }

            $this->editor_acl->user_has_project_access($options['sid'], 'edit', $this->api_user);
            
            // Validate and prepare new editable fields
            $this->validate_feature_fields($options);
            
            $options['created_by'] = $this->user_id;
            $options['changed_by'] = $this->user_id;
            
            $new_feature_id = $this->Geospatial_features_model->insert($options);

            $this->Editor_model->set_project_options($options['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature',
                $obj_id = $new_feature_id,
                $action = 'create', 
                $metadata = array(
                    'feature_name' => isset($options['name']) ? $options['name'] : '',
                    'feature_code' => isset($options['code']) ? $options['code'] : ''
                ),
                $this->user_id);

            $output = array(
                'status' => 'success',
                'feature_id' => $new_feature_id
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){			
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);			
        }
    }

    /**
     * Update geospatial feature
     */
    function update_post($id = null)
    {		
        try{
            if (!$id){
                throw new Exception("Missing parameter: ID");
            }

            $result = $this->Geospatial_features_model->select_single($id);

            if (!$result) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($result['sid'], 'edit', $this->api_user);
            
            $options = $this->raw_json_input();
            
            // Validate and prepare new editable fields
            $this->validate_feature_fields($options);
            
            $options['changed_by'] = $this->user_id;
            
            $this->Geospatial_features_model->update($id, $options);

            $this->Editor_model->set_project_options($options['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature',
                $obj_id = $id,
                $action = 'update', 
                $metadata = array(
                    'feature_name' => isset($options['name']) ? $options['name'] : '',
                    'feature_code' => isset($options['code']) ? $options['code'] : ''
                ),
                $this->user_id);

            $output = array(
                'status' => 'success',
                'message' => 'Feature updated successfully'
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Delete geospatial feature
     */
    function index_delete($id = null)
    {
        return $this->delete_post($id);
    }

    function delete_post($id = null)
    {		
        try{
            if (!$id){
                throw new Exception("Missing parameter: ID");
            }

            $result = $this->Geospatial_features_model->select_single($id);
            if (!$result) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($result['sid'], 'delete', $this->api_user);
            
            if (!empty($result['file_name'])) {
                $this->Geospatial_features_model->delete_associated_file_if_unused($result['sid'], $result['file_name'], $id);
            }
            
            $this->Geospatial_features_model->delete($id);

            $this->Editor_model->set_project_options($result['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature',
                $obj_id = $id,
                $action = 'delete', 
                $metadata = null,
                $this->user_id);

            $output = array(
                'status' => 'success',
                'message' => 'Feature deleted successfully'
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    
    /**
     * Get characteristics for a specific feature
     */
    function characteristics_get($feature_id = null)
    {
        try{
            if (!$feature_id){
                throw new Exception("Missing parameter: feature ID");
            }

            $feature = $this->Geospatial_features_model->select_single($feature_id);

            if (!$feature) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($feature['sid'], 'view', $this->api_user);
            $result = $this->Geospatial_feature_chars_model->select_by_feature_id($feature_id);

            if ($result){
                array_walk($result, 'unix_date_to_gmt', array('created','changed'));
            }

            $response = array(
                'status' => 'success',
                'feature_id' => $feature_id,
                'found' => count($result),
                'characteristics' => $result
            );
                        
            $this->set_response($response, REST_Controller::HTTP_OK);
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }	
    }

    /**
     * Add characteristic to a feature
     */
    function add_characteristic_post($feature_id = null)
    {		
        try{
            if (!$feature_id){
                throw new Exception("Missing parameter: feature ID");
            }

            $feature = $this->Geospatial_features_model->select_single($feature_id);
            if (!$feature) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($feature['sid'], 'edit', $this->api_user);

            $options = $this->raw_json_input();
            $options['feature_id'] = $feature_id;
            $options['created_by'] = $this->user_id;
            $options['changed_by'] = $this->user_id;
            
            $new_char_id = $this->Geospatial_feature_chars_model->insert($options);

            $this->Editor_model->set_project_options($feature['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature_characteristic',
                $obj_id = $new_char_id,
                $action = 'create', 
                $metadata = array(
                    'feature_id' => $feature_id,
                    'characteristic_name' => isset($options['name']) ? $options['name'] : ''
                ),
                $this->user_id);

            $output = array(
                'status' => 'success',
                'characteristic_id' => $new_char_id
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){			
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);			
        }
    }

    /**
     * Update characteristic
     */
    function update_characteristic_post($char_id = null)
    {		
        try{
            if (!$char_id){
                throw new Exception("Missing parameter: characteristic ID");
            }

            $characteristic = $this->Geospatial_feature_chars_model->select_single($char_id);
            if (!$characteristic) {
                throw new Exception("Characteristic not found");
            }

            $feature = $this->Geospatial_features_model->select_single($characteristic['feature_id']);
            if (!$feature) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($feature['sid'], 'edit', $this->api_user);
            
            $options = $this->raw_json_input();			
            $options['changed_by'] = $this->user_id;
            
            $this->Geospatial_feature_chars_model->update($char_id, $options);

            $this->Editor_model->set_project_options($feature['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature_characteristic',
                $obj_id = $char_id,
                $action = 'update', 
                $metadata = array(
                    'characteristic_name' => isset($options['name']) ? $options['name'] : ''
                ),
                $this->user_id);

            $output = array(
                'status' => 'success',
                'message' => 'Characteristic updated successfully'
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Delete characteristic
     */
    function delete_characteristic_post($char_id = null)
    {		
        try{
            if (!$char_id){
                throw new Exception("Missing parameter: characteristic ID");
            }

            $characteristic = $this->Geospatial_feature_chars_model->select_single($char_id);
            if (!$characteristic) {
                throw new Exception("Characteristic not found");
            }

            $feature = $this->Geospatial_features_model->select_single($characteristic['feature_id']);
            if (!$feature) {
                throw new Exception("Feature not found");
            }

            $this->editor_acl->user_has_project_access($feature['sid'], 'delete', $this->api_user);
            $this->Geospatial_feature_chars_model->delete($char_id);

            $this->Editor_model->set_project_options($feature['sid'],$options=array(
                'changed_by'=>$this->user_id,
                'changed'=>date("U")
            ));

            $this->audit_log->log_event(
                $obj_type = 'geospatial_feature_characteristic',
                $obj_id = $char_id,
                $action = 'delete', 
                $metadata = null,
                $this->user_id);

            $output = array(
                'status' => 'success',
                'message' => 'Characteristic deleted successfully'
            );

            $this->set_response($output, REST_Controller::HTTP_OK);			
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }
    }


    /**
     * Extract layers information from a geospatial file using FastAPI
     */
    function extract_layers_post()
    {
        try{
            $options = $this->raw_json_input();
            $file_path = isset($options['file_path']) ? $options['file_path'] : null;
            
            if (!$file_path) {
                throw new Exception("Missing parameter: file_path");
            }

            if (!file_exists($file_path)) {
                throw new Exception("File not found: {$file_path}");
            }

            $absolute_path = realpath($file_path);
            if (!$absolute_path) {
                throw new Exception("Could not resolve file path: {$file_path}");
            }

            $api_client = $this->geospatial_api_client;

            $result = $api_client->get_file_layers($absolute_path);
            $this->set_response($result, REST_Controller::HTTP_OK);
        }
        catch(Exception $e){
            $error_output = array(
                'status' => 'failed',
                'message' => $e->getMessage()
            );
            $this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
        }	
    }

	/**
	 * Get job status from FastAPI
	 */
	function job_status_get()
	{
		try{
			$job_id = $this->get('job_id');
			
			if (!$job_id) {
				throw new Exception("Missing parameter: job_id");
			}

			$api_client = $this->geospatial_api_client;

			$result = $api_client->get_job_status($job_id);

			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}	
	}

	/**
	 * Get metadata for specific layers using metadata-queue endpoint
	 */
	function metadata_queue_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$options = $this->raw_json_input();
			$file_path = isset($options['file_path']) ? $options['file_path'] : null;
			$layer_name = isset($options['layer_name']) ? $options['layer_name'] : null;

			if (!$file_path) {
				throw new Exception("Missing parameter: file_path");
			}
			
			if (!$layer_name && $layer_name !== 0 && $layer_name !== '0') {
				throw new Exception("Missing parameter: layer_name");
			}

			// Determine if this is a raster file based on extension
			$this->load->library('Geospatial_processor');
			$is_raster = $this->geospatial_processor->is_raster_file($file_path);

			// Convert layer_name to integer for raster files if it's numeric
			if ($is_raster && is_numeric($layer_name)) {
				$layer_name = (int)$layer_name;
			}

			$api_client = $this->geospatial_api_client;

			$result = $api_client->start_metadata_job($file_path, $layer_name);
			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}	
	}

	/**
	 * 
     * Start geospatial layer analysis jobs
     * 
     * 
     * 
	 */
	function geospatial_analyze_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$options = $this->raw_json_input();
			$file_paths = isset($options['file_paths']) ? $options['file_paths'] : null;
			
			if (!$file_paths || !is_array($file_paths)) {
				throw new Exception("Missing parameter: file_paths array");
			}

			if (empty($file_paths)) {
				throw new Exception("No files provided for analysis");
			}

			$api_client = $this->geospatial_api_client;
			$this->load->library('Geospatial_processor');
			$processor = $this->geospatial_processor;

			// Start analysis jobs for each file
			$job_results = array();
			$skipped_files = array();
			
			foreach ($file_paths as $file_path) {
				// Check if file is a primary geospatial format that can be processed
				if (!$processor->is_primary_geospatial_file($file_path)) {
					// Skip non-primary geospatial files (e.g., .txt, .xml, .prj, etc.)
					$skipped_files[] = array(
						'file_path' => $file_path,
						'file_name' => basename($file_path),
						'extension' => strtolower(pathinfo($file_path, PATHINFO_EXTENSION)),
						'reason' => 'Not a primary geospatial file format (may be a supporting file)'
					);
					log_message('info', 'Skipping non-primary geospatial file: ' . basename($file_path));
					continue;
				}
				
				try {
					$job_result = $api_client->start_layer_analysis_job($file_path);
					$job_results[] = array(
						'file_path' => $file_path,
						'job_id' => $job_result['job_id'],
						'status' => $job_result['status'],
						'message' => $job_result['message']
					);
				} catch (Exception $e) {
					$job_results[] = array(
						'file_path' => $file_path,
						'job_id' => null,
						'status' => 'error',
						'message' => $e->getMessage()
					);
				}
			}
			
			$output = array(
				'status' => 'success',
				'jobs' => $job_results,
				'skipped_files' => $skipped_files,
				'message' => 'Layer analysis jobs started'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);			
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * 
     * Check job status and create database feature entries when job is completed
     * 
     * The uploaded file is deleted once it is no longer needed. Files with several layers are kept until
     * cleanup_files is called; keep_file=1 does the same for any file.
     * 
     * 
	 */
	function metadata_import_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$job_id = $this->input->get('job_id');
			if (!$job_id) {
				throw new Exception("Missing parameter: job_id");
			}

			$api_client = $this->geospatial_api_client;
			$job_status = $api_client->get_job_status($job_id);
			
			if (!$job_status['success']) {
				throw new Exception("Failed to get job status: " . ($job_status['message'] ?? 'Unknown error'));
			}

			$status_data = $job_status['data'];
			
			if ($status_data['status'] !== 'done') {
				// Job not completed yet
				$output = array(
					'status' => 'processing',
					'job_status' => $status_data['status'],
					'message' => 'Job is still processing'
				);
				$this->set_response($output, REST_Controller::HTTP_OK);
				return;
			}

			// Job is completed, create feature from job data
			$job_data = $status_data['data'];
			$data = array(null, $job_data); // Model expects data[1] to contain the metadata
			$info = $status_data['info'];
			
			// import feature metadata
			$delete_file = $this->input->get('keep_file') === '1' ? false : null;
			$result = $this->Geospatial_features_model->import_feature_metadata($sid, $data, $info, $user_id, $delete_file);

			$output = array(
				'status' => 'success',
				'message' => 'Feature created successfully',
				'feature_id' => $result['feature_id'],
				'characteristics_created' => $result['characteristics_created'],
				'feature_data' => $result['feature_data'],
				'job_id' => $job_id,
				'job_data' => $job_data
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Delete uploaded geospatial files after all their layers were imported
	 * POST /api/geospatial_features/cleanup_files/{project_id}  { "files": ["name.gpkg"] }
	 */
	function cleanup_files_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			if(!$this->Editor_model->check_id_exists($sid)){
				throw new Exception("Project not found");
			}
			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user());

			$options = (array)$this->raw_json_input();
			if (empty($options['files']) || !is_array($options['files'])) {
				throw new Exception("Missing parameter: files array");
			}

			$this->load->library('Geospatial_processor');
			foreach ($options['files'] as $file_name) {
				// Only source files; the folder may hold other project files
				if (is_string($file_name) && $this->geospatial_processor->is_primary_geospatial_file($file_name)) {
					$this->Geospatial_features_model->delete_source_file($sid, $file_name);
				}
			}

			$this->set_response(array('status' => 'success'), REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$this->set_response(array('status' => 'failed', 'message' => $e->getMessage()), REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Import metadata that was extracted outside the editor, for files too large to upload
	 * POST /api/geospatial_features/import_metadata_file/{project_id}
	 *
	 * Accepts the JSON document written by geometadatatools, as the request body or as an uploaded "file".
	 */
	function import_metadata_file_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			if(!$this->Editor_model->check_id_exists($sid, $type='geospatial')){
				throw new Exception("Geospatial project not found");
			}
			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user());

			if (isset($_FILES['file'])) {
				if ($_FILES['file']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['file']['tmp_name'])) {
					throw new Exception("Failed to upload file");
				}
				// Only read, never stored
				$document = json_decode(file_get_contents($_FILES['file']['tmp_name']), true);
				if (!is_array($document)) {
					throw new Exception("Invalid JSON file");
				}
			} else {
				$document = $this->raw_json_input();
			}

			$user_id = $this->get_api_user_id();
			$layers = $this->Geospatial_features_model->import_metadata_document($sid, $document, $user_id);
			$counts = array_count_values(array_column($layers, 'status'));

			if (($counts['failed'] ?? 0) < count($layers)) {
				$this->Editor_model->set_project_options($sid, array(
					'changed_by' => $user_id,
					'changed' => date("U")
				));
				$this->audit_log->log_event('geospatial_feature', $sid, 'import_metadata_file', $counts, $user_id);
			}

			$this->set_response(array(
				'status' => 'success',
				'file_name' => $document['file_info']['file_name'],
				'created' => $counts['created'] ?? 0,
				'updated' => $counts['updated'] ?? 0,
				'failed' => $counts['failed'] ?? 0,
				'layers' => $layers
			), REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$this->set_response(array('status' => 'failed', 'message' => $e->getMessage()), REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Export the metadata of features, in the format that import_metadata_file accepts
	 * GET /api/geospatial_features/export_metadata/{project_id}?feature_ids=1,2
	 *
	 * Without feature_ids, all features of the project are exported.
	 * One JSON document per source file: a .json file, or a zip if the features are from several source files.
	 */
	function export_metadata_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			if(!$this->Editor_model->check_id_exists($sid, $type='geospatial')){
				throw new Exception("Geospatial project not found");
			}
			$this->editor_acl->user_has_project_access($sid,$permission='view',$this->api_user());

			$this->load->library('Geospatial_metadata_exporter');
			$feature_ids = $this->input->get('feature_ids');
			$feature_ids = $feature_ids ? array_map('intval', explode(',', $feature_ids)) : null;
			$files = $this->geospatial_metadata_exporter->export_files($sid, $feature_ids);

			if (count($files) === 1) {
				$file_name = key($files);
				$content = current($files);
				$content_type = 'application/json; charset=utf-8';
			} else {
				$zip = new \PhpZip\ZipFile();
				foreach ($files as $name => $json) {
					$zip->addFromString($name, $json);
				}
				$file_name = 'geospatial_features_' . (int) $sid . '.zip';
				$content = $zip->outputAsString();
				$zip->close();
				$content_type = 'application/zip';
			}
		}
		catch(Exception $e){
			$this->set_response(array('status' => 'failed', 'message' => $e->getMessage()), REST_Controller::HTTP_BAD_REQUEST);
			return;
		}

		$ascii_name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $file_name);
		header('Content-Type: ' . $content_type);
		header('Content-Disposition: attachment; filename="' . $ascii_name . '"; filename*=UTF-8\'\'' . rawurlencode($file_name));
		header('Content-Length: ' . strlen($content));
		header('X-Content-Type-Options: nosniff');
		echo $content;
		exit;
	}

	/**
	 * Start metadata refresh job for an existing geospatial feature
	 */
	function metadata_refresh_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$options = $this->raw_json_input();
			
			if (!isset($options['feature_id'])) {
				throw new Exception("Missing parameter: feature_id");
			}

			// Get feature details
			$feature = $this->Geospatial_features_model->select_single($options['feature_id']);
			if (!$feature) {
				throw new Exception("Geospatial feature not found");
			}

			if ((int) $feature['sid'] !== (int) $sid) {
				throw new Exception("Geospatial feature not found");
			}

			$this->editor_acl->user_has_project_access($feature['sid'], 'edit', $user);

			// Check if feature has a file
			if (!$feature['file_name']) {
				throw new Exception("Feature has no associated file");
			}

			// Get the full file path
			$project_dir = $this->Editor_model->get_project_folder($feature['sid']);
			$file_path = $project_dir . '/geospatial/' . $feature['file_name'];
			
			// Verify file exists
			if (!file_exists($file_path)) {
				throw new Exception("Geospatial file not found: " . $feature['file_name']);
			}

			// Determine if this is a raster file
			$this->load->library('Geospatial_processor');
			$is_raster = $this->geospatial_processor->is_raster_file($feature['file_name']);

			// Get layer name or band index
			if ($is_raster) {
				// For raster files, use band index (integer)
				// If layer_name is numeric, use it; otherwise default to band 1
				if (!empty($feature['layer_name']) && is_numeric($feature['layer_name'])) {
					$layer_name_or_band = (int)$feature['layer_name'];
				} else {
					$layer_name_or_band = 1; // Default to first band
				}
			} else {
				// For vector files, use layer name (string)
				$layer_name_or_band = $feature['layer_name'] ?: basename($feature['file_name'], '.' . pathinfo($feature['file_name'], PATHINFO_EXTENSION));
			}

			// Start metadata extraction job
			$api_client = $this->geospatial_api_client;
			$result = $api_client->start_metadata_job($file_path, $layer_name_or_band);

			if (!empty($result['job_id'])) {
				$this->store_metadata_refresh_job(
					$result['job_id'],
					$sid,
					(int) $options['feature_id'],
					$user_id
				);
			}

			// Store feature_id with job for later retrieval
			$output = array(
				'status' => 'success',
				'job_id' => $result['job_id'],
				'feature_id' => $options['feature_id'],
				'message' => 'Metadata refresh job started'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Poll metadata refresh job status (read-only; does not update the feature).
	 */
	function metadata_refresh_status_get($sid=null)
	{
		$this->metadata_refresh_status_response($sid, false);
	}

	/**
	 * Poll metadata refresh job and apply results to the feature when the job is done.
	 */
	function metadata_refresh_status_post($sid=null)
	{
		$this->metadata_refresh_status_response($sid, true);
	}

	/**
	 * @param bool $apply_when_done When true (POST), apply job output to the feature once status is done.
	 */
	private function metadata_refresh_status_response($sid, $apply_when_done)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			if ($apply_when_done) {
				$input = $this->raw_json_input();
				if (!is_array($input)) {
					$input = array();
				}
				$job_id = isset($input['job_id']) ? $input['job_id'] : null;
				$feature_id = isset($input['feature_id']) ? $input['feature_id'] : null;
			} else {
				$job_id = $this->input->get('job_id');
				$feature_id = $this->input->get('feature_id');
			}

			if (!$job_id) {
				throw new Exception("Missing parameter: job_id");
			}

			if (!$feature_id) {
				throw new Exception("Missing parameter: feature_id");
			}

			$feature = $this->Geospatial_features_model->select_single($feature_id);
			if (!$feature) {
				throw new Exception("Geospatial feature not found");
			}

			if ((int) $feature['sid'] !== (int) $sid) {
				throw new Exception("Geospatial feature not found");
			}

			$api_client = $this->geospatial_api_client;
			$job_status = $api_client->get_job_status($job_id);
			
			if (!$job_status['success']) {
				throw new Exception("Failed to get job status: " . ($job_status['message'] ?? 'Unknown error'));
			}

			$status_data = $job_status['data'];
			
			if ($status_data['status'] !== 'done') {
				$output = array(
					'status' => 'processing',
					'job_status' => $status_data['status'],
					'message' => 'Job is still processing'
				);
				$this->set_response($output, REST_Controller::HTTP_OK);
				return;
			}

			if (!$apply_when_done) {
				$output = array(
					'status' => 'ready',
					'job_status' => 'done',
					'message' => 'Job completed; submit POST to apply metadata to the feature'
				);
				$this->set_response($output, REST_Controller::HTTP_OK);
				return;
			}

			$this->assert_metadata_refresh_job($job_id, $sid, (int) $feature_id, $user_id);

			$output = $this->apply_metadata_refresh_from_job(
				$sid,
				(int) $feature_id,
				$job_id,
				$user_id,
				$status_data
			);

			$this->clear_metadata_refresh_job($job_id);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}


	/**
	 * Start CSV generation job for a geospatial feature
	 */
	function csv_generate_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$options = $this->raw_json_input();
			
			if (!isset($options['feature_id'])) {
				throw new Exception("Missing parameter: feature_id");
			}
			
		// Get feature details
		$feature = $this->Geospatial_features_model->select_single($options['feature_id']);
		if (!$feature) {
			throw new Exception("Geospatial feature not found");
		}

		if ((int) $feature['sid'] !== (int) $sid) {
			throw new Exception("Geospatial feature not found");
		}

		$this->editor_acl->user_has_project_access($feature['sid'], 'edit', $user);

		// Check if file is a raster format - CSV generation not supported for rasters
		$file_extension = strtolower(pathinfo($feature['file_name'], PATHINFO_EXTENSION));
		$this->load->library('Geospatial_processor');

		if ($this->geospatial_processor->is_raster_file($feature['file_name'])) {
			throw new Exception("CSV generation is not supported for raster files (." . $file_extension . "). This feature is only available for vector data formats.");
		}

		$api_client = $this->geospatial_api_client;

			$feature_sid = (int) $feature['sid'];
			$project_dir = $this->Editor_model->get_project_folder($feature_sid);
			$file_path = $project_dir . '/geospatial/' . basename($feature['file_name']);
			
			// Verify file exists and get absolute path
			$absolute_file_path = realpath($file_path);
			if (!$absolute_file_path) {
				throw new Exception("Could not resolve input file path: {$file_path}");
			}
			
			$output_csv_path = $this->Geospatial_features_model->resolve_geospatial_data_file_path(
				$feature_sid,
				$feature['data_file'],
				false
			);
			
			// Start CSV generation job
			$csv_result = $api_client->start_csv_job($absolute_file_path, $feature['layer_name'], $output_csv_path);
				
			if (!$csv_result['success']) {
				throw new Exception("Failed to start CSV generation: " . ($csv_result['message'] ?? 'Unknown error'));
			}

			$output = array(
				'status' => 'success',
				'job_id' => $csv_result['job_id'],
				'message' => 'CSV generation job started successfully'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$this->set_response($e->getMessage(), REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Check CSV generation job status and download CSV when completed
	 */
	function csv_download_get($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);
			$user_id=$this->get_api_user_id();
			$user=$this->api_user();

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$user);

			$job_id = $this->input->get('job_id');
			if (!$job_id) {
				throw new Exception("Missing parameter: job_id");
			}

			$api_client = $this->geospatial_api_client;
			$job_status = $api_client->get_job_status($job_id);
			
			if (!$job_status['success']) {
				throw new Exception("Failed to get job status: " . ($job_status['message'] ?? 'Unknown error'));
			}

			$status_data = $job_status['data'];
			
			if ($status_data['status'] !== 'done') {
				// Job not completed yet
				$output = array(
					'status' => 'processing',
					'job_status' => $status_data['status'],
					'message' => 'CSV generation is still in progress'
				);
				$this->set_response($output, REST_Controller::HTTP_OK);
				return;
			}

			// Job is completed, CSV file should already be saved by FastAPI
			$this->Editor_model->storage_changed($sid);
			$info = $status_data['info'];
			$layer_name = $info['layer_name_or_band_index'] ?? 'layer';
			
			// Get the feature to get the data_file path
			$feature_id = $this->input->get('feature_id');
			if (!$feature_id) {
				throw new Exception("Missing parameter: feature_id");
			}
			
			$feature = $this->Geospatial_features_model->select_single($feature_id);
			if (!$feature) {
				throw new Exception("Geospatial feature not found");
			}

			if ((int) $feature['sid'] !== (int) $sid) {
				throw new Exception("Geospatial feature not found");
			}
			
			$csv_file_path = $this->Geospatial_features_model->resolve_geospatial_data_file_path(
				$feature['sid'],
				$feature['data_file'],
				true
			);

			$output = array(
				'status' => 'success',
				'csv_file' => basename($feature['data_file']),
				'file_path' => $csv_file_path,
				'message' => 'CSV file generated successfully'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Update a geospatial feature
	 */
	function geospatial_features_put($id)
	{
		try{
			$feature = $this->Geospatial_features_model->select_single($id);
			if (!$feature) {
				throw new Exception("Geospatial feature not found");
			}

			$this->editor_acl->user_has_project_access($feature['sid'], $permission='edit', $this->api_user);

			$update_data = $this->raw_json_input();			
			$result = $this->Geospatial_features_model->update($id, $update_data);
			
			if ($result) {
				$output = array(
					'status' => 'success',
					'message' => 'Geospatial feature updated successfully',
					'feature_id' => $id
				);
			} else {
				throw new Exception("Failed to update geospatial feature");
			}

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Get characteristics for a specific feature
	 */
	function chars_get($feature_id)
	{
		try{
			$feature = $this->Geospatial_features_model->select_single($feature_id);
			
			if (!$feature) {
				throw new Exception("Feature not found");
			}

			$this->editor_acl->user_has_project_access($feature['sid'], $permission='view', $this->api_user);

			$characteristics = $this->Geospatial_feature_chars_model->select_by_feature_id($feature_id);

			$output = array(
				'status' => 'success',
				'characteristics' => $characteristics,
				'total' => count($characteristics)
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Update a characteristic
	 */
	function chars_put($id)
	{
		try{
			$characteristic = $this->Geospatial_feature_chars_model->select_single($id);
			
			if (!$characteristic) {
				throw new Exception("Characteristic not found");
			}

			$feature = $this->Geospatial_features_model->select_single($characteristic['feature_id']);
			
			if (!$feature) {
				throw new Exception("Feature not found");
			}

			$this->editor_acl->user_has_project_access($feature['sid'], $permission='edit', $this->api_user);

			$input_data = $this->raw_json_input();			
			$this->Geospatial_feature_chars_model->update($id, $input_data);

			$output = array(
				'status' => 'success',
				'message' => 'Characteristic updated successfully'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}
	
	/**
	 * Update characteristic metadata
	 * POST /api/geospatial-features/chars/{id}/metadata
	 */
	function chars_metadata_post($id)
	{
		try{
			$characteristic = $this->Geospatial_feature_chars_model->select_single($id);
			
			if (!$characteristic) {
				throw new Exception("Characteristic not found");
			}

			$feature = $this->Geospatial_features_model->select_single($characteristic['feature_id']);
			
			if (!$feature) {
				throw new Exception("Feature not found");
			}

			$this->editor_acl->user_has_project_access($feature['sid'], $permission='edit', $this->api_user);

			$input_data = $this->raw_json_input();
			
			// Prepare update data
			$update_data = array();
			
			// Update direct fields if provided
			if (isset($input_data['memberName'])) {
				$update_data['name'] = $input_data['memberName'];
			}
			
			if (isset($input_data['valueType'])) {
				$update_data['data_type'] = $input_data['valueType'];
			}
			
			if (isset($input_data['definition'])) {
				// Store definition in metadata
				if (!isset($input_data['metadata'])) {
					$input_data['metadata'] = array();
				}
				$input_data['metadata']['definition'] = $input_data['definition'];
			}
			
			// Build complete metadata object (replace entire metadata)
			$metadata = isset($input_data['metadata']) ? $input_data['metadata'] : array();
			
			// Add carrierOfCharacteristics fields to metadata
			if (isset($input_data['code'])) {
				$metadata['code'] = $input_data['code'];
			}
			
			if (isset($input_data['valueMeasurementUnit'])) {
				$metadata['valueMeasurementUnit'] = $input_data['valueMeasurementUnit'];
			}
			
			if (isset($input_data['listedValue'])) {
				$metadata['listedValue'] = $input_data['listedValue'];
			}
			
			// Preserve existing metadata fields that aren't being updated
			$current_metadata = $characteristic['metadata'] ? $characteristic['metadata'] : array();
			
			// Preserve frequencies and summary_statistics if they exist
			if (isset($current_metadata['frequencies'])) {
				$metadata['frequencies'] = $current_metadata['frequencies'];
			}
			if (isset($current_metadata['summary_statistics'])) {
				$metadata['summary_statistics'] = $current_metadata['summary_statistics'];
			}
			if (isset($current_metadata['valid'])) {
				$metadata['valid'] = $current_metadata['valid'];
			}
			if (isset($current_metadata['data_dictionary'])) {
				$metadata['data_dictionary'] = $current_metadata['data_dictionary'];
			}
			
			// Store metadata
			$update_data['metadata'] = $metadata;
			
			// Update the characteristic
			$this->Geospatial_feature_chars_model->update($id, $update_data);

			$output = array(
				'status' => 'success',
				'message' => 'Characteristic metadata updated successfully'
			);

			$this->set_response($output, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}
	
	/**
	 * 
     * Read CSV data for a geospatial feature
	 * 
	 */
	public function read_csv_get($sid=null, $feature_id=null) 
    {
		$sid = $this->get_sid($sid);
		
		if (!$feature_id) {
			$this->response(['status' => 'failed', 'message' => 'Feature ID is required'], 400);
			return;
		}
		
		// Get query parameters
		$offset = $this->input->get('offset') ? (int)$this->input->get('offset') : 0;
		$limit = $this->input->get('limit') ? (int)$this->input->get('limit') : 50;
		
		try {
			$feature = $this->Geospatial_features_model->select_single($feature_id);
			if (!$feature) {
				throw new Exception('Feature not found');
			}

			if ((int) $feature['sid'] !== (int) $sid) {
				throw new Exception('Feature not found');
			}

			$this->editor_acl->user_has_project_access($sid, 'view', $this->api_user);

			$csv_data = $this->Geospatial_features_model->read_feature_csv($feature_id, $offset, $limit);
			
			$this->response([
				'status' => 'success',
				'headers' => $csv_data['headers'],
				'records' => $csv_data['records'],
				'total' => $csv_data['total'],
				'file_size' => $csv_data['file_size'],
				'file_size_mb' => $csv_data['file_size_mb'],
				'skip_row_counting' => $csv_data['skip_row_counting'],
				'offset' => $offset,
				'limit' => $limit
			], 200);
			
		} catch (Exception $e) {
			$this->response(['status' => 'failed', 'message' => $e->getMessage()], 500);
		}
	}

	/**
	 * Upload geospatial files
	 * POST /api/geospatial_features/upload/{project_id}
	 */
	function upload_post($sid=null)
	{		
		try{
			$sid=$this->get_sid($sid);
			$exists=$this->Editor_model->check_id_exists($sid);

			if(!$exists){
				throw new Exception("Project not found");
			}

			$this->editor_acl->user_has_project_access($sid,$permission='edit',$this->api_user);

			$this->load->model('Editor_resource_model');
			$this->load->library('Geospatial_processor');
			$processor = $this->geospatial_processor;

			// Get keep_files preference (default: false/delete)
			$keep_files = $this->input->post('keep_files') === '1' || $this->input->post('keep_files') === true;

			// upload geospatial files
			$result=$this->Editor_resource_model->upload_file($sid,'data',$file_field_name='file', $remove_spaces=false);
			$uploaded_file_name=$result['file_name'];
			$uploaded_path=$result['full_path'];
			
			$project_folder = $this->Editor_model->get_project_folder($sid);
			$geospatial_folder = $project_folder . '/geospatial';
			
			if (!file_exists($geospatial_folder)) {
				@mkdir($geospatial_folder, 0777, true);
			}

			// prepare file info for processing
			$uploaded_files = array(
				array(
					'name' => $uploaded_file_name,
					'path' => $uploaded_path
				)
			);

			// Process uploaded files (validate ZIP, extract if needed)
			try {
				$processing_result = $processor->process_uploaded_files($uploaded_files, $project_folder, $keep_files);

				if (!$processing_result['success']) {
					throw new Exception("File processing failed: " . implode(', ', $processing_result['errors']));
				}
			} catch (Exception $e) {
				log_message('error', 'Geospatial processing error: ' . $e->getMessage());
				throw new Exception("File processing error: " . $e->getMessage());
			}

			$output = array(
				'status' => 'success',
				'uploaded_file_name' => $uploaded_file_name,
				'processed_files' => $processing_result['processed_files'],
				'extracted_files' => $processing_result['extracted_files'],
				'skipped_files' => $processing_result['skipped_files'],
				'keep_files' => $keep_files,  // Include preference in response
				'message' => 'Files processed successfully'
			);

			$file_info = array();
			$all_files_for_analysis = array();
			
			foreach ($processing_result['processed_files'] as $file) {
				// Convert to absolute path for API calls
				$absolute_path = realpath($file['path']);
				if (!$absolute_path) {
					log_message('info', 'Could not resolve absolute path for: ' . $file['path']);
					$absolute_path = $file['path']; // Fallback to original path
				}
				
				$file_info[] = array(
					'name' => $file['original_name'],
					'path' => $absolute_path,
					'type' => 'direct'
				);
				$all_files_for_analysis[] = $absolute_path;
			}
			
			// add extracted files
			foreach ($processing_result['extracted_files'] as $file) {
				// Convert to absolute path for API calls
				$absolute_path = realpath($file['path']);
				if (!$absolute_path) {
					log_message('info', 'Could not resolve absolute path for: ' . $file['path']);
					$absolute_path = $file['path']; // Fallback to original path
				}
				
				$file_info[] = array(
					'name' => $file['extracted_file'],
					'path' => $absolute_path,
					'type' => 'extracted',
					'original_zip' => $file['original_zip']
				);
				$all_files_for_analysis[] = $absolute_path;
			}
			
			$output['files'] = $file_info;			
			$this->set_response($output, REST_Controller::HTTP_OK);			
		}
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Check geospatial layer analysis status
	 * POST /api/geospatial_features/analysis_status/{project_id}
	 */
	function analysis_status_post($sid=null)
	{
		try{
			$sid=$this->get_sid($sid);
			if(!$sid){
				throw new Exception("Missing parameter: project ID (sid)");
			}

			$options = $this->raw_json_input();
			$job_id = isset($options['job_id']) ? $options['job_id'] : null;
			
			if (!$job_id) {
				throw new Exception("Missing parameter: job_id");
			}

			$this->editor_acl->user_has_project_access($sid, 'view', $this->api_user);
			
			$api_client = $this->geospatial_api_client;
			$result = $api_client->get_analysis_status($job_id);
			
			$this->set_response($result, REST_Controller::HTTP_OK);
		}
		catch(Exception $e){
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}	
	}

	/**
	 * Calculate global bounding box from all features in a project
	 * GET /api/geospatial-features/{project_id}/global-bounds
	 */
	function global_bounds_get($sid = null)
	{
		try {
			$sid = $this->get_sid($sid);
			
			if (!$sid) {
				throw new Exception("Missing parameter: project ID (sid)");
			}
			
			$this->editor_acl->user_has_project_access($sid, 'view', $this->api_user);
			
			$globalBounds = $this->Geospatial_features_model->calculate_global_bounding_box($sid);
			
			if ($globalBounds === null) {
				$response = array(
					'status' => 'success',
					'project_id' => $sid,
					'global_bounds' => null,
					'message' => 'No valid bounding boxes found in project features'
				);
			} else {
				$response = array(
					'status' => 'success',
					'project_id' => $sid,
					'global_bounds' => $globalBounds
				);
			}
			
			$this->set_response($response, REST_Controller::HTTP_OK);
		}
		catch(Exception $e) {
			$error_output = array(
				'status' => 'failed',
				'message' => $e->getMessage()
			);
			$this->set_response($error_output, REST_Controller::HTTP_BAD_REQUEST);
		}
	}

	/**
	 * Validate and prepare feature fields for insert/update operations
	 * 
	 * @param array &$options Feature data (passed by reference)
	 */
	private function validate_feature_fields(&$options)
	{
		// Validate name field (required)
		if (isset($options['name'])) {
			$options['name'] = trim($options['name']);
			if (empty($options['name'])) {
				throw new Exception("Feature name (Type Name) is required and cannot be empty");
			}
			if (strlen($options['name']) > 255) {
				throw new Exception("Feature name is too long (maximum 255 characters)");
			}
		}
		
		// Validate and sanitize definition field (required)
		if (isset($options['definition'])) {
			$options['definition'] = trim($options['definition']);
			if (empty($options['definition'])) {
				throw new Exception("Definition is required and cannot be empty");
			}
			if (strlen($options['definition']) > 65535) { // TEXT field limit
				throw new Exception("Definition field is too long (maximum 65,535 characters)");
			}
		}
		
		// Validate and convert is_abstract field (required)
		if (isset($options['is_abstract'])) {
			if (is_bool($options['is_abstract'])) {
				$options['is_abstract'] = $options['is_abstract'] ? 1 : 0;
			} else {
				$options['is_abstract'] = (int)$options['is_abstract'];
			}
		} else {
			throw new Exception("Is Abstract field is required");
		}
		
		// Validate and prepare aliases field
		if (isset($options['aliases'])) {
			if (is_array($options['aliases'])) {
				// Validate each alias
				foreach ($options['aliases'] as $alias) {
					if (!is_string($alias) || empty(trim($alias))) {
						throw new Exception("All aliases must be non-empty strings");
					}
				}
				// Convert to JSON for database storage
				$options['aliases'] = json_encode($options['aliases']);
			} elseif (is_string($options['aliases'])) {
				// If it's already a JSON string, validate it
				$decoded = json_decode($options['aliases'], true);
				if (json_last_error() !== JSON_ERROR_NONE) {
					throw new Exception("Invalid JSON format for aliases field");
				}
				if (!is_array($decoded)) {
					throw new Exception("Aliases must be an array");
				}
			} elseif (is_null($options['aliases']) || empty($options['aliases'])) {
				$options['aliases'] = json_encode([]);
			} else {
				throw new Exception("Aliases field must be an array of strings");
			}
		}
		
		// Validate code field
		if (isset($options['code'])) {
			$options['code'] = trim($options['code']);
			if (strlen($options['code']) > 100) {
				throw new Exception("Feature code is too long (maximum 100 characters)");
			}
		}
	}

	private function store_metadata_refresh_job($job_id, $sid, $feature_id, $user_id)
	{
		if (!$job_id) {
			return;
		}

		$jobs = $this->session->userdata('geospatial_metadata_refresh_jobs');
		if (!is_array($jobs)) {
			$jobs = array();
		}

		$jobs[$job_id] = array(
			'sid' => (int) $sid,
			'feature_id' => (int) $feature_id,
			'user_id' => (int) $user_id,
		);

		$this->session->set_userdata('geospatial_metadata_refresh_jobs', $jobs);
	}

	private function assert_metadata_refresh_job($job_id, $sid, $feature_id, $user_id)
	{
		$jobs = $this->session->userdata('geospatial_metadata_refresh_jobs');
		if (!is_array($jobs) || empty($jobs[$job_id])) {
			throw new Exception('Unknown or expired metadata refresh job');
		}

		$bound = $jobs[$job_id];
		if ((int) $bound['sid'] !== (int) $sid
			|| (int) $bound['feature_id'] !== (int) $feature_id
			|| (int) $bound['user_id'] !== (int) $user_id) {
			throw new Exception('Metadata refresh job does not match this feature');
		}
	}

	private function clear_metadata_refresh_job($job_id)
	{
		$jobs = $this->session->userdata('geospatial_metadata_refresh_jobs');
		if (!is_array($jobs) || !isset($jobs[$job_id])) {
			return;
		}

		unset($jobs[$job_id]);
		$this->session->set_userdata('geospatial_metadata_refresh_jobs', $jobs);
	}

	private function apply_metadata_refresh_from_job($sid, $feature_id, $job_id, $user_id, $status_data)
	{
		$is_raster = ($status_data['info']['file_type'] ?? 'vector') === 'raster';
		$result = $this->Geospatial_features_model->refresh_feature_metadata($feature_id, $status_data['data'], $is_raster, $user_id);

		$this->Editor_model->set_project_options($sid, array(
			'changed_by' => $user_id,
			'changed' => date("U")
		));

		$this->audit_log->log_event(
			$obj_type = 'geospatial_feature',
			$obj_id = $feature_id,
			$action = 'metadata_refresh', 
			$metadata = array(
				'job_id' => $job_id,
				'characteristics_updated' => $result['characteristics']
			),
			$user_id
		);

		return array(
			'status' => 'success',
			'message' => 'Feature metadata refreshed successfully',
			'feature_id' => $feature_id,
			'characteristics_updated' => $result['characteristics'],
			'not_in_file' => $result['not_in_file']
		);
	}


}
