<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');


/**
 * 
 * 
 * Import partial metadata from XML or JSON
 * 
 *  - full or partial selected metadata
 * 
 * 
 */
class Editor_partial_import
{

	/**
	 * Constructor
	 */
	function __construct()
	{
		log_message('debug', "editor_partial_import Class Initialized.");
		$this->ci =& get_instance();

		$this->ci->load->model("Editor_model");
        $this->ci->load->model("Editor_datafile_model");
        $this->ci->load->model("Editor_variable_model");
        $this->ci->load->model("Editor_variable_groups_model");
	}
    
    /**
	 * 
	 * 	 
	 * import_options - [ "doc_desc", "study_desc", "data_files", "variable_info", "variable_categories", "variable_questions", "variable_weights", "variable_groups", "import_new_data" ]
	 * 
	 * 
	 */
	function import_ddi($sid, $ddi_path, $options=array(), $import_options=array())
	{
		//import new data files and variables. if set to false,
		//only update existing data files and variables. 
		//no new data files or variables will be created.		
		$import_new_data = in_array("import_new_data", $import_options);

		if (!$import_new_data){
			$import_new_data=true;
		}

		// Fail before anything is written: variable updates go through Variable_service,
		// which refuses locked and not-yet-upgraded projects.
		$this->ci->Editor_model->check_project_editable($sid);
		$this->ci->Editor_model->check_project_data_current($sid);

		$parser_params=array(
			'file_type'=>'survey',
			'file_path'=>$ddi_path
		);

		$this->ci->load->library('DDI2_import');
		$this->ci->load->library('Metadata_parser', $parser_params);

		$parser=$this->ci->metadata_parser->get_reader();
		$this->ci->Editor_model->assert_ddi_import_unique($ddi_path);
		$project_json=$this->ci->ddi2_import->transform_ddi_fields($parser->get_metadata_array());

		$project_db=$this->ci->Editor_model->get_row($sid);

		if (!is_array($project_db['metadata'])){
			$project_db['metadata']=(array)$project_db['metadata'];
		}		

		//remove doc_desc if not set
		if (in_array("document_description",$import_options)){
			if (isset($project_json['doc_desc'])){
				$project_db['metadata']['doc_desc']=$project_json['doc_desc'];
			}
		}

		if (in_array("study_description",$import_options)){
			if (isset($project_json['study_desc'])){
				$project_db['metadata']['study_desc']=$project_json['study_desc'];
			}
		}

		if (isset($project_json['doc_desc']) || isset($project_json['study_desc'])){
			//update project study level metadata
			$this->ci->Editor_model->update_project($type='survey',$sid,$project_db['metadata'],$validate=true);
		}

		//get list of data files: always read, because variables are matched to the
		//project's data files through it; data files themselves are only updated or
		//created when "data_files" is selected (FINDINGS F-35).
		$files=(array)$parser->get_data_files();
		$import_data_files=in_array("data_files",$import_options);
		$import_variables=$import_data_files || !empty(array_intersect(
			array("variable_info","variable_documentation","variable_categories","variable_questions","variable_weights"),
			$import_options
		));

		//check if data file is empty
		foreach($files as $idx =>$file){
			$is_null=true;
			foreach(array_keys($file) as $file_field){
				if(!empty($file[$file_field])){
					$is_null=false;
				}
			}
			if($is_null){
				//remove empty data file
				unset($files[$idx]);
			}
		}

		$data_files=array();
		foreach($files as $file){
			if(trim($file['id'])=='' && trim($file['file_id'])!='' ){
				$file['id']=$file['file_id'];
			}
			if (isset($data_files[$file['id']])) {
				throw new Exception('Duplicate file_id in DDI: ' . $file['id']);
			}
			$data_files[$file['id']]=array(
				'file_id'       =>$file['id'],
				'file_name'     =>str_replace(".NSDstat","",$file['filename']),
				'file_type'		=>$file['filetype'],
				'description'   =>$file['fileCont'],
				'case_count'    =>$file['caseQnty'],
				'var_count'     =>$file['varQnty'],
				'producer'      =>isset($file['filePlac']) ? $file['filePlac'] : null,
				'data_checks'   =>isset($file['dataChck']) ? $file['dataChck'] : null,
				'missing_data'  =>isset($file['dataMsng']) ? $file['dataMsng'] : null,
				'version'       =>isset($file['version']) ? $file['version'] : null,
				'notes'         =>isset($file['notes']) ? $file['notes'] : null
			);
		}

		if ($import_data_files){
			// import data files
			// - match by data file name
			// - if exists: update only the description field
			// - if not exists: create new data file entry (only if $import_new_data is true)

			foreach($data_files as $data_file){
				// Skip if file_name is empty
				if (empty($data_file['file_name'])) {
					continue;
				}

				// Check if data file exists
				$existing_file = $this->ci->Editor_datafile_model->data_file_by_name($sid, $data_file['file_name']);
				
				if ($existing_file) {
					// Update documentation fields for existing files
					$update_options = array(
						'description' => $data_file['description'],
						'producer' => $data_file['producer'],
						'data_checks' => $data_file['data_checks'],
						'missing_data' => $data_file['missing_data'],
						'version' => $data_file['version'],
						'notes' => $data_file['notes'],
					);
					try {
						$this->ci->Editor_datafile_model->update_by_filename($sid, $data_file['file_name'], $update_options);
					} catch (Exception $e) {
						log_message('error', "Failed to update data file '{$data_file['file_name']}': " . $e->getMessage());
						throw new Exception("Failed to update data file '{$data_file['file_name']}': " . $e->getMessage());
					}
				} else {
					// Only create new data file if $import_new_data is true
					if ($import_new_data) {
						// Create new data file entry
						$insert_options = array(
							'file_id' => $data_file['file_id'],
							'file_name' => $data_file['file_name'],
							'file_type' => $data_file['file_type'],
							'description' => $data_file['description'],
							'case_count' => $data_file['case_count'],
							'var_count' => $data_file['var_count'],
							'producer' => $data_file['producer'],
							'data_checks' => $data_file['data_checks'],
							'missing_data' => $data_file['missing_data'],
							'version' => $data_file['version'],
							'notes' => $data_file['notes'],
							'created_by' => isset($options['changed_by']) ? $options['changed_by'] : null,
							'changed_by' => isset($options['changed_by']) ? $options['changed_by'] : null,
						);
						try {
							$this->ci->Editor_datafile_model->insert($sid, $insert_options);
						} catch (Exception $e) {
							log_message('error', "Failed to create data file '{$data_file['file_name']}': " . $e->getMessage());
							throw new Exception("Failed to create data file '{$data_file['file_name']}': " . $e->getMessage());
						}
					} else {
						// Skip creating new data file when $import_new_data is false
						log_message('debug', "Skipping creation of new data file '{$data_file['file_name']}' - import_new_data is false");
					}
				}
			}
		}

        //import variables
		// - match data files by file name
		// - if exists: update variable metadata based on import options
		// - if not exists: create new variable entry (only if $import_new_data is true)
		// - "variable_info", "variable_categories", "variable_questions", "variable_weights"

		//list with file name as key and fid as value
		$db_datafiles_names_map=$this->ci->Editor_datafile_model->file_id_name_list($sid);


		$this->ci->load->library('DDI_Utils');
		$variable_iterator=$import_variables ? $parser->get_variable_iterator() : array();
		$variable_warnings=array();

		foreach($variable_iterator as $var_obj)
        {
			if (!$var_obj){
				continue;
			}

            $base_variable=$var_obj->get_metadata_array();

			// Skip if variable name is empty
			if (empty($base_variable['name'])) {
				continue;
			}

			// DDI 2.x @files is IDREFS (whitespace-separated list). Fan out one
			// variable row per referenced file so per-file lookups continue to work.
			$file_id_tokens=DDI_Utils::split_file_ids($base_variable['file_id']);

			if (empty($file_id_tokens)){
				$variable_warnings[]=array(
					'vid'   => isset($base_variable['vid']) ? $base_variable['vid'] : '',
					'name'  => $base_variable['name'],
					'files' => $base_variable['file_id'],
					'message' => 'Variable has no @files attribute; not imported.'
				);
				continue;
			}

			$inserted_tokens=array();
			$unknown_tokens=array();

			foreach($file_id_tokens as $fid_token){
				if (!isset($data_files[$fid_token])){
					$unknown_tokens[]=$fid_token;
					continue;
				}

				$variable=$base_variable;
				$variable['file_id']=$fid_token;
				$variable['fid']=$fid_token;

				$this->ci->load->library('ImportJsonMetadata');
				$this->ci->importjsonmetadata->sanitize_variable_categories_for_import($variable);

				//update variable info
				// - match by variable name
				// - match by data file name [ db requires fid, get fid from db using data_file_name]

				//data file name
				$data_file_name=$data_files[$fid_token]['file_name'];

				//get variable from db
				$variable_db=$this->ci->Editor_variable_model->get_variable_by_filename($sid,$data_file_name,$variable['name']);

				$variable['var_catgry_labels']=$this->get_variable_category_value_labels($variable);

				// Populate var_invalrng.values from categories with is_missing=1 or missing='Y'
				if (isset($variable['var_catgry']) && is_array($variable['var_catgry'])) {
					$missing_values = array();
					foreach($variable['var_catgry'] as $cat) {
						if (isset($cat['is_missing']) &&
							($cat['is_missing'] == '1' || $cat['is_missing'] == 'Y' || $cat['is_missing'] == 1)) {
							if (isset($cat['value']) && $cat['value'] !== null && $cat['value'] !== '') {
								$missing_values[] = (string)$cat['value'];
							}
						}
					}
					// Merge with var_invalrng: codes without a category row and ranges must stay.
					if (!isset($variable['var_invalrng']) || !is_array($variable['var_invalrng'])) {
						$variable['var_invalrng'] = array('values' => array());
					}
					$existing = isset($variable['var_invalrng']['values']) && is_array($variable['var_invalrng']['values'])
						? array_map('strval', $variable['var_invalrng']['values']) : array();
					$variable['var_invalrng']['values'] = array_values(array_unique(array_merge($existing, $missing_values)));

					// Remove is_missing from categories
					foreach($variable['var_catgry'] as &$cat) {
						if (isset($cat['is_missing'])) {
							unset($cat['is_missing']);
						}
					}
					unset($cat);
				}

				if ($variable_db) {
					// Update only what the selected options cover; statistics, frequencies and
					// every field the options leave out stay as they are (review P0-3).
					try {
						$this->update_existing_variable($sid, (int) $variable_db['uid'], $variable, $import_options);
						$inserted_tokens[]=$fid_token;
					} catch (Exception $e) {
						log_message('error', "Failed to update variable '{$variable['name']}': " . $e->getMessage());
						throw new Exception("Failed to update variable '{$variable['name']}': " . $e->getMessage());
					}
				} else {
					// Only create new variables when data files are imported too
					if ($import_new_data && $import_data_files) {
						// Create new variable
						$fid = isset($db_datafiles_names_map[$data_file_name]) ? $db_datafiles_names_map[$data_file_name] : null;
						if (!$fid) {
							log_message('error', "Data file '{$data_file_name}' not found in database for variable '{$variable['name']}'");
							continue;
						}

						// Generate new variable ID (server mint; unique per project)
						$this->ci->load->library('Variable_service');
						$new_vid = $this->ci->variable_service->mint_vid($sid);

						$var_wgt_ref = isset($variable['var_wgt_ref']) ? trim($variable['var_wgt_ref']) : '';
						unset($variable['var_wgt_ref']);

						$new_variable = array(
							'fid' => $fid,
							'vid' => $new_vid,
							'name' => $variable['name'],
							'labl' => isset($variable['labl']) ? $variable['labl'] : '',
							'field_dtype' => isset($variable['field_dtype']) ? $variable['field_dtype'] : 'numeric',
							'sort_order' => 0,
							'metadata' => $variable,
							'created_by' => isset($options['changed_by']) ? $options['changed_by'] : null,
							'changed_by' => isset($options['changed_by']) ? $options['changed_by'] : null,
						);

						try {
							$new_uid = $this->ci->Editor_variable_model->insert($sid, $new_variable);
							if ($var_wgt_ref !== '' && $new_uid) {
								$wgt_uid = $this->ci->Editor_variable_model->uid_by_vid($sid, $var_wgt_ref);
								if ($wgt_uid !== false) {
									$this->ci->Editor_variable_model->update($sid, $new_uid, array('var_wgt_id' => $wgt_uid));
								}
							}
							$inserted_tokens[]=$fid_token;
						} catch (Exception $e) {
							log_message('error', "Failed to create variable '{$variable['name']}': " . $e->getMessage());
							throw new Exception("Failed to create variable '{$variable['name']}': " . $e->getMessage());
						}
					} else {
						// Skip creating new variable when $import_new_data is false
						log_message('debug', "Skipping creation of new variable '{$variable['name']}' - new data is not imported");
					}
				}
			}

			if (count($file_id_tokens) > 1 && !empty($inserted_tokens)){
				$variable_warnings[]=array(
					'vid'   => isset($base_variable['vid']) ? $base_variable['vid'] : '',
					'name'  => $base_variable['name'],
					'files' => $base_variable['file_id'],
					'message' => 'Variable referenced multiple files; applied to: '.implode(', ', $inserted_tokens).'.'
				);
			}

			if (!empty($unknown_tokens)){
				$variable_warnings[]=array(
					'vid'   => isset($base_variable['vid']) ? $base_variable['vid'] : '',
					'name'  => $base_variable['name'],
					'files' => $base_variable['file_id'],
					'message' => 'Variable referenced unknown data file(s): '.implode(', ', $unknown_tokens).' (skipped for those files).'
				);
			}
		}


		if (in_array('variable_groups', $import_options)){
			$groups=$parser->get_variable_groups();
			$this->ci->Editor_variable_groups_model->import_from_interchange($sid, is_array($groups) ? $groups : array());
		}

		$this->ci->Editor_variable_model->ensure_unique_vids($sid);

		$this->ci->load->library('Variable_service');
		$weight_warnings = $this->ci->variable_service->sanitize_imported_weights($sid);
		if ($weight_warnings) {
			$variable_warnings = array_merge($variable_warnings, $weight_warnings);
		}

		$result=array();
		if (!empty($variable_warnings)){
			$result['variable_warnings']=$variable_warnings;
		}
		return $result;
	}

