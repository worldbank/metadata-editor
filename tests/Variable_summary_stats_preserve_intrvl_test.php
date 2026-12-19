<?php
/**
 * Refresh summary stats must not overwrite a saved interval type.
 * Run: php tests/Variable_summary_stats_preserve_intrvl_test.php
 */

define('BASEPATH', __DIR__);

/**
 * Standalone copy of Editor_variable_model::update_summary_stats merge rules
 * (keeps the test free of CodeIgniter bootstrap).
 */
function update_summary_stats_merge($variable, $stats)
{
	$summary_stats_elements = array(
		'var_intrvl',
		'var_valrng',
		'var_sumstat',
		'var_catgry',
		'var_format',
		'var_invalrng'
	);

	foreach ($summary_stats_elements as $element) {
		if (!isset($stats[$element])) {
			continue;
		}
		if ($element === 'var_catgry'
			&& isset($variable['sum_stats_options']['freq'])
			&& $variable['sum_stats_options']['freq'] === false) {
			continue;
		}
		if ($element === 'var_intrvl' && isset($variable['var_intrvl']) && $variable['var_intrvl'] !== '') {
			continue;
		}
		$variable[$element] = $stats[$element];
		if ($element === 'var_intrvl') {
			$variable['interval_type'] = $stats[$element];
		}
	}
	return $variable;
}

$n = 0;
function ok($cond, $label)
{
	global $n;
	$n++;
	if (!$cond) {
		fwrite(STDERR, "FAIL: $label\n");
		exit(1);
	}
}

$stats = array(
	'var_intrvl' => 'contin',
	'var_sumstat' => array(array('type' => 'vald', 'value' => 10)),
	'var_catgry' => array(array('value' => '1', 'stats' => array(array('type' => 'freq', 'value' => 3)))),
);

$kept = update_summary_stats_merge(
	array(
		'var_intrvl' => 'discrete',
		'sum_stats_options' => array('freq' => true),
	),
	$stats
);
ok($kept['var_intrvl'] === 'discrete', 'preserves existing discrete var_intrvl');
ok(isset($kept['var_sumstat']), 'still merges other summary stats');
ok(isset($kept['var_catgry']), 'still merges frequencies when freq enabled');

$applied = update_summary_stats_merge(
	array('name' => 'age'),
	$stats
);
ok($applied['var_intrvl'] === 'contin', 'applies inferred var_intrvl when unset');
ok(isset($applied['interval_type']) && $applied['interval_type'] === 'contin', 'sets interval_type when applying');

$empty = update_summary_stats_merge(
	array('var_intrvl' => ''),
	$stats
);
ok($empty['var_intrvl'] === 'contin', 'applies inferred var_intrvl when empty string');

$skip_freq = update_summary_stats_merge(
	array(
		'var_intrvl' => 'discrete',
		'var_catgry' => array(array('value' => 'keep')),
		'sum_stats_options' => array('freq' => false),
	),
	$stats
);
ok($skip_freq['var_catgry'][0]['value'] === 'keep', 'does not overwrite categories when freq disabled');

echo "OK ($n assertions)\n";
