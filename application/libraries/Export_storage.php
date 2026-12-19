<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Shared folder for exported data files and project packages.
 *
 * Files are in {storage}/tmp/exports/{YYYY-MM-DD}/{sid}/ and are temporary: date folders older
 * than yesterday are removed a few projects at a time whenever something new is exported,
 * so a file is kept for 24 to 48 hours.
 */
class Export_storage
{
	/** Expired project folders removed per export */
	const CLEANUP_BATCH = 20;

	private $ci;

	public function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_model');
	}

	/**
	 * Folder to write a project's exports to (today's, created if missing). Also removes some expired exports.
	 *
	 * @param int $sid
	 * @return string Absolute path
	 * @throws Exception
	 */
	public function get_write_folder($sid)
	{
		$folder = $this->project_folder_for_date($sid, $this->today());
		if (!is_dir($folder)) {
			@mkdir($folder, 0777, true);
		}

		$real = realpath($folder);
		if ($real === false || !is_dir($real)) {
			throw new Exception('Export folder could not be created');
		}

		$this->remove_expired();

		return $real;
	}

	/**
	 * Find an exported file by name; the newest when there is more than one.
	 *
	 * @param int $sid
	 * @param string $filename File name without folders
	 * @return string|false Absolute path
	 */
	public function find_file($sid, $filename)
	{
		$filename = (string) $filename;
		if ($filename === '' || $filename === '.' || $filename === '..' || preg_match('#[/\\\\\x00]#', $filename)) {
			return false;
		}

		$found = false;
		$found_time = 0;
		foreach (array($this->today(), $this->yesterday()) as $date) {
			$path = $this->project_folder_for_date($sid, $date) . '/' . $filename;
			if (is_file($path) && filemtime($path) > $found_time) {
				$found = $path;
				$found_time = filemtime($path);
			}
		}

		// A data service without the output_folder option still writes to the project's data/tmp
		$project_folder = $this->ci->Editor_model->get_project_folder($sid);
		if ($project_folder) {
			$path = $project_folder . '/data/tmp/' . $filename;
			if (is_file($path) && filemtime($path) >= strtotime($this->yesterday()) && filemtime($path) > $found_time) {
				$found = $path;
			}
		}

		return $found === false ? false : realpath($found);
	}

	/**
	 * Remove all exports of a project.
	 *
	 * @param int $sid
	 */
	public function delete_project_exports($sid)
	{
		foreach ($this->get_dates() as $date) {
			$this->remove_tree($this->project_folder_for_date($sid, $date));
		}
	}

	/**
	 * Remove project folders from before yesterday. Problems are skipped; the next export tries again.
	 *
	 * @param int $limit
	 * @return int Project folders removed
	 */
	public function remove_expired($limit = self::CLEANUP_BATCH)
	{
		$removed = 0;
		foreach ($this->get_dates() as $date) {
			if (strcmp($date, $this->yesterday()) >= 0) {
				continue;
			}

			$date_folder = $this->get_root() . '/' . $date;
			$handle = @opendir($date_folder);
			if (!$handle) {
				continue;
			}
			$names = array();
			while ($removed + count($names) < $limit && ($name = readdir($handle)) !== false) {
				if ($name !== '.' && $name !== '..') {
					$names[] = $name;
				}
			}
			closedir($handle);

			foreach ($names as $name) {
				$this->remove_tree($date_folder . '/' . $name);
				$removed++;
			}

			@rmdir($date_folder); // only works when empty
			if ($removed >= $limit) {
				break;
			}
		}

		return $removed;
	}

	protected function today()
	{
		return date('Y-m-d');
	}

	private function yesterday()
	{
		return date('Y-m-d', strtotime($this->today() . ' -1 day'));
	}

	private function get_root()
	{
		return rtrim($this->ci->Editor_model->get_storage_path(), '/\\') . '/tmp/exports';
	}

	private function project_folder_for_date($sid, $date)
	{
		if ((int) $sid < 1) {
			throw new Exception('Invalid project ID');
		}
		return $this->get_root() . '/' . $date . '/' . (int) $sid;
	}

	/**
	 * @return string[] Dates with a folder, oldest first
	 */
	private function get_dates()
	{
		$names = is_dir($this->get_root()) ? scandir($this->get_root()) : array();
		return array_values(array_filter($names ?: array(), function ($name) {
			return preg_match('/^\d{4}-\d{2}-\d{2}$/', $name) === 1;
		}));
	}

	/**
	 * Delete a file or folder; links are removed but not followed.
	 */
	private function remove_tree($path)
	{
		if (is_link($path) || is_file($path)) {
			@unlink($path);
			return;
		}
		if (!is_dir($path)) {
			return;
		}
		foreach (@scandir($path) ?: array() as $name) {
			if ($name !== '.' && $name !== '..') {
				$this->remove_tree($path . '/' . $name);
			}
		}
		@rmdir($path);
	}
}
