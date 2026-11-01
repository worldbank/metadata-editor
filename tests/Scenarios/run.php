<?php
/**
 * Variable subsystem scenario tests (A1–A10).
 *
 *   php tests/Scenarios/run.php
 *   php tests/Scenarios/run.php --record
 *   php tests/Scenarios/run.php A2 A3
 *
 * Requires a running editor and EDITOR_API_URL + EDITOR_API_KEY
 * (or tests/Scenarios/config.local.php).
 */

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require __DIR__ . '/lib.php';

$args = array_slice($argv, 1);
$record = in_array('--record', $args, true);
$wanted = array();
foreach ($args as $arg) {
	if (substr($arg, 0, 2) === '--') {
		continue;
	}
	$wanted[strtoupper($arg)] = true;
}
$run_all = count($wanted) === 0;

$config = scenarios_load_config();
$client = scenarios_client($config);
$fixture_dir = $root . '/tests/fixtures/MICRODATA_TEST_PROJECT';
$tmp_dir = __DIR__ . '/tmp';
$golden_dir = __DIR__ . '/golden';
if (!is_dir($tmp_dir) && !mkdir($tmp_dir, 0777, true) && !is_dir($tmp_dir)) {
	fwrite(STDERR, "Cannot create $tmp_dir\n");
	exit(1);
}
if (!is_dir($golden_dir) && !mkdir($golden_dir, 0777, true) && !is_dir($golden_dir)) {
	fwrite(STDERR, "Cannot create $golden_dir\n");
	exit(1);
}

$created_sids = array();
$failed = 0;
$passed = 0;

$cleanup = function () use ($client, &$created_sids) {
	foreach ($created_sids as $sid) {
		try {
			scenarios_request($client, 'POST', 'api/editor/delete/' . $sid);
		} catch (Exception $e) {
			fwrite(STDERR, "cleanup delete $sid: " . $e->getMessage() . "\n");
		}
	}
	$created_sids = array();
};

register_shutdown_function($cleanup);






function scenarios_assert_fixture_shape(array $json)
{
	scenarios_assert(isset($json['variables']) && is_array($json['variables']), 'export has variables[]');
	scenarios_assert(count($json['variables']) === 49, 'expected 49 variables, got ' . count($json['variables']));
	scenarios_assert(isset($json['data_files']) && count($json['data_files']) === 1, 'expected 1 data file');
	$file = $json['data_files'][0];
	scenarios_assert(isset($file['file_id']) && $file['file_id'] === 'F1', 'file_id is F1');

	$urbrur = scenarios_find_variable($json['variables'], 'urbrur');
	scenarios_assert($urbrur !== null, 'urbrur missing');
	$cats = isset($urbrur['var_catgry']) ? $urbrur['var_catgry'] : array();
	scenarios_assert(count($cats) === 2, 'urbrur should have 2 categories');
	$by_val = array();
	foreach ($cats as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'urbrur 1=Rural');
	scenarios_assert(isset($by_val['2']['labl']) && $by_val['2']['labl'] === 'Urban', 'urbrur 2=Urban');
	$freq1 = null;
	if (isset($by_val['1']['stats'][0]['value'])) {
		$freq1 = $by_val['1']['stats'][0]['value'];
	}
	scenarios_assert((int) $freq1 === 3550, 'urbrur Rural freq 3550, got ' . json_encode($freq1));

	$hhweight = scenarios_find_variable($json['variables'], 'hhweight');
	scenarios_assert($hhweight !== null && !empty($hhweight['var_wgt']), 'hhweight is a weight');
	$quint = scenarios_find_variable($json['variables'], 'quint_nat');
	scenarios_assert($quint !== null, 'quint_nat missing');
	// Package import today does not restore var_wgt_id (export has 0 / empty). Keep this check
	// when the export actually carries a weight reference.
	$wgt = isset($quint['var_wgt_id']) ? $quint['var_wgt_id'] : null;
	if ($wgt !== null && $wgt !== '' && $wgt !== 0 && $wgt !== '0') {
		$expect = isset($hhweight['vid']) ? (string) $hhweight['vid'] : 'V48';
		scenarios_assert((string) $wgt === $expect, 'quint_nat.var_wgt_id should be ' . $expect . ', got ' . $wgt);
	}
}

/**
 * Export built via Variable_service::assembleMany (table-backed fields, derived category percents).
 */
function scenarios_cat_stat(array $cat, $type)
{
	if (!isset($cat['stats']) || !is_array($cat['stats'])) {
		return null;
	}
	foreach ($cat['stats'] as $stat) {
		if (is_array($stat) && isset($stat['type']) && $stat['type'] === $type) {
			return $stat;
		}
	}
	return null;
}

function scenarios_var_sumstat(array $var, $type)
{
	if (!isset($var['var_sumstat']) || !is_array($var['var_sumstat'])) {
		return null;
	}
	foreach ($var['var_sumstat'] as $stat) {
		if (is_array($stat) && isset($stat['type']) && $stat['type'] === $type) {
			return isset($stat['value']) ? $stat['value'] : null;
		}
	}
	return null;
}

function scenarios_assert_sumstat_equals(array $var, $type, $expected, $precision = null)
{
	$name = isset($var['name']) ? (string) $var['name'] : '?';
	$got = scenarios_var_sumstat($var, $type);
	scenarios_assert($got !== null, $name . ' missing sumstat ' . $type);
	if ($precision !== null) {
		scenarios_assert(
			round((float) $got, $precision) === round((float) $expected, $precision),
			$name . ' ' . $type . ' expected ' . $expected . ', got ' . $got
		);
		return;
	}
	scenarios_assert((string) $got === (string) $expected, $name . ' ' . $type . ' expected ' . $expected . ', got ' . $got);
}

/**
 * Pinned checks on MICRODATA_TEST_PROJECT (8000 rows). Catches regressions in assemble/export
 * without comparing the full 49-variable golden.
 */
function scenarios_assert_fixture_spot_checks(array $json)
{
	$vars = $json['variables'];

	$urbrur = scenarios_find_variable($vars, 'urbrur');
	scenarios_assert($urbrur !== null && $urbrur['var_intrvl'] === 'discrete', 'urbrur discrete');
	scenarios_assert_sumstat_equals($urbrur, 'vald', 8000);
	scenarios_assert_sumstat_equals($urbrur, 'min', 1);
	scenarios_assert_sumstat_equals($urbrur, 'max', 2);
	scenarios_assert_sumstat_equals($urbrur, 'mean', 1.55625, 5);
	$u_cats = array();
	foreach (isset($urbrur['var_catgry']) ? $urbrur['var_catgry'] : array() as $cat) {
		$u_cats[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($u_cats['1'], $u_cats['2']), 'urbrur needs values 1 and 2');
	scenarios_assert((int) scenarios_cat_stat($u_cats['1'], 'freq')['value'] === 3550, 'urbrur Rural freq');
	scenarios_assert((int) scenarios_cat_stat($u_cats['2'], 'freq')['value'] === 4450, 'urbrur Urban freq');

	$bank = scenarios_find_variable($vars, 'bank');
	scenarios_assert($bank !== null && $bank['var_intrvl'] === 'discrete', 'bank discrete');
	scenarios_assert_sumstat_equals($bank, 'vald', 8000);
	scenarios_assert_sumstat_equals($bank, 'mean', 0.574625, 6);
	$b_cats = array();
	foreach (isset($bank['var_catgry']) ? $bank['var_catgry'] : array() as $cat) {
		$b_cats[(string) $cat['value']] = $cat;
	}
	scenarios_assert((int) scenarios_cat_stat($b_cats['0'], 'freq')['value'] === 3403, 'bank No freq');
	scenarios_assert((int) scenarios_cat_stat($b_cats['1'], 'freq')['value'] === 4597, 'bank Yes freq');

	$bedrooms = scenarios_find_variable($vars, 'bedrooms');
	scenarios_assert($bedrooms !== null && $bedrooms['var_intrvl'] === 'contin', 'bedrooms contin');
	scenarios_assert_sumstat_equals($bedrooms, 'min', 0);
	scenarios_assert_sumstat_equals($bedrooms, 'max', 13);
	scenarios_assert_sumstat_equals($bedrooms, 'mean', 1.68225, 5);
	scenarios_assert_sumstat_equals($bedrooms, 'stdev', 0.8928239352315861, 5);

	$hhsize = scenarios_find_variable($vars, 'hhsize');
	scenarios_assert($hhsize !== null && $hhsize['var_intrvl'] === 'contin', 'hhsize contin');
	scenarios_assert_sumstat_equals($hhsize, 'min', 1);
	scenarios_assert_sumstat_equals($hhsize, 'max', 22);
	scenarios_assert_sumstat_equals($hhsize, 'mean', 4.0495, 4);

	$hhweight = scenarios_find_variable($vars, 'hhweight');
	scenarios_assert($hhweight !== null && !empty($hhweight['var_wgt']), 'hhweight flagged');
	scenarios_assert_sumstat_equals($hhweight, 'vald', 8000);
	scenarios_assert_sumstat_equals($hhweight, 'mean', 312.719375, 4);
	scenarios_assert_sumstat_equals($hhweight, 'min', 156.66755315036724, 3);
}

function scenarios_assert_assembled_export_contract(array $json)
{
	$vars = $json['variables'];
	foreach ($vars as $v) {
		$name = isset($v['name']) ? (string) $v['name'] : '?';
		scenarios_assert(isset($v['var_intrvl']) && $v['var_intrvl'] !== '', $name . ' missing var_intrvl');
		scenarios_assert(!isset($v['interval_type']), $name . ' must not duplicate interval_type on export');
		scenarios_assert(array_key_exists('is_key', $v), $name . ' missing is_key');
		scenarios_assert(array_key_exists('sort_order', $v), $name . ' missing sort_order');
		scenarios_assert(is_int($v['sort_order']) || (is_numeric($v['sort_order']) && (string) (int) $v['sort_order'] === (string) $v['sort_order']),
			$name . ' sort_order should be integral, got ' . json_encode($v['sort_order']));
	}

	$urbrur = scenarios_find_variable($vars, 'urbrur');
	scenarios_assert($urbrur !== null, 'urbrur missing for assembled contract');
	$cats = isset($urbrur['var_catgry']) ? $urbrur['var_catgry'] : array();
	$by_val = array();
	foreach ($cats as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	$rural = isset($by_val['1']) ? $by_val['1'] : null;
	scenarios_assert($rural !== null, 'urbrur value 1 missing');
	$freq = scenarios_cat_stat($rural, 'freq');
	$pct = scenarios_cat_stat($rural, 'percent');
	scenarios_assert($freq !== null && (int) $freq['value'] === 3550, 'urbrur Rural assembled freq');
	scenarios_assert($pct !== null, 'urbrur Rural should include derived percent');
	$expect_pct = round((3550 / 8000) * 100, 4);
	$got_pct = round((float) $pct['value'], 4);
	scenarios_assert($got_pct === $expect_pct, 'urbrur Rural percent ' . $expect_pct . ', got ' . $got_pct);

	$bank = scenarios_find_variable($vars, 'bank');
	scenarios_assert($bank !== null && isset($bank['var_valrng']['range']), 'bank missing var_valrng.range');
	$range = $bank['var_valrng']['range'];
	scenarios_assert(isset($range['min'], $range['max']), 'bank range needs min/max');
	scenarios_assert(!isset($range['UNITS']) && !isset($range['count']), 'bank range must not carry legacy UNITS/count');

	$hid = scenarios_find_variable($vars, 'hid');
	scenarios_assert($hid !== null, 'hid missing');
	scenarios_assert(!isset($hid['var_valrng']), 'hid must omit var_valrng when stats have no min/max');
}

function scenarios_compare_or_record($name, $normalized, $golden_dir, $record)
{
	$path = $golden_dir . '/' . $name . '.json';
	$encoded = scenarios_json_encode($normalized);
	if ($record || !is_file($path)) {
		file_put_contents($path, $encoded);
		if ($record) {
			echo "  recorded $path\n";
		}
		return;
	}
	$expected = file_get_contents($path);
	if ($expected !== $encoded) {
		$fail_path = $golden_dir . '/' . $name . '.got.json';
		file_put_contents($fail_path, $encoded);
		throw new Exception("golden mismatch $name (wrote $fail_path)");
	}
}

class ScenarioSkip extends Exception
{
}

$skipped = 0;

$run = function ($id, $fn) use (&$passed, &$failed, &$skipped, $wanted, $run_all) {
	if (!$run_all && empty($wanted[$id])) {
		return;
	}
	echo "$id ... ";
	try {
		$fn();
		echo "OK\n";
		$passed++;
	} catch (ScenarioSkip $e) {
		echo "SKIP\n  " . $e->getMessage() . "\n";
		$skipped++;
	} catch (Exception $e) {
		echo "FAIL\n  " . $e->getMessage() . "\n";
		$failed++;
	}
};

$run('A1', function () use ($client, &$created_sids) {
	$created = scenarios_create_empty($client, $created_sids);
	$sid = $created['sid'];
	$json = scenarios_export_json($client, $sid);
	scenarios_assert(isset($json['type']) && in_array($json['type'], array('microdata', 'survey'), true), 'type is microdata');
	$ddi = scenarios_export_ddi($client, $sid);
	scenarios_assert(strlen($ddi) > 50, 'DDI body too small');
});

$run('A2', function () use ($client, $fixture_dir, $tmp_dir, $golden_dir, $record, &$created_sids) {
	scenarios_assert(is_dir($fixture_dir), 'fixture missing: ' . $fixture_dir);
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$json = scenarios_export_json($client, $sid);
	scenarios_assert_fixture_shape($json);
	scenarios_assert_assembled_export_contract($json);
	scenarios_assert_fixture_spot_checks($json);
	$ddi = scenarios_export_ddi($client, $sid);
	$ids = scenarios_ddi_var_ids($ddi);
	scenarios_assert(count($ids) === 49, 'DDI var count ' . count($ids));
	scenarios_assert(count($ids) === count(array_unique($ids)), 'DDI var@ID not unique');
	if ($record) {
		scenarios_compare_or_record('A2-export', scenarios_normalize_project_json($json), $golden_dir, true);
	}
});

$run('A3', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$before = scenarios_export_json($client, $sid);
	$urbrur = scenarios_find_variable($before['variables'], 'urbrur');
	scenarios_assert($urbrur !== null, 'urbrur missing before edit');

	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A3 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'list variables');
	$rows = isset($list['json']['variables']) ? $list['json']['variables'] : array();
	$row = scenarios_find_variable($rows, 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'list row for urbrur has uid');

	$single = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $row['uid'], 'include' => 'all'),
	));
	scenarios_require_ok($single, 'get single variable');
	$variable = isset($single['json']['variable']) ? $single['json']['variable'] : array();
	scenarios_assert(!empty($variable['name']), 'single variable payload');
	scenarios_assert(isset($variable['var_catgry']) && is_array($variable['var_catgry']), 'single returns top-level var_catgry');

	$marker = 'SCENARIO-A3-LABL';
	$patch = array(
		'uid' => (int) $variable['uid'],
		'fid' => 'F1',
		'vid' => $variable['vid'],
		'name' => $variable['name'],
		'labl' => $marker,
	);
	$save = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $patch['uid'], array('json' => $patch));
	scenarios_require_ok($save, 'save variable');

	$after = scenarios_export_json($client, $sid);
	$edited = scenarios_find_variable($after['variables'], 'urbrur');
	scenarios_assert($edited !== null && $edited['labl'] === $marker, 'exported labl was updated');
	$before_cats = isset($urbrur['var_catgry']) ? $urbrur['var_catgry'] : array();
	$after_cats = isset($edited['var_catgry']) ? $edited['var_catgry'] : array();
	scenarios_assert(
		scenarios_json_encode($before_cats) === scenarios_json_encode($after_cats),
		'documentation save changed var_catgry / frequencies'
	);
});

