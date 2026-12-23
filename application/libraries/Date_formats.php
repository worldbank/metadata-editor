<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Date information of a variable, kept in its DDI-aligned var_format:
 *
 *   var_format.name      the display format (%td, %tm, DATE11, DATETIME20, F8.2), stored
 *                        in editor_variables.field_format; DDI <varFormat formatname>.
 *   var_format.category  date | datetime | time, absent for other variables; stored in
 *                        editor_variables.doc. DDI <varFormat category> allows only date,
 *                        time, currency and other, so datetime is written as date and read
 *                        back from the format name.
 *   var_format.source_name / source_category
 *                        what the data file said at the last import, read-only. A re-import
 *                        replaces name and category only while they still equal these, so
 *                        a user's edit survives.
 *
 *   var_format.pattern   the application-neutral date format users choose, one of PATTERNS
 *                        (YYYY-MM-DD, YYYY-MM, MM/DD/YYYY, YYYY-MM-DD hh:mm:ss, hh:mm, ...).
 *                        It also says how detailed the dates are (full date, month, year,
 *                        date and time, time), so the category follows from it. Export turns
 *                        it into each application's format (export_formats()); DDI gets the
 *                        ISO 8601 pattern for that detail (ddi_pattern()). Set from the
 *                        file's format on import (pattern_from_format()). Variables stored
 *                        by earlier versions have precision + display instead, read by
 *                        effective_pattern() until migration 20261222000003 converts them.
 *
 * The classifier matches the stats service (metadata-editor-fastapi
 * src/utils/date_formats.py): change both together.
 */
class Date_formats
{
	const CATEGORIES = array('date', 'datetime', 'time');

