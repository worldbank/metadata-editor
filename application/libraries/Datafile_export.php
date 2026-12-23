<?php  if ( ! defined('BASEPATH')) exit('No direct script access allowed');

/**
 * 
 * Export data file to formats [csv, dta, sav, rda, por, sas7bdat, xpt, xlsx, xls]
 * 
 */
class Datafile_export
{
	function __construct()
	{
		$this->ci =& get_instance();
		$this->ci->load->model("Editor_model");
		$this->ci->load->model("Editor_datafile_model");
		$this->ci->load->model("Editor_variable_model");
		//$this->ci->load->model("Editor_variable_groups_model");
	}
	

    /**
     * 
     *  Create params for data dictionary export
     * 
     * @param int $sid Project id
     * @param int $fid Data file id
     * @param string $format Export format (sav, dta, csv, etc.)
     * @param array $options Optional: 'export_options' => array (e.g. ['version' => 14] for .dta; extendable for other formats)
     * 
     */
    function get_export_params($sid, $fid, $format, $options = array())
    {
        $this->ci->Editor_model->check_project_data_current((int) $sid);
        $datafile_path=$this->ci->Editor_datafile_model->get_file_csv_path($sid,$fid);

        if (!$datafile_path){
            throw new Exception("Data file CSV not found");
        }
			
        if ($this->ci->Editor_model->is_microdata_sid($sid)) {
            $this->ci->load->model('Editor_variable_category_model');
        }

        $this->ci->db->select("uid,name,labl,field_dtype,field_format,is_weight,var_wgt_id,doc");
        $this->ci->db->where("sid",$sid);
        $this->ci->db->where("fid",$fid);        
        $variables=$this->ci->db->get("editor_variables")->result_array();
        $this->ci->load->library('Variable_service');
        $missing_decls=$this->ci->variable_service->missing_declarations_by_name($sid,$fid);

        $params=array(
            'file_path'=> realpath($datafile_path),
			'export_format'=>$format,
        );
        if ($format === 'dta' && !empty($options['export_options']) && is_array($options['export_options'])) {
            $params['export_options'] = $options['export_options'];
            if (isset($params['export_options']['version'])) {
                $v = (int) $params['export_options']['version'];
                if ($v < 8 || $v > 15) {
                    unset($params['export_options']['version']);
                } else {
                    $params['export_options']['version'] = $v;
                }
            }
        }

        $base_name = pathinfo($datafile_path, PATHINFO_FILENAME);
        $params['output_filename'] = $base_name;

        $dtype_map=array(
            //'numeric'=>'float',
            'string'=>'object',
            'character'=>'object'
        );

        $missing_values=array();

        foreach($variables as $variable){
            if (isset($variable['var_wgt_id']) && $variable['var_wgt_id']>0 ){
                $params['weights'][]=array(
                    'field'=>$variable['name'],
                    'weight_field'=>$this->ci->Editor_variable_model->get_name_by_var_wgt_id($sid,$variable['var_wgt_id'])
                );
            }
            
            // Declared missing values this format can store (see missings_for_format()).
            $decl = isset($missing_decls[trim($variable['name'])]) ? $missing_decls[trim($variable['name'])]['rows'] : array();
            if ($decl) {
                $fit = $this->missings_for_format($decl, $variable['field_dtype'], $format);
                if ($fit['missings']) {
                    $params['missings'][trim($variable['name'])] = $fit['missings'];
                }
            }

            if ($variable['field_dtype']!=''){
                if (isset($dtype_map[$variable['field_dtype']])){
                    $params['dtypes'][$variable['name']]= $dtype_map[$variable['field_dtype']];
                }
            }

			//value/labels
			$catgry_labels = array();
			if ($this->ci->Editor_model->is_microdata_sid($sid)) {
				$cats = $this->ci->Editor_variable_category_model->list_categories_all((int) $variable['uid']);
				foreach ($cats as $cat) {
					$catgry_labels[] = array(
						'value' => $cat['value'],
						'labl' => isset($cat['labl']) ? $cat['labl'] : '',
					);
				}
				$variable['metadata'] = array(
					'labl' => isset($variable['labl']) ? $variable['labl'] : '',
					'var_catgry_labels' => $catgry_labels,
				);
			} else {
				$this->ci->db->select('metadata');
				$this->ci->db->where('uid', (int) $variable['uid']);
				$meta_row = $this->ci->db->get('editor_variables')->row_array();
				$variable['metadata'] = $this->ci->Editor_model->decode_metadata(isset($meta_row['metadata']) ? $meta_row['metadata'] : '');
				if (isset($variable['metadata']['var_catgry_labels']) && is_array($variable['metadata']['var_catgry_labels'])) {
					$catgry_labels = $variable['metadata']['var_catgry_labels'];
				}
			}
			if (is_array($catgry_labels) && count($catgry_labels)>0){

                $tmp_code_labels=new stdClass();
                $has_code_labels=false;			
				foreach($catgry_labels as $cat_value_label){
                    if (isset($cat_value_label['labl']) && trim($cat_value_label['labl'])!=''){
                        $has_code_labels=true;
					    $tmp_code_labels->{$cat_value_label['value']}=$cat_value_label['labl'];
                    }
				}

                // validate value labels - SPSS supports string codes for value/labels while STATA does not
                // For stata, validate if value/labels contain string codes, if yes, exclude from export
                if (in_array($format, ['dta', 'sav']) && $has_code_labels) {
                    try{
                        $this->validate_variable_value_labels($variable, $tmp_code_labels, $format);
                    } catch (Exception $e) {
                        $has_code_labels=false;
                    }
                }

                if ($has_code_labels){
                    $params['value_labels'][$variable['name']]=$tmp_code_labels;
                }
			}

			//name/labels
			$params['name_labels'][$variable['name']]=$variable['metadata']['labl'] ?? '';
        }

        // Date variables: the data service writes them as dates of the target format.
        $date_formats = $this->date_formats_for_export($variables);
        if ($date_formats) {
            $params['date_formats'] = $date_formats;
        }

        // Numeric display formats (zero padding, decimals, separators): the data service
        // writes them to Stata / SPSS files, translating between the two where it can.
        $display_formats = $this->display_formats_for_export($variables, $date_formats);
        if ($display_formats) {
            $params['display_formats'] = $display_formats;
        }

        // A CSV written before its variables were renamed on import still has the file's
        // column names (Variable_name_resolver); rename them so the columns match.
        $this->ci->Editor_datafile_model->apply_variable_renames($sid, $fid);

        // Columns in DB but not in CSV
        $sync = $this->ci->Editor_datafile_model->get_columns_out_of_sync($sid, $fid);
        if (!empty($sync['columns_to_remove_from_csv'])) {
            $params['exclude_fields'] = $sync['columns_to_remove_from_csv'];
        }

        return $params;
    }