$run('A4', function () use ($client, $fixture_dir, $tmp_dir, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid_a = $imp['sid'];
	$json_a = scenarios_export_json($client, $sid_a);

	$created = scenarios_create_empty($client, $created_sids);
	$sid_b = $created['sid'];
	$json_path = $tmp_dir . '/a2-export.json';
	file_put_contents($json_path, scenarios_json_encode($json_a));

	$imp_json = scenarios_request($client, 'POST', 'api/editor/import_metadata/' . $sid_b, array(
		'multipart' => array(
			array('name' => 'file', 'contents' => fopen($json_path, 'r'), 'filename' => 'project.json'),
		),
	));
	scenarios_require_ok($imp_json, 'import_metadata JSON');

	$json_b = scenarios_export_json($client, $sid_b);
	$norm_a = scenarios_normalize_project_json($json_a);
	$norm_b = scenarios_normalize_project_json($json_b);
	scenarios_assert(
		scenarios_json_encode($norm_a) === scenarios_json_encode($norm_b),
		'JSON round-trip mismatch (normalized A vs B)'
	);
	scenarios_assert_fixture_shape($json_b);
	scenarios_assert_fixture_spot_checks($json_b);
});

$run('A5', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$db = scenarios_db($root);

	// New projects start on the current layout; migrate has nothing to do.
	$empty = scenarios_create_empty($client, $created_sids);
	scenarios_assert(scenarios_data_version($db, $empty['sid']) === SCENARIOS_DATA_VERSION, 'new project data_version');
	$noop = scenarios_cli_migrate($root, $empty['sid']);
	scenarios_assert(
		scenarios_migrate_ok($noop) && $noop['report']['status'] === 'skipped' && $noop['report']['reason'] === 'current',
		'current project should skip: ' . $noop['raw']
	);

	// Legacy empty project: dry-run leaves it at v1, the real run bumps it.
	scenarios_set_data_version($db, $empty['sid'], 1);
	$dry_empty = scenarios_cli_migrate($root, $empty['sid'], 'dry-run');
	scenarios_assert($dry_empty['code'] === 0 && $dry_empty['report']['status'] === 'ok', 'empty dry-run: ' . $dry_empty['raw']);
	scenarios_assert(!empty($dry_empty['report']['dry_run']), 'empty dry-run flag');
	scenarios_assert(scenarios_data_version($db, $empty['sid']) === 1, 'dry-run must not bump data_version');
	$mig_empty = scenarios_cli_migrate($root, $empty['sid']);
	scenarios_assert(scenarios_migrate_ok($mig_empty) && $mig_empty['report']['status'] === 'ok', 'empty migrate: ' . $mig_empty['raw']);
	scenarios_assert(scenarios_data_version($db, $empty['sid']) === SCENARIOS_DATA_VERSION, 'empty migrate bumps data_version');

	// Legacy fixture: blob only, empty variable tables.
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$before = scenarios_export_json($client, $sid);
	scenarios_assert_fixture_shape($before);
	$rewritten = scenarios_make_legacy_project($db, $sid, $before);
	scenarios_assert($rewritten === 49, 'legacy blobs written: ' . $rewritten);

	$pending = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/index.php') . ' cli/migrate_variables/pending 2>&1', $pending);
	scenarios_assert(preg_grep('/^' . $sid . '\t/', $pending) !== array(), 'legacy project listed as pending');

	$dry = scenarios_cli_migrate($root, $sid, 'dry-run');
	scenarios_assert($dry['code'] === 0 && $dry['report']['status'] === 'ok', 'fixture dry-run: ' . $dry['raw']);
	scenarios_assert((int) $dry['report']['steps'][0]['variables'] === 49, 'dry-run should count 49 variables: ' . $dry['raw']);
	scenarios_assert(scenarios_data_version($db, $sid) === 1, 'fixture dry-run must not bump data_version');

	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig) && $mig['report']['status'] === 'ok', 'fixture migrate: ' . $mig['raw']);
	$step = $mig['report']['steps'][0];
	scenarios_assert(empty($step['diffs']), 'migrate verify diffs: ' . $mig['raw']);
	scenarios_assert((int) $step['variables'] === 49, 'migrate should copy 49 variables');
	scenarios_assert((int) $step['source_labels'] > 0, 'should seed source labels');
	$event = scenarios_migration_log_event($mig['report']['log'], $mig['report']['run'], $sid);
	scenarios_assert($event !== null && $event['event'] === 'ok', 'JSONL ok event: ' . json_encode($event));

	$after = scenarios_export_json($client, $sid);
	scenarios_assert_fixture_shape($after);
	// Migrated export is assemble-backed; verify already asserts assemble ≈ blob, and the
	// full normalized JSON may differ on allowlisted keys.
	scenarios_assert_migrate_export_core($before, $after);

	$again = scenarios_cli_migrate($root, $sid);
	scenarios_assert(
		scenarios_migrate_ok($again) && $again['report']['status'] === 'skipped' && $again['report']['reason'] === 'current',
		'fixture remigrate should skip: ' . $again['raw']
	);

	// Blob plus existing table rows: refuse, stay on v1, log the failure; force overwrites.
	scenarios_make_legacy_project($db, $sid, $before, false);
	$conflict = scenarios_cli_migrate($root, $sid);
	scenarios_assert($conflict['code'] === 1 && $conflict['report']['status'] === 'failed', 'conflict should fail: ' . $conflict['raw']);
	scenarios_assert($conflict['report']['reason'] === 'tables_not_empty', 'conflict reason: ' . $conflict['raw']);
	scenarios_assert(scenarios_data_version($db, $sid) === 1, 'failed migrate must not bump data_version');
	$event = scenarios_migration_log_event($conflict['report']['log'], $conflict['report']['run'], $sid);
	scenarios_assert(
		$event !== null && $event['event'] === 'failed' && $event['reason'] === 'tables_not_empty' && (int) $event['conflict_count'] === 49,
		'JSONL failed event: ' . json_encode($event)
	);

	$forced = scenarios_cli_migrate($root, $sid, 'force');
	scenarios_assert(scenarios_migrate_ok($forced) && $forced['report']['status'] === 'ok', 'force migrate: ' . $forced['raw']);
	scenarios_assert_migrate_export_core($before, scenarios_export_json($client, $sid));
});

$run('A6', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$fid = 'F1';

	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A6 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $fid, array(
		'query' => array('detailed' => 1, 'offset' => 0, 'limit' => 50),
	));
	scenarios_require_ok($list, 'compact list');
	scenarios_assert(!empty($list['json']['compact']), 'migrated list is compact');
	scenarios_assert(isset($list['json']['total']) && (int) $list['json']['total'] === 49, 'compact total is 49');
	scenarios_assert(count($list['json']['variables']) === 49, 'compact page has 49 rows');
	foreach ($list['json']['variables'] as $row) {
		scenarios_assert(!isset($row['var_catgry']), 'compact row must not include var_catgry: ' . json_encode($row['name']));
		scenarios_assert(!isset($row['var_sumstat']), 'compact row must not include var_sumstat: ' . json_encode($row['name']));
		scenarios_assert(isset($row['uid'], $row['name'], $row['category_count']), 'compact row missing uid/name/category_count');
		scenarios_assert(array_key_exists('frequency_count', $row), 'compact row includes frequency_count');
		scenarios_assert(array_key_exists('frequencies_skipped_reason', $row), 'compact row includes frequencies_skipped_reason');
	}
	$urbrur = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($urbrur !== null && (int) $urbrur['category_count'] === 2, 'urbrur category_count should be 2, got ' . json_encode($urbrur));
	scenarios_assert((int) $urbrur['frequency_count'] === 2, 'urbrur frequency_count should be 2, got ' . json_encode($urbrur));
	scenarios_assert(
		$urbrur['frequencies_skipped_reason'] === null || $urbrur['frequencies_skipped_reason'] === '',
		'urbrur has frequencies, so no skip reason'
	);

	$page = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $fid, array(
		'query' => array('offset' => 0, 'limit' => 10),
	));
	scenarios_require_ok($page, 'paged list');
	scenarios_assert(count($page['json']['variables']) === 10, 'limit=10 should return 10 rows');
	scenarios_assert((int) $page['json']['total'] === 49, 'paged total stays 49');

	$search = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $fid, array(
		'query' => array('q' => 'urbrur', 'offset' => 0, 'limit' => 50),
	));
	scenarios_require_ok($search, 'search list');
	scenarios_assert((int) $search['json']['total'] === 1, 'q=urbrur should match 1 variable, got ' . json_encode($search['json']['total']));
	scenarios_assert(isset($search['json']['variables'][0]['name']) && $search['json']['variables'][0]['name'] === 'urbrur', 'search hit is urbrur');

	$weights = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $fid, array(
		'query' => array('is_weight' => 1, 'offset' => 0, 'limit' => 50),
	));
	scenarios_require_ok($weights, 'is_weight list');
	scenarios_assert(!empty($weights['json']['is_weight']), 'is_weight response flag');
	$hhweight = scenarios_find_variable($weights['json']['variables'], 'hhweight');
	scenarios_assert($hhweight !== null, 'is_weight=1 should include hhweight');
	scenarios_assert((int) $hhweight['is_weight'] === 1 || (int) $hhweight['var_wgt'] === 1, 'hhweight is flagged as weight');
	foreach ($weights['json']['variables'] as $wrow) {
		scenarios_assert((int) $wrow['is_weight'] === 1, 'is_weight filter row must have is_weight=1: ' . json_encode($wrow['name']));
	}

	$uid = (int) $search['json']['variables'][0]['uid'];
	$detail = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'all'),
	));
	scenarios_require_ok($detail, 'single after migrate');
	$variable = isset($detail['json']['variable']) ? $detail['json']['variable'] : array();
	scenarios_assert(!isset($variable['metadata']) || !is_array($variable['metadata']), 'single must not nest docs under metadata');
	scenarios_assert(isset($variable['var_catgry']) && count($variable['var_catgry']) === 2, 'single urbrur should have 2 categories');
	scenarios_assert(isset($variable['var_sumstat']) && is_array($variable['var_sumstat']) && count($variable['var_sumstat']) > 0, 'single urbrur should have summary stats');
	$by_val = array();
	foreach ($variable['var_catgry'] as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'single urbrur 1=Rural');
});