	/**
	 * Date formats users choose from, in the order the editor lists them (ISO 8601 first).
	 *
	 * category / unit: what the pattern records (unit: day, week, month, quarter, halfyear,
	 * year; second for date-times; time for times). stata / spss / sas: the format written
	 * for each application. shows: what an application displays when it has no exact
	 * equivalent (the value written is the same). CSV and JSON always get ISO 8601 values.
	 */
	const PATTERNS = array(
		'YYYY-MM-DD' => array('category' => 'date', 'unit' => 'day', 'example' => '2020-01-15',
			'stata' => '%tdCCYY-NN-DD', 'spss' => 'SDATE10', 'sas' => 'YYMMDD10', 'shows' => array('spss' => '2020/01/15')),
		'YYYY-MM' => array('category' => 'date', 'unit' => 'month', 'example' => '2020-01',
			'stata' => '%tmCCYY-NN', 'spss' => 'MOYR8', 'sas' => 'MONYY7', 'shows' => array('spss' => 'JAN 2020', 'sas' => 'JAN2020')),
		'YYYY-Qn' => array('category' => 'date', 'unit' => 'quarter', 'example' => '2020-Q1',
			'stata' => '%tq', 'spss' => 'QYR6', 'sas' => 'YYQ6', 'shows' => array('stata' => '2020q1', 'spss' => '1 Q 2020', 'sas' => '2020Q1')),
		'YYYY-Www' => array('category' => 'date', 'unit' => 'week', 'example' => '2020-W03',
			'stata' => '%tw', 'spss' => 'WKYR8', 'sas' => 'DATE9', 'shows' => array('stata' => '2020w3', 'spss' => '3 WK 2020', 'sas' => '15JAN2020')),
		'YYYY-Hn' => array('category' => 'date', 'unit' => 'halfyear', 'example' => '2020-H1',
			'stata' => '%th', 'spss' => 'DATE11', 'sas' => 'DATE9', 'shows' => array('stata' => '2020h1', 'spss' => '15-JAN-2020', 'sas' => '15JAN2020')),
		'YYYY' => array('category' => 'date', 'unit' => 'year', 'example' => '2020',
			'stata' => '%ty', 'spss' => 'F4.0', 'sas' => 'YEAR4', 'shows' => array()),
		'MM/DD/YYYY' => array('category' => 'date', 'unit' => 'day', 'example' => '01/15/2020',
			'stata' => '%tdNN/DD/CCYY', 'spss' => 'ADATE10', 'sas' => 'MMDDYY10', 'shows' => array()),
		'DD/MM/YYYY' => array('category' => 'date', 'unit' => 'day', 'example' => '15/01/2020',
			'stata' => '%tdDD/NN/CCYY', 'spss' => 'EDATE10', 'sas' => 'DDMMYY10', 'shows' => array('spss' => '15.01.2020')),
		'DD.MM.YYYY' => array('category' => 'date', 'unit' => 'day', 'example' => '15.01.2020',
			'stata' => '%tdDD.NN.CCYY', 'spss' => 'EDATE10', 'sas' => 'DDMMYYP10', 'shows' => array()),
		'DD Mon YYYY' => array('category' => 'date', 'unit' => 'day', 'example' => '15 Jan 2020',
			'stata' => '%tdDD_Mon_CCYY', 'spss' => 'DATE11', 'sas' => 'DATE9', 'shows' => array('spss' => '15-JAN-2020', 'sas' => '15JAN2020')),
		'Mon YYYY' => array('category' => 'date', 'unit' => 'month', 'example' => 'Jan 2020',
			'stata' => '%tmMon_CCYY', 'spss' => 'MOYR8', 'sas' => 'MONYY7', 'shows' => array('spss' => 'JAN 2020', 'sas' => 'JAN2020')),
		'YYYY-MM-DD hh:mm:ss' => array('category' => 'datetime', 'unit' => 'second', 'example' => '2020-01-15 13:30:05',
			'stata' => '%tcCCYY-NN-DD_HH:MM:SS', 'spss' => 'YMDHMS19', 'sas' => 'DATETIME20', 'shows' => array('sas' => '15JAN2020:13:30:05')),
		'DD Mon YYYY hh:mm:ss' => array('category' => 'datetime', 'unit' => 'second', 'example' => '15 Jan 2020 13:30:05',
			'stata' => '%tcDD_Mon_CCYY_HH:MM:SS', 'spss' => 'DATETIME20', 'sas' => 'DATETIME20', 'shows' => array('spss' => '15-JAN-2020 13:30:05', 'sas' => '15JAN2020:13:30:05')),
		'hh:mm:ss' => array('category' => 'time', 'unit' => 'time', 'example' => '13:30:05',
			'stata' => '%tcHH:MM:SS', 'spss' => 'TIME8', 'sas' => 'TIME8', 'shows' => array()),
		'hh:mm' => array('category' => 'time', 'unit' => 'time', 'example' => '13:30',
			'stata' => '%tcHH:MM', 'spss' => 'TIME5', 'sas' => 'TIME5', 'shows' => array()),
	);

	/** Pattern a file's plain format (or no format) stands for, per unit. */
	const DEFAULT_PATTERNS = array(
		'day' => 'YYYY-MM-DD', 'second' => 'YYYY-MM-DD hh:mm:ss', 'time' => 'hh:mm:ss',
		'month' => 'YYYY-MM', 'quarter' => 'YYYY-Qn', 'halfyear' => 'YYYY-Hn',
		'week' => 'YYYY-Www', 'year' => 'YYYY',
	);

	/** Default pattern per category. */
	const CATEGORY_PATTERNS = array('date' => 'YYYY-MM-DD', 'datetime' => 'YYYY-MM-DD hh:mm:ss', 'time' => 'hh:mm:ss');

	/** What CSV and JSON exports write, per unit (week and half-year keep the full date). */
	const TEXT_EXAMPLES = array(
		'day' => '2020-01-15', 'second' => '2020-01-15 13:30:05', 'time' => '13:30:05',
		'month' => '2020-01', 'quarter' => '2020-Q1', 'halfyear' => '2020-01-15',
		'week' => '2020-01-15', 'year' => '2020',
	);

	/** ISO 8601 pattern written as DDI formatname (schema="ISO"), per unit. */
	const DDI_PATTERNS = array(
		'day' => 'YYYY-MM-DD', 'second' => 'YYYY-MM-DDThh:mm:ss', 'time' => 'hh:mm:ss',
		'month' => 'YYYY-MM', 'quarter' => 'YYYY-Qq', 'halfyear' => 'YYYY-Hh',
		'week' => 'YYYY-Www', 'year' => 'YYYY',
	);