    /**
     * {name: {category, name, source_name}} for variables with a date category
     * (Date_formats): what the values are, the display format, and the format the data
     * file had, which tells the data service how the stored values are encoded.
     * Text variables are left out: their values are written as they are.
     *
     * @param array $variables editor_variables rows with field_dtype, field_format and doc
     * @return array
     */
    function date_formats_for_export(array $variables)
    {
        $this->ci->load->library('Date_formats');
        $out = array();
        foreach ($variables as $variable) {
            // Text variables count too: a CSV date column is text holding ISO dates.
            $doc = isset($variable['doc']) ? $variable['doc'] : null;
            if (is_string($doc)) {
                $doc = json_decode($doc, true);
            }
            $format = is_array($doc) && isset($doc['var_format']) && is_array($doc['var_format']) ? $doc['var_format'] : array();
            $category = Date_formats::normalize_category(isset($format['category']) ? $format['category'] : null);
            if ($category === null) {
                continue;
            }
            $entry = array('category' => $category);
            if (isset($variable['field_format']) && $variable['field_format'] !== '') {
                $entry['name'] = $variable['field_format'];
                $format['name'] = $variable['field_format'];
            }
            // Precision (unit) and the format to write for each application, from the
            // variable's neutral date settings (Date_formats::export_formats).
            $targets = Date_formats::export_formats($format);
            if ($targets) {
                $entry['unit'] = $targets['unit'];
                $entry['target_formats'] = array(
                    'stata' => $targets['stata'], 'spss' => $targets['spss'], 'sas' => $targets['sas'],
                );
            }
            if (!empty($format['source_name'])) {
                $entry['source_name'] = $format['source_name'];
            }
            // Storage type in the data file (int32, double, ...): Stata export keeps it.
            if (!empty($format['readstat_type'])) {
                $entry['readstat_type'] = $format['readstat_type'];
            }
            $out[trim($variable['name'])] = $entry;
        }
        return $out;
    }

