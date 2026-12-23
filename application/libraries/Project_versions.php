<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * 
 * Project versions
 * 
 * 
 * 
 */


class Project_versions
{
	
	/**
	 * Constructor
	 */
	function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_model');
		$this->ci->load->model('Editor_files_model');
		$this->ci->load->model('Editor_resource_model');
		
		// Define field arrays for copying data
		$this->data_file_fields = array(
			'file_id',
			'file_physical_name',
			'file_name',
			'description', 
			'case_count',
			'var_count',
			'producer',
			'data_checks',
			'missing_data',
			'version',
			'notes',
			'metadata',
			'wght',
			'created',
			'changed',
			'created_by',
			'changed_by',
			'store_data',
			'source_format',
			'source_format_version',
			'source_upload_filename',
			'source_status',
			'source_attached_at',
			'source_attached_by'
		);
		
		$this->variable_fields = array(
			'name',
			'labl',
			'fid',
			'vid',
			'sort_order',
			'is_weight',
			'is_key',
			'user_missings',
			'field_dtype',
			'field_format',
			'interval_type',
			'var_dcml',
			'missing_codes',
			'show_wgt',
			'show_freq',
			'show_missing',
			'show_vald',
			'show_invd',
			'show_min',
			'show_max',
			'show_mean',
			'show_mean_wgt',
			'show_stdev',
			'show_stdev_wgt',
			'doc',
			'created',
			'created_by',
			'changed',
			'changed_by',
			'var_wgt_id',
			'metadata'
		);
	}
	
	
	/**
	 * 
	 * Create project version
	 * 
	 * @param int $sid project id
	 * @param int $user_id user id
	 * @param string $version_type major|minor|patch
	 * @param string $version_notes version notes
	 * @return array
	 * 
	 */
	function create_project_version($sid, $user_id, $version_type, $version_notes)
	{
		if (!$this->is_main_project($sid)){
			throw new Exception("ONLY_MAIN_VERSION_CAN_HAVE_VERSIONS");
		}

		try {
			$new_project = $this->create_project_copy($sid, $user_id, $version_type, $version_notes);
			return $new_project;
		} catch (Exception $e) {
			if (isset($new_project['sid'])) {
				//cleanup failed version
				$this->cleanup_failed_version($new_project['sid']);
			}
			throw $e;
		}
	}

	/**
	 * 
	 * Apply version notes to metadata
	 * 
	 * @param string $type project type
	 * @param array $metadata project metadata
	 * @param array $version_info version info
	 * @return array metadata with version notes applied
	 * 
	 */
	/*function apply_metadata_version_notes($type, $metadata, $version_info=[])
	{
		$mapping=[
			'survey'=>[
				'version_notes'=>'study_desc/version_statement/version_notes',
				'version_number'=>'study_desc/version_statement/version',
				'version_date'=>'study_desc/version_statement/version_date',
			],
			'timeseries'=>[
				'version_notes'=>'series_description/version_statement/version_notes',
				'version_number'=>'series_description/version_statement/version',
				'version_date'=>'series_description/version_statement/version_date',
			],
			'timeseries-db'=>[
				'version_notes'=>'database_description/version/notes',
				'version_number'=>'database_description/version/version',
				'version_date'=>'database_description/version/version_date',
			],
			'script'=>[
				'version_notes'=>'project_desc/version_statement/version_notes',
				'version_number'=>'project_desc/version_statement/version',
				'version_date'=>'project_desc/version_statement/version_date',
			]
			//geospatial - no version notes fields available
		];

		if (isset($mapping[$type])){
			$field_path=$mapping[$type];
			set_array_nested_value($metadata, $field_path['version_notes'], $version_info['version_notes'],"/");
			set_array_nested_value($metadata, $field_path['version_number'], $version_info['version_number'],"/");
			set_array_nested_value($metadata, $field_path['version_date'], $version_info['version_date'],"/");
		}

		return $metadata;
	}


	/**
	 * 
	 * Generate a unique idno for project versions
	 * 
	 * @param string $base_idno original project idno
	 * @return string unique idno for version
	 * 
	 */
	function generate_version_idno($base_idno)
	{
		// Create version-specific idno by appending a unique suffix
		$version_idno = $base_idno . '_version';
		
		// Check if this idno already exists
		$counter = 1;
		$original_version_idno = $version_idno;
		
		while ($this->ci->Editor_model->idno_exists($version_idno)) {
			$version_idno = $original_version_idno . '_' . $counter;
			$counter++;
		}
		
		return $version_idno;
	}

	/**
	 * 
	 * Create a project copy
	 * 
	 * @param int $source_sid source project id
	 * @param int $user_id user id
	 * @param string $version_type major|minor|patch
	 * @param string $version_notes version notes
	 * @return array 
	 * 
	 */
	function create_project_copy($source_sid, $user_id, $version_type, $version_notes)
	{
		$project_info = $this->ci->Editor_model->get_row($source_sid);
		if (!$project_info) {
			throw new Exception("SOURCE_PROJECT_NOT_FOUND");
		}

		// Indicator versions hold metadata and documentation only: no data, notes or data structure link
		$include_data = !$this->is_metadata_only_version($project_info['type']);
		if (!$include_data) {
			$project_info['metadata'] = $this->add_data_structure_reference($source_sid, $project_info['metadata']);
		}

		$this->check_disk_space_for_copy($source_sid, $include_data);
		
		$latest_version = $this->get_latest_version($source_sid);
		$version_number = $this->generate_version_number($latest_version, $version_type);

		$version_idno = $this->generate_version_idno($project_info['idno']);

		$options = [			
			'idno' => $version_idno,
			'version_number' => $version_number,
			'study_idno' => $project_info['study_idno'],
			'type' => $project_info['type'],
			'title' => $project_info['title'],
			'abbreviation' => $project_info['abbreviation'],
			'nation' => $project_info['nation'],
			'year_start' => $project_info['year_start'],
			'year_end' => $project_info['year_end'],
			'created' => $project_info['created'],
			'changed' => $project_info['changed'],
			'varcount' => $project_info['varcount'],
			'created_by' => $project_info['created_by'],
			'changed_by' => $project_info['changed_by'],
			'is_shared' => $project_info['is_shared'],
			"thumbnail" => $project_info['thumbnail'],
			'template_uid' => $project_info['template_uid'],
			'is_locked' => 0,
			'pid' => $source_sid,
			'version_created' => date("U"),			
			'version_created_by' => $user_id,
			'version_notes' => $version_notes,
			'metadata' => $project_info['metadata']
		];

		if (isset($project_info['status']) && $project_info['status'] !== null && $project_info['status'] !== '') {
			$options['status'] = $project_info['status'];
		}

		if ($this->ci->db->field_exists('language', 'editor_projects') && array_key_exists('language', $project_info)) {
			$options['language'] = $project_info['language'];
		}

		//create target project
		$new_sid = $this->ci->Editor_model->create_project($project_info['type'], $options);

		if(!$new_sid){
			$db_error = $this->ci->db->error();		
			throw new Exception("FAILED_TO_COPY_PROJECT_METADATA:" . $db_error['message']);
		}

		$output = array(
			'pid' => $source_sid,
			'id' => $new_sid,			
			'idno' => $version_idno,
			'version_number' => $version_number,
			'template_uid' => $project_info['template_uid']
		);
		
		try {
			$output = array_merge($output, $this->copy_project_content($source_sid, $new_sid, $include_data));

			//lock project
			$this->ci->Editor_model->lock_project($new_sid);

		} catch (Exception $e) {
			$this->cleanup_failed_copy($new_sid);
			throw new Exception("FAILED_TO_COPY_PROJECT_DATA: " . $e->getMessage());
		}

		return $output;
	}

	/**
	 * Project types whose versions keep the metadata and documentation only.
	 *
	 * @param string $type
	 * @return bool
	 */
	function is_metadata_only_version($type)
	{
		return in_array($type, array('indicator', 'timeseries'), true);
	}

	/**
	 * Name the data structure in the metadata when only the project link has it.
	 *
	 * @param int $source_sid
	 * @param array $metadata
	 * @return array
	 */
	private function add_data_structure_reference($source_sid, $metadata)
	{
		$this->ci->load->library('Data_structure_util');
		$reference = $this->ci->data_structure_util->resolve_project_reference($source_sid);
		if (!empty($reference)) {
			$metadata['data_structure_reference'] = $reference;
		}
		return $metadata;
	}

	/**
	 * Throw if there is not enough free disk space to copy the project files.
	 *
	 * @param int $source_sid
	 * @param bool $include_data false when the data files are not copied
	 */
	function check_disk_space_for_copy($source_sid, $include_data = true)
	{
		$project_folder = $this->ci->Editor_model->get_project_folder($source_sid);
		$size = 0;

		// Subfolders (e.g. data/tmp) are not copied
		$folders = $include_data ? array('data', 'documentation', 'geospatial') : array('documentation');
		foreach ($folders as $folder) {
			$path = $project_folder . '/' . $folder;
			if (!$project_folder || !is_dir($path)) {
				continue;
			}
			foreach (new DirectoryIterator($path) as $file) {
				if ($file->isFile()) {
					$size += $file->getSize();
				}
			}
		}

		$this->ci->load->library('Storage_guard');
		$this->ci->storage_guard->check_free_space($this->ci->Editor_model->get_storage_path(), $size);
	}

	/**
	 * Copy project content from source to an existing target project row.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @param bool $include_data false to leave out data files, variables, data notes and geospatial content
	 * @return array
	 */
	function copy_project_content($source_sid, $target_sid, $include_data = true)
	{
		$output = array();

		$output['project_folder'] = $this->ci->Editor_model->create_project_folder($target_sid);
		if ($include_data) {
			$output['data_files'] = $this->copy_project_data_files($source_sid, $target_sid);
			$output['variables'] = $this->copy_project_variables($source_sid, $target_sid);
			$output['variable_groups'] = $this->copy_project_variable_groups($source_sid, $target_sid);
			// Variables and data files keep their vid and file_id, so links copy as is.
			$this->ci->load->model('Editor_data_relationships_model');
			$output['data_relationships'] = $this->ci->Editor_data_relationships_model->copy_all($source_sid, $target_sid);
		}
		$output['external_resources'] = $this->copy_external_resources($source_sid, $target_sid, $include_data);
		$output['files'] = $this->copy_project_files($source_sid, $target_sid, $include_data);
		$output['translations'] = $this->copy_project_translations($source_sid, $target_sid);
		if ($include_data) {
			$output['indicator_notes'] = $this->copy_indicator_notes($source_sid, $target_sid);
			$output['geospatial'] = $this->copy_geospatial_features($source_sid, $target_sid);
		}

		return $output;
	}

	/**
	 * Copy indicator data notes (note_idno kept, so footnote columns in copied data still resolve).
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return int notes copied
	 */
	function copy_indicator_notes($source_sid, $target_sid)
	{
		$this->ci->load->model('Indicator_notes_model');
		return $this->ci->Indicator_notes_model->copy_all((int) $source_sid, (int) $target_sid);
	}

	/**
	 * Copy study-metadata translation overlays to the target project.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return array
	 */
	function copy_project_translations($source_sid, $target_sid)
	{
		$output = array(
			'languages' => 0
		);

		if (!$this->ci->db->table_exists('project_translations')) {
			return $output;
		}

		$source_sid = (int) $source_sid;
		$target_sid = (int) $target_sid;

		$headers = $this->ci->db->get_where('project_translations', array('sid' => $source_sid))->result_array();
		foreach ($headers as $header) {
			unset($header['id']);
			$header['sid'] = $target_sid;

			if (!$this->ci->db->insert('project_translations', $header)) {
				$db_error = $this->ci->db->error();
				throw new Exception('FAILED_TO_COPY_PROJECT_TRANSLATIONS: ' . $db_error['message']);
			}

			$output['languages']++;
		}

		return $output;
	}

	/**
	 * Copy indicator DSD binding without DuckDB publish state.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return array|null
	 */
	function copy_project_dsd_binding($source_sid, $target_sid)
	{
		if (!$this->ci->db->table_exists('editor_project_dsd')) {
			return null;
		}

		$this->ci->load->model('Editor_project_dsd_model');
		$binding = $this->ci->Editor_project_dsd_model->get_by_sid((int) $source_sid);
		if (!$binding || empty($binding['data_structure_id'])) {
			return null;
		}

		$indicator_id_value = isset($binding['indicator_id_value']) ? $binding['indicator_id_value'] : null;
		$this->ci->Editor_project_dsd_model->bind(
			(int) $target_sid,
			(int) $binding['data_structure_id'],
			$indicator_id_value
		);

		if (isset($binding['implied_freq_code']) && trim((string) $binding['implied_freq_code']) !== '') {
			$this->ci->Editor_project_dsd_model->update_implied_freq_code(
				(int) $target_sid,
				(string) $binding['implied_freq_code']
			);
		}

		return array(
			'data_structure_id' => (int) $binding['data_structure_id'],
			'has_published_data' => 0,
		);
	}

	/**
	 * 
	 * Cleanup failed version by removing project and associated data
	 * 
	 * @param int $sid project id
	 * 
	 */
	function cleanup_failed_version($sid)
	{
		$this->cleanup_failed_copy($sid);
	}

	/**
	 * Remove a partially created project copy from database and disk.
	 *
	 * @param int $sid
	 */
	function cleanup_failed_copy($sid)
	{
		try {
			$project_folder = $this->ci->Editor_model->get_project_folder($sid);
			if ($project_folder && file_exists($project_folder)) {
				$this->recursive_delete_directory($project_folder);
			}

			if ($this->ci->db->table_exists('editor_resource_data_files')) {
				$this->ci->db->where('sid', $sid);
				$this->ci->db->delete('editor_resource_data_files');
			}

			if ($this->ci->db->table_exists('editor_project_dsd')) {
				$this->ci->db->where('sid', $sid);
				$this->ci->db->delete('editor_project_dsd');
			}

			if ($this->ci->db->table_exists('indicator_notes')) {
				$this->ci->db->where('sid', $sid);
				$this->ci->db->delete('indicator_notes');
			}

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('geospatial_feature_chars');

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('geospatial_features');

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('editor_data_files');

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('editor_variables');

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('editor_variable_groups');

			$this->ci->load->model('Editor_data_relationships_model');
			$this->ci->Editor_data_relationships_model->delete_all($sid);

			$this->ci->db->where('sid', $sid);
			$this->ci->db->delete('editor_resources');

			$this->ci->db->where('id', $sid);
			$this->ci->db->delete('editor_projects');

		} catch (Exception $e) {
			log_message('error', 'Failed to cleanup failed project copy ' . $sid . ': ' . $e->getMessage());
		}
	}

	/**
	 * 
	 * Recursively delete directory and contents
	 * 
	 * @param string $dir directory path
	 * @return bool
	 * 
	 */
	function recursive_delete_directory($dir)
	{
		if (!is_dir($dir)) {
			return false;
		}
		
		$files = array_diff(scandir($dir), array('.', '..'));
		foreach ($files as $file) {
			$path = $dir . DIRECTORY_SEPARATOR . $file;
			if (is_dir($path)) {
				$this->recursive_delete_directory($path);
			} else {
				unlink($path);
			}
		}
		return rmdir($dir);
	}

	/**
	 * 
	 * Copy file with directory creation
	 * 
	 * @param string $source source file path
	 * @param string $target target file path
	 * @return bool
	 * 
	 */
	function copy_file_with_dir_creation($source, $target)
	{
		if (!file_exists($source)) {
			throw new Exception("SOURCE_FILE_NOT_FOUND: " . $source);
		}

		$target_dir = dirname($target);
		if (!file_exists($target_dir)) {
			if (!mkdir($target_dir, 0777, true)) {
				throw new Exception("FAILED_TO_CREATE_TARGET_DIRECTORY: " . $target_dir);
			}
		}

		if (!copy($source, $target)) {
			throw new Exception("FAILED_TO_COPY_FILE: " . $source . " to " . $target);
		}

		if (!file_exists($target)) {
			throw new Exception("TARGET_FILE_NOT_CREATED: " . $target);
		}

		return true;
	}



	/**
	 * 
	 * Copy project data files
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_project_data_files($source_sid, $target_sid)
	{		
		$sql = 'INSERT INTO editor_data_files (sid,' . implode(",", $this->data_file_fields) 
				. ') SELECT ' . $target_sid . ',' . implode(",", $this->data_file_fields) . ' FROM editor_data_files WHERE sid=?';

		$result = $this->ci->db->query($sql, array($source_sid));
		
		if (!$result) {
			$db_error = $this->ci->db->error();
			throw new Exception("FAILED_TO_COPY_DATA_FILES: " . $db_error['message']);
		}
		
		return $result;
	}


	/**
	 * 
	 * Copy project variables
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_project_variables($source_sid, $target_sid)
	{
		$fields = $this->variable_fields_for_copy();
		$sql = 'INSERT INTO editor_variables (sid,' . implode(",", $fields)
				. ') SELECT ' . $target_sid . ',' . implode(",", $fields) . ' FROM editor_variables WHERE sid=?';

		$result = $this->ci->db->query($sql, array($source_sid));
		
		if (!$result) {
			$db_error = $this->ci->db->error();
			throw new Exception("FAILED_TO_COPY_VARIABLES: " . $db_error['message']);
		}

		$this->ci->load->library('Variable_service');
		$uid_map = $this->variable_uid_map($source_sid, $target_sid);
		$this->ci->variable_service->copy_project_variable_tables($source_sid, $target_sid, $uid_map);
		
		return $result;
	}

	/**
	 * Columns present on editor_variables excluding PK/sid. Falls back to the
	 * hard-coded list when the schema has not been upgraded yet.
	 *
	 * @return string[]
	 */
	function variable_fields_for_copy()
	{
		$columns = $this->get_table_columns('editor_variables');
		$columns = array_values(array_diff($columns, array('uid', 'sid')));
		if (!$columns) {
			return $this->variable_fields;
		}
		// Keep only columns we know are safe to copy (intersection with preferred list + extras).
		$preferred = $this->variable_fields;
		$out = array();
		foreach ($preferred as $col) {
			if (in_array($col, $columns, true)) {
				$out[] = $col;
			}
		}
		foreach ($columns as $col) {
			if (!in_array($col, $out, true)) {
				$out[] = $col;
			}
		}
		return $out;
	}

	/**
	 * 
	 * Copy project variable groups
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_project_variable_groups($source_sid, $target_sid)
	{
		$sql = 'INSERT INTO editor_variable_groups (sid,metadata) SELECT ' . $target_sid . ',metadata FROM editor_variable_groups WHERE sid=?';
		$result = $this->ci->db->query($sql, array($source_sid));

		if (!$result) {
			$db_error = $this->ci->db->error();
			throw new Exception("FAILED_TO_COPY_VARIABLE_GROUPS: " . $db_error['message']);
		}

		$this->ci->load->model('Editor_variable_groups_model');
		$this->ci->Editor_variable_groups_model->remap_variable_uids(
			$target_sid,
			$this->variable_uid_map($source_sid, $target_sid)
		);

		return $result;
	}

	/**
	 * Map source variable UIDs to the UIDs created by copy_project_variables().
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return array old_uid => new_uid
	 */
	function variable_uid_map($source_sid, $target_sid)
	{
		$sql = 'SELECT s.uid AS old_uid, t.uid AS new_uid
			FROM editor_variables s
			INNER JOIN editor_variables t
				ON t.sid = ?
				AND t.fid <=> s.fid
				AND t.vid <=> s.vid
				AND t.name <=> s.name
				AND t.sort_order <=> s.sort_order
			WHERE s.sid = ?';

		$rows = $this->ci->db->query($sql, array($target_sid, $source_sid))->result_array();
		$map = array();
		foreach ($rows as $row) {
			$map[(int) $row['old_uid']] = (int) $row['new_uid'];
		}

		return $map;
	}

	/**
	 * 
	 * Copy project external resources
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_external_resources($source_sid, $target_sid, $include_data = true)
	{
		$columns = $this->get_table_columns('editor_resources');
		$columns = array_values(array_diff($columns, array('sid', 'id')));

		$source_resources = $this->ci->db
			->where('sid', (int) $source_sid)
			->order_by('id', 'ASC')
			->get('editor_resources')
			->result_array();

		$resource_id_map = array();
		foreach ($source_resources as $resource) {
			$old_id = (int) $resource['id'];
			$row = array('sid' => (int) $target_sid);
			foreach ($columns as $col) {
				if (array_key_exists($col, $resource)) {
					$row[$col] = $resource[$col];
				}
			}

			if (!$this->ci->db->insert('editor_resources', $row)) {
				$db_error = $this->ci->db->error();
				throw new Exception("FAILED_TO_COPY_EXTERNAL_RESOURCES: " . $db_error['message']);
			}

			$resource_id_map[$old_id] = (int) $this->ci->db->insert_id();
		}

		// The links point to data files
		$links_copied = $include_data ? $this->copy_resource_datafile_links($source_sid, $target_sid, $resource_id_map) : 0;

		return array(
			'resources_copied' => count($resource_id_map),
			'links_copied' => $links_copied,
		);
	}

	/**
	 * Copy optional dat/micro data-file link rows, remapping resource_id to the target project.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @param array $resource_id_map old resource id => new resource id
	 * @return int
	 */
	function copy_resource_datafile_links($source_sid, $target_sid, array $resource_id_map)
	{
		if (!$this->ci->db->table_exists('editor_resource_data_files') || empty($resource_id_map)) {
			return 0;
		}

		$source_links = $this->ci->db
			->where('sid', (int) $source_sid)
			->order_by('id', 'ASC')
			->get('editor_resource_data_files')
			->result_array();

		$link_columns = array(
			'file_id',
			'export_format',
			'export_version',
			'zip_entry_name',
			'link_type',
			'data_file_changed',
			'source_csv_mtime',
			'source_mode',
			'source_physical_mtime',
			'generated_at',
			'created',
			'created_by',
		);

		$count = 0;
		foreach ($source_links as $link) {
			$old_resource_id = (int) $link['resource_id'];
			if (!isset($resource_id_map[$old_resource_id])) {
				continue;
			}

			$row = array(
				'sid' => (int) $target_sid,
				'resource_id' => (int) $resource_id_map[$old_resource_id],
			);
			foreach ($link_columns as $col) {
				if (array_key_exists($col, $link)) {
					$row[$col] = $link[$col];
				}
			}

			if (!$this->ci->db->insert('editor_resource_data_files', $row)) {
				$db_error = $this->ci->db->error();
				throw new Exception("FAILED_TO_COPY_RESOURCE_DATAFILE_LINKS: " . $db_error['message']);
			}

			$count++;
		}

		return $count;
	}

	/**
	 * 
	 * Copy project files
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 *
	 */
	function copy_project_files($source_sid, $target_sid, $include_data = true)
	{
		$source_folder = $this->ci->Editor_model->get_project_folder($source_sid);
		$target_folder = $this->ci->Editor_model->get_project_folder($target_sid);

		if (!$source_folder || !file_exists($source_folder)) {
			throw new Exception("SOURCE_PROJECT_FOLDER_NOT_FOUND: " . $source_folder);
		}

		if (!$target_folder || !file_exists($target_folder)) {
			throw new Exception("TARGET_PROJECT_FOLDER_NOT_FOUND: " . $target_folder);
		}

		$output = array();
		$errors = array();

		// Copy thumbnail file
		try {
			$thumbnail_result = $this->copy_thumbnail($source_sid, $target_sid);
			if ($thumbnail_result) {
				$output['thumbnail'] = 'copied';
			}
		} catch (Exception $e) {
			$errors[] = 'Thumbnail: ' . $e->getMessage();
		}

		// Copy data files
		try {
			if ($include_data) {
				$output['data_files'] = $this->copy_data_file_physical_files($source_sid, $target_sid);
			}
		} catch (Exception $e) {
			$errors[] = 'Data files: ' . $e->getMessage();
		}

		// Copy external resource files
		try {
			$external_resources_result = $this->copy_external_resource_files($source_sid, $target_sid);
			$output['external_resources'] = $external_resources_result;
		} catch (Exception $e) {
			$errors[] = 'External resources: ' . $e->getMessage();
		}

		if (!empty($errors)) {
			throw new Exception("ESSENTIAL_FILE_COPY_ERRORS: " . implode("; ", $errors));
		}

		return $output;
	}

	/**
	 * 
	 * Copy data file physical files
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	/**
	 * 
	 * Copy physical files associated with data files
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_data_file_physical_files($source_sid, $target_sid)
	{
		// Get all data files for the source project
		$this->ci->db->select('file_physical_name, file_name');
		$this->ci->db->where('sid', $source_sid);
		$data_files = $this->ci->db->get('editor_data_files')->result_array();

		$output = array();
		$errors = array();

		foreach ($data_files as $data_file) {
			try {
				$project_folder_src = $this->ci->Editor_model->get_project_folder($source_sid) . '/data/';
				$project_folder_tgt = $this->ci->Editor_model->get_project_folder($target_sid) . '/data';
				$physical = isset($data_file['file_physical_name']) ? $data_file['file_physical_name'] : '';
				$file_name = isset($data_file['file_name']) ? $data_file['file_name'] : '';

				$candidates = array();
				if ($physical !== '') {
					$candidates[] = $physical;
				}
				if ($file_name !== '') {
					$candidates[] = $file_name . '.csv';
				}

				if (!file_exists($project_folder_tgt)) {
					mkdir($project_folder_tgt, 0777, true);
				}

				$seen = array();
				foreach ($candidates as $filename) {
					$basename = basename($filename);
					if ($basename === '' || isset($seen[$basename])) {
						continue;
					}
					$seen[$basename] = true;
					$source_file = $project_folder_src . $basename;
					if (!file_exists($source_file) || !is_file($source_file)) {
						continue;
					}
					$target_file = $project_folder_tgt . '/' . $basename;
					$copied = $this->copy_file_with_dir_creation($source_file, $target_file);
					if ($copied) {
						$output[] = array(
							'file' => $basename,
							'copied' => true,
							'type' => 'data_file'
						);
					}
				}
			} catch (Exception $e) {
				$errors[] = $e->getMessage();
			}
		}

		if (!empty($errors)) {
			throw new Exception("DATA_FILE_COPY_ERRORS: " . implode("; ", $errors));
		}

		return $output;
	}

	/**
	 * 
	 * Copy physical files associated with external resources
	 * 
	 * @param int $source_sid source project id
	 * @param int $target_sid target project id
	 * @return bool
	 * 
	 */
	function copy_external_resource_files($source_sid, $target_sid)
	{
		$this->ci->db->select('*');
		$this->ci->db->where('sid', $source_sid);
		$this->ci->db->where('filename IS NOT NULL');
		$this->ci->db->where('filename !=', '');
		$external_resources = $this->ci->db->get('editor_resources')->result_array();

		$output = array();
		$errors = array();

		foreach ($external_resources as $resource) {
			try {				
				$source_file = $this->ci->Editor_model->get_project_folder($source_sid) . '/documentation/' . $resource['filename'];
				
				// Skip if file doesn't exist
				if (!file_exists($source_file)) {
					$output[] = [
						'file' => $source_file,
						'copied' => false,
						'type' => 'external_resource'
					];
					continue;
				}

				// Determine target path - keep same filename in target project folder
				$filename = basename($source_file);
				$target_file = $this->ci->Editor_model->get_project_folder($target_sid) . '/documentation/' . $filename;

				// Copy file
				$copied = $this->copy_file_with_dir_creation($source_file, $target_file);
				
				if ($copied) {
					$output[] = [
						'file' => $filename,
						'copied' => true,
						'type' => 'external_resource'
					];
				}
				
			} catch (Exception $e) {
				$errors[] = $e->getMessage();
			}
		}

		if (!empty($errors)) {
			throw new Exception("EXTERNAL_RESOURCE_FILE_COPY_ERRORS: " . implode("; ", $errors));
		}

		return $output;
	}

	/**
	 * Copy geospatial features with their characteristics and files.
	 *
	 * @param int $source_sid
	 * @param int $target_sid
	 * @return array features_copied, characteristics_copied, files_copied
	 */
	function copy_geospatial_features($source_sid, $target_sid)
	{
		$features = $this->ci->db
			->where('sid', (int) $source_sid)
			->order_by('id', 'ASC')
			->get('geospatial_features')
			->result_array();

		$characteristics = $this->ci->db
			->where('sid', (int) $source_sid)
			->order_by('id', 'ASC')
			->get('geospatial_feature_chars')
			->result_array();

		$feature_id_map = array();
		$file_names = array();
		foreach ($features as $feature) {
			$old_id = (int) $feature['id'];
			unset($feature['id']);
			$feature['sid'] = (int) $target_sid;

			if (!$this->ci->db->insert('geospatial_features', $feature)) {
				$db_error = $this->ci->db->error();
				throw new Exception("FAILED_TO_COPY_GEOSPATIAL_FEATURES: " . $db_error['message']);
			}

			$feature_id_map[$old_id] = (int) $this->ci->db->insert_id();

			foreach (array('file_name', 'data_file') as $field) {
				if (!empty($feature[$field])) {
					$file_names[] = basename((string) $feature[$field]);
				}
			}
		}

		$characteristics_copied = 0;
		foreach ($characteristics as $characteristic) {
			$old_feature_id = (int) $characteristic['feature_id'];
			if (!isset($feature_id_map[$old_feature_id])) {
				continue;
			}

			unset($characteristic['id']);
			$characteristic['sid'] = (int) $target_sid;
			$characteristic['feature_id'] = $feature_id_map[$old_feature_id];

			if (!$this->ci->db->insert('geospatial_feature_chars', $characteristic)) {
				$db_error = $this->ci->db->error();
				throw new Exception("FAILED_TO_COPY_GEOSPATIAL_CHARACTERISTICS: " . $db_error['message']);
			}

			$characteristics_copied++;
		}

		return array(
			'features_copied' => count($feature_id_map),
			'characteristics_copied' => $characteristics_copied,
			'files_copied' => $this->copy_geospatial_files($source_sid, $target_sid, $file_names),
		);
	}

	/**
	 * Copy the files used by geospatial features, with their companion files
	 * (same base name, e.g. .shx/.dbf/.prj of a shapefile).
	 *
	 * @param int   $source_sid
	 * @param int   $target_sid
	 * @param array $file_names
	 * @return int files copied
	 */
	private function copy_geospatial_files($source_sid, $target_sid, array $file_names)
	{
		$source_folder = $this->ci->Editor_model->get_project_folder($source_sid) . '/geospatial';
		$target_folder = $this->ci->Editor_model->get_project_folder($target_sid) . '/geospatial';

		if (empty($file_names) || !is_dir($source_folder)) {
			return 0;
		}

		$base_names = array();
		foreach ($file_names as $file_name) {
			$base_names[pathinfo($file_name, PATHINFO_FILENAME)] = true;
		}

		$count = 0;
		foreach (scandir($source_folder) as $file) {
			if (!is_file($source_folder . '/' . $file)) {
				continue;
			}

			foreach (array_keys($base_names) as $base_name) {
				if (strpos($file, $base_name . '.') === 0) {
					$this->copy_file_with_dir_creation($source_folder . '/' . $file, $target_folder . '/' . $file);
					$count++;
					break;
				}
			}
		}

		return $count;
	}

	function copy_thumbnail($source_sid, $target_sid)
	{
		$source_folder = $this->ci->Editor_model->get_project_folder($source_sid);
		$target_folder = $this->ci->Editor_model->get_project_folder($target_sid);

		if (!$source_folder || !$target_folder) {
			return false;
		}

		$source_thumbnail = $this->ci->Editor_model->get_thumbnail($source_sid);

		if (!$source_thumbnail) {
			return false;
		}

		$source_thumbnail_path = $source_folder . '/' . $source_thumbnail;
		$target_thumbnail_path = $target_folder . '/' . $source_thumbnail;

		//copy file
		if (file_exists($target_thumbnail_path)) {
			return true;
		}

		if (!file_exists($source_thumbnail_path)) {
			return false;
		}

		$copied = $this->copy_file_with_dir_creation($source_thumbnail_path, $target_thumbnail_path);

		return $copied;
	}

	

	/**
	 * 
	 * Check if project is the main branch
	 * Only the main branch can have versions
	 * 
	 * @param int $sid project id
	 * @return bool
	 * 
	 */
	function is_main_project($sid)
	{
		$project = $this->ci->Editor_model->get_basic_info($sid);

		if (!$project) {
			return false;
		}

		if ($project['pid'] == 0 || !$project['pid'] || $project['pid'] == $sid) {
			return true;
		}

		return false;
	}


	/**
	 * 
	 * Get table columns
	 * 
	 * @param string $table table name
	 * @return array
	 * 
	 */
	function get_table_columns($table)
	{
		$fields = $this->ci->db->list_fields($table);
		return $fields;
	}


	/**
	 * 
	 * Get the latest version number for a project
	 * 
	 * @param int $sid project id
	 * @return string
	 * 
	 */
	function get_latest_version($sid)
	{
		$this->ci->db->select('version_number');
		$this->ci->db->where('pid', $sid);
		$this->ci->db->order_by('version_number', 'desc');
		$result = $this->ci->db->get('editor_projects')->result_array();

		if (!$result) {
			return null;
		}

		$version_numbers = array();
		foreach($result as $row) {
			$version_numbers[] = $row['version_number'];
		}

		//natural sort
		natsort($version_numbers);
		return end($version_numbers);
	}

	/**
	 * 
	 * @param string $old_version
	 * @param string $version_type
	 * 
	 * @version_type major|minor|patch
	 * 
	 * 
	 */
	function generate_version_number($old_version = null, $version_type = 'minor')
	{
		if (!$old_version) {
			return "1.0.0";
		}

		$version_parts = explode(".", $old_version);

		if (count($version_parts) < 3) {
			throw new Exception("INVALID_VERSION_FORMAT: " . $old_version);
		}

		$major = $version_parts[0];
		$minor = $version_parts[1];
		$patch = $version_parts[2];

		switch($version_type) {
			case 'major':
				$major++;
				$minor = 0;
				$patch = 0;
				break;
			case 'minor':
				$minor++;
				$patch = 0;
				break;
			case 'patch':
				$patch++;
				break;
			default:
				$patch++;
		}

		return $major . "." . $minor . "." . $patch;
	}

	/**
	 * Get the main project ID for a given project ID (which could be a version)
	 * 
	 * @param int $project_id - Project ID (can be main project or version)
	 * @return int - Main project ID
	 * @throws Exception - If project not found or invalid structure
	 */
	private function get_main_project_id($project_id)
	{
		$project = $this->ci->Editor_model->get_basic_info($project_id);
		if (!$project) {
			throw new Exception("Project not found");
		}

		$pid = isset($project['pid']) ? $project['pid'] : null;
		if ($pid == 0 || ! $pid || $pid == $project_id) {
			return (int) $project_id;
		}

		return (int) $pid;
	}

	/**
	 * 
	 * Get versions for a project
	 * 
	 * @param int $sid - Project ID (can be main project or version)
	 * @return array - Array of versions for the main project
	 */
	function get_versions($sid)
	{		
		$main_project_id = $this->get_main_project_id($sid);

		$this->ci->db->select('editor_projects.id, type, idno, version_number, pid,title, created, changed, created_by, changed_by, thumbnail, is_locked, version_notes, version_created, users.username as version_created_by_name, version_created_by');
		$this->ci->db->join("users", "users.id=editor_projects.version_created_by", "left"); //keep versions whose author was deleted
		$this->ci->db->where('pid',$main_project_id);
		$this->ci->db->order_by('version_created','desc');
		$result= $this->ci->db->get("editor_projects");
		
		if ($result){
			$result=$result->result_array();
			array_walk($result, 'unix_date_to_gmt',array('version_created'));
		}else{
			$error=$this->ci->db->error();
			throw  new Exception(implode(", ", $error));
		}

		return $result;
	}

	/**
	 * Load version rows for many main projects in one query.
	 * Caller must pass main study ids (parent rows where pid IS NULL in normal listings).
	 *
	 * @param array $main_project_ids list of integer editor_projects.id
	 * @return array map of main project id => list of version rows (same shape as get_versions), ordered by version_created DESC
	 */
	function get_versions_batch_for_main_projects(array $main_project_ids)
	{
		$main_project_ids = array_values(array_unique(array_map('intval', $main_project_ids)));
		$main_project_ids = array_filter($main_project_ids);
		if (count($main_project_ids) === 0) {
			return array();
		}

		$this->ci->db->select('editor_projects.id, type, idno, version_number, pid, title, created, changed, created_by, changed_by, thumbnail, is_locked, version_notes, version_created, users.username as version_created_by_name, version_created_by');
		$this->ci->db->from('editor_projects');
		$this->ci->db->join('users', 'users.id=editor_projects.version_created_by', 'left'); //keep versions whose author was deleted
		$this->ci->db->where_in('pid', $main_project_ids);
		$this->ci->db->order_by('pid', 'asc');
		$this->ci->db->order_by('version_created', 'desc');
		$query = $this->ci->db->get();

		if ( ! $query) {
			$error = $this->ci->db->error();
			throw new Exception(implode(', ', $error));
		}

		$rows = $query->result_array();
		$by_parent = array();
		foreach ($main_project_ids as $id) {
			$by_parent[$id] = array();
		}
		foreach ($rows as $row) {
			$pid = (int) $row['pid'];
			if ( ! isset($by_parent[$pid])) {
				$by_parent[$pid] = array();
			}
			$by_parent[$pid][] = $row;
		}
		foreach ($by_parent as &$list) {
			array_walk($list, 'unix_date_to_gmt', array('version_created'));
		}
		unset($list);

		return $by_parent;
	}

	/**
	 * 
	 * Get a specific version by version number
	 * 
	 * @param int $project_id - Project ID (can be main project or version)
	 * @param string $version_number - Version number to retrieve
	 * @return array - Version data
	 */
	function get_version_by_version($project_id, $version_number)
	{
		$main_project_id = $this->get_main_project_id($project_id);

		$this->ci->db->select('editor_projects.id, type, idno, version_number, pid, title, created, changed, created_by, changed_by, thumbnail, is_locked, version_notes, version_created, users.username as version_created_by_name, version_created_by');
		$this->ci->db->join("users", "users.id=editor_projects.version_created_by", "left"); //keep versions whose author was deleted
		$this->ci->db->where('pid', $main_project_id);
		$this->ci->db->where('version_number', $version_number);
		$result = $this->ci->db->get("editor_projects")->row_array();
		
		if (!$result) {
			throw new Exception("Version not found");
		}

		unix_date_to_gmt($result, array('version_created'));
		return $result;
	}


	/**
	 * 
	 * Get version statistics for a project
	 * 
	 * @param int $project_id - Project ID (can be main project or version)
	 * @return array - Version statistics
	 */
	function get_version_stats($project_id)
	{
		$main_project_id = $this->get_main_project_id($project_id);

		$versions = $this->get_versions($main_project_id);
		
		if (empty($versions)) {
			return array(
				'total_versions' => 0,
				'latest_version' => null,
				'earliest_version' => null,
				'most_active_user' => null,
				'average_notes_length' => 0
			);
		}

		// Get version numbers for analysis
		$version_numbers = array_column($versions, 'version_number');
		$users = array_filter(array_column($versions, 'version_created_by_name'));
		
		// Count user activity
		$user_counts = array_count_values($users);
		arsort($user_counts);
		$most_active_user = key($user_counts);

		// Sort versions naturally
		natsort($version_numbers);
		$version_numbers = array_values($version_numbers);

		return array(
			'total_versions' => count($versions),
			'latest_version' => end($version_numbers),
			'earliest_version' => reset($version_numbers),
			'most_active_user' => $most_active_user,
			'average_notes_length' => $this->calculate_average_notes_length($versions)
		);
	}
	
}