	private static $stata_unit = array(
		'd' => 'day', 'c' => 'second', 'C' => 'second', 'm' => 'month', 'q' => 'quarter',
		'h' => 'halfyear', 'w' => 'week', 'y' => 'year', 'b' => 'bday',
	);

	private static $spss_unit = array(
		'DATE' => 'day', 'ADATE' => 'day', 'EDATE' => 'day', 'SDATE' => 'day', 'JDATE' => 'day',
		'MOYR' => 'month', 'QYR' => 'quarter', 'WKYR' => 'week',
		'DATETIME' => 'second', 'YMDHMS' => 'second',
		'TIME' => 'time', 'DTIME' => 'time', 'MTIME' => 'time',
	);

	/** SPSS format family => the pattern it shows (others: the default for their unit). */
	private static $spss_pattern = array(
		'ADATE' => 'MM/DD/YYYY', 'EDATE' => 'DD.MM.YYYY',
	);

	/** precision + display of variables stored before patterns (2026-12-22) => pattern. */
	private static $legacy_display = array(
		'd_mon_y' => array('day' => 'DD Mon YYYY', 'second' => 'DD Mon YYYY hh:mm:ss'),
		'm_d_y' => array('day' => 'MM/DD/YYYY'), 'd_m_y' => array('day' => 'DD/MM/YYYY'),
		'd_m_y_dot' => array('day' => 'DD.MM.YYYY'), 'mon_y' => array('month' => 'Mon YYYY'),
		'h_m' => array('time' => 'hh:mm'),
	);

	/** editor_variables.field_format is varchar(50). */
	const MAX_NAME_LENGTH = 50;

	private static $spss = array(
		'DATE' => 'date', 'ADATE' => 'date', 'EDATE' => 'date', 'SDATE' => 'date',
		'JDATE' => 'date', 'QYR' => 'date', 'MOYR' => 'date', 'WKYR' => 'date',
		'DATETIME' => 'datetime', 'YMDHMS' => 'datetime',
		'TIME' => 'time', 'DTIME' => 'time', 'MTIME' => 'time',
	);

	/**
	 * date, datetime or time for a Stata or SPSS display format; null otherwise.
	 *
	 * @param mixed $format
	 * @return string|null
	 */
	public static function category($format)
	{
		if (!is_string($format)) {
			return null;
		}
		$format = trim($format);
		if ($format === '') {
			return null;
		}
		if (preg_match('/^%-?t([cCdwmqhyb])(.*)$/', $format, $m)) {
			if ($m[1] === 'c' || $m[1] === 'C') {
				$clock_only = $m[2] !== ''
					&& preg_match('/^[Hh]{1,2}(:MM(:SS(\.s{1,3})?)?)?(\s?(am|pm|AM|PM))?$/', $m[2]);
				return $clock_only ? 'time' : 'datetime';
			}
			return 'date';
		}
		if ($format[0] === '%') {
			return null;
		}
		if (preg_match('/^([A-Z]+)\d*(\.\d*)?$/', strtoupper($format), $m)) {
			return isset(self::$spss[$m[1]]) ? self::$spss[$m[1]] : null;
		}
		return null;
	}

	/**
	 * Valid category or null.
	 *
	 * @param mixed $category
	 * @return string|null
	 */
	public static function normalize_category($category)
	{
		if (!is_string($category)) {
			return null;
		}
		$category = strtolower(trim($category));
		return in_array($category, self::CATEGORIES, true) ? $category : null;
	}

	/**
	 * DDI <varFormat category> for an editor category (date, time or null).
	 */
	public static function to_ddi_category($category)
	{
		$category = self::normalize_category($category);
		if ($category === 'datetime') {
			return 'date';
		}
		return $category;
	}

	/**
	 * Editor category from DDI <varFormat category> and formatname: the format name
	 * decides when it is a date format (so %tc reads back as datetime), otherwise
	 * DDI date / time is kept as it is.
	 */
	public static function from_ddi($ddi_category, $format_name)
	{
		$from_name = self::category($format_name);
		if ($from_name !== null) {
			return $from_name;
		}
		$ddi = is_string($ddi_category) ? strtolower(trim($ddi_category)) : '';
		return in_array($ddi, array('date', 'time'), true) ? $ddi : null;
	}

