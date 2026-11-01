<?php
/**
 * Show or switch which FastAPI the legacy editor uses.
 *
 *   php tests/Baselines/env.php status
 *   php tests/Baselines/env.php use B    # legacy editor -> FastAPI before (8001)
 *   php tests/Baselines/env.php use C    # legacy editor -> its own config (FastAPI current, 8000)
 *
 * B writes application/config/production/editor.php in the legacy checkout. That file
 * loads the normal config/editor.php and changes only data_api_url; it is not in git.
 * C deletes it. The feature editor (env A) is never touched.
 */

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/lib.php';

$cfg = bl_load_envs();
$args = array_slice($argv, 1);
$cmd = isset($args[0]) ? $args[0] : 'status';

$status = function () use ($cfg) {
	foreach ($cfg['fastapi'] as $name => $url) {
		$res = @bl_http_json('GET', $url . 'status', null, 5);
		$dir = $name === 'before' ? '/Volumes/webdev/metadata-editor-fastapi-before' : '/Volumes/webdev/metadata-editor-fastapi';
		printf("FastAPI %-8s %-26s %s  (%s)\n", $name, $url, $res['status'] === 200 ? 'up' : 'DOWN', bl_git_head($dir));
	}
	$url = bl_legacy_override_url($cfg);
	printf("Legacy editor uses  %s\n", $url ? $url . '  (override: env B)' : 'its config/editor.php  (env C)');
	foreach ($cfg['envs'] as $name => $env) {
		$key = $env['api_key'] !== '' ? 'key set' : 'NO API KEY';
		printf("Env %s  %-50s %s\n", $name, $env['label'], $key);
	}
};

if ($cmd === 'status') {
	$status();
	exit(0);
}

if ($cmd === 'use' && isset($args[1])) {
	$target = strtoupper($args[1]);
	$path = bl_legacy_override_path($cfg);
	if ($target === 'B') {
		if (!is_dir(dirname($path))) {
			mkdir(dirname($path), 0777, true);
		}
		$url = $cfg['fastapi']['before'];
		file_put_contents($path, "<?php\n"
			. "// Written by metadata-editor-feature/tests/Baselines/env.php (env B). Not in git.\n"
			. "// Points this editor at the pre-change FastAPI. Remove with `php tests/Baselines/env.php use C`.\n"
			. "include APPPATH . 'config/editor.php';\n"
			. "\$config['editor']['data_api_url'] = '" . addslashes($url) . "';\n");
		echo "Legacy editor -> $url\n";
	} elseif ($target === 'C') {
		if (is_file($path)) {
			unlink($path);
			@rmdir(dirname($path));
		}
		echo "Legacy editor -> its own config/editor.php\n";
	} else {
		fwrite(STDERR, "use B or C (A is the feature editor and needs no switch)\n");
		exit(2);
	}
	$status();
	exit(0);
}

fwrite(STDERR, "usage: env.php status | use B | use C\n");
exit(2);
