<?php

require(APPPATH.'/libraries/MY_REST_Controller.php');

/**
 * 
 * Package project
 * 
 */
class Packager extends MY_REST_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->helper("date");
		
		$this->load->model("Editor_model");
		$this->load->library("Editor_acl");		
		$this->is_authenticated_or_die();
	}


	/**
	 * 
	 * 
	 * Generate package for a project
	 */
	function generate_post($sid)
	{
		//json
		//export project level metadata as json
		//export external resources metadata as json
		//create project zip

		try{
			$sid=$this->get_sid($sid);
			$this->require_package_access($sid);
			$this->project_data_current_or_throw($sid);

			$this->load->library("ProjectPackage");
			$zip_path=$this->projectpackage->prepare_package($sid);

			$response=array(
				'status'=>'success',
				'package'=>basename($zip_path),
				'warnings'=>$this->projectpackage->get_warnings()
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
	

	function download_zip_get($sid,$generate=0)
	{
		set_time_limit(0);
		
		try{
			$sid=$this->get_sid($sid);
			$this->require_package_access($sid);
			$this->project_data_current_or_throw($sid);

			$this->load->library("ProjectPackage");
			$this->load->library("Export_storage");

			$project=$this->Editor_model->get_basic_info($sid);
			$zip_path=false;

			if ($generate!=1){
				$zip_path = $this->export_storage->find_file($sid, $this->projectpackage->package_basename($project) . '.zip');
			}

			// Packages are temporary: generate it again when it is gone
			if (!$zip_path){
				$zip_path = $this->projectpackage->prepare_package($sid);
			}

			if (file_exists($zip_path)){
				$this->load->helper('download');
				force_download2($zip_path);
				die();
			}
			else {
				throw new Exception("Zip file not found");
			}
		}
		catch(Exception $e){
			show_error($e->getMessage(),500);
			die();
		}
	}

	function generate_zip_get($sid)
	{		
		try{
			$sid=$this->get_sid($sid);
			$this->require_package_access($sid);
			$this->project_data_current_or_throw($sid);

			$this->load->library("ProjectPackage");

			$zip_path=$this->projectpackage->generate_zip($sid);

			$response=array(
				'status'=>'success',
				'zip'=>$zip_path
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
	 * The package holds all project files, so view access is not enough.
	 */
	private function require_package_access($sid)
	{
		try{
			$this->editor_acl->user_has_project_access($sid,$permission='edit');
		}
		catch(Exception $e){
			throw new Exception("You need edit access to the project to export the project package.");
		}
	}


	function _auth_override_check()
	{
		if ($this->session->userdata('user_id')){
			return true;
		}
		parent::_auth_override_check();
	}
	
}
