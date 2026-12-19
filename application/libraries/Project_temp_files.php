<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Finds and removes temporary files left in project folders and in the shared temp folder.
 *
 * Only known locations are checked; project folders are not searched. Each file found is an array:
 *   type, path (absolute), size, mtime, delete (bool), reason (why it is kept)
 *
 * Used by the command line script cli/storage_cleanup.
 */
class Project_temp_files
{
	const PACKAGE = 'Project package ZIP';
	const EXPORT = 'Old data export';
	const UPLOAD = 'Leftover upload';
	const STAGING = 'Indicator import file';
	const SHARED_EXPORT = 'Expired shared export';
	const SHARED_UPLOAD = 'Old file in shared temp folder';
	const OTHER_ZIP = 'Other ZIP in project folder';
	const EXTRACTED = 'Extracted ZIP content (tmp)';

	const STATE_FILE = 'data/indicator_import_state.json';
	const DATA_FILE = 'data/indicator_data.csv';

	/** @var string Absolute storage path */
	private $storage;

	/** @var int Files changed after this time are kept */
	private $cutoff;

	/** @var int */
	private $now;

	/**
	 * @param string $storage_path
	 * @param int $min_age_hours
	 * @param int|null $now
	 * @throws Exception
	 */
	public function setup($storage_path, $min_age_hours = 24, $now = null)
	{
		$real = realpath($storage_path);
		if ($real === false || !is_dir($real) || $real === '/') {
			throw new Exception('Storage folder not found: ' . $storage_path);
		}
		$this->storage = $real;
		$this->now = $now === null ? time() : (int) $now;
		$this->cutoff = $this->now - max(1, (int) $min_age_hours) * 3600;
	}

	/**
	 * Temporary files of one project.
	 *
	 * @param array $project id, idno, dirpath
	 * @return array
	 */
	public function find_project_files(array $project)
	{
		$folder = $this->project_folder($project);
		if ($folder === false) {
			return array();
		}

		return array_merge(
			$this->find_root_zips($folder, $project),
			$this->list_files($folder, 'data/tmp', self::EXPORT, true),
			$this->list_files($folder, '_tmp', self::UPLOAD, true),
			$this->find_staging_files($folder),
			$this->list_files($folder, 'tmp', self::EXTRACTED, false, 'May be in use; check with the project owner')
		);
	}

	/**
	 * Files in {storage}/tmp: expired exports and old uploads.
	 *
	 * @return array
	 */
	public function find_shared_files()
	{
		$files = array();
		$yesterday = date('Y-m-d', strtotime(date('Y-m-d', $this->now) . ' -1 day'));

		foreach ($this->names($this->storage . '/tmp/exports') as $date) {
			// Same rule as Export_storage: today's and yesterday's exports can still be downloaded
			if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strcmp($date, $yesterday) < 0) {
				$files = array_merge($files, $this->list_files($this->storage, 'tmp/exports/' . $date, self::SHARED_EXPORT, true));
			}
		}

		foreach ($this->names($this->storage . '/tmp') as $name) {
			// Uploads are saved with a random 32 character name
			if (preg_match('/^[0-9a-f]{32}\.[A-Za-z0-9]+$/', $name)) {
				$this->add($files, $this->storage, 'tmp/' . $name, self::SHARED_UPLOAD, true);
			}
		}