	/**
	 * Apply the selected parts of an imported DDI variable to an existing variable through
	 * Variable_service, so nothing the import does not cover is touched. Replaces the old
	 * blob merge (update_variable_metadata + full persist), which on upgraded projects
	 * started from an empty blob and wiped categories, statistics and documentation.
	 *
	 * - variable_info: label
	 * - variable_questions: pre-question, literal question, post-question, interviewer instructions
	 * - variable_documentation: universe, definition, concepts, notes, format, ... and the
	 *   missing-value declarations (codes and ranges are replaced). Min / max (var_valrng)
	 *   belong to the statistics and are not imported.
	 * - variable_weights: "is a weight" flag and the weight variable (by vid)
	 * - variable_categories: value labels are replaced by the imported labelled values;
	 *   descriptions of values that stay are kept
	 */
	function update_existing_variable($sid, $uid, array $variable, array $import_options)
	{
		$this->ci->load->library('Variable_service');
		$patch = array();
		$value = function ($key) use ($variable) {
			return isset($variable[$key]) ? $variable[$key] : '';
		};

		if (in_array("variable_info", $import_options)) {
			$patch['labl'] = $value('labl');
		}

		if (in_array("variable_questions", $import_options)) {
			$patch['var_qstn_preqtxt'] = $value('var_qstn_preqtxt');
			$patch['var_qstn_qstnlit'] = $value('var_qstn_qstnlit');
			$patch['var_qstn_postqtxt'] = $value('var_qstn_postqtxt');
			$patch['var_qstn_ivulnstr'] = isset($variable['var_qstn_ivulnstr']) ? $variable['var_qstn_ivulnstr']
				: (isset($variable['var_qstn_ivuinstr']) ? $variable['var_qstn_ivuinstr'] : '');
			$patch['var_forward'] = $value('var_forward');
			$patch['var_backward'] = $value('var_backward');
		}

		if (in_array("variable_documentation", $import_options)) {
			foreach (array('var_imputation', 'var_security', 'var_analysis_unit', 'var_universe',
				'var_txt', 'var_codinstr', 'var_concept', 'var_notes', 'var_derivation', 'var_std_catgry') as $key) {
				$patch[$key] = $value($key);
			}
			$patch['var_respunit'] = Editor_variable_model::var_respunit_value($variable);
			if (isset($variable['var_format']) && is_array($variable['var_format'])) {
				// Merge: the DDI carries type / format name only; keys it leaves empty
				// (dtype and schema from the data file) are kept.
				$current = $this->ci->variable_service->assemble_summary($uid);
				$format = isset($current['var_format']) && is_array($current['var_format']) ? $current['var_format'] : array();
				foreach ($variable['var_format'] as $k => $v) {
					if ($v !== null && $v !== '' && $v !== array()) {
						$format[$k] = $v;
					}
				}
				if ($format) {
					$patch['var_format'] = $format;
				}
			}
			$inval = isset($variable['var_invalrng']) && is_array($variable['var_invalrng']) ? $variable['var_invalrng'] : array();
			$patch['var_invalrng'] = array(
				'values' => isset($inval['values']) && is_array($inval['values']) ? $inval['values'] : array(),
				'ranges' => isset($inval['ranges']) && is_array($inval['ranges']) ? $inval['ranges'] : array(),
			);
		}

		if (in_array("variable_weights", $import_options)) {
			$patch['var_wgt'] = isset($variable['var_wgt']) ? (int) $variable['var_wgt'] : 0;
			$ref = isset($variable['var_wgt_ref']) ? trim($variable['var_wgt_ref']) : '';
			$wgt_uid = $ref !== '' ? $this->ci->Editor_variable_model->uid_by_vid($sid, $ref) : false;
			$patch['var_wgt_id'] = ($wgt_uid !== false) ? (int) $wgt_uid : 0;
		}

		if ($patch) {
			$this->ci->variable_service->update_documentation($sid, $uid, $patch, true);
		}

		if (in_array("variable_categories", $import_options)) {
			$row = $this->ci->Editor_variable_model->get_by_uid($uid, $sid);
			$dtype = isset($row['field_dtype']) ? $row['field_dtype'] : null;
			$labels = isset($variable['var_catgry_labels']) ? $variable['var_catgry_labels'] : $this->get_variable_category_value_labels($variable);
			$upsert = array();
			$keep = array();
			foreach ($labels as $cat) {
				$key = Variable_service::canonical_code($cat['value'], $dtype);
				if ($key === null) {
					continue;
				}
				$keep[$key] = true;
				$upsert[] = array('value' => $cat['value'], 'labl' => $cat['labl']);
			}
			$delete = array();
			foreach ($this->ci->Editor_variable_category_model->list_categories_all($uid) as $current) {
				if (!isset($keep[(string) $current['value']])) {
					$delete[] = $current['value'];
				}
			}
			if ($upsert || $delete) {
				$this->ci->variable_service->patch_categories($sid, $uid, array('upsert' => $upsert, 'delete' => $delete));
			}
		}
	}

