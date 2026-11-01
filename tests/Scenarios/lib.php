<?php
/**
 * HTTP client and helpers for variable scenario tests.
 */

function scenarios_load_config()
{
	$local = __DIR__ . '/config.local.php';
	$file = array();
	if (is_file($local)) {
		$file = include $local;
		if (!is_array($file)) {
			$file = array();
		}
	}

	$base = getenv('EDITOR_API_URL');
	$key = getenv('EDITOR_API_KEY');

	$config = array(
		'base_url' => $base !== false && $base !== '' ? rtrim($base, '/') : (isset($file['base_url']) ? rtrim($file['base_url'], '/') : ''),
		'api_key' => $key !== false && $key !== '' ? $key : (isset($file['api_key']) ? $file['api_key'] : ''),
	);

	if ($config['base_url'] === '' || $config['api_key'] === '' || $config['api_key'] === 'your-api-key') {
		fwrite(STDERR, "Set EDITOR_API_URL and EDITOR_API_KEY, or copy config.local.php.example to config.local.php\n");
		exit(2);
	}

	return $config;
}

function scenarios_client(array $config)
{
	return new \GuzzleHttp\Client(array(
		'base_uri' => $config['base_url'] . '/',
		'http_errors' => false,
		'timeout' => 180,
		'headers' => array(
			'X-API-KEY' => $config['api_key'],
			'Accept' => 'application/json',
		),
	));
}

function scenarios_request(\GuzzleHttp\Client $client, $method, $path, array $options = array())
{
	$response = $client->request($method, ltrim($path, '/'), $options);
	$code = $response->getStatusCode();
	$body = (string) $response->getBody();
	$json = json_decode($body, true);
	return array(
		'status' => $code,
		'body' => $body,
		'json' => $json,
	);
}

function scenarios_require_ok(array $res, $label, $min = 200, $max = 299)
{
	if ($res['status'] < $min || $res['status'] > $max) {
		$hint = $res['body'];
		if (is_array($res['json']) && isset($res['json']['message'])) {
			$hint = $res['json']['message'];
		}
		throw new Exception($label . ' failed HTTP ' . $res['status'] . ': ' . $hint);
	}
}

function scenarios_decode_export_json($body)
{
	$json = json_decode($body, true);
	if (!is_array($json)) {
		throw new Exception('Export JSON is not valid JSON');
	}
	return $json;
}

/**
 * Stable compare: drop volatile ids/timestamps, sort categories by value, sort object keys.
 */
function scenarios_normalize_project_json(array $data)
{
	$drop = array(
		'id', 'sid', 'uid', 'changed', 'changed_utc', 'created', 'created_utc',
		'created_by', 'changed_by', 'idno',
	);

	$walk = null;
	$walk = function ($value) use (&$walk, $drop) {
		if (!is_array($value)) {
			return $value;
		}

		$is_list = array_keys($value) === range(0, count($value) - 1);
		if ($is_list) {
			$out = array();
			foreach ($value as $item) {
				$out[] = $walk($item);
			}
			return $out;
		}

		$out = array();
		foreach ($value as $k => $v) {
			if (in_array((string) $k, $drop, true)) {
				continue;
			}
			$out[$k] = $walk($v);
		}

		if (isset($out['var_catgry']) && is_array($out['var_catgry'])) {
			usort($out['var_catgry'], function ($a, $b) {
				$av = is_array($a) && isset($a['value']) ? (string) $a['value'] : '';
				$bv = is_array($b) && isset($b['value']) ? (string) $b['value'] : '';
				return strcmp($av, $bv);
			});
		}

		if (isset($out['variables']) && is_array($out['variables'])) {
			usort($out['variables'], function ($a, $b) {
				$an = is_array($a) && isset($a['name']) ? (string) $a['name'] : '';
				$bn = is_array($b) && isset($b['name']) ? (string) $b['name'] : '';
				return strcmp($an, $bn);
			});
		}

		ksort($out);
		return $out;
	};

	return $walk($data);
}

function scenarios_json_encode($data)
{
	$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
	return json_encode($data, $flags) . "\n";
}