    /**
     * {name: display format} for variables that are not text or dates: field_format, the
     * format read from the data file or the one the user typed (%04.0f, %9.2fc, N4, F8.2).
     * The data service decides what each target program can take; dates are left to
     * date_formats_for_export().
     *
     * @param array $variables editor_variables rows with name, field_dtype and field_format
     * @param array $date_formats result of date_formats_for_export()
     * @return array
     */
    function display_formats_for_export(array $variables, array $date_formats = array())
    {
        $out = array();
        foreach ($variables as $variable) {
            $name = trim($variable['name']);
            $format = isset($variable['field_format']) ? trim((string) $variable['field_format']) : '';
            if ($format === '' || isset($date_formats[$name])) {
                continue;
            }
            // Text is never given a numeric format; the data service also checks the column.
            if (isset($variable['field_dtype']) && in_array($variable['field_dtype'], array('character', 'string'), true)) {
                continue;
            }
            $out[$name] = $format;
        }
        return $out;
    }

    /**
     * Stop an export that would fail because of its variable names.
     *
     * @param string[] $names Variable names in the exported file
     * @param string $format Export format
     * @param int|null $version Stata version (8-15)
     * @throws Exception naming the variables to rename
     */
    function check_variable_names(array $names, $format, $version = null)
    {
        $formats = array('dta' => 'Stata', 'stata' => 'Stata', 'sav' => 'SPSS', 'spss' => 'SPSS', 'xpt' => 'SAS', 'sas' => 'SAS');
        if (!isset($formats[$format])) {
            return;
        }
        $label = $formats[$format];
        $version = $version ? (int) $version : 12; // the data service's default

        $invalid = array();
        foreach ($names as $name) {
            if (!$this->is_valid_export_name((string) $name, $label, $version)) {
                $invalid[] = "'" . $name . "'";
            }
        }
        if (!$invalid) {
            return;
        }

        $count = count($invalid);
        $list = implode(', ', array_slice($invalid, 0, 10)) . ($count > 10 ? ' and ' . ($count - 10) . ' more' : '');
        $characters = $label === 'SPSS' ? 'letters, numbers, underscores, dots, @, # and $' : 'letters, numbers and underscores';
        if ($label === 'SAS' || ($label === 'Stata' && $version < 14)) {
            $characters .= ' (no accented letters)';
        }

        throw new Exception(
            ($count === 1 ? 'This variable name is' : 'These ' . $count . ' variable names are') . " not allowed in {$label} files: {$list}. "
            . "Names must start with a letter, contain only {$characters}, and not be too long or a word reserved by {$label}. "
            . ($count === 1 ? 'Rename the variable' : 'Rename the variables') . ' or export to another format.'
        );
    }

