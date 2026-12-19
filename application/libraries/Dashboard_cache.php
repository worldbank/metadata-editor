<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saved dashboard numbers, as files in {storage}/tmp/cache.
 *
 * Not in the CodeIgniter cache folder: that one is inside the website, and the dashboard has
 * user names, emails and API keys. The storage folder is writable and closed to the web.
 *
 * Never throws: without a cache the dashboard is slower, but works.
 */
class Dashboard_cache
{
	private $storage;
	private $folder;

	public function __construct()
	{
		$ci =& get_instance();
		$ci->load->model('Editor_model');
		$this->storage = rtrim($ci->Editor_model->get_storage_path(), '/');
		$this->folder = $this->storage . '/tmp/cache';
	}

	/**
	 * @param string $name
	 * @return mixed false when nothing is saved or it is too old
	 */
	public function get($name)
	{
		$saved = json_decode((string) @file_get_contents($this->path($name)), true);
		return isset($saved['expires'], $saved['data']) && $saved['expires'] > time() ? $saved['data'] : false;
	}

	/**
	 * @param string $name
	 * @param mixed $data
	 * @param int $seconds
	 * @return bool
	 */
	public function save($name, $data, $seconds)
	{
		// Never create the storage folder itself: a drive that is not mounted would look fine
		if ($this->storage === '' || !is_dir($this->storage)) {
			return false;
		}

		$json = json_encode(array('expires' => time() + $seconds, 'data' => $data), JSON_PARTIAL_OUTPUT_ON_ERROR);
		if ($json === false || (!is_dir($this->folder) && !@mkdir($this->folder, 0770, true) && !is_dir($this->folder))) {
			log_message('error', 'Dashboard numbers not saved: ' . $this->folder);
			return false;
		}

		// Write to a new file first, so that nobody reads half a file
		$temp = $this->path($name) . '.' . bin2hex(random_bytes(6));
		if (@file_put_contents($temp, $json) === strlen($json) && @chmod($temp, 0640) && @rename($temp, $this->path($name))) {
			return true;
		}
		@unlink($temp);
		log_message('error', 'Dashboard numbers not saved: ' . $this->path($name));
		return false;
	}

	public function delete($name)
	{
		@unlink($this->path($name));
	}

	private function path($name)
	{
		return $this->folder . '/' . $name . '.json';
	}
}