	/**
	 *
	 *
	 * Update/merge variable metadata depending on the options
	 * @deprecated blob-era merge; existing variables now go through update_existing_variable()
	 *
	 */
	function update_variable_metadata($variable_db, $variable_import, $import_options)
	{
		//variable info - labl
		if (in_array("variable_info",$import_options)){
			$variable_db['labl']=$variable_import['labl'];
		}

		//variable categories - category value/labels
		if (in_array("variable_categories",$import_options)){
			$variable_db['var_catgry_labels']=$variable_import['var_catgry_labels'];
		}

		//variable questions - qstn
		if (in_array("variable_questions",$import_options)){
			$variable_db['var_qstn_preqtxt']=$variable_import['var_qstn_preqtxt'];
			$variable_db['var_qstn_qstnlit']=$variable_import['var_qstn_qstnlit'];
			$variable_db['var_qstn_postqtxt']=$variable_import['var_qstn_postqtxt'];
			$variable_db['var_qstn_ivulnstr'] = $variable_import['var_qstn_ivulnstr']
				?? $variable_import['var_qstn_ivuinstr']
				?? ($variable_db['var_qstn_ivulnstr'] ?? '');
			unset($variable_db['var_qstn_ivuinstr']);
			$variable_db['var_forward'] = $variable_import['var_forward'] ?? null;
			$variable_db['var_backward'] = $variable_import['var_backward'] ?? null;
		}

		//variable documentation - everything except questions, categories, and labl
		if (in_array("variable_documentation", $import_options)){
			//$variable_db['var_intrvl']=$variable_import['var_intrvl'];
			//$variable_db['var_dcml']=$variable_import['var_dcml'];
			$variable_db['var_imputation']=$variable_import['var_imputation'];
			$variable_db['var_security']=$variable_import['var_security'];
			$variable_db['var_respunit'] = Editor_variable_model::var_respunit_value($variable_import);
			unset($variable_db['var_resp_unit']);
			$variable_db['var_analysis_unit']=$variable_import['var_analysis_unit'];
			$variable_db['var_universe']=$variable_import['var_universe'];
			$variable_db['var_txt']=$variable_import['var_txt'];
			$variable_db['var_codinstr']=$variable_import['var_codinstr'];
			$variable_db['var_derivation'] = $variable_import['var_derivation'] ?? null;
			$variable_db['var_std_catgry'] = $variable_import['var_std_catgry'] ?? null;
			$variable_db['var_concept']=$variable_import['var_concept'];
			$variable_db['var_format']=$variable_import['var_format'];
			$variable_db['var_notes']=$variable_import['var_notes'];
			$variable_db['var_valrng']=$variable_import['var_valrng'];
			$variable_db['var_invalrng']=$variable_import['var_invalrng'];			
		}

		//variable weights: var_wgt = 0/1 (is this variable the weight)
		if (in_array("variable_weights", $import_options)){
			$variable_db['var_wgt'] = isset($variable_import['var_wgt']) ? (int)$variable_import['var_wgt'] : 0;
		}

		return $variable_db;
	}


	/** 
	 * 
	 * return variable category value/labels 
	 * 
	 * */
	function get_variable_category_value_labels($variable)
	{
		$var_catgry_labels=[];
		if (!isset($variable['var_catgry'])){
			return $var_catgry_labels;
		}

		// var_catgry carries observed values as well as labelled ones; only the labelled
		// entries are value labels.
		foreach($variable['var_catgry'] as $catgry)
		{
			if (!isset($catgry['value'])){
				continue;
			}
			$labl=isset($catgry['labl']) ? trim((string)$catgry['labl']) : '';
			if ($labl===''){
				continue;
			}
			$row=array(
				'value'=>$catgry['value'],
				'labl'=>$catgry['labl']
			);
			if (isset($catgry['txt']) && trim((string) $catgry['txt']) !== '') {
				$row['txt']=$catgry['txt'];
			}
			$var_catgry_labels[]=$row;
		}

		return $var_catgry_labels;
	}    

}


