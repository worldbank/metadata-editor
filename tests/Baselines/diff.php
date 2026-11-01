<?php
/**
 * Compare two recorded environments and classify every difference.
 *
 *   php tests/Baselines/diff.php B A
 *   php tests/Baselines/diff.php B C --fixture=csv_plain
 *   php tests/Baselines/diff.php B A --step=S1
 *
 * Each difference is one of:
 *   L-xx        matches an intended change in ledger.json
 *   precision   both sides numeric and within 1e-9 relative (formatting / float noise)
 *   only-before / only-after   the field exists on one side only (not in the ledger)
 *   UNEXPLAINED anything else — a regression until someone adds it to the ledger
 *
 * Writes tests/Baselines/out/diff-{X}-{Y}.md and exits 1 when anything is unexplained.
 */

ini_set('memory_limit', '2G');
require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/lib.php';

$args = array_slice($argv, 1);
$envs = array();
$filter_fixture = null;
$filter_step = null;
foreach ($args as $a) {
	if (strpos($a, '--fixture=') === 0) {
		$filter_fixture = substr($a, 10);
	} elseif (strpos($a, '--step=') === 0) {
		$filter_step = strtoupper(substr($a, 7));
	} else {
		$envs[] = strtoupper($a);
	}
}
if (count($envs) !== 2) {
	fwrite(STDERR, "usage: diff.php BEFORE AFTER [--fixture=name] [--step=S1|S2|S3]\n");
	exit(2);
}
list($x, $y) = $envs;
$dir_x = BL_OUT_DIR . '/' . $x;
$dir_y = BL_OUT_DIR . '/' . $y;
foreach (array($dir_x, $dir_y) as $d) {
	if (!is_dir($d)) {
		fwrite(STDERR, "No snapshots in $d. Run: php tests/Baselines/snapshot.php " . basename($d) . "\n");
		exit(2);
	}
}
$ledger = json_decode(file_get_contents(__DIR__ . '/ledger.json'), true);

function bl_flatten($data, $prefix, array &$out)
{
	// Lists of plain values (e.g. invalrng) compare as one string; anything holding
	// arrays is walked, including category maps whose keys happen to be 0, 1, 2…
	$is_scalar_list = is_array($data) && ($data === array() || array_keys($data) === range(0, count($data) - 1))
		&& count(array_filter($data, 'is_array')) === 0;
	if (is_array($data) && $data !== array() && !$is_scalar_list) {
		foreach ($data as $k => $v) {
			bl_flatten($v, $prefix === '' ? (string) $k : $prefix . '|' . $k, $out);
		}
		return;
	}
	if (is_array($data)) {
		$out[$prefix] = '[' . implode(', ', array_map('strval', $data)) . ']';
		return;
	}
	$out[$prefix] = $data === null ? 'null' : (is_bool($data) ? ($data ? 'true' : 'false') : (string) $data);
}

function bl_value_in_invalrng($value, array $invalrng)
{
	$v = bl_num($value);
	foreach ($invalrng as $entry) {
		if (strpos($entry, 'range:') === 0) {
			list($lo, $hi) = array_pad(explode('..', substr($entry, 6), 2), 2, '');
			if (is_numeric($v) && ($lo === '' || (float) $v >= (float) $lo) && ($hi === '' || (float) $v <= (float) $hi)) {
				return true;
			}
		} elseif ($entry === $v) {
			return true;
		}
	}
	return false;
}

function bl_var_of($snapshot, $path)
{
	$parts = explode('|', $path);
	if ($parts[0] === 'variables' && isset($parts[1], $snapshot['variables'][$parts[1]])) {
		return $snapshot['variables'][$parts[1]];
	}
	return null;
}

/**
 * $ctx_b / $ctx_a give per-variable context for rule conditions. For S3 (DDI) they are
 * the same environment's S2 snapshot, because DDI carries no skip reason or counts.
 */
function bl_classify($kind, $path, $before, $after, $snap_b, $snap_a, array $ledger, $ctx_b = null, $ctx_a = null, $fixture = null)
{
	$ctx_b = $ctx_b ?: $snap_b;
	$ctx_a = $ctx_a ?: $snap_a;
	foreach ($ledger['rules'] as $rule) {
		if (isset($rule['kinds']) && !in_array($kind, $rule['kinds'], true)) {
			continue;
		}
		if (!preg_match('/' . $rule['path'] . '/', $path)) {
			continue;
		}
		if (isset($rule['fixture']) && ($fixture === null || !preg_match('/' . $rule['fixture'] . '/', $fixture))) {
			continue;
		}
		// Value patterns on either side (regex on the flattened value).
		if (isset($rule['before_matches']) && ($before === null || !preg_match('/' . $rule['before_matches'] . '/', $before))) {
			continue;
		}
		if (isset($rule['after_not_matches']) && $after !== null && preg_match('/' . $rule['after_not_matches'] . '/', $after)) {
			continue;
		}
		if (isset($rule['after_matches']) && ($after === null || !preg_match('/' . $rule['after_matches'] . '/', $after))) {
			continue;
		}
		// The category in the path is a declared missing code on the after side (listed
		// in invalrng, or inside a 'range:lo..hi' entry).
		if (!empty($rule['category_in_after_invalrng'])) {
			$parts = explode('|', $path);
			$var = isset($parts[1], $ctx_a['variables'][$parts[1]]) ? $ctx_a['variables'][$parts[1]] : null;
			if (!$var || !isset($parts[3]) || !bl_value_in_invalrng($parts[3], isset($var['invalrng']) ? $var['invalrng'] : array())) {
				continue;
			}
		}
		if (!empty($rule['after_var_has_invalrng'])) {
			$var = bl_var_of($ctx_a, $path);
			if (!$var || empty($var['invalrng'])) {
				continue;
			}
		}
		// The category in the path is flagged missing on the after side.
		if (!empty($rule['after_category_missing'])) {
			$parts = explode('|', $path);
			$cat = isset($parts[1], $parts[3], $snap_a['variables'][$parts[1]]['categories'][$parts[3]])
				? $snap_a['variables'][$parts[1]]['categories'][$parts[3]] : null;
			if (!$cat || empty($cat['missing'])) {
				continue;
			}
		}
		// A weight that now points at a variable in the same file (the file part of the key).
		if (!empty($rule['after_weight_same_file'])) {
			$parts = explode('|', $path);
			$fid = strpos($parts[1], '/') !== false ? explode('/', $parts[1])[0] . '/' : '';
			if ($after === null || $after === 'null' || !isset($snap_a['variables'][$fid . $after])) {
				continue;
			}
		}
		$ok = true;
		foreach (array('after_var' => $ctx_a, 'before_var' => $ctx_b) as $side => $snap) {
			if (empty($rule[$side])) {
				continue;
			}
			$var = bl_var_of($snap, $path);
			foreach ($rule[$side] as $field => $values) {
				if (!$var || !array_key_exists($field, $var) || !in_array($var[$field], $values, true)) {
					$ok = false;
				}
			}
		}
		if ($ok) {
			return $rule['id'];
		}
	}
	if ($kind === 'changed' && is_numeric($before) && is_numeric($after)) {
		$b = (float) $before;
		$a = (float) $after;
		if (abs($a - $b) <= 1e-9 * max(abs($a), abs($b), 1e-300)) {
			return 'precision';
		}
	}
	if ($kind === 'removed') {
		return 'only-before';
	}
	if ($kind === 'added') {
		return 'only-after';
	}
	return 'UNEXPLAINED';
}

$fixtures = array_unique(array_merge(
	array_map('basename', glob($dir_x . '/*', GLOB_ONLYDIR) ?: array()),
	array_map('basename', glob($dir_y . '/*', GLOB_ONLYDIR) ?: array())
));
sort($fixtures);

$counts = array();
$lines = array();
$meta = function ($dir) {
	$p = $dir . '/run.json';
	return is_file($p) ? json_decode(file_get_contents($p), true) : array();
};
$mx = $meta($dir_x);
$my = $meta($dir_y);
$lines[] = "# Baseline diff $x → $y";
$lines[] = '';
$lines[] = "- **$x**: " . (isset($mx['label']) ? $mx['label'] : '?') . ' · editor ' . (isset($mx['editor']) ? $mx['editor'] : '?') . ' · FastAPI ' . (isset($mx['fastapi']) ? $mx['fastapi'] : '?') . ' · ' . (isset($mx['recorded_at']) ? $mx['recorded_at'] : '');
$lines[] = "- **$y**: " . (isset($my['label']) ? $my['label'] : '?') . ' · editor ' . (isset($my['editor']) ? $my['editor'] : '?') . ' · FastAPI ' . (isset($my['fastapi']) ? $my['fastapi'] : '?') . ' · ' . (isset($my['recorded_at']) ? $my['recorded_at'] : '');
$lines[] = '';