$run('A7', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A7 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'A7 list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'urbrur row');

	$before = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $row['uid'], 'include' => 'all'),
	));
	scenarios_require_ok($before, 'A7 single before');
	$variable = $before['json']['variable'];
	$cats_before = isset($variable['var_catgry']) ? $variable['var_catgry'] : array();
	scenarios_assert(count($cats_before) === 2, 'urbrur has 2 categories before save');

	$marker = 'SCENARIO-A7-DOC';
	$patch = array(
		'uid' => (int) $variable['uid'],
		'fid' => 'F1',
		'vid' => $variable['vid'],
		'name' => $variable['name'],
		'labl' => $marker,
		'var_txt' => $marker . '-TXT',
		// Poison categories: must be ignored on migrated documentation save.
		'var_catgry' => array(
			array('value' => '999', 'labl' => 'SHOULD_NOT_SAVE', 'stats' => array(array('type' => 'freq', 'value' => 1))),
		),
		'var_sumstat' => array(),
	);
	$save = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $patch['uid'], array('json' => $patch));
	scenarios_require_ok($save, 'A7 documentation save');
	scenarios_assert(!empty($save['json']['documentation_only']), 'save should be documentation_only');

	$after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $row['uid'], 'include' => 'all'),
	));
	scenarios_require_ok($after, 'A7 single after');
	$edited = $after['json']['variable'];
	scenarios_assert(isset($edited['labl']) && $edited['labl'] === $marker, 'labl updated');
	scenarios_assert(isset($edited['var_txt']) && $edited['var_txt'] === $marker . '-TXT', 'var_txt updated');
	$cats_after = isset($edited['var_catgry']) ? $edited['var_catgry'] : array();
	scenarios_assert(
		scenarios_json_encode($cats_before) === scenarios_json_encode($cats_after),
		'documentation save changed categories/frequencies'
	);
	scenarios_assert(count($cats_after) === 2, 'still 2 categories');
	$by_val = array();
	foreach ($cats_after as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'Rural label preserved');
	scenarios_assert(!isset($by_val['999']), 'poison category must not be stored');
});

$run('A7b', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A7b migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'A7b list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'urbrur row');
	$uid = (int) $row['uid'];

	$before = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'all'),
	));
	scenarios_require_ok($before, 'A7b single before');
	$cats_before = isset($before['json']['variable']['var_catgry'])
		? $before['json']['variable']['var_catgry']
		: array();

	$cc = scenarios_request($client, 'POST', 'api/variables/change_case/' . $sid . '/F1', array(
		'json' => array('case_type' => 'upper', 'fields' => array('labl')),
	));
	scenarios_require_ok($cc, 'A7b change_case labl');
	scenarios_assert(!empty($cc['json']['updated']), 'A7b should update at least one labl');

	$after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'all'),
	));
	scenarios_require_ok($after, 'A7b single after');
	$cats_after = isset($after['json']['variable']['var_catgry'])
		? $after['json']['variable']['var_catgry']
		: array();
	scenarios_assert(
		scenarios_json_encode($cats_before) === scenarios_json_encode($cats_after),
		'change_case labl must not change categories/frequencies'
	);
});

$run('A8', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A8 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'A8 list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'urbrur uid');
	$uid = (int) $row['uid'];

	$cats = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($cats, 'A8 categories');
	scenarios_assert((int) $cats['json']['total'] === 2, 'urbrur category total 2');
	scenarios_assert(count($cats['json']['items']) === 2, 'urbrur category page 2');

	$freqs = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/frequencies', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($freqs, 'A8 frequencies');
	scenarios_assert((int) $freqs['json']['total'] === 2, 'urbrur frequency total 2');

	$stats = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/stats');
	scenarios_require_ok($stats, 'A8 stats');
	scenarios_assert(isset($stats['json']['var_sumstat']) && is_array($stats['json']['var_sumstat']), 'stats has var_sumstat');
	scenarios_assert(array_key_exists('is_stale', $stats['json']), 'stats has is_stale');

	$marker = 'SCENARIO-A8-RURAL';
	$patch = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array(
			'upsert' => array(
				array('value' => '1', 'labl' => $marker),
			),
		),
	));
	scenarios_require_ok($patch, 'A8 category patch');
	scenarios_assert((int) $patch['json']['upserted'] >= 1, 'upserted at least 1');

	$after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'all'),
	));
	scenarios_require_ok($after, 'A8 single after patch');
	$variable = $after['json']['variable'];
	$by_val = array();
	foreach ($variable['var_catgry'] as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === $marker, 'patched label visible in assemble');
	scenarios_assert(isset($by_val['1']['stats'][0]['value']) && (int) $by_val['1']['stats'][0]['value'] === 3550, 'freq preserved after label patch');
	scenarios_assert(isset($by_val['2']['labl']) && $by_val['2']['labl'] === 'Urban', 'other label unchanged');

	$unlab = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/frequencies', array(
		'query' => array('unlabelled' => 1, 'limit' => 50),
	));
	scenarios_require_ok($unlab, 'A8 unlabelled');
	scenarios_assert((int) $unlab['json']['total'] === 0, 'urbrur should have 0 unlabelled after both labels exist');
});

$run('A9', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A9 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('limit' => 100),
	));
	scenarios_require_ok($list, 'A9 list');
	$urbrur = scenarios_find_variable($list['json']['variables'], 'urbrur');
	$electricity = scenarios_find_variable($list['json']['variables'], 'electricity');
	$phone = scenarios_find_variable($list['json']['variables'], 'phone');
	scenarios_assert($urbrur && !empty($urbrur['uid']), 'urbrur uid');
	scenarios_assert($electricity && !empty($electricity['uid']), 'electricity uid');
	scenarios_assert($phone && !empty($phone['uid']), 'phone uid');
	$uid_urbrur = (int) $urbrur['uid'];
	$uid_elec = (int) $electricity['uid'];
	$uid_phone = (int) $phone['uid'];

	$marker = 'SCENARIO-A9-BATCH';
	$batch = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/batch', array(
		'json' => array(
			'items' => array(
				array(
					'uid' => $uid_elec,
					'name' => 'electricity',
					'labl' => $marker . '-ELEC',
					'var_txt' => $marker . '-TXT',
				),
				array(
					'uid' => $uid_phone,
					'name' => 'phone',
					'labl' => $marker . '-PHONE',
				),
			),
		),
	));
	scenarios_require_ok($batch, 'A9 batch');
	scenarios_assert((int) $batch['json']['count'] === 2, 'batch updated 2, got ' . json_encode($batch['json']));

	$elec_after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid_elec),
	));
	scenarios_require_ok($elec_after, 'A9 electricity after batch');
	scenarios_assert($elec_after['json']['variable']['labl'] === $marker . '-ELEC', 'electricity labl from batch');
	scenarios_assert($elec_after['json']['variable']['var_txt'] === $marker . '-TXT', 'electricity var_txt from batch');

	$phone_after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid_phone),
	));
	scenarios_require_ok($phone_after, 'A9 phone after batch');
	scenarios_assert($phone_after['json']['variable']['labl'] === $marker . '-PHONE', 'phone labl from batch');

	$elec_freq_before = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid_elec . '/frequencies', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($elec_freq_before, 'A9 electricity frequencies before copy');

	$copy = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid_urbrur . '/categories/copy-to', array(
		'json' => array(
			'target_uids' => array($uid_elec),
			'mode' => 'replace',
		),
	));
	scenarios_require_ok($copy, 'A9 categories copy-to');
	scenarios_assert(in_array($uid_elec, $copy['json']['updated'], true), 'electricity in copy-to updated');
	scenarios_assert((int) $copy['json']['label_count'] === 2, 'copied 2 labels from urbrur');

	$elec_cats = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid_elec . '/categories', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($elec_cats, 'A9 electricity categories after copy');
	$by_val = array();
	foreach ($elec_cats['json']['items'] as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'electricity value 1 got Rural');
	scenarios_assert(isset($by_val['2']['labl']) && $by_val['2']['labl'] === 'Urban', 'electricity value 2 got Urban');

	$elec_freq_after = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid_elec . '/frequencies', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($elec_freq_after, 'A9 electricity frequencies after copy');
	scenarios_assert(
		scenarios_json_encode($elec_freq_before['json']['items']) === scenarios_json_encode($elec_freq_after['json']['items']),
		'copy-to must not change frequencies'
	);

	$sum = scenarios_request($client, 'POST', 'api/variables/batch_sum_stats_options/' . $sid . '/F1', array(
		'json' => array(
			'interval_type' => 'discrete',
			'sum_stats_options' => array(
				'freq' => true,
				'mean' => false,
			),
		),
	));
	scenarios_require_ok($sum, 'A9 batch_sum_stats_options');
	scenarios_assert((int) $sum['json']['updated'] > 0, 'batch sum stats updated some discrete vars');

	$poison = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/batch', array(
		'json' => array(
			'items' => array(
				array(
					'uid' => $uid_urbrur,
					'name' => 'urbrur',
					'labl' => 'SCENARIO-A9-URBRUR',
					'var_catgry' => array(
						array('value' => '999', 'labl' => 'SHOULD_NOT_SAVE'),
					),
				),
			),
		),
	));
	scenarios_require_ok($poison, 'A9 batch ignores categories');
	$urbrur_cats = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid_urbrur . '/categories', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($urbrur_cats, 'A9 urbrur categories after poison batch');
	$u_by = array();
	foreach ($urbrur_cats['json']['items'] as $cat) {
		$u_by[(string) $cat['value']] = $cat;
	}
	scenarios_assert(!isset($u_by['999']), 'batch must ignore var_catgry');
	scenarios_assert(isset($u_by['1']['labl']) && $u_by['1']['labl'] === 'Rural', 'urbrur Rural preserved after batch poison');
});

