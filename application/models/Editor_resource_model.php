<?php


/**
 * 
 * Editor resources and files
 * 
 */
class Editor_resource_model extends ci_model {

	private $documentation_types=array(
		'documentation'=>'documentation',
		'data' => 'data',
		'thumbnail' => ''
	);
 
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Editor_model');
    }

    /**
	*
	* Return all resources attached to a survey
	*
	* @fields - comma seperated list of field names
	*
	**/
	function select_all($sid,$fields=null)
	{
		if(!empty($fields)){
			$this->db->select($fields);
		}else{
			$this->db->select('*');
		}
		$this->db->where('sid',$sid);
		return $this->db->get('editor_resources')->result_array();
	}


    function select_single($sid,$resource_id)
	{
		$this->db->select('*');
		$this->db->where('sid',$sid);
        $this->db->where('id',$resource_id);
		return $this->db->get('editor_resources')->row_array();
	}


    function delete($sid,$resource_id)
	{
		$this->Editor_model->check_project_editable($sid);

		$resource = $this->select_single($sid, $resource_id);
		if (!$resource) {
			throw new Exception('Resource not found: ' . $resource_id);
		}

		$this->load->model('Editor_resource_datafile_model');
		$this->Editor_resource_datafile_model->delete_by_resource($sid, $resource_id);

		$this->delete_file_by_resource($sid, $resource_id);

		$this->db->where('sid', $sid);
		$this->db->where('id', $resource_id);
		if (!$this->db->delete('editor_resources')) {
			throw new Exception('Failed to delete resource: ' . $resource_id);
		}

		return $this->select_all($sid);
	}


	/**
	 * 
	 * Return all resources with files attached to a survey
	 * 
	 */
	function get_resources_uploaded_files($sid,$fields=null)
	{
		$result=$this->files($sid);

		$files=[];		
        foreach($result as $file){
            $file_=explode("/",substr($file,1));
            if (count($file_)==1){
                $files["_"][]=$file_[0];
            }else{
                $files[$file_[0]][]=$file_[1];
            }            
        }

		//only files from documentation folder are considered
		if (isset($files['documentation'])){
			$files=$files['documentation'];
		}

		//external resources
        $resources=$this->select_all($sid,$fields=null);
        $resources_by_filename=[];
        foreach($resources as $resource){
            $resources_by_filename[$resource['filename']]=$resource;
        }

        if (isset($files)){
            foreach($files as $key=>$file){
                if (isset($resources_by_filename[$file])){
                    $files[$key]=array(
                        'file'=>$file,
                        'resource'=>$resources_by_filename[$file]
                    );
                }else{
					$files[$key]=array(
                        'file'=>$file,
                        'resource'=>false
                    );
				}
            }
        }

		return $files;
	}

    /**
	 * 	
	 *
	 * upload external resource file
	 *
	 * @sid - survey id
     * @file_type data | documentation
	 * @file_field_name 	- name of POST file variable
	 *  
	 **/ 
	function upload_file($sid,$file_type='documentation',$file_field_name='file',$remove_spaces=true)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

        $survey_folder=$this->Editor_model->get_project_folder($sid);

        if (!$survey_folder){
            $this->Editor_model->create_project_folder($sid);
            $survey_folder=$this->Editor_model->get_project_folder($sid); 
        }
		
		if (!file_exists($survey_folder)){
			throw new Exception('EDITOR_FOLDER_NOT_FOUND: '.$survey_folder);
		}

        $survey_folder_type=$survey_folder.'/'.$file_type;
        @mkdir($survey_folder_type, 0777, $recursive=true);

        if (!file_exists($survey_folder_type)){
			throw new Exception('EDITOR_SUB_FOLDER_NOT_FOUND: '.$survey_folder_type);
		}

		//upload class configurations for RDF
		$config['upload_path'] = $survey_folder_type;
		$config['overwrite'] = true;
		$config['encrypt_name']=false;
		$config['remove_spaces'] = $remove_spaces;//convert spaces or not
		$config['allowed_types'] = str_replace(",","|",$this->config->item("allowed_resource_types"));

		
		$this->load->library('upload', $config);
		//$this->upload->initialize($config);

		//process uploaded rdf file
		$upload_result=$this->upload->do_upload($file_field_name);

		//writeable?
		if (!is_writable($survey_folder_type)){
			throw new Exception('EDITOR_FOLDER_NOT_WRITABLE: '.$survey_folder_type);
		}

		if (!$upload_result){
			throw new Exception('FILE_UPLOAD_FAILED: '. strip_tags($this->upload->display_errors()). ' Path: ' . $survey_folder_type);
		}

		$data = $this->upload->data();
		if ($file_type === 'data') {
			$data = $this->normalize_data_file_extension_lowercase($survey_folder_type, $data);
		}
		return $data;
	}

	/**
	 * For data files: rename uploaded file so extension is lowercase (e.g. .CSV -> .csv).
	 * Avoids case-sensitivity issues when resolving the file later.
	 *
	 * @param string $dir Upload directory path
	 * @param array $upload_data Result of $this->upload->data()
	 * @return array Updated upload_data with file_name, full_path, etc. reflecting the new name
	 */
	private function normalize_data_file_extension_lowercase($dir, $upload_data)
	{
		$name = isset($upload_data['file_name']) ? $upload_data['file_name'] : '';
		if ($name === '') {
			return $upload_data;
		}
		$ext = pathinfo($name, PATHINFO_EXTENSION);
		if ($ext === '') {
			return $upload_data;
		}
		$ext_lower = strtolower($ext);
		if ($ext_lower === $ext) {
			return $upload_data;
		}
		$base = pathinfo($name, PATHINFO_FILENAME);
		$new_name = $base . '.' . $ext_lower;
		$old_path = $upload_data['full_path'];
		$new_path = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $new_name;
		if (file_exists($old_path) && @rename($old_path, $new_path)) {
			$upload_data['file_name'] = $new_name;
			$upload_data['full_path'] = $new_path;
			$upload_data['file_ext'] = $ext_lower;
			if (isset($upload_data['file_path'])) {
				$upload_data['file_path'] = $dir;
			}
		}
		return $upload_data;
	}

	/**
	 * Return filename with extension lowercased (e.g. file.CSV -> file.csv).
	 *
	 * @param string $filename
	 * @return string
	 */
	private function filename_with_lowercase_extension($filename)
	{
		$ext = pathinfo($filename, PATHINFO_EXTENSION);
		if ($ext === '') {
			return $filename;
		}
		$base = pathinfo($filename, PATHINFO_FILENAME);
		return $base . '.' . strtolower($ext);
	}

	/**
	 * Move resumable upload file from temp location to final project folder
	 * 
	 * @param int $sid Project ID
	 * @param string $file_type File type (data | documentation)
	 * @param string $upload_id Upload ID from resumable upload
	 * @return array File information (file_name, full_path)
	 */
	function move_resumable_upload($sid, $file_type='documentation', $upload_id)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

		// Load resumable upload library
		$this->load->library('Resumable_upload', null, 'uploader');

		$user_id = $this->get_resumable_upload_user_id();
		$this->uploader->assert_upload_access($upload_id, $user_id);
		
		// Get completed upload information
		$upload_info = $this->uploader->get_completed_upload($upload_id);
		
		if (!$upload_info) {
			throw new Exception('UPLOAD_NOT_FOUND_OR_NOT_COMPLETED: Upload ID ' . $upload_id . ' not found or not completed');
		}
		
		$temp_file_path = $upload_info['file_path'];
		$sanitized_filename = basename($upload_info['filename']);
		$original_filename = basename($upload_info['original_filename']);
		
		// Ensure project folder exists
		$survey_folder = $this->Editor_model->get_project_folder($sid);
		
		if (!$survey_folder) {
			$this->Editor_model->create_project_folder($sid);
			$survey_folder = $this->Editor_model->get_project_folder($sid); 
		}
		
		if (!file_exists($survey_folder)) {
			throw new Exception('EDITOR_FOLDER_NOT_FOUND: ' . $survey_folder);
		}
		
		$file_type = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $file_type);
		if (!in_array($file_type, array('documentation', 'data', 'thumbnail'), true)) {
			throw new Exception('Invalid file type');
		}

		$survey_folder_type = $survey_folder . '/' . $file_type;
		@mkdir($survey_folder_type, 0755, $recursive=true);
		
		if (!file_exists($survey_folder_type)) {
			throw new Exception('EDITOR_SUB_FOLDER_NOT_FOUND: ' . $survey_folder_type);
		}
		
		// Check if folder is writable
		if (!is_writable($survey_folder_type)) {
			throw new Exception('EDITOR_FOLDER_NOT_WRITABLE: ' . $survey_folder_type);
		}
		
		// Validate file type using original filename (for user feedback)
		$allowed_types = $this->config->item("allowed_resource_types");
		if (!empty($allowed_types)) {
			$extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
			$allowed = array_map('trim', explode(',', strtolower($allowed_types)));
			if (!in_array($extension, $allowed)) {
				throw new Exception('FILE_TYPE_NOT_ALLOWED: File type ' . $extension . ' is not allowed');
			}
		}
		
		// Use the sanitized filename; for data files force extension to lowercase (e.g. .CSV -> .csv)
		$final_filename = ($file_type === 'data') ? $this->filename_with_lowercase_extension($sanitized_filename) : $sanitized_filename;

		$final_file_path = $survey_folder_type . '/' . $final_filename;
		
		if (file_exists($final_file_path)) {
			@unlink($final_file_path);
		}
		
		// Prefer rename (instant on same volume); fall back to streamed copy across devices.
		if (!$this->move_uploaded_file($temp_file_path, $final_file_path)) {
			throw new Exception('FAILED_TO_MOVE_FILE: Could not move file from ' . $temp_file_path . ' to ' . $final_file_path);
		}
		
		// Delete the temp upload (cleanup)
		$this->uploader->delete_upload($upload_id);
		
		// Return file information matching upload_file format
		return array(
			'file_name' => $final_filename,
			'full_path' => $final_file_path,
			'file_path' => $survey_folder_type,
			'file_size' => filesize($final_file_path),
			'file_ext' => pathinfo($final_filename, PATHINFO_EXTENSION),
			'orig_name' => $original_filename
		);
	}

	/**
	 * Move an uploaded file into the project folder.
	 *
	 * Uses rename when possible; otherwise streams a copy for cross-device moves.
	 *
	 * @param string $source
	 * @param string $dest
	 * @return bool
	 */
	private function get_resumable_upload_user_id()
	{
		$CI =& get_instance();
		if ($CI && method_exists($CI, 'get_api_user_id')) {
			$id = $CI->get_api_user_id();
			if ($id) {
				return (int) $id;
			}
		}
		throw new Exception('UPLOAD_ACCESS_DENIED');
	}

	private function move_uploaded_file($source, $dest)
	{
		@set_time_limit(0);
		@ignore_user_abort(true);

		if (@rename($source, $dest)) {
			return true;
		}

		$in = @fopen($source, 'rb');
		if (!$in) {
			return false;
		}

		$out = @fopen($dest, 'wb');
		if (!$out) {
			fclose($in);
			return false;
		}

		$copied = @stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);

		if ($copied === false) {
			@unlink($dest);
			return false;
		}

		$source_size = @filesize($source);
		$dest_size = @filesize($dest);

		return $source_size !== false && $dest_size !== false && (int)$source_size === (int)$dest_size;
	}


    public function upload_temporary_file($allowed_file_type,$file_field_name='file',$temp_upload_folder=null)
    {
		$storage_path=$this->Editor_model->get_storage_path();

        if (!$temp_upload_folder){
            $temp_upload_folder=$storage_path.'/tmp'; 
        }

		// Ensure storage path exists first
		if (!file_exists($storage_path)){
			@mkdir($storage_path, 0777, true);
		}

		if (!file_exists($temp_upload_folder)){
			@mkdir($temp_upload_folder, 0777, true);
		}
		
		if (!file_exists($temp_upload_folder)){
			show_error('TEMP-FOLDER-NOT-SET');
		}

		//upload class configurations for DDI
		$config['upload_path'] 	 = $temp_upload_folder;
		$config['overwrite'] 	 = FALSE;
		$config['encrypt_name']	 = TRUE;
		$config['allowed_types'] = $allowed_file_type;

		$this->load->library('upload', $config);

		//upload
		$upload_result=$this->upload->do_upload($file_field_name);

		if (!$upload_result){
			$error = $this->upload->display_errors();
			throw new Exception($error);
		}
		else //successful upload
		{
			//get uploaded file information
			$uploaded_path = $this->upload->data();
			$uploaded_path=$uploaded_path['full_path'];
            return $uploaded_path;
		}
    }

	function upload_thumbnail($sid,$file_field_name='file')
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

        $survey_folder=$this->Editor_model->get_project_folder($sid);

        if (!$survey_folder){
            $this->Editor_model->create_project_folder($sid);
            $survey_folder=$this->Editor_model->get_project_folder($sid); 
        }
		
		if (!file_exists($survey_folder)){
			throw new Exception('EDITOR_FOLDER_NOT_FOUND: '.$survey_folder);
		}

		//upload class configurations for RDF
		$config['upload_path'] = $survey_folder;
		$config['overwrite'] = true;
		$config['encrypt_name']=false;
		$config['remove_spaces'] = true;
		$config['allowed_types'] = "jpg|jpeg|png|gif";
		
		$this->load->library('upload', $config);
		$upload_result=$this->upload->do_upload($file_field_name);

		if (!$upload_result){
			throw new Exception($this->upload->display_errors());
		}

		$file_uploaded= $this->upload->data();
		$thumbnail_path=$file_uploaded["file_path"].'thumbnail-'.$sid.$file_uploaded['file_ext'];
		rename($file_uploaded["full_path"],$thumbnail_path);
		$file_uploaded['thumbnail_path']=$thumbnail_path;

		return array(
			'thumbnail_path'=>$thumbnail_path,
			'thumbnail_filename'=>basename($thumbnail_path)
		);
	}


	/**
	 * 
	 * Delete thumbnail
	 * 
	 */
	function delete_thumbnail($sid)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

		$this->load->helper('file');
		$thumbnail_path=$this->Editor_model->get_thumbnail_file($sid);
		safe_unlink_file($thumbnail_path);

		$this->Editor_model->set_project_options($sid,$options=array('thumbnail'=>null));

		return true;
	}

	

	/**
	 * 	
	 *
	 * Upload data 
	 *
	 * @sid - survey id
     * @file_id file id
	 * @append - 0=false, 1=true - if false, replace data
	 *  
	 **/ 
	function upload_data($sid,$file_id,$file_field_name='file', $append=false)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

        $survey_folder=$this->Editor_model->get_project_folder($sid);

        if (!$survey_folder){
            $this->Editor_model->create_project_folder($sid);
            $survey_folder=$this->Editor_model->get_project_folder($sid); 
        }
		
		if (!file_exists($survey_folder)){
			throw new Exception('EDITOR_FOLDER_NOT_FOUND: '.$survey_folder);
		}

		$datafile=$this->Editor_datafile_model->data_file_by_id($sid,$file_id);
			
		if (!$datafile){
			throw new Exception("DATAFILE_NOT_FOUND: ".$file_id);
		}

		$filename=$datafile['file_name'];		

        $survey_folder_type=$survey_folder.'/data';
        @mkdir($survey_folder_type, 0777, $recursive=true);

        if (!file_exists($survey_folder_type)){
			throw new Exception('EDITOR_SUB_FOLDER_NOT_FOUND: '.$survey_folder_type);
		}

		$csv_file_path=$survey_folder.'/data/'.$filename.'.csv';

		//upload class configurations for RDF
		$config['upload_path'] = $survey_folder_type;
		$config['overwrite'] = true;
		$config['encrypt_name']=false;
		$config['file_name']=$filename.'.csv';
		$config['remove_spaces'] = true; //convert spaces or not
		$config['allowed_types'] = str_replace(",","|",$this->config->item("allowed_resource_types"));
		
		$this->load->library('upload', $config);
		//$this->upload->initialize($config);

		//process uploaded rdf file
		$upload_result=$this->upload->do_upload($file_field_name);

		if (!$upload_result){
			throw new Exception($this->upload->display_errors());
		}

		return $this->upload->data();		
	}

    /**
	*
	* Import RDF file
	**/
	public function import_rdf($surveyid,$filepath)
	{
		//check file exists
		if (!file_exists($filepath)){
			throw new Exception("FILE-NOT-FOUND: ".$filepath);
		}
		
		//read rdf file contents
		$rdf_contents=file_get_contents($filepath);
			
		//load RDF parser class
		$this->load->library('RDF_Parser');
			
		//parse RDF to array
		$rdf_array=$this->rdf_parser->parse($rdf_contents);

		if ($rdf_array===FALSE || $rdf_array==NULL){
			return FALSE;
		}

		//Import
		$rdf_fields=$this->rdf_parser->fields;

		$output=array(
			'added'=>0,
			'skipped'=>0
		);

		//success
		foreach($rdf_array as $rdf_rec)
		{
			$insert_data['sid']=$surveyid;
			
			foreach($rdf_fields as $key=>$value)
			{
				if ( isset($rdf_rec[$rdf_fields[$key]]))
				{
					$insert_data[$key]=trim($rdf_rec[$rdf_fields[$key]]);
				}	
			}
			
			//check filenam is URL?
			$insert_data['filename']=$this->normalize_filename($insert_data['filename']);

            if(isset($insert_data['type'])){
                $insert_data['dctype']=$insert_data['type'];
            }

            //insert into db
            $this->insert($insert_data);
            $output['added']++;
		}
	
		return $output;
	}

    /**
	*
	* Import RDF file
	**/
	public function import_json($sid,$filepath)
	{
		//check file exists
		if (!file_exists($filepath)){
			throw new Exception("FILE-NOT-FOUND: ".$filepath);
		}
		
		//read rdf file contents
		$resources=json_decode(file_get_contents($filepath),true);

        if (isset($resources["resources"])){
            $resources=$resources["resources"];
        }

        $output=array(
			'added'=>0,
			'skipped'=>0
		);

        foreach($resources as $resource){

            if ($this->validate_resource($resource)){

                $resource['sid']=$sid;

                //get dctype by code
                if(isset($resource['dctype'])){ 
                    //$resource['dctype']=$this->get_dctype_label_by_code($resource['dctype']);
                }

                /*if(isset($options['dcformat'])){ 
                    $options['dcformat']=$this->Survey_resource_model->get_dcformat_label_by_code($options['dcformat']);
                }*/

                //validate resource
                if ($this->validate_resource($resource)){
                    $resource_id=$this->insert($resource);
                    $output['added']++;
                }
            }
        }    
        
        return $output;
	}


	function normalize_filename($filename)
	{		
		//check filenam is URL?
		if (!is_url($filename))
		{
			//replace dots with underscores
			$filename=$this->replace_dots_with_underscores($filename);

			//clean file paths
			$filename=unix_path($filename);
			
			//keep only the filename, remove path
			$filename = basename($filename);
			
			//apply CodeIgniter's filename sanitization
			$filename = $this->security->sanitize_filename($filename);
		}

		return $filename;
	}

	/**
	 * 
	 * Replace dots with underscores in filename to match uploaded file
	 * 
	 */
	function replace_dots_with_underscores($filename)
	{
		if (is_url($filename)) {
			return $filename;
		}

		$ext_pos = strrpos($filename, '.');
		
		if ($ext_pos === FALSE) {
			// No extension, replace all dots
			return str_replace('.', '_', $filename);
		}

		$name_part = substr($filename, 0, $ext_pos);
		$ext_part = substr($filename, $ext_pos);
		
		// Replace dots only in the name part, keep extension intact
		return str_replace('.', '_', $name_part) . $ext_part;
	}


    /**
	* update external resource
	*
	*	resource_id		int
	* 	options			array
	**/
	function update($resource_id,$options)
	{
		//allowed fields
		$valid_fields=array(
			'sid',
			'dctype',
			'title',
			'subtitle',
			'author',
			'dcdate',
			'country',
			'language',
			'id_number',
			'contributor',
			'publisher',
			'rights',
			'description',
			'abstract',
			'toc',
			'subjects',
			'filename',
			'dcformat',
			'source_type',
			'bundle_type',
			'changed');

		//add date modified
		$options['changed']=date("U");
					
		if (isset($options['filename'])){
			$options['filename']=$this->normalize_filename($options['filename']);
		}

		if (isset($options['dctype'])){
			$dctype_code=$this->get_dctype_code_from_string($options['dctype']);
			$options['dctype']=$this->get_dctype_label_by_code($dctype_code);
		}
		if (isset($options['format'])){
			$options['dcformat']=$options['format'];
		}
		if (isset($options['dcformat']) && strpos((string) $options['dcformat'], '[') === false) {
			$options['dcformat'] = $this->get_dcformat_label_by_code($options['dcformat']);
		}
		
		$update_arr=array();

		//build update statement
		foreach($options as $key=>$value)
		{
			if (in_array($key,$valid_fields) )
			{
				$update_arr[$key]=$value;
			}
		}
		
		//update db
		$this->db->where('id', $resource_id);
		$result=$this->db->update('editor_resources', $update_arr); 
		
		return $result;		
	}
	
	
	/**
	* 
	*	Add external resource
	*
	**/
	function insert($options)
	{
		//allowed fields
		$valid_fields=array(
			'sid',
			'dctype',
			'title',
			'subtitle',
			'author',
			'dcdate',
			'country',
			'language',
			'id_number',
			'contributor',
			'publisher',
			'rights',
			'description',
			'abstract',
			'toc',
			'subjects',
			'filename',
			'dcformat',
			'source_type',
			'bundle_type',
			'changed');

		$options['changed']=date("U");

		//remove slash before the file path otherwise can't link the path to the file
		if (isset($options['filename'])){
			if (substr($options['filename'],0,1)=='/'){
				$options['filename']=substr($options['filename'],1,255);
			}
		}
		
		if (isset($options['dctype'])){
            $dctype_code=$this->get_dctype_code_from_string($options['dctype']);
            $options['dctype']=$this->get_dctype_label_by_code($dctype_code);
		}
		if (isset($options['format'])){
			$options['dcformat']=$options['format'];
		}
		if (isset($options['dcformat']) && strpos((string) $options['dcformat'], '[') === false) {
			$options['dcformat'] = $this->get_dcformat_label_by_code($options['dcformat']);
		}
		
		if (isset($options['filename'])){
			$options['filename']=$this->normalize_filename($options['filename']);
		}

		$data=array();

		//build update statement
		foreach($options as $key=>$value){
			if (in_array($key,$valid_fields)){
				$data[$key]=$value;
			}
		}

		$this->db->insert('editor_resources', $data); 		
		return $this->db->insert_id();
	}

    /**
	 * 
	 * 
	 * Return the dctype code from text
	 * 
	 * e.g. Document [doc/adm] will return doc/adm
	 * 
	 */
	function get_dctype_code_from_string($dctype)
	{
		preg_match_all("/\[([^\]]*)\]/", $dctype, $matches);
		$result= $matches[1];
		if ($result){
			return $result[0];
		}
		return $dctype;
	}

    /**
	* returns DC Types
	*
	*
	**/
	function get_dc_types()
	{
		$result= $this->db->get('dctypes')->result_array();

		$list=array();
		foreach($result as $row){
			$list[$row['title']]=$row['title'];
		}
		
		return $list;
	}


    /**
	 * 
	 * 
	 * Return the DCTYPE label by code
	 * 
	 * 
	 */
	function get_dctype_label_by_code($dctype)
	{
		$codes=array(
			'doc/adm'=>'Document, Administrative [doc/adm]',
			'doc/anl'=>'Document, Analytical [doc/anl]',
			'doc/oth'=>'Document, Other [doc/oth]',
			'doc/qst'=>'Document, Questionnaire [doc/qst]',
			'doc/ref'=>'Document, Reference [doc/ref]',
			'doc/rep'=>'Document, Report [doc/rep]',
			'doc/tec'=>'Document, Technical [doc/tec]',
			'aud'=>'Audio [aud]',
			'dat'=>'Database [dat]',
			'map'=>'Map [map]',
			'dat/micro'=>'Microdata File [dat/micro]',
			'pic'=>'Photo [pic]',
			'prg'=>'Program [prg]',
			'tbl'=>'Table [tbl]',
			'vid'=>'Video [vid]',
			'web'=>'Web Site [web]'
		);

		if(array_key_exists($dctype,$codes)){
			return $codes[$dctype];
		}
		
		return $dctype;
	}

	/**
	 * 
	 * 
	 * Return the dcformat label by code
	 * 
	 * 
	 */
	function get_dcformat_label_by_code($dcformat)
	{
		$codes=array(
			'application/x-compressed'=>'Compressed, Generic',
			'application/zip'=>'Compressed, ZIP',
			'application/x-cspro'=>'Data, CSPro',
			'application/dbase'=>'Data, dBase',
			'application/msaccess'=>'Data, Microsoft Access',
			'application/x-sas'=>'Data, SAS',
			'application/x-spss'=>'Data, SPSS',
			'application/x-stata'=>'Data, Stata',
			'text'=>'Document, Generic',
			'text/html'=>'Document, HTML',
			'application/msexcel'=>'Document, Microsoft Excel',
			'application/mspowerpoint'=>'Document, Microsoft PowerPoint',
			'application/msword'=>'Document, Microsoft Word',
			'application/pdf'=>'Document, PDF',
			'application/postscript'=>'Document, Postscript',
			'text/plain'=>'Document, Plain',
			'text/wordperfect'=>'Document, WordPerfect',
			'image/gif'=>'Image, GIF',
			'image/jpeg'=>'Image, JPEG',
			'image/png'=>'Image, PNG',
			'image/tiff'=>'Image, TIFF'
		);

		if(array_key_exists($dcformat,$codes)){
			return $codes[$dcformat] . ' ['.$dcformat.']';
		}
		
		return $dcformat;
	}


	/**
	 * Whether the client requested overwriting an existing resource that uses the same stored filename.
	 * Prefer JSON booleans true/false; multipart forms typically send strings "true"/"false" or "1"/"0".
	 * Legacy yes/no is still accepted.
	 *
	 * @param array $options Request fields (may contain overwrite)
	 * @return bool
	 */
	function overwrite_flag_is_true($options)
	{
		if (!isset($options['overwrite'])) {
			return false;
		}
		$v = $options['overwrite'];
		if (is_bool($v)) {
			return $v;
		}
		if (is_numeric($v)) {
			return ((float)$v) != 0.0;
		}
		$s = strtolower(trim((string)$v));
		if ($s === 'true' || $s === '1') {
			return true;
		}
		if ($s === 'false' || $s === '0' || $s === '') {
			return false;
		}
		if ($s === 'yes') {
			return true;
		}
		if ($s === 'no') {
			return false;
		}
		$f = filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		return $f === true;
	}


    /**
	 * 
	 * 
	 * Validate resource
	 * @options - array of resource fields
	 * 
	 **/
	function validate_resource($options,$is_new=true,$resource_id=null)
	{		
		$this->load->library("form_validation");
		$this->form_validation->reset_validation();
		$this->form_validation->set_data($options);
	
		//validate form input
		if(!$is_new){
		}

		//below rules only get applied if inserting a new record or filled in when updating a record
		if($is_new || (!$is_new && isset($options['dctype']) )) {
			$this->form_validation->set_rules('dctype', 'Resource Type', 'xss_clean|trim|max_length[100]|required');
			$this->form_validation->set_rules('title', 'Title', 'xss_clean|trim|max_length[255]|required');
			$this->form_validation->set_rules('url', 'URL', 'xss_clean|trim|max_length[255]');	
		}

        if ($this->form_validation->run() == TRUE){
			// Check if filename is already attached to another resource (unless overwrite=true)
			if (!empty($options['filename']) && !empty($options['sid'])) {
				$existing_resource = $this->check_filename_in_use($options['sid'], $options['filename'], $resource_id);
				if ($existing_resource) {
					if (!$this->overwrite_flag_is_true($options)) {
						$errors = array('filename' => "File '" . $options['filename'] . "' is already attached to resource: " . $existing_resource['title'] . " (ID: " . $existing_resource['id'] . ")");
						throw new ValidationException("VALIDATION_ERROR", $errors);
					}
				}
			}
			return TRUE;
		}
		
		//failed
		$errors=$this->form_validation->error_array();
		$error_str=$this->form_validation->error_array_to_string($errors);
		throw new ValidationException("VALIDATION_ERROR: ".$error_str, $errors);
	}


	/**
	 * 
	 * Return all files for the project
	 * 
	 */
    function files($sid) 
    {
        $this->load->helper("file"); 
        $project_folder=$this->Editor_model->get_project_folder($sid);
        $result=get_dir_recursive($project_folder,$make_relative_to=$project_folder);
        return $result['files'];        
    }


	/**
	 * 
	 * return project files as a nested tree
	 */
	function files_tree($sid) 
    {
        $this->load->helper("file");
        $project_folder=$this->Editor_model->get_project_folder($sid);
        $result=get_dir_recursive($project_folder,$make_relative_to=$project_folder);
        return $result['files'];        
    }

	/**
	 * 
	 * 
	 * Return all files with sizes
	 * 
	 * @details - true/false - return file details
	 * 
	 * 
	 */
	function files_with_sizes($sid,$details=false)
	{
		$this->load->helper("file");
		$project_folder=$this->Editor_model->get_project_folder($sid);
		$result=get_dir_size($project_folder,$details);
		return $result;        
	}


	function get_resource_file_by_name($sid,$filename)
	{
		$project_folder=$this->Editor_model->get_project_folder($sid);		
		$resource_file=$project_folder.'/documentation/'.$filename;

		return $resource_file;
	}


	/**
	 * 
	 * Return all files with info
	 * 
	 * 
	 */
	function files_summary($sid)
    {        
        $result['files']=$this->files($sid);

        $files=array();
        foreach($result['files'] as $file){
            $file_=explode("/",substr($file,1));
            if (count($file_)==1){
                $files["_"][]=$file_[0];
            }else{
                $files[$file_[0]][]=$file_[1];
            }            
        }

		/*if (is_array($files['data'])){
        	sort($files['data']);
		}*/

		// return $files;

		//external resources
        $resources=$this->select_all($sid,$fields=null);
        $resources_by_filename=[];
        foreach($resources as $resource){
            $resources_by_filename[$resource['filename']]=$resource;
        }

        if (isset($files['documentation'])){
            foreach($files['documentation'] as $key=>$file){				
                if (array_key_exists($file,$resources_by_filename)){
                    $files['documentation'][$key]=array(
                        'file'=>$file,
                        'resource'=>$resources_by_filename[$file]
                    );
                }else{
					$files['documentation'][$key]=array(
                        'file'=>$file,
                        'resource'=>false
                    );
				}
            }
        }

		$files['external_resources']=$resources;

		//data files
		$data_files=$this->Editor_datafile_model->select_all($sid);

		$data_files_by_name=array(); 
		if (is_array($data_files)){
			foreach($data_files as $key=>$file){
				$data_files_by_name[$file['file_name']]=$file;
			}
		}

		$files['data_files']=$data_files_by_name;

       return $files;
    }

	/**
	 * 
	 * Generate resources JSON and save to project folder
	 * 
	 */
	function write_json($sid)
	{
		$project=$this->Editor_model->get_basic_info($sid);
		$project_folder=$this->Editor_model->get_project_folder($sid);

		if (!$project_folder || !file_exists($project_folder)){
			throw new Exception("write_json::Project folder not found");
		}		

		$resources=$this->Editor_resource_model->select_all($sid,$fields=null);

		$remove_fields=array("sid","id");
		foreach($resources as $idx=>$resource){
			foreach($remove_fields as $f){
				if (isset($resources[$idx][$f])){
					unset($resources[$idx][$f]);
				}
			}
		}

		$filename=trim($project['idno'])!=='' ? trim($project['idno']) : nada_hash($project['id']);
		$filename.='.rdf.json';

		$path = $this->Editor_model->get_project_folder($sid);
		$resource_file=$path.'/'.$filename;

		$this->load->helper('file');
		safe_unlink_file($resource_file);

		file_put_contents($resource_file,json_encode($resources,JSON_PRETTY_PRINT));		
		return $resource_file;
	}


    function write_rdf($sid)
    {
		$project=$this->Editor_model->get_basic_info($sid);
        $path = $this->Editor_model->get_project_folder($sid);

		if (!$path || !file_exists($path)){
			throw new Exception("write_rdf::Project folder not found");
		}

		$filename=trim($project['idno'])!=='' ? trim($project['idno']) : nada_hash($project['id']);
		$filename.='.rdf';
		$resource_file=$path.'/'.$filename;

        $this->load->helper('file');
        safe_unlink_file($resource_file);

        $rdf_xml=$this->generate_rdf($sid);
		file_put_contents($resource_file,$rdf_xml);

        return $resource_file;
    }

    /**
     * 
     * Generate RDF xml file
     */
	function generate_rdf($id)
	{		
		$rows=$this->select_all($id);
		
		$line_br="\r\n";
		
		$rdf='<?xml version=\'1.0\' encoding=\'UTF-8\'?>'.$line_br;
		$rdf.='<rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/">'.$line_br;
		
		foreach($rows as $row)
		{
			$row=(object)$row;	
			$rdf.=sprintf('<rdf:Description rdf:about="%s">',htmlspecialchars($row->filename, ENT_QUOTES | ENT_XML1, 'UTF-8'));
			$rdf.='<rdf:label><![CDATA['.$row->title.']]></rdf:label>';
			$rdf.='<dc:title><![CDATA['.$row->title.']]></dc:title>';
			
			if (!empty($row->subtitle))
			{
				$rdf.='<dcterms:alternative><![CDATA['.$row->subtitle.']]></dcterms:alternative>';
			}
			if (!empty($row->id_number))
			{
				$rdf.='<dc:identifier><![CDATA['.$row->id_number.']]></dc:identifier>';
			}
			if ($row->author)
			{
				$rdf.='<dc:creator><![CDATA['.$row->author.']]></dc:creator>';
			}	
			if ($row->publisher)
			{			
				$rdf.='<dc:publisher><![CDATA['.$row->publisher.']]></dc:publisher>';
			}
			if ($row->contributor)
			{
				$rdf.='<dc:contributor><![CDATA['.$row->contributor.']]></dc:contributor>';
			}	
			if ($row->dcdate)
			{
				$rdf.='<dcterms:created>'.$row->dcdate.'</dcterms:created>';
			}	
			if ($row->dcformat)
			{
				$rdf.='<dc:format><![CDATA['.$row->dcformat.']]></dc:format>';
			}	
			if ($row->dctype)
			{
				$rdf.='<dc:type><![CDATA['.$row->dctype.']]></dc:type>';
			}	
			if ($row->country)
			{
				$rdf.='<dcterms:spatial><![CDATA['.$row->country.']]></dcterms:spatial>';
			}
			if (!empty($row->subjects))
			{
				$rdf.='<dc:subject><![CDATA['.$row->subjects.']]></dc:subject>';
			}	
			if ($row->description)
			{
				$rdf.='<dc:description><![CDATA['.$row->description.']]></dc:description>';							
			}	
			if ($row->toc)
			{
				$rdf.='<dcterms:tableOfContents><![CDATA['.$row->toc.']]></dcterms:tableOfContents>';
			}	
			if ($row->abstract)
			{
				$rdf.='<dcterms:abstract><![CDATA['.$row->abstract.']]></dcterms:abstract>';
			}
			$rdf.='</rdf:Description>'.$line_br;
		}
		$rdf.='</rdf:RDF>';
		
		return $rdf;
	}


	/**
	 * 
	 * Check if a file exists
	 * 
	 */
	function check_file_exists($sid,$documentation_type,$filename)
	{
		$project_folder=$this->Editor_model->get_project_folder($sid);
		$resource_file=$project_folder.'/'.$documentation_type.'/'.$this->normalize_filename($filename);

		if (file_exists($resource_file)){
			return true;
		}

		return false;
	}


	/**
	 * 
	 * Delete a file
	 * 
	 */
	function delete_file($sid,$documentation_type,$filename)
	{
		$this->Editor_model->check_project_editable($sid);

		$this->load->helper('file');

		if ($filename === null || trim((string) $filename) === '') {
			return false;
		}

		if (is_url($filename)) {
			return false;
		}

		$normalized = $this->normalize_filename($filename);
		if (!is_deletable_filename($normalized)) {
			log_message('error', 'delete_file: unsafe or empty filename sid=' . $sid);
			return false;
		}

		$documentation_type = trim(unix_path((string) $documentation_type), '/');
		$allowed_folders = array('documentation', 'data');
		if (!in_array($documentation_type, $allowed_folders, true)) {
			log_message('error', 'delete_file: invalid folder type: ' . $documentation_type);
			return false;
		}

		$this->load->model('Editor_files_model');
		try {
			return $this->Editor_files_model->delete_by_path($sid, $documentation_type . '/' . $normalized);
		} catch (Exception $e) {
			$msg = $e->getMessage();
			if ($msg === 'File not found' || $msg === 'Invalid file_path') {
				return false;
			}
			log_message('error', 'delete_file: ' . $msg . ' sid=' . $sid);
			return false;
		}
	}


	/**
	 * 
	 * Delete file by resource id
	 * 
	 */
	function delete_file_by_resource($sid,$resource_id)
	{
		$resource=$this->select_single($sid,$resource_id);

		if ($resource){
			$this->delete_file($sid,'documentation',$resource['filename']);
		}
	}


	function unzip_resource_file($sid,$resource_id)	
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

		$resource=$this->select_single($sid,$resource_id);

		if (!$resource || !$resource['filename']){
			throw new Exception("Resource not found or filename not set");
		}

		//get resource filename extension
		$ext=pathinfo($resource['filename'], PATHINFO_EXTENSION);

		//get file name without extension
		$filename=pathinfo($resource['filename'], PATHINFO_FILENAME);

		if ($ext!=='zip'){
			throw new Exception("Not a zip file");
		}
		
		$project_folder=$this->Editor_model->get_project_folder($sid);
		$resource_file=$project_folder.'/documentation/'.$resource['filename'];

		$this->load->library('Storage_guard');
		$this->storage_guard->extract_zip($resource_file, $project_folder.'/tmp/'.$filename);
		return true;
	}

	function unzip_file($sid,$file_name)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

		$file_name = ltrim((string) $file_name, '/\\');
		if ($file_name === '' || strpos($file_name, '..') !== false) {
			throw new Exception("Invalid file path");
		}

		$file_name = str_replace('\\', '/', $file_name);
		$file_parts = explode('/', $file_name);
		$root = isset($file_parts[0]) ? $file_parts[0] : '';

		if (!in_array($root, array('documentation', 'data'), true)) {
			throw new Exception("Invalid file path");
		}

		$project_folder = $this->Editor_model->get_project_folder($sid);
		$project_real = $project_folder ? realpath($project_folder) : false;
		if ($project_real === false) {
			throw new Exception("Project folder not found");
		}

		$allowed_dir = realpath($project_real . DIRECTORY_SEPARATOR . $root);
		if ($allowed_dir === false || !is_dir($allowed_dir)) {
			throw new Exception("File not found");
		}

		$file_path = realpath($project_real . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file_name));
		if ($file_path === false || !is_file($file_path)) {
			throw new Exception("File not found");
		}

		$allowed_prefix = $allowed_dir . DIRECTORY_SEPARATOR;
		if (strpos($file_path, $allowed_prefix) !== 0) {
			throw new Exception("Invalid file path");
		}

		$ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
		if ($ext !== 'zip') {
			throw new Exception("Not a zip file");
		}

		$basename_no_ext = basename(pathinfo($file_path, PATHINFO_FILENAME));
		$tmp_dir = $project_real . DIRECTORY_SEPARATOR . 'tmp';
		if (!is_dir($tmp_dir)) {
			@mkdir($tmp_dir, 0755, true);
		}
		$tmp_real = realpath($tmp_dir);
		if ($tmp_real === false) {
			throw new Exception("Failed to create temp folder");
		}
		$extract_to = $tmp_real . DIRECTORY_SEPARATOR . $basename_no_ext;

		$this->load->library('Storage_guard');
		$this->storage_guard->extract_zip($file_path, $extract_to);
		return true;
	}



	/**
	 * Picture shown in the image gallery: resource type contains "pic" and the file is a web image.
	 *
	 * @param int $sid
	 * @param int $resource_id
	 * @return bool
	 */
	function is_picture($sid,$resource_id)
	{
		$resource=$this->select_single($sid,$resource_id);
		if (!$resource || empty($resource['filename']) || empty($resource['dctype'])){
			return false;
		}

		$ext=strtolower(pathinfo($resource['filename'], PATHINFO_EXTENSION));
		return strpos($resource['dctype'],'pic')!==false
			&& in_array($ext, array('jpg','jpeg','png','gif','bmp','webp','svg'), true);
	}


	function download_resource($sid,$resource_id,$resource_type='documentation')
	{
		$resource=$this->select_single($sid,$resource_id);

		if (!$resource || !$resource['filename']){
			throw new Exception("Resource not found or filename not set");
		}

		$project_folder=$this->Editor_model->get_project_folder($sid);
		$resource_file=$project_folder.'/'.$resource_type.'/'.$resource['filename'];

		if (!file_exists($resource_file)){
			throw new Exception("File not found:" . $resource_file);
		}

		$ext=pathinfo($resource['filename'], PATHINFO_EXTENSION);
		$basename_no_ext=pathinfo($resource['filename'], PATHINFO_FILENAME);

		//download
		header('Content-Type: application/octet-stream');
		header('Content-Disposition: attachment; filename="'.$basename_no_ext.'.'.$ext.'"');
		header('Content-Length: ' . filesize($resource_file));
		readfile($resource_file);
		exit;
	}


	/**
	 * 
	 * Returns all resources and include full file paths
	 * 
	 */
	function select_all_with_path($sid)
	{
		$resources=$this->select_all($sid);
		foreach($resources as $idx=>$resource){
			if (isset($resource['filename']) && !is_url($resource['filename'])){
				$resources[$idx]['path']=$this->Editor_model->get_project_folder($sid).'/documentation/'.$resource['filename'];
			}else{
				$resources[$idx]['path']=null;
			}
		}
		return $resources;
	}



	/**
	 * 
	 * Return resource file information
	 * 
	 */
	function get_file_info($sid,$resource_id)
	{
		$resource=$this->select_single($sid,$resource_id);

		if (!$resource || !$resource['filename']){
			throw new Exception("Resource not found or filename not set");
		}

		$project_folder=$this->Editor_model->get_project_folder($sid);
		$resource_file=$project_folder.'/documentation/'.$resource['filename'];

		$file_exists=file_exists($resource_file);

		$result = [
			'filename'=>$resource['filename'],
			'full_path'=>$resource_file,
			'exists'=>$file_exists,
		];

		if ($file_exists){
			$result['size']=filesize($resource_file);
			$result['type']=mime_content_type($resource_file);
			$result['extension']=pathinfo($resource_file, PATHINFO_EXTENSION);
			$result['modified_date']=date("Y-m-d H:i:s", filemtime($resource_file));
		}

		return $result;
	}


	/**
	 * 
	 * Check if filename is already attached to another resource
	 * 
	 * @param $sid - Project ID
	 * @param $filename - Filename to check
	 * @param $current_resource_id - Current resource ID to exclude from check (for updates)
	 * @return array|false - Returns resource info if found, false otherwise
	 */
	function check_filename_in_use($sid, $filename, $current_resource_id = null)
	{
		if (empty($filename)) {
			return false;
		}

		$this->db->select('id, title, dctype');
		$this->db->where('sid', $sid);
		$this->db->where('filename', $filename);
		
		// Exclude current resource when updating
		if ($current_resource_id) {
			$this->db->where('id !=', $current_resource_id);
		}
		
		$result = $this->db->get('editor_resources')->row_array();
		return $result ? $result : false;
	}


}    