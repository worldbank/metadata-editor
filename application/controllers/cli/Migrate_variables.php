<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Upgrade projects to the current storage layout (editor_projects.data_version).
 * Step 1 → 2 copies variable blobs into the variable tables.
 *
 *   php index.php cli/migrate_variables/pending
 *   php index.php cli/migrate_variables/all [dry-run] [force]
 *   php index.php cli/migrate_variables/project/{sid} [dry-run] [force]
 *   php index.php cli/migrate_variables/repersist_project/{sid} [dry-run]
 *   php index.php cli/migrate_variables/failed
 *   php index.php cli/migrate_variables/cleanup_blank_categories/[{sid}] [dry-run]
 *
 * force: migrate even when a variable already has table rows (they are overwritten from the blob).
 * Log: {storage}/data-migrations/data-migrations.jsonl; `all` also writes run-{id}.json there.
 * Exit code 1 when any project fails.
 */
class Migrate_variables extends CI_Controller {

	public function __construct()
	{
		parent::__construct();

		if (php_sapi_name() !== 'cli') {
			show_error('This controller can only be accessed via CLI');
			exit(1);
		}

		set_time_limit(0);
		ini_set('memory_limit', '-1');
		$this->load->database();
		$this->load->model('Editor_model');

		if (!$this->Editor_model->editor_projects_has_data_version_column()) {
			echo "editor_projects.data_version is missing; run `php index.php cli/migrate/latest` first.\n";
			exit(1);
		}

		$this->load->library('Variable_service');
		$this->load->library('Project_data_migrator');
	}

	public function index()
	{
		echo "Project data migrator (target data_version " . $this->project_data_migrator->target_version() . ")\n";
		echo "  php index.php cli/migrate_variables/pending\n";
		echo "  php index.php cli/migrate_variables/all [dry-run] [force] [skip-bad] [no-verify]\n";
		echo "  php index.php cli/migrate_variables/project/{sid} [dry-run] [force] [skip-bad] [no-verify]\n";
		echo "  php index.php cli/migrate_variables/repersist_project/{sid} [dry-run]\n";
		echo "  php index.php cli/migrate_variables/failed\n";
		echo "  php index.php cli/migrate_variables/cleanup_blank_categories/[{sid}] [dry-run]\n";
		echo "  php index.php cli/migrate_variables/repair_vids/[{sid}|all] [apply]   (preview without apply)\n";
	}

	public function pending()
	{
		$rows = $this->project_data_migrator->pending_projects();
		echo count($rows) . " project(s) below data_version " . $this->project_data_migrator->target_version() . "\n";
		foreach ($rows as $row) {
			echo $row['id'] . "\t" . $row['type'] . "\tv" . $row['data_version'] . "\t" . $row['idno'] . "\t" . $row['title'] . "\n";
		}
	}

	public function failed()
	{
		$this->output_json(array(
			'log' => $this->project_data_migrator->log_path(),
			'failed' => $this->project_data_migrator->failed_projects(),
		));
	}

	public function all()
	{
		$options = $this->flags(func_get_args());
		try {
			$summary = $this->project_data_migrator->run_all($options);
		} catch (Exception $e) {
			echo 'ERROR: ' . $e->getMessage() . "\n";
			exit(1);
		}

		$this->output_json($summary);
		if ($summary['failed'] > 0) {
			exit(1);
		}
	}

	/**
	 * Re-apply blob → persist for a project already at data_version 2 (e.g. after writer fixes).
	 * Does not change data_version. Overwrites table rows from the legacy blob (force).
	 */
	public function repersist_project($sid = null)
	{
		$sid = (int) $sid;
		if ($sid < 1) {
			echo "Usage: php index.php cli/migrate_variables/repersist_project/{sid} [dry-run]\n";
			exit(1);
		}

		$options = $this->flags(array_slice(func_get_args(), 1));
		$options['repersist'] = true;
		try {
			$result = $this->variable_service->migrate_project($sid, $options);
		} catch (Exception $e) {
			echo 'ERROR: ' . $e->getMessage() . "\n";
			exit(1);
		}

		$this->output_json($result);
		if ($result['status'] === 'failed') {
			exit(1);
		}
	}

	public function project($sid = null)
	{
		$sid = (int) $sid;
		if ($sid < 1) {
			echo "Usage: php index.php cli/migrate_variables/project/{sid} [dry-run] [force]\n";
			exit(1);
		}

		$options = $this->flags(array_slice(func_get_args(), 1));
		try {
			$result = $this->project_data_migrator->run_project($sid, $options);
		} catch (Exception $e) {
			echo 'ERROR: ' . $e->getMessage() . "\n";
			exit(1);
		}

		$this->output_json($result);
		if ($result['status'] === 'failed') {
			exit(1);
		}
	}

