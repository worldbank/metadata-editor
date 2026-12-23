<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;

use League\Csv\Reader;
use League\Csv\Statement;


class DataUtils
{

	//Data API base url
	private $DataApiUrl; //'http://localhost:8000';

	/**
	 * Constructor
	 */
	function __construct()
	{
		log_message('debug', "DataUtils Class Initialized.");
		$this->ci =& get_instance();
		$this->ci->load->model("Editor_model");
		$this->ci->load->config("editor");
		$this->DataApiUrl = $this->ci->config->item('data_api_url', 'editor');
	}

	/**
	 * Default Guzzle HTTP client options for FastAPI job polling.
	 *
	 * @return array
	 */
	private function fastapi_http_client_options()
	{
		return array(
			'connect_timeout' => 10,
			'timeout' => 60,
			'http_errors' => false,
		);
	}


	/**
	 * 
	 * get status
	 * 
	 */
	public function status()
	{
		try{
			$client = new Client([
				'base_uri' => $this->DataApiUrl.'status',
				'connect_timeout' => 3,
				'timeout' => 10
			]);

			$request_body=[];
			$api_response = $client->request('GET');

			$response=json_decode($api_response->getBody()->getContents(),true);
			return $response;
		}	
		catch(Exception $e){
			$error_output=array(
				'status'=>'failed',
				'message'=>$e->getMessage()
			);
			return $error_output;
		}
	}


	/**
	 * 
	 * 
	 * Get list of jobs
	 * 
	 * 
	 */
	public function get_jobs()
	{
		try {
			$client = new Client([
				'base_uri' => $this->DataApiUrl . 'jobs',
				'connect_timeout' => 3,
				'timeout' => 10
			]);

			$api_response = $client->request('GET');
			$response = json_decode($api_response->getBody()->getContents(), true);
			return $response;
		}
		catch(Exception $e){
			return [
				'success' => false,
				'error' => $e->getMessage()
			];
		}
	}