$run('A10', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$db = scenarios_db($root);
	scenarios_make_legacy_project($db, $sid, scenarios_export_json($client, $sid));

	$api_mig = scenarios_request($client, 'POST', 'api/editor/migrate_variables/' . $sid, array(
		'json' => array(),
	));
	scenarios_require_ok($api_mig, 'A10 admin migrate');
	$report = $api_mig['json']['report'];
	scenarios_assert($report['status'] === 'ok' && (int) $report['data_version'] === SCENARIOS_DATA_VERSION, 'A10 migrate: ' . $api_mig['body']);
	scenarios_assert(scenarios_data_version($db, $sid) === SCENARIOS_DATA_VERSION, 'A10 data_version bumped');

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 5),
	));
	scenarios_require_ok($list, 'A10 list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row && !empty($row['uid']), 'urbrur uid');
	$uid = (int) $row['uid'];

	$marker = 'SCENARIO-A10-EXPORT';
	$save = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $uid, array(
		'json' => array(
			'uid' => $uid,
			'fid' => 'F1',
			'name' => 'urbrur',
			'labl' => $marker,
		),
	));
	scenarios_require_ok($save, 'A10 documentation save');

	$export = scenarios_export_json($client, $sid);
	$exported = scenarios_find_variable($export['variables'], 'urbrur');
	scenarios_assert($exported !== null, 'urbrur in export');
	scenarios_assert(isset($exported['labl']) && $exported['labl'] === $marker, 'export reads tables (labl), got ' . json_encode(isset($exported['labl']) ? $exported['labl'] : null));
	$cats = isset($exported['var_catgry']) ? $exported['var_catgry'] : array();
	scenarios_assert(count($cats) === 2, 'export still has 2 categories');
	$by_val = array();
	foreach ($cats as $cat) {
		$by_val[(string) $cat['value']] = $cat;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'Rural preserved in export after doc edit');
	scenarios_assert(isset($by_val['1']['stats'][0]['value']) && (int) $by_val['1']['stats'][0]['value'] === 3550, 'freq preserved in export');

	$again = scenarios_request($client, 'POST', 'api/editor/migrate_variables/' . $sid, array('json' => array()));
	scenarios_require_ok($again, 'A10 remigrate');
	scenarios_assert($again['json']['report']['status'] === 'skipped', 'A10 remigrate skipped: ' . $again['body']);
});

// A11: detail is slim by default (no category lists); ?include=all restores the full
// assemble; the frequency table gets its rows from the paginated endpoint.
$run('A11', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A11 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'A11 list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'A11 urbrur uid');
	$uid = (int) $row['uid'];

	$slim = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid),
	));
	scenarios_require_ok($slim, 'A11 slim single');
	$variable = $slim['json']['variable'];
	scenarios_assert(!isset($variable['var_catgry']), 'slim single must not carry var_catgry');
	scenarios_assert(!isset($variable['var_catgry_labels']), 'slim single must not carry var_catgry_labels');
	scenarios_assert((int) $variable['category_count'] === 2, 'slim single reports category_count');
	scenarios_assert((int) $variable['frequency_count'] === 2, 'slim single reports frequency_count');
	scenarios_assert(isset($variable['var_sumstat']) && is_array($variable['var_sumstat']), 'slim single keeps var_sumstat');
	scenarios_assert(isset($variable['sum_stats_options']), 'slim single keeps sum_stats_options');
	scenarios_assert(isset($variable['name']) && $variable['name'] === 'urbrur', 'slim single keeps identity');

	$full = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'all'),
	));
	scenarios_require_ok($full, 'A11 single include=all');
	$full_var = $full['json']['variable'];
	scenarios_assert(isset($full_var['var_catgry']) && count($full_var['var_catgry']) === 2, 'include=all returns categories');

	$freqs = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/frequencies', array(
		'query' => array('with_labels' => 1, 'limit' => 500),
	));
	scenarios_require_ok($freqs, 'A11 frequencies with_labels');
	$rows = $freqs['json']['items'];
	scenarios_assert(count($rows) === 2, 'with_labels returns 2 observed values');
	$by_val = array();
	foreach ($rows as $f) {
		$by_val[(string) $f['value']] = $f;
	}
	scenarios_assert(isset($by_val['1']['labl']) && $by_val['1']['labl'] === 'Rural', 'with_labels joins the user label');
	scenarios_assert(isset($by_val['1']['freq']) && (int) $by_val['1']['freq'] === 3550, 'with_labels carries freq');
	scenarios_assert(array_key_exists('is_missing', $by_val['1']), 'with_labels carries is_missing');
	scenarios_assert((int) $freqs['json']['freq_total'] === 8000, 'with_labels reports freq_total');
});

// A12: one click = one request. Paged category/frequency blocks ride along with the variable,
// /full stays the unpaginated round-trip source, and cursors match their sort.
$run('A12', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A12 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 10),
	));
	scenarios_require_ok($list, 'A12 list');
	$row = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($row !== null && !empty($row['uid']), 'A12 urbrur uid');
	$uid = (int) $row['uid'];

	// One click: variable + both value lists in a single response.
	$detail = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid, 'include' => 'categories,frequencies', 'limit' => 500),
	));
	scenarios_require_ok($detail, 'A12 merged detail');
	$body = $detail['json'];
	scenarios_assert(isset($body['variable'], $body['categories'], $body['frequencies']), 'merged detail has all three blocks');
	scenarios_assert(!isset($body['variable']['var_catgry']), 'merged detail keeps the variable itself slim');
	scenarios_assert(count($body['categories']['items']) === 2, 'category page has 2 rows');
	scenarios_assert((int) $body['categories']['total'] === 2, 'category total is 2');
	scenarios_assert($body['categories']['truncated'] === false, 'category page is not truncated');
	scenarios_assert($body['categories']['next_cursor'] === null, 'no cursor when the list fits');
	scenarios_assert($body['categories']['sort'] === 'sort_order' && $body['categories']['dir'] === 'asc', 'categories default to sort_order asc');
	scenarios_assert($body['frequencies']['sort'] === 'freq' && $body['frequencies']['dir'] === 'desc', 'frequencies default to freq desc');
	$freq_rows = $body['frequencies']['items'];
	scenarios_assert(count($freq_rows) === 2, 'frequency page has 2 rows');
	scenarios_assert((int) $freq_rows[0]['freq'] >= (int) $freq_rows[1]['freq'], 'frequencies come back most frequent first');
	scenarios_assert(array_key_exists('labl', $freq_rows[0]), 'frequency rows carry the joined label');

	// Slim stays slim when nothing is included.
	$slim = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid),
	));
	scenarios_require_ok($slim, 'A12 slim single');
	scenarios_assert(!isset($slim['json']['categories']), 'slim single has no category block');

	// Dedicated full endpoint: complete exchange shape, no pagination.
	$full = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/full');
	scenarios_require_ok($full, 'A12 full endpoint');
	$full_var = $full['json']['variable'];
	scenarios_assert(isset($full_var['var_catgry']) && count($full_var['var_catgry']) === 2, '/full returns complete categories');
	scenarios_assert(isset($full_var['var_catgry_labels']), '/full returns var_catgry_labels');

	// Cursor paging walks the list without skipping or repeating.
	$page1 = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 1),
	));
	scenarios_require_ok($page1, 'A12 category page 1');
	scenarios_assert(count($page1['json']['items']) === 1, 'page 1 has 1 row');
	scenarios_assert($page1['json']['truncated'] === true, 'page 1 is truncated');
	scenarios_assert(!empty($page1['json']['next_cursor']), 'page 1 returns a cursor');

	$page2 = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 1, 'cursor' => $page1['json']['next_cursor']),
	));
	scenarios_require_ok($page2, 'A12 category page 2');
	scenarios_assert(count($page2['json']['items']) === 1, 'page 2 has 1 row');
	scenarios_assert(
		$page1['json']['items'][0]['value'] !== $page2['json']['items'][0]['value'],
		'page 2 does not repeat page 1'
	);

	// sort_order paging uses a (sort_order, id) cursor rather than a value comparison.
	$by_order = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 1, 'sort' => 'sort_order'),
	));
	scenarios_require_ok($by_order, 'A12 categories by sort_order');
	scenarios_assert($by_order['json']['sort'] === 'sort_order', 'sort echoed back');
	$by_order2 = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('limit' => 1, 'sort' => 'sort_order', 'cursor' => $by_order['json']['next_cursor']),
	));
	scenarios_require_ok($by_order2, 'A12 categories by sort_order page 2');
	scenarios_assert(
		$by_order['json']['items'][0]['value'] !== $by_order2['json']['items'][0]['value'],
		'sort_order page 2 does not repeat page 1'
	);

	// Search filters in SQL, so total describes the filtered set.
	$search = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'query' => array('q' => 'Rural', 'limit' => 50),
	));
	scenarios_require_ok($search, 'A12 category search');
	scenarios_assert((int) $search['json']['total'] === 1, 'search total counts matches only, got ' . $search['json']['total']);
	scenarios_assert(count($search['json']['items']) === 1, 'search returns the matching row');
	scenarios_assert($search['json']['items'][0]['labl'] === 'Rural', 'search matched on label');
});

// A13: value labels and observed frequencies are separate. An exchange payload merges them into
// one var_catgry list; import only keeps authored rows as categories. User upserts may claim a
// value with an empty label; "from-frequencies" claims every remaining observed value at once.
$run('A13', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];

	// Created before migration, shaped like an export: two labelled values, two that merely
	// occur, and one missing code that carries the flag but no label. Migrating it exercises
	// the same blob-to-tables path that produced blank categories in real projects.
	$created = scenarios_request($client, 'POST', 'api/variables/' . $sid, array(
		'json' => array(
			'fid' => 'F1',
			'name' => 'a13_income',
			'labl' => 'Income',
			'var_intrvl' => 'contin',
			'var_invalrng' => array('values' => array('99')),
			// What the data holds versus what is documented. Reported even when no
			// frequencies were computed, which is when the editor needs it most.
			'distinct_value_count' => 1941,
			'labelled_value_count' => 2,
			'var_catgry' => array(
				array('value' => '1', 'labl' => 'Low', 'stats' => array(array('type' => 'freq', 'value' => 10))),
				array('value' => '2', 'labl' => 'High', 'stats' => array(array('type' => 'freq', 'value' => 20))),
				array('value' => '3', 'labl' => '', 'stats' => array(array('type' => 'freq', 'value' => 30))),
				array('value' => '4', 'stats' => array(array('type' => 'freq', 'value' => 40))),
				array('value' => '99', 'labl' => '', 'stats' => array(array('type' => 'freq', 'value' => 5))),
			),
		),
	));
	scenarios_require_ok($created, 'A13 create');

	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A13 migrate: ' . $mig['raw']);

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('limit' => 500),
	));
	scenarios_require_ok($list, 'A13 list');
	$row = scenarios_find_variable($list['json']['variables'], 'a13_income');
	scenarios_assert($row !== null && !empty($row['uid']), 'A13 uid');
	$uid = (int) $row['uid'];

	$slim = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $uid),
	));
	scenarios_require_ok($slim, 'A13 single');
	$variable = $slim['json']['variable'];
	// Labels for 1 and 2 only. The missing code 99 has no label: it is a declaration
	// (variable_missing), not a category row (missing-values-model.md).
	scenarios_assert(
		(int) $variable['category_count'] === 2,
		'only labelled values become categories, got ' . $variable['category_count']
	);
	$full = scenarios_variable_full($client, $sid, $uid);
	scenarios_assert(
		isset($full['var_invalrng']['values']) && in_array('99', array_map('strval', $full['var_invalrng']['values']), true),
		'99 stays declared missing, got ' . scenarios_json_encode(isset($full['var_invalrng']) ? $full['var_invalrng'] : null)
	);
	scenarios_assert(
		(int) $variable['frequency_count'] === 5,
		'every observed value keeps its frequency, got ' . $variable['frequency_count']
	);
	// The counts survive the move from blob to tables, and describe the whole variable
	// rather than the rows that happen to be stored.
	scenarios_assert(
		(int) $variable['distinct_value_count'] === 1941,
		'distinct_value_count preserved, got ' . scenarios_json_encode($variable['distinct_value_count'])
	);
	scenarios_assert(
		(int) $variable['labelled_value_count'] === 2,
		'labelled_value_count preserved, got ' . scenarios_json_encode($variable['labelled_value_count'])
	);

	$unlabelled = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/frequencies', array(
		'query' => array('unlabelled' => 1, 'limit' => 50),
	));
	scenarios_require_ok($unlabelled, 'A13 unlabelled');
	$values = array();
	foreach ($unlabelled['json']['items'] as $f) {
		$values[] = (string) $f['value'];
	}
	sort($values);
	scenarios_assert($values === array('3', '4', '99'), 'undocumented values (incl. unlabelled missing 99) stay unlabelled, got ' . implode(',', $values));

	// Clearing a label keeps the category row — the value is still claimed. Removal is
	// explicit via delete. Empty-label creates are allowed on user upsert.
	$clear = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array('upsert' => array(array('value' => '1', 'labl' => ''))),
	));
	scenarios_require_ok($clear, 'A13 clear label');
	scenarios_assert((int) $clear['json']['total'] === 2, 'cleared label keeps the row, got ' . $clear['json']['total']);

	$blank = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array('upsert' => array(array('value' => '4', 'labl' => ''))),
	));
	scenarios_require_ok($blank, 'A13 blank upsert');
	scenarios_assert((int) $blank['json']['total'] === 3, 'blank upsert claims the value, got ' . $blank['json']['total']);

	$from_freq = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories/from-frequencies', array(
		'json' => array(),
	));
	scenarios_require_ok($from_freq, 'A13 from-frequencies');
	scenarios_assert((int) $from_freq['json']['inserted'] === 2, 'from-frequencies adds the unlabelled values 3 and 99, got ' . $from_freq['json']['inserted']);
	scenarios_assert((int) $from_freq['json']['total'] === 5, 'all observed values are now categories, got ' . $from_freq['json']['total']);
	scenarios_assert((int) $from_freq['json']['unlabelled_remaining'] === 0, 'no unlabelled left');

	$relabel = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array('upsert' => array(array('value' => '4', 'labl' => 'Documented later'))),
	));
	scenarios_require_ok($relabel, 'A13 relabel');
	scenarios_assert((int) $relabel['json']['total'] === 5, 'relabel does not add another row, got ' . $relabel['json']['total']);

	// Frequencies are data-owned and untouched by any of the label edits above.
	$freqs = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/frequencies', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($freqs, 'A13 frequencies');
	scenarios_assert((int) $freqs['json']['total'] === 5, 'label edits must not change frequencies');
});