    /**
     * Same rules as the library that writes the files (pyreadstat), so only names that would fail are refused.
     */
    private function is_valid_export_name($name, $label, $version)
    {
        // Longest name in bytes
        $max_length = array('Stata' => $version >= 14 ? 129 : 33, 'SPSS' => 64, 'SAS' => 32);
        if (strlen($name) > $max_length[$label]) {
            return false;
        }

        if ($label === 'SPSS') {
            $reserved = array('ALL', 'AND', 'BY', 'EQ', 'GE', 'GT', 'LE', 'LT', 'NE', 'NOT', 'OR', 'TO', 'WITH');
            return preg_match('/^\p{L}[A-Za-z0-9_.@#$\x{80}-\x{10FFFF}]*\z/u', $name) === 1 && !in_array($name, $reserved, true);
        }

        if ($label === 'Stata') {
            $pattern = $version >= 14 ? '/^\p{L}[A-Za-z0-9_\x{80}-\x{10FFFF}]*\z/u' : '/^[A-Za-z][A-Za-z0-9_]*\z/';
            return preg_match($pattern, $name) === 1
                && preg_match('/^(byte|int|long|float|double|if|in|using|with|strL|str[0-9].*)\z/', $name) !== 1;
        }

        return preg_match('/^[A-Za-z][A-Za-z0-9_]*\z/', $name) === 1;
    }

