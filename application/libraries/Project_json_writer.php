<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

class Project_json_writer
{
	private $uid_vid_cache = null;
		
	/**
	 * Constructor
	 */
	function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_model');
		$this->ci->load->model('Editor_template_model');
		$this->ci->load->model('Editor_datafile_model');
		$this->ci->load->model('Editor_variable_model');
		$this->ci->load->library('schema_util');
	}


	/**
	 * 
	 * Export project metadata as JSON
	 * 
	 * @param int $sid - Survey ID
	 * @param array options - Options
	 * 	- exclude_private_fields - Exclude private fields
	 *  - inc_ext_resources - include external resources
	 *  - inc_adm_meta -include admin metadata
	 * 
	 */
	function download_project_json($sid, $options=array())
	{		
		$json_path=$this->generate_project_json($sid, $options);

		//download json
		if(file_exists($json_path)){
			header("Content-type: application/json; charset=utf-8");
			$stdout = fopen('php://output', 'w');			
			$fh = fopen($json_path, 'r');
			stream_copy_to_stream($fh, $stdout);
			fclose($fh);
			fclose($stdout);
		}
	}

	/**
	 * Export metadata for a single data file and its variables as JSON and stream as download.
	 * 
	 * Filename: {file_name}_metadata.json
	 * Structure: { "datafile": {...}, "variables": [...] } (same shape as project JSON subset).
	 *
	 * @param int $sid Project ID
	 * @param string $file_id Data file ID (e.g. F1)
	 */
	function download_datafile_metadata_json($sid, $file_id)
	{
		$this->ci->load->model('Editor_model');
		$this->ci->Editor_model->check_project_data_current((int) $sid);
		$datafile =$this->ci->Editor_datafile_model->data_file_by_id($sid, $file_id);
		if (!$datafile) {
			throw new Exception("Data file not found: " . $file_id);
		}

		$this->ci->Editor_variable_model->ensure_unique_vids($sid);

		$exclude_fields = array(
			'id',
			'sid',
			'file_physical_name',
			'store_data',
			'source_status',
			'source_upload_filename',
			'source_attached_at',
			'source_attached_by',
			'created',
			'changed',
			'created_by',
			'changed_by'
		);
		foreach ($exclude_fields as $field) {
			if (array_key_exists($field, $datafile)) {
				unset($datafile[$field]);
			}
		}

		$writer = $this;
		$variables_generator = function () use ($sid, $file_id, $writer) {
			$writer->uid_vid_cache = $writer->ci->Editor_variable_model->uid_vid_list($sid);
			try {
				$offset = 0;
				$batch = 200;
				$writer->ci->load->library('Variable_service');
				do {
					$writer->ci->db->select('uid');
					$writer->ci->db->where('sid', (int)$sid);
					$writer->ci->db->where('fid', $file_id);
					$writer->ci->db->order_by('sort_order, uid');
					$writer->ci->db->limit($batch, $offset);
					$id_rows = $writer->ci->db->get('editor_variables')->result_array();
					$uids = array();
					foreach ($id_rows as $id_row) {
						$uids[] = (int) $id_row['uid'];
					}
					$assembled = $uids ? $writer->ci->variable_service->assembleMany($uids) : array();
					$rows = array();
					foreach ($uids as $uid) {
						if (!isset($assembled[$uid])) {
							continue;
						}
						$meta = $assembled[$uid];
						$rows[] = array(
							'uid' => $uid,
							'sid' => (int) $sid,
							'fid' => $file_id,
							'name' => isset($meta['name']) ? $meta['name'] : '',
							'labl' => isset($meta['labl']) ? $meta['labl'] : '',
							'metadata' => $meta,
						);
					}
					foreach ($rows as $row) {
						$transformed = $writer->transform_variable($row);
						yield $transformed['metadata'];
					}
					$offset += $batch;
				} while (count($rows) === $batch);
			} finally {
				$writer->uid_vid_cache = null;
			}
		};

		$output = array(
			'datafile' => $datafile,
			'variables' => $variables_generator
		);

		$file_name = isset($datafile['file_name']) ? $datafile['file_name'] : $file_id;
		$safe_filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $file_name) . '_metadata.json';

		header("Content-type: application/json; charset=utf-8");
		header('Content-Disposition: attachment; filename="' . $safe_filename . '"');
		$encoder = new \Violet\StreamingJsonEncoder\StreamJsonEncoder($output, null);
		$encoder->encode();
	}

	/**
	 * 
	 * Remove private fields from JSON
	 * 
	 */
	function json_remove_private_fields($sid,&$json)
	{
		//load project template
		$template=$this->ci->Editor_template_model->get_project_template($sid);
		
		$output=array();
		$this->walk_template($template['template']['items'], $output);

		foreach($output as $private_field){
			array_unset_value($json, $private_field, $glue = '.');
		}

		return $json;
	}
	

	/**
	 * 
	 * Walk template and get private fields
	 * 	 
	 */
	function walk_template($items, &$output)
	{		
		foreach($items as $key=>$item){
			$is_private=isset($item['is_private']) ? $item['is_private'] : false;

			if ($is_private){
				$output[]=$item['key'];
			}

			/*if (isset($item['props'])){
				$this->walk_template_props($item['props'], $item_path=$item['key'], $metadata);
			}*/

			if (isset($item['items'])){
				$this->walk_template($item['items'], $output);
			}
		}
	}

	/*function walk_template_props($props, $item_path, &$metadata)
	{
		foreach($props as $key=>$prop){

			$is_private=isset($prop['is_private']) ? $prop['is_private'] : false;

			if ($is_private){
				echo "Key: ".$prop['prop_key']. " - " . $is_private  .$item_path.'.*.'.$prop['key']. "\n";
			}

			if (isset($prop['props'])){
				$this->walk_template_props($prop['props'], $item_path.'.*.'.$prop['key'], $metadata);
			}
			//echo "Prop: ".$prop['key']. "\n";
		}
	}*/



	/**
	 * 
	 * Generete project JSON
	 * 
	 * @param int $sid - Survey ID
	 * @param array options - Options
	 * 	- exclude_private_fields - Exclude private fields
	 *  - external_resources - include external resources
	 *  - admin_metadata -include admin metadata
	 *  - indicator_notes - include indicator data notes (indicator/timeseries only)
	 * 
	 */
	function generate_project_json($sid, $options=array())
	{
		set_time_limit(0);
		$this->ci->load->model('Editor_model');
		$this->ci->Editor_model->check_project_data_current((int) $sid);
		$exclude_private_fields=isset($options['exclude_private_fields']) ? $options['exclude_private_fields'] : 0;
		$external_resources=[];
		$admin_metadata=[];

		$project=$this->ci->Editor_model->get_row($sid);
		$project_folder=$this->ci->Editor_model->get_project_folder($sid);

		if (!$project_folder || !file_exists($project_folder)){
			throw new Exception("download_project_json::Project folder not found");
		}

		$filename=trim((string)$project['idno'])!=='' ? trim($project['idno']) : nada_hash($project['id']);
		$output_file=$project_folder.'/'.$filename.'.json';

		$fp = fopen($output_file, 'w');

		$metadata=(array)$project['metadata'];

		//remove fields
		$remove_fields=array('created','changed','created_by','changed_by');
		foreach($remove_fields as $field){
			unset($metadata[$field]);
		}

		// Binding-only fields (stored in metadata for convenience; not part of timeseries schema export)
		if (in_array($project['type'], array('indicator', 'timeseries'))) {
			unset($metadata['indicator_id_value']);
		}

		if ($exclude_private_fields==1){
			$this->json_remove_private_fields($sid,$metadata);
		}
		
		//external resources
		if (isset($options['external_resources']) && $options['external_resources']==1){
			$this->ci->load->model('Editor_resource_model');
			$metadata['external_resources']=$this->ci->Editor_resource_model->select_all($sid);
		}

		if (isset($options['admin_metadata']) && $options['admin_metadata']==1){
			$this->ci->load->model("Admin_metadata_model");
			
			$user_id=null;
			if(isset($options['user_id'])){
				$user_id=$options['user_id'];
			}
			else{
				$user_id=-1;				
			}

			$metadata['admin_metadata']=$this->ci->Admin_metadata_model->get_project_metadata($sid, $metadata_type_id=null, $output_format='', $user_id);
		}

		array_remove_empty($metadata);

		//get schema version and ID
		$schema_info=$this->ci->schema_util->get_schema_version_info($project['type']);

		if (!$schema_info){
			throw new Exception("download_project_json::Schema info not found");
		}

		$basic_info=array(
			'schema'=>$schema_info['$id'],
			'schema_version'=>$schema_info['version'],
			'type'=>$project['type'],
			'idno'=>$project['idno'],
			'changed'=>$project['changed'],
			'changed_utc'=> $project['changed'] != '' ? date('c', ($project['changed'])) : '',
			'created'=>$project['created'],			
			'created_utc'=> date('c', ($project['created'])),
			'created_by'=>$project['created_by'],			
			'changed_by'=>$project['changed_by']
		);
		
		$output=array_merge($basic_info, $metadata );

		// F-50: never leak a stale project-level variables array from editor_projects.metadata
		// (visible with exclude_variables=1, and wrong content if left in place).
		unset($output['variables']);

		$exclude_variables=isset($options['exclude_variables']) ? (int)$options['exclude_variables'] : 0;

		if(in_array($project['type'], ['survey', 'microdata'])){
			$this->ci->Editor_variable_model->ensure_unique_vids($sid);

			$output['data_files'] = function () use ($sid) {
				$files=$this->ci->Editor_datafile_model->select_all($sid, $include_file_info=false);
				if ($files){
					foreach($files as $file){
						unset($file['id']);
						unset($file['sid']);
						yield $file;
					}
				}
			};

			if (!$exclude_variables) {
				//pre-load UID->VID mapping
				$this->uid_vid_cache = $this->ci->Editor_variable_model->uid_vid_list($sid);

				$output['variables'] = function () use ($sid) {
					foreach($this->ci->Editor_variable_model->chunk_reader_generator($sid) as $variable){
						$variable=$this->transform_variable($variable);
						yield $variable['metadata'];
					}
				};
			}

			if ($this->uid_vid_cache === null) {
				$this->uid_vid_cache = $this->ci->Editor_variable_model->uid_vid_list($sid);
			}
			$this->ci->load->model('Editor_variable_groups_model');
			$this->ci->load->library('Variable_groups_tree');
			$tree = $this->ci->Editor_variable_groups_model->select_all($sid);
			$output['variable_groups'] = Variable_groups_tree::flatten_for_export($tree, $this->uid_vid_cache);

			// Links between data files (own table). Never from stored project metadata.
			unset($output['data_relationships']);
			$this->ci->load->model('Editor_data_relationships_model');
			$relationships = $this->ci->Editor_data_relationships_model->get_all_resolved($sid);
			if ($relationships) {
				$output['data_relationships'] = $relationships;
			}
		}
		
		if($project['type']=='geospatial'){
			// Merge feature catalogue metadata from project-level and database
			$this->ci->load->library('Geospatial_metadata_writer');
			$merged_feature_catalogue = $this->ci->geospatial_metadata_writer->get_merged_feature_catalogue($sid);
			
			if (!empty($merged_feature_catalogue)) {
				if (!isset($output['description'])) {
					$output['description'] = array();
				}
				$output['description']['feature_catalogue'] = $merged_feature_catalogue;
			}
		}

		// Indicator/timeseries: export global DSD reference when bound
		if (in_array($project['type'], array('indicator', 'timeseries'))) {
			$this->ci->load->library('Indicator_util');
			$ds_fields = $this->ci->indicator_util->get_data_structure_export_fields($sid);
			foreach ($ds_fields as $k => $v) {
				$output[$k] = $v;
			}

			if (isset($options['indicator_notes']) && (int) $options['indicator_notes'] === 1) {
				$notes = $this->export_indicator_notes($sid);
				if (!empty($notes)) {
					$output['indicator_notes'] = $notes;
				}
			}
		}
		
		$encoder = new \Violet\StreamingJsonEncoder\StreamJsonEncoder(
			$output,
			function ($json) use ($fp) {
				fwrite($fp, $json);
			}
		);
		//$encoder->setOptions(JSON_PRETTY_PRINT);
		$encoder->encode();
		fclose($fp);
		
		return $output_file;
	}

	/**
	 * Count value categories stored on a variable (max of var_catgry and var_catgry_labels).
	 */
	/**
	 * Indicator data notes for export: writable fields only (no id, sid or audit fields).
	 * dims is an object of dimension => list of codes; {} for a note on all data,
	 * null for a note attached through the data's footnote column.
	 *
	 * @param int $sid
	 * @return array
	 */
	function export_indicator_notes($sid)
	{
		$this->ci->load->model('Indicator_notes_model');
		$out = array();
		foreach ($this->ci->Indicator_notes_model->get_all($sid) as $n) {
			$out[] = array(
				'note_idno' => $n['note_idno'],
				'type' => $n['type'],
				'note' => $n['note'],
				'dims' => is_array($n['dims']) ? (object) $n['dims'] : null,
				'time_from' => $n['time_from'],
				'time_to' => $n['time_to'],
				'source' => $n['source'],
				'sort_order' => $n['sort_order'],
			);
		}
		return $out;
	}

	public static function count_variable_categories($metadata)
	{
		if (!is_array($metadata)) {
			return 0;
		}
		$n = 0;
		if (isset($metadata['var_catgry']) && is_array($metadata['var_catgry'])) {
			$n = max($n, count($metadata['var_catgry']));
		}
		if (isset($metadata['var_catgry_labels']) && is_array($metadata['var_catgry_labels'])) {
			$n = max($n, count($metadata['var_catgry_labels']));
		}
		return $n;
	}

	/**
	 * Category description from the assembled category, then from the label row.
	 */
	private function category_txt(array $cat, array $fallback = array())
	{
		foreach (array($cat, $fallback) as $row) {
			if (isset($row['txt']) && trim((string) $row['txt']) !== '') {
				return (string) $row['txt'];
			}
		}
		return '';
	}


	function transform_variable($variable, $options=array())
	{		
		$sid=(int)$variable['sid'];
		unset($variable['metadata']['uid']);
		unset($variable['metadata']['sid']);
		// Use name and label from DB column for export (not from metadata)
		if (isset($variable['name'])) {
			$variable['metadata']['name'] = $variable['name'];
		}
		if (array_key_exists('labl', $variable)) {
			$variable['metadata']['labl'] = $variable['labl'];
		}

		// Read var_catgry_labels from metadata
		$raw_labels = isset($variable['metadata']['var_catgry_labels'])
			? $variable['metadata']['var_catgry_labels']
			: (isset($variable['var_catgry_labels']) ? $variable['var_catgry_labels'] : array());
		$var_catgry_labels = is_array($raw_labels) ? $raw_labels : (array)$raw_labels;
		// Ensure sequential array for iteration
		$var_catgry_labels = array_values($var_catgry_labels);

		// Build lookup from full var_catgry (freq/stats rows may include e.g. Stata Sysmiss not in var_catgry_labels)
		$catgry_by_value = array();
		if (isset($variable['metadata']['var_catgry']) && is_array($variable['metadata']['var_catgry'])) {
			foreach ($variable['metadata']['var_catgry'] as $cat) {
				if (isset($cat['value'])) {
					$catgry_by_value[(string)$cat['value']] = $cat;
				}
			}
		}

		$missing_values = array();
		if (isset($variable['metadata']['var_invalrng']['values']) && is_array($variable['metadata']['var_invalrng']['values'])) {
			$missing_values = array_map('strval', $variable['metadata']['var_invalrng']['values']);
		}
		// Categories may carry is_missing (e.g. DDI import) before var_invalrng was synced — include those codes for export
		foreach ($catgry_by_value as $value_key => $cat) {
			if (!isset($cat['is_missing'])) {
				continue;
			}
			$im = $cat['is_missing'];
			if ($im === '1' || $im === 1 || $im === 'Y' || $im === true) {
				if (!in_array((string)$value_key, $missing_values, true)) {
					$missing_values[] = (string)$value_key;
				}
			}
		}

		// Replace var_catgry using var_catgry_labels for value/label order, then append any extra rows from var_catgry
		if (count($var_catgry_labels) > 0) {
			$export_catgry = array();
			foreach ($var_catgry_labels as $label_item) {
				$label_item = is_array($label_item) ? $label_item : (array)$label_item;
				if (!array_key_exists('value', $label_item)) {
					continue;
				}
				$value_str = (string)$label_item['value'];
				$label = isset($label_item['labl']) ? $label_item['labl'] : '';
				$is_missing = in_array($value_str, $missing_values, true) ? '1' : '0';
				$stats = array();
				if (isset($catgry_by_value[$value_str]['stats']) && is_array($catgry_by_value[$value_str]['stats'])) {
					$stats = $catgry_by_value[$value_str]['stats'];
				}
				$row = array(
					'value' => $value_str,
					'labl' => $label,
					'is_missing' => $is_missing,
					'stats' => $stats
				);
				$txt = $this->category_txt(
					isset($catgry_by_value[$value_str]) ? $catgry_by_value[$value_str] : array(),
					$label_item
				);
				if ($txt !== '') {
					$row['txt'] = $txt;
				}
				$export_catgry[] = $row;
			}
			$exported_value_keys = array();
			foreach ($export_catgry as $row) {
				if (isset($row['value'])) {
					$exported_value_keys[(string)$row['value']] = true;
				}
			}
			foreach ($catgry_by_value as $value_key => $cat) {
				if (isset($exported_value_keys[$value_key])) {
					continue;
				}
				$label_extra = isset($cat['labl']) ? $cat['labl'] : '';
				$is_missing_extra = in_array($value_key, $missing_values, true) ? '1' : '0';
				$stats_extra = isset($cat['stats']) && is_array($cat['stats']) ? $cat['stats'] : array();
				$row = array(
					'value' => $value_key,
					'labl' => $label_extra,
					'is_missing' => $is_missing_extra,
					'stats' => $stats_extra
				);
				$txt = $this->category_txt($cat);
				if ($txt !== '') {
					$row['txt'] = $txt;
				}
				$export_catgry[] = $row;
			}
			$variable['metadata']['var_catgry'] = $export_catgry;
		} elseif (count($catgry_by_value) > 0) {
			$export_catgry = array();
			foreach ($catgry_by_value as $value_key => $cat) {
				$label_extra = isset($cat['labl']) ? $cat['labl'] : '';
				$is_missing_extra = in_array($value_key, $missing_values, true) ? '1' : '0';
				$stats_extra = isset($cat['stats']) && is_array($cat['stats']) ? $cat['stats'] : array();
				$row = array(
					'value' => $value_key,
					'labl' => $label_extra,
					'is_missing' => $is_missing_extra,
					'stats' => $stats_extra
				);
				$txt = $this->category_txt($cat);
				if ($txt !== '') {
					$row['txt'] = $txt;
				}
				$export_catgry[] = $row;
			}
			$variable['metadata']['var_catgry'] = $export_catgry;
		} else {
			unset($variable['metadata']['var_catgry']);
		}

		// Capture invd before sum_stats_options may remove it from the export
		$invd_count_for_sysmiss = $this->extract_positive_invd(
			isset($variable['metadata']['var_sumstat']) && is_array($variable['metadata']['var_sumstat'])
				? $variable['metadata']['var_sumstat'] : array()
		);

		//process summary statistics
		$sum_stats_options = isset($variable['metadata']['sum_stats_options']) ? $variable['metadata']['sum_stats_options'] : [];
		$sum_stats_enabled_list=[];
		foreach($sum_stats_options as $option=>$value){
			if ($value===true || $value==1){
				$sum_stats_enabled_list[]=$option;
			}
		}

		//handle summary statistics - filter by enabled options when set; otherwise keep all (e.g. for microdata with no sum_stats_options in DB)
		if (isset($variable['metadata']['var_sumstat']) && is_array($variable['metadata']['var_sumstat']) ){
			if (count($sum_stats_enabled_list) > 0){
				foreach($variable['metadata']['var_sumstat'] as $idx=>$sumstat){
					if (!in_array($sumstat['type'], $sum_stats_enabled_list)){
						unset($variable['metadata']['var_sumstat'][$idx]);
					}
				}
			}
			foreach ($variable['metadata']['var_sumstat'] as $idx => $sumstat) {
				if (!isset($sumstat['value']) || $sumstat['value'] === '' || $sumstat['value'] === 'None') {
					unset($variable['metadata']['var_sumstat'][$idx]);
				}
			}
			// when no options are set (missing or all false): keep all summary statistics in export
			$variable['metadata']['var_sumstat'] = array_values((array)$variable['metadata']['var_sumstat']);
		}

		//value ranges [counts, min, max] - filter min/max only when options are set; otherwise keep all
		if (isset($variable['metadata']['var_valrng']['range']) && is_array($variable['metadata']['var_valrng']['range']) ){
			if (count($sum_stats_enabled_list) > 0){
				foreach($variable['metadata']['var_valrng']['range'] as $range_key=>$range){
					if (!in_array($range_key, array("min", "max"))){
						continue;
					}
					if (!in_array($range_key, $sum_stats_enabled_list)){
						unset($variable['metadata']['var_valrng']['range'][$range_key]);
					}
				}
			}
		}

		// System missing row: the stored count when known (stats service / import), else invd
		// minus the cases already listed under declared missing codes — never invd alone,
		// which double counts them (FINDINGS F-09).
		$sysmiss_count = null;
		if (isset($variable['metadata']['sysmiss_count']) && is_numeric($variable['metadata']['sysmiss_count'])) {
			$sysmiss_count = (int) $variable['metadata']['sysmiss_count'];
		} elseif ($invd_count_for_sysmiss !== null) {
			$declared = 0;
			foreach (isset($variable['metadata']['var_catgry']) && is_array($variable['metadata']['var_catgry']) ? $variable['metadata']['var_catgry'] : array() as $cat) {
				if (empty($cat['is_missing']) || $cat['is_missing'] === '0' || strcasecmp((string) $cat['value'], 'Sysmiss') === 0) {
					continue;
				}
				foreach (isset($cat['stats']) && is_array($cat['stats']) ? $cat['stats'] : array() as $st) {
					if (isset($st['type']) && $st['type'] === 'freq' && empty($st['wgtd']) && is_numeric($st['value'])) {
						$declared += (int) $st['value'];
					}
				}
			}
			$sysmiss_count = max(0, (int) $invd_count_for_sysmiss - $declared);
		}
		unset($variable['metadata']['sysmiss_count']);

		if ($sysmiss_count !== null && $sysmiss_count > 0
			&& $this->var_intrvl_allows_sysmiss_category($variable['metadata'])) {
			if (!isset($variable['metadata']['var_catgry']) || !is_array($variable['metadata']['var_catgry'])) {
				$variable['metadata']['var_catgry'] = array();
			}
			if (!$this->var_catgry_has_sysmiss_value($variable['metadata']['var_catgry'])) {
				$variable['metadata']['var_catgry'][] = array(
					'value' => 'Sysmiss',
					'labl' => '',
					'stats' => array(array('type' => 'freq', 'value' => $sysmiss_count, 'wgtd' => null))
				);
				if (!in_array('Sysmiss', $missing_values, true)) {
					$missing_values[] = 'Sysmiss';
				}
			}
		}

		//handle category frequency statistics - filter by enabled options when set; otherwise keep all (e.g. frequencies)
		if (isset($variable['metadata']['var_catgry']) && is_array($variable['metadata']['var_catgry']) ){
			if (count($sum_stats_enabled_list) > 0){
				if (!in_array('freq', $sum_stats_enabled_list)){
					foreach($variable['metadata']['var_catgry'] as $idx=>$cat){
						if (isset($cat['stats']) && is_array($cat['stats']) ){
							foreach($cat['stats'] as $stat_idx=>$stat){
								// percent is derived from freq, so it goes too
								if (in_array($stat['type'], array('freq', 'percent'), true)){
									unset($variable['metadata']['var_catgry'][$idx]['stats'][$stat_idx]);
								}
							}
							$variable['metadata']['var_catgry'][$idx]['stats'] = array_values($variable['metadata']['var_catgry'][$idx]['stats']);
						}
					}
				}
			}
			// when no options are set: keep all category stats (e.g. frequencies) in export
		}

		//var_std_catgry field - array to object + use first row only
		if (isset($variable['metadata']['var_std_catgry']) && is_array($variable['metadata']['var_std_catgry']) ){
			if (isset($variable['metadata']['var_std_catgry'][0])){
				$variable['metadata']['var_std_catgry']=$variable['metadata']['var_std_catgry'][0];
			}
		}

		//var_wgt_id field - replace UID with VID
		if (isset($variable['metadata']['var_wgt_id']) && $variable['metadata']['var_wgt_id']!==''){
			// Use cache if available
			if($this->uid_vid_cache !== null && isset($this->uid_vid_cache[$variable['metadata']['var_wgt_id']])){
				$variable['metadata']['var_wgt_id']=$this->uid_vid_cache[$variable['metadata']['var_wgt_id']];
			} else {
				//fallback
				$result=$this->ci->Editor_variable_model->vid_by_uid($sid,$variable['metadata']['var_wgt_id']);
				if($result){
					$variable['metadata']['var_wgt_id']=$result;
				} else {
					$variable['metadata']['var_wgt_id']='';
				}
			}
		}

		//remove update_required field
		if (isset($variable['metadata']['update_required'])){
			unset($variable['metadata']['update_required']);
		}

		// Keep sum_stats_options on export so a JSON round trip restores display options (F-43 / P2-13).
		// Strip ephemeral / internal keys that must not leak into NADA / package JSON.
		foreach (array(
			'uid', 'sid', 'sort_order', 'update_required', 'is_stale',
			'distinct_value_count', 'labelled_value_count', 'sysmiss_count',
			'category_count', 'frequency_count', 'frequencies_skipped_reason',
			'var_catgry_labels',
		) as $strip_key) {
			if (array_key_exists($strip_key, $variable['metadata'])) {
				unset($variable['metadata'][$strip_key]);
			}
		}

		// Set is_missing on categories for export from var_invalrng + category flags (see $missing_values above)
		// Note: This is for export only - is_missing is not stored on categories in the database
		if (isset($variable['metadata']['var_catgry']) && is_array($variable['metadata']['var_catgry'])) {
			foreach($variable['metadata']['var_catgry'] as &$cat) {
				if (isset($cat['value'])) {
					$cat_value = (string)$cat['value'];
					$is_missing = in_array($cat_value, $missing_values, true);
					if ($is_missing) {
						$cat['is_missing'] = '1';
					} else {
						unset($cat['is_missing']);
					}
				}
			}
			unset($cat); // Break reference
		}

		// Convert numeric strings to actual numbers in statistical fields only
		$variable['metadata'] = $this->convert_statistics_to_numeric($variable['metadata']);

		// Use fid and file_id in exported metadata to match the DB column.		
		if (isset($variable['fid'])) {
			$variable['metadata']['fid'] = $variable['fid'];
			$variable['metadata']['file_id'] = $variable['fid'];
		}

		// array_remove_empty treats false as empty (trim(false) === ''), which would
		// drop off display options and break a JSON round trip (F-43).
		$sum_stats_options = null;
		if (isset($variable['metadata']['sum_stats_options']) && is_array($variable['metadata']['sum_stats_options'])) {
			$sum_stats_options = $variable['metadata']['sum_stats_options'];
			unset($variable['metadata']['sum_stats_options']);
		}

		array_remove_empty($variable);
		if ($sum_stats_options !== null) {
			if (!isset($variable['metadata']) || !is_array($variable['metadata'])) {
				$variable['metadata'] = array();
			}
			$variable['metadata']['sum_stats_options'] = $sum_stats_options;
		}
		return $variable;
	}
	
	/**
	 * Convert numeric strings to numbers ONLY in statistical fields
	 * This preserves strings like "01", "02" in category values while fixing numeric stats
	 */
	private function convert_statistics_to_numeric($metadata)
	{
		// Convert summary statistics values
		if (isset($metadata['var_sumstat']) && is_array($metadata['var_sumstat'])) {
			foreach ($metadata['var_sumstat'] as $idx => $stat) {
				if (isset($stat['value'])) {
					$metadata['var_sumstat'][$idx]['value'] = $this->to_number_if_appropriate($stat['value']);
				}
			}
		}
		
		// Convert value ranges (min, max, count)
		if (isset($metadata['var_valrng']['range']) && is_array($metadata['var_valrng']['range'])) {
			foreach ($metadata['var_valrng']['range'] as $key => $value) {
				if (in_array($key, ['min', 'max', 'count'])) {
					$metadata['var_valrng']['range'][$key] = $this->to_number_if_appropriate($value);
				}
			}
		}
		
		// Convert category statistics (freq counts) but NOT category values
		if (isset($metadata['var_catgry']) && is_array($metadata['var_catgry'])) {
			foreach ($metadata['var_catgry'] as $idx => $cat) {
				if (isset($cat['stats']) && is_array($cat['stats'])) {
					foreach ($cat['stats'] as $stat_idx => $stat) {
						if (isset($stat['value'])) {
							$metadata['var_catgry'][$idx]['stats'][$stat_idx]['value'] = 
								$this->to_number_if_appropriate($stat['value']);
						}
					}
				}
			}
		}
		
		return $metadata;
	}
	
	/**
	 * Convert a value to number only if it's truly meant to be numeric
	 * Preserves strings with leading zeros like "01", "001", etc.
	 */
	private function to_number_if_appropriate($value)
	{
		// Not a string? Return as-is
		if (!is_string($value)) {
			return $value;
		}
		
		// Not numeric? Return as-is
		if (!is_numeric($value)) {
			return $value;
		}
		
		// Has leading zero (but not "0" itself or "0.something")? Keep as string
		if (strlen($value) > 1 && $value[0] === '0' && $value[1] !== '.') {
			return $value;
		}
		
		// Convert to appropriate numeric type
		if (strpos($value, '.') !== false) {
			return (float)$value;
		}
		return (int)$value;
	}

	/**
	 * Positive invalid-case count from var_sumstat (DDI/Stata invd), or null if none.
	 */
	private function extract_positive_invd($var_sumstat)
	{
		foreach ($var_sumstat as $ss) {
			if (!isset($ss['type']) || $ss['type'] !== 'invd' || !isset($ss['value'])) {
				continue;
			}
			$v = $ss['value'];
			if ($v === '' || $v === null) {
				continue;
			}
			if (is_numeric($v) && (float)$v > 0) {
				return (string)$v;
			}
		}
		return null;
	}

	private function var_intrvl_allows_sysmiss_category($metadata)
	{
		if (!isset($metadata['var_intrvl'])) {
			return false;
		}
		return strtolower((string)$metadata['var_intrvl']) === 'discrete';
	}

	private function var_catgry_has_sysmiss_value($var_catgry)
	{
		foreach ($var_catgry as $cat) {
			if (!isset($cat['value'])) {
				continue;
			}
			if (strcasecmp(trim((string)$cat['value']), 'Sysmiss') === 0) {
				return true;
			}
		}
		return false;
	}


	function get_indexed_variable_category_labels($cat_labels)
	{
		$output=array();
		foreach($cat_labels as $cat){
			if (isset($cat['labl']) && isset($cat['value'])){
				$output[$cat['value']]=$cat['labl'];
			}
		}

		return $output;
	}


	function get_variable_category_label($categories,$value)
	{
		foreach($categories as $cat){
			if (isset($cat['value']) && $cat['value']==$value){
				return $cat['labl'];
			}
		}
		return '';
	}


}