function scenarios_zip_dir($source_dir, $zip_path)
{
	if (!class_exists('ZipArchive')) {
		throw new Exception('PHP ZipArchive extension is required');
	}

	if (is_file($zip_path)) {
		unlink($zip_path);
	}

	$zip = new ZipArchive();
	if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		throw new Exception('Could not create zip: ' . $zip_path);
	}

	$source_dir = rtrim($source_dir, '/');
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($source_dir, FilesystemIterator::SKIP_DOTS)
	);

	foreach ($iterator as $file) {
		if (!$file->isFile()) {
			continue;
		}
		if ($file->getFilename() === '.DS_Store') {
			continue;
		}
		$full = $file->getPathname();
		$local = substr($full, strlen($source_dir) + 1);
		$zip->addFile($full, $local);
	}

	$zip->close();
	if (!is_file($zip_path) || filesize($zip_path) < 100) {
		throw new Exception('Zip is empty or missing: ' . $zip_path);
	}
}

function scenarios_find_variable(array $variables, $name)
{
	foreach ($variables as $var) {
		if (isset($var['name']) && $var['name'] === $name) {
			return $var;
		}
	}
	return null;
}

function scenarios_ddi_var_ids($xml)
{
	$ids = array();
	if (!preg_match_all('/<var\s[^>]*\bID="([^"]+)"/', $xml, $m)) {
		return $ids;
	}
	foreach ($m[1] as $id) {
		$ids[] = $id;
	}
	return $ids;
}

function scenarios_cli_json($text)
{
	$start = strpos($text, '{');
	$end = strrpos($text, '}');
	if ($start === false || $end === false || $end < $start) {
		return null;
	}
	$decoded = json_decode(substr($text, $start, $end - $start + 1), true);
	return is_array($decoded) ? $decoded : null;
}

function scenarios_cli_migrate($root, $sid, $flag = null)
{
	$php = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';
	$args = array($php, $root . '/index.php', 'cli/migrate_variables', 'project', (string) (int) $sid);
	if ($flag) {
		$args[] = $flag;
	}
	$cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
	$output = array();
	$code = 0;
	exec($cmd, $output, $code);
	$text = implode("\n", $output);
	return array(
		'code' => $code,
		'report' => scenarios_cli_json($text),
		'raw' => $text,
	);
}

/**
 * Re-run Variable_service::persist for one variable (simulates a summary-stats import).
 */
function scenarios_cli_persist_payload($root, $sid, $uid, array $payload)
{
	$cache_dir = $root . '/application/cache';
	if (!is_dir($cache_dir)) {
		mkdir($cache_dir, 0775, true);
	}
	$basename = 'scen_persist_' . (int) $uid . '.json';
	$path = $cache_dir . '/' . $basename;
	file_put_contents($path, scenarios_json_encode($payload));
	$php = defined('PHP_BINARY') && PHP_BINARY !== '' ? PHP_BINARY : 'php';
	$args = array(
		$php,
		$root . '/index.php',
		'cli/migrate_variables',
		'persist_payload',
		(string) (int) $sid,
		(string) (int) $uid,
		$basename,
	);
	$cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
	$output = array();
	$code = 0;
	exec($cmd, $output, $code);
	@unlink($path);
	return array(
		'code' => $code,
		'report' => scenarios_cli_json(implode("\n", $output)),
		'raw' => implode("\n", $output),
	);
}

/**
 * DB snapshot used to assert refresh does not change frequency skip state.
 */
function scenarios_variable_freq_state(PDO $db, $uid)
{
	$uid = (int) $uid;
	$stmt = $db->prepare(
		'SELECT v.show_freq,
			s.frequencies_skipped_reason,
			s.distinct_value_count,
			s.labelled_value_count,
			(SELECT COUNT(*) FROM variable_frequencies f WHERE f.variable_uid = v.uid) AS frequency_count
		 FROM editor_variables v
		 LEFT JOIN variable_stats s ON s.variable_uid = v.uid
		 WHERE v.uid = ?'
	);
	$stmt->execute(array($uid));
	$row = $stmt->fetch(PDO::FETCH_ASSOC);
	if ($row === false) {
		throw new RuntimeException('variable not found for freq state: ' . $uid);
	}
	return $row;
}

/**
 * Read/write a site configuration value directly, so a test can exercise a limit without
 * needing a data file large enough to reach the production default.
 *
 * Returns the previous value, or null when the key was not set.
 */
function scenarios_set_site_config($root, $name, $value)
{
	$db = scenarios_db($root);
	$select = $db->prepare('SELECT value FROM configurations WHERE name = ?');
	$select->execute(array($name));
	$row = $select->fetch(PDO::FETCH_ASSOC);

	if ($row === false) {
		$db->prepare('INSERT INTO configurations (name, value) VALUES (?, ?)')
			->execute(array($name, (string) $value));
		return null;
	}

	$db->prepare('UPDATE configurations SET value = ? WHERE name = ?')
		->execute(array((string) $value, $name));
	return $row['value'];
}

function scenarios_db($root)
{
	static $pdo = null;
	if ($pdo !== null) {
		return $pdo;
	}

	$db = array();
	$active_group = 'default';
	// The config file guards against direct access; we are reading it deliberately.
	if (!defined('BASEPATH')) {
		define('BASEPATH', $root . '/system/');
	}
	require $root . '/application/config/database.php';
	$conf = $db[$active_group];

	$pdo = new PDO(
		'mysql:host=' . $conf['hostname'] . ';dbname=' . $conf['database'] . ';charset=utf8mb4',
		$conf['username'],
		$conf['password'],
		array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
	);
	return $pdo;
}

const SCENARIOS_DATA_VERSION = 3;

/**
 * Migrate succeeded or had nothing to do; either way the project is on the current layout.
 */
function scenarios_migrate_ok(array $mig)
{
	$r = $mig['report'];
	return $mig['code'] === 0 && is_array($r)
		&& in_array($r['status'], array('ok', 'skipped'), true)
		&& (int) $r['data_version'] === SCENARIOS_DATA_VERSION;
}

function scenarios_data_version(PDO $db, $sid)
{
	$stmt = $db->prepare('SELECT data_version FROM editor_projects WHERE id = ?');
	$stmt->execute(array((int) $sid));
	return (int) $stmt->fetchColumn();
}

function scenarios_set_data_version(PDO $db, $sid, $version)
{
	$db->prepare('UPDATE editor_projects SET data_version = ? WHERE id = ?')->execute(array((int) $version, (int) $sid));
}

/**
 * Turn a project back into the pre-tables layout (data_version 1): each variable's export
 * JSON goes into editor_variables.metadata as base64(serialize()). With $clear_tables the
 * variable tables are emptied, as on a real legacy project.
 *
 * @return int variables rewritten
 */
function scenarios_make_legacy_project(PDO $db, $sid, array $export, $clear_tables = true)
{
	$sid = (int) $sid;
	$update = $db->prepare('UPDATE editor_variables SET metadata = ? WHERE sid = ? AND fid = ? AND vid = ?');
	$count = 0;
	foreach ($export['variables'] as $var) {
		$fid = isset($var['fid']) ? $var['fid'] : $var['file_id'];
		unset($var['uid'], $var['sid']);
		$update->execute(array(base64_encode(serialize($var)), $sid, $fid, $var['vid']));
		$count += $update->rowCount();
	}

	if ($clear_tables) {
		foreach (array('variable_stats', 'variable_categories', 'variable_frequencies', 'variable_categories_source') as $table) {
			$db->prepare("DELETE t FROM `$table` t JOIN editor_variables v ON v.uid = t.variable_uid WHERE v.sid = ?")
				->execute(array($sid));
		}
	}
	scenarios_set_data_version($db, $sid, 1);
	return $count;
}

/**
 * Last JSONL event written for a project by a given run.
 */
function scenarios_migration_log_event($log_path, $run_id, $sid)
{
	$found = null;
	foreach (file($log_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
		$e = json_decode($line, true);
		if (is_array($e) && $e['run'] === $run_id && (int) $e['sid'] === (int) $sid) {
			$found = $e;
		}
	}
	return $found;
}

function scenarios_assert($cond, $message)
{
	if (!$cond) {
		throw new Exception($message);
	}
}

/**
 * Compare pre/post-migrate exports on identity + labels + frequencies.
 * Ignores assemble allowlist noise (percent, sum_stats_options, UNITS, empty flags).
 */
function scenarios_assert_migrate_export_core(array $before, array $after)
{
	scenarios_assert(isset($before['variables'], $after['variables']), 'both exports have variables');
	scenarios_assert(count($before['variables']) === count($after['variables']), 'variable count changed after migrate');

	$index = function (array $vars) {
		$out = array();
		foreach ($vars as $v) {
			$name = isset($v['name']) ? (string) $v['name'] : '';
			scenarios_assert($name !== '', 'variable missing name');
			$out[$name] = $v;
		}
		return $out;
	};
	$b = $index($before['variables']);
	$a = $index($after['variables']);

	foreach ($b as $name => $vb) {
		scenarios_assert(isset($a[$name]), "variable missing after migrate: $name");
		$va = $a[$name];
		foreach (array('labl', 'vid') as $key) {
			$xb = isset($vb[$key]) ? (string) $vb[$key] : '';
			$xa = isset($va[$key]) ? (string) $va[$key] : '';
			scenarios_assert($xb === $xa, "$name.$key mismatch: '$xb' vs '$xa'");
		}
		$fid_b = isset($vb['fid']) ? $vb['fid'] : (isset($vb['file_id']) ? $vb['file_id'] : '');
		$fid_a = isset($va['fid']) ? $va['fid'] : (isset($va['file_id']) ? $va['file_id'] : '');
		scenarios_assert((string) $fid_b === (string) $fid_a, "$name.fid mismatch");

		$cats_b = scenarios_catgry_core(isset($vb['var_catgry']) ? $vb['var_catgry'] : array());
		$cats_a = scenarios_catgry_core(isset($va['var_catgry']) ? $va['var_catgry'] : array());
		scenarios_assert(
			scenarios_json_encode($cats_b) === scenarios_json_encode($cats_a),
			"$name categories/freqs core mismatch"
		);
	}
}

function scenarios_catgry_core(array $cats)
{
	$out = array();
	foreach ($cats as $cat) {
		if (!is_array($cat) || !array_key_exists('value', $cat)) {
			continue;
		}
		$freq = null;
		if (isset($cat['stats']) && is_array($cat['stats'])) {
			foreach ($cat['stats'] as $stat) {
				if (isset($stat['type']) && $stat['type'] === 'freq') {
					$freq = isset($stat['value']) ? $stat['value'] : null;
					break;
				}
			}
		}
		$out[] = array(
			'value' => (string) $cat['value'],
			'labl' => isset($cat['labl']) ? (string) $cat['labl'] : '',
			'freq' => $freq,
		);
	}
	usort($out, function ($x, $y) {
		return strcmp($x['value'], $y['value']);
	});
	return $out;
}

/**
 * Skip (not fail) when the editor cannot reach the FastAPI data service.
 */
function scenarios_require_data_api(\GuzzleHttp\Client $client)
{
	$status = scenarios_request($client, 'GET', 'api/data/status');
	if ($status['status'] !== 200 || (isset($status['json']['status']) && $status['json']['status'] === 'failed')) {
		throw new ScenarioSkip('data API (FastAPI) not reachable: ' . substr($status['body'], 0, 200));
	}
}

/**
 * Upload a .dta/.sav through import_microdata and wait for the import job.
 * Skips when the job sits pending (no worker). Returns the new file_id.
 */
function scenarios_upload_microdata(\GuzzleHttp\Client $client, $sid, $path, $label)
{
	scenarios_assert(is_file($path), 'fixture missing: ' . $path);
	$imp = scenarios_request($client, 'POST', 'api/data/import_microdata/' . $sid, array(
		'multipart' => array(
			array('name' => 'store_data', 'contents' => 'store'),
			array('name' => 'file', 'contents' => fopen($path, 'r'), 'filename' => basename($path)),
		),
	));
	scenarios_require_ok($imp, $label . ' import_microdata');
	$fid = isset($imp['json']['file_id']) ? $imp['json']['file_id'] : '';
	$job_uuid = isset($imp['json']['uuid']) ? $imp['json']['uuid'] : '';
	scenarios_assert($fid !== '' && $job_uuid !== '', $label . ' import returned file_id and job uuid');

	$job = null;
	$job_status = null;
	$deadline = time() + (int) (getenv('SCENARIOS_JOB_TIMEOUT') ?: 180);
	$pending_since = time();
	while (time() < $deadline) {
		$job = scenarios_request($client, 'GET', 'api/jobs/' . $job_uuid);
		scenarios_require_ok($job, $label . ' job status');
		$job_status = $job['json']['job']['status'];
		if (in_array($job_status, array('completed', 'failed', 'cancelled'), true)) {
			break;
		}
		if ($job_status === 'pending' && time() - $pending_since > 30) {
			scenarios_request($client, 'POST', 'api/jobs/' . $job_uuid . '/cancel');
			throw new ScenarioSkip('import job still pending after 30s; is the worker running? (php index.php cli/worker/run)');
		}
		if ($job_status !== 'pending') {
			$pending_since = time();
		}
		sleep(2);
	}
	scenarios_assert(
		$job_status === 'completed',
		$label . ' import job should complete, got ' . json_encode($job_status) . ' ' . substr(json_encode($job['json']['job']), 0, 500)
	);
	return $fid;
}

/**
 * Whole-file recompute the way the UI does it: queue the FastAPI dictionary job,
 * then poll the status endpoint, which imports the result when the job is done.
 */
function scenarios_regenerate_file_stats(\GuzzleHttp\Client $client, $sid, $fid, $label)
{
	$queue = scenarios_request($client, 'POST', 'api/data/generate_summary_stats_queue/' . $sid . '/' . $fid);
	scenarios_require_ok($queue, $label . ' stats queue');
	$job_id = isset($queue['json']['job_id']) ? $queue['json']['job_id'] : '';
	scenarios_assert($job_id !== '', $label . ' stats queue returned job_id: ' . $queue['body']);

	$deadline = time() + (int) (getenv('SCENARIOS_JOB_TIMEOUT') ?: 180);
	while (time() < $deadline) {
		$st =scenarios_request($client, 'GET', 'api/data/summary_stats_queue_status/' . $sid . '/' . $fid . '/' . $job_id);
		scenarios_require_ok($st, $label . ' stats status');
		if (isset($st['json']['job_status']) && $st['json']['job_status'] === 'done') {
			return $st['json'];
		}
		sleep(2);
	}
	throw new Exception($label . ' stats job did not finish in time');
}

/**
 * Per-variable recompute (public API used by R/Python; not by the current UI).
 */
function scenarios_regenerate_variable_stats(\GuzzleHttp\Client $client, $sid, $fid, array $names, $label)
{
	$res = scenarios_request($client, 'POST', 'api/data/generate_summary_stats_variable/' . $sid . '/' . $fid, array(
		'json' => array('var_names' => array_values($names)),
	));
	scenarios_require_ok($res, $label . ' per-variable stats');
	return $res['json'];
}

function scenarios_variable_uid(\GuzzleHttp\Client $client, $sid, $fid, $name)
{
	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $fid, array(
		'query' => array('q' => $name, 'limit' => 50),
	));
	scenarios_require_ok($list, 'list ' . $name);
	$row = scenarios_find_variable(isset($list['json']['variables']) ? $list['json']['variables'] : array(), $name);
	scenarios_assert($row !== null && !empty($row['uid']), 'uid for ' . $name);
	return (int) $row['uid'];
}

/**
 * Fully assembled variable (documentation, categories with stats, sumstats).
 */
function scenarios_variable_full(\GuzzleHttp\Client $client, $sid, $uid)
{
	$res = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => (int) $uid, 'include' => 'all'),
	));
	scenarios_require_ok($res, 'single ' . $uid);
	return $res['json']['variable'];
}

/**
 * Categories (authored labels) keyed by value: labl, txt, is_missing.
 */
function scenarios_category_map(\GuzzleHttp\Client $client, $sid, $uid)
{
	$res = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 500),
	));
	scenarios_require_ok($res, 'categories ' . $uid);
	$out = array();
	foreach (isset($res['json']['items']) ? $res['json']['items'] : array() as $item) {
		$out[(string) $item['value']] = array(
			'labl' => isset($item['labl']) ? (string) $item['labl'] : '',
			'txt' => isset($item['txt']) ? (string) $item['txt'] : '',
			'is_missing' => !empty($item['is_missing']),
		);
	}
	ksort($out, SORT_STRING);
	return $out;
}

/**
 * Unweighted sumstats of an assembled/exported variable, keyed by type.
 */
function scenarios_sumstats(array $var)
{
	$out = array();
	foreach (isset($var['var_sumstat']) ? $var['var_sumstat'] : array() as $s) {
		if (empty($s['wgtd'])) {
			$out[$s['type']] = (string) $s['value'];
		}
	}
	return $out;
}