    /**
     * Comprehensive validation for export formats - checks both user_missings and value_labels
     * 
     * @param int $sid - project ID
     * @param int $fid - file ID
     * @param string $format - export format (dta, sav)
     * @param bool $stop_on_first_error - if true, stops on first validation error; if false, collects all errors
     * @return array - validation result
     */
    function validate_datafile_export($sid, $fid, $format, $stop_on_first_error = true)
    {
        $this->ci->Editor_model->check_project_data_current((int) $sid);
        $is_microdata =$this->ci->Editor_model->is_microdata_sid($sid);
        $this->ci->db->select("uid,name,field_dtype,is_weight,var_wgt_id" . ($is_microdata ? "" : ",metadata"));
        $this->ci->db->where("sid", $sid);
        $this->ci->db->where("fid", $fid);        
        $variables = $this->ci->db->get("editor_variables")->result_array();
        $this->ci->load->library('Variable_service');
        $missing_decls = $this->ci->variable_service->missing_declarations_by_name($sid, $fid);
        if ($is_microdata) {
            $this->ci->load->model('Editor_variable_category_model');
        }

        $validation_results = array(
            'valid' => true,
            'errors' => array(),
            'variables_checked' => 0,
            'variables_with_missings' => 0,
            'variables_with_labels' => 0,
            'missing_value_errors' => array(),
            'value_label_errors' => array()
        );

        foreach ($variables as $variable) {
            $validation_results['variables_checked']++;            
            // Value labels: variable tables for microdata, the metadata blob otherwise.
            if ($is_microdata) {
                $labels = array();
                foreach ($this->ci->Editor_variable_category_model->list_categories_all((int) $variable['uid']) as $cat) {
                    $labels[] = array('value' => $cat['value'], 'labl' => isset($cat['labl']) ? $cat['labl'] : '');
                }
                $variable['metadata'] = array('var_catgry_labels' => $labels);
            } else {
                $variable['metadata'] = $this->ci->Editor_model->decode_metadata($variable['metadata']);
            }
            // Validate missing values: anything the format cannot store is an error.
            $decl = isset($missing_decls[trim($variable['name'])]) ? $missing_decls[trim($variable['name'])]['rows'] : array();
            if ($decl) {
                $validation_results['variables_with_missings']++;
                $fit = $this->missings_for_format($decl, $variable['field_dtype'], $format);
                if ($fit['problems']) {
                    $validation_results['valid'] = false;
                    $error_data = array(
                        'variable_name' => $variable['name'],
                        'field_dtype' => $variable['field_dtype'],
                        'error' => "Variable '{$variable['name']}': " . implode(' ', $fit['problems']),
                        'error_type' => 'missing_values'
                    );
                    $validation_results['errors'][] = $error_data;
                    $validation_results['missing_value_errors'][] = $error_data;
                    if ($stop_on_first_error) {
                        break;
                    }
                }
            }

            // Validate value labels
            if ($validation_results['valid'] || !$stop_on_first_error) {
                if (isset($variable['metadata']['var_catgry_labels']) && 
                    is_array($variable['metadata']['var_catgry_labels']) && 
                    count($variable['metadata']['var_catgry_labels']) > 0) {
                    
                    $validation_results['variables_with_labels']++;
                    
                    $catgry_labels = (array)$variable['metadata']['var_catgry_labels'];
                    $tmp_code_labels = new stdClass();
                    $has_code_labels = false;
                    
                    foreach ($catgry_labels as $cat_value_label) {
                        if (isset($cat_value_label['labl']) && trim($cat_value_label['labl']) != '') {
                            $has_code_labels = true;
                            $tmp_code_labels->{$cat_value_label['value']} = $cat_value_label['labl'];
                        }
                    }

                    if ($has_code_labels) {
                        try {
                            $this->validate_variable_value_labels($variable, $tmp_code_labels, $format, $stop_on_first_error);
                        } catch (Exception $e) {
                            $validation_results['valid'] = false;
                            
                            $error_data = array(
                                'variable_name' => $variable['name'],
                                'error' => $e->getMessage(),
                                'error_type' => 'value_labels'
                            );
                            
                            $validation_results['errors'][] = $error_data;
                            $validation_results['value_label_errors'][] = $error_data;
                            
                            if ($stop_on_first_error) {
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $validation_results;
    }




    /**
     * 
     * Validate value labels for a single variable
     * 
     * Check values in value labels are compatible with the specified export format
     * For STATA: Check values are strings including numbers with leading zeros
     * examples:
     *  numeric values with leading zeros "01" "02" "03" 
     *  strings values e.g. "1st" "ND" "yes" "no" 
     * 
     * ignores stata special missing values:
     *  - "a" "b" "c" to "z" 
     * 
     * @param array $variable - variable array
     * @param array $value_labels - value labels array
     * @param string $format - export format (sav, dta)
     * @param bool $stop_on_first_error - if true, throws exception on first invalid value; if false, collects all invalid values
     * 
     */
    private function validate_variable_value_labels($variable, $value_labels, $format, $stop_on_first_error = true)
    {
        $variable_name = $variable['name'];
        $invalid_values = array();
               
        //currently only validate for Stata [dta] format
        if ($format === 'dta') {
            foreach ($value_labels as $value => $label) {
                if ($this->is_string_value($value)) {
                    if ($stop_on_first_error) {
                        throw new Exception("STATA Export Error: Variable '{$variable_name}' has string value '{$value}' which is not compatible with STATA export format.");
                    } else {
                        $invalid_values[] = $value;
                    }
                }
            }
            
            if (!$stop_on_first_error && !empty($invalid_values)) {
                $invalid_values_str = implode(', ', $invalid_values);
                throw new Exception("STATA Export Error: Variable '{$variable_name}' has string values [{$invalid_values_str}] which are not compatible with STATA export format.");
            }
        }        
    }
    
    /**
     * Check if a value should be treated as string for STATA export
     * 
     * @param string $value The value to check
     * @return bool True if value should be treated as string
     */
    private function is_string_value($value)
    {
        // Ignore single character values a-z (STATA special missing values)
        if (strlen($value) === 1 && preg_match('/^[a-z]$/', $value)) {
            return false;
        }
        
        // Check for numeric values with leading zeros (e.g., "01", "02")
        if (preg_match('/^0\d+$/', $value)) {
            return true;
        }
        
        // If it's a valid numeric value (including negative numbers), treat as numeric
        if (is_numeric($value)) {
            return false;
        }
        
        // Check for non-numeric values that are not single letters
        if (!is_numeric($value) && !preg_match('/^[a-z]$/', $value)) {
            return true;
        }
        
        return false;
    }

    /**
     * What one variable's missing declarations become in an exported data file.
     *
     * Stata (.dta): only extended missings .a–.z; codes and ranges cannot be stored (the
     *   values stay ordinary data) and string variables cannot have missing values.
     * SPSS (.sav): numeric variables up to 3 codes, or 1 range + 1 code; string variables
     *   up to 3 codes, no ranges. Stata letters become system missing. Over the limit, the
     *   variable's missings are left out so the export still runs.
     * CSV: everything is passed through (the data are written as values).
     *
     * @param array $rows variable_missing rows
     * @return array{missings: array, problems: string[]}
     */
    private function missings_for_format(array $rows, $field_dtype, $format)
    {
        $is_string = $field_dtype === 'character';
        $values = array();
        $ranges = array();
        $extended = array();
        foreach ($rows as $row) {
            if ($row['kind'] === 'range') {
                $ranges[] = $row;
            } elseif ($row['kind'] === 'extended') {
                $extended[] = $row;
            } else {
                $values[] = $row;
            }
        }
        $label = function ($list) {
            $out = array();
            foreach ($list as $r) {
                if ($r['kind'] === 'range') {
                    $out[] = ($r['range_min'] === null ? 'LO' : Variable_service::value_key($r['range_min']))
                        . '..' . ($r['range_max'] === null ? 'HI' : Variable_service::value_key($r['range_max']));
                } else {
                    $out[] = ($r['kind'] === 'extended' ? '.' : '') . $r['value'];
                }
            }
            return implode(', ', $out);
        };
        $problems = array();

        if ($format === 'dta') {
            if ($is_string) {
                return array('missings' => array(), 'problems' => array(
                    'Stata cannot store missing values for string variables (' . $label($rows) . ').',
                ));
            }
            if ($values || $ranges) {
                $problems[] = 'Stata only stores missing values .a to .z; ' . $label(array_merge($values, $ranges))
                    . ' will be written as ordinary values.';
            }
            return array('missings' => Variable_service::missing_for_data_api($extended, $field_dtype), 'problems' => $problems);
        }

        if ($format === 'sav') {
            if ($is_string) {
                if ($ranges) {
                    $problems[] = 'SPSS string variables cannot have missing ranges (' . $label($ranges) . ').';
                }
                if (count($values) > 3) {
                    $problems[] = 'SPSS allows at most 3 missing values (' . $label($values) . ').';
                    return array('missings' => array(), 'problems' => $problems);
                }
                return array('missings' => Variable_service::missing_for_data_api($values, $field_dtype), 'problems' => $problems);
            }
            $non_numeric = array();
            foreach ($values as $k => $v) {
                if (!is_numeric($v['value'])) {
                    $non_numeric[] = $v;
                    unset($values[$k]);
                }
            }
            if ($non_numeric) {
                $problems[] = 'SPSS numeric variables cannot have text missing values (' . $label($non_numeric) . ').';
            }
            $values = array_values($values);
            if (count($ranges) > 1 || ($ranges && count($values) > 1) || count($values) > 3) {
                $problems[] = 'SPSS allows 3 missing values, or 1 range and 1 value (' . $label(array_merge($values, $ranges)) . ').';
                return array('missings' => array(), 'problems' => $problems);
            }
            return array(
                'missings' => Variable_service::missing_for_data_api(array_merge($values, $ranges, $extended), $field_dtype),
                'problems' => $problems,
            );
        }

        return array('missings' => Variable_service::missing_for_data_api($rows, $field_dtype), 'problems' => array());
    }

    private function is_valid_missing_value($value, $format)
    {
        if ($format === 'dta') {
            //

            return $this->is_string_value($value);
        }
        
        return true;
    }
}