	public function import_file_meta($datafile_path)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'metadata'
		]);
		
		$request_body=[
			"file_path"=> realpath($datafile_path)
		];
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return $response;
	}

	/**
	 * Call FastAPI /name-labels.
	 *
	 * @param string $datafile_path Absolute path to data file
	 * @param array $options Optional: expected_columns (array), include_file_info (bool),
	 *                       include_comparison (bool), columns_only (bool)
	 * @return array
	 */
	public function get_file_name_labels($datafile_path, $options = array())
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'name-labels'
		]);

		$resolved = realpath($datafile_path);
		$request_body = array(
			'file_path' => $resolved ? $resolved : $datafile_path,
		);

		if (!empty($options['expected_columns']) && is_array($options['expected_columns'])) {
			$request_body['expected_columns'] = array_values($options['expected_columns']);
		}
		if (!empty($options['include_file_info'])) {
			$request_body['include_file_info'] = true;
		}
		if (!empty($options['include_comparison'])) {
			$request_body['include_comparison'] = true;
		}
		if (!empty($options['columns_only'])) {
			$request_body['columns_only'] = true;
		}

		$api_response = $client->request('POST', '', [
			'json' => $request_body,
			['debug' => false]
		]);

		$response = json_decode($api_response->getBody()->getContents(), true);
		return $response;
	}

	
	public function generate_summary_stats($datafile_path)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'data-dictionary'
		]);
		
		$request_body=[
			"file_path"=> realpath($datafile_path)
		];
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return $response;
	}


	/**
	 * 
	 * 
	 *  $options - array of options
	 * 	- var_names - array of variable names
	 *  - weights - array of weights [weight_field, field]
	 * 
	 */
	public function generate_summary_stats_variable($datafile_path, $options)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'data-dictionary-variable'
		]);

		//$options['weights'][]=['weight_field'=>'a3_1','field'=>'a1'];

		$request_body=$options;		
		$request_body["file_path"]=realpath($datafile_path);
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return $response;
	}

	/**
	 * 
	 * 
	 *  $options - array of options
	 * 	- var_names - array of variable names
	 *  - weights - array of weights [weight_field, field]
	 * 
	 */
	public function generate_summary_stats_queue($datafile_path, $options)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'data-dictionary-queue'
		]);

		//$options['weights'][]=['weight_field'=>'a3_1','field'=>'a1'];

		$request_body=$options;		
		$request_body["file_path"]=realpath($datafile_path);
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return [
			'response'=>$response,
			'request_url'=>$client->getConfig('base_uri'),
			//'request'=>$request_body,
			'status_code'=>$api_response->getStatusCode() //e.g. 200
		];
	}

	/**
	 * get summary stats queue job status
	 * 
	 * @param string $job_id Job ID
	 * @return array Job status and results
	 * 
	 * @uses http_errors => false so we get full response body on 4xx/5xx (no Guzzle truncation)
	 */
	public function get_job_status($job_id)
	{
		$request_url = $this->DataApiUrl . 'jobs/' . $job_id;
		$client = new Client(array_merge(
			array('base_uri' => $request_url),
			$this->fastapi_http_client_options()
		));

		$api_response = $client->request('GET', '', array(
			'debug' => false,
		));

		$status_code = $api_response->getStatusCode();
		$body_raw = $api_response->getBody()->getContents();
		$response = json_decode($body_raw, true);
		if ($response === null && $body_raw !== '') {
			$response = ['detail' => $body_raw];
		}
		if ($response === null) {
			$response = [
				'status' => 'failed',
				'message' => 'Empty response from job service',
			];
		}
		if (!is_array($response)) {
			$response = [
				'status' => 'failed',
				'message' => is_string($response) ? $response : 'Invalid response from job service',
			];
		} else {
			$this->normalize_fastapi_job_status_envelope($response, $status_code);
		}

		// Log FastAPI job payload for troubleshooting (crashes, empty job_status, shape mismatches).
		// Enable logging in application/config/config.php, e.g. $config['log_threshold'] = 3; // info and above
		$body_len = strlen($body_raw);
		$max_log_bytes = 200000;
		if ($body_len <= $max_log_bytes) {
			$body_for_log = $body_raw;
		} else {
			$body_for_log = substr($body_raw, 0, $max_log_bytes) . "\n... [truncated for log, total " . $body_len . " bytes]";
		}
		log_message(
			'info',
			'DataUtils::get_job_status job_id=' . $job_id
			. ' http_status=' . $status_code
			. ' url=' . $request_url
			. ' body_length=' . $body_len
		);
		log_message('info', 'DataUtils::get_job_status body_raw=' . $body_for_log);

		return [
			'response' => $response,
			'status_code' => $status_code
		];
	}

	/**
	 * Poll a FastAPI background job until done, failed, or timeout.
	 *
	 * @param string $job_id
	 * @param int $max_wait_seconds
	 * @param int $poll_interval_seconds
	 * @return array status done|failed|timeout, response (last job body), message
	 */
	public function poll_fastapi_job($job_id, $max_wait_seconds = 600, $poll_interval_seconds = 3)
	{
		$job_id = trim((string) $job_id);
		if ($job_id === '') {
			throw new Exception('job_id is required');
		}

		$max_wait_seconds = (int) $max_wait_seconds;
		if ($max_wait_seconds < 1) {
			$max_wait_seconds = 600;
		}
		$poll_interval_seconds = (int) $poll_interval_seconds;
		if ($poll_interval_seconds < 1) {
			$poll_interval_seconds = 3;
		}

		$start = time();
		$last_body = array();

		while ((time() - $start) < $max_wait_seconds) {
			$status_response = $this->get_job_status($job_id);
			$http = isset($status_response['status_code']) ? (int) $status_response['status_code'] : 500;
			$body = isset($status_response['response']) && is_array($status_response['response'])
				? $status_response['response']
				: array();
			$last_body = $body;

			if ($http !== 200) {
				return array(
					'status' => 'failed',
					'response' => $body,
					'message' => 'Failed to get job status (HTTP ' . $http . ')',
				);
			}

			$job_status = isset($body['status']) ? strtolower((string) $body['status']) : '';
			if ($job_status === 'done' || $job_status === 'completed') {
				return array(
					'status' => 'done',
					'response' => $body,
					'message' => null,
				);
			}

			if ($job_status === 'failed' || $job_status === 'error') {
				$message = isset($body['message']) ? $body['message'] : 'Export job failed';
				return array(
					'status' => 'failed',
					'response' => $body,
					'message' => $message,
				);
			}

			sleep($poll_interval_seconds);
		}

		return array(
			'status' => 'timeout',
			'response' => $last_body,
			'message' => 'Job did not finish within ' . $max_wait_seconds . ' seconds',
		);
	}

	/**
	 * FastAPI may return error-shaped JSON (e.g. {"detail":"..."}) with HTTP 200 instead of a job envelope with "status".
	 * Normalize so PHP callers always get a usable $response['status'] (e.g. failed) and $response['message'] when possible.
	 *
	 * @param array $response Decoded JSON body (by reference)
	 * @param int   $http_status HTTP status from the job status request
	 */
	private function normalize_fastapi_job_status_envelope(array &$response, $http_status)
	{
		$has_status = isset($response['status']) && $response['status'] !== '' && $response['status'] !== null;
		if ($has_status) {
			return;
		}

		$should_fail = ($http_status !== 200)
			|| isset($response['detail'])
			|| (isset($response['message']) && !isset($response['data']));

		if (!$should_fail) {
			return;
		}

		$response['status'] = 'failed';
		if (empty($response['message'])) {
			$response['message'] = $this->fastapi_error_message_from_body($response, $http_status);
		}
	}

	/**
	 * @param array $response
	 * @param int   $http_status
	 * @return string
	 */
	private function fastapi_error_message_from_body(array $response, $http_status)
	{
		if (isset($response['detail'])) {
			if (is_string($response['detail'])) {
				return $response['detail'];
			}
			if (is_array($response['detail'])) {
				return json_encode($response['detail']);
			}
		}
		if (isset($response['message']) && is_string($response['message']) && $response['message'] !== '') {
			return $response['message'];
		}
		if ($http_status !== 200) {
			return 'Job service returned HTTP ' . (int) $http_status;
		}
		return 'Job failed';
	}

	/**
	 * Submit metadata review job to FastAPI.
	 * POST /review/jobs
	 *
	 * @param array $metadata Project metadata JSON object
	 * @param array $options Optional keys: manifest_file, team_preset
	 * @return array response, status_code
	 */
	public function submit_metadata_review($metadata, $options = array())
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl . 'review/jobs'
		]);

		$request_body = array(
			'metadata' => $metadata
		);

		if (!empty($options['manifest_file'])) {
			$request_body['manifest_file'] = $options['manifest_file'];
		}
		if (!empty($options['team_preset'])) {
			$request_body['team_preset'] = $options['team_preset'];
		}

		$api_response = $client->request('POST', '', [
			'json' => $request_body,
			'debug' => false,
			'http_errors' => false
		]);

		$body_raw = $api_response->getBody()->getContents();
		$response = json_decode($body_raw, true);
		if ($response === null && $body_raw !== '') {
			$response = array('detail' => $body_raw);
		}

		return array(
			'response' => $response,
			'status_code' => $api_response->getStatusCode()
		);
	}

	/**
	 * Cancel FastAPI job by ID.
	 * DELETE /jobs/{job_id}
	 *
	 * @param string $job_id FastAPI job id
	 * @return array response, status_code
	 */
	public function cancel_job($job_id)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl . 'jobs/' . $job_id
		]);

		$api_response = $client->request('DELETE', '', [
			'debug' => false,
			'http_errors' => false
		]);

		$body_raw = $api_response->getBody()->getContents();
		$response = json_decode($body_raw, true);
		if ($response === null && $body_raw !== '') {
			$response = array('detail' => $body_raw);
		}

		return array(
			'response' => $response,
			'status_code' => $api_response->getStatusCode()
		);
	}


	public function generate_csv($datafile_path)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'generate-csv'
		]);
		
		$request_body=[
			"file_path"=> realpath($datafile_path)
		];
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return $response;
	}

	/**
	 * Normalize an uploaded CSV in place to UTF-8, comma-separated (FastAPI /generate-csv).
	 * Detects delimiter and encoding; no-op when the file is already normalized.
	 *
	 * @param string $csv_path Absolute path to the CSV
	 * @return array|null csv_normalization info (converted, source_delimiter, source_encoding, warnings, ...); null if the data service does not support it
	 * @throws Exception with FastAPI's message when the CSV cannot be parsed
	 */
	public function normalize_csv($csv_path)
	{
		$client = new Client(array_merge(
			array('base_uri' => $this->DataApiUrl . 'generate-csv'),
			$this->fastapi_http_client_options(),
			// Rewrites the whole file; allow time for large uploads
			array('timeout' => 1800)
		));

		$api_response = $client->request('POST', '', array(
			'json' => array('file_path' => realpath($csv_path)),
		));

		$status_code = $api_response->getStatusCode();
		$body_raw = $api_response->getBody()->getContents();
		$response = json_decode($body_raw, true);

		if ($status_code !== 200 || !is_array($response) || (isset($response['status']) && $response['status'] !== 'success')) {
			$message = is_array($response)
				? $this->fastapi_error_message_from_body($response, $status_code)
				: ('Data service returned HTTP ' . (int) $status_code);
			throw new Exception($message);
		}

		if (!isset($response['csv_normalization']) || !is_array($response['csv_normalization'])) {
			// Older data service: /generate-csv returns {"error": "file not supported.csv"}.
			// Continue without normalization (CSV is read as uploaded).
			log_message('error', 'DataUtils::normalize_csv: data service does not support CSV normalization; '
				. 'CSV used as uploaded. Update the data service (FastAPI). Response: ' . substr($body_raw, 0, 200));
			return null;
		}

		return $response['csv_normalization'];
	}

	/**
	 * Queue a data file export. The file is written to the shared export folder (Export_storage).
	 *
	 * @param string|null $output_folder Folder from Export_storage::get_write_folder(); null = get it here
	 */
	public function export_datafile_queue($sid,$file_id,$format,$export_options=null,$output_folder=null)
	{
		$this->ci->load->library("Datafile_export");

		$client = new Client([
			'base_uri' => $this->DataApiUrl.'export-data-queue'
		]);

		$options=is_array($export_options) ? array('export_options'=>$export_options) : array();
		$request_body=$this->ci->datafile_export->get_export_params($sid,$file_id,$format,$options);

		// Every variable in the project has a name label
		$names=isset($request_body['name_labels']) ? array_keys($request_body['name_labels']) : array();
		$version=isset($request_body['export_options']['version']) ? $request_body['export_options']['version'] : null;
		$this->ci->datafile_export->check_variable_names($names,$format,$version);

		if ($output_folder===null){
			$this->ci->load->library("Export_storage");
			$output_folder=$this->ci->export_storage->get_write_folder($sid);
		}
		$request_body['output_folder']=$output_folder;

		$api_response = $client->request('POST', '', [
			'json' =>
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return [
			'request'=>$request_body,
			'response'=>$response,
			'status_code'=>$api_response->getStatusCode() //e.g. 200
		];
	}

	public function generate_csv_queue($datafile_path)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'generate-csv-queue'
		]);
		
		$request_body=[
			"file_path"=> realpath($datafile_path)
		];
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response=json_decode($api_response->getBody()->getContents(),true);
		return [
			'response'=>$response,
			'status_code'=>$api_response->getStatusCode() //e.g. 200
		];
	}

	/**
	 * Process microdata file - generates data dictionary and exports to CSV in one go
	 * 
	 * @param string $datafile_path Path to the data file
	 * @param array $options Dictionary parameters (weights, missings, dtypes, categorical)
	 * @return array Response with job_id and status
	 */
	public function process_microdata_queue($datafile_path, $options)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl.'process-microdata-queue'
		]);

		$request_body = $options;
		$request_body["file_path"] = realpath($datafile_path);
			
		$api_response = $client->request('POST', '', [
			'json' => 
				$request_body
			,
			['debug' => false]
		]);

		$response = json_decode($api_response->getBody()->getContents(), true);
		return [
			'response' => $response,
			'request_url' => $client->getConfig('base_uri'),
			'status_code' => $api_response->getStatusCode() //e.g. 200 or 202
		];
	}

	/**
	 * Queue FastAPI job to remove columns from a CSV file.
	 * POST /remove-csv-columns-queue
	 *
	 * @param string $file_path Absolute path to source CSV
	 * @param array $column_names Column names to remove from the CSV
	 * @param string $output_path Path where FastAPI should write the result CSV (overwritten if exists)
	 * @return array response, status_code (202 on success; 400/404 on validation/file errors)
	 */
	public function remove_csv_columns_queue($file_path, $column_names, $output_path)
	{
		$client = new Client([
			'base_uri' => $this->DataApiUrl . 'remove-csv-columns-queue'
		]);
		
		$request_body = array(
			'file_path' => realpath($file_path),
			'column_names' => $column_names,
			'output_path' => $output_path
		);

		$api_response = $client->request('POST', '', [
			'json' => $request_body,
			'debug' => false,
			'http_errors' => false
		]);

		$body_raw = $api_response->getBody()->getContents();
		$response = json_decode($body_raw, true);

		if ($response === null && $body_raw !== '') {
			$response = array('detail' => $body_raw);
		}

		return array(
			'response' => $response,
			'status_code' => $api_response->getStatusCode()
		);
	}

	function get_file_extension($name)
	{		
		$file_info=pathinfo($name);
		return strtoupper($file_info['extension']);
	}

	function is_allowed_data_type($ext)
	{
		$allowed_types=array('DTA','SAV','CSV');
		if (in_array($ext,$allowed_types)){
			return true;
		}
		return false;
	}


	/**
	 * 
	 * Import data file + variable metadata from import data file
	 * 
	 */
	function import_data_dictionary($sid,$fileid,$filename,$variables)
	{
		$this->create_data_file($sid,$fileid,$filename);
		return $this->import_variables($sid,$fileid,$variables);
	}

	/**
	 * 
	 * Create new data file for imported data file
	 * 
	 */
	function create_data_file($sid,$fileid,$filename)
	{
		$options=array(
			'file_id'=>$fileid,
			'file_physical_name'=>$filename,
			'file_name'=>$this->ci->Editor_datafile_model->data_file_filename_part($filename)
		);

		$data_file=$this->ci->Editor_datafile_model->data_file_by_name($sid,$options['file_name']);

		if (!$data_file){
			$this->ci->Editor_datafile_model->data_file_insert($sid,$options);
		}else{
			$this->ci->Editor_datafile_model->data_file_update($data_file["id"],$options);
		}
	}

	function import_variables($sid,$fileid,$variables)
	{
		$this->ci->load->model('Editor_variable_model');
		$valid_data_files=$this->ci->Editor_datafile_model->list($sid);

		$max_variable_id=$this->get_max_vid($sid);

			
		//validate all variables
		foreach($variables as $idx=>$variable){
			$max_variable_id=$max_variable_id+1;
			$variable['file_id']=$fileid;
			$variable['vid']= 'V'.$max_variable_id;

			if (!in_array($fileid,$valid_data_files)){
				throw new Exception("Invalid `file_id`: valid values are: ". implode(", ", $valid_data_files ));
			}

			//check if variable already exists
			$uid=$this->ci->Editor_model->variable_uid_by_name($sid,$variable['file_id'],$variable['name']);
			$variable['fid']=$variable['file_id'];

			$this->ci->Editor_model->validate_variable($variable);
			$this->ci->load->library('Variable_service');
			$variable = $this->ci->variable_service->attach_categories_source($variable);
			$variable['metadata']=$variable;

			if($uid){
				$this->ci->Editor_variable_model->update($sid,$uid,$variable);
			}
			else{						
				$this->ci->Editor_variable_model->insert($sid,$variable);
			}

			$result[]=$variable['vid'];
		}

		return $result;
	}


	function get_max_vid($sid)
	{
        $this->ci->db->select("vid");
        $this->ci->db->where("sid",$sid);
        $result=$this->ci->db->get("editor_variables")->result_array();

		if (!$result){
			return 0;
		}

		$max=0;
		foreach($result as $row)
		{
			$val=substr($row['vid'],1);
			if (strtoupper(substr($row['vid'],0,1))=='V' && is_numeric($val)){
				if ($val >$max){
					$max=$val;
				}
			}
		}

		return $max;
	}


	 /**
     * 
     *  Create params for data dictionary generation
     * 
     */
    function prepare_data_dictionary_params($sid, $fid,$datafile_path=null)
    {
		$this->ci->load->model("Editor_datafile_model");
		$this->ci->load->model("Editor_variable_model");
		$this->ci->load->model("Editor_model");

        if (!$datafile_path){
            $datafile_path=$this->ci->Editor_datafile_model->get_file_path($sid,$fid);
        }

        if (!$datafile_path){
            throw new Exception("Data file not found");
        }
		
		//get variables: weights/dtypes, plus show_freq from typed columns
        $this->ci->db->select("name,field_dtype,is_weight,var_wgt_id, interval_type, show_freq, "
            . "JSON_UNQUOTE(JSON_EXTRACT(doc, '$.var_format.category')) AS date_category", false);
        $this->ci->db->where("sid",$sid);
        $this->ci->db->where("fid",$fid);        
        $variables=$this->ci->db->get("editor_variables")->result_array();


        $params=array(
            'datafile'=> realpath($datafile_path)
        );

		// The stats service cannot read this config, so the editor states the limits.
		$params=array_merge($params, variable_frequency_limits());

        $dtype_map=array(
            //'numeric'=>'float',
            'string'=>'object',
            'character'=>'object'
        );

        // Recompute reads the editor's CSV copy, where a numeric column holding Stata
        // letters (.a) is text until the missings are blanked; FastAPI's CSV reader only
        // turns a column back into numbers when it is declared numeric. Declare exactly
        // those columns (FINDINGS F-04): declaring every numeric column would also turn
        // dates written as text ("2020-01-01") into missing. The .dta / .sav reader
        // ignores dtypes.
        $this->ci->load->library('Variable_service');
        $numeric_with_letters=array();
        foreach($this->ci->variable_service->missing_declarations_by_name($sid,$fid) as $name=>$entry){
            if ($entry['field_dtype']!=='numeric'){
                continue;
            }
            foreach($entry['rows'] as $row){
                if ($row['kind']==='extended'){
                    $numeric_with_letters[$name]=true;
                    break;
                }
            }
        }

        foreach($variables as $variable){
            if (isset($variable['var_wgt_id']) && $variable['var_wgt_id']>0 ){

				//if field and weight_field are the same, skip
				if ($variable['name']==$this->ci->Editor_variable_model->get_name_by_var_wgt_id($sid,$variable['var_wgt_id'])){
					continue;
				}

                $params['weights'][]=array(
                    'field'=>$variable['name'],
                    'weight_field'=>$this->ci->Editor_variable_model->get_name_by_var_wgt_id($sid,$variable['var_wgt_id'])
                );
            }

            // A date variable is ISO text in the CSV: declared float, every date would turn
            // into missing. Its letters stay text values, as the other dates do.
            $is_date = in_array($variable['date_category'], array('date', 'datetime', 'time'), true);
            if ($variable['field_dtype']!=''){
                if (isset($numeric_with_letters[trim($variable['name'])]) && !$is_date){
                    $params['dtypes'][$variable['name']]='float';
                }
                elseif (isset($dtype_map[$variable['field_dtype']])){
                    $params['dtypes'][$variable['name']]= $dtype_map[$variable['field_dtype']];
                }
            }

			$include_categorical = !empty($variable['show_freq']);
			if ($include_categorical){
				$params['categorical'][]=$variable['name'];
			}
        }

        $missings=$this->data_api_missings($sid,$fid);
        if ($missings){
            $params['missings']=$missings;
        }

        return $params;
    }

    /**
     * Declared missing codes for every variable of a data file, in the shape the stats
     * service takes: {variable name: [codes]}.
     *
     * Always send the whole file's list. Once `missings` is non-empty the stats service
     * stops reading the file's own declared missings, so a partial list would drop them;
     * missings declared in the file were stored in variable_missing at import. Codes go
     * as values, Stata extended missings as letters, ranges as {lo, hi}.
     */
    public function data_api_missings($sid,$fid)
    {
        $this->ci->load->library('Variable_service');
        $out=array();
        foreach($this->ci->variable_service->missing_declarations_by_name($sid,$fid) as $name=>$entry){
            if (!empty($entry['rows'])){
                $out[$name]=Variable_service::missing_for_data_api($entry['rows'],$entry['field_dtype']);
            }
        }
        return $out;
    }

}

