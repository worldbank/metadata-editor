<?php

/**
 * Limits on ZIP extraction and disk space checks before large writes.
 *
 * Settings: config/uploads.php (zip_max_uncompressed_size, zip_max_files, storage_min_free_space)
 */
class Storage_guard
{
	/** Maximum entries in a ZIP, counting files, folders and hidden files */
	const MAX_ZIP_ENTRIES = 1000;

	/** Maximum number of nested folders a file in a ZIP can be in */
	const MAX_ZIP_FOLDER_DEPTH = 10;

	private $max_uncompressed_size = 21474836480; // 20 GB
	private $max_files = 200;
	private $min_free_space = 10737418240; // 10 GB

	public function __construct()
	{
		if (!function_exists('get_instance')) {
			return;
		}
		$CI =& get_instance();
		if (!isset($CI->config)) {
			return;
		}
		$CI->config->load('uploads');
		foreach (array(
			'zip_max_uncompressed_size' => 'max_uncompressed_size',
			'zip_max_files' => 'max_files',
			'storage_min_free_space' => 'min_free_space',
		) as $item => $property) {
			$value = $CI->config->item($item);
			if (is_numeric($value) && $value >= 0) {
				$this->$property = (int) $value;
			}
		}
	}

	/**
	 * Check a ZIP before extracting it: number of files, folder depth, uncompressed size and free disk space.
	 *
	 * @param string $zip_path
	 * @param string $destination Folder to extract to (does not have to exist)
	 * @return array files [['index', 'name', 'size'], ...], total_size
	 * @throws Exception
	 */
	public function check_zip($zip_path, $destination)
	{
		$zip = $this->open_zip($zip_path);
		$files = array();
		$total_size = 0;

		if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
			$count = $zip->numFiles;
			$zip->close();
			throw new Exception('The ZIP has ' . $count . ' files and folders; the maximum is ' . self::MAX_ZIP_ENTRIES . '.');
		}

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$entry = $zip->statIndex($i);
			if (!$entry) {
				$zip->close();
				throw new Exception('Cannot read the ZIP file contents.');
			}

			$name = str_replace('\\', '/', (string) $entry['name']);
			if ($this->is_ignored_entry($name)) {
				continue;
			}

			if (substr_count($name, '/') > self::MAX_ZIP_FOLDER_DEPTH) {
				$zip->close();
				throw new Exception('The ZIP has files nested in more than ' . self::MAX_ZIP_FOLDER_DEPTH . ' folders.');
			}

