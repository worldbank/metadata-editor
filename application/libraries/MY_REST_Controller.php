<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require(APPPATH.'/libraries/REST_Controller.php');

/**
 * 
 * Extends REST_CONTROLLER
 * 
 */
abstract class MY_REST_Controller extends REST_Controller {
    
    
    /**
     * 
     * Allow only admin users to access the API
     * 
     */
    public function is_admin_or_die()
    {
        try{
            if (!$this->is_admin()){
                throw new Exception("ACCESS-DENIED");
            }
        }   
        catch(Exception $e){
			$response=array(
                'status'=>'failed',
                'message'=>'ACCESS-DENIED'
            );
            $this->response($response, REST_Controller::HTTP_FORBIDDEN,false);
            die();
		}
    }


    /**
     * 
     * Allow only admin users to access the API
     * 
     */
    public function is_authenticated_or_die()
    {
        if(!$this->get_api_user_id()){
            $response=array(
                'status'=>'failed',
                'message'=>'401 Unauthorized'
            );
            $this->response($response, REST_Controller::HTTP_UNAUTHORIZED,false);
            die();
        }
    }

    

    /**
     * Check if logged in user has admin rights
     */
    public function is_admin()
    {
        return $this->ion_auth->is_admin($this->get_api_user_id());
    }
    

    /**
     * 
     * Return user info
     * 
     */
    public function api_user()
    {
        if(isset($this->_apiuser) && isset($this->_apiuser->user_id)){
			return $this->ion_auth->get_user($this->_apiuser->user_id);
		}

        //session user id
		if ($this->session->userdata('user_id')){
			return $this->ion_auth->get_user($this->session->userdata('user_id'));
		}

		return false;
    }


    /**
     * 
     * Get logged in API user ID
     * 
     */
    public function get_api_user_id()
	{
        //session user id
		if ($this->session->userdata('user_id')){
			return $this->session->userdata('user_id');
		}

		if(isset($this->_apiuser) && isset($this->_apiuser->user_id)){
			return $this->_apiuser->user_id;
		}

		return false;
    }



	/**
     * 
     * 
     * return raw json input
     * 
     **/
	public function raw_json_input()
	{
		$data=$this->input->raw_input_stream;				
		//$data = file_get_contents("php://input");

		if(!$data || trim($data)==""){
			return null;
		}
		
		$json=json_decode($data,true);

		if (!$json && json_last_error()!==0){
			throw new Exception("INVALID_JSON_INPUT");
		}

		return $json;
	}



    /**
	 * 
	 * 
	 * Return ID by IDNO
	 * 
	 * 
	 * @idno 		- ID | IDNO
	 * @id_format 	- ID | IDNO
	 * 
	 * Note: to use ID instead of IDNO, must pass id_format in querystring
	 * 
	 */
	public function get_sid_from_idno($idno=null)
	{		
		if(!$idno){
			throw new Exception("IDNO-NOT-PROVIDED");
		}

		$id_format=$this->input->get("id_format");

		if ($id_format=='id'){
			return $idno;
		}

        $this->load->library("Dataset_manager");
		$sid=$this->dataset_manager->find_by_idno($idno);

		if(!$sid){
			throw new Exception("IDNO-NOT-FOUND");
		}

		return $sid;
	}


    public function early_checks()
    {
        //apply ip whitelisting
        if ($this->config->item('rest_ip_whitelist_enabled') === TRUE)
        {
            $this->_check_whitelist_auth();
        }

    }