	/**
	 * Duplicate / empty variable IDs (review P0-11). Lists what would be renamed; pass
	 * `apply` to rename. The migration 20261219100007 (UNIQUE(sid, vid)) runs the same
	 * repair for every project, so this is for previewing an environment first.
	 *
	 *   php index.php cli/migrate_variables/repair_vids/[{sid}|all] [apply]
	 */
	public function repair_vids($sid = null, $flag = null)
	{
		if ($sid === 'apply') {
			$flag = $sid;
			$sid = null;
		}
		$sid = ($sid === null || $sid === 'all') ? null : (int) $sid;
		$apply = ($flag === 'apply');
		$renames = $this->variable_service->repair_duplicate_vids($sid, !$apply);
		if ($apply) {
			foreach ($renames as $r) {
				$this->project_data_migrator->log_event(array(
					'event' => 'vid_repair', 'sid' => $r['sid'], 'uid' => $r['uid'], 'fid' => $r['fid'],
					'name' => $r['name'], 'old_vid' => $r['old'], 'new_vid' => $r['new'],
				));
			}
		}
		$projects = array();
		foreach ($renames as $r) {
			$projects[$r['sid']] = isset($projects[$r['sid']]) ? $projects[$r['sid']] + 1 : 1;
		}
		$this->output_json(array(
			'sid' => $sid === null ? 'all' : $sid,
			'applied' => $apply,
			'renames' => count($renames),
			'projects' => $projects,
			'sample' => array_slice($renames, 0, 20),
		));
	}

	/**
	 * Projects migrated before the write paths enforced the rule carry a category row for every
	 * observed value, most of them blank. Those values are in variable_frequencies already, so
	 * the rows are removable; without them the unlabelled list works again.
	 */
	public function cleanup_blank_categories($sid = null, $flag = null)
	{
		if ($sid === 'dry-run' || $sid === 'dry_run') {
			$flag = $sid;
			$sid = null;
		}
		$sid = ($sid === null || $sid === 'all') ? null : (int) $sid;
		$dry_run = ($flag === 'dry-run' || $flag === 'dry_run');

		$this->load->model('Editor_variable_category_model');
		$blank = $this->Editor_variable_category_model->count_blank_categories($sid);
		$deleted = $dry_run ? 0 : $this->Editor_variable_category_model->delete_blank_categories($sid);

		$this->output_json(array(
			'sid' => $sid === null ? 'all' : $sid,
			'dry_run' => $dry_run,
			'blank_categories' => $blank,
			'deleted' => $deleted,
		));
	}

	/**
	 * Scenario helper: re-apply an exchange-shaped variable payload through persist
	 * (same writer as summary-stats import).
	 *
	 *   php index.php cli/migrate_variables/persist_payload/{sid}/{uid}/{basename}
	 * Basename is resolved under application/cache/ (no slashes in the URI).
	 */
	public function persist_payload($sid = null, $uid = null, $basename = null)
	{
		$sid = (int) $sid;
		$uid = (int) $uid;
		$basename = $basename !== null ? basename((string) $basename) : '';
		if ($sid < 1 || $uid < 1 || $basename === '' || $basename === '.' || $basename === '..') {
			echo "Usage: php index.php cli/migrate_variables/persist_payload/{sid}/{uid}/{basename}\n";
			exit(1);
		}
		$path = APPPATH . 'cache/' . $basename;
		if (!is_readable($path)) {
			echo 'ERROR: payload file not readable: ' . $path . "\n";
			exit(1);
		}
		$payload = json_decode(file_get_contents($path), true);
		if (!is_array($payload)) {
			echo "ERROR: payload must be a JSON object\n";
			exit(1);
		}
		try {
			$this->variable_service->persist($sid, $uid, $payload);
		} catch (Exception $e) {
			echo 'ERROR: ' . $e->getMessage() . "\n";
			exit(1);
		}
		echo json_encode(array('status' => 'ok', 'sid' => $sid, 'uid' => $uid), JSON_UNESCAPED_SLASHES) . "\n";
	}

	private function flags(array $args)
	{
		$options = array('dry_run' => false, 'force' => false, 'skip_bad' => false, 'verify' => true);
		foreach ($args as $arg) {
			$arg = str_replace('_', '-', strtolower((string) $arg));
			if ($arg === 'dry-run') {
				$options['dry_run'] = true;
			} elseif ($arg === 'force') {
				$options['force'] = true;
			} elseif ($arg === 'skip-bad') {
				// Leave variables that cannot be stored in the old blob and report them (P0-13).
				$options['skip_bad'] = true;
			} elseif ($arg === 'no-verify') {
				// Commit even when blob↔assemble differs (float noise, known layout quirks).
				$options['verify'] = false;
			} else {
				echo "Unknown option: $arg (expected dry-run, force, skip-bad or no-verify)\n";
				exit(1);
			}
		}
		return $options;
	}

	private function output_json(array $data)
	{
		echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
	}
}
