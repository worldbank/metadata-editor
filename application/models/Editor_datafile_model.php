<?php

use JsonSchema\SchemaStorage;
use JsonSchema\Validator;
use JsonSchema\Constraints\Factory;
use JsonSchema\Constraints\Constraint;
use League\Csv\Reader;


/**
 * 
 * Editor datafile model for microdata
 * 
 */
class Editor_datafile_model extends CI_Model {

	private $data_file_fields=array(
		'id',
		'sid',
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
		'store_data',
		'source_format',
		'source_format_version',
		'source_upload_filename',
		'source_status',
		'source_attached_at',
		'source_attached_by',
		'import_status',
		'created',
		'changed',
		'created_by',
		'changed_by'
	);
		
	private $encoded_fields=array(
		"metadata"
	);

	/**
	 * Public data-file row. Omits columns the app does not use yet (e.g. data_changed).
	 *
	 * @param array $file
	 * @return array
	 */
	private function public_datafile_row(array $file)
	{
		$out = array();
		foreach ($this->data_file_fields as $key) {
			if (array_key_exists($key, $file)) {
				$out[$key] = $file[$key];
			}
		}
		return $out;
	}

 
    public function __construct()
    {
		parent::__construct();
		$this->load->helper("Array");
		$this->load->library("form_validation");		
		$this->load->model("Editor_model");
		$this->load->model("Editor_resource_model");
	}

	/**
	 * Whitelist and sanitize optional datafile metadata from upload requests.
	 *
	 * @param array $metadata Keys may be description, producer, data_checks, missing_data, version, notes.
	 * @return array Non-empty patch to merge into insert/update (values may be null).
	 */
	private function normalize_datafile_upload_metadata(array $metadata)
	{
		$allowed = array('description', 'producer', 'data_checks', 'missing_data', 'version', 'notes');
		$out = array();
		foreach ($allowed as $key) {
			if (!array_key_exists($key, $metadata)) {
				continue;
			}
			$val = $metadata[$key];
			if ($val === null || $val === false) {
				$out[$key] = null;
				continue;
			}
			$val = is_string($val) ? $val : (string) $val;
			$val = trim($val);
			if ($key === 'producer' || $key === 'version') {
				if (strlen($val) > 255) {
					throw new Exception("Field {$key} must not exceed 255 characters.");
				}
			}
			$out[$key] = ($val === '') ? null : $val;
		}
		return $out;
	}