			$files[] = array('index' => $i, 'name' => $name, 'size' => (int) $entry['size']);
			$total_size += (int) $entry['size'];
		}
		$zip->close();

		if ($this->max_files > 0 && count($files) > $this->max_files) {
			throw new Exception('The ZIP has ' . count($files) . ' files; the maximum is ' . $this->max_files . '.');
		}

		if ($this->max_uncompressed_size > 0 && $total_size > $this->max_uncompressed_size) {
			throw new Exception('The ZIP needs ' . $this->format_size($total_size) . ' when extracted; the maximum is '
				. $this->format_size($this->max_uncompressed_size) . '.');
		}

		$this->check_free_space($destination, $total_size);

		return array('files' => $files, 'total_size' => $total_size);
	}

	/**
	 * Check a ZIP and extract it with its folders. Files and folders it created are removed if extraction fails.
	 *
	 * @param string $zip_path
	 * @param string $destination
	 * @throws Exception
	 */
	public function extract_zip($zip_path, $destination)
	{
		$contents = $this->check_zip($zip_path, $destination);
		foreach ($contents['files'] as $file) {
			$this->check_entry_path($file['name']);
		}

		$zip = $this->open_zip($zip_path);
		$written = array();
		$created_folders = array();

		try {
			foreach ($contents['files'] as $file) {
				$target = rtrim($destination, '/\\') . '/' . $file['name'];
				$dir = dirname($target);
				for ($folder = $dir; !is_dir($folder) && dirname($folder) !== $folder; $folder = dirname($folder)) {
					$created_folders[] = $folder;
				}
				if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
					throw new Exception('Cannot create folder for: ' . $file['name']);
				}

				$in = $zip->getStream($zip->getNameIndex($file['index']));
				if ($in === false) {
					throw new Exception('Cannot read file in ZIP: ' . $file['name']);
				}
				$out = @fopen($target, 'wb');
				if ($out === false) {
					fclose($in);
					throw new Exception('Cannot write file: ' . $file['name']);
				}

				$written[] = $target;
				$this->copy_entry($in, $out, $file['size'], $file['name']);
			}
		} catch (Exception $e) {
			$zip->close();
			foreach ($written as $path) {
				@unlink($path);
			}
			// Deepest first; rmdir only removes empty folders
			usort($created_folders, function ($a, $b) {
				return strlen($b) - strlen($a);
			});
			foreach ($created_folders as $folder) {
				@rmdir($folder);
			}
			throw $e;
		}

		$zip->close();
	}

	/**
	 * Copy a ZIP entry and close both streams. Stops when the entry is larger than its declared size.
	 *
	 * @param resource $in
	 * @param resource $out
	 * @param int      $size declared uncompressed size
	 * @param string   $name file name for error messages
	 * @throws Exception when the size differs from the declared size
	 */
	public function copy_entry($in, $out, $size, $name)
	{
		$copied = stream_copy_to_stream($in, $out, (int) $size + 1);
		fclose($in);
		$closed = fclose($out);

		if ($copied !== false && $copied > (int) $size) {
			throw new Exception('"' . $name . '" is larger than the ZIP says. The ZIP may be damaged, or was made with a tool '
				. 'that does not support files over 4 GB. Create it again with 7-Zip, or upload the file without zipping it.');
		}

		if ($copied !== (int) $size || !$closed) {
			throw new Exception('"' . $name . '" could not be extracted completely. The ZIP may be damaged.');
		}
	}

	/**
	 * Throw when writing $bytes would leave less than the minimum free disk space.
	 *
	 * @param string $path Folder to write to (does not have to exist)
	 * @param int    $bytes
	 * @throws Exception
	 */
	public function check_free_space($path, $bytes)
	{
		while (!is_dir($path) && dirname($path) !== $path) {
			$path = dirname($path);
		}

		$free = $this->free_space($path);
		if ($free === false) {
			// Not available on some hosts
			if (function_exists('log_message')) {
				log_message('error', 'Storage_guard: free disk space could not be read for ' . $path);
			}
			return;
		}

		if ($free - $bytes < $this->min_free_space) {
			throw new Exception('Not enough free disk space on the server. This needs ' . $this->format_size($bytes)
				. '. Contact the site administrator.');
		}
	}

	/**
	 * @param string $path
	 * @return float|false
	 */
	protected function free_space($path)
	{
		return @disk_free_space($path);
	}

	private function open_zip($zip_path)
	{
		if (!class_exists('ZipArchive')) {
			throw new Exception('ZipArchive PHP extension is not available.');
		}
		$zip = new ZipArchive();
		if (!is_file($zip_path) || $zip->open($zip_path) !== true) {
			throw new Exception('Cannot open ZIP file.');
		}
		return $zip;
	}

	/** Folders and files added by macOS */
	private function is_ignored_entry($name)
	{
		$basename = basename($name);
		return substr($name, -1) === '/' || strpos($name, '__MACOSX/') === 0
			|| strpos($basename, '._') === 0 || $basename === '.DS_Store';
	}

	private function check_entry_path($name)
	{
		if ($name === '' || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)
			|| strpos($name, "\0") !== false || in_array('..', explode('/', $name), true)) {
			throw new Exception('Unsafe path in ZIP file: ' . $name);
		}
	}

	private function format_size($bytes)
	{
		$units = array('B', 'KB', 'MB', 'GB', 'TB');
		$i = 0;
		while ($bytes >= 1024 && $i < count($units) - 1) {
			$bytes /= 1024;
			$i++;
		}
		return round($bytes, 1) . ' ' . $units[$i];
	}
}