		return $files;
	}

	/**
	 * Delete a file returned by find_project_files() or find_shared_files().
	 *
	 * @param array $file
	 * @return bool
	 */
	public function delete(array $file)
	{
		$path = $file['path'];
		clearstatcache(true, $path);

		if (empty($file['delete']) || is_link($path) || !is_file($path)
			|| realpath($path) !== $path
			|| strpos($path, $this->storage . '/') !== 0
			|| filemtime($path) > $this->cutoff
			|| !@unlink($path)) {
			return false;
		}

		// Remove temp subfolders that are now empty, never the folders of a project itself
		$folder = dirname($path);
		while (preg_match('#/(data/tmp|_tmp|tmp/exports/\d{4}-\d{2}-\d{2})(/|$)#', substr($folder, strlen($this->storage)))) {
			if (!@rmdir($folder)) {
				break;
			}
			$folder = dirname($folder);
		}

		return true;
	}

	/**
	 * @return string|false Real path of the project folder; false when missing or outside the storage folder
	 */
	private function project_folder(array $project)
	{
		$dirpath = isset($project['dirpath']) ? trim((string) $project['dirpath'], "/\\ \t") : '';
		if ($dirpath === '' || $dirpath === '.') {
			return false;
		}
		$real = realpath($this->storage . '/' . $dirpath);
		if ($real === false || !is_dir($real) || strpos($real, $this->storage . '/') !== 0) {
			return false;
		}
		return $real;
	}

	private function find_root_zips($folder, array $project)
	{
		// Same names as ProjectPackage::package_basename()
		$names = array(nada_hash($project['id']) . '.zip');
		$idno = trim((string) (isset($project['idno']) ? $project['idno'] : ''));
		if ($idno !== '') {
			$names[] = $idno . '.zip';
		}

		$files = array();
		foreach ($this->names($folder) as $name) {
			if (in_array($name, $names, true) || in_array(preg_replace('/\.part$/', '', $name), $names, true)) {
				$this->add($files, $folder, $name, self::PACKAGE, true);
			} elseif (preg_match('/\.zip(\.part)?$/i', $name)) {
				$this->add($files, $folder, $name, self::OTHER_ZIP, false, 'Not named like the project package');
			}
		}
		return $files;
	}

	private function find_staging_files($folder)
	{
		$names = preg_grep('/^indicator_staging_.*\.csv(\..+)?$/', $this->names($folder . '/data'));
		if (!$names) {
			return array();
		}

		$keep_all = '';
		$referenced = '';
		$state_path = $folder . '/' . self::STATE_FILE;
		if (is_file($state_path)) {
			$state = json_decode((string) @file_get_contents($state_path), true);
			if (!is_array($state)) {
				$keep_all = 'Import status could not be read';
			} elseif (!empty($state['pending'])) {
				$keep_all = 'Import not finished';
			} elseif (!empty($state['staging_file'])) {
				$referenced = basename($state['staging_file']);
			}
		}
		// Packages use the staging file when there is no data file, so it can be the only copy
		if ($keep_all === '' && !@filesize($folder . '/' . self::DATA_FILE)) {
			$keep_all = 'No indicator_data.csv; may be the only copy of the data';
		}

		$files = array();
		foreach ($names as $name) {
			$reason = $keep_all !== '' ? $keep_all : ($name === $referenced ? 'Uploaded, not imported yet' : '');
			$this->add($files, $folder, 'data/' . $name, self::STAGING, $reason === '', $reason);
		}
		return $files;
	}

	/**
	 * All files in a folder and its subfolders; links are not followed.
	 */
	private function list_files($base, $relative, $type, $delete, $reason = '')
	{
		$files = array();
		if (is_link($base . '/' . $relative)) {
			return $files;
		}
		foreach ($this->names($base . '/' . $relative) as $name) {
			$path = $relative . '/' . $name;
			if (is_dir($base . '/' . $path)) {
				$files = array_merge($files, $this->list_files($base, $path, $type, $delete, $reason));
			} else {
				$this->add($files, $base, $path, $type, $delete, $reason);
			}
		}
		return $files;
	}

	private function add(array &$files, $base, $relative, $type, $delete, $reason = '')
	{
		$path = $base . '/' . $relative;
		// realpath differs when the file is in a linked folder
		if (is_link($path) || !is_file($path) || realpath($path) !== $path) {
			return;
		}
		$mtime = (int) filemtime($path);
		if ($delete && $mtime > $this->cutoff) {
			$delete = false;
			$reason = 'Too new';
		}
		$files[] = array(
			'type' => $type,
			'path' => $path,
			'size' => (int) filesize($path),
			'mtime' => $mtime,
			'delete' => $delete,
			'reason' => $reason,
		);
	}

	private function names($folder)
	{
		$names = is_dir($folder) ? @scandir($folder) : array();
		return array_values(array_diff($names ?: array(), array('.', '..')));
	}
}