	/**
	 * Format name fit for editor_variables.field_format, or null.
	 */
	public static function storable_name($name)
	{
		if (!is_string($name)) {
			return null;
		}
		$name = trim($name);
		if ($name === '' || strlen($name) > self::MAX_NAME_LENGTH) {
			return null;
		}
		return $name;
	}

	/**
	 * var_format as the stats service returns it, in the current shape: older services
	 * sent the format as data_format with an is_date flag instead of name / category.
	 *
	 * @param array $var_format
	 * @return array
	 */
	public static function from_service(array $var_format)
	{
		if (empty($var_format['name']) && !empty($var_format['data_format']) && is_string($var_format['data_format'])) {
			$var_format['name'] = $var_format['data_format'];
		}
		if (!isset($var_format['category']) && isset($var_format['name'])
			&& (!isset($var_format['type']) || $var_format['type'] === 'numeric')) {
			$category = self::category($var_format['name']);
			if ($category !== null) {
				$var_format['category'] = $category;
			}
		}
		unset($var_format['data_format'], $var_format['is_date']);
		return $var_format;
	}

	/**
	 * var_format of a newly imported variable: record what the file said as the source.
	 *
	 * @param array $var_format As the stats service returned it
	 * @return array
	 */
	public static function with_source(array $var_format)
	{
		$var_format = self::from_service($var_format);
		$name = isset($var_format['name']) ? self::storable_name($var_format['name']) : null;
		if ($name === null) {
			unset($var_format['name']);
		} else {
			$var_format['name'] = $name;
		}
		$category = self::normalize_category(isset($var_format['category']) ? $var_format['category'] : null);
		unset($var_format['category']);
		if ($category !== null) {
			$var_format['category'] = $category;
		}
		if ($name !== null) {
			$var_format['source_name'] = $name;
		}
		if ($category !== null) {
			$var_format['source_category'] = $category;
		}
		unset($var_format['pattern'], $var_format['precision'], $var_format['display']);
		if ($category !== null) {
			$var_format['pattern'] = self::pattern_for_source($name, $category);
		}
		return $var_format;
	}

	/**
	 * Pattern the file's format stands for, or the category's default.
	 */
	private static function pattern_for_source($name, $category)
	{
		$pattern = self::pattern_from_format($name, $category);
		return $pattern !== null ? $pattern : self::CATEGORY_PATTERNS[$category];
	}

	/**
	 * One-off backfill of a stored variable (migration 20261222000001): move the format
	 * from doc.var_format.data_format (or the old doc.var_format_original copy) into
	 * field_format and name the date category. A field_format already set is kept.
	 *
	 * @param string|null $field_format
	 * @param string|null $field_dtype
	 * @param array $doc editor_variables.doc
	 * @return array|null array('field_format' => ?string, 'doc' => array), or null when
	 *                    there is nothing to change
	 */
	public static function backfill($field_format, $field_dtype, array $doc)
	{
		$format = isset($doc['var_format']) && is_array($doc['var_format']) ? $doc['var_format'] : array();
		$original = isset($doc['var_format_original']) && is_array($doc['var_format_original']) ? $doc['var_format_original'] : array();
		$has_old = array_key_exists('data_format', $format) || array_key_exists('is_date', $format)
			|| array_key_exists('var_format_original', $doc);
		if (!$has_old) {
			return null;
		}

		$name = null;
		foreach (array($format, $original) as $source) {
			if (isset($source['data_format']) && is_string($source['data_format']) && trim($source['data_format']) !== '') {
				$name = self::storable_name($source['data_format']);
				break;
			}
		}
		$readstat = isset($format['readstat_type']) ? $format['readstat_type']
			: (isset($original['readstat_type']) ? $original['readstat_type'] : null);
		$is_text = $field_dtype === 'character' || $field_dtype === 'fixed' || $readstat === 'string';
		$category = ($name !== null && !$is_text) ? self::category($name) : null;

		unset($format['data_format'], $format['is_date']);
		if ($name !== null) {
			$format['source_name'] = $name;
		}
		if ($category !== null) {
			if (self::normalize_category(isset($format['category']) ? $format['category'] : null) === null) {
				$format['category'] = $category;
			}
			$format['source_category'] = $category;
		}

		unset($doc['var_format_original']);
		if ($format) {
			$doc['var_format'] = $format;
		} else {
			unset($doc['var_format']);
		}

		$out_format = ($field_format === null || $field_format === '') ? $name : $field_format;
		return array('field_format' => $out_format, 'doc' => $doc);
	}

