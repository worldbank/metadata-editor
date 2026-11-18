<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Helpers for Phase 5.5 upgrade rehearsal (disposable DB via EDITOR_DATABASE).
 *
 * Out path must be an env var — CI CLI treats `/path` args as URI segments.
 *
 *   EDITOR_DATABASE=… EDITOR_STORAGE_PATH=… REHEARSAL_EXPORT_PATH=/abs/out.json \
 *     php index.php cli/rehearsal/export_json/{sid}
 */
class Rehearsal extends CI_Controller {

	public function __construct()
	{
		parent::__construct();
		if (php_sapi_name() !== 'cli') {
			show_error('CLI only');
			exit(1);
		}
		set_time_limit(0);
		ini_set('memory_limit', '-1');
		$this->load->database();
		$this->load->library('Project_json_writer');
	}

	/**
	 * Write project JSON to REHEARSAL_EXPORT_PATH. Needs EDITOR_STORAGE_PATH when
	 * project folders live under another editor's storage root.
	 */
	public function export_json($sid = null)
	{
		$sid = (int) $sid;
		$out_path = getenv('REHEARSAL_EXPORT_PATH');
		if ($sid < 1 || $out_path === false || $out_path === '') {
			echo "Usage: REHEARSAL_EXPORT_PATH=/abs/out.json php index.php cli/rehearsal/export_json/{sid}\n";
			exit(1);
		}
		try {
			$generated = $this->project_json_writer->generate_project_json($sid);
			if (!is_file($generated)) {
				throw new Exception('generate_project_json produced no file');
			}
			$dir = dirname($out_path);
			if (!is_dir($dir)) {
				mkdir($dir, 0777, true);
			}
			if (!copy($generated, $out_path)) {
				throw new Exception('copy failed to ' . $out_path);
			}
			echo $out_path . "\n";
		} catch (Exception $e) {
			fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
			exit(1);
		}
	}
}