    /**
     * Non-fatal ACL check for branching (e.g. registry admin vs super-admin).
     */
    function user_has_access($resource, $privilege)
    {
        $user = $this->api_user();
        try {
            return $this->acl_manager->has_access($resource, $privilege, $user);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Registry ACL for API (codelist | data_structure).
     *
     * @param string $resource codelist|data_structure
     * @param string $action browse|edit|import|delete|admin
     */
    function registry_require_or_die($resource, $action)
    {
        if ($this->acl_manager->registry_can($resource, $action, $this->api_user())) {
            return true;
        }
        $this->_registry_access_denied_response();
    }

    /**
     * Registry lifecycle admin (locked/archived) or Ion Auth super-admin.
     */
    function is_registry_admin($resource)
    {
        return $this->acl_manager->registry_can($resource, 'admin', $this->api_user());
    }

    private function _registry_access_denied_response()
    {
        $this->output
            ->set_status_header(403)
            ->set_content_type('application/json');
        die(json_encode(array(
            'status' => 'failed',
            'error' => 'Access denied',
        )));
    }

    function has_access($resource,$privilege)
    {
        $user=$this->api_user();

        try{
            return $this->acl_manager->has_access($resource, $privilege,$user);
        }
        catch(Exception $e){
            //throw new AclAccessDeniedException('ACCESS-DENIED',$e->getMessage());            
				$this->output
					->set_status_header(403)
        			->set_content_type('application/json');
				die (json_encode(
                    array(
                        'status'=>'failed',
                        'error'=>$e->getMessage()
                    )
                ));
        }        
    }


    function has_dataset_access($privilege)
    {
        $user=$this->api_user();

        try{
            return $this->acl_manager->has_access('study', $privilege,$user);
        }
        catch(Exception $e){
            throw new AclAccessDeniedException('ACCESS-DENIED',$e->getMessage());
        }
    }

    /**
	 * 
	 * 
	 * Return ID from IDNO
	 * 
	 * 
	 * @idno 		- ID | IDNO
	 * 
	 * 
	 */
	function get_sid($idno=null)
	{		
		if(!$idno){
			throw new Exception("IDNO-NOT-PROVIDED");
		}

		if (is_numeric($idno)){
			return $idno;
		}

        $this->load->model("Editor_model");
		$sid=$this->Editor_model->get_project_id_by_idno($idno);

		if(!$sid){
			throw new Exception("IDNO-NOT-FOUND: ". $idno);
		}

		return $sid;
	}

	/**
	 * Refuse a write to a locked project (throws PROJECT_IS_LOCKED). Call after the
	 * access check and before anything is written, files on disk included.
	 */
	protected function project_editable_or_throw($sid)
	{
		$this->load->model("Editor_model");
		$this->Editor_model->check_project_editable((int) $sid);
	}

	/**
	 * Refuse exports, publishing, reports and variable writes for a microdata project
	 * whose variables are still in the old layout (PROJECT_NEEDS_DATA_UPGRADE, 409).
	 */
	protected function project_data_current_or_throw($sid)
	{
		$this->load->model("Editor_model");
		$this->Editor_model->check_project_data_current((int) $sid);
	}

	/**
	 * HTTP status for a failed project write or export: 409 for PROJECT_IS_LOCKED and
	 * PROJECT_NEEDS_DATA_UPGRADE (not 423: CodeIgniter's set_status_header() has no
	 * text for 423 and fails), else 400.
	 *
	 * @param Throwable $e
	 * @return int
	 */
	protected function project_write_error_code($e)
	{
		$msg = $e->getMessage();
		// 409, not 423: CodeIgniter's set_status_header() has no text for 423 and fails.
		if (strpos($msg, 'PROJECT_IS_LOCKED') === 0
			|| strpos($msg, 'PROJECT_NEEDS_DATA_UPGRADE') === 0
			|| strpos($msg, 'VARIABLES_MIGRATION_REQUIRED') === 0
			|| strpos($msg, 'VARIABLES_NOT_MIGRATED') === 0) {
			return REST_Controller::HTTP_CONFLICT;
		}
		if (strpos($msg, 'NOT_FOUND') !== false || strpos($msg, 'IDNO-NOT-FOUND') !== false) {
			return REST_Controller::HTTP_NOT_FOUND;
		}
		// Editor_acl access denials (P2-2 / A34).
		if (stripos($msg, "don't have permission") !== false
			|| stripos($msg, 'Access denied') === 0
			|| $msg === 'ACCESS-DENIED'
			|| strpos($msg, 'ADMIN_REQUIRED') === 0) {
			return REST_Controller::HTTP_FORBIDDEN;
		}
		return REST_Controller::HTTP_BAD_REQUEST;
	}

	/**
	 * 
	 * Disable project sharing
	 * 
	 */
	protected function is_project_sharing_enabled_or_die()
	{
		$this->load->helper('user_access');
		if (!project_sharing_enabled()) {
			$error_output = array(
				'status' => 'failed',
				'message' => 'Project sharing is disabled'
			);
			
			$this->output->set_status_header(400);
			$this->output->set_content_type('application/json');
			$this->output->set_output(json_encode($error_output));
			$this->output->_display();
			die();
		}
	}

	/**
	 * Block metadata assessment when the feature is disabled site-wide.
	 */
	protected function is_metadata_assessment_enabled_or_die()
	{
		$this->load->helper('user_access');
		if (!metadata_assessment_enabled()) {
			$error_output = array(
				'status' => 'failed',
				'message' => 'Metadata assessment is disabled'
			);

			$this->output->set_status_header(403);
			$this->output->set_content_type('application/json');
			$this->output->set_output(json_encode($error_output));
			$this->output->_display();
			die();
		}
	}

	/**
	 * Parse limit/offset query params for paginated list endpoints.
	 *
	 * @param int $default_limit
	 * @param int $max_limit
	 * @return array{limit:int,offset:int}
	 */
	protected function get_pagination_params($default_limit = 15, $max_limit = 100)
	{
		$limit_param = $this->input->get('limit');
		$limit = ($limit_param !== null && $limit_param !== '') ? (int) $limit_param : $default_limit;

		$offset_param = $this->input->get('offset');
		$offset = ($offset_param !== null && $offset_param !== '') ? (int) $offset_param : 0;

		if ($limit > $max_limit) {
			$limit = $max_limit;
		}
		if ($limit < 1) {
			$limit = $default_limit;
		}
		if ($offset < 0) {
			$offset = 0;
		}

		return array(
			'limit' => $limit,
			'offset' => $offset,
		);
	}

}