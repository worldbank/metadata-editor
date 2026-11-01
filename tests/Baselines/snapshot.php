<?php
/**
 * Record normalised snapshots for one environment (B, C or A).
 *
 *   php tests/Baselines/snapshot.php A
 *   php tests/Baselines/snapshot.php B --only=csv_plain,spss_user_missings
 *   php tests/Baselines/snapshot.php C --steps=S1
 *   php tests/Baselines/snapshot.php A --no-worker     # a worker is already running
 *
 * Steps (docs/variable-subsystem-test-strategy.md §4.2):
 *   S1  FastAPI dictionary called directly: first-upload payload, and "Frequencies ticked" (categorical = all)
 *   S2  editor: upload / import the fixture into a new project, export project JSON
 *   S3  same project, DDI export
 *
 * Output: tests/Baselines/out/{ENV}/{fixture}/{step}.json and out/{ENV}/run.json.
 * Projects are deleted afterwards. A job worker for the editor is started and stopped
 * by this script unless --no-worker is given.
 */

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/lib.php';

$args = array_slice($argv, 1);
$env_name = null;
$only = null;
$steps = array('S1', 'S2', 'S3');
$start_worker = true;
foreach ($args as $a) {
	if (strpos($a, '--only=') === 0) {
		$only = array_filter(explode(',', substr($a, 7)));
	} elseif (strpos($a, '--steps=') === 0) {
		$steps = array_map('strtoupper', array_filter(explode(',', substr($a, 8))));
	} elseif ($a === '--no-worker') {
		$start_worker = false;
	} elseif ($env_name === null) {
		$env_name = strtoupper($a);
	}
}
if ($env_name === null) {
	fwrite(STDERR, "usage: snapshot.php B|C|A [--only=a,b] [--steps=S1,S2,S3] [--no-worker]\n");
	exit(2);
}

$cfg = bl_load_envs();
$env = bl_env($cfg, $env_name);
$editor_steps = array_intersect($steps, array('S2', 'S3'));

if ($editor_steps && $env['api_key'] === '') {
	fwrite(STDERR, "Env $env_name has no API key in tests/Baselines/envs.local.php; recording S1 only.\n");
	$steps = array_values(array_diff($steps, array('S2', 'S3')));
	$editor_steps = array();
}
// The legacy editor's FastAPI is switched with env.php; refuse to record the wrong one.
if ($env['editor_root'] === $cfg['legacy_root'] && $editor_steps) {
	$override = bl_legacy_override_url($cfg);
	$want_override = $env['fastapi'] === 'before';
	if ($want_override && $override !== $cfg['fastapi']['before']) {
		fwrite(STDERR, "Env $env_name needs the legacy editor on FastAPI before. Run: php tests/Baselines/env.php use B\n");
		exit(2);
	}
	if (!$want_override && $override !== null) {
		fwrite(STDERR, "Env $env_name needs the legacy editor on its own config. Run: php tests/Baselines/env.php use C\n");
		exit(2);
	}
}
$st = bl_http_json('GET', $env['fastapi_url'] . 'status', null, 5);
if ($st['status'] !== 200) {
	fwrite(STDERR, "FastAPI {$env['fastapi']} ({$env['fastapi_url']}) is not up.\n");
	exit(2);
}

$out_dir = BL_OUT_DIR . '/' . $env_name;
$fixtures = bl_fixtures();
if ($only) {
	$fixtures = array_intersect_key($fixtures, array_flip($only));
}

bl_write_json($out_dir . '/run.json', array(
	'env' => $env_name,
	'label' => $env['label'],
	'recorded_at' => date('c'),
	'editor' => basename($env['editor_root']) . ' ' . bl_git_head($env['editor_root']),
	'fastapi' => $env['fastapi_url'] . ' ' . bl_git_head($env['fastapi'] === 'before' ? '/Volumes/webdev/metadata-editor-fastapi-before' : '/Volumes/webdev/metadata-editor-fastapi'),
	'steps' => $steps,
	'fixtures' => array_keys($fixtures),
));

$worker = null;
if ($editor_steps && $start_worker) {
	$log = $out_dir . '/worker.log';
	$worker = proc_open(
		array(PHP_BINARY, 'index.php', 'cli/worker/run', '--poll-interval=2'),
		array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $log, 'w'), 2 => array('file', $log, 'a')),
		$pipes,
		$env['editor_root']
	);
	register_shutdown_function(function () use (&$worker) {
		if (is_resource($worker)) {
			proc_terminate($worker);
		}
	});
	sleep(2);
}

$client = $editor_steps ? scenarios_client(array('base_url' => rtrim($env['base_url'], '/'), 'api_key' => $env['api_key'])) : null;
$created_sids = array();
$failures = 0;