/**
 * Collect mismatches instead of stopping at the first, so one run shows every
 * field a write path lost.
 */
function scenarios_diff_report($label, array $problems)
{
	if ($problems) {
		throw new Exception($label . ":\n    - " . implode("\n    - ", $problems));
	}
}

/* Project helpers shared by tests/Scenarios/run.php and tests/Baselines/snapshot.php. */

function scenarios_track_sid(&$created_sids, $sid)
{
	$sid = (int) $sid;
	if ($sid > 0 && !in_array($sid, $created_sids, true)) {
		$created_sids[] = $sid;
	}
}

function scenarios_create_empty(\GuzzleHttp\Client $client, &$created_sids)
{
	$idno = 'scen-' . bin2hex(random_bytes(8));
	$res = scenarios_request($client, 'POST', 'api/editor/create/microdata', array(
		'json' => array(
			'idno' => $idno,
			'title' => 'Scenario test ' . $idno,
		),
	));
	scenarios_require_ok($res, 'create project');
	$sid = isset($res['json']['id']) ? (int) $res['json']['id'] : 0;
	scenarios_assert($sid > 0, 'create did not return id');
	scenarios_track_sid($created_sids, $sid);
	return array('sid' => $sid, 'idno' => $idno);
}

function scenarios_import_fixture_zip(\GuzzleHttp\Client $client, $fixture_dir, $tmp_dir, &$created_sids)
{
	$zip_path = $tmp_dir . '/microdata_test_project.zip';
	scenarios_zip_dir($fixture_dir, $zip_path);
	$idno = 'scen-' . bin2hex(random_bytes(8));
	$multipart = function ($idno, $on_conflict = null) use ($zip_path) {
		$parts = array(
			array('name' => 'type', 'contents' => 'microdata'),
			array('name' => 'idno', 'contents' => $idno),
			array('name' => 'file', 'contents' => fopen($zip_path, 'r'), 'filename' => 'microdata_test_project.zip'),
		);
		if ($on_conflict !== null) {
			$parts[] = array('name' => 'on_idno_conflict', 'contents' => $on_conflict);
		}
		return $parts;
	};

	$res = scenarios_request($client, 'POST', 'api/importproject', array(
		'multipart' => $multipart($idno),
	));
	if ($res['status'] === 409) {
		$idno = 'scen-' . bin2hex(random_bytes(8));
		$res = scenarios_request($client, 'POST', 'api/importproject', array(
			'multipart' => $multipart($idno, 'assign_new_idno'),
		));
	}
	scenarios_require_ok($res, 'importproject zip');
	$sid = 0;
	if (isset($res['json']['sid'])) {
		$sid = (int) $res['json']['sid'];
	} elseif (isset($res['json']['id'])) {
		$sid = (int) $res['json']['id'];
	}
	scenarios_assert($sid > 0, 'importproject did not return sid: ' . $res['body']);
	scenarios_track_sid($created_sids, $sid);
	return array('sid' => $sid, 'idno' => $idno, 'raw' => $res);
}

function scenarios_export_json(\GuzzleHttp\Client $client, $sid)
{
	$res = scenarios_request($client, 'GET', 'api/editor/json/' . (int) $sid);
	scenarios_require_ok($res, 'export JSON');
	return scenarios_decode_export_json($res['body']);
}

function scenarios_export_ddi(\GuzzleHttp\Client $client, $sid)
{
	$res = scenarios_request($client, 'GET', 'api/editor/ddi/' . (int) $sid);
	scenarios_require_ok($res, 'export DDI');
	scenarios_assert(strpos($res['body'], '<codeBook') !== false || strpos($res['body'], '<ddi:codeBook') !== false, 'DDI is not a codebook');
	return $res['body'];
}
