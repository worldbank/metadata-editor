<?php


/**
 * 
 * Editor files
 * 
 */
class Editor_files_model extends ci_model {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Editor_model');
    }

	/**
	 * 
	 * Get all files for a project
	 * 
	 * @param int $sid
	 * @return array
	 * 
	 */
	public function get_files($sid)
	{
		$project_folder = $this->Editor_model->get_project_folder($sid);
		$folder_size=$this->dir_size($project_folder);
		$result =array(
			'folder_info'=>array(
				'folder_path'=> basename($project_folder),
				'folder_size'=>$folder_size,
				'folder_size_human'=>$this->file_size_to_human($folder_size)
			),
			'files'=>$this->get_dir_recursive($project_folder)
		);		
		return $result;
	}


	/**
	 * 
	 * Delete a file by path (files only, not directories)
	 * 
	 * @param int $sid Project ID
	 * @param string $file_path Relative file path within project
	 * @return bool True on success
	 * @throws Exception If file is not found, is a directory, or deletion fails
	 * 
	 */
	public function delete_by_path($sid, $file_path)
	{
		$project_folder = $this->Editor_model->get_project_folder($sid);
		$project_folder = realpath($project_folder);

		if ($project_folder === false || !is_dir($project_folder)) {
			throw new Exception("Invalid project folder");
		}
		
		$full_path = realpath($project_folder . DIRECTORY_SEPARATOR . $file_path);

		if ($full_path === false) {
			throw new Exception("Invalid file_path");
		}

		//check path is inside project folder
		if (strpos($full_path, $project_folder . DIRECTORY_SEPARATOR) !== 0) {
			throw new Exception("Invalid path");
		}
		
		if (!file_exists($full_path)) {
			throw new Exception("File not found");
		}

		if (is_dir($full_path)) {
			throw new Exception("Directory deletion not allowed - use delete_folder method instead");
		}

		if (!is_file($full_path)) {
			throw new Exception("Invalid file type - not a regular file");
		}

		// Exported files in data/tmp are disposable, also for locked projects
		$export_folder = $project_folder . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR;
		if (strpos($full_path, $export_folder) !== 0) {
			$this->Editor_model->check_project_editable($sid);
		}

		if (!unlink($full_path)) {
			throw new Exception("Failed to delete file: " . $full_path);
		}
		$this->Editor_model->storage_changed($sid);

		return true;
	}


	/**
	 * Get full filesystem path for a file
	 *
	 * @param int    $sid       Project ID
	 * @param string $file_path Relative file path within project (e.g. 'documentation/foo.pdf')
	 * @return string Full path to the file
	 * @throws Exception If path is invalid or file not found
	 */
	public function get_full_path_for_download($sid, $file_path)
	{
		$project_folder = $this->Editor_model->get_project_folder($sid);
		$project_folder = realpath($project_folder);

		if ($project_folder === false || !is_dir($project_folder)) {
			throw new Exception("Invalid project folder");
		}

		if (strpos($file_path, '..') !== false) {
			throw new Exception("Invalid file_path");
		}

		$full_path = realpath($project_folder . DIRECTORY_SEPARATOR . $file_path);

		if ($full_path === false) {
			throw new Exception("Invalid file_path");
		}

		// Ensure resolved path is strictly inside the project folder
		$project_prefix = $project_folder . DIRECTORY_SEPARATOR;
		if ($full_path !== $project_folder && strpos($full_path, $project_prefix) !== 0) {
			throw new Exception("Invalid path");
		}

		if (!file_exists($full_path) || !is_file($full_path)) {
			throw new Exception("File not found");
		}

		return $full_path;
	}


	/**
	 * 
	 * Get all files for a given folder path
	 * 
	 * @param int $sid
	 * @return array
	 * 
	 */
	function get_dir_recursive($path, $make_relative = true) 
	{
		$result = [];
		$path = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		$directoryIterator = new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS);
		$iterator = new RecursiveIteratorIterator($directoryIterator, RecursiveIteratorIterator::SELF_FIRST);

		foreach ($iterator as $fileInfo) {
			$filePath = $fileInfo->getPathname();
			if ($make_relative) {
				$filePath = str_replace($path, '', $filePath);
			}
	
			$result[] = [
				'dir_path' => dirname($filePath),
				'name' => $fileInfo->getFilename(),
				'size' => $fileInfo->getSize(),
				'size_human' => $this->file_size_to_human($fileInfo->getSize()),
				'is_dir' => $fileInfo->isDir(),
				'timestamp' => date("c",$fileInfo->getMTime())
			];
		}

		return $result;
	}



	/**
	 * 
	 * Get the size of a directory
	 * 
	 * @param string $path
	 * @return int
	 * 
	 */
	function dir_size($path) 
	{
		$size = 0;
		$directoryIterator = new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS);
		$iterator = new RecursiveIteratorIterator($directoryIterator, RecursiveIteratorIterator::SELF_FIRST);

		foreach ($iterator as $fileInfo) {
			$size += $fileInfo->getSize();
		}

		return $size;
	}


	/**
	 * 
	 * Convert file size to human readable format
	 * 
	 * @param int $size
	 */
	function file_size_to_human($size) 
	{
		$units = ['B', 'KB', 'MB', 'GB', 'TB'];
		$unit = 0;

		while ($size > 1024) {
			$size /= 1024;
			$unit++;
		}

		return round($size, 2) . ' ' . $units[$unit];
	}
	
	

}    