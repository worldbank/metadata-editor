<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Unique variable names for a data file import.
 *
 * Variable names in a data file are compared ignoring case and accents (the collation of
 * editor_variables.name), on purpose: x and X, or cafe and café, are the same name. A data
 * file can still hold such pairs (Stata and CSV keep them apart), so the import renames the
 * later one instead of refusing the file:
 *
 * - the first variable in file order keeps its name; a later one that clashes gets the
 *   first free suffix: X -> X_1, then X_2, ... (a suffix skips names the file itself uses
 *   when the caller reserved them first, see reserve())
 * - a name that matches a variable already in the data file takes that variable's spelling
 *   (a re-import with "age" updates the existing "AGE");
 * - the result depends only on the file order and the variables already there, so a
 *   re-import of the same file lands on the same names (X -> X_1 again, which then exists).
 *
 * The caller records the file's own name on the variable (doc.name_in_file) and renames the
 * CSV column to match (Editor_datafile_model::apply_variable_renames).
 *
 * The comparison key comes from the database (Editor_variable_model::name_keys), so the
 * rule here matches what MySQL treats as equal.
 */
class Variable_name_resolver
{
	/** Longest name after a suffix is added, so it stays valid for Stata 13 and SAS. */
	const MAX_LENGTH = 32;

	/**
	 * State carried across import chunks.
	 *
	 * @param string[] $existing_names Variables already in the data file
	 * @param callable $key name => comparison key
	 * @return array
	 */
	public static function init_state(array $existing_names, callable $key)
	{
		$existing = array();
		foreach ($existing_names as $name) {
			$name = (string) $name;
			$k = $key($name);
			if (!isset($existing[$k])) {
				$existing[$k] = $name;
			}
		}
		return array('existing' => $existing, 'claimed' => array(), 'reserved' => array());
	}

	/**
	 * Reserve the names the file itself uses before any is resolved, so a suffix never takes
	 * a name that comes later in the file (A -> A_1 while the file also has a_1). Optional:
	 * without it, names are only known as they arrive.
	 *
	 * @param string[] $names All incoming names (file order)
	 */
	public static function reserve(array $names, callable $key, array &$state)
	{
		foreach ($names as $name) {
			$k = $key((string) $name);
			if (!isset($state['existing'][$k]) && !isset($state['reserved'][$k])) {
				$state['reserved'][$k] = (string) $name;
			}
		}
	}

	/**
	 * Final name for each incoming name, in file order.
	 *
	 * @param string[] $names Incoming names (file order)
	 * @param callable $key name => comparison key
	 * @param array $state From init_state(); updated
	 * @return array array('names' => [index => final name], 'renames' => [[from, to, reason, other], ...])
	 */
	public static function resolve(array $names, callable $key, array &$state)
	{
		$out = array();
		$renames = array();
		foreach (array_values($names) as $i => $name) {
			$name = (string) $name;
			$k = $key($name);
			if (isset($state['existing'][$k]) && !isset($state['claimed'][$k])) {
				$target = $state['existing'][$k];
				$state['claimed'][$k] = $target;
				if ($target !== $name) {
					$renames[] = array('from' => $name, 'to' => $target, 'reason' => 'existing', 'other' => $target);
				}
			} elseif (!isset($state['claimed'][$k])) {
				$target = $name;
				$state['claimed'][$k] = $target;
			} else {
				$other = $state['claimed'][$k];
				$target = null;
				for ($n = 1; $target === null; $n++) {
					$candidate = self::with_suffix($name, $n);
					$ck = $key($candidate);
					if (isset($state['claimed'][$ck]) || isset($state['reserved'][$ck])) {
						continue;
					}
					$target = isset($state['existing'][$ck]) ? $state['existing'][$ck] : $candidate;
					$state['claimed'][$ck] = $target;
				}
				$renames[] = array('from' => $name, 'to' => $target, 'reason' => 'duplicate', 'other' => $other);
			}
			$out[$i] = $target;
		}
		return array('names' => $out, 'renames' => $renames);
	}

	/**
	 * name_N, shortening the name when the suffix would make it longer than MAX_LENGTH
	 * (a name that is already longer is not shortened).
	 */
	public static function with_suffix($name, $n)
	{
		$suffix = '_' . (int) $n;
		$length = mb_strlen($name, 'UTF-8');
		if ($length <= self::MAX_LENGTH && $length + strlen($suffix) > self::MAX_LENGTH) {
			$name = mb_substr($name, 0, self::MAX_LENGTH - strlen($suffix), 'UTF-8');
		}
		return $name . $suffix;
	}

	/**
	 * Message for the import report.
	 */
	public static function message(array $rename)
	{
		if ($rename['reason'] === 'existing') {
			return 'Variable "' . $rename['from'] . '" in the data file matches the existing variable "'
				. $rename['to'] . '"; the existing name is kept.';
		}
		return 'Variable "' . $rename['from'] . '" was renamed to "' . $rename['to'] . '": its name is the same as "'
			. $rename['other'] . '" when upper/lower case and accents are ignored.';
	}
}