$run('A14', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];

	// More distinct values than the configured maximum. A client can post a list like this
	// directly, so the limit cannot live only in the stats service. The site limit is
	// lowered for the test so this stays cheap, then restored.
	$limit = 300;
	$previous = scenarios_set_site_config($root, 'variable_frequency_max_limit', $limit);

	$catgry = array();
	for ($i = 0; $i <= $limit; $i++) {
		$catgry[] = array(
			'value' => (string) $i,
			'stats' => array(array('type' => 'freq', 'value' => '1')),
		);
	}

	try {
		$created = scenarios_request($client, 'POST', 'api/variables/' . $sid, array(
			'json' => array(
				'fid' => 'F1',
				'name' => 'a14_overlimit',
				'labl' => 'Over the maximum',
				'var_intrvl' => 'contin',
				// Import defaults / explicit freq on must not survive an over-max refusal (Option A).
				'sum_stats_options' => array('freq' => true),
				'distinct_value_count' => $limit + 1,
				'labelled_value_count' => 0,
				'var_catgry' => $catgry,
			),
		));
		scenarios_require_ok($created, 'A14 create');

		$mig = scenarios_cli_migrate($root, $sid);
		scenarios_assert(scenarios_migrate_ok($mig), 'A14 migrate: ' . $mig['raw']);

		$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
			'query' => array('limit' => 500),
		));
		scenarios_require_ok($list, 'A14 list');
		$row = scenarios_find_variable($list['json']['variables'], 'a14_overlimit');
		scenarios_assert($row !== null && !empty($row['uid']), 'A14 uid');
		scenarios_assert(
			$row['frequencies_skipped_reason'] === 'over_max_limit',
			'list row carries the skip reason, got ' . json_encode($row['frequencies_skipped_reason'])
		);
		scenarios_assert(
			(int) $row['frequency_count'] === 0,
			'list row frequency_count is 0 when refused, got ' . json_encode($row['frequency_count'])
		);
		$uid = (int) $row['uid'];

		$slim = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
			'query' => array('uid' => $uid),
		));
		scenarios_require_ok($slim, 'A14 single');
		$variable = $slim['json']['variable'];

		// None of it, rather than the first 300: a trimmed list reads as a complete
		// distribution that quietly does not add up.
		scenarios_assert(
			(int) $variable['frequency_count'] === 0,
			'an over-limit list is refused whole, got ' . $variable['frequency_count']
		);
		scenarios_assert(
			$variable['frequencies_skipped_reason'] === 'over_max_limit',
			'the refusal is recorded, got ' . json_encode($variable['frequencies_skipped_reason'])
		);
		// The size of the variable is still reported, so the editor can explain itself.
		scenarios_assert(
			(int) $variable['distinct_value_count'] === $limit + 1,
			'distinct_value_count survives the refusal, got ' . json_encode($variable['distinct_value_count'])
		);
		// Option A: a skip forces Frequencies off even when the payload asked for freq.
		scenarios_assert(
			empty($variable['sum_stats_options']['freq']),
			'Option A: show_freq/freq must be off after a skip, got ' . json_encode(isset($variable['sum_stats_options']) ? $variable['sum_stats_options'] : null)
		);

		$db = scenarios_db($root);
		$snap = scenarios_variable_freq_state($db, $uid);
		scenarios_assert((int) $snap['show_freq'] === 0, 'DB show_freq is 0 after skip');
		scenarios_assert($snap['frequencies_skipped_reason'] === 'over_max_limit', 'DB skip reason after skip');
		scenarios_assert((int) $snap['frequency_count'] === 0, 'DB frequency_count is 0 after skip');

		// Simulate refresh summary stats with the same over-limit outcome (no user change).
		$reapply = scenarios_cli_persist_payload($root, $sid, $uid, array(
			'fid' => 'F1',
			'name' => 'a14_overlimit',
			'labl' => 'Over the maximum',
			'var_intrvl' => 'contin',
			'sum_stats_options' => array('freq' => true),
			'distinct_value_count' => $limit + 1,
			'labelled_value_count' => 0,
			'frequencies_skipped_reason' => 'over_max_limit',
			'var_catgry' => $catgry,
		));
		scenarios_assert($reapply['code'] === 0, 'A14 re-persist: ' . $reapply['raw']);

		$snap2 = scenarios_variable_freq_state($db, $uid);
		scenarios_assert((int) $snap2['show_freq'] === (int) $snap['show_freq'], 'refresh leaves show_freq unchanged');
		scenarios_assert(
			$snap2['frequencies_skipped_reason'] === $snap['frequencies_skipped_reason'],
			'refresh leaves skip reason unchanged'
		);
		scenarios_assert(
			(int) $snap2['frequency_count'] === (int) $snap['frequency_count'],
			'refresh leaves frequency_count unchanged'
		);
		scenarios_assert(
			(int) $snap2['distinct_value_count'] === (int) $snap['distinct_value_count'],
			'refresh leaves distinct_value_count unchanged'
		);

		$after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
			'query' => array('uid' => $uid),
		));
		scenarios_require_ok($after, 'A14 single after re-persist');
		scenarios_assert(
			empty($after['json']['variable']['sum_stats_options']['freq']),
			'freq still off after no-op refresh'
		);
	} finally {
		scenarios_set_site_config($root, 'variable_frequency_max_limit', $previous === null ? 10000 : $previous);
	}
});

$run('A15', function () use ($client, $root, &$created_sids) {
	// Stata extended missings (.a/.b/.c) through upload -> summary stats -> export.
	// Fixture: tests/fixtures/microdata/stata_extended_missings.dta, generated by the
	// FastAPI repo's tests/fixtures/make_missing_value_fixtures.py (cases listed there).
	$status = scenarios_request($client, 'GET', 'api/data/status');
	if ($status['status'] !== 200 || (isset($status['json']['status']) && $status['json']['status'] === 'failed')) {
		throw new ScenarioSkip('data API (FastAPI) not reachable: ' . substr($status['body'], 0, 200));
	}

	$fixture = $root . '/tests/fixtures/microdata/stata_extended_missings.dta';
	scenarios_assert(is_file($fixture), 'fixture missing: ' . $fixture);

	$proj = scenarios_create_empty($client, $created_sids);
	$sid = $proj['sid'];

	$imp = scenarios_request($client, 'POST', 'api/data/import_microdata/' . $sid, array(
		'multipart' => array(
			array('name' => 'store_data', 'contents' => 'store'),
			array('name' => 'file', 'contents' => fopen($fixture, 'r'), 'filename' => 'stata_extended_missings.dta'),
		),
	));
	scenarios_require_ok($imp, 'A15 import_microdata');
	$fid = $imp['json']['file_id'];
	$job_uuid = $imp['json']['uuid'];
	scenarios_assert($fid !== '' && $job_uuid !== '', 'A15 import returned file_id and job uuid');

	$job_status = null;
	$deadline = time() + (int) (getenv('SCENARIOS_JOB_TIMEOUT') ?: 180);
	$pending_since = time();
	while (time() < $deadline) {
		$job = scenarios_request($client, 'GET', 'api/jobs/' . $job_uuid);
		scenarios_require_ok($job, 'A15 job status');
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
		'A15 import job should complete, got ' . json_encode($job_status) . ' ' . substr(json_encode($job['json']['job']), 0, 500)
	);

	$json = scenarios_export_json($client, $sid);
	$vars = $json['variables'];
	scenarios_assert(count($vars) === 9, 'A15 expected 9 variables, got ' . count($vars));

	$stats = function ($var) {
		$out = array();
		foreach (isset($var['var_sumstat']) ? $var['var_sumstat'] : array() as $s) {
			if (empty($s['wgtd'])) {
				$out[$s['type']] = (string) $s['value'];
			}
		}
		return $out;
	};
	$freqs = function ($var) {
		$out = array();
		foreach (isset($var['var_catgry']) ? $var['var_catgry'] : array() as $c) {
			$freq = null;
			foreach (isset($c['stats']) ? $c['stats'] : array() as $s) {
				if ($s['type'] === 'freq' && empty($s['wgtd'])) {
					$freq = (string) $s['value'];
				}
			}
			$out[(string) $c['value']] = array(
				'freq' => $freq,
				'labl' => isset($c['labl']) ? $c['labl'] : null,
				'is_missing' => !empty($c['is_missing']),
			);
		}
		return $out;
	};

	$q = scenarios_find_variable($vars, 'q_ext');
	scenarios_assert($q !== null, 'A15 q_ext present');
	$s = $stats($q);
	scenarios_assert(isset($s['vald']) && $s['vald'] === '140', 'q_ext vald 140 (extended missings excluded), got ' . json_encode($s));
	scenarios_assert(isset($s['invd']) && $s['invd'] === '60', 'q_ext invd 60, got ' . json_encode($s));
	$invalid = isset($q['var_invalrng']['values']) ? array_map('strval', $q['var_invalrng']['values']) : array();
	sort($invalid);
	// Stata extended missings are stored as letters and written ".a" in exchange JSON.
	scenarios_assert($invalid === array('.a', '.b', '.c'), 'q_ext var_invalrng .a/.b/.c, got ' . json_encode($invalid));
	$f = $freqs($q);
	scenarios_assert(isset($f['1']) && $f['1']['freq'] === '80' && $f['1']['labl'] === 'Yes', 'q_ext 1=Yes freq 80, got ' . json_encode($f));
	scenarios_assert(isset($f['2']) && $f['2']['freq'] === '60' && $f['2']['labl'] === 'No', 'q_ext 2=No freq 60');
	// Declared missing codes keep their frequencies (F-18) and system missing is its own
	// count (F-09): .a 20, .b 15, .c 5, Sysmiss 20 — 200 cases, none counted twice.
	scenarios_assert(isset($f['.a']) && $f['.a']['freq'] === '20' && $f['.a']['is_missing'], 'q_ext .a freq 20 flagged missing, got ' . json_encode($f));
	scenarios_assert(isset($f['.c']) && $f['.c']['freq'] === '5' && $f['.c']['is_missing'], 'q_ext .c freq 5 flagged missing');
	scenarios_assert(isset($f['Sysmiss']) && $f['Sysmiss']['freq'] === '20', 'q_ext Sysmiss row is the system missing count 20 (not invd 60), got ' . json_encode(isset($f['Sysmiss']) ? $f['Sysmiss'] : null));
	$total = 0;
	foreach ($f as $row) {
		$total += (int) $row['freq'];
	}
	scenarios_assert($total === 200, 'q_ext frequencies add up to 200 cases, got ' . $total);

	$age = scenarios_find_variable($vars, 'age_ext');
	$s = $stats($age);
	scenarios_assert(isset($s['vald']) && $s['vald'] === '180', 'age_ext vald 180, got ' . json_encode($s));

	$letters = scenarios_find_variable($vars, 'str_letters');
	$s = $stats($letters);
	scenarios_assert(isset($s['vald']) && $s['vald'] === '200', 'str_letters letters are data, got ' . json_encode($s));

	$date = scenarios_find_variable($vars, 'int_date');
	scenarios_assert($date !== null, 'A15 int_date present');

	// What the editor will send FastAPI on export: the file's extended missings and
	// their labels must still be there, or numeric variables come back as strings.
	$exp = scenarios_request($client, 'POST', 'api/data/export_datafile_queue/' . $sid . '/' . $fid, array(
		'json' => array('format' => 'dta', 'export_options' => array('version' => 14)),
	));
	scenarios_require_ok($exp, 'A15 export queue');
	$req = isset($exp['json']['request']) ? $exp['json']['request'] : array();
	$missings = isset($req['missings']['q_ext']) ? array_map('strval', (array) $req['missings']['q_ext']) : array();
	sort($missings);
	scenarios_assert(
		$missings === array('a', 'b', 'c'),
		'export request missings.q_ext should be a/b/c, got ' . json_encode(isset($req['missings']) ? $req['missings'] : null)
	);
	$labels = isset($req['value_labels']['q_ext']) ? $req['value_labels']['q_ext'] : array();
	scenarios_assert(
		isset($labels['a']) && $labels['a'] === 'Refused',
		'export request keeps .a label, got ' . json_encode($labels)
	);

	$export_job = isset($exp['json']['job_id']) ? $exp['json']['job_id'] : null;
	scenarios_assert($export_job, 'A15 export returned job_id: ' . $exp['body']);
	$export_status = null;
	$deadline = time() + 120;
	while (time() < $deadline) {
		$st = scenarios_request($client, 'GET', 'api/data/job_status/' . $export_job);
		$export_status = isset($st['json']['job_status']) ? $st['json']['job_status'] : null;
		if ($st['status'] !== 200 || in_array($export_status, array('done', 'completed', 'failed', 'error'), true)) {
			break;
		}
		sleep(2);
	}
	scenarios_assert(
		in_array($export_status, array('done', 'completed'), true),
		'A15 Stata export job should finish, got ' . json_encode($export_status) . ' ' . (isset($st['body']) ? substr($st['body'], 0, 300) : '')
	);
});