	/**
	 * Re-import: take the file's format name and category unless the user changed them.
	 *
	 * A field counts as the user's when it differs from what the last import recorded as
	 * its source. With no source recorded, an empty field is filled and a set one kept.
	 *
	 * @param string|null $field_format editor_variables.field_format now
	 * @param array $doc_format editor_variables.doc['var_format'] now (may be empty)
	 * @param array $computed_format var_format from the stats service
	 * @return array|null array('field_format' => ?string, 'doc_format' => array), or null
	 *                    when the computed result carries no format (e.g. read from CSV)
	 */
	public static function refresh_from_file($field_format, array $doc_format, array $computed_format)
	{
		$computed_format = self::from_service($computed_format);
		$new_name = isset($computed_format['name']) ? self::storable_name($computed_format['name']) : null;
		if ($new_name === null) {
			return null;
		}
		$new_category = self::normalize_category(isset($computed_format['category']) ? $computed_format['category'] : null);

		$has_source = array_key_exists('source_name', $doc_format);
		$old_source_name = $has_source ? $doc_format['source_name'] : null;
		$old_source_category = isset($doc_format['source_category']) ? $doc_format['source_category'] : null;
		$current_name = ($field_format === null || $field_format === '') ? null : (string) $field_format;
		$current_category = self::normalize_category(isset($doc_format['category']) ? $doc_format['category'] : null);

		$out_name = $current_name;
		if ($current_name === null || ($has_source && $current_name === $old_source_name)) {
			$out_name = $new_name;
		}

		$category_untouched = $has_source
			? $current_category === $old_source_category
			: $current_category === null;
		if ($category_untouched) {
			unset($doc_format['category']);
			if ($new_category !== null) {
				$doc_format['category'] = $new_category;
			}
		}

		$doc_format['source_name'] = $new_name;
		unset($doc_format['source_category']);
		if ($new_category !== null) {
			$doc_format['source_category'] = $new_category;
		}
		foreach (array('schema', 'readstat_type') as $key) {
			if (isset($computed_format[$key])) {
				$doc_format[$key] = $computed_format[$key];
			}
		}

		// The pattern follows the file unless the user changed it: it counts as the user's
		// when it differs from what the previous source stood for.
		$final_category = self::normalize_category(isset($doc_format['category']) ? $doc_format['category'] : null);
		// Judged with the category the variable had before this refresh.
		$before = $doc_format;
		$before['category'] = $current_category;
		$current = $current_category !== null ? self::effective_pattern($before) : null;
		$has_pattern = isset($doc_format['pattern']) || isset($doc_format['precision']);
		$old_category = self::normalize_category($old_source_category);
		$pattern_untouched = !$has_pattern
			|| ($old_category !== null && $current === self::pattern_for_source($old_source_name, $old_category));
		unset($doc_format['pattern'], $doc_format['precision'], $doc_format['display']);
		if ($final_category !== null) {
			$doc_format['pattern'] = $pattern_untouched || $current === null
				? self::pattern_for_source($new_name, $final_category)
				: self::normalize_pattern($final_category, $current);
		}
		// Keys the stats service no longer sends (2026-12): the format moved to name/category.
		unset($doc_format['data_format'], $doc_format['is_date']);

		return array('field_format' => $out_name, 'doc_format' => $doc_format);
	}

	/**
	 * Unit (day, week, month, quarter, halfyear, year, second, time) of a pattern, or null.
	 */
	public static function pattern_unit($pattern)
	{
		return is_string($pattern) && isset(self::PATTERNS[$pattern]) ? self::PATTERNS[$pattern]['unit'] : null;
	}