/** Queue a dictionary job on FastAPI and wait for the result. */
$dictionary = function ($payload) use ($env) {
	$q = bl_http_json('POST', $env['fastapi_url'] . 'data-dictionary-queue', $payload);
	if ($q['status'] < 200 || $q['status'] > 299 || empty($q['json']['job_id'])) {
		throw new Exception('dictionary queue HTTP ' . $q['status'] . ': ' . substr($q['body'], 0, 300));
	}
	$deadline = time() + 600;
	while (time() < $deadline) {
		$j = bl_http_json('GET', $env['fastapi_url'] . 'jobs/' . $q['json']['job_id']);
		$status = isset($j['json']['status']) ? $j['json']['status'] : '';
		if ($status === 'done') {
			return $j['json']['data'];
		}
		if (in_array($status, array('error', 'failed'), true)) {
			throw new Exception('dictionary job ' . $status . ': ' . substr($j['body'], 0, 300));
		}
		usleep(500000);
	}
	throw new Exception('dictionary job timed out');
};

/** Data-dictionary jobs created on a FastAPI since $since (local ISO time). */
$jobs_since = function ($url, $since) {
	$res = bl_http_json('GET', $url . 'jobs', null, 10);
	$n = 0;
	foreach (isset($res['json']['active_jobs']) ? $res['json']['active_jobs'] : array() as $job) {
		if (isset($job['jobtype'], $job['created_at']) && $job['jobtype'] === 'data-dictionary' && strcmp($job['created_at'], $since) >= 0) {
			$n++;
		}
	}
	return $n;
};

foreach ($fixtures as $name => $fx) {
	echo "$env_name $name\n";
	$dir = $out_dir . '/' . $name;
	if (!is_dir($dir)) {
		mkdir($dir, 0777, true);
	}
	foreach (glob($dir . '/*') ?: array() as $old) {
		if (in_array(substr(basename($old), 0, 2), $steps, true) || strpos(basename($old), 'error-') === 0) {
			unlink($old);
		}
	}

	if (in_array('S1', $steps, true) && $fx['kind'] === 'data') {
		try {
			$first = $dictionary(array('file_path' => $fx['path']));
			bl_write_json($dir . '/S1-first-upload.json', bl_norm_fastapi_dictionary($first));
			$names = array();
			foreach (isset($first['variables']) ? $first['variables'] : array() as $v) {
				$names[] = $v['name'];
			}
			$ticked = $dictionary(array('file_path' => $fx['path'], 'categorical' => $names));
			bl_write_json($dir . '/S1-ticked.json', bl_norm_fastapi_dictionary($ticked));
			echo "  S1 ok\n";
		} catch (Exception $e) {
			$failures++;
			file_put_contents($dir . '/error-S1.txt', $e->getMessage() . "\n");
			echo "  S1 FAIL " . $e->getMessage() . "\n";
		}
	}

	if (!$editor_steps) {
		continue;
	}

	$sid = 0;
	try {
		$t0 = date('Y-m-d\TH:i:s');
		if ($fx['kind'] === 'zip') {
			$imp = scenarios_import_fixture_zip($client, $fx['path'], __DIR__ . '/../Scenarios/tmp', $created_sids);
			$sid = $imp['sid'];
		} else {
			$proj = scenarios_create_empty($client, $created_sids);
			$sid = $proj['sid'];
			if ($fx['kind'] === 'data') {
				scenarios_upload_microdata($client, $sid, $fx['path'], $name);
				$on_target = $jobs_since($env['fastapi_url'], $t0);
				$on_other = $jobs_since($env['fastapi_other_url'], $t0);
				if ($on_target === 0 && $on_other > 0) {
					throw new Exception("import ran on the wrong FastAPI ({$env['fastapi_other_url']})");
				}
			} else {
				$res = scenarios_request($client, 'POST', 'api/importproject/import_ddi/' . $sid, array(
					'multipart' => array(array('name' => 'file', 'contents' => fopen($fx['path'], 'r'), 'filename' => basename($fx['path']))),
				));
				scenarios_require_ok($res, 'import_ddi');
			}
		}

		if (in_array('S2', $steps, true)) {
			bl_write_json($dir . '/S2-project-json.json', bl_norm_project_json(scenarios_export_json($client, $sid)));
		}
		if (in_array('S3', $steps, true)) {
			bl_write_json($dir . '/S3-ddi.json', bl_norm_ddi(scenarios_export_ddi($client, $sid)));
		}
		echo "  S2/S3 ok\n";
	} catch (Exception $e) {
		$failures++;
		file_put_contents($dir . '/error-S2.txt', $e->getMessage() . "\n");
		echo "  S2/S3 FAIL " . $e->getMessage() . "\n";
	}
	if ($sid) {
		scenarios_request($client, 'POST', 'api/editor/delete/' . $sid);
		$created_sids = array_values(array_diff($created_sids, array($sid)));
	}
}

if (is_resource($worker)) {
	proc_terminate($worker);
	proc_close($worker);
}
echo "\nSnapshots in tests/Baselines/out/$env_name" . ($failures ? " ($failures step(s) failed; see error-*.txt)" : '') . "\n";
exit($failures ? 1 : 0);
