<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Problems an administrator should act on, for the top of the admin dashboard. Read-only.
 *
 * Each item: id, level (error|warning|info), title, message, link (site path or null).
 */
class Dashboard_attention
{
	/** Failed jobs older than this are not reported */
	const FAILED_JOB_DAYS = 7;

	/** The worker writes a heartbeat every 5 seconds, but not while some jobs run */
	const WORKER_HEARTBEAT_SECONDS = 60;

	/** api_logs has no index on time, so only the newest rows are read */
	const API_LOG_ROWS = 20000;

	const DISK_USED_PERCENT = 85;

	private $ci;

	public function __construct()
	{
		$this->ci =& get_instance();
	}

	/**
	 * @param array $fastapi Dashboard_model::get_fastapi_status()
	 * @param array $disk Dashboard_model::get_disk_space_stats()
	 * @return array
	 */
	public function get_items(array $fastapi, array $disk)
	{
		$items = array();
		$checks = array(
			'storage folder' => function () { return $this->check_storage_folder(); },
			'data service' => function () use ($fastapi) { return $this->check_fastapi($fastapi); },
			'jobs' => function () { return $this->check_jobs(); },
			'database updates' => function () { return $this->check_migrations(); },
			'disk space' => function () use ($disk) { return $this->check_disk($disk); },
			'server errors' => function () { return $this->check_server_errors(); },
			'publish requests' => function () { return $this->check_publish_requests(); },
		);

		$failed = array();
		foreach ($checks as $name => $check) {
			try {
				$items = array_merge($items, array_filter($check()));
			} catch (Throwable $e) {
				$failed[] = $name;
				log_message('error', 'Dashboard check failed (' . $name . '): ' . $e->getMessage());
			}
		}
		if ($failed) {
			// Without this, a broken check would look like "no problems"
			$items[] = $this->item('checks', 'warning', t('Some checks could not be run'), implode(', ', $failed));
		}

		$order = array('error' => 0, 'warning' => 1, 'info' => 2);
		usort($items, function ($a, $b) use ($order) {
			return $order[$a['level']] - $order[$b['level']];
		});
		return $items;
	}

	/**
	 * Only the main folder: checking every project folder would take too long.
	 */
	private function check_storage_folder()
	{
		$this->ci->load->model('Editor_model');
		$path = $this->ci->Editor_model->get_storage_path();
		$link = 'admin/configurations';

		if ($path === '') {
			return array($this->item('storage', 'error', t('Project storage folder is not set'),
				t('Uploads and imports will not work.'), $link));
		}
		if (!is_dir($path)) {
			return array($this->item('storage', 'error', t('Project storage folder was not found'),
				t('Check the path, and that the drive is connected.'), $link));
		}
		if (!is_writable($path)) {
			return array($this->item('storage', 'error', t('Project storage folder is not writable'),
				t('Uploads and imports will not work. Give the web server write access to the folder.'), $link));
		}
		return array();
	}

	private function check_fastapi(array $fastapi)
	{
		if ($fastapi['status'] === 'online') {
			return array();
		}
		return array($this->item('fastapi', 'error', t('Data service is offline'),
			t('Data imports, exports and statistics will not work.')));
	}

	private function check_jobs()
	{
		if (!$this->ci->db->table_exists('job_queue')) {
			return array();
		}
		$this->ci->load->model('Job_queue_model');
		$items = array();

		// Waiting jobs only matter when no worker picks them up; the worker is optional.
		// Job times are written by PHP, so compare with PHP time.
		$waiting = $this->count(
			"SELECT COUNT(*) AS n FROM job_queue WHERE status = 'pending' AND created_at < ?",
			array(date('Y-m-d H:i:s', time() - self::WORKER_HEARTBEAT_SECONDS))
		);
		if ($waiting > 0 && !$this->worker_is_running()) {
			$items[] = $this->item('worker', 'error', t('Background worker is not running'),
				sprintf(t('Jobs waiting: %s'), number_format($waiting)), 'jobs');
		}

		$stuck = (int) $this->ci->Job_queue_model->count_stale_jobs();
		if ($stuck > 0) {
			$items[] = $this->item('stuck_jobs', 'warning', t('Jobs taking longer than expected'), number_format($stuck), 'jobs');
		}

		$failed = $this->count(
			"SELECT COUNT(*) AS n FROM job_queue WHERE status = 'failed' AND created_at >= ?",
			array(date('Y-m-d H:i:s', time() - self::FAILED_JOB_DAYS * 86400))
		);
		if ($failed > 0) {
			$items[] = $this->item('failed_jobs', 'warning', t('Failed jobs'),
				sprintf(t('%s in the last %d days'), number_format($failed), self::FAILED_JOB_DAYS), 'jobs');
		}

		return $items;
	}

