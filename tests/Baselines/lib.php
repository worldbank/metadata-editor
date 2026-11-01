<?php
/**
 * Shared helpers for the before/after baseline runner (snapshot.php, diff.php, env.php).
 * Design: docs/variable-subsystem-test-strategy.md §4.
 */

ini_set('serialize_precision', '-1');

require_once __DIR__ . '/../Scenarios/lib.php';

if (!class_exists('ScenarioSkip')) {
	class ScenarioSkip extends Exception
	{
	}
}

const BL_OUT_DIR = __DIR__ . '/out';

/**
 * Fixtures every environment runs. `data` files are uploaded (import_microdata);
 * `ddi` and `zip` are metadata imports into an empty project.
 */
function bl_fixtures()
{
	$f = dirname(__DIR__) . '/fixtures';
	return array(
		'stata_extended_missings' => array('kind' => 'data', 'path' => $f . '/microdata/stata_extended_missings.dta'),
		'spss_user_missings' => array('kind' => 'data', 'path' => $f . '/microdata/spss_user_missings.sav'),
		'frequency_limits' => array('kind' => 'data', 'path' => $f . '/microdata/frequency_limits_test.dta'),
		'csv_plain' => array('kind' => 'data', 'path' => $f . '/microdata/csv_plain.csv'),
		'microdata_test_dta' => array('kind' => 'data', 'path' => $f . '/MICRODATA_TEST_PROJECT/data/WLD_2023_SYNTH-SVY-HLD-EN_v01_M.dta'),
		'ddi_edge_cases' => array('kind' => 'ddi', 'path' => $f . '/ddi/edge_cases_ddi25.xml'),
		'microdata_test_package' => array('kind' => 'zip', 'path' => $f . '/MICRODATA_TEST_PROJECT'),
	);
}

function bl_load_envs()
{
	$path = __DIR__ . '/envs.local.php';
	if (!is_file($path)) {
		fwrite(STDERR, "Copy tests/Baselines/envs.local.php.example to envs.local.php first.\n");
		exit(2);
	}
	$cfg = include $path;
	// Env A defaults to the scenario harness config (same editor, same key).
	if (isset($cfg['envs']['A']) && ($cfg['envs']['A']['base_url'] === '' || $cfg['envs']['A']['api_key'] === '')) {
		$scen = __DIR__ . '/../Scenarios/config.local.php';
		if (is_file($scen)) {
			$s = include $scen;
			if ($cfg['envs']['A']['base_url'] === '' && !empty($s['base_url'])) {
				$cfg['envs']['A']['base_url'] = $s['base_url'];
			}
			if ($cfg['envs']['A']['api_key'] === '' && !empty($s['api_key'])) {
				$cfg['envs']['A']['api_key'] = $s['api_key'];
			}
		}
	}
	return $cfg;
}

function bl_env(array $cfg, $name)
{
	if (!isset($cfg['envs'][$name])) {
		fwrite(STDERR, "Unknown env $name (known: " . implode(', ', array_keys($cfg['envs'])) . ")\n");
		exit(2);
	}
	$env = $cfg['envs'][$name];
	$env['name'] = $name;
	$env['fastapi_url'] = $cfg['fastapi'][$env['fastapi']];
	$env['fastapi_other_url'] = $cfg['fastapi'][$env['fastapi'] === 'before' ? 'current' : 'before'];
	return $env;
}

/** Path of the legacy override that points the legacy editor at another FastAPI. */
function bl_legacy_override_path(array $cfg)
{
	return rtrim($cfg['legacy_root'], '/') . '/application/config/production/editor.php';
}

/** FastAPI URL the legacy editor will use: the override's, or null when absent. */
function bl_legacy_override_url(array $cfg)
{
	$path = bl_legacy_override_path($cfg);
	if (!is_file($path)) {
		return null;
	}
	if (preg_match("/data_api_url'\]\s*=\s*'([^']+)'/", file_get_contents($path), $m)) {
		return $m[1];
	}
	return null;
}

function bl_http_json($method, $url, $body = null, $timeout = 60)
{
	$client = new \GuzzleHttp\Client(array('http_errors' => false, 'timeout' => $timeout));
	$opts = $body === null ? array() : array('json' => $body);
	$res = $client->request($method, $url, $opts);
	return array('status' => $res->getStatusCode(), 'json' => json_decode((string) $res->getBody(), true), 'body' => (string) $res->getBody());
}

/** Git head of a checkout, plus "+dirty" when it has uncommitted changes. */
function bl_git_head($dir)
{
	$head = trim((string) shell_exec('git -C ' . escapeshellarg($dir) . ' log -1 --format="%h %ad" --date=short 2>/dev/null'));
	$dirty = trim((string) shell_exec('git -C ' . escapeshellarg($dir) . ' status --porcelain --untracked-files=no 2>/dev/null'));
	return $head . ($dirty !== '' ? ' +dirty' : '');
}

/* ---------------------------------------------------------------------------
 * Normalisation. Everything is reduced to plain sorted arrays of strings so the
 * diff is about meaning, not formatting: numbers in shortest round-trip form,
 * variables keyed by fid/name, categories keyed by value, weights by name.
 * ------------------------------------------------------------------------- */

function bl_num($v)
{
	if ($v === null || $v === '') {
		return $v === null ? null : '';
	}
	if (is_bool($v)) {
		return $v ? '1' : '0';
	}
	if (!is_numeric($v)) {
		return trim((string) $v);
	}
	$f = (float) $v;
	if (!is_finite($f)) {
		return (string) $v;
	}
	if ($f == floor($f) && abs($f) < 1e15) {
		$s = sprintf('%.0f', $f);
		return $s === '-0' ? '0' : $s;
	}
	return var_export($f, true);
}

function bl_stats_map($stats)
{
	$out = array();
	foreach (is_array($stats) ? $stats : array() as $s) {
		if (!isset($s['type'])) {
			continue;
		}
		$key = $s['type'] . (!empty($s['wgtd']) ? '_wgtd' : '');
		$out[$key] = bl_num(isset($s['value']) ? $s['value'] : null);
	}
	ksort($out);
	return $out;
}

/**
 * Normalise a list of variables in exchange (project JSON / FastAPI dictionary) shape.
 */
function bl_norm_variables(array $vars)
{
	$name_by_id = array();
	foreach ($vars as $v) {
		foreach (array('vid', 'uid') as $k) {
			if (isset($v[$k]) && $v[$k] !== '') {
				$name_by_id[(string) $v[$k]] = isset($v['name']) ? $v['name'] : '';
			}
		}
	}

	$out = array();
	foreach ($vars as $v) {
		$name = isset($v['name']) ? $v['name'] : '?';
		$fid = isset($v['fid']) ? $v['fid'] : (isset($v['file_id']) ? $v['file_id'] : '');
		$key = ($fid !== '' ? $fid . '/' : '') . $name;

		$cats = array();
		foreach (isset($v['var_catgry']) && is_array($v['var_catgry']) ? $v['var_catgry'] : array() as $c) {
			$value = isset($c['value']) ? trim((string) $c['value']) : '';
			$row = array(
				'labl' => isset($c['labl']) ? (string) $c['labl'] : '',
				'missing' => !empty($c['is_missing']) && $c['is_missing'] !== 'N',
			);
			foreach (bl_stats_map(isset($c['stats']) ? $c['stats'] : array()) as $t => $val) {
				$row[$t] = $val;
			}
			$cats[$value] = $row;
		}
		ksort($cats, SORT_STRING);

		$inval = array();
		if (isset($v['var_invalrng']['values']) && is_array($v['var_invalrng']['values'])) {
			foreach ($v['var_invalrng']['values'] as $x) {
				$inval[] = bl_num($x);
			}
		}
		if (isset($v['var_invalrng']['ranges']) && is_array($v['var_invalrng']['ranges'])) {
			foreach ($v['var_invalrng']['ranges'] as $r) {
				$inval[] = 'range:' . bl_num(isset($r['min']) ? $r['min'] : null) . '..' . bl_num(isset($r['max']) ? $r['max'] : null);
			}
		}
		sort($inval, SORT_STRING);

		$wgt = null;
		if (!empty($v['var_wgt_id'])) {
			$id = (string) $v['var_wgt_id'];
			$wgt = isset($name_by_id[$id]) ? $name_by_id[$id] : '#' . $id;
		}

		$row = array(
			'labl' => isset($v['labl']) ? (string) $v['labl'] : '',
			'type' => isset($v['var_format']['type']) ? $v['var_format']['type'] : null,
			'intrvl' => isset($v['var_intrvl']) ? $v['var_intrvl'] : null,
			'is_weight' => !empty($v['var_wgt']),
			'weight' => $wgt,
			'sumstat' => bl_stats_map(isset($v['var_sumstat']) ? $v['var_sumstat'] : array()),
			'range' => array(
				'min' => bl_num(isset($v['var_valrng']['range']['min']) ? $v['var_valrng']['range']['min'] : null),
				'max' => bl_num(isset($v['var_valrng']['range']['max']) ? $v['var_valrng']['range']['max'] : null),
			),
			'invalrng' => $inval,
			'categories' => $cats,
			'category_count' => count($cats),
		);
		if (isset($v['sum_stats_options']['freq'])) {
			$row['freq_option'] = (bool) $v['sum_stats_options']['freq'];
		}
		foreach (array('frequencies_skipped_reason', 'distinct_value_count', 'labelled_value_count', 'sysmiss_count') as $k) {
			if (array_key_exists($k, $v)) {
				$row[$k] = $v[$k] === null ? null : (string) $v[$k];
			}
		}
		$out[$key] = $row;
	}
	ksort($out, SORT_STRING);
	return $out;
}

function bl_norm_project_json(array $json)
{
	$files = array();
	foreach (isset($json['data_files']) ? $json['data_files'] : array() as $f) {
		$fid = isset($f['file_id']) ? $f['file_id'] : '?';
		$files[$fid] = array(
			'file_name' => isset($f['file_name']) ? $f['file_name'] : null,
			'case_count' => bl_num(isset($f['case_count']) ? $f['case_count'] : null),
			'var_count' => bl_num(isset($f['var_count']) ? $f['var_count'] : null),
		);
	}
	ksort($files);
	$vars = isset($json['variables']) ? $json['variables'] : array();
	return array(
		'variable_total' => count($vars),
		'data_files' => $files,
		'variables' => bl_norm_variables($vars),
	);
}

function bl_norm_fastapi_dictionary(array $data)
{
	$vars = isset($data['variables']) ? $data['variables'] : array();
	return array(
		'rows' => bl_num(isset($data['rows']) ? $data['rows'] : null),
		'columns' => bl_num(isset($data['columns']) ? $data['columns'] : null),
		'variables' => bl_norm_variables($vars),
	);
}

/**
 * DDI 2.5 codeBook → files + variables keyed by file/name. Var IDs are replaced by
 * names (wgt-var), since IDs are allowed to change between versions.
 */
function bl_norm_ddi($xml)
{
	$xml = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $xml);
	$doc = @simplexml_load_string($xml);
	if ($doc === false) {
		return array('error' => 'DDI did not parse');
	}

	$files = array();
	foreach ($doc->xpath('//fileDscr') as $fd) {
		$id = (string) $fd['ID'];
		$files[$id] = array(
			'file_name' => (string) $fd->fileTxt->fileName,
			'case_count' => bl_num((string) $fd->fileTxt->dimensns->caseQnty),
			'var_count' => bl_num((string) $fd->fileTxt->dimensns->varQnty),
		);
	}
	ksort($files);

	$name_by_id = array();
	$var_nodes = $doc->xpath('//dataDscr/var');
	foreach ($var_nodes as $v) {
		$name_by_id[(string) $v['ID']] = (string) $v['name'];
	}

	$vars = array();
	foreach ($var_nodes as $v) {
		$key = (string) $v['files'] . '/' . (string) $v['name'];
		$sum = array();
		foreach ($v->sumStat as $s) {
			$sum[(string) $s['type'] . ((string) $s['wgtd'] !== '' ? '_wgtd' : '')] = bl_num((string) $s);
		}
		ksort($sum);
		$cats = array();
		foreach ($v->catgry as $c) {
			$row = array('labl' => (string) $c->labl, 'missing' => (string) $c['missing'] === 'Y');
			foreach ($c->catStat as $s) {
				$row[(string) $s['type'] . ((string) $s['wgtd'] !== '' ? '_wgtd' : '')] = bl_num((string) $s);
			}
			$cats[trim((string) $c->catValu)] = $row;
		}
		ksort($cats, SORT_STRING);
		$inval = array();
		foreach ($v->xpath('invalrng/item') as $it) {
			$inval[] = 'item:' . trim((string) $it['VALUE']);
		}
		foreach ($v->xpath('invalrng/range') as $r) {
			$inval[] = 'range:' . trim((string) $r['min']) . '..' . trim((string) $r['max']);
		}
		sort($inval, SORT_STRING);
		$wv = (string) $v['wgt-var'];
		$vars[$key] = array(
			'labl' => (string) $v->labl,
			'type' => (string) $v->varFormat['type'],
			'intrvl' => (string) $v['intrvl'],
			'is_weight' => (string) $v['wgt'] === 'wgt',
			'weight' => $wv === '' ? null : (isset($name_by_id[$wv]) ? $name_by_id[$wv] : '#' . $wv),
			'question' => trim((string) $v->qstn->qstnLit),
			'sumstat' => $sum,
			'invalrng' => $inval,
			'categories' => $cats,
			'category_count' => count($cats),
		);
	}
	ksort($vars, SORT_STRING);
	return array('variable_total' => count($vars), 'files' => $files, 'variables' => $vars);
}

function bl_write_json($path, $data)
{
	if (!is_dir(dirname($path))) {
		mkdir(dirname($path), 0777, true);
	}
	file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}