	/**
	 * The pattern when it is valid for the category, else the category's default; null
	 * when the category is not a date.
	 */
	public static function normalize_pattern($category, $pattern)
	{
		$category = self::normalize_category($category);
		if ($category === null) {
			return null;
		}
		if (is_string($pattern) && isset(self::PATTERNS[$pattern]) && self::PATTERNS[$pattern]['category'] === $category) {
			return $pattern;
		}
		return self::CATEGORY_PATTERNS[$category];
	}

	/**
	 * Category of a pattern, or null.
	 */
	public static function pattern_category($pattern)
	{
		return is_string($pattern) && isset(self::PATTERNS[$pattern]) ? self::PATTERNS[$pattern]['category'] : null;
	}

	/**
	 * Application and unit of a Stata or SPSS date format, or null.
	 *
	 * @return array|null array(app, unit) with app stata|spss
	 */
	public static function format_unit($format)
	{
		if (self::category($format) === null) {
			return null;
		}
		$format = trim($format);
		if (preg_match('/^%-?t([cCdwmqhyb])/', $format, $m)) {
			if (self::category($format) === 'time') {
				return array('stata', 'time');
			}
			return array('stata', self::$stata_unit[$m[1]]);
		}
		if (preg_match('/^([A-Z]+)/', strtoupper($format), $m) && isset(self::$spss_unit[$m[1]])) {
			return array('spss', self::$spss_unit[$m[1]]);
		}
		return null;
	}

	/**
	 * Pattern a file's date format stands for: the pattern written as that format, else the
	 * default pattern for its unit (%td -> YYYY-MM-DD, %tdNN/DD/CCYY -> MM/DD/YYYY,
	 * %tm -> YYYY-MM, ADATE10 -> MM/DD/YYYY, TIME5 -> hh:mm).
	 *
	 * @param string|null $format
	 * @param string|null $category The variable's category (defaults to the format's own)
	 * @return string|null null when the format says nothing usable for this category
	 */
	public static function pattern_from_format($format, $category = null)
	{
		$parsed = self::format_unit($format);
		if ($parsed === null) {
			return null;
		}
		list($app, $unit) = $parsed;
		if ($unit === 'bday') {
			return null;
		}
		$category = $category !== null ? self::normalize_category($category) : self::category($format);
		if ($category === null) {
			return null;
		}
		if ($category === 'time' ? $unit !== 'time'
			: ($category === 'datetime' ? $unit !== 'second' : in_array($unit, array('second', 'time'), true))) {
			return null;
		}
		$format = trim($format);
		if ($app === 'stata') {
			$plain = preg_replace('/^%-?t[cC]/', '%tc', $format);
			$plain = preg_replace('/^%-t/', '%t', $plain);
			foreach (self::PATTERNS as $pattern => $info) {
				if ($info['unit'] === $unit && $info['stata'] === $plain) {
					return $pattern;
				}
			}
		} else {
			preg_match('/^([A-Z]+)(\d*)/', strtoupper($format), $m);
			if (isset(self::$spss_pattern[$m[1]]) && self::PATTERNS[self::$spss_pattern[$m[1]]]['unit'] === $unit) {
				return self::$spss_pattern[$m[1]];
			}
			if ($unit === 'time' && $m[2] !== '' && (int) $m[2] <= 5) {
				return 'hh:mm';
			}
		}
		return self::DEFAULT_PATTERNS[$unit];
	}