foreach ($fixtures as $fixture) {
	if ($filter_fixture && $fixture !== $filter_fixture) {
		continue;
	}
	$files = array_unique(array_merge(
		array_map('basename', glob($dir_x . '/' . $fixture . '/S*.json') ?: array()),
		array_map('basename', glob($dir_y . '/' . $fixture . '/S*.json') ?: array())
	));
	sort($files);
	foreach (array($x => $dir_x, $y => $dir_y) as $env => $d) {
		foreach (glob($d . '/' . $fixture . '/error-*.txt') ?: array() as $err) {
			$lines[] = "## $fixture — **$env " . basename($err, '.txt') . '**: ' . trim(file_get_contents($err));
			$lines[] = '';
			$counts['UNEXPLAINED'] = (isset($counts['UNEXPLAINED']) ? $counts['UNEXPLAINED'] : 0) + 1;
		}
	}
	foreach ($files as $file) {
		$step = substr($file, 0, 2);
		if ($filter_step && $step !== $filter_step) {
			continue;
		}
		$px = $dir_x . '/' . $fixture . '/' . $file;
		$py = $dir_y . '/' . $fixture . '/' . $file;
		if (!is_file($px) || !is_file($py)) {
			$lines[] = "## $fixture / $file — only in " . (is_file($px) ? $x : $y);
			$lines[] = '';
			continue;
		}
		$sb = json_decode(file_get_contents($px), true);
		$sa = json_decode(file_get_contents($py), true);
		$ctx_b = null;
		$ctx_a = null;
		if ($step === 'S3') {
			$cb = $dir_x . '/' . $fixture . '/S2-project-json.json';
			$ca = $dir_y . '/' . $fixture . '/S2-project-json.json';
			$ctx_b = is_file($cb) ? json_decode(file_get_contents($cb), true) : null;
			$ctx_a = is_file($ca) ? json_decode(file_get_contents($ca), true) : null;
		}
		$fb = array();
		$fa = array();
		bl_flatten($sb, '', $fb);
		bl_flatten($sa, '', $fa);
		$keys = array_unique(array_merge(array_keys($fb), array_keys($fa)));
		sort($keys, SORT_STRING);

		$by_group = array();
		foreach ($keys as $k) {
			$hb = array_key_exists($k, $fb);
			$ha = array_key_exists($k, $fa);
			if ($hb && $ha && $fb[$k] === $fa[$k]) {
				continue;
			}
			$kind = $hb && $ha ? 'changed' : ($hb ? 'removed' : 'added');
			$tag = bl_classify($kind, $k, $hb ? $fb[$k] : null, $ha ? $fa[$k] : null, $sb, $sa, $ledger, $ctx_b, $ctx_a, $fixture);
			$parts = explode('|', $k);
			$group = $parts[0] === 'variables' && isset($parts[1]) ? $parts[1] : '(file)';
			$rest = $parts[0] === 'variables' && isset($parts[1]) ? implode('|', array_slice($parts, 2)) : $k;
			$short = function ($v) {
				return $v === null ? '—' : (mb_strlen($v) > 70 ? mb_substr($v, 0, 67) . '…' : $v);
			};
			$field = explode('|', $rest)[0];
			$by_group[$group][$field][] = array(
				'tag' => $tag,
				'kind' => $kind,
				'line' => sprintf('  - `%s`: %s → %s  **[%s]**', $rest, $short($hb ? $fb[$k] : null), $short($ha ? $fa[$k] : null), $tag),
			);
		}
		if (!$by_group) {
			continue;
		}
		$lines[] = "## $fixture / $file";
		$lines[] = '';
		foreach ($by_group as $group => $fields) {
			$lines[] = "- **$group**";
			foreach ($fields as $field => $rows) {
				// One count per variable+field, under its most severe tag, so a 7,000-row
				// frequency list counts once, not 21,000 times.
				$tags = array_count_values(array_column($rows, 'tag'));
				$worst = isset($tags['UNEXPLAINED']) ? 'UNEXPLAINED' : array_keys($tags)[0];
				$counts[$worst] = (isset($counts[$worst]) ? $counts[$worst] : 0) + 1;
				if (count($rows) <= 10) {
					foreach ($rows as $r) {
						$lines[] = $r['line'];
					}
					continue;
				}
				$kinds = array_count_values(array_column($rows, 'kind'));
				$desc = array();
				foreach ($kinds as $kd => $n) {
					$desc[] = "$n $kd";
				}
				$tag_desc = array();
				foreach ($tags as $t => $n) {
					$tag_desc[] = "{$t}×{$n}";
				}
				$lines[] = sprintf('  - `%s`: %s values (%s)  **[%s]**', $field, implode(', ', $desc), implode(' ', $tag_desc), $worst);
			}
		}
		$lines[] = '';
	}
}

ksort($counts);
$summary = array();
foreach ($counts as $tag => $n) {
	$summary[] = "$tag: $n";
}
$titles = array();
foreach ($ledger['rules'] as $r) {
	$titles[] = '- ' . $r['id'] . ' — ' . $r['title'];
}
array_splice($lines, 4, 0, array('', '**Summary:** ' . ($summary ? implode(' · ', $summary) : 'no differences'), '', 'Ledger:', implode("\n", $titles)));

$report = BL_OUT_DIR . "/diff-$x-$y.md";
file_put_contents($report, implode("\n", $lines) . "\n");
echo ($summary ? implode("\n", $summary) : 'no differences') . "\n";
echo "Report: tests/Baselines/out/diff-$x-$y.md\n";
exit(!empty($counts['UNEXPLAINED']) ? 1 : 0);