	private function worker_is_running()
	{
		$this->ci->load->library('Worker_heartbeat');
		$paths = Worker_heartbeat::resolve_paths();
		$heartbeat = $paths ? json_decode((string) @file_get_contents($paths['heartbeat_file']), true) : null;
		if (isset($heartbeat['timestamp']) && time() - (int) $heartbeat['timestamp'] < self::WORKER_HEARTBEAT_SECONDS) {
			return true;
		}
		// A long job can block the heartbeat; jobs that run too long are reported as stuck
		return $this->count("SELECT COUNT(*) AS n FROM job_queue WHERE status = 'processing'") > 0;
	}

	private function check_migrations()
	{
		$current = $this->ci->db->table_exists('migrations')
			? $this->count('SELECT COALESCE(MAX(version), 0) AS n FROM migrations')
			: 0;

		$pending = 0;
		foreach (scandir(APPPATH . 'migrations') ?: array() as $file) {
			if (preg_match('/^(\d{14})_.+\.php$/', $file, $m) && (int) $m[1] > $current) {
				$pending++;
			}
		}
		if ($pending === 0) {
			return array();
		}
		return array($this->item('migrations', 'error', t('Database updates have not been installed'),
			sprintf(t('Updates waiting: %s'), $pending), 'admin/database_migration'));
	}

	private function check_disk(array $disk)
	{
		if (empty($disk['available'])) {
			return array();
		}
		$this->ci->config->load('uploads');
		$min_free = (float) $this->ci->config->item('storage_min_free_space');
		$message = sprintf(t('%s free of %s'), $disk['free_formatted'], $disk['total_formatted']);

		if ($disk['free'] < $min_free) {
			return array($this->item('disk', 'error', t('Disk is almost full'),
				$message . '. ' . t('ZIP files cannot be extracted and projects cannot be copied.')));
		}
		if ($disk['percentage'] >= self::DISK_USED_PERCENT) {
			return array($this->item('disk', 'warning', t('Disk space is low'), $message));
		}
		return array();
	}

	private function check_server_errors()
	{
		if (!$this->ci->db->table_exists('api_logs')) {
			return array();
		}
		$errors = $this->count(
			'SELECT COUNT(*) AS n FROM (SELECT time, response_code FROM api_logs ORDER BY id DESC LIMIT ' . self::API_LOG_ROWS . ') l
			WHERE l.response_code >= 500 AND l.time >= ?',
			array(time() - 86400)
		);
		if ($errors === 0) {
			return array();
		}
		return array($this->item('server_errors', 'warning', t('Server errors'),
			sprintf(t('%s API requests failed in the last 24 hours'), number_format($errors))));
	}

	private function check_publish_requests()
	{
		if (!$this->ci->db->table_exists('project_publications')) {
			return array();
		}
		$waiting = $this->count('SELECT COUNT(*) AS n FROM project_publications WHERE ready_at IS NOT NULL');
		if ($waiting === 0) {
			return array();
		}
		return array($this->item('publish_requests', 'info', t('Publish requests waiting'), number_format($waiting), 'publish-queue'));
	}

	private function count($sql, array $params = array())
	{
		$query = $this->ci->db->query($sql, $params);
		if (!$query) {
			$error = $this->ci->db->error();
			throw new Exception($error['message']);
		}
		return (int) $query->row()->n;
	}

	private function item($id, $level, $title, $message, $link = null)
	{
		return array('id' => $id, 'level' => $level, 'title' => $title, 'message' => $message, 'link' => $link);
	}
}