	/**
	 * Pattern in force: the stored one; for variables stored before patterns, the one
	 * their precision + display stand for; else the one of the display format name, then
	 * of the file's format; else the category's default. Null when not a date.
	 */
	public static function effective_pattern(array $var_format)
	{
		$category = self::normalize_category(isset($var_format['category']) ? $var_format['category'] : null);
		if ($category === null) {
			return null;
		}
		$pattern = isset($var_format['pattern']) ? $var_format['pattern'] : null;
		if (is_string($pattern) && self::pattern_category($pattern) === $category) {
			return $pattern;
		}
		$precision = isset($var_format['precision']) ? $var_format['precision'] : null;
		if (is_string($precision)) {
			$unit = $category === 'time' ? 'time' : ($category === 'datetime' ? 'second' : $precision);
			if (isset(self::DEFAULT_PATTERNS[$unit]) && self::PATTERNS[self::DEFAULT_PATTERNS[$unit]]['category'] === $category) {
				$display = isset($var_format['display']) ? $var_format['display'] : null;
				if (is_string($display) && isset(self::$legacy_display[$display][$unit])) {
					return self::$legacy_display[$display][$unit];
				}
				return self::DEFAULT_PATTERNS[$unit];
			}
		}
		foreach (array('name', 'source_name') as $key) {
			$from_format = self::pattern_from_format(isset($var_format[$key]) ? $var_format[$key] : null, $category);
			if ($from_format !== null) {
				return $from_format;
			}
		}
		return self::CATEGORY_PATTERNS[$category];
	}

	/**
	 * Format to write for each application: from the pattern, except that the file's own
	 * format is kept for its own application while the pattern is the one it stands for.
	 *
	 * @param array $var_format category, pattern, source_name, source_category
	 * @return array|null array('unit' => ..., 'stata' => ..., 'spss' => ..., 'sas' => ...)
	 */
	public static function export_formats(array $var_format)
	{
		$category = self::normalize_category(isset($var_format['category']) ? $var_format['category'] : null);
		if ($category === null) {
			return null;
		}
		$pattern = self::effective_pattern($var_format);
		$info = self::PATTERNS[$pattern];
		$out = array('unit' => $info['unit'], 'stata' => $info['stata'], 'spss' => $info['spss'], 'sas' => $info['sas']);

		$source = isset($var_format['source_name']) ? $var_format['source_name'] : null;
		$source_category = isset($var_format['source_category']) ? $var_format['source_category'] : self::category($source);
		$parsed = self::format_unit($source);
		if ($parsed !== null && $source_category === $category
			&& self::pattern_from_format($source, $category) === $pattern) {
			$keep = trim($source);
			if ($parsed[0] === 'stata') {
				// %tC counts leap seconds; the values here do not, so write the plain clock.
				$keep = preg_replace('/^(%-?t)C/', '$1c', $keep);
			}
			$out[$parsed[0]] = $keep;
		}
		return $out;
	}

	/**
	 * ISO 8601 pattern for DDI <varFormat formatname> (schema="ISO"), or null.
	 */
	public static function ddi_pattern(array $var_format)
	{
		$pattern = self::effective_pattern($var_format);
		return $pattern === null ? null : self::DDI_PATTERNS[self::PATTERNS[$pattern]['unit']];
	}

	/**
	 * Category and pattern of a DDI ISO pattern (the reverse of ddi_pattern()), or null.
	 */
	public static function from_ddi_pattern($ddi_pattern)
	{
		if (!is_string($ddi_pattern)) {
			return null;
		}
		$unit = array_search(trim($ddi_pattern), self::DDI_PATTERNS, true);
		if ($unit === false) {
			return null;
		}
		$pattern = self::DEFAULT_PATTERNS[$unit];
		return array('category' => self::PATTERNS[$pattern]['category'], 'pattern' => $pattern);
	}

	/**
	 * Whether a stored text value is an ISO 8601 value export can read for the category
	 * (export parses text as ISO 8601: 2020-01-15, 2020-01-15 13:30:05, 13:30:05).
	 */
	public static function iso_readable($value, $category)
	{
		$value = trim((string) $value);
		$date = '(\d{4})-(\d{2})-(\d{2})';
		$clock = '([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d+)?)?';
		if ($category === 'time') {
			if (preg_match('/^' . $clock . '$/', $value)) {
				return true;
			}
		}
		if (!preg_match('/^' . $date . '([ T]' . $clock . ')?$/', $value, $m)) {
			return false;
		}
		return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
	}

	/**
	 * Date patterns for the variable editor.
	 */
	public static function ui_options()
	{
		return array(
			'patterns' => self::PATTERNS,
			'category_patterns' => self::CATEGORY_PATTERNS,
			'default_patterns' => self::DEFAULT_PATTERNS,
			'text_examples' => self::TEXT_EXAMPLES,
		);
	}
}
