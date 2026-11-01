<?php
/**
 * ValueKey tests for Variable_service (no database).
 * Run: php tests/Variable_value_key_test.php
 */

define('BASEPATH', __DIR__ . '/../system/');

require_once __DIR__ . '/../application/libraries/Variable_service.php';

function assert_eq($expected, $actual, $label)
{
	if ($expected !== $actual) {
		fwrite(STDERR, "FAIL {$label}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
		exit(1);
	}
	echo "OK {$label}\n";
}

assert_eq('1', Variable_service::value_key('1.0'), '1.0 shortest');
assert_eq('1', Variable_service::value_key(' 1.0 '), 'trim');
assert_eq('01', Variable_service::value_key('01'), 'leading zero kept');
assert_eq('1', Variable_service::value_key(1), 'int 1');
assert_eq('1.5', Variable_service::value_key('1.50'), 'trailing decimal zeros');
assert_eq('0', Variable_service::value_key('0.0'), 'zero');
assert_eq('', Variable_service::value_key(''), 'empty');
assert_eq('', Variable_service::value_key(null), 'null');
assert_eq('00', Variable_service::value_key('00'), 'double zero string');
assert_eq('-1.2', Variable_service::value_key('-1.20'), 'negative');
assert_eq(null, Variable_service::value_key(str_repeat('x', 256)), 'too long');
assert_eq(str_repeat('x', 255), Variable_service::value_key(str_repeat('x', 255)), 'max length');

echo "All ValueKey tests passed.\n";