	/**
	 * 
	 * Create new data file by uploading a data file (csv, dta, sav, or zip)
	 *
	 * Provide either a standard multipart field `file` or a completed resumable `upload_id`, not both.
	 *
	 * @param array|null $metadata Optional datafile fields: description, producer, data_checks,
	 * missing_data, version, notes. Only keys present in this array are applied; empty string becomes
	 * NULL. Omitted keys are left unchanged when overwriting an existing file row.
	 * 
	 */
	function upload_create($sid,$overwrite=false, $store_data=null,$user_id=null,$upload_id=null,$metadata=null)
	{
		$this->Editor_model->check_project_editable($sid);

		$metadata = is_array($metadata) ? $metadata : array();
		$meta_patch = $this->normalize_datafile_upload_metadata($metadata);
		$upload_id = ($upload_id !== null && $upload_id !== '') ? trim((string)$upload_id) : '';
		$has_file = isset($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name']);

		if ($upload_id !== '' && $has_file) {
			throw new Exception("Provide either a file upload or upload_id, not both.");
		}
		if ($upload_id === '' && !$has_file) {
			throw new Exception("File upload is required, or provide upload_id after completing a chunked upload.");
		}

		$upload_info = null;
		$incoming_name = null;

		if ($upload_id !== '') {
			$this->load->library('Resumable_upload', null, 'uploader');
			if ($user_id) {
				$this->uploader->assert_upload_access($upload_id, $user_id);
			}
			$upload_info = $this->uploader->get_completed_upload($upload_id);
			if (!$upload_info) {
				throw new Exception("Resumable upload not found or not complete. Upload all chunks before registering the data file.");
			}
			$incoming_name = $upload_info['filename'];
		} else {
			$incoming_name = isset($_FILES['file']['name']) ? $_FILES['file']['name'] : null;
		}

		$incoming_ext = $incoming_name ? strtolower(pathinfo($incoming_name, PATHINFO_EXTENSION)) : '';
		$is_zip_upload = ($incoming_ext === 'zip');

		$datafile_info = null;
		if (!$is_zip_upload) {
			if ($upload_id !== '') {
				// Must use sanitized `filename` (not original_filename): that is what move_resumable_upload
				// stores on disk and what we persist as file_name. Using original broke duplicate detection
				// when sanitize_filename() changed the basename (e.g. spaces → underscores).
				$datafile_info = $this->data_file_by_name($sid, $this->filename_part($upload_info['filename']));
				// Also match legacy rows created before that fix (file_name from original basename).
				if (!$datafile_info && isset($upload_info['original_filename'])) {
					$by_original = $this->data_file_by_name($sid, $this->filename_part($upload_info['original_filename']));
					if ($by_original) {
						$datafile_info = $by_original;
					}
				}
			} else {
				$datafile_info = $this->check_uploaded_file_exists($sid);
			}

			// A row left by an import that never finished holds nothing: upload over it.
			if ($datafile_info && $this->import_status($datafile_info) === 'importing') {
				$overwrite = true;
			}

			if ($overwrite==false && $datafile_info){
				throw new Exception("Data file already exists. To overwrite, use the overwrite parameter.");
			}

			if ($overwrite==true && $datafile_info){
				$this->prepare_overwrite($sid, $datafile_info);
			}
		}

		if ($upload_id !== '') {
			$upload_result = $this->Editor_resource_model->move_resumable_upload($sid, 'data', $upload_id);
		} else {
			$upload_result = $this->Editor_resource_model->upload_file($sid,$file_type='data',$file_field_name='file', $remove_spaces=false);
		}
		$uploaded_file_name=$upload_result['file_name'];
		$uploaded_path=$upload_result['full_path'];

		if ($store_data=='store'){
			$store_data=1;
		}else {
			$store_data=0;
		}

		$original_client_name = null;
		if (is_array($upload_info) && !empty($upload_info['original_filename'])) {
			$original_client_name = $upload_info['original_filename'];
		} elseif (isset($_FILES['file']['name'])) {
			$original_client_name = $_FILES['file']['name'];
		}

		$uploaded_ext = strtolower(pathinfo($uploaded_file_name, PATHINFO_EXTENSION));
		if ($uploaded_ext === 'zip') {
			return $this->upload_create_from_zip(
				$sid,
				$uploaded_path,
				$uploaded_file_name,
				$overwrite,
				$store_data,
				$user_id,
				$meta_patch,
				$original_client_name
			);
		}

		validate_filename($uploaded_file_name, 200);

		$source_fields = $this->source_fields_from_upload(
			$uploaded_file_name,
			$original_client_name,
			$user_id
		);

		if (!$datafile_info){
			$options=array(
				'sid'=>$sid,
				'file_id'=>$this->generate_fileid($sid),
				'file_physical_name'=>$uploaded_file_name,
				'file_name'=>$this->filename_part($uploaded_file_name),
				'wght'=>$this->max_wght($sid)+1,
				'store_data'=>$store_data,
				'import_status'=>'importing',
				'created_by'=>$user_id,
				'changed_by'=>$user_id
			);
			$options = array_merge($options, $source_fields);
			if (!empty($meta_patch)) {
				$options = array_merge($options, $meta_patch);
			}

			$this->insert($sid,$options);
		}else{
			$options=array(
				'file_physical_name'=>$uploaded_file_name,
				'file_name'=>$this->filename_part($uploaded_file_name),
				'file_path'=>$uploaded_path,
				'store_data'=>$store_data,
				'import_status'=>$this->overwrite_status($datafile_info),
				'changed_by'=>$user_id
			);
			$options = array_merge($options, $source_fields);
			if (!empty($meta_patch)) {
				$options = array_merge($options, $meta_patch);
			}

			$this->update($datafile_info['id'],$options);
		}

		return [
			'uploaded'=>[
				'uploaded_file_name'=>$uploaded_file_name,
				'base64'=>base64_encode($uploaded_file_name),
			],
			'file_id'=>$this->file_id_by_name($sid,$uploaded_file_name),
			'file_ids'=>array($this->file_id_by_name($sid,$uploaded_file_name)),
		];
	}

	/**
	 * Extract supported microdata files from a ZIP and register each as a data file.
	 *
	 * @param int $sid
	 * @param string $zip_path Absolute path to ZIP in project data folder
	 * @param string $zip_filename Stored ZIP basename
	 * @param bool|int $overwrite
	 * @param int $store_data
	 * @param int|null $user_id
	 * @param array $meta_patch
	 * @param string|null $original_client_name
	 * @return array
	 */
	private function upload_create_from_zip($sid, $zip_path, $zip_filename, $overwrite, $store_data, $user_id, array $meta_patch, $original_client_name = null)
	{
		$this->load->library('Microdata_zip_processor');
		$data_folder = dirname($zip_path);

		$scan = $this->microdata_zip_processor->scan($zip_path);
		if (!$scan['valid']) {
			@unlink($zip_path);
			throw new Exception(implode(' ', $scan['errors']));
		}

		foreach ($scan['files'] as $file) {
			$existing = $this->data_file_by_name($sid, $file['flat_name']);
			if ($existing && !$overwrite && $this->import_status($existing) !== 'importing') {
				@unlink($zip_path);
				throw new Exception(
					"Data file already exists: " . $this->filename_part($file['flat_name']) . ". To overwrite, use the overwrite parameter."
				);
			}
		}

		if ($overwrite) {
			foreach ($scan['files'] as $file) {
				$existing = $this->data_file_by_name($sid, $file['flat_name']);
				if ($existing) {
					$this->prepare_overwrite($sid, $existing);
				}
			}
		}

		$extract = $this->microdata_zip_processor->extract($zip_path, $data_folder, $scan['files']);
		if (!$extract['success']) {
			$this->microdata_zip_processor->cleanup_files($data_folder, isset($extract['extracted_files']) ? $extract['extracted_files'] : array());
			if (file_exists($zip_path)) {
				@unlink($zip_path);
			}
			$message = !empty($extract['errors']) ? implode(' ', $extract['errors']) : 'Failed to extract ZIP file.';
			throw new Exception($message);
		}

		$file_ids = array();
		$uploaded_names = array();
		$wght = $this->max_wght($sid);

		foreach ($extract['extracted_files'] as $flat_name) {
			$existing = $this->data_file_by_name($sid, $flat_name);
			$source_fields = $this->source_fields_from_upload(
				$flat_name,
				$original_client_name ?: $zip_filename,
				$user_id
			);

			if (!$existing) {
				$wght++;
				$options = array(
					'sid' => $sid,
					'file_id' => $this->generate_fileid($sid),
					'file_physical_name' => $flat_name,
					'file_name' => $this->filename_part($flat_name),
					'wght' => $wght,
					'store_data' => $store_data,
					'import_status' => 'importing',
					'created_by' => $user_id,
					'changed_by' => $user_id,
				);
				$options = array_merge($options, $source_fields);
				if (!empty($meta_patch)) {
					$options = array_merge($options, $meta_patch);
				}
				$this->insert($sid, $options);
			} else {
				$options = array(
					'file_physical_name' => $flat_name,
					'file_name' => $this->filename_part($flat_name),
					'store_data' => $store_data,
					'import_status' => $this->overwrite_status($existing),
					'changed_by' => $user_id,
				);
				$options = array_merge($options, $source_fields);
				if (!empty($meta_patch)) {
					$options = array_merge($options, $meta_patch);
				}
				$this->update($existing['id'], $options);
			}

			$file_id = $this->file_id_by_name($sid, $flat_name);
			if ($file_id) {
				$file_ids[] = $file_id;
				$uploaded_names[] = $flat_name;
			}
		}

		if (empty($file_ids)) {
			throw new Exception('No data files were registered from ZIP archive.');
		}

		return array(
			'uploaded' => array(
				'uploaded_file_name' => $uploaded_names[0],
				'uploaded_file_names' => $uploaded_names,
				'base64' => base64_encode($uploaded_names[0]),
				'extracted_from' => $zip_filename,
				'skipped_count' => isset($scan['skipped_count']) ? (int) $scan['skipped_count'] : 0,
			),
			'file_id' => $file_ids[0],
			'file_ids' => $file_ids,
			'extracted_from' => $zip_filename,
		);
	}

	/** Folder (in the project's data folder) holding the old files while an overwrite imports. */
	const IMPORT_BACKUP_DIR = '.import-backup';

	/** Row fields put back when a failed overwrite is undone. */
	private $restore_fields = array(
		'file_physical_name', 'file_name', 'store_data', 'case_count', 'source_format',
		'source_format_version', 'source_upload_filename', 'source_status', 'source_attached_at',
		'source_attached_by', 'description', 'producer', 'data_checks', 'missing_data', 'version', 'notes',
	);

	/**
	 * Import in progress for a data file row: importing (created by an upload, not yet
	 * imported), replacing (an overwrite is importing; the old files are kept aside) or null.
	 */
	public function import_status($datafile)
	{
		$status = is_array($datafile) && isset($datafile['import_status']) ? $datafile['import_status'] : null;
		return in_array($status, array('importing', 'replacing'), true) ? $status : null;
	}

	/** import_status for a row being overwritten. */
	private function overwrite_status($datafile)
	{
		return $this->import_status($datafile) === 'importing' ? 'importing' : 'replacing';
	}

	private function import_backup_dir($sid, $file_id)
	{
		$data_real = $this->get_data_folder_realpath($sid);
		if ($data_real === false) {
			throw new Exception('Data folder not found');
		}
		if (!preg_match('/^[A-Za-z0-9_-]+$/', (string) $file_id)) {
			throw new Exception('Invalid file id');
		}
		return $data_real . DIRECTORY_SEPARATOR . self::IMPORT_BACKUP_DIR . DIRECTORY_SEPARATOR . $file_id;
	}

	/**
	 * Source and CSV files of a data file row that exist on disk (inside the data folder).
	 *
	 * @return string[] absolute paths
	 */
	private function existing_physical_files($sid, array $datafile)
	{
		$data_real = $this->get_data_folder_realpath($sid);
		if ($data_real === false) {
			return array();
		}
		$candidates = array();
		if (!empty($datafile['file_physical_name'])) {
			$candidates[] = $data_real . DIRECTORY_SEPARATOR . basename($datafile['file_physical_name']);
		}
		try {
			$csv = $this->get_file_csv_path($sid, $datafile['file_id']);
			if ($csv) {
				$candidates[] = $csv;
			}
		} catch (Exception $e) {
			// no CSV
		}
		$out = array();
		foreach ($candidates as $path) {
			$real = realpath($path);
			if ($real !== false && is_file($real) && strpos($real, $data_real . DIRECTORY_SEPARATOR) === 0 && !in_array($real, $out, true)) {
				$out[] = $real;
			}
		}
		return $out;
	}

	/**
	 * Before an upload overwrites a data file: a file whose import never finished is simply
	 * cleared; a complete one has its source and CSV moved aside (with its row fields), so
	 * that a failed import of the new file can put them back (fail_import). When an earlier
	 * overwrite is still pending, its backup (the last good data) is kept and the files of
	 * that unfinished upload are cleared.
	 */
	public function prepare_overwrite($sid, array $datafile)
	{
		$status = $this->import_status($datafile);
		if ($status === 'importing') {
			$this->delete_physical_file($sid, $datafile['file_id']);
			return;
		}
		$dir = $this->import_backup_dir($sid, $datafile['file_id']);
		if ($status === 'replacing' && is_file($dir . '/row.json')) {
			foreach ($this->existing_physical_files($sid, $datafile) as $path) {
				@unlink($path);
			}
			return;
		}
		$this->Editor_model->storage_changed($sid);
		if (is_dir($dir)) {
			$this->remove_dir($dir);
		}
		if (!@mkdir($dir, 0777, true) && !is_dir($dir)) {
			throw new Exception('Could not keep the existing data file aside for the overwrite.');
		}
		$row = array();
		foreach ($this->restore_fields as $key) {
			$row[$key] = array_key_exists($key, $datafile) ? $datafile[$key] : null;
		}
		$files = array();
		foreach ($this->existing_physical_files($sid, $datafile) as $path) {
			$target = $dir . DIRECTORY_SEPARATOR . basename($path);
			if (!@rename($path, $target)) {
				// Put back what was moved; nothing has changed yet.
				foreach ($files as $moved) {
					@rename($dir . DIRECTORY_SEPARATOR . $moved, dirname($path) . DIRECTORY_SEPARATOR . $moved);
				}
				$this->remove_dir($dir);
				throw new Exception('Could not keep the existing data file aside for the overwrite.');
			}
			$files[] = basename($path);
		}
		file_put_contents($dir . '/row.json', json_encode(array('row' => $row, 'files' => $files)));
		$this->update($datafile['id'], array('import_status' => 'replacing'));
	}

	/**
	 * The import of a data file succeeded: drop the old files kept for an overwrite, clear
	 * import_status and rename CSV columns for variables renamed on import.
	 */
	public function finish_import($sid, $file_id)
	{
		$datafile = $this->data_file_by_id($sid, $file_id);
		if (!$datafile) {
			return;
		}
		$status = $this->import_status($datafile);
		if ($status === 'replacing') {
			$dir = $this->import_backup_dir($sid, $file_id);
			if (is_dir($dir)) {
				$this->Editor_model->storage_changed($sid);
				$this->remove_dir($dir);
			}
		}
		if ($status !== null) {
			$this->update($datafile['id'], array('import_status' => null));
		}
		$this->apply_variable_renames($sid, $file_id);
	}

	/**
	 * The import of a data file failed. A file created by the upload is removed with its
	 * files; an overwrite gets its old source, CSV and row fields back. A file with no
	 * import in progress is left alone.
	 *
	 * @return string|null removed | kept | null
	 */
	public function fail_import($sid, $file_id)
	{
		$datafile = $this->data_file_by_id($sid, $file_id);
		if (!$datafile) {
			return null;
		}
		$status = $this->import_status($datafile);
		if ($status === 'importing') {
			$this->delete_physical_file($sid, $file_id);
			$this->delete($sid, $file_id);
			$this->Editor_model->storage_changed($sid);
			return 'removed';
		}
		if ($status !== 'replacing') {
			return null;
		}
		$this->Editor_model->storage_changed($sid);
		$dir = $this->import_backup_dir($sid, $file_id);
		$backup = is_file($dir . '/row.json') ? json_decode(file_get_contents($dir . '/row.json'), true) : null;
		// The new upload's files go; the old ones come back.
		foreach ($this->existing_physical_files($sid, $datafile) as $path) {
			@unlink($path);
		}
		$data_real = $this->get_data_folder_realpath($sid);
		if (is_array($backup)) {
			foreach ((array) $backup['files'] as $name) {
				$name = basename($name);
				if (is_file($dir . DIRECTORY_SEPARATOR . $name)) {
					@rename($dir . DIRECTORY_SEPARATOR . $name, $data_real . DIRECTORY_SEPARATOR . $name);
				}
			}
			$row = is_array($backup['row']) ? $backup['row'] : array();
			$row['import_status'] = null;
			$this->update($datafile['id'], $row);
		} else {
			$this->update($datafile['id'], array('import_status' => null));
		}
		if (is_dir($dir)) {
			$this->remove_dir($dir);
		}
		return 'kept';
	}

	/**
	 * Undo imports that never finished: the upload screen was closed before the variables
	 * were imported, or the worker stopped. A data file created by the upload is removed;
	 * an overwrite gets its old files back (fail_import). Only rows unchanged for $hours
	 * and with no import job still queued or running are touched.
	 *
	 * @return array {removed, kept, errors}
	 */
	public function cleanup_stale_imports($hours = 24)
	{
		$cutoff = time() - max(1, (int) $hours) * 3600;
		$rows = $this->db->select('sid, file_id')
			->where_in('import_status', array('importing', 'replacing'))
			->where('changed <', $cutoff)
			->get('editor_data_files')->result_array();
		$out = array('removed' => 0, 'kept' => 0, 'errors' => array());
		if (!$rows) {
			return $out;
		}

		// Imports the worker will still run
		$active = array();
		$jobs = $this->db->select('payload')
			->where('job_type', 'import_microdata')
			->where_in('status', array('pending', 'processing'))
			->get('job_queue')->result_array();
		foreach ($jobs as $job) {
			$payload = json_decode((string) $job['payload'], true);
			if (is_array($payload) && isset($payload['project_id'], $payload['file_id'])) {
				$active[$payload['project_id'] . '/' . $payload['file_id']] = true;
			}
		}

		foreach ($rows as $row) {
			if (isset($active[$row['sid'] . '/' . $row['file_id']])) {
				continue;
			}
			try {
				$outcome = $this->fail_import($row['sid'], $row['file_id']);
				if ($outcome === 'removed' || $outcome === 'kept') {
					$out[$outcome]++;
					log_message('info', 'cleanup_stale_imports: ' . $row['sid'] . '/' . $row['file_id'] . ' ' . $outcome);
				}
			} catch (Exception $e) {
				// e.g. a locked project: tried again at the next run
				$out['errors'][] = $row['sid'] . '/' . $row['file_id'] . ': ' . $e->getMessage();
			}
		}
		return $out;
	}

	/**
	 * Sentence added to an import error: what happened to the data file.
	 */
	public static function fail_import_message($outcome)
	{
		if ($outcome === 'removed') {
			return 'The data file was not added.';
		}
		if ($outcome === 'kept') {
			return 'The existing data file was kept unchanged.';
		}
		return '';
	}

	private function remove_dir($dir)
	{
		if (!is_dir($dir)) {
			return;
		}
		foreach (scandir($dir) as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $entry;
			if (is_dir($path) && !is_link($path)) {
				$this->remove_dir($path);
			} else {
				@unlink($path);
			}
		}
		@rmdir($dir);
		$parent = dirname($dir);
		if (basename($parent) === self::IMPORT_BACKUP_DIR && count(scandir($parent)) <= 2) {
			@rmdir($parent);
		}
	}

	function check_uploaded_file_exists($sid)
	{
		if (isset($_FILES) && isset($_FILES['file'])){
			$filename=$_FILES['file']['name'];
			$filename=$this->filename_part($filename);
			$exists=$this->data_file_by_name($sid,$filename);
			return $exists;
		}

		return false;
	}
	
	

	/**
	 * 
	 * Get path to the data physical file
	 * 
	 */
	function get_file_path($sid,$file_id)
	{
		$datafile=$this->data_file_by_id($sid,$file_id);

		if (!$datafile){
			throw new Exception("Data file ID not found: ");
		}

		$filename=$datafile['file_physical_name'];

		if (empty($filename)){
			throw new Exception("Data file physical name not found: ");
		}

		$project_folder_path=$this->Editor_model->get_project_folder($sid).'/data/';
		try {
			$filepath = $this->resolve_data_folder_file_path($sid, $filename, false);
		} catch (Exception $e) {
			$filepath = null;
		}

		if ($filepath && file_exists($filepath)){
			return $filepath;
		}

		// Resolve CSV path (tries .csv and .CSV for case-sensitive filesystems)
		$filepath_csv=$this->resolve_csv_path($project_folder_path,$this->filename_part(basename($filename)));
		if ($filepath_csv){
			return $filepath_csv;
		}

		throw new Exception("Data file not found: ".$filepath);
	}


	function get_file_csv_path($sid, $file_id)
	{
		$files=$this->get_files_info($sid,$file_id);

		if (!isset($files['csv'])){
			return false;
		}

		$csv_path=$files['csv']['filepath'];

		if (!file_exists($csv_path)){
			return false;
		}

		return $csv_path;
	}

	/**
	 * 
	 * Check data file CSV exists
	 * 
	 */
	function check_csv_exists($sid, $file_id)
	{
		try{
			$csv_path=$this->get_file_csv_path($sid,$file_id);
			
			if (!$csv_path){
				return false;
			}

			return $csv_path;
		}
		catch(Exception $e){
			return false;
		}
	}

	/**
	 * Compare DB variables and CSV columns for a data file; return what is out of sync.
	 *
	 * - columns_to_remove_from_csv: column names in the CSV that are not in the DB (extra in file).
	 * - columns_in_db_not_in_csv: variable names in the DB that are not in the CSV (CSV has fewer columns).
	 *
	 * @param int $sid Project ID
	 * @param string $file_id Data file ID (e.g. F1)
	 * @param bool $include_names Include all variable names from db and csv in the result
	 * @return array db_variable_names, csv_column_names, columns_to_remove_from_csv, columns_in_db_not_in_csv, in_sync, csv_exists
	 */
	function get_columns_out_of_sync($sid, $file_id, $include_names=false)
	{
		$empty_result = array(
			'db_variable_names' => array(),
			'csv_column_names' => array(),
			'columns_to_remove_from_csv' => array(),
			'columns_in_db_not_in_csv' => array(),
			'in_sync' => true,
			'csv_exists' => false,
			'csv_readable' => true,
		);

		$csv_path = $this->get_file_csv_path($sid, $file_id);
		if (!$csv_path || !file_exists($csv_path)) {
			$empty_result['csv_exists'] = false;
			return $empty_result;
		}
		$empty_result['csv_exists'] = true;

		$this->load->model('Editor_variable_model');
		$db_names = $this->Editor_variable_model->get_variable_names_by_file($sid, $file_id);

		try {
			$csv = Reader::createFromPath($csv_path, 'r');
			$csv->setHeaderOffset(0);
			$csv_columns = $csv->getHeader();
			$csv_names = is_array($csv_columns) ? $csv_columns : array();
		} catch (Exception $e) {
			$empty_result['db_variable_names'] = $db_names;
			$empty_result['csv_column_names'] = array();
			$empty_result['in_sync'] = false;
			$empty_result['csv_readable'] = false;
			return $empty_result;
		}

		$columns_to_remove_from_csv = array_values(array_diff($csv_names, $db_names));
		$columns_in_db_not_in_csv = array_values(array_diff($db_names, $csv_names));
		$in_sync = (count($columns_to_remove_from_csv) === 0 && count($columns_in_db_not_in_csv) === 0);

		$result=array();

		if ($include_names){
			$result['db_variable_names'] = $db_names;
			$result['csv_column_names'] = $csv_names;
		}

		//merge with result
		$result=array_merge($result, array(
			'columns_to_remove_from_csv' => $columns_to_remove_from_csv,
			'columns_in_db_not_in_csv' => $columns_in_db_not_in_csv,
			'in_sync' => $in_sync,
			'csv_exists' => true,
			'csv_readable' => true,
		));

		return $result;
	}

	/**
	 * Compact columns-vs-variables status for the data files listing.
	 *
	 * @return array csv_exists, csv_readable, missing_count, extra_count, case_only_count
	 */
	function get_columns_sync_summary($sid, $file_id)
	{
		$this->load->library('Datafile_columns_sync');
		$diff = $this->get_columns_out_of_sync($sid, $file_id);
		return Datafile_columns_sync::summarize($diff);
	}

	/**
	 * Remove variables that are no longer in the data file's CSV.
	 *
	 * Skips variables whose name matches an unmatched CSV column ignoring case
	 * (likely a rename), and variables used as weights by variables that are kept.
	 *
	 * @param int $sid Project ID
	 * @param string $file_id Data file ID
	 * @param bool $dry_run Only report what would be removed
	 * @return array status, removed [{uid,name}], skipped_case, skipped_weight, message
	 */
	function remove_variables_not_in_csv($sid, $file_id, $dry_run = true)
	{
		$this->load->library('Datafile_columns_sync');
		$this->load->model('Editor_variable_model');

		$diff = $this->get_columns_out_of_sync($sid, $file_id);

		$output = array(
			'file_id' => $file_id,
			'status' => 'ok',
			'removed' => array(),
			'skipped_case' => array(),
			'skipped_weight' => array(),
			'message' => '',
		);

		if (empty($diff['csv_exists'])) {
			$output['status'] = 'skipped';
			$output['message'] = 'no_csv';
			return $output;
		}
		if (isset($diff['csv_readable']) && !$diff['csv_readable']) {
			$output['status'] = 'skipped';
			$output['message'] = 'csv_unreadable';
			return $output;
		}

		$missing = $diff['columns_in_db_not_in_csv'];
		if (empty($missing)) {
			return $output;
		}

		$this->db->select('uid,name,var_wgt_id');
		$this->db->where('sid', $sid);
		$this->db->where('fid', $file_id);
		$this->db->where_in('name', $missing);
		$variables = $this->db->get('editor_variables')->result_array();

		$weight_refs = array();
		$uids = array_map('intval', array_column($variables, 'uid'));
		if (!empty($uids)) {
			$this->db->select('uid,var_wgt_id');
			$this->db->where('sid', $sid);
			$this->db->where_in('var_wgt_id', $uids);
			foreach ($this->db->get('editor_variables')->result_array() as $row) {
				$weight_refs[(int) $row['var_wgt_id']][] = (int) $row['uid'];
			}
		}

		$plan = Datafile_columns_sync::plan_removal($variables, $missing, $diff['columns_to_remove_from_csv'], $weight_refs);
		$output['removed'] = $plan['remove'];
		$output['skipped_case'] = $plan['skipped_case'];
		$output['skipped_weight'] = $plan['skipped_weight'];

		if ($dry_run || empty($plan['remove'])) {
			return $output;
		}

		$this->Editor_model->check_project_editable($sid);

		$remove_uids = array_column($plan['remove'], 'uid');

		$this->db->trans_start();
		// Before the rows go: links are found by the variables' vids.
		$this->load->model('Editor_data_relationships_model');
		$this->Editor_data_relationships_model->remove_for_variable_uids($sid, $remove_uids);
		$this->db->where('sid', $sid);
		$this->db->where('fid', $file_id);
		$this->db->where_in('uid', $remove_uids);
		$this->db->delete('editor_variables');

		$this->load->model('Editor_variable_groups_model');
		$this->Editor_variable_groups_model->remove_variable_uids($sid, $remove_uids);
		$this->db->trans_complete();

		if ($this->db->trans_status() === false) {
			throw new Exception('Failed to remove variables for file ' . $file_id);
		}

		return $output;
	}

	function get_tmp_file_info($sid,$fid,$type)
	{
		$datafile=$this->data_file_by_id($sid,$fid);

		if (!$datafile){
			throw new Exception("Data file ID not found: ");
		}

		$filename=$datafile['file_physical_name'];

		if (empty($filename)){
			throw new Exception("Data file not set");
		}

		$filename=$this->filename_part($filename).'.'.$type;
		$this->load->library('Export_storage');
		$filepath=$this->export_storage->find_file($sid,$filename);

		if (!$filepath){
			throw new Exception("Exported file not found: ".$filename);
		}

		return [
			'filename'=>$filename,
			'filepath'=>$filepath,
			'file_info'=>pathinfo($filepath),
			'file_size'=>format_bytes(filesize($filepath)),
		];
	}


	/**
	 * 
	 * Get path for data original + csv file
	 * 
	 */
	function get_files_info($sid,$file_id)
	{
		$datafile=$this->data_file_by_id($sid,$file_id);

		if (!$datafile){
			throw new Exception("Data file ID not found: ");
		}

		$filename=$datafile['file_physical_name'];		

		if (empty($filename)){
			return[
			];
		}

		$filename = basename($filename);
		$project_folder_path=$this->Editor_model->get_project_folder($sid).'/data/';
		$original_path = $this->resolve_data_folder_file_path($sid, $filename, false);

		// CSV path: if uploaded file is already CSV (any case), use its exact path so case-sensitive filesystems find it
		$is_original_csv=(strtolower($this->get_file_extension($filename))==='csv');
		if ($is_original_csv){
			$csv_path=$original_path;
			$csv_filename=$filename;
		} else {
			$base=$this->filename_part($filename);
			$csv_path=$this->resolve_csv_path($project_folder_path,$base);
			$csv_filename=$csv_path ? basename($csv_path) : $base.'.csv';
		}

		$files=array(
			'original'=>array(
				'filename'=>$filename,
				'filepath'=>$original_path,
				'file_exists'=>file_exists($original_path),
				'file_info'=>pathinfo($original_path),
				#'file_size'=>format_bytes(filesize($project_folder_path.$filename)),
			),
			'csv'=>array(
				'filename'=>$csv_filename,
				'filepath'=>$csv_path ?: $project_folder_path.$this->filename_part($filename).'.csv',
				'file_exists'=>$csv_path ? file_exists($csv_path) : false,
				'file_info'=>$csv_path ? pathinfo($csv_path) : pathinfo($project_folder_path.$this->filename_part($filename).'.csv'),
				#'file_size'=>format_bytes(filesize($project_folder_path.$filename_csv)),
			)
		);

		//file sizes
		if ($files['original']['file_exists']){
			$files['original']['file_size']=format_bytes(filesize($original_path));
		}

		if ($files['csv']['file_exists']){
			$files['csv']['file_size']=format_bytes(filesize($files['csv']['filepath']));
		}
		
		return $files;
	}

	/**
	 * Absolute path to the native source file (.dta/.sav) when stored on disk, or null.
	 *
	 * @param int $sid
	 * @param string $file_id
	 * @return string|null
	 */
	function get_source_physical_path($sid, $file_id)
	{
		$datafile = $this->data_file_by_id($sid, $file_id);
		if (!$datafile) {
			return null;
		}

		try {
			$files = $this->get_files_info($sid, $file_id);
		} catch (Exception $e) {
			$files = array();
		}

		if (!empty($files['original']['file_exists']) && !empty($files['original']['filepath'])) {
			$path = $files['original']['filepath'];
			$ext = strtolower($this->get_file_extension($path));
			if (in_array($ext, array('dta', 'sav'), true) && is_file($path)) {
				return $path;
			}
		}

		$project_folder = $this->Editor_model->get_project_folder($sid) . '/data/';
		$base = !empty($datafile['file_name']) ? $datafile['file_name'] : $this->filename_part($datafile['file_physical_name']);
		foreach (array('dta', 'sav') as $ext) {
			$candidate = $project_folder . $base . '.' . $ext;
			if (is_file($candidate)) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Map Stata internal release to display version (e.g. 118 -> 14).
	 *
	 * @param string|int|null $release
	 * @return int|null
	 */
	function stata_version_from_release($release)
	{
		if ($release === null || $release === '') {
			return null;
		}

		$map = array(
			104 => 8, 105 => 9, 108 => 10, 114 => 11, 115 => 12,
			117 => 13, 118 => 14, 119 => 15, 120 => 16, 121 => 17, 122 => 18, 123 => 19,
		);
		$n = (int) $release;
		if ($n <= 0) {
			return null;
		}
		if ($n <= 30) {
			return $n;
		}

		return isset($map[$n]) ? $map[$n] : null;
	}

	/**
	 * Resolve path to CSV file; tries .csv and .CSV so case-sensitive filesystems work.
	 * @param string $dir Directory path (no trailing slash required)
	 * @param string $base Filename without extension
	 * @return string|null Full path if file exists, null otherwise
	 */
	private function resolve_csv_path($dir,$base)
	{
		$dir=rtrim($dir,'/');
		foreach (array('.csv','.CSV') as $ext){
			$path=$dir.'/'.$base.$ext;
			if (file_exists($path) && is_file($path)){
				return $path;
			}
		}
		return null;
	}

	/**
	 * Real path to project data/ directory, or false.
	 *
	 * @param int $sid
	 * @return string|false
	 */
	private function get_data_folder_realpath($sid)
	{
		$project_folder = $this->Editor_model->get_project_folder($sid);
		$project_real = $project_folder ? realpath($project_folder) : false;
		if ($project_real === false) {
			return false;
		}
		$data_dir = $project_real . DIRECTORY_SEPARATOR . 'data';
		return realpath($data_dir) ?: (is_dir($data_dir) ? $data_dir : false);
	}

	/**
	 * Resolve a file name to a path under project/data/ (basename only).
	 *
	 * @param int $sid
	 * @param string $filename
	 * @param bool $must_exist
	 * @return string
	 */
	private function resolve_data_folder_file_path($sid, $filename, $must_exist = false)
	{
		$name = basename((string) $filename);
		if ($name === '' || $name === '.' || $name === '..') {
			throw new Exception('Invalid file name');
		}

		$data_real = $this->get_data_folder_realpath($sid);
		if ($data_real === false) {
			if ($must_exist) {
				throw new Exception('Data folder not found');
			}
			$project_folder = $this->Editor_model->get_project_folder($sid);
			$project_real = $project_folder ? realpath($project_folder) : false;
			if ($project_real === false) {
				throw new Exception('Project folder not found');
			}
			$data_dir = $project_real . DIRECTORY_SEPARATOR . 'data';
			if (!is_dir($data_dir) && !@mkdir($data_dir, 0755, true)) {
				throw new Exception('Data folder not found');
			}
			$data_real = realpath($data_dir) ?: $data_dir;
		}

		$candidate = $data_real . DIRECTORY_SEPARATOR . $name;
		$prefix = $data_real . DIRECTORY_SEPARATOR;
		$resolved = realpath($candidate);

		if ($resolved !== false) {
			if (strpos($resolved, $prefix) !== 0) {
				throw new Exception('Invalid file path');
			}
			if ($must_exist && !is_file($resolved)) {
				throw new Exception('File not found');
			}
			return $resolved;
		}

		if ($must_exist) {
			throw new Exception('File not found');
		}

		return $candidate;
	}

	/**
	 * Rename CSV columns to the variable names the import gave them.
	 *
	 * A variable renamed on import (Variable_name_resolver: X -> X_1 when x is already there)
	 * keeps its file name in doc.name_in_file, while the CSV written from the file still
	 * has the file's column name. A column is renamed only when the header has the file name
	 * and not yet the variable name (exact, case-sensitive), so calling this again changes
	 * nothing.
	 *
	 * @return array [ old column => new column ] applied
	 */
	public function apply_variable_renames($sid, $fid)
	{
		$csv_path = $this->get_file_csv_path($sid, $fid);
		if (!$csv_path || !file_exists($csv_path)) {
			return array();
		}
		$rows = $this->db->query(
			"SELECT name, JSON_UNQUOTE(JSON_EXTRACT(doc, '$.name_in_file')) AS name_in_file"
			. " FROM " . $this->db->dbprefix('editor_variables')
			. " WHERE sid = ? AND fid = ? AND JSON_EXTRACT(doc, '$.name_in_file') IS NOT NULL",
			array((int) $sid, (string) $fid)
		)->result_array();
		if (!$rows) {
			return array();
		}
		$fp = fopen($csv_path, 'r');
		if ($fp === false) {
			return array();
		}
		$header = fgetcsv($fp);
		fclose($fp);
		if (!is_array($header)) {
			return array();
		}
		if (isset($header[0])) {
			$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
		}
		$columns = array_flip($header);
		$map = array();
		foreach ($rows as $row) {
			$from = (string) $row['name_in_file'];
			$to = (string) $row['name'];
			if ($from === '' || $from === 'null' || $from === $to) {
				continue;
			}
			if (isset($columns[$from]) && !isset($columns[$to]) && !isset($map[$from])) {
				$map[$from] = $to;
			}
		}
		if ($map) {
			$this->rewrite_csv_header($sid, $fid, $map);
		}
		return $map;
	}

	/**
	 * Rewrite CSV header with renamed column names. Reads only the first row, then streams the rest.
	 *
	 * @param int $sid Project ID
	 * @param string $fid File ID
	 * @param array $rename_map [ old_name => new_name, ... ]
	 * @throws Exception if CSV not found or write fails
	 */
	public function rewrite_csv_header($sid, $fid, $rename_map)
	{
		if (empty($rename_map)) {
			return;
		}
		$csv_path = $this->get_file_csv_path($sid, $fid);
		if (!$csv_path || !file_exists($csv_path)) {
			throw new Exception("CSV file not found for this data file.");
		}
		$this->Editor_model->storage_changed($sid);
		$fp = fopen($csv_path, 'r');
		if ($fp === false) {
			throw new Exception("Could not open CSV file.");
		}
		$header = fgetcsv($fp);
		if ($header === false) {
			fclose($fp);
			throw new Exception("Could not read CSV header.");
		}
		$pos_after_header = ftell($fp);
		fclose($fp);
		$new_header = array();
		foreach ($header as $col) {
			$new_header[] = isset($rename_map[$col]) ? $rename_map[$col] : $col;
		}
		$tmp_path = $csv_path . '.tmp.' . uniqid();
		$tmp = fopen($tmp_path, 'w');
		if ($tmp === false) {
			throw new Exception("Could not create temporary file.");
		}
		fputcsv($tmp, $new_header);
		$fp = fopen($csv_path, 'r');
		if ($fp === false) {
			fclose($tmp);
			@unlink($tmp_path);
			throw new Exception("Could not reopen CSV file.");
		}
		fseek($fp, $pos_after_header);
		stream_copy_to_stream($fp, $tmp);
		fclose($fp);
		fclose($tmp);
		if (!rename($tmp_path, $csv_path)) {
			@unlink($tmp_path);
			throw new Exception("Could not replace CSV file.");
		}
	}

	/**
	 * 
	 * Get all data files by project ID
	 * 
	 */
    function select_all($sid, $include_file_info=false)
    {
        $this->db->select("*");
		$this->db->where("sid",$sid);
		$this->db->order_by('wght','ASC');
		$this->db->order_by('file_name','ASC');
		$files=$this->db->get("editor_data_files")->result_array();

		if(empty($files)){
			return array();
		}

		//get varcounts
		$varcounts=$this->get_varcount($sid);
		
		//add file_id as key
		$output=array();
		foreach($files as $file){
			$file=$this->public_datafile_row($file);
			$output[$file['file_id']]=$file;
			//add varcounts
			$output[$file['file_id']]['var_count']=isset($varcounts[$file['file_id']]) ? $varcounts[$file['file_id']] : 0;
		}

		//apply sorting to keep files in the order - F1, F2...F9, F10, F11
		$file_keys = array_keys($output);
  		//natsort($file_keys);

		$sorted_files=array();

  		foreach ($file_keys as $key_){
			$sorted_files[$key_] = $output[$key_];
			if($include_file_info){
				$sorted_files[$key_]['file_info']=$this->get_files_info($sid,$key_);
			}
		}

  		return $sorted_files;
	}

	//get an array of all file IDs e.g. F1, F2, ...
    function list($sid)
    {
        $this->db->select("file_id");
        $this->db->where("sid",$sid);
		$result=$this->db->get("editor_data_files")->result_array();
		
		$output=array();
		foreach($result as $row){
			$output[]=$row['file_id'];
		}

		return $output;
	}


	/**
	 * 
	 * Get FILE_ID by file name - e.g. F1, F2, F3
	 */
	function file_id_by_name($sid,$file_name)
	{
		$this->db->select("file_id");
		$this->db->where("sid",$sid);
		$this->db->where("file_name",$this->filename_part($file_name));
		$result=$this->db->get("editor_data_files")->row_array();
		
		if ($result){
			return $result['file_id'];
		}

		return false;
	}


	/**
	 * 
	 * Get a list of all file names with file_id
	 */
	function file_id_name_list($sid)
	{
		$this->db->select("file_id, file_name");
		$this->db->where("sid",$sid);
		$result= $this->db->get("editor_data_files")->result_array();

		$output=array();
		foreach($result as $row)
		{
			$output[$row['file_name']]=$row['file_id'];
		}

		return $output;
	}


	//get data file by file_id
    function data_file_by_id($sid,$file_id)
    {
        $this->db->select("*");
        $this->db->where("sid",$sid);
        $this->db->where("file_id",$file_id);
        return $this->db->get("editor_data_files")->row_array();
	}

	function data_file_by_pk_id($pk_id, $sid=null)
    {
        $this->db->select("*");
        if ($sid){
            $this->db->where("sid",$sid);
        }
        $this->db->where("id",$pk_id);
        return $this->db->get("editor_data_files")->row_array();
	}


	function data_file_by_name($sid,$file_name)
    {
        $this->db->select("*");
        $this->db->where("sid",$sid);
		$file_name=$this->filename_part($file_name);
        $this->db->where("file_name",$file_name);
        return $this->db->get("editor_data_files")->row_array();
	}
	

	function generate_fileid($sid)
    {
        $this->db->select("file_id");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_data_files")->result_array();

		if (!$result){
			return 'F1';
		}

		$max=1;
		foreach($result as $row)
		{
			$val=substr($row['file_id'],1);
			if (strtoupper(substr($row['file_id'],0,1))=='F' && is_numeric($val)){
				if ($val >$max){
					$max=$val;
				}
			}
		}

		return 'F'.($max +1);
	}

	function max_wght($sid)
    {
        $this->db->select("max(wght) as max_wght");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_data_files")->row_array();

		if ($result && is_numeric($result['max_wght'])){
			return $result['max_wght'];
		}

		return 0;
	}


	/**
	 * Source_* fields at upload time (extension-based; version filled later via FastAPI).
	 *
	 * @param string $uploaded_file_name Basename stored on disk
	 * @param string|null $original_client_name Client filename before sanitize
	 * @param int|null $user_id
	 * @return array
	 */
	function source_fields_from_upload($uploaded_file_name, $original_client_name = null, $user_id = null)
	{
		$fields = $this->build_source_fields_from_path($uploaded_file_name, $original_client_name);
		$now = date('U');
		if (!empty($fields['source_format']) && $fields['source_format'] !== 'csv') {
			$fields['source_attached_at'] = $now;
			if ($user_id !== null && $user_id !== '') {
				$fields['source_attached_by'] = (int) $user_id;
			}
		}
		return $fields;
	}

	/**
	 * Build source_* column values from a physical file path (extension-based).
	 * Format version is filled later via FastAPI name-labels when available.
	 *
	 * @param string $filepath Absolute or relative path / basename
	 * @param string|null $upload_filename Original client filename (optional)
	 * @return array Fields suitable for insert/update
	 */
	function build_source_fields_from_path($filepath, $upload_filename = null)
	{
		$basename = basename((string) $filepath);
		$ext = strtolower($this->get_file_extension($basename));
		$out = array(
			'source_status' => 'unknown',
			'source_format' => null,
			'source_format_version' => null,
		);

		if ($upload_filename !== null && $upload_filename !== '') {
			$out['source_upload_filename'] = basename((string) $upload_filename);
		}

		if ($ext === 'csv') {
			$out['source_format'] = 'csv';
			$out['source_status'] = 'not_applicable';
		} elseif ($ext === 'dta' || $ext === 'sav') {
			$out['source_format'] = $ext;
			$out['source_status'] = 'present';
		}

		return $out;
	}

	/**
	 * Apply FastAPI name-labels file_info into source_* columns.
	 *
	 * @param array $file_info From name-labels response key file_info
	 * @return array Partial update for editor_data_files
	 */
	function source_fields_from_file_info(array $file_info)
	{
		$out = array();
		if (!empty($file_info['format'])) {
			$out['source_format'] = strtolower((string) $file_info['format']);
		}
		if (array_key_exists('format_version', $file_info) && $file_info['format_version'] !== null && $file_info['format_version'] !== '') {
			$out['source_format_version'] = (string) $file_info['format_version'];
		}
		if (!empty($out['source_format'])) {
			if ($out['source_format'] === 'csv') {
				$out['source_status'] = 'not_applicable';
			} else {
				$out['source_status'] = 'present';
			}
		}
		return $out;
	}

	/**
	 * 
	 * Clean up data files
	 * 
	 *  - store_data=0: remove source and CSV (metadata-only / clear data)
	 *  - store_data=1: keep source and CSV (no longer deletes originals after conversion)
	 * 
	 */
	function cleanup($sid, $file_id=null)
	{
		$this->Editor_model->check_project_editable($sid);

		$files=[];
		if ($file_id){

			$file=$this->data_file_by_id($sid,$file_id);
			
			if (!$file){
				throw new Exception("Data file not found: " . $file_id);
			}

			$files[]=$file;
		}
		else {
			$files=$this->select_all($sid);
		}

		//get project folder
		$project_folder=$this->Editor_model->get_project_folder($sid);

		$output=array(
			'processed' => 0,
			'deleted' => 0,
			'skipped' => 0,
			'files' => array()
		);

		foreach($files as $file){
			$output['processed']++;

			// Skip if file_physical_name is empty
			if (empty($file['file_physical_name'])) {
				$output['skipped']++;
				$output['files'][] = [
					'file_id' => $file['file_id'],
					'file_name' => $file['file_name'],
					'file_physical_name' => $file['file_physical_name'],
					'status' => 'skipped',
				];
				continue;
			}

			//is csv file?
			$is_csv=strtolower($this->get_file_extension($file['file_physical_name']))=='csv';

			//data csv file name
			$filename_csv=$file['file_name'].'.csv';

			//original file path
			$original_path=$project_folder.'/data/'.$file['file_physical_name'];

			//csv file path
			$csv_path=$project_folder.'/data/'.$filename_csv;

			// store_data==0: remove source and working CSV (clear data / metadata-only)
			if ($file['store_data']==0){
				$paths_to_delete = array();
				if (!$is_csv) {
					$paths_to_delete[] = array('path' => $original_path, 'name' => $file['file_physical_name'], 'type' => 'original');
				}
				$paths_to_delete[] = array('path' => $csv_path, 'name' => $filename_csv, 'type' => 'csv');

				$seen = array();
				foreach ($paths_to_delete as $item) {
					$real = realpath($item['path']);
					$key = $real !== false ? $real : $item['path'];
					if (isset($seen[$key])) {
						continue;
					}
					$seen[$key] = true;

					if (file_exists($item['path']) && is_file($item['path'])) {
						unlink($item['path']);
						$this->Editor_model->storage_changed($sid);
						$output['deleted']++;
						$output['files'][] = array(
							'file_id' => $file['file_id'],
							'file_name' => $item['name'],
							'file_physical_name' => $item['name'],
							'status' => 'deleted',
							'type' => $item['type'],
						);
					} else {
						$output['skipped']++;
						$output['files'][] = array(
							'file_id' => $file['file_id'],
							'file_name' => $item['name'],
							'file_physical_name' => $item['name'],
							'status' => 'skipped',
						);
					}
				}

				$fmt = isset($file['source_format']) ? strtolower((string) $file['source_format']) : '';
				$ext = strtolower($this->get_file_extension($file['file_physical_name']));
				if (in_array($fmt, array('dta', 'sav'), true) || in_array($ext, array('dta', 'sav'), true)) {
					$this->update($file['id'], array('source_status' => 'missing'));
				}
			}
			else{
				// store_data=1: keep source file and working CSV
				$output['skipped']++;
				$output['files'][] = [
					'file_id' => $file['file_id'],
					'file_name' => $file['file_physical_name'],
					'file_physical_name' => $file['file_physical_name'],
					'status' => 'skipped',
					'reason' => 'source file retained (store_data=1)',
				];
			}

		}

		return $output;
	}


	private function get_file_extension($filename)
	{
		if (empty($filename)){
			return '';
		}

		$info=pathinfo($filename);
		return $info['extension'];
	}


	/**
	 * Delete the data stored for a file: the uploaded original (.dta / .sav / .csv) and the
	 * working CSV. The file definition and its variables are kept. A Stata / SPSS file is
	 * marked source_status = missing, as cleanup() does (FINDINGS F-55).
	 *
	 * @return bool true if any file was deleted; false if the file is unknown or nothing was deleted
	 */
	function delete_physical_file($sid,$file_id)
	{
		$this->Editor_model->check_project_editable($sid);
		$this->Editor_model->storage_changed($sid);

		$datafile = $this->data_file_by_id($sid, $file_id);
		if (!$datafile) {
			return false;
		}

		$project_folder = $this->Editor_model->get_project_folder($sid);
		$data_real = $this->get_data_folder_realpath($sid);
		if ($data_real === false) {
			return false;
		}
		$data_prefix = $data_real . DIRECTORY_SEPARATOR;

		$paths = array();
		if (!empty($datafile['file_physical_name'])) {
			try {
				$paths[] = $this->resolve_data_folder_file_path($sid, $datafile['file_physical_name'], false);
			} catch (Exception $e) {
				// skip unsafe path
			}
		}
		$csv_path = $this->get_file_csv_path($sid, $file_id);
		if ($csv_path) {
			$paths[] = $csv_path;
		} elseif (!empty($datafile['file_name'])) {
			$paths[] = $this->resolve_data_folder_file_path($sid, $datafile['file_name'] . '.csv', false);
		}

		$deleted_any = false;
		$seen = array();
		foreach ($paths as $path) {
			$real = realpath($path);
			if ($real === false) {
				continue;
			}
			if (strpos($real, $data_prefix) !== 0) {
				continue;
			}
			$key = $real;
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			if (is_file($real)) {
				if (@unlink($real)) {
					$deleted_any = true;
				}
			}
		}

		$fmt = isset($datafile['source_format']) ? strtolower((string) $datafile['source_format']) : '';
		$ext = !empty($datafile['file_physical_name'])
			? strtolower((string) $this->get_file_extension($datafile['file_physical_name']))
			: '';
		if (!empty($datafile['id']) && (in_array($fmt, array('dta', 'sav'), true) || in_array($ext, array('dta', 'sav'), true))) {
			$this->update($datafile['id'], array('source_status' => 'missing'));
		}

		return $deleted_any;
	}

	function delete($sid,$file_id)
    {        
		$this->Editor_model->check_project_editable($sid);

        $this->db->where("sid",$sid);
        $this->db->where("file_id",$file_id);
        $this->db->delete("editor_data_files");
		$this->delete_variables($sid,$file_id);

		// Links to or from this file no longer resolve.
		$this->load->model('Editor_data_relationships_model');
		$this->Editor_data_relationships_model->remove_for_files($sid, array($file_id));
	}

	/**
	 * Delete every variable in a data file. By default also drops those UIDs from
	 * variable groups (F-48 / P2-28). Pass $clean_groups = false when the caller
	 * will remap memberships by VID after recreating the variables (JSON replace).
	 *
	 * @return int[] deleted uids
	 */
	function delete_variables($sid, $file_id, $clean_groups = true)
	{
		$sid = (int) $sid;
		$this->db->select('uid');
		$this->db->where('sid', $sid);
		$this->db->where('fid', $file_id);
		$rows = $this->db->get('editor_variables')->result_array();
		$uids = array();
		foreach ($rows as $row) {
			$uids[] = (int) $row['uid'];
		}
		if ($clean_groups && $uids) {
			$this->load->model('Editor_variable_groups_model');
			$this->Editor_variable_groups_model->remove_variable_uids($sid, $uids);
		}
		$this->db->where('sid', $sid);
		$this->db->where('fid', $file_id);
		$this->db->delete('editor_variables');
		return $uids;
	}


	/**
	*
	* insert new file and return the new file id
	*
	* @options - array()
	*/
	function insert($sid,$options)
	{		
		$this->Editor_model->check_project_editable($sid);

		$data=array();
		//$data['created']=date("U");
		//$data['changed']=date("U");
		
		foreach($options as $key=>$value){
			if (in_array($key,$this->data_file_fields) ){
				$data[$key]=$value;
			}
		}
		$data=$this->trim_text_fields($data);

		if(!isset($data['created'])){
			$data['created']=date("U");
		}

		if(!isset($data['changed'])){
			$data['changed']=date("U");
		}

		//filename
		if ($data['file_name']){
			$data['file_name']=$this->filename_part($data['file_name']);
		}

		$data['sid']=$sid;
		if (!empty($data['file_id'])) {
			$this->assert_file_id_available($sid, $data['file_id']);
		}
		$result=$this->db->insert('editor_data_files', $data);

		if ($result===false){
			throw new MY_Exception($this->db->_error_message());
		}
		
		return $this->db->insert_id();
	}

	/**
	 * 
	 * Get filename without file extension
	 * 
	 */
	function filename_part($filename)
	{
		$filename = (string) $filename;
		$ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
		// Strip only known data-file extensions. A documentation name such as
		// "wave.1.household" or "file.v1" must keep its dots.
		$known = array('csv', 'dta', 'sav', 'zip', 'txt', 'dat', 'nsdstat');
		if ($ext !== '' && in_array($ext, $known, true)) {
			return pathinfo($filename, PATHINFO_FILENAME);
		}
		return $filename;
	}

	/**
	 * file_id must be unique inside a project.
	 *
	 * @param int $sid
	 * @param string $file_id
	 * @param int|null $except_pk Existing row allowed to keep this id
	 */
	function assert_file_id_available($sid, $file_id, $except_pk = null)
	{
		$file_id = trim((string) $file_id);
		if ($file_id === '') {
			throw new Exception('FILE_ID is required');
		}
		$existing = $this->data_file_by_id($sid, $file_id);
		if ($existing && ($except_pk === null || (int) $existing['id'] !== (int) $except_pk)) {
			throw new Exception('FILE_ID already exists. The FILE_ID should be unique.');
		}
	}

	/**
	 * Drop storage / audit columns that clients must not write.
	 *
	 * @param array $options
	 * @return array
	 */
	function strip_internal_fields(array $options)
	{
		foreach (array(
			'id', 'sid', 'created', 'changed', 'created_by', 'changed_by',
			'data_changed', 'source_attached_at', 'source_attached_by',
		) as $key) {
			unset($options[$key]);
		}
		return $options;
	}

	/**
	 * Remove leading and trailing whitespace from documentation text.
	 *
	 * @param array $data
	 * @return array
	 */
	function trim_text_fields(array $data)
	{
		foreach (array('file_name', 'description', 'producer', 'data_checks', 'missing_data', 'version', 'notes') as $field) {
			if (isset($data[$field]) && is_string($data[$field])) {
				$data[$field] = trim($data[$field]);
			}
		}
		return $data;
	}
	
	
	/**
	*
	* update file
	*
	* @options - array()
	*/
	/**
	 * Bump data_changed when CSV/source content changes (not description edits).
	 * Also marks every variable in the file stale (P2-14).
	 *
	 * @param int $sid
	 * @param string $file_id fid (F1, …)
	 * @return int unix timestamp written
	 */
	function bump_data_changed($sid, $file_id)
	{
		$sid = (int) $sid;
		$file = $this->data_file_by_id($sid, $file_id);
		if (!$file) {
			throw new Exception("DATA_FILE_NOT_FOUND: " . $file_id);
		}
		$this->Editor_model->check_project_editable($sid);
		$now = (int) date('U');
		$this->db->where('id', (int) $file['id']);
		$this->db->update('editor_data_files', array(
			'data_changed' => $now,
			'changed' => $now,
		));
		$this->load->model('Editor_variable_stats_model');
		$this->Editor_variable_stats_model->mark_stale_for_file($sid, $file['file_id']);
		return $now;
	}

	function update($id,$options)
	{
		$data_file=$this->data_file_by_pk_id($id);

		if (!$data_file){
			throw new Exception("DATA_FILE_NOT_FOUND: " . $id);
		}

		$this->Editor_model->check_project_editable($data_file['sid']);

		$data=array();
		
		foreach($options as $key=>$value)
		{
			if ($key=='id'){
				continue;
			}

			if (in_array($key,$this->data_file_fields) ){
				$data[$key]=$value;
			}
		}
		$data=$this->trim_text_fields($data);

		$data['changed']=date("U");
		unset($data['sid'], $data['created'], $data['created_by']);

		//filename
		if (isset($data['file_name'])){
			$data['file_name']=$this->filename_part($data['file_name']);
		}

		if (isset($data['file_id'])) {
			$this->assert_file_id_available($data_file['sid'], $data['file_id'], $id);
		}
		
		$this->db->where('id',$id);
		$result=$this->db->update('editor_data_files', $data);

		if ($result===false){
			throw new MY_Exception($this->db->_error_message());
		}
		
		return TRUE;
	}


	/**
	 * 
	 * 
	 * Update data file by file name
	 * 
	 * @sid - project ID
	 * @file_name - data file name without file extension
	 * @options - array of fields
	 * 
	 */
	function update_by_filename($sid,$file_name,$options)
	{
		// Check if project is locked
		$this->Editor_model->check_project_editable($sid);

		foreach($options as $key=>$value){
			if ($key=='id'){
				unset($options[$key]);
			}

			if (!in_array($key,$this->data_file_fields) ){
				unset($options[$key]);
			}
		}
		$options=$this->trim_text_fields($options);

		$options['changed']=date("U");
		
		$this->db->where('sid',$sid);
		$this->db->where('file_name',$file_name);
		$result=$this->db->update('editor_data_files', $options);

		if ($result===false){
			throw new MY_Exception($this->db->_error_message());
		}
		
		return TRUE;
	}


	/**
	 * Duplicate a data file: create a new data file, copy its variables with everything
	 * they own (documentation, value labels, original labels, statistics, frequencies,
	 * missing-value declarations), then copy the source and CSV files.
	 * New file_id and file_name are generated. Variable vids are reassigned (project-wide
	 * unique). Weight references (var_wgt_id, computed_weight_uid) point to the copies.
	 * All database work is one transaction; any failure, including a failed file copy,
	 * leaves the project as it was (FINDINGS F-05, review P0-2).
	 *
	 * @param int $sid Project ID
	 * @param string $source_file_id Source data file ID (e.g. F1)
	 * @param int|null $user_id User ID for created_by/changed_by
	 * @return array The new data file row (with file_id, file_name, etc.)
	 */
	function duplicate_datafile($sid, $source_file_id, $user_id = null)
	{
		$this->Editor_model->check_project_editable($sid);
		// Copies the variable tables, so the project must be on the current layout (F-17).
		$this->Editor_model->check_project_data_current($sid);
		$this->Editor_model->storage_changed($sid);

		$source = $this->data_file_by_id($sid, $source_file_id);
		if (!$source) {
			throw new Exception("Data file not found: " . $source_file_id);
		}

		$new_file_id = $this->generate_fileid($sid);
		$base_name = $this->filename_part($source['file_name']);
		$new_file_name = $base_name . '_copy';
		$counter = 0;
		while ($this->data_file_by_name($sid, $new_file_name)) {
			$counter++;
			$new_file_name = $base_name . '_copy' . ($counter > 1 ? $counter : '');
		}
		$ext = $this->get_file_extension($source['file_physical_name']);
		$new_file_physical_name = $new_file_name . ($ext ? '.' . $ext : '');
		$new_csv_name = $new_file_name . '.csv';

		$project_folder = $this->Editor_model->get_project_folder($sid);
		$data_folder = rtrim($project_folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR;

		$now = date("U");
		$options = array(
			'sid' => $sid,
			'file_id' => $new_file_id,
			'file_name' => $new_file_name,
			'file_physical_name' => $new_file_physical_name,
			'description' => $source['description'],
			'case_count' => $source['case_count'],
			'var_count' => $source['var_count'],
			'producer' => $source['producer'],
			'data_checks' => $source['data_checks'],
			'missing_data' => $source['missing_data'],
			'version' => $source['version'],
			'notes' => $source['notes'],
			'metadata' => $source['metadata'],
			'wght' => $this->max_wght($sid) + 1,
			'store_data' => isset($source['store_data']) ? (int)$source['store_data'] : 1,
			'source_format' => isset($source['source_format']) ? $source['source_format'] : null,
			'source_format_version' => isset($source['source_format_version']) ? $source['source_format_version'] : null,
			'source_upload_filename' => isset($source['source_upload_filename']) ? $source['source_upload_filename'] : null,
			'source_status' => isset($source['source_status']) ? $source['source_status'] : 'unknown',
			'source_attached_at' => isset($source['source_attached_at']) ? $source['source_attached_at'] : null,
			'source_attached_by' => isset($source['source_attached_by']) ? $source['source_attached_by'] : null,
			'created' => $now,
			'changed' => $now,
			'created_by' => $user_id,
			'changed_by' => $user_id,
		);

		$this->load->library('Variable_service');
		$copied_files = array();
		$this->db->trans_begin();
		try {
			if (!$this->db->insert('editor_data_files', $options) || !$this->db->insert_id()) {
				$err = $this->db->error();
				throw new Exception("Failed to insert duplicate data file: " . $err['message']);
			}

			$uid_map = $this->duplicate_variable_rows($sid, $source_file_id, $new_file_id, $user_id, $now);
			$this->variable_service->copy_variable_children($sid, $sid, $uid_map);

			if ($this->db->trans_status() === false) {
				$err = $this->db->error();
				throw new Exception("DATAFILE_DUPLICATE_FAILED: " . $err['message']);
			}

			$copied_files = $this->duplicate_datafile_files($sid, $source_file_id, $data_folder, $new_file_physical_name, $new_csv_name);
			$this->db->trans_commit();
		} catch (Exception $e) {
			$this->db->trans_rollback();
			foreach ($copied_files as $path) {
				@unlink($path);
			}
			throw $e;
		}

		return $this->data_file_by_id($sid, $new_file_id);
	}

	/**
	 * Copy a data file's editor_variables rows to a new file id: every column except
	 * uid, new vids, weights pointing to the copies. user_missings is not copied (the
	 * declarations live in variable_missing). Part of duplicate_datafile's transaction.
	 *
	 * @return array old_uid => new_uid
	 */
	private function duplicate_variable_rows($sid, $source_file_id, $new_file_id, $user_id, $now)
	{
		$this->db->select('*');
		$this->db->where('sid', $sid);
		$this->db->where('fid', $source_file_id);
		$this->db->order_by('sort_order, uid');
		$variables = $this->db->get('editor_variables')->result_array();

		$used_vids = $this->variable_service->load_used_vids($sid);
		$uid_map = array();
		$weights = array(); // new_uid => old weight uid

		foreach ($variables as $row) {
			$old_uid = (int) $row['uid'];
			$old_wgt = isset($row['var_wgt_id']) ? (int) $row['var_wgt_id'] : 0;
			unset($row['uid']);
			$row['sid'] = (int) $sid;
			$row['fid'] = $new_file_id;
			$row['vid'] = $this->variable_service->mint_vid($sid, $used_vids);
			$row['var_wgt_id'] = 0;
			if (array_key_exists('user_missings', $row)) {
				$row['user_missings'] = null;
			}
			if (array_key_exists('created', $row)) {
				$row['created'] = $now;
				$row['changed'] = $now;
				$row['created_by'] = $user_id;
				$row['changed_by'] = $user_id;
			}
			if (!$this->db->insert('editor_variables', $row)) {
				$err = $this->db->error();
				throw new Exception("Failed to copy variable " . $row['name'] . ": " . $err['message']);
			}
			$new_uid = (int) $this->db->insert_id();
			$uid_map[$old_uid] = $new_uid;
			if ($old_wgt > 0) {
				$weights[$new_uid] = $old_wgt;
			}
		}

		// Weights are always in the same file, so every weight has a copy.
		foreach ($weights as $new_uid => $old_wgt) {
			$this->db->where('uid', $new_uid);
			$this->db->update('editor_variables', array(
				'var_wgt_id' => isset($uid_map[$old_wgt]) ? $uid_map[$old_wgt] : 0,
			));
		}

		return $uid_map;
	}

	/**
	 * Copy the source data file and its working CSV for duplicate_datafile.
	 *
	 * @return string[] paths written (for clean-up if the duplicate is rolled back)
	 */
	private function duplicate_datafile_files($sid, $source_file_id, $data_folder, $new_file_physical_name, $new_csv_name)
	{
		$written = array();

		// Copy source file when present (keep file_physical_name as source, not CSV)
		$source_physical_path = null;
		try {
			$source_physical_path = $this->get_file_path($sid, $source_file_id);
		} catch (Exception $e) {
			$source_physical_path = null;
		}
		if ($source_physical_path && file_exists($source_physical_path) && is_file($source_physical_path)) {
			$dest_physical_path = $data_folder . $new_file_physical_name;
			$src_real = realpath($source_physical_path);
			$dest_real = file_exists($dest_physical_path) ? realpath($dest_physical_path) : false;
			if ($src_real === false || $dest_real === false || $src_real !== $dest_real) {
				if (!copy($source_physical_path, $dest_physical_path)) {
					throw new Exception("Failed to copy source data file to " . $new_file_physical_name);
				}
				$written[] = $dest_physical_path;
			}
		}

		// Copy working CSV when distinct from source
		$source_csv_path = $this->get_file_csv_path($sid, $source_file_id);
		$dest_csv_path = $data_folder . $new_csv_name;
		if ($source_csv_path && file_exists($source_csv_path) && is_file($source_csv_path)) {
			$src_csv_real = realpath($source_csv_path);
			$src_phys_real = ($source_physical_path && file_exists($source_physical_path)) ? realpath($source_physical_path) : false;
			if ($src_csv_real === false || $src_phys_real === false || $src_csv_real !== $src_phys_real) {
				if (!copy($source_csv_path, $dest_csv_path)) {
					foreach ($written as $path) {
						@unlink($path);
					}
					throw new Exception("Failed to copy data file to " . $new_csv_name);
				}
				$written[] = $dest_csv_path;
			}
		}

		return $written;
	}

	function get_varcount($sid)
	{
		$this->db->select("sid,fid, count(*) as varcount");
		$this->db->where("sid",$sid);
		$this->db->group_by("sid,fid");
		$result= $this->db->get("editor_variables")->result_array();		

		$output=array();
		foreach($result as $row)
		{
			$output[$row['fid']]=$row['varcount'];
		}

		return $output;
	}


	function get_file_varcount($sid,$file_id)
	{
		$this->db->select("count(sid) as varcount");
		$this->db->where("sid",$sid);
		$this->db->where("fid",$file_id);
		$result= $this->db->get("editor_variables")->row_array();
		return $result['varcount'];
	}


	/**
	 * 
	 * 
	 * Validate data file
	 * @options - array of fields
	 * @is_new - boolean - for new records
	 * 
	 **/
	function validate($options,$is_new=true)
	{		
		$this->load->library("form_validation");
		$this->form_validation->reset_validation();
		$this->form_validation->set_data($options);
	
		//validation rules for a new record
		if($is_new){				
			#$this->form_validation->set_rules('surveyid', 'IDNO', 'xss_clean|trim|max_length[255]|required');
			//$this->form_validation->set_rules('file_id', 'File ID', 'required|xss_clean|trim|max_length[50]');	
			$this->form_validation->set_rules('file_name', 'File name', 'required|trim|max_length[200]');	
			$this->form_validation->set_rules('case_count', 'Case count', 'xss_clean|trim|max_length[10]');	
			$this->form_validation->set_rules('var_count', 'Variable count', 'xss_clean|trim|max_length[10]');	
			$this->form_validation->set_rules('producer', 'Producer', 'trim|max_length[255]');
			$this->form_validation->set_rules('version', 'Version', 'trim|max_length[255]');

			
			//file id
			$this->form_validation->set_rules(
				'file_id', 
				'File ID',
				array(
					"required",
					"max_length[50]",
					"trim",
					"alpha_dash",
					"xss_clean",
					//array('validate_file_id',array($this, 'validate_file_id')),				
				)		
			);

		}
		
		if ($this->form_validation->run() == TRUE){
			return TRUE;
		}
		
		//failed
		$errors=$this->form_validation->error_array();
		$error_str=$this->form_validation->error_array_to_string($errors);
		throw new ValidationException("VALIDATION_ERROR: ".$error_str, $errors);
	}

	//validate data file ID
	public function validate_file_id($file_id)
	{	
		$sid=null;
		if(array_key_exists('sid',$this->form_validation->validation_data)){
			$sid=$this->form_validation->validation_data['sid'];
		}

		//list of all existing FileIDs
		$files=$this->list($sid);

		if(in_array($file_id,$files)){
			$this->form_validation->set_message(__FUNCTION__, 'FILE_ID already exists. The FILE_ID should be unique.' );
			return false;
		}

		return true;
	}


	//decode all encoded fields
	function decode_encoded_fields($data)
	{
		if(!$data){
			return $data;
		}

		foreach($data as $key=>$value){
			if(in_array($key,$this->encoded_fields)){
				$data[$key]=$this->decode_metadata($value);
			}
		}
		return $data;
	}

	//decode multiple rows
	function decode_encoded_fields_rows($data)
	{
		$result=array();
		foreach($data as $row){
			$result[]=$this->decode_encoded_fields($row);
		}
		return $result;
	}


	//encode metadata for db storage
    public function encode_metadata($metadata_array)
    {
        return base64_encode(serialize($metadata_array));
    }


    //decode metadata to array
    public function decode_metadata($metadata_encoded)
    {
        return unserialize(base64_decode((string)$metadata_encoded));
	}


	/**
	 * 
	 * Create new data file by uploading a data file (csv, dta, sav)
	 * 
	 */
	function temp_upload_file($sid)
	{
		//upload file
		$upload_result=$this->Editor_resource_model->upload_file($sid,$file_type='_tmp',$file_field_name='file', $remove_spaces=false);
		$uploaded_file_name=$upload_result['file_name'];
		$uploaded_path=$upload_result['full_path'];

		return [
			'uploaded_file_name'=>$uploaded_file_name,
			'base64'=>base64_encode($uploaded_file_name),
			'uploaded_path'=>$uploaded_path
		];
	}

	function data_file_generate_fileid($sid)
    {
        $this->db->select("file_id");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_data_files")->result_array();

		if (!$result){
			return 'F1';
		}

		$max=1;
		foreach($result as $row)
		{
			$val=substr($row['file_id'],1);
			if (strtoupper(substr($row['file_id'],0,1))=='F' && is_numeric($val)){
				if ($val >$max){
					$max=$val;
				}
			}
		}

		return 'F'.($max +1);
	}

	function data_file_insert($sid,$options)
	{		
		// Check if project is locked
		$this->Editor_model->check_project_editable($sid);

		$data=array();
		$data['created']=date("U");
		$data['changed']=date("U");
		
		foreach($options as $key=>$value){
			if (in_array($key,$this->data_file_fields) ){
				$data[$key]=$value;
			}
		}
		$data=$this->trim_text_fields($data);

		//filename
		if ($data['file_name']){
			$data['file_name']=$this->filename_part($data['file_name']);
			
			// Validate file name if physical name is provided
			if (isset($data['file_physical_name'])) {
				validate_filename($data['file_physical_name'], 200);
			}
		}

		$data['sid']=$sid;
		if (!empty($data['file_id'])) {
			$this->assert_file_id_available($sid, $data['file_id']);
		}
		$result=$this->db->insert('editor_data_files', $data);

		if ($result===false){
			throw new MY_Exception($this->db->_error_message());
		}
		
		return $this->db->insert_id();
	}

	function data_file_filename_part($filename)
	{
		return $this->filename_part($filename);
	}

	function data_file_update($id,$options)
	{
		// Get the project ID from the data file
		$this->db->select('sid');
		$this->db->where('id', $id);
		$data_file = $this->db->get('editor_data_files')->row_array();
		
		if (!$data_file) {
			throw new Exception("DATA_FILE_NOT_FOUND: " . $id);
		}
		
		// Check if project is locked
		$this->Editor_model->check_project_editable($data_file['sid']);

		$data=array();
		
		foreach($options as $key=>$value)
		{
			if ($key=='id'){
				continue;
			}

			if (in_array($key,$this->data_file_fields) ){
				$data[$key]=$value;
			}
		}
		$data=$this->trim_text_fields($data);

		$data['changed']=date("U");
		unset($data['sid'], $data['created'], $data['created_by']);

		if (isset($data['file_physical_name'])) {
			validate_filename($data['file_physical_name'], 200);
			$data['file_physical_name'] = basename($data['file_physical_name']);
		}

		if (isset($data['file_id'])) {
			$this->assert_file_id_available($data_file['sid'], $data['file_id'], $id);
		}

		// Handle file name change - rename physical files
		if (isset($data['file_name'])){
			$new_file_name = $this->filename_part($data['file_name']);
			$old_data_file = $this->data_file_by_pk_id($id, $data_file['sid']);
			
			if ($old_data_file && $old_data_file['file_name'] != $new_file_name) {
				// Validate the new file name
				validate_filename($new_file_name, 200);
				
				// Check if new file name already exists
				$existing_file = $this->data_file_by_name($data_file['sid'], $new_file_name);
				if ($existing_file && (int)$existing_file['id'] !== (int)$id) {
					throw new Exception("Data file name '{$new_file_name}' already exists");
				}
				
				$new_physical_name = $this->rename_physical_files(
					$data_file['sid'],
					$old_data_file['file_name'],
					$new_file_name,
					isset($old_data_file['file_physical_name']) ? $old_data_file['file_physical_name'] : ''
				);
				$data['file_physical_name'] = $new_physical_name;

				$upload_ext = strtolower($this->get_file_extension($new_physical_name));
				if ($upload_ext !== '') {
					$data['source_upload_filename'] = $new_file_name . '.' . $upload_ext;
				}
			}
		}
		
		$this->db->where('id',$id);
		$result=$this->db->update('editor_data_files', $data);

		if ($result===false){
			throw new MY_Exception($this->db->_error_message());
		}
		
		return TRUE;
	}

	/**
	 * Rename physical files when logical data file name changes.
	 * Renames working CSV and any Stata/SPSS source siblings ({file_name}.csv, .dta, .sav).
	 *
	 * @param int $sid
	 * @param string $old_file_name Logical name (no extension)
	 * @param string $new_file_name Logical name (no extension)
	 * @param string $old_physical_name Previous file_physical_name value
	 * @return string New file_physical_name
	 */
	private function rename_physical_files($sid, $old_file_name, $new_file_name, $old_physical_name = '')
	{
		$old_file_name = $this->filename_part($old_file_name);
		$new_file_name = $this->filename_part($new_file_name);

		if ($old_file_name === $new_file_name) {
			return $old_physical_name !== '' ? $old_physical_name : ($new_file_name . '.csv');
		}

		$project_folder = $this->Editor_model->get_project_folder($sid);
		$data_folder = rtrim($project_folder, '/') . '/data/';

		if (!is_dir($data_folder)) {
			return $this->resolve_physical_name_after_rename($data_folder, $new_file_name, $old_physical_name);
		}

		$renamed_realpaths = array();

		// Working CSV
		$old_csv = $this->resolve_csv_path($data_folder, $old_file_name);
		if ($old_csv) {
			$new_csv = $data_folder . $new_file_name . '.csv';
			$this->safe_rename_data_file($old_csv, $new_csv, $renamed_realpaths);
		}

		// Stata / SPSS source files keyed by logical file_name
		foreach (array('dta', 'sav') as $ext) {
			$old_path = $data_folder . $old_file_name . '.' . $ext;
			$new_path = $data_folder . $new_file_name . '.' . $ext;
			if (is_file($old_path)) {
				$this->safe_rename_data_file($old_path, $new_path, $renamed_realpaths);
			}
		}

		// Legacy row where file_physical_name basename differs from file_name
		if ($old_physical_name !== '') {
			$old_phys_path = $data_folder . $old_physical_name;
			$old_phys_base = $this->filename_part($old_physical_name);
			if ($old_phys_base !== $old_file_name && is_file($old_phys_path)) {
				$ext = strtolower($this->get_file_extension($old_physical_name));
				if ($ext === '') {
					$ext = 'csv';
				}
				$new_phys_path = $data_folder . $new_file_name . '.' . $ext;
				$this->safe_rename_data_file($old_phys_path, $new_phys_path, $renamed_realpaths);
			}
		}

		return $this->resolve_physical_name_after_rename($data_folder, $new_file_name, $old_physical_name);
	}

	/**
	 * @param string $old_path
	 * @param string $new_path
	 * @param array $renamed_realpaths Tracks paths already renamed in this operation
	 */
	private function safe_rename_data_file($old_path, $new_path, &$renamed_realpaths)
	{
		if (!is_file($old_path)) {
			return;
		}

		$old_real = realpath($old_path);
		if ($old_real && in_array($old_real, $renamed_realpaths, true)) {
			return;
		}

		if (file_exists($new_path)) {
			$new_real = realpath($new_path);
			if ($old_real && $new_real && $old_real === $new_real) {
				return;
			}
			throw new Exception("Cannot rename: target already exists: " . basename($new_path));
		}

		if (!@rename($old_path, $new_path)) {
			throw new Exception(
				"Failed to rename file from " . basename($old_path) . " to " . basename($new_path)
			);
		}

		$new_real = realpath($new_path);
		if ($new_real) {
			$renamed_realpaths[] = $new_real;
		}
	}

	/**
	 * Choose file_physical_name after rename: prefer source (.dta/.sav) over working CSV.
	 */
	private function resolve_physical_name_after_rename($data_folder, $new_file_name, $fallback_old_physical = '')
	{
		foreach (array('dta', 'sav') as $ext) {
			if (is_file($data_folder . $new_file_name . '.' . $ext)) {
				return $new_file_name . '.' . $ext;
			}
		}

		$csv_path = $this->resolve_csv_path($data_folder, $new_file_name);
		if ($csv_path) {
			return basename($csv_path);
		}

		$ext = strtolower($this->get_file_extension($fallback_old_physical));
		if ($ext === '') {
			$ext = 'csv';
		}

		return $new_file_name . '.' . $ext;
	}

	function data_files_get_varcount($sid)
	{
		$this->db->select("sid,fid, count(*) as varcount");
		$this->db->where("sid",$sid);
		$this->db->group_by("sid,fid");
		$result= $this->db->get("editor_variables")->result_array();		

		$output=array();
		foreach($result as $row)
		{
			$output[$row['fid']]=$row['varcount'];
		}

		return $output;
	}

	function validate_data_file($options,$is_new=true)
	{		
		$this->load->library("form_validation");
		$this->form_validation->reset_validation();
		$this->form_validation->set_data($options);
	
		//validation rules for a new record
		if($is_new){				
			#$this->form_validation->set_rules('surveyid', 'IDNO', 'xss_clean|trim|max_length[255]|required');
			//$this->form_validation->set_rules('file_id', 'File ID', 'required|xss_clean|trim|max_length[50]');	
			// file_name is checked by validate_file_name; xss_clean treats File(v1) as a function call.
			$this->form_validation->set_rules('file_name', 'File name', 'required|trim|max_length[200]|validate_file_name');	
			$this->form_validation->set_rules('case_count', 'Case count', 'xss_clean|trim|max_length[10]');	
			$this->form_validation->set_rules('var_count', 'Variable count', 'xss_clean|trim|max_length[10]');	
			$this->form_validation->set_rules('producer', 'Producer', 'trim|max_length[255]');
			$this->form_validation->set_rules('version', 'Version', 'trim|max_length[255]');
			
			//file id
			$this->form_validation->set_rules(
				'file_id', 
				'File ID',
				array(
					"required",
					"max_length[50]",
					"trim",
					"alpha_dash",
					"xss_clean",
					//array('validate_file_id',array($this, 'validate_file_id')),				
				)		
			);

		}
				
		if ($this->form_validation->run() == TRUE){
			return TRUE;
		}
		
		//failed
		$errors=$this->form_validation->error_array();
		$error_str=$this->form_validation->error_array_to_string($errors);
		throw new ValidationException("VALIDATION_ERROR: ".$error_str, $errors);
	}


	
}//end-class
	