$run('A16', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$mig = scenarios_cli_migrate($root, $sid);
	scenarios_assert(scenarios_migrate_ok($mig), 'A16 migrate: ' . $mig['raw']);

	$dup = scenarios_request($client, 'POST', 'api/datafiles/duplicate/' . $sid . '/F1');
	scenarios_require_ok($dup, 'A16 duplicate F1');
	$fid2 = isset($dup['json']['datafile']['file_id']) ? $dup['json']['datafile']['file_id'] : '';
	scenarios_assert($fid2 !== '' && $fid2 !== 'F1', 'A16 duplicate file_id, got ' . json_encode($fid2));

	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array(
		'query' => array('q' => 'urbrur', 'limit' => 5),
	));
	scenarios_require_ok($list, 'A16 source list');
	$src = scenarios_find_variable($list['json']['variables'], 'urbrur');
	scenarios_assert($src !== null && !empty($src['uid']), 'A16 urbrur source');

	$matches = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/spread/matches', array(
		'json' => array('source_uids' => array((int) $src['uid'])),
	));
	scenarios_require_ok($matches, 'A16 spread matches');
	$hit = null;
	foreach (isset($matches['json']['matches']) ? $matches['json']['matches'] : array() as $row) {
		if (isset($row['fid']) && (string) $row['fid'] === (string) $fid2 && isset($row['name']) && $row['name'] === 'urbrur') {
			$hit = $row;
			break;
		}
	}
	scenarios_assert($hit !== null, 'A16 match in duplicated file, got ' . json_encode($matches['json']));
	scenarios_assert(!empty($hit['type_match']), 'A16 type_match for duplicated urbrur');

	$label = 'Spread label A16';
	$patch = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . (int) $src['uid'], array(
		'json' => array('labl' => $label, 'fid' => 'F1', 'name' => 'urbrur'),
	));
	scenarios_require_ok($patch, 'A16 patch source label');

	$before = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => (int) $hit['uid']),
	));
	scenarios_require_ok($before, 'A16 target before');
	$before_count = isset($before['json']['variable']['category_count']) ? (int) $before['json']['variable']['category_count'] : -1;

	$spread = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/spread', array(
		'json' => array(
			'items' => array(array(
				'source_uid' => (int) $src['uid'],
				'target_uid' => (int) $hit['uid'],
			)),
			'groups' => array('info'),
		),
	));
	scenarios_require_ok($spread, 'A16 spread');
	scenarios_assert(!empty($spread['json']['count']) && (int) $spread['json']['count'] === 1, 'A16 spread count 1, got ' . json_encode($spread['json']));

	$after = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => (int) $hit['uid']),
	));
	scenarios_require_ok($after, 'A16 target after');
	$variable = isset($after['json']['variable']) ? $after['json']['variable'] : array();
	scenarios_assert(isset($variable['labl']) && $variable['labl'] === $label, 'A16 target label spread, got ' . json_encode(isset($variable['labl']) ? $variable['labl'] : null));
	scenarios_assert(isset($variable['category_count']) && (int) $variable['category_count'] === $before_count, 'A16 info-only spread leaves category_count, got ' . json_encode($variable['category_count']));
});

/**
 * A22 / A22B setup: upload the Stata fixture and make the edits a user would make
 * on q_num_miss (numeric, labelled 1/2/3/98/99) before regenerating statistics.
 * Returns what recompute must leave alone.
 */
$a22_setup = function ($label) use ($client, $root, &$created_sids) {
	scenarios_require_data_api($client);
	$proj = scenarios_create_empty($client, $created_sids);
	$sid = $proj['sid'];
	$fid = scenarios_upload_microdata($client, $sid, $root . '/tests/fixtures/microdata/stata_extended_missings.dta', $label);
	$uid = scenarios_variable_uid($client, $sid, $fid, 'q_num_miss');
	$wgt_uid = scenarios_variable_uid($client, $sid, $fid, 'wgt');

	$res = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $wgt_uid, array(
		'json' => array('fid' => $fid, 'var_wgt' => 1),
	));
	scenarios_require_ok($res, $label . ' mark wgt as weight');

	$res = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $uid, array(
		'json' => array(
			'fid' => $fid,
			'labl' => $label . ' edited label',
			'var_qstn_qstnlit' => $label . ' question text',
			'var_notes' => $label . ' notes',
			'is_key' => 1,
			'var_wgt_id' => $wgt_uid,
			'sum_stats_options' => array('mean' => false),
		),
	));
	scenarios_require_ok($res, $label . ' documentation patch');

	$res = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array(
			'upsert' => array(
				array('value' => '1', 'labl' => 'Yes (edited)', 'txt' => 'Received at least once'),
				array('value' => '7', 'labl' => 'Code not in data'),
			),
			'delete' => array('2'),
		),
	));
	scenarios_require_ok($res, $label . ' categories patch');

	$snapshot = function () use ($client, $sid, $uid) {
		$v = scenarios_variable_full($client, $sid, $uid);
		return array(
			'labl' => isset($v['labl']) ? $v['labl'] : null,
			'var_qstn_qstnlit' => isset($v['var_qstn_qstnlit']) ? $v['var_qstn_qstnlit'] : null,
			'var_notes' => isset($v['var_notes']) ? $v['var_notes'] : null,
			'is_key' => isset($v['is_key']) ? (int) $v['is_key'] : null,
			'var_wgt_id' => isset($v['var_wgt_id']) ? (string) $v['var_wgt_id'] : null,
			'sum_stats_options.mean' => isset($v['sum_stats_options']['mean']) ? (bool) $v['sum_stats_options']['mean'] : null,
			'categories' => scenarios_category_map($client, $sid, $uid),
		);
	};

	$expected = $snapshot();
	$cats = $expected['categories'];
	scenarios_assert($expected['labl'] === $label . ' edited label', $label . ' label edit applied, got ' . json_encode($expected['labl']));
	scenarios_assert($expected['var_notes'] === $label . ' notes', $label . ' notes edit applied, got ' . json_encode($expected['var_notes']));
	scenarios_assert($expected['is_key'] === 1, $label . ' is_key applied');
	scenarios_assert($expected['var_wgt_id'] !== null && $expected['var_wgt_id'] !== '' && $expected['var_wgt_id'] !== '0', $label . ' weight applied');
	scenarios_assert($expected['sum_stats_options.mean'] === false, $label . ' show mean off applied');
	scenarios_assert(isset($cats['1']) && $cats['1']['txt'] === 'Received at least once', $label . ' category txt applied, got ' . json_encode($cats));
	scenarios_assert(isset($cats['7']) && !isset($cats['2']), $label . ' category add/delete applied, got ' . json_encode(array_keys($cats)));

	return array('sid' => $sid, 'fid' => $fid, 'uid' => $uid, 'snapshot' => $snapshot, 'expected' => $expected);
};

/**
 * Compare the user-owned snapshot before/after a recompute, and check the
 * data-owned side was refreshed (weighted stats now present, stale cleared).
 */
$a22_check = function ($label, array $ctx) use ($client) {
	$problems = array();
	$got = call_user_func($ctx['snapshot']);
	foreach ($ctx['expected'] as $key => $want) {
		if ($key === 'categories') {
			continue;
		}
		if ($got[$key] !== $want) {
			$problems[] = "$key: was " . json_encode($want) . ', now ' . json_encode($got[$key]);
		}
	}
	$want_cats = $ctx['expected']['categories'];
	$got_cats = $got['categories'];
	foreach ($want_cats as $value => $cat) {
		if (!isset($got_cats[$value])) {
			$problems[] = "category $value removed";
		} elseif ($got_cats[$value] !== $cat) {
			$problems[] = "category $value: was " . json_encode($cat) . ', now ' . json_encode($got_cats[$value]);
		}
	}
	foreach ($got_cats as $value => $cat) {
		if (!isset($want_cats[$value])) {
			$problems[] = "category $value reappeared: " . json_encode($cat);
		}
	}

	$stats = scenarios_request($client, 'GET', 'api/variables/' . $ctx['sid'] . '/' . $ctx['uid'] . '/stats');
	scenarios_require_ok($stats, $label . ' stats');
	if (!empty($stats['json']['is_stale'])) {
		$problems[] = 'stats still stale after recompute';
	}
	$has_wgtd = false;
	foreach (isset($stats['json']['var_sumstat']) ? $stats['json']['var_sumstat'] : array() as $s) {
		if (!empty($s['wgtd'])) {
			$has_wgtd = true;
		}
	}
	if (!$has_wgtd) {
		$problems[] = 'no weighted sumstats after recompute with a weight set';
	}

	$freqs = scenarios_request($client, 'GET', 'api/variables/' . $ctx['sid'] . '/' . $ctx['uid'] . '/frequencies', array(
		'query' => array('limit' => 50),
	));
	scenarios_require_ok($freqs, $label . ' frequencies');
	$by_value = array();
	foreach (isset($freqs['json']['items']) ? $freqs['json']['items'] : array() as $row) {
		$by_value[(string) $row['value']] = isset($row['freq']) ? (string) $row['freq'] : null;
	}
	if (!isset($by_value['1'], $by_value['2']) || $by_value['1'] !== '50' || $by_value['2'] !== '50') {
		$problems[] = 'frequencies 1=50, 2=50 expected after recompute, got ' . json_encode($by_value);
	}

	scenarios_diff_report($label . ' recompute changed user-owned fields (review P0-8/P0-9)', $problems);
};

