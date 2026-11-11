<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Upgrades projects to Editor_model::PROJECT_DATA_VERSION, one step at a time.
 *
 * editor_projects.data_version is the only state that decides what runs. The log is
 * advisory (diagnostics only):
 *
 *   {storage}/data-migrations/data-migrations.jsonl   one JSON object per event, appended
 *   {storage}/data-migrations/run-{run_id}.json        summary of one `all` run
 *   {storage}/data-migrations/data-migrations.lock     held for the duration of a run
 *
 * Each step migrates one project from version N-1 to N and sets data_version = N in the
 * same transaction as its data, so a failed or interrupted step leaves the project at N-1.
 */
class Project_data_migrator
{
	const LOG_FILE = 'data-migrations.jsonl';
	const LOCK_FILE = 'data-migrations.lock';
	const MAX_LOGGED_DIFF_BYTES = 20000;

	private $ci;
	private $dir;
	private $run_id;
	private $lock_handle = null;

	public function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model('Editor_model');
		$this->ci->load->library('Variable_service');
		$this->dir = rtrim($this->ci->Editor_model->get_storage_path(), '/') . '/data-migrations';
		$this->run_id = 'r-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
	}

	/**
	 * Step for each target version. Each callable takes ($sid, $options) and returns a report
	 * with status ok | skipped | failed, reason, and data_version.
	 *
	 * @return array<int, callable>
	 */
	private function steps()
	{
		return array(
			2 => array($this->ci->variable_service, 'migrate_project'),
			3 => array($this->ci->variable_service, 'migrate_missing_v3'),
		);
	}

	public function target_version()
	{
		return Editor_model::PROJECT_DATA_VERSION;
	}

	public function run_id()
	{
		return $this->run_id;
	}

	public function log_path()
	{
		return $this->dir . '/' . self::LOG_FILE;
	}

	/**
	 * Append one event to the data-migrations log (used by schema migrations that change
	 * project data, e.g. the vid repair).
	 */
	public function log_event(array $event)
	{
		$this->log($event);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function pending_projects()
	{
		$this->ci->db->select('id, idno, title, type, data_version');
		$this->ci->db->group_start();
		$this->ci->db->where('data_version IS NULL', null, false);
		$this->ci->db->or_where('data_version <', $this->target_version());
		$this->ci->db->group_end();
		$this->ci->db->order_by('id', 'asc');
		return $this->ci->db->get('editor_projects')->result_array();
	}

	/**
	 * Upgrade one project (takes the run lock).
	 *
	 * @param int $sid
	 * @param array $options dry_run, force
	 * @return array
	 */
	public function run_project($sid, array $options = array())
	{
		$this->acquire_lock();
		try {
			$result = $this->migrate_project((int) $sid, $options);
			$result['run'] = $this->run_id;
			$result['log'] = $this->log_path();
			return $result;
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Upgrade every project below the target version (takes the run lock).
	 *
	 * @param array $options dry_run, force
	 * @return array summary
	 */
	public function run_all(array $options = array())
	{
		$this->acquire_lock();
		try {
			$dry_run = !empty($options['dry_run']);
			$rows = $this->pending_projects();
			$summary = array(
				'run' => $this->run_id,
				'started' => gmdate('c'),
				'dry_run' => $dry_run,
				'target_version' => $this->target_version(),
				'total_pending' => count($rows),
				'ok' => 0,
				'not_applicable' => 0,
				'failed' => 0,
				'failed_projects' => array(),
			);

			foreach ($rows as $row) {
				try {
					$result = $this->migrate_project((int) $row['id'], $options);
				} catch (Exception $e) {
					$result = array(
						'status' => 'failed',
						'reason' => 'exception',
						'message' => $e->getMessage(),
						'data_version' => (int) $row['data_version'],
					);
				}
				if ($result['status'] === 'failed') {
					$summary['failed']++;
					$summary['failed_projects'][] = array(
						'sid' => (int) $row['id'],
						'idno' => $row['idno'],
						'data_version' => $result['data_version'],
						'reason' => $result['reason'],
						'message' => isset($result['message']) ? $result['message'] : null,
					);
				} elseif ($result['reason'] === 'not_applicable') {
					$summary['not_applicable']++;
				} else {
					$summary['ok']++;
				}
			}

			$summary['finished'] = gmdate('c');
			$summary['still_pending'] = $dry_run ? count($rows) : count($this->pending_projects());
			$summary['log'] = $this->log_path();
			$summary['summary_file'] = $this->write_summary($summary);
			return $summary;
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Projects whose last logged outcome is a failure and that are still below target.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function failed_projects()
	{
		$path = $this->log_path();
		if (!is_readable($path)) {
			return array();
		}

		$last = array();
		$handle = fopen($path, 'r');
		while (($line = fgets($handle)) !== false) {
			$event = json_decode($line, true);
			if (!is_array($event) || empty($event['sid']) || !empty($event['dry_run'])) {
				continue;
			}
			if (in_array($event['event'], array('ok', 'failed'), true)) {
				$last[(int) $event['sid']] = $event;
			}
		}
		fclose($handle);

		$pending = array();
		foreach ($this->pending_projects() as $row) {
			$pending[(int) $row['id']] = $row;
		}

		$out = array();
		foreach ($last as $sid => $event) {
			if ($event['event'] === 'failed' && isset($pending[$sid])) {
				$out[] = array(
					'sid' => $sid,
					'idno' => $pending[$sid]['idno'],
					'data_version' => (int) $pending[$sid]['data_version'],
					'failed_at' => $event['ts'],
					'run' => $event['run'],
					'to' => $event['to'],
					'reason' => isset($event['reason']) ? $event['reason'] : null,
					'message' => isset($event['message']) ? $event['message'] : null,
				);
			}
		}
		return $out;
	}

	/**
	 * Apply steps until the project reaches the target version or a step fails.
	 * Dry-run stops after the first step: later steps depend on its result.
	 */
	private function migrate_project($sid, array $options)
	{
		$dry_run = !empty($options['dry_run']);
		$steps = $this->steps();
		$from = $this->ci->Editor_model->get_data_version($sid);
		$version = $from;
		$result = array(
			'sid' => $sid,
			'from_version' => $from,
			'data_version' => $from,
			'status' => 'skipped',
			'reason' => 'current',
			'dry_run' => $dry_run,
			'steps' => array(),
		);

		while ($version < $this->target_version()) {
			$to = $version + 1;
			if (!isset($steps[$to])) {
				throw new Exception("DATA_MIGRATION_STEP_MISSING: no step to version $to");
			}

			$base = array('sid' => $sid, 'from' => $version, 'to' => $to, 'dry_run' => $dry_run);
			$this->log(array('event' => 'start') + $base);
			$started = microtime(true);

			try {
				$report = call_user_func($steps[$to], $sid, $options);
			} catch (Exception $e) {
				$report = array(
					'status' => 'failed',
					'reason' => 'exception',
					'message' => $e->getMessage(),
					'data_version' => $version,
				);
			}
			$ms = (int) round((microtime(true) - $started) * 1000);

			$result['steps'][] = $report;
			$result['status'] = $report['status'];
			$result['reason'] = $report['reason'];
			$result['data_version'] = (int) $report['data_version'];
			if (isset($report['message'])) {
				$result['message'] = $report['message'];
			}

			$this->log(array('event' => $report['status'] === 'failed' ? 'failed' : 'ok') + $base
				+ array('ms' => $ms) + $this->log_details($report));

			if ($report['status'] === 'failed' || $dry_run) {
				break;
			}
			if ((int) $report['data_version'] <= $version) {
				throw new Exception("DATA_MIGRATION_NO_PROGRESS: step to version $to left project $sid at $version");
			}
			$version = (int) $report['data_version'];
		}

		return $result;
	}

	private function log_details(array $report)
	{
		$details = array('reason' => $report['reason']);
		foreach (array('message', 'variables', 'variables_empty_blob', 'categories', 'frequencies', 'source_labels', 'conflict_count', 'conflict_uids',
			'warning_count', 'warnings', 'bad_count', 'bad_variables', 'skipped_count') as $key) {
			if (isset($report[$key])) {
				$details[$key] = $report[$key];
			}
		}
		if (!empty($report['diffs'])) {
			$diffs = $report['diffs'];
			while (count($diffs) > 1 && strlen(json_encode($diffs)) > self::MAX_LOGGED_DIFF_BYTES) {
				array_pop($diffs);
			}
			$details['diffs'] = $diffs;
			$details['diff_count'] = count($report['diffs']);
		}
		return $details;
	}

	private function log(array $event)
	{
		$this->ensure_dir();
		$line = json_encode(
			array('ts' => gmdate('c'), 'run' => $this->run_id) + $event,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
		);
		if (file_put_contents($this->log_path(), $line . "\n", FILE_APPEND | LOCK_EX) === false) {
			log_message('error', 'Project_data_migrator: cannot write ' . $this->log_path());
		}
	}

	private function write_summary(array $summary)
	{
		$this->ensure_dir();
		$path = $this->dir . '/run-' . $this->run_id . '.json';
		file_put_contents($path, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		return $path;
	}

	private function acquire_lock()
	{
		$this->ensure_dir();
		$handle = fopen($this->dir . '/' . self::LOCK_FILE, 'c');
		if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
			if ($handle !== false) {
				fclose($handle);
			}
			throw new Exception('DATA_MIGRATION_LOCKED: another data migration is running');
		}
		$this->lock_handle = $handle;
	}

	private function release_lock()
	{
		if ($this->lock_handle !== null) {
			flock($this->lock_handle, LOCK_UN);
			fclose($this->lock_handle);
			$this->lock_handle = null;
		}
	}

	private function ensure_dir()
	{
		if (!is_dir($this->dir) && !mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
			throw new Exception('Cannot create data migration folder: ' . $this->dir);
		}
	}
}
