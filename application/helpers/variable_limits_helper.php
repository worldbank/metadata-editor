<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Limits on computing frequency distributions.
 *
 * A frequency list is never truncated. A partial distribution renders as a real one —
 * percentages divide by valid cases, so the bars simply stop adding up — and DDI has no
 * way to say "these are the top N". So these limits decide whether the list is computed
 * at all, and a variable that is skipped still reports distinct_value_count and
 * labelled_value_count, plus the reason, so the choice moves to the user.
 *
 * Both are per variable. Nothing limits a file or a project in aggregate: a variable is
 * judged on its own values, so the same variable always gets the same answer.
 *
 * Both return 0 when unlimited.
 */

if (!function_exists('variable_frequency_auto_limit')) {

	/**
	 * Distinct values above which frequencies are not computed unless the user asks.
	 */
	function variable_frequency_auto_limit()
	{
		return variable_frequency_config_int('variable_frequency_auto_limit', 5000);
	}
}

if (!function_exists('variable_frequency_max_limit')) {

	/**
	 * Distinct values above which frequencies are refused even when explicitly requested.
	 */
	function variable_frequency_max_limit()
	{
		return variable_frequency_config_int('variable_frequency_max_limit', 10000);
	}
}

if (!function_exists('variable_frequency_limits')) {

	/**
	 * The limits as sent to the stats service, which cannot read this config itself.
	 */
	function variable_frequency_limits()
	{
		return array(
			'frequency_auto_limit' => variable_frequency_auto_limit(),
			'frequency_max_limit' => variable_frequency_max_limit(),
		);
	}
}

if (!function_exists('variable_frequency_config_int')) {

	function variable_frequency_config_int($key, $default)
	{
		$ci =& get_instance();
		$value = $ci->config->item($key);

		if ($value === false || $value === null || $value === '') {
			return (int) $default;
		}

		return max(0, (int) $value);
	}
}

if (!function_exists('variable_frequency_skip_reason')) {

	/**
	 * Why a frequency list was not computed, or null when the count is within limits.
	 * Shared vocabulary with the stats service; see docs/variable-subsystem/plan.md §4.1.
	 */
	function variable_frequency_skip_reason($distinct_value_count, $requested = false)
	{
		$distinct_value_count = (int) $distinct_value_count;
		$max = variable_frequency_max_limit();

		if ($max > 0 && $distinct_value_count > $max) {
			return 'over_max_limit';
		}

		if ($requested) {
			return null;
		}

		$auto = variable_frequency_auto_limit();
		if ($auto > 0 && $distinct_value_count > $auto) {
			return 'over_auto_limit';
		}

		return null;
	}
}