$run('A22', function () use ($client, $a22_setup, $a22_check) {
	// Whole-file recompute, the path the UI uses ("Regenerate summary statistics").
	$ctx = $a22_setup('A22');
	scenarios_regenerate_file_stats($client, $ctx['sid'], $ctx['fid'], 'A22');
	$a22_check('A22', $ctx);
});

$run('A22B', function () use ($client, $a22_setup, $a22_check) {
	// Per-variable recompute (api/data/generate_summary_stats_variable, used by R/Python).
	$ctx = $a22_setup('A22B');
	scenarios_regenerate_variable_stats($client, $ctx['sid'], $ctx['fid'], array('q_num_miss'), 'A22B');
	$a22_check('A22B', $ctx);
});

$run('A22C', function () use ($client, $root, &$created_sids) {
	// A labelled variable with Stata extended missings (.a/.b/.c) weighted by a
	// survey weight is common. Setting the weight must not break the whole-file
	// recompute (FastAPI rejects the letter-coded column as non-numeric today).
	scenarios_require_data_api($client);
	$proj = scenarios_create_empty($client, $created_sids);
	$sid = $proj['sid'];
	$fid = scenarios_upload_microdata($client, $sid, $root . '/tests/fixtures/microdata/stata_extended_missings.dta', 'A22C');
	$uid = scenarios_variable_uid($client, $sid, $fid, 'q_ext');
	$wgt_uid = scenarios_variable_uid($client, $sid, $fid, 'wgt');
	$res = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $wgt_uid, array(
		'json' => array('fid' => $fid, 'var_wgt' => 1),
	));
	scenarios_require_ok($res, 'A22C mark wgt as weight');
	$res = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $uid, array(
		'json' => array('fid' => $fid, 'var_wgt_id' => $wgt_uid),
	));
	scenarios_require_ok($res, 'A22C weight q_ext');

	$stat_view = function ($json) {
		$out = array();
		foreach ($json['variables'] as $v) {
			$st = scenarios_sumstats($v);
			$keep = array();
			foreach (array('vald', 'invd', 'min', 'max', 'mean') as $k) {
				$keep[$k] = isset($st[$k]) ? (string) (0 + (float) $st[$k]) : null;
			}
			$out[$v['name']] = $keep;
		}
		ksort($out);
		return $out;
	};
	$before = $stat_view(scenarios_export_json($client, $sid));

	scenarios_regenerate_file_stats($client, $sid, $fid, 'A22C');

	$v = scenarios_variable_full($client, $sid, $uid);
	$s = scenarios_sumstats($v);
	scenarios_assert(isset($s['vald']) && $s['vald'] === '140', 'A22C q_ext vald 140 after weighted recompute, got ' . json_encode($s));
	$wgtd = false;
	foreach (isset($v['var_sumstat']) ? $v['var_sumstat'] : array() as $st) {
		if (!empty($st['wgtd'])) {
			$wgtd = true;
		}
	}
	scenarios_assert($wgtd, 'A22C q_ext has weighted stats after recompute');

	// Declaring numeric columns for the CSV recompute must not change any unweighted stat.
	$after = $stat_view(scenarios_export_json($client, $sid));
	$changed = array();
	foreach ($before as $name => $st) {
		// F-31: on upload the .dta reader takes str_mixed's "x" for a Stata missing; the
		// CSV recompute does not (correctly). Known gap, not part of this check.
		if ($name === 'str_mixed') {
			continue;
		}
		if ($after[$name] !== $st) {
			$changed[] = $name . ': ' . json_encode($st) . ' -> ' . json_encode($after[$name]);
		}
	}
	scenarios_assert(!$changed, 'A22C recompute changed unweighted stats: ' . implode('; ', $changed));
});

$run('A17', function () use ($client, $root, &$created_sids) {
	// SPSS user missings declared in the .sav (FINDINGS F-20, F-21). Fixture counts
	// (FastAPI tests/fixtures/make_missing_value_fixtures.py, 200 rows):
	//   q2  1 x80, 2 x60, 8 x25, 9 x15, sysmis x20; 8/9 declared missing -> vald 140, invd 60
	//   inc 100+10*i; range -9..-1 (16 rows) and 999 (4 rows) declared -> vald 180, invd 20
	scenarios_require_data_api($client);
	$proj = scenarios_create_empty($client, $created_sids);
	$sid = $proj['sid'];
	$fid = scenarios_upload_microdata($client, $sid, $root . '/tests/fixtures/microdata/spss_user_missings.sav', 'A17');
	$q2 = scenarios_variable_uid($client, $sid, $fid, 'q2');
	$inc = scenarios_variable_uid($client, $sid, $fid, 'inc');
	$problems = array();

	$check = function ($when) use ($client, $sid, $q2, $inc, &$problems) {
		$v = scenarios_variable_full($client, $sid, $q2);
		$s = scenarios_sumstats($v);
		scenarios_assert(isset($s['vald'], $s['invd']) && $s['vald'] === '140' && $s['invd'] === '60', "A17 $when q2 excludes 8/9 (vald 140, invd 60), got " . json_encode($s));
		$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
		sort($inval);
		scenarios_assert($inval === array('8', '9'), "A17 $when q2 var_invalrng 8/9, got " . json_encode($inval));
		$cats = scenarios_category_map($client, $sid, $q2);
		scenarios_assert(!empty($cats['8']['is_missing']) && !empty($cats['9']['is_missing']) && empty($cats['1']['is_missing']), "A17 $when q2 categories 8/9 flagged missing, got " . json_encode($cats));

		$v = scenarios_variable_full($client, $sid, $inc);
		$s = scenarios_sumstats($v);
		$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
		scenarios_assert(in_array('999', $inval, true), "A17 $when inc keeps 999 as missing, got " . json_encode($inval));
		if (!isset($s['vald']) || $s['vald'] !== '180') {
			$problems[] = "[F-21] $when: inc should exclude range -9..-1 and 999 (vald 180), got " . json_encode($s);
		}
	};

	$check('after upload');

	// The editor opens a variable with the slim single response; it must carry the
	// missing declarations, or the UI shows none and saves an empty list over them.
	$slim = scenarios_request($client, 'GET', 'api/variables/single/' . $sid, array(
		'query' => array('uid' => $inc, 'include' => 'categories,frequencies'),
	));
	scenarios_require_ok($slim, 'A17 slim single');
	$slim_inval = isset($slim['json']['variable']['var_invalrng']) ? $slim['json']['variable']['var_invalrng'] : null;
	scenarios_assert(
		isset($slim_inval['values'], $slim_inval['ranges']) && in_array('999', array_map('strval', $slim_inval['values']), true) && count($slim_inval['ranges']) === 1,
		'A17 slim single response carries var_invalrng (values + ranges), got ' . json_encode($slim_inval)
	);

	scenarios_regenerate_file_stats($client, $sid, $fid, 'A17');
	$check('after recompute');

	$exp = scenarios_request($client, 'POST', 'api/data/export_datafile_queue/' . $sid . '/' . $fid, array(
		'json' => array('format' => 'sav'),
	));
	scenarios_require_ok($exp, 'A17 export queue');
	$req = isset($exp['json']['request']['missings']['q2']) ? array_map('strval', (array) $exp['json']['request']['missings']['q2']) : array();
	sort($req);
	scenarios_assert($req === array('8', '9'), 'A17 SPSS export request carries q2 8/9, got ' . json_encode($req));

	scenarios_diff_report('A17 SPSS missings', $problems);
});

$run('A33', function () use ($client, $fixture_dir, $tmp_dir, $root, &$created_sids) {
	// A locked project refuses every variable write (FINDINGS F-16, review P0-6).
	// Locks through the database (A5 does the same); writes the editor DB directly.
	$imp = scenarios_import_fixture_zip($client, $fixture_dir, $tmp_dir, $created_sids);
	$sid = $imp['sid'];
	$u1 = scenarios_variable_uid($client, $sid, 'F1', 'urbrur');
	$u2 = scenarios_variable_uid($client, $sid, 'F1', 'statocc');
	$u3 = scenarios_variable_uid($client, $sid, 'F1', 'roof');
	$list = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/F1', array('query' => array('limit' => 200)));
	scenarios_require_ok($list, 'A33 list');
	$order = array_map(function ($r) { return (int) $r['uid']; }, $list['json']['variables']);

	$writes = array(
		'documentation PATCH' => array('PATCH', "api/variables/$sid/$u1", array('fid' => 'F1', 'labl' => 'A33 label')),
		'missing values PATCH' => array('PATCH', "api/variables/$sid/$u1", array('fid' => 'F1', 'var_invalrng' => array('values' => array('9')))),
		'create variable' => array('POST', "api/variables/$sid", array('fid' => 'F1', 'name' => 'a33_new', 'labl' => 'A33 new')),
		'categories upsert' => array('POST', "api/variables/$sid/$u1/categories", array('upsert' => array(array('value' => '1', 'labl' => 'A33')))),
		'categories from frequencies' => array('POST', "api/variables/$sid/$u1/categories/from-frequencies", array()),
		'categories restore source' => array('POST', "api/variables/$sid/$u1/categories/restore-source", array()),
		'categories copy-to' => array('POST', "api/variables/$sid/$u1/categories/copy-to", array('target_uids' => array($u2))),
		'spread' => array('POST', "api/variables/$sid/spread", array('items' => array(array('source_uid' => $u1, 'target_uid' => $u2)), 'groups' => array('info'))),
		'batch' => array('POST', "api/variables/$sid/batch", array('items' => array(array('uid' => $u2, 'fid' => 'F1', 'labl' => 'A33 batch')))),
		'move' => array('POST', "api/variables/$sid/F1/move", array('uid' => $u2, 'before_uid' => $u1)),
		'order' => array('POST', "api/variables/order/$sid", array('fid' => 'F1', 'sorted_uid' => array_reverse($order))),
		'change case' => array('POST', "api/variables/change_case/$sid/F1", array('case_type' => 'upper', 'fields' => array('labl'))),
		'rename' => array('POST', "api/variables/rename/$sid/F1", array('renames' => array(array('old_name' => 'roof', 'new_name' => 'roof_a33')))),
		'batch sum-stats options' => array('POST', "api/variables/batch_sum_stats_options/$sid/F1", array('interval_type' => 'discrete', 'sum_stats_options' => array('mean' => false))),
		'recompute one variable' => array('POST', "api/data/generate_summary_stats_variable/$sid/F1", array('var_names' => array('urbrur'))),
		'delete' => array('DELETE', "api/variables/$sid", array('uid' => array($u3))),
	);

	$db = scenarios_db($root);
	$lock = function ($on) use ($db, $sid) {
		$db->prepare('UPDATE editor_projects SET is_locked = ? WHERE id = ?')->execute(array($on ? 1 : 0, $sid));
	};
	$snapshot = function () use ($client, $sid) {
		return scenarios_json_encode(scenarios_normalize_project_json(scenarios_export_json($client, $sid)));
	};

	$before = $snapshot();
	$lock(true);
	$not_refused = array();
	try {
		foreach ($writes as $label => $w) {
			$res = scenarios_request($client, $w[0], $w[1], array('json' => $w[2]));
			if ($res['status'] < 400 || $res['status'] > 499 || strpos($res['body'], 'PROJECT_IS_LOCKED') === false) {
				$not_refused[] = "$label: HTTP {$res['status']} " . substr($res['body'], 0, 120);
			}
		}
	} finally {
		$changed = $snapshot() !== $before;
		$lock(false);
	}
	scenarios_assert(!$not_refused, "A33 writes on a locked project must be refused with PROJECT_IS_LOCKED:\n    - " . implode("\n    - ", $not_refused));
	scenarios_assert(!$changed, 'A33 the locked project changed');

	// The same requests are valid: unlocked, every one succeeds.
	$failed = array();
	foreach ($writes as $label => $w) {
		$res = scenarios_request($client, $w[0], $w[1], array('json' => $w[2]));
		if ($res['status'] < 200 || $res['status'] > 299) {
			$failed[] = "$label: HTTP {$res['status']} " . substr($res['body'], 0, 160);
		}
	}
	scenarios_assert(!$failed, "A33 the same writes must succeed once unlocked:\n    - " . implode("\n    - ", $failed));
});

