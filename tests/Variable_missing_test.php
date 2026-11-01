<?php
/**
 * Missing-value declaration rules in Variable_service (no database).
 * Model: docs/variable-subsystem/missing-values-model.md
 * Run: php tests/Variable_missing_test.php
 */

define('BASEPATH', __DIR__ . '/../system/');
error_reporting(E_ALL & ~E_DEPRECATED);

require_once __DIR__ . '/../application/libraries/Variable_service.php';

$failed = 0;
function check($expected, $actual, $label)
{
	global $failed;
	if ($expected !== $actual) {
		fwrite(STDERR, "FAIL {$label}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . PHP_EOL);
		$failed++;
		return;
	}
	echo "OK {$label}\n";
}

function v($value) { return array('kind' => 'value', 'value' => $value, 'range_min' => null, 'range_max' => null); }
function e($letter) { return array('kind' => 'extended', 'value' => $letter, 'range_min' => null, 'range_max' => null); }
function r($min, $max) { return array('kind' => 'range', 'value' => null, 'range_min' => $min, 'range_max' => $max); }

// canonical_code: Stata ".a" joins "a" on non-string variables only
check('a', Variable_service::canonical_code('.a', 'numeric'), 'canonical .a numeric');
check('a', Variable_service::canonical_code('.A', null), 'canonical .A unknown type');
check('.a', Variable_service::canonical_code('.a', 'character'), 'canonical .a string stays');
check('a', Variable_service::canonical_code('a', 'numeric'), 'canonical bare letter');
check('1', Variable_service::canonical_code('1.0', 'numeric'), 'canonical keeps ValueKey');
check('01', Variable_service::canonical_code('01', 'character'), 'canonical leading zero');

// normalize_missing
check(array(v('98'), v('99')), Variable_service::normalize_missing(array('values' => array('98', 99.0)), 'numeric'), 'codes');
check(array(e('a'), e('b')), Variable_service::normalize_missing(array('values' => array('.a', 'b')), 'numeric'), 'Stata letters numeric');
check(array(v('a')), Variable_service::normalize_missing(array('values' => array('a')), 'character'), 'letter on string var is a value');
check(array(v('a')), Variable_service::normalize_missing(array('values' => array('a')), null), 'bare letter, type unknown = value');
check(array(e('a')), Variable_service::normalize_missing(array('values' => array('.a')), null), 'dotted letter, type unknown = extended');
check(array(v('NA')), Variable_service::normalize_missing(array('values' => array('NA')), 'character'), 'string code');
check(array(r(-9.0, -1.0), r(null, 0.0), r(90.0, null)), Variable_service::normalize_missing(array('ranges' => array(
	array('min' => -9, 'max' => -1), array('lo' => null, 'hi' => 0), array('min' => '90', 'max' => ''),
)), 'numeric'), 'ranges incl. open ends and lo/hi');
check(array(r(-9.0, -1.0)), Variable_service::normalize_missing(array('ranges' => array(array('min' => -1, 'max' => -9))), 'numeric'), 'range bounds swapped');
check(array(), Variable_service::normalize_missing(array('ranges' => array(array('min' => null, 'max' => null), array('min' => 'x'))), 'numeric'), 'empty / non-numeric ranges dropped');
check(array(v('98')), Variable_service::normalize_missing(array('values' => array('98', '98.0')), 'numeric', array('98')), 'duplicates collapse');
check(array(v('9')), Variable_service::normalize_missing(array('values' => array('Sysmiss', '.', '')), 'numeric', array('9')), 'Sysmiss and . are not declarations; flagged codes added');
check(array(), Variable_service::normalize_missing(null, 'numeric'), 'nothing declared');

// missing_to_invalrng
check(array('values' => array('98', '.a')), Variable_service::missing_to_invalrng(array(v('98'), e('a'))), 'invalrng values');
check(array('values' => array('999'), 'ranges' => array(array('min' => -9.0, 'max' => -1.0))), Variable_service::missing_to_invalrng(array(r(-9.0, -1.0), v('999'))), 'invalrng ranges');
check(array('values' => array()), Variable_service::missing_to_invalrng(array()), 'invalrng empty');
$round = Variable_service::normalize_missing(Variable_service::missing_to_invalrng(array(v('98'), e('a'), r(null, -1.0))), 'numeric');
check(array(v('98'), e('a'), r(null, -1.0)), $round, 'invalrng round trip');

// is_missing_code
$rows = array(v('98'), e('a'), r(-9.0, -1.0), r(990.0, null));
check(true, Variable_service::is_missing_code('98', $rows), 'code declared');
check(true, Variable_service::is_missing_code('a', $rows), 'extended declared');
check(true, Variable_service::is_missing_code('-5', $rows), 'inside range');
check(true, Variable_service::is_missing_code('-9', $rows), 'range inclusive min');
check(true, Variable_service::is_missing_code('1000', $rows), 'open-ended range');
check(false, Variable_service::is_missing_code('0', $rows), 'outside range');
check(false, Variable_service::is_missing_code('b', $rows), 'other letter');
check(false, Variable_service::is_missing_code('x', array(r(null, null))), 'text never inside a range');

// display_code
check('.a', Variable_service::display_code('a', $rows), 'display extended');
check('b', Variable_service::display_code('b', $rows), 'display undeclared letter');
check('98', Variable_service::display_code('98', $rows), 'display code');

// missing_reason (grid locks the checkbox for 'range')
check('code', Variable_service::missing_reason('98', $rows), 'reason code');
check('code', Variable_service::missing_reason('a', $rows), 'reason extended');
check('range', Variable_service::missing_reason('-3', $rows), 'reason range');
check(null, Variable_service::missing_reason('5', $rows), 'reason none');

// missing_for_data_api
check(array(98, 'a', array('lo' => -9.0, 'hi' => -1.0)), Variable_service::missing_for_data_api(array(v('98'), e('a'), r(-9.0, -1.0)), 'numeric'), 'stats request numeric');
check(array(1.5), Variable_service::missing_for_data_api(array(v('1.5')), 'numeric'), 'decimal code');
check(array('98', 'NA'), Variable_service::missing_for_data_api(array(v('98'), v('NA')), 'character'), 'string var keeps strings');

if ($failed) {
	fwrite(STDERR, "$failed failed\n");
	exit(1);
}
echo "All missing-value rule tests passed.\n";