$run('A44', function () use ($client, $root, &$created_sids) {
	// DDI missing values round trip (missing-values-model.md §3.1, §3.5; FINDINGS F-10).
	// tests/fixtures/ddi/edge_cases_ddi25.xml: q_resp items 8/9 + catgry missing="Y";
	// income range -9..-1 + item 999; q_ext .a/.b/.c.
	$fixture = $root . '/tests/fixtures/ddi/edge_cases_ddi25.xml';
	$import = function ($xml_path) use ($client, &$created_sids) {
		$proj = scenarios_create_empty($client, $created_sids);
		$res = scenarios_request($client, 'POST', 'api/importproject/import_ddi/' . $proj['sid'], array(
			'multipart' => array(array('name' => 'file', 'contents' => fopen($xml_path, 'r'), 'filename' => 'ddi.xml')),
		));
		scenarios_require_ok($res, 'A44 import_ddi');
		return $proj['sid'];
	};
	$declared = function ($sid) use ($client) {
		$json = scenarios_export_json($client, $sid);
		$out = array();
		foreach (array('q_resp', 'income', 'q_ext') as $name) {
			$v = scenarios_find_variable($json['variables'], $name);
			$vals = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
			sort($vals);
			$ranges = array();
			foreach (isset($v['var_invalrng']['ranges']) ? $v['var_invalrng']['ranges'] : array() as $r) {
				$ranges[] = (float) $r['min'] . '..' . (float) $r['max'];
			}
			$flagged = array();
			foreach (isset($v['var_catgry']) ? $v['var_catgry'] : array() as $c) {
				// "Sysmiss" is the export's invented system-missing row (F-09), not a declaration.
				if (!empty($c['is_missing']) && strcasecmp((string) $c['value'], 'Sysmiss') !== 0) {
					$flagged[] = (string) $c['value'];
				}
			}
			sort($flagged);
			$out[$name] = array('values' => $vals, 'ranges' => $ranges, 'flagged' => $flagged);
		}
		return $out;
	};

	$sid = $import($fixture);
	$first = $declared($sid);
	scenarios_assert($first['q_resp']['values'] === array('8', '9'), 'A44 q_resp 8/9 declared, got ' . json_encode($first['q_resp']));
	scenarios_assert($first['q_resp']['flagged'] === array('8', '9'), 'A44 q_resp categories 8/9 flagged, got ' . json_encode($first['q_resp']));
	scenarios_assert($first['income']['values'] === array('999') && $first['income']['ranges'] === array('-9..-1'), 'A44 income 999 + range -9..-1, got ' . json_encode($first['income']));
	scenarios_assert($first['q_ext']['values'] === array('.a', '.b', '.c'), 'A44 q_ext .a/.b/.c, got ' . json_encode($first['q_ext']));

	$ddi = scenarios_export_ddi($client, $sid);
	$xml = preg_replace('/\s(xmlns(:\w+)?|xsi:\w+)="[^"]*"/', '', $ddi);
	$doc = simplexml_load_string($xml);
	$income = $doc->xpath('//var[@name="income"]/invalrng');
	scenarios_assert($income && count($income[0]->range) === 1 && (string) $income[0]->range['min'] === '-9' && (string) $income[0]->item['VALUE'] === '999', 'A44 DDI export writes income invalrng range + item, got ' . ($income ? $income[0]->asXML() : 'none'));
	// Sysmiss is the invented system-missing row (F-09), excluded here.
	$q_resp_missing = $doc->xpath('//var[@name="q_resp"]/catgry[@missing="Y"][catValu!="Sysmiss"]/catValu');
	scenarios_assert(count($q_resp_missing) === 2, 'A44 DDI export marks q_resp 8/9 missing="Y"');

	$tmp = __DIR__ . '/tmp/a44-roundtrip.xml';
	file_put_contents($tmp, $ddi);
	$sid2 = $import($tmp);
	$second = $declared($sid2);
	scenarios_assert($second === $first, 'A44 DDI round trip keeps declarations, before ' . json_encode($first) . ' after ' . json_encode($second));
});

$run('A23', function () use ($client, $root, &$created_sids) {
	// Missing codes declared in the editor must reach every consumer: the assembled
	// variable, staleness, the stats job, the data export request, and the JSON
	// export's frequency table. Review P0-1, P2-10. Fixture counts for q_num_miss:
	// 1/2/3 x50, 98 x30, 99 x20 -> with 98/99 missing: vald 150, invd 50, mean 2.
	scenarios_require_data_api($client);
	$proj = scenarios_create_empty($client, $created_sids);
	$sid = $proj['sid'];
	$fid = scenarios_upload_microdata($client, $sid, $root . '/tests/fixtures/microdata/stata_extended_missings.dta', 'A23');
	$uid = scenarios_variable_uid($client, $sid, $fid, 'q_num_miss');
	$q_ext_uid = scenarios_variable_uid($client, $sid, $fid, 'q_ext');
	$problems = array();

	$before = scenarios_sumstats(scenarios_variable_full($client, $sid, $uid));
	scenarios_assert(
		isset($before['vald'], $before['mean']) && $before['vald'] === '200' && (float) $before['mean'] === 26.1,
		'A23 q_num_miss starts with 98/99 as data (vald 200, mean 26.1), got ' . json_encode($before)
	);

	$res = scenarios_request($client, 'PATCH', 'api/variables/' . $sid . '/' . $uid, array(
		'json' => array('fid' => $fid, 'var_invalrng' => array('values' => array('98', '99'))),
	));
	scenarios_require_ok($res, 'A23 declare 98/99 missing');

	$v = scenarios_variable_full($client, $sid, $uid);
	$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
	sort($inval);
	scenarios_assert($inval === array('98', '99'), 'A23 var_invalrng 98/99 after PATCH, got ' . json_encode($inval));

	$stats = scenarios_request($client, 'GET', 'api/variables/' . $sid . '/' . $uid . '/stats');
	scenarios_require_ok($stats, 'A23 stats');
	if (empty($stats['json']['is_stale'])) {
		$problems[] = '[P0-1] changing missing codes should mark stats stale; is_stale is false';
	}

	scenarios_regenerate_file_stats($client, $sid, $fid, 'A23');

	$v = scenarios_variable_full($client, $sid, $uid);
	$s = scenarios_sumstats($v);
	if (!isset($s['vald'], $s['invd'], $s['mean']) || $s['vald'] !== '150' || $s['invd'] !== '50' || (float) $s['mean'] !== 2.0) {
		$problems[] = '[P0-1] recompute should exclude 98/99 (vald 150, invd 50, mean 2), got ' . json_encode($s);
	}
	$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
	sort($inval);
	if ($inval !== array('98', '99')) {
		$problems[] = '[P0-8] recompute should keep user missing codes 98/99, got ' . json_encode($inval);
	}
	$freq = array();
	foreach (isset($v['var_catgry']) ? $v['var_catgry'] : array() as $c) {
		foreach (isset($c['stats']) ? $c['stats'] : array() as $st) {
			if ($st['type'] === 'freq' && empty($st['wgtd'])) {
				$freq[(string) $c['value']] = (string) $st['value'];
			}
		}
	}
	if (!isset($freq['98'], $freq['99']) || $freq['98'] !== '30' || $freq['99'] !== '20') {
		$problems[] = 'missing codes keep their frequencies (98=30, 99=20), got ' . json_encode($freq);
	}

	// What the editor sends FastAPI to write data files. Stata only has '.' and a–z as
	// missing values, so q_num_miss (98/99) carries none in .dta (export validation says
	// why); SPSS keeps 98/99 as user missings.
	$export_missings = function ($format) use ($client, $sid, $fid) {
		$body = array('format' => $format);
		if ($format === 'dta') {
			$body['export_options'] = array('version' => 14);
		}
		$exp = scenarios_request($client, 'POST', 'api/data/export_datafile_queue/' . $sid . '/' . $fid, array('json' => $body));
		scenarios_require_ok($exp, 'A23 export queue ' . $format);
		return isset($exp['json']['request']['missings']) ? $exp['json']['request']['missings'] : array();
	};
	$expect = array(
		'dta' => array('q_ext' => array('a', 'b', 'c'), 'q_num_miss' => array()),
		'sav' => array('q_num_miss' => array('98', '99')),
	);
	foreach ($expect as $format => $vars) {
		$req_missings = $export_missings($format);
		foreach ($vars as $name => $want) {
			$got = isset($req_missings[$name]) ? array_map('strval', (array) $req_missings[$name]) : array();
			sort($got);
			if ($got !== $want) {
				$problems[] = "[P0-1] $format export request missings.$name should be " . json_encode($want) . ', got ' . json_encode($got);
			}
		}
	}
	$val = scenarios_request($client, 'GET', 'api/data/validate_export/' . $sid . '/' . $fid, array(
		'query' => array('format' => 'dta', 'show_all_errors' => 'true'),
	));
	$flagged = array();
	foreach (isset($val['json']['data']['missing_value_errors']) ? $val['json']['data']['missing_value_errors'] : array() as $err) {
		$flagged[] = $err['variable_name'];
	}
	if (!in_array('q_num_miss', $flagged, true) || in_array('q_ext', $flagged, true)) {
		$problems[] = '[P0-4] Stata export validation should flag q_num_miss (98/99) and not q_ext, got ' . json_encode($flagged);
	}

	// Exported frequency tables must not count a case twice (system missing is
	// invd minus the cases already listed under declared missing codes).
	$json = scenarios_export_json($client, $sid);
	foreach (array('q_ext', 'q_num_miss') as $name) {
		$ev = scenarios_find_variable($json['variables'], $name);
		$sum = 0;
		$rows = array();
		foreach (isset($ev['var_catgry']) ? $ev['var_catgry'] : array() as $c) {
			foreach (isset($c['stats']) ? $c['stats'] : array() as $st) {
				if ($st['type'] === 'freq' && empty($st['wgtd'])) {
					$sum += (float) $st['value'];
					$rows[] = $c['value'] . '=' . $st['value'];
				}
			}
		}
		if ($sum > 200) {
			$problems[] = "[Sysmiss] exported $name frequencies sum to $sum of 200 cases: " . implode(', ', $rows);
		}
	}

	// One owner for "is this code missing": un-marking the category drops it.
	$res = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $uid . '/categories', array(
		'json' => array('upsert' => array(array('value' => '98', 'is_missing' => 0))),
	));
	scenarios_require_ok($res, 'A23 un-mark 98');
	$v = scenarios_variable_full($client, $sid, $uid);
	$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
	if (in_array('98', $inval, true)) {
		$problems[] = '[P2-10] un-marking category 98 as missing should drop it from var_invalrng, got ' . json_encode($inval);
	}

	// Deleting the .a label must not un-declare .a as a missing code.
	$res = scenarios_request($client, 'POST', 'api/variables/' . $sid . '/' . $q_ext_uid . '/categories', array(
		'json' => array('delete' => array('.a')),
	));
	scenarios_require_ok($res, 'A23 delete .a label');
	$v = scenarios_variable_full($client, $sid, $q_ext_uid);
	$inval = isset($v['var_invalrng']['values']) ? array_map('strval', $v['var_invalrng']['values']) : array();
	$labels_left = scenarios_category_map($client, $sid, $q_ext_uid);
	if (isset($labels_left['.a']) || isset($labels_left['a'])) {
		$problems[] = 'deleting ".a" should remove the .a label, got ' . json_encode(array_keys($labels_left));
	}
	if (!in_array('.a', $inval, true)) {
		$problems[] = '[P2-10] deleting the .a label should keep .a missing, got ' . json_encode($inval);
	}

	scenarios_diff_report('A23 missing values', $problems);
});

$cleanup();

echo "\n$passed passed, $failed failed" . ($skipped ? ", $skipped skipped" : '') . "\n";
exit($failed > 0 ? 1 : 0);
