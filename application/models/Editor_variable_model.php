<?php


/**
 * 
 * Editor variable model
 * 
 */
class Editor_variable_model extends ci_model {

    private $fields=array(
        'name',
        'labl',
        'sid',
        'fid',
        'vid',
        'sort_order',
        'is_weight',
        'is_key',
        'user_missings',
        'field_dtype',
        'field_format',
        'var_wgt_id',
        'interval_type',
        'var_dcml',
        'missing_codes',
        'metadata'
    );
 
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Editor_model');
    }

	function chunk_reader_generator($sid,$start_uid=0,$limit=150): iterator
    {
        $sid = (int) $sid;
        $limit = (int) $limit;
        if ($limit < 1) {
            $limit = 150;
        }

        // Migrated projects: one ordered uid list (file order + sort_order), then
        // assemble in pages. Cursor-by-uid would ignore drag-reorder (F-45).
        if ($this->Editor_model->is_microdata_sid($sid)) {
            $uids = $this->list_uids_ordered_for_project($sid);
            $offset = 0;
            if ($start_uid > 0) {
                $at = array_search((int) $start_uid, $uids, true);
                $offset = ($at === false) ? count($uids) : $at + 1;
            }
            $this->load->library('Variable_service');
            while ($offset < count($uids)) {
                $batch = array_slice($uids, $offset, $limit);
                $offset += count($batch);
                foreach ($this->assemble_chunk_rows($sid, $batch) as $variable) {
                    yield $variable;
                }
            }
            return;
        }

        $last_row_uid = (int) $start_uid;
        do {
            $variables = $this->chunk_read($sid, $last_row_uid, $limit);
            if (!$variables) {
                break;
            }
            foreach ($variables as $variable) {
                $last_row_uid = $variable['uid'];
                yield $variable;
            }
        } while ($variables !== null);
    }

    /**
     * 
     * Select all variables using a chunked reader
     * 
     */
    function chunk_read($sid,$start_uid=0, $limit=100)
    {
        $sid = (int) $sid;
        if ($this->Editor_model->is_microdata_sid($sid)) {
            return $this->chunk_read_assembled($sid, $start_uid, $limit);
        }

        $this->db->select("uid,sid,fid,name,labl,metadata");
        $this->db->order_by('uid');
        $this->db->limit($limit);
        $this->db->where("sid",$sid);

        if ($start_uid>0){
            $this->db->where('uid >',$start_uid,false);
        }        
        
        $variables=$this->db->get("editor_variables")->result_array();

        foreach($variables as $key=>$variable){            
            $variables[$key]['metadata']=$this->Editor_model->decode_metadata($variable['metadata']);
            $this->normalize_variable_metadata($variables[$key]['metadata']);
        }

        return $variables;
    }

    /**
     * Project codebook order: data-file order (wght, file_name) then sort_order, uid.
     * Used by project JSON / DDI / publish chunk readers (F-45).
     *
     * @return int[]
     */
    function list_uids_ordered_for_project($sid)
    {
        $sid = (int) $sid;
        $this->db->select('editor_variables.uid');
        $this->db->from('editor_variables');
        $this->db->join(
            'editor_data_files',
            'editor_data_files.sid = editor_variables.sid AND editor_data_files.file_id = editor_variables.fid',
            'left'
        );
        $this->db->where('editor_variables.sid', $sid);
        $this->db->order_by('editor_data_files.wght', 'asc');
        $this->db->order_by('editor_data_files.file_name', 'asc');
        $this->db->order_by('editor_variables.fid', 'asc');
        $this->db->order_by('editor_variables.sort_order', 'asc');
        $this->db->order_by('editor_variables.uid', 'asc');
        $rows = $this->db->get()->result_array();
        $out = array();
        foreach ($rows as $row) {
            $out[] = (int) $row['uid'];
        }
        return $out;
    }

    /**
     * Chunk reader for migrated projects: assemble from tables, never decode metadata.
     * Shape matches blob chunk_read so Project_json_writer / DDI transform keep working.
     * Pages by position in codebook order (file order + sort_order), not by uid (F-45).
     * $start_uid is the last uid already returned (0 = start); the next page follows it.
     */
    function chunk_read_assembled($sid, $start_uid = 0, $limit = 100)
    {
        $sid = (int) $sid;
        $start_uid = (int) $start_uid;
        $limit = (int) $limit;
        if ($limit < 1) {
            $limit = 100;
        }

        $uids_all = $this->list_uids_ordered_for_project($sid);
        $offset = 0;
        if ($start_uid > 0) {
            $at = array_search($start_uid, $uids_all, true);
            if ($at === false) {
                return array();
            }
            $offset = $at + 1;
        }
        $uids = array_slice($uids_all, $offset, $limit);
        if (!$uids) {
            return array();
        }

        return $this->assemble_chunk_rows($sid, $uids);
    }

    /**
     * @param int[] $uids order preserved
     * @return array[]
     */
    private function assemble_chunk_rows($sid, array $uids)
    {
        $sid = (int) $sid;
        $this->load->library('Variable_service');
        $assembled = $this->variable_service->assembleMany($uids);
        $out = array();
        foreach ($uids as $uid) {
            $uid = (int) $uid;
            if (!isset($assembled[$uid]) || !is_array($assembled[$uid])) {
                continue;
            }
            $meta = $assembled[$uid];
            $out[] = array(
                'uid' => $uid,
                'sid' => $sid,
                'fid' => isset($meta['fid']) ? $meta['fid'] : (isset($meta['file_id']) ? $meta['file_id'] : null),
                'name' => isset($meta['name']) ? $meta['name'] : '',
                'labl' => isset($meta['labl']) ? $meta['labl'] : '',
                'metadata' => $meta,
            );
        }
        return $out;
    }

    function delete($sid,$uid_list)
    {
        $this->Editor_model->check_project_editable($sid);
        foreach($uid_list as $uid){
            $weight_var_in_use=$this->check_weight_variable_usage($sid,$uid);
            if ($weight_var_in_use){
                throw new Exception("Cannot delete variable because it is being used as a weight variable: ".$uid);
            }
        }

        // Before the rows go: links are found by the variables' vids.
        $this->load->model('Editor_data_relationships_model');
        $this->Editor_data_relationships_model->remove_for_variable_uids($sid, $uid_list);

        $this->db->where('sid',$sid);
        $this->db->where_in('uid',$uid_list);
        $this->db->delete('editor_variables');
        $result=
        [
            'rows'=>$this->db->affected_rows(),
            'query'=>$this->db->last_query()
        ];

        $this->load->model('Editor_variable_groups_model');
        $this->Editor_variable_groups_model->remove_variable_uids($sid,$uid_list);

        return $result;
    }


    /**
     * 
     * 
     * Check if weight variable is in use
     * 
     * checks if var_wgt_id is set to the uid of the variable to be deleted
     * 
     * 
     */
    function check_weight_variable_usage($sid,$uid)
    {
        $this->db->select("uid,var_wgt_id");        
        $this->db->where("sid",$sid);
        $this->db->where("var_wgt_id",$uid);
        $result=$this->db->get("editor_variables")->result_array();

        if (count($result)>0){
            return true;
        }

        return false;
    }

    /**
     * Parse sum_stats_options based on variable data type and interval type.
     *
     * Frequencies are enabled when var_catgry already carries frequency stats
     * or when the variable has value labels (not from interval type alone).
     *
     * The data type controls defaults for the other options (wgt, mean, stdev,
     * etc.) because those are not meaningful for non-numeric data.
     *
     * User choices in the UI are always preserved (not overwritten on
     * re-import) by bulk_upsert_dictionary().
     */
    private function parse_sum_stats_options($variable)
    {
        $data_type = isset($variable['var_format']['type']) ? $variable['var_format']['type'] : '';
        $var_intrvl = isset($variable['var_intrvl']) ? $variable['var_intrvl'] : (isset($variable['metadata']['var_intrvl']) ? $variable['metadata']['var_intrvl'] : null);
        $has_value_labels = $this->variable_has_value_labels($variable);
        $enable_freq = $has_value_labels || $this->variable_has_category_frequencies($variable);

        switch ($data_type) {
            case 'numeric':
                return array(
                    'wgt' => true,
                    'freq' => $enable_freq,
                    'missing' => true,
                    'vald' => true,
                    'invd' => true,
                    'min' => true,
                    'max' => true,
                    'mean' => true,
                    'mean_wgt' => true,
                    'stdev' => true,
                    'stdev_wgt' => true
                );

            case 'character':
            case 'fixed':
                return array(
                    'wgt' => false,
                    'freq' => $enable_freq,
                    'missing' => true,
                    'vald' => true,
                    'invd' => true,
                    'min' => false,
                    'max' => false,
                    'mean' => false,
                    'mean_wgt' => false,
                    'stdev' => false,
                    'stdev_wgt' => false
                );

            case 'date':
                return array(
                    'wgt' => false,
                    'freq' => $enable_freq,
                    'missing' => true,
                    'vald' => true,
                    'invd' => true,
                    'min' => true,
                    'max' => true,
                    'mean' => false,
                    'mean_wgt' => false,
                    'stdev' => false,
                    'stdev_wgt' => false
                );

            default:
                return array(
                    'wgt' => false,
                    'freq' => $enable_freq,
                    'missing' => true,
                    'vald' => true,
                    'invd' => true,
                    'min' => false,
                    'max' => false,
                    'mean' => false,
                    'mean_wgt' => false,
                    'stdev' => false,
                    'stdev_wgt' => false
                );
        }
    }

    /**
     * Detect whether a variable already has category frequency stats.
     *
     * @param array $variable
     * @return bool
     */
    private function variable_has_category_frequencies($variable)
    {
        $payloads = array($variable);
        if (isset($variable['metadata']) && is_array($variable['metadata'])) {
            $payloads[] = $variable['metadata'];
        }

        foreach ($payloads as $payload) {
            if (!isset($payload['var_catgry']) || !is_array($payload['var_catgry'])) {
                continue;
            }
            foreach ($payload['var_catgry'] as $entry) {
                $entry = is_array($entry) ? $entry : (array)$entry;
                if (!isset($entry['stats']) || !is_array($entry['stats'])) {
                    continue;
                }
                foreach ($entry['stats'] as $stat) {
                    $stat = is_array($stat) ? $stat : (array)$stat;
                    if (isset($stat['type']) && $stat['type'] === 'freq') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Detect whether a variable carries value/labels.
     *
     * @param array $variable
     * @return bool
     */
    private function variable_has_value_labels($variable)
    {
        $candidates = array();

        foreach (array('var_catgry_labels', 'var_catgry') as $key) {
            if (isset($variable[$key]) && is_array($variable[$key])) {
                $candidates[] = $variable[$key];
            }
            if (isset($variable['metadata'][$key]) && is_array($variable['metadata'][$key])) {
                $candidates[] = $variable['metadata'][$key];
            }
        }

        $missing_codes = $this->variable_missing_codes($variable);

        foreach ($candidates as $entries) {
            foreach ($entries as $entry) {
                $entry = is_array($entry) ? $entry : (array)$entry;
                if (!empty($entry['is_missing'])) {
                    continue;
                }
                if (isset($entry['value']) && isset($missing_codes[(string)$entry['value']])) {
                    continue;
                }
                if (isset($entry['labl']) && trim((string)$entry['labl']) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Declared missing-value codes, keyed by string value for lookup.
     *
     * @param array $variable
     * @return array<string, true>
     */
    private function variable_missing_codes($variable)
    {
        $codes = array();

        foreach (array($variable, isset($variable['metadata']) ? $variable['metadata'] : null) as $source) {
            if (!is_array($source)) {
                continue;
            }
            if (isset($source['var_invalrng']['values']) && is_array($source['var_invalrng']['values'])) {
                foreach ($source['var_invalrng']['values'] as $value) {
                    if ($value !== null && $value !== '') {
                        $codes[(string)$value] = true;
                    }
                }
            }
            if (isset($source['user_missings']) && is_array($source['user_missings'])) {
                foreach ($source['user_missings'] as $value) {
                    if ($value !== null && $value !== '') {
                        $codes[(string)$value] = true;
                    }
                }
            }
        }

        return $codes;
    }

    function bulk_upsert_dictionary($sid,$fileid,$variables)
    {
        $ctx = $this->begin_dictionary_import($sid, $fileid);
        $this->reserve_import_names($ctx, array_map(function ($v) {
            return isset($v['name']) ? trim((string) $v['name']) : '';
        }, $variables));
        return $this->upsert_dictionary_chunk($sid, $fileid, $variables, $ctx);
    }

    /**
     * Initialize import context: one project check, one existing-variable index, one max vid scan.
     */
    function begin_dictionary_import($sid, $fileid)
    {
        $this->Editor_model->check_project_editable($sid);

        $valid_data_files = $this->Editor_datafile_model->list($sid);
        if (!in_array($fileid, $valid_data_files)) {
            throw new Exception("Invalid `file_id`: valid values are: " . implode(", ", $valid_data_files));
        }

        $existing_by_name = $this->variables_for_file_indexed($sid, $fileid);
        $this->load->library('Variable_name_resolver');
        $this->name_key_cache = array();
        $existing_names = array_map('strval', array_keys($existing_by_name));
        $this->name_keys($existing_names);
        $this->last_import_renames = array();

        return array(
            'existing_by_name' => $existing_by_name,
            'max_variable_id' => $this->get_max_vid($sid),
            'imported_vids' => array(),
            'used_vids' => null,
            'tables_store' => $this->Editor_model->is_microdata_sid($sid),
            'names_state' => Variable_name_resolver::init_state($existing_names, array($this, 'name_key')),
            'renames' => array(),
        );
    }

    /**
     * Reserve every name the file uses before the first chunk (Variable_name_resolver::reserve).
     */
    private function reserve_import_names(array &$ctx, array $names)
    {
        $names = array_values(array_filter($names, function ($n) { return $n !== ''; }));
        $this->name_keys($names);
        Variable_name_resolver::reserve($names, array($this, 'name_key'), $ctx['names_state']);
    }

    /** Renames made by the last dictionary import (Variable_name_resolver::resolve). */
    public $last_import_renames = array();

    /** name => comparison key, for the import in progress. */
    private $name_key_cache = array();

    /** Character set and collation of editor_variables.name. */
    private $name_collation = null;

    /**
     * Comparison key for a variable name: equal keys mean MySQL treats the names as the same
     * (editor_variables.name ignores case and accents on purpose).
     */
    public function name_key($name)
    {
        $name = (string) $name;
        if (!array_key_exists($name, $this->name_key_cache)) {
            $this->name_keys(array($name));
        }
        return $this->name_key_cache[$name];
    }

    /**
     * Comparison keys for many names, from the database collation (WEIGHT_STRING), so the
     * rename rule matches what the unique name check treats as equal.
     *
     * @param string[] $names
     * @return array name => key
     */
    public function name_keys(array $names)
    {
        $todo = array();
        foreach ($names as $name) {
            $name = (string) $name;
            if (!array_key_exists($name, $this->name_key_cache)) {
                $todo[$name] = true;
            }
        }
        $todo = array_keys($todo);
        if ($todo) {
            if ($this->name_collation === null) {
                $row = $this->db->query(
                    "SELECT CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co FROM information_schema.COLUMNS"
                    . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'name'",
                    array($this->db->dbprefix('editor_variables'))
                )->row_array();
                $cs = !empty($row['cs']) ? $row['cs'] : 'utf8mb4';
                $co = !empty($row['co']) ? $row['co'] : 'utf8mb4_0900_ai_ci';
                if (!preg_match('/^\w+$/', $cs) || !preg_match('/^\w+$/', $co)) {
                    throw new Exception('Unexpected collation for variable names');
                }
                $this->name_collation = array($cs, $co);
            }
            list($cs, $co) = $this->name_collation;
            foreach (array_chunk($todo, 500) as $chunk) {
                $parts = array();
                $binds = array();
                foreach ($chunk as $i => $name) {
                    $parts[] = 'SELECT ? AS n, ' . (int) $i . ' AS i';
                    $binds[] = $name;
                }
                $sql = 'SELECT t.i, HEX(WEIGHT_STRING(CONVERT(t.n USING ' . $cs . ') COLLATE ' . $co . ')) AS k'
                    . ' FROM (' . implode(' UNION ALL ', $parts) . ') t';
                $rows = $this->db->query($sql, $binds)->result_array();
                foreach ($rows as $row) {
                    $this->name_key_cache[$chunk[(int) $row['i']]] = (string) $row['k'];
                }
                foreach ($chunk as $name) {
                    if (!array_key_exists($name, $this->name_key_cache)) {
                        throw new Exception('Could not compare variable name: ' . $name);
                    }
                }
            }
        }
        $out = array();
        foreach ($names as $name) {
            $out[(string) $name] = $this->name_key_cache[(string) $name];
        }
        return $out;
    }

    /**
     * Upsert a chunk of dictionary variables using preloaded context (batch inserts for new rows).
     *
     * @param array $ctx By-reference import context from begin_dictionary_import()
     * @return array Imported vids for this chunk
     */
    function upsert_dictionary_chunk($sid, $fileid, array $variables, array &$ctx)
    {
        $insert_rows = array();
        $insert_payloads = array();
        $tables_store = !empty($ctx['tables_store']);
        $name = null;

        // Names that clash ignoring case and accents get a suffix (Variable_name_resolver);
        // the file's own name is kept in name_in_file and the CSV column follows later
        // (Editor_datafile_model::apply_variable_renames).
        $variables = array_values($variables);
        $file_names = array();
        foreach ($variables as $variable) {
            if (!isset($variable['name']) || trim((string)$variable['name']) === '') {
                throw new Exception('Variable name is required');
            }
            $file_names[] = trim((string)$variable['name']);
        }
        if (!isset($ctx['names_state'])) {
            $this->load->library('Variable_name_resolver');
            $ctx['names_state'] = Variable_name_resolver::init_state(
                array_map('strval', array_keys($ctx['existing_by_name'])), array($this, 'name_key'));
            $ctx['renames'] = array();
        }
        $this->name_keys($file_names);
        $resolved = Variable_name_resolver::resolve($file_names, array($this, 'name_key'), $ctx['names_state']);
        foreach ($resolved['renames'] as $rename) {
            $ctx['renames'][] = $rename;
        }
        $this->last_import_renames = $ctx['renames'];

        foreach ($variables as $index => $variable) {
            $name = $resolved['names'][$index];
            $variable['name'] = $name;
            $name_in_file = $file_names[$index] !== $name ? $file_names[$index] : null;
            if ($name_in_file !== null) {
                $variable['name_in_file'] = $name_in_file;
            } else {
                unset($variable['name_in_file']);
            }
            $variable['file_id'] = $fileid;
            $variable['fid'] = $fileid;

            if (isset($variable['var_intrvl'])) {
                $variable['interval_type'] = $variable['var_intrvl'];
            }

            if (!isset($ctx['used_vids']) || !is_array($ctx['used_vids'])) {
                $this->load->library('Variable_service');
                $ctx['used_vids'] = $this->variable_service->load_used_vids($sid);
            }

            if (isset($ctx['existing_by_name'][$name]) && $tables_store) {
                // Recompute of an existing variable: store stats and frequencies only.
                // Labels, documentation, categories and other user edits stay as they are.
                $variable_info = $ctx['existing_by_name'][$name];
                if (!isset($variable_info['uid'])) {
                    throw new Exception('Existing variable is missing uid: ' . $name);
                }
                $variable['vid'] = isset($variable_info['vid']) ? $variable_info['vid'] : '';
                $this->validate($variable);
                $this->load->library('Variable_service');
                $assembled = $this->variable_service->persist_computed($sid, (int) $variable_info['uid'], $variable);
                if (is_array($assembled)) {
                    $variable_info['metadata'] = $assembled;
                }
                $this->variable_service->set_name_in_file($sid, (int) $variable_info['uid'], $name_in_file);
                $ctx['existing_by_name'][$name] = $variable_info;
                $ctx['imported_vids'][] = $variable_info['vid'];
            } elseif (isset($ctx['existing_by_name'][$name])) {
                $variable_info = $ctx['existing_by_name'][$name];
                $variable['vid'] = isset($variable_info['vid']) ? $variable_info['vid'] : '';
                $this->validate($variable);
                $variable_info['metadata'] = $this->update_summary_stats(
                    $sid,
                    $variable_info['uid'],
                    $variable_info['metadata'],
                    $variable
                );

                if (!isset($variable_info['uid'])) {
                    throw new Exception('Existing variable is missing uid: ' . $name);
                }

                if (isset($variable_info['metadata']['update_required'])) {
                    unset($variable_info['metadata']['update_required']);
                }

                $this->load->library('Variable_service');
                $source_payload = $this->variable_service->attach_categories_source($variable);
                if (isset($source_payload['categories_source'])) {
                    $variable_info['metadata']['categories_source'] = $source_payload['categories_source'];
                }
                if ($name_in_file !== null) {
                    $variable_info['metadata']['name_in_file'] = $name_in_file;
                } else {
                    unset($variable_info['metadata']['name_in_file']);
                }
                $this->update($sid, $variable_info['uid'], $variable_info);
                $ctx['existing_by_name'][$name] = $variable_info;
                $ctx['imported_vids'][] = $variable_info['vid'];
            } else {
                $this->load->library('Variable_service');
                $variable['vid'] = $this->variable_service->mint_vid($sid, $ctx['used_vids']);
                $this->validate($variable);
                // The file's display format and date category, recorded as the source a
                // later re-import compares against (Date_formats). var_format_original was
                // a copy of var_format sent by older stats services.
                unset($variable['var_format_original']);
                if (isset($variable['var_format']) && is_array($variable['var_format'])) {
                    $this->load->library('Date_formats');
                    $variable['var_format'] = Date_formats::with_source($variable['var_format']);
                }
                $variable['metadata'] = $variable;
                if (!isset($variable['metadata']['sum_stats_options'])) {
                    $variable['metadata']['sum_stats_options'] = $this->parse_sum_stats_options($variable);
                }
                $this->load->library('Variable_service');
                $variable['metadata'] = $this->variable_service->attach_categories_source($variable['metadata']);
                $insert_rows[] = $this->prepare_dictionary_insert_row($sid, $fileid, $variable, $tables_store);
                if ($tables_store) {
                    $insert_payloads[$name] = $variable['metadata'];
                }
                $ctx['imported_vids'][] = $variable['vid'];
            }
        }

        if (!empty($insert_rows)) {
            // New rows and their documentation are written together or not at all: a
            // failure part way used to leave bare rows that a retry then took for existing
            // variables and filled with statistics only. persist() nests its own
            // transaction inside this one (CodeIgniter counts the depth).
            $this->db->trans_begin();
            try {
                $this->insert_dictionary_rows_batch($insert_rows);
                if ($this->db->trans_status() === false) {
                    $error = $this->db->error();
                    throw new Exception('Variable insert failed: ' . $error['message']);
                }
                $inserted_names = array_column($insert_rows, 'name');
                $inserted_rows = $this->variables_rows_by_names($sid, $fileid, $inserted_names);
                if ($tables_store && $insert_payloads) {
                    $this->load->library('Variable_service');
                    foreach ($inserted_rows as $row) {
                        $payload = isset($insert_payloads[$row['name']]) ? $insert_payloads[$row['name']] : null;
                        if (!is_array($payload) || empty($row['uid'])) {
                            continue;
                        }
                        $payload['fid'] = $fileid;
                        $payload['file_id'] = $fileid;
                        $this->variable_service->persist($sid, (int) $row['uid'], $payload);
                    }
                    $inserted_rows = $this->variables_rows_by_names($sid, $fileid, $inserted_names);
                }
                $this->db->trans_commit();
            } catch (Exception $e) {
                $this->db->trans_rollback();
                throw $e;
            }
            foreach ($inserted_rows as $row) {
                $ctx['existing_by_name'][$row['name']] = $row;
            }
        }

        $chunk_vids = array_slice($ctx['imported_vids'], -count($variables));
        return $chunk_vids;
    }

    /**
     * Stream an NDJSON dictionary file and upsert in internal chunks (single PHP run).
     */
    function import_dictionary_from_ndjson($sid, $fileid, $file_path, $chunk_size = 500)
    {
        if (!is_file($file_path)) {
            throw new Exception('Dictionary import file not found');
        }

        $ctx = $this->begin_dictionary_import($sid, $fileid);
        $fp = fopen($file_path, 'r');
        if ($fp === false) {
            throw new Exception('Failed to open dictionary import file');
        }

        // First pass: the names only, so a rename suffix never takes a later name of the file.
        $names = array();
        while (($line = fgets($fp)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            $entry = json_decode($line, true);
            if (is_array($entry) && isset($entry['name'])) {
                $names[] = trim((string) $entry['name']);
            }
        }
        unset($entry);
        $this->reserve_import_names($ctx, $names);
        rewind($fp);

        $batch = array();
        while (!feof($fp)) {
            $line = fgets($fp);
            if ($line === false || trim($line) === '') {
                continue;
            }
            $variable = json_decode($line, true);
            if (!is_array($variable)) {
                fclose($fp);
                throw new Exception('Invalid dictionary import file entry');
            }
            $batch[] = $variable;
            if (count($batch) >= $chunk_size) {
                $this->upsert_dictionary_chunk($sid, $fileid, $batch, $ctx);
                $batch = array();
            }
        }
        fclose($fp);

        if (!empty($batch)) {
            $this->upsert_dictionary_chunk($sid, $fileid, $batch, $ctx);
        }

        return count($ctx['imported_vids']);
    }

    /**
     * Load all variables for a file indexed by name (metadata decoded).
     */
    function variables_for_file_indexed($sid, $fid)
    {
        $this->db->select('*');
        $this->db->where('sid', $sid);
        $this->db->where('fid', $fid);
        $rows = $this->db->get('editor_variables')->result_array();

        if ($this->Editor_model->is_microdata_sid($sid)) {
            return $this->index_rows_from_assemble($rows);
        }

        $indexed = array();
        foreach ($rows as $row) {
            if (isset($row['metadata'])) {
                $row['metadata'] = $this->Editor_model->decode_metadata($row['metadata']);
                $this->normalize_variable_metadata($row['metadata']);
            } else {
                $row['metadata'] = array();
            }
            $indexed[$row['name']] = $row;
        }
        return $indexed;
    }

    /**
     * @return array<int, array> Rows with decoded metadata in metadata key
     */
    function variables_rows_by_names($sid, $fid, array $names)
    {
        if (empty($names)) {
            return array();
        }

        $this->db->select('*');
        $this->db->where('sid', $sid);
        $this->db->where('fid', $fid);
        $this->db->where_in('name', $names);
        $rows = $this->db->get('editor_variables')->result_array();

        if ($this->Editor_model->is_microdata_sid($sid)) {
            $indexed = $this->index_rows_from_assemble($rows);
            return array_values($indexed);
        }

        foreach ($rows as $key => $row) {
            if (isset($row['metadata'])) {
                $rows[$key]['metadata'] = $this->Editor_model->decode_metadata($row['metadata']);
                $this->normalize_variable_metadata($rows[$key]['metadata']);
            } else {
                $rows[$key]['metadata'] = array();
            }
        }
        return $rows;
    }

    private function index_rows_from_assemble(array $rows)
    {
        $this->load->library('Variable_service');
        $uids = array();
        foreach ($rows as $row) {
            if (!empty($row['uid'])) {
                $uids[] = (int) $row['uid'];
            }
        }
        $assembled = $this->variable_service->assembleMany($uids);
        $indexed = array();
        foreach ($rows as $row) {
            $uid = isset($row['uid']) ? (int) $row['uid'] : 0;
            $meta = ($uid && isset($assembled[$uid])) ? $assembled[$uid] : array();
            $row['metadata'] = $meta;
            if (isset($meta['vid'])) {
                $row['vid'] = $meta['vid'];
            }
            $indexed[$row['name']] = $row;
        }
        return $indexed;
    }

    private function prepare_dictionary_insert_row($sid, $fileid, array $variable, $migrated = false)
    {
        $options = $variable;
        foreach ($options as $key => $value) {
            if (!in_array($key, $this->fields)) {
                unset($options[$key]);
            }
        }
        if (isset($options['name'])) {
            $options['name'] = trim($options['name']);
        }
        $options['sid'] = $sid;
        $options['fid'] = $fileid;

        if (isset($options['metadata'])) {
            $options['metadata'] = $this->sync_invalrng_and_is_missing($options['metadata']);
            $options['metadata'] = $this->remove_catgry_when_freq_disabled($options['metadata']);
            $this->normalize_variable_metadata($options['metadata']);
            $core = $this->get_variable_core_fields($options['metadata']);
            $options = array_merge($options, $core);
            if ($migrated) {
                unset($options['metadata'], $options['user_missings']);
            } else {
                $options['metadata'] = $this->Editor_model->encode_metadata($options['metadata']);
            }
        }

        return $options;
    }

    private function insert_dictionary_rows_batch(array $rows)
    {
        $batch_size = 100;
        $total = count($rows);
        for ($offset = 0; $offset < $total; $offset += $batch_size) {
            $slice = array_slice($rows, $offset, $batch_size);
            $this->db->insert_batch('editor_variables', $slice);
        }
    }


    /**
     * Merge computed summary-stat fields into existing variable metadata.
     *
     * User-edited interval type (var_intrvl) is preserved when already set —
     * refresh must not flip discrete↔contin based on FastAPI's re-inference.
     * Frequencies (var_catgry) are skipped when sum_stats_options.freq is false.
     */
    function update_summary_stats($sid, $uid, $variable, $stats)
    {
        $summary_stats_elements=array(
            "var_intrvl",
            "var_valrng",
            "var_sumstat",
            "var_catgry",
            "var_format",
            "var_invalrng",
            // Kept even when frequencies were skipped: this is what tells the editor
            // how much of the variable is documented versus how much of it exists,
            // and why no distribution was computed.
            "distinct_value_count",
            "labelled_value_count",
            "frequencies_skipped_reason"
        );

        foreach($summary_stats_elements as $element)
        {
            if ($element === 'frequencies_skipped_reason') {
                // null clears a previous skip after a successful compute.
                if (array_key_exists($element, $stats)) {
                    $variable[$element] = $stats[$element];
                }
                continue;
            }
            if (isset($stats[$element])){
                // If disabled category frequencies, do not overwrite var_catgry
                if ($element === 'var_catgry' && isset($variable['sum_stats_options']['freq']) && $variable['sum_stats_options']['freq'] === false) {
                    continue;
                }
                // Keep a manually set / previously saved interval type
                if ($element === 'var_intrvl' && isset($variable['var_intrvl']) && $variable['var_intrvl'] !== '') {
                    continue;
                }
                $variable[$element]=$stats[$element];
                
                if ($element === 'var_intrvl') {
                    $variable['interval_type'] = $stats[$element];
                }
            }
        }

        if (!isset($variable['sum_stats_options']) || !is_array($variable['sum_stats_options'])) {
            $variable['sum_stats_options'] = array();
        }
        $this->load->library('Variable_service');
        $stats_for_resolve = array(
            'frequencies_skipped_reason' => isset($variable['frequencies_skipped_reason'])
                ? $variable['frequencies_skipped_reason'] : null,
            'distinct_value_count' => isset($variable['distinct_value_count'])
                ? $variable['distinct_value_count'] : null,
            'labelled_value_count' => isset($variable['labelled_value_count'])
                ? $variable['labelled_value_count'] : null,
        );
        $freq_n = $this->variable_service->count_payload_frequencies($variable);
        $show_freq = $this->variable_service->resolve_show_freq($variable, $freq_n, $stats_for_resolve);
        $variable['sum_stats_options']['freq'] = $show_freq ? true : false;

        return $variable;
     }


    function bulk_upsert($sid,$fileid,$variables)
	{
		$valid_data_files=$this->Editor_datafile_model->list($sid);
		$this->load->library('Variable_service');
		$used_vids = $this->variable_service->load_used_vids($sid);
		$tables_store = $this->Editor_model->is_microdata_sid($sid);
		$this->Editor_model->check_project_editable($sid);
		$result = array();
			
		foreach($variables as $idx=>$variable)
        {
			$variable['file_id']=$fileid;
			$variable['fid']=$fileid;

			if (!in_array($fileid,$valid_data_files)){
				throw new Exception("Invalid `file_id`: valid values are: ". implode(", ", $valid_data_files ));
			}

			//check if variable already exists
			$uid=$this->uid_by_name($sid,$variable['file_id'],$variable['name']);

			// Extract interval_type from metadata if present
			if (isset($variable['var_intrvl'])) {
				$variable['interval_type'] = $variable['var_intrvl'];
			}

			$variable = $this->variable_service->attach_categories_source($variable);
			if ($uid && $tables_store) {
				// Recompute of an existing variable: store stats and frequencies only.
				$existing = $this->variable($sid, $uid, false);
				$variable['vid'] = isset($existing['vid']) ? $existing['vid'] : '';
				$this->validate($variable);
				$assembled = $this->variable_service->persist_computed($sid, (int) $uid, $variable);
				$result[] = isset($assembled['vid']) ? $assembled['vid'] : null;
				continue;
			}
			if($uid){
				$existing = $this->variable($sid, $uid, false);
				$variable['vid'] = isset($existing['vid']) ? $existing['vid'] : $this->variable_service->mint_vid($sid, $used_vids);
				$this->validate($variable);
				$variable['metadata']=$variable;
				$this->update($sid,$uid,$variable);
			}
			else{
				$variable['vid'] = $this->variable_service->mint_vid($sid, $used_vids);
				$this->validate($variable);
				$variable['metadata']=$variable;
				//set sum_stats_options based on data type
				if (!isset($variable['metadata']['sum_stats_options'])) {
					$variable['metadata']['sum_stats_options'] = $this->parse_sum_stats_options($variable);
				}
						
				$this->insert($sid,$variable);
			}

			$result[]=$variable['vid'];
		}

		return $result;
	}


	function get_max_vid($sid)
	{
        $this->db->select("vid");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_variables")->result_array();

		if (!$result){
			return 0;
		}

		$max=0;
		foreach($result as $row)
		{
			$val=substr($row['vid'],1);
			if (strtoupper(substr($row['vid'],0,1))=='V' && is_numeric($val)){
				if ($val >$max){
					$max=$val;
				}
			}
		}

		return $max;
	}


	/**
	 * Deprecated: no longer rewrites vids on export.
	 * Asserts project-wide uniqueness; throws DUPLICATE_VID if collisions remain.
	 * New writers must mint/resolve at create/import via Variable_service.
	 *
	 * @param int $sid
	 * @return array{updated:int,skipped:int}
	 */
	function ensure_unique_vids($sid)
	{
		$this->load->library('Variable_service');
		$this->variable_service->assert_vids_unique($sid);
		$this->db->where('sid', (int) $sid);
		$count = (int) $this->db->count_all_results('editor_variables');
		return array('updated' => 0, 'skipped' => $count);
	}



    /**
     * 
     * 
     * get all variables attached to a study
     * 
     * @metadata_detailed = true|false - include detailed metadata
     * @offset = offset for pagination (default: 0)
     * @limit = limit for pagination (default: null, returns all)
     * 
     **/
    function select_all($sid,$file_id=null,$metadata_detailed=false,$offset=0,$limit=null)
    {
        $sid = (int) $sid;
        if ($metadata_detailed == true && $this->Editor_model->is_microdata_sid($sid)) {
            return $this->select_all_assembled($sid, $file_id, $offset, $limit);
        }

        if ($metadata_detailed==true){
            $fields="uid,sid,fid,vid,name,labl,sort_order,is_weight,var_wgt_id,metadata";
        }else{
            $fields="uid,sid,fid,vid,name,labl,field_dtype,sort_order";
        }
        
        $this->db->select($fields);
        $this->db->where("sid",$sid);
        $this->db->order_by("sort_order,uid","asc");

        if($file_id){
            $this->db->where("fid",$file_id);
        }

        // Apply pagination if limit is specified
        if($limit !== null && $limit > 0){
            $this->db->limit($limit, $offset);
        }

        $variables=$this->db->get("editor_variables")->result_array();

        $exclude_metadata=[];

        if ($metadata_detailed==true){
            foreach($variables as $key=>$variable){
                if(isset($variable['metadata'])){
                    $db_name = $variable['name'];
                    $db_labl = isset($variable['labl']) ? $variable['labl'] : '';
                    $var_metadata=$this->Editor_model->decode_metadata($variable['metadata']);
                    $this->normalize_variable_metadata($var_metadata);
                    unset($variable['metadata']);
                    foreach($exclude_metadata as $ex){
                        if (array_key_exists($ex, $var_metadata)){
                            unset($var_metadata[$ex]);
                        }
                    }
                    if (isset($variable['var_catgry']['stats'])){
                        unset($variable['var_catgry']['stats']);
                    }
                    $variables[$key]=array_merge($variable,$var_metadata);
                    $variables[$key]['name'] = $db_name;
                    $variables[$key]['labl'] = $db_labl;
                }
            }
        }

        return $variables;
    }

    /**
     * Detailed select_all for migrated projects (assemble; flat exchange shape).
     */
    function select_all_assembled($sid, $file_id = null, $offset = 0, $limit = null)
    {
        $sid = (int) $sid;
        $this->db->select('uid');
        $this->db->where('sid', $sid);
        if ($file_id) {
            $this->db->where('fid', $file_id);
        }
        $this->db->order_by('sort_order,uid', 'asc');
        if ($limit !== null && $limit > 0) {
            $this->db->limit($limit, $offset);
        }
        $rows = $this->db->get('editor_variables')->result_array();
        if (!$rows) {
            return array();
        }
        $uids = array();
        foreach ($rows as $row) {
            $uids[] = (int) $row['uid'];
        }
        $this->load->library('Variable_service');
        $assembled = $this->variable_service->assembleMany($uids);
        $out = array();
        foreach ($uids as $uid) {
            if (isset($assembled[$uid]) && is_array($assembled[$uid])) {
                $out[] = $assembled[$uid];
            }
        }
        return $out;
    }

    function vid_by_uid($sid,$uid)
    {
        $this->db->select("vid");
        $this->db->where("sid",$sid);
        $this->db->where("uid",$uid);

        $variable=$this->db->get("editor_variables")->row_array();

        if ($variable){
            return $variable['vid'];
        }

        return false;
    }

	function vids_by_uids($sid, $uids)
	{
		if (!is_array($uids)) {
			$uids = array($uids);
		}

		$uids = array_values(array_unique(array_filter($uids, function ($uid) {
			return $uid !== '' && $uid !== null;
		})));

		if (empty($uids)) {
			return array();
		}

		$this->db->select('uid, vid');
		$this->db->where('sid', $sid);
		$this->db->where_in('uid', $uids);
		$rows = $this->db->get('editor_variables')->result_array();

		$map = array();
		foreach ($rows as $row) {
			$map[$row['uid']] = $row['vid'];
		}

		return $map;
	}

	function uid_by_vid($sid,$vid)
    {
        $this->db->select("uid");
        $this->db->where("sid",$sid);
        $this->db->where("vid",$vid);

        $variable=$this->db->get("editor_variables")->row_array();

        if ($variable){
            return $variable['uid'];
        }

        return false;
    }

	function uid_by_name($sid,$fid,$var_name)
    {
        $this->db->select("uid");
        $this->db->where("sid",$sid);
		$this->db->where("fid",$fid);
        $this->db->where("name",$var_name);

        $variable=$this->db->get("editor_variables")->row_array();

        if ($variable){
            return $variable['uid'];
        }

        return false;
    }

    //return a list of variable VID/UIDs
    function vid_uid_list($sid)
    {
        $this->db->select("vid,uid");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_variables")->result_array();

        $output=array();
        foreach($result as $row)
        {
            $output[$row['vid']]=$row['uid'];
        }

        return $output;
    }

    /**
     * 
     * Return a list of variable UID/VIDs (reverse mapping of vid_uid_list)
     * 
     * @sid - study ID
     * 
     **/
    function uid_vid_list($sid)
    {
        $this->db->select("uid,vid");
        $this->db->where("sid",$sid);
        $result=$this->db->get("editor_variables")->result_array();

        $output=array();
        foreach($result as $row)
        {
            $output[$row['uid']]=$row['vid'];
        }

        return $output;
    }

    /**
     * 
     * Get total count of variables for a study
     * 
     * @sid - study ID
     * @file_id - optional file ID filter
     * 
     **/
    function count_all($sid,$file_id=null)
    {
        $this->db->select("COUNT(*) as total", false);
        $this->db->where("sid",$sid);

        if($file_id){
            $this->db->where("fid",$file_id);
        }

        $result=$this->db->get("editor_variables")->row_array();
        return (int)$result['total'];
    }


	/**
	 * 
	 * Get variable by UID
	 * 
	 */
	function variable($sid,$uid,$metadata_detailed=false)
    {
        $sid = (int) $sid;
        $uid = (int) $uid;
        if ($metadata_detailed && $this->Editor_model->is_microdata_sid($sid)) {
            $this->load->library('Variable_service');
            $assembled = $this->variable_service->assemble($uid);
            if (!$assembled) {
                return false;
            }
            return array(
                'uid' => $uid,
                'sid' => $sid,
                'fid' => isset($assembled['fid']) ? $assembled['fid'] : null,
                'name' => isset($assembled['name']) ? $assembled['name'] : '',
                'labl' => isset($assembled['labl']) ? $assembled['labl'] : '',
                'vid' => isset($assembled['vid']) ? $assembled['vid'] : null,
                'metadata' => $assembled,
            );
        }

        $this->db->select("*");
        $this->db->where("sid",$sid);
		$this->db->where("uid",$uid);
        $variable=$this->db->get("editor_variables")->row_array();

		if(isset($variable['metadata']) && $metadata_detailed==true){
			$variable['metadata']=$this->Editor_model->decode_metadata($variable['metadata']);
			$this->normalize_variable_metadata($variable['metadata']);
		}
		return $variable;
    }

    function variable_by_name($sid,$fid,$name,$metadata_detailed=false)
    {
        $this->db->select("*");
        $this->db->where("sid",$sid);
        $this->db->where("fid",$fid);
		$this->db->where("name",$name);
        $variable=$this->db->get("editor_variables")->row_array();

		if ($variable && $metadata_detailed==true && $this->Editor_model->is_microdata_sid($sid)) {
			// Microdata variables live in the variable tables (review P0-5).
			return $this->variable($sid, (int) $variable['uid'], true);
		}

		if(isset($variable['metadata']) && $metadata_detailed==true){
			$variable['metadata']=$this->Editor_model->decode_metadata($variable['metadata']);
			$this->normalize_variable_metadata($variable['metadata']);
		}
		return $variable;
    }


    function variables_by_name($sid,$fid,$var_names,$metadata_detailed=false)
    {
        $this->db->select("*");
        $this->db->where("sid",$sid);
        $this->db->where("fid",$fid);
		$this->db->where_in("name",$var_names);
        $variables=$this->db->get("editor_variables")->result_array();

		if ($metadata_detailed==true && $this->Editor_model->is_microdata_sid($sid)) {
			// Microdata variables live in the variable tables (review P0-5): same flat shape
			// as below (row columns + exchange fields), built from the tables.
			$this->load->library('Variable_service');
			$assembled = $this->variable_service->assembleMany(array_map(function ($v) {
				return (int) $v['uid'];
			}, $variables));
			$out = array();
			foreach ($variables as $variable) {
				$uid = (int) $variable['uid'];
				unset($variable['metadata']);
				$out[] = array_merge($variable, isset($assembled[$uid]) ? $assembled[$uid] : array());
			}
			return $out;
		}

		$exclude_metadata=[];
        if ($metadata_detailed==true){
            foreach($variables as $key=>$variable){
                if(isset($variable['metadata'])){
                    $db_name = $variable['name'];
                    $db_labl = isset($variable['labl']) ? $variable['labl'] : '';
                    $var_metadata=$this->Editor_model->decode_metadata($variable['metadata']);
                    $this->normalize_variable_metadata($var_metadata);
                    unset($variable['metadata']);
                    foreach($exclude_metadata as $ex){
                        if (array_key_exists($ex, $var_metadata)){
                            unset($var_metadata[$ex]);
                        }
                    }
                    if (isset($variable['var_catgry']['stats'])){
                        unset($variable['var_catgry']['stats']);
                    }
                    $variables[$key]=array_merge($variable,$var_metadata);
                    $variables[$key]['name'] = $db_name;
                    $variables[$key]['labl'] = $db_labl;
                }
            }
        }
		return $variables;
    }

	/**
	 * Normalize variable metadata when read from DB so fields that should be numeric
	 * are int/float, and invalid values are removed. Fixes existing data where e.g.
	 * var_wgt was stored as string "1" or var_wgt_id in metadata overwrites DB value.
	 *
	 * @param array $var_metadata Decoded metadata (modified in place)
	 */
	private function normalize_variable_metadata(&$var_metadata)
	{
		if (!is_array($var_metadata)) {
			return;
		}

		// var_wgt: must be 0 or 1 (integer) for UI and schema
		if (array_key_exists('var_wgt', $var_metadata)) {
			$v = $var_metadata['var_wgt'];
			if ($v === 1 || $v === '1' || $v === true) {
				$var_metadata['var_wgt'] = 1;
			} elseif ($v === 0 || $v === '0' || $v === false || $v === '' || $v === null) {
				$var_metadata['var_wgt'] = 0;
			} elseif (is_numeric($v) && (int)$v !== 0) {
				$var_metadata['var_wgt'] = 1;
			} else {
				$var_metadata['var_wgt'] = 0;
			}
		}

		// var_wgt_id in metadata: positive integer UID only; 0/"0" mean no weight (omit from metadata)
		if (array_key_exists('var_wgt_id', $var_metadata)) {
			$v = $var_metadata['var_wgt_id'];
			if (is_numeric($v) && (int)$v > 0) {
				$var_metadata['var_wgt_id'] = (int)$v;
			} else {
				unset($var_metadata['var_wgt_id']);
			}
		}

		// Legacy typo var_qstn_ivuinstr → canonical var_qstn_ivulnstr (NADA / variable-schema)
		if (array_key_exists('var_qstn_ivuinstr', $var_metadata)) {
			$legacy = $var_metadata['var_qstn_ivuinstr'];
			if (($var_metadata['var_qstn_ivulnstr'] ?? '') === '' && $legacy !== '' && $legacy !== null) {
				$var_metadata['var_qstn_ivulnstr'] = $legacy;
			}
			unset($var_metadata['var_qstn_ivuinstr']);
		}

		// Legacy key var_resp_unit (older DDI imports) → canonical var_respunit
		if (array_key_exists('var_resp_unit', $var_metadata)) {
			$legacy = $var_metadata['var_resp_unit'];
			if (($var_metadata['var_respunit'] ?? '') === '' && $legacy !== '' && $legacy !== null) {
				$var_metadata['var_respunit'] = $legacy;
			}
			unset($var_metadata['var_resp_unit']);
		}

		// var_std_catgry: editor stores a one-row array; JSON export/schema use a single object
		if (isset($var_metadata['var_std_catgry']) && is_array($var_metadata['var_std_catgry'])
			&& !empty($var_metadata['var_std_catgry']) && !isset($var_metadata['var_std_catgry'][0])) {
			$var_metadata['var_std_catgry'] = array($var_metadata['var_std_catgry']);
		}
	}

	/**
	 * Interviewer instructions (DDI ivuInstr), canonical metadata key var_qstn_ivulnstr.
	 *
	 * @param array $variable Variable row or metadata array
	 * @return string
	 */
	public static function var_qstn_ivulnstr_value($variable)
	{
		if (!is_array($variable)) {
			return '';
		}
		$canonical = $variable['var_qstn_ivulnstr'] ?? '';
		if ($canonical !== '' && $canonical !== null) {
			return (string)$canonical;
		}
		$legacy = $variable['var_qstn_ivuinstr'] ?? '';
		return $legacy !== null ? (string)$legacy : '';
	}

	/**
	 * Response unit (DDI respUnit), canonical metadata key var_respunit.
	 *
	 * @param array $variable Variable row or metadata array
	 * @return string
	 */
	public static function var_respunit_value($variable)
	{
		if (!is_array($variable)) {
			return '';
		}
		$canonical = $variable['var_respunit'] ?? '';
		if ($canonical !== '' && $canonical !== null) {
			return (string)$canonical;
		}
		$legacy = $variable['var_resp_unit'] ?? '';
		return $legacy !== null ? (string)$legacy : '';
	}

	/**
	 * 
	 * 
	 * Validate data file
	 * @options - array of fields
	 * @is_new - boolean - for new records
	 * 
	 **/
	function validate($options,$is_new=true)
	{		
		$this->load->library("form_validation");
		$this->form_validation->reset_validation();
		$this->form_validation->set_data($options);
	
		//validation rules for a new record
		if($is_new){				
			$this->form_validation->set_rules('fid', 'File ID', 'xss_clean|trim|max_length[50]|required|alpha_dash');
			$this->form_validation->set_rules('vid', 'Variable ID', 'required|xss_clean|trim|max_length[100]|alpha_dash');	
			$this->form_validation->set_rules('name', 'Variable name', 'required|xss_clean|trim|max_length[255]');	
			//$this->form_validation->set_rules('labl', 'Label', 'required|xss_clean|trim|max_length[255]');	
		}
		
		if ($this->form_validation->run() == TRUE){
			return TRUE;
		}
		
		//failed
		$errors=$this->form_validation->error_array();
		$error_str=$this->form_validation->error_array_to_string($errors);
		throw new ValidationException("VALIDATION_ERROR: ".$error_str, $errors);
    }

	/**
	 * Validate variable name for renaming (Stata/SPSS-style rules).
	 * Rules: must start with a letter; only letters, numbers, underscores; no spaces, no dots; max 32 chars.
	 * Use this for the rename flow; use a separate validation when importing data.
	 *
	 * @param string $name Variable name to validate
	 * @return array ['valid' => bool, 'message' => string] empty message when valid
	 */
	public function validate_variable_name_for_rename($name)
	{
		$name = trim($name);
		$max_len = 32;
		if ($name === '') {
			return array('valid' => false, 'message' => 'Variable name is required.', 'reason' => 'empty');
		}
		if (strlen($name) > $max_len) {
			return array('valid' => false, 'message' => 'Variable name cannot be longer than ' . $max_len . ' characters.', 'reason' => 'too_long');
		}
		if (!preg_match('/^[a-zA-Z]/', $name)) {
			$reason = (substr($name, 0, 1) === '_') ? 'leading_underscore' : 'starts_with_number';
			return array('valid' => false, 'message' => 'Variable name must start with a letter (a-z, A-Z).', 'reason' => $reason);
		}
		if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
			return array('valid' => false, 'message' => 'Variable name may only contain letters, numbers, and underscores. No spaces or special characters.', 'reason' => 'invalid_chars');
		}
		return array('valid' => true, 'message' => '', 'reason' => '');
	}

	/**
	 * Get list of variables with invalid names (Stata/SPSS rules) for a file.
	 *
	 * @param int $sid Project ID
	 * @param string $fid File ID
	 * @return array [ ['name' => string, 'message' => string, 'reason' => string], ... ]
	 */
	public function get_invalid_variable_names($sid, $fid)
	{
		$names = $this->get_variable_names_by_file($sid, $fid);
		$invalid = array();
		foreach ($names as $name) {
			$result = $this->validate_variable_name_for_rename($name);
			if (!$result['valid']) {
				$invalid[] = array(
					'name' => $name,
					'message' => $result['message'],
					'reason' => isset($result['reason']) ? $result['reason'] : 'invalid'
				);
			}
		}
		return $invalid;
	}

	/**
	 * Rename variables for a data file. Validates each new name (Stata/SPSS rules), updates DB, returns applied renames.
	 * Caller is responsible for rewriting the CSV header (Editor_datafile_model->rewrite_csv_header).
	 *
	 * @param int $sid Project ID
	 * @param string $fid File ID
	 * @param array $renames Array of ['old_name' => string, 'new_name' => string]
	 * @return array ['applied' => [['old_name'=>'','new_name'=>''], ...], 'errors' => [], 'rename_map' => [old=>new]]
	 */
	public function rename_variables($sid, $fid, $renames)
	{
		$this->Editor_model->check_project_editable($sid);
		$existing_names = $this->get_variable_names_by_file($sid, $fid);
		$names_in_use = array_flip($existing_names);
		$applied = array();
		$errors = array();
		$rename_map = array();

		foreach ($renames as $item) {
			$old_name = isset($item['old_name']) ? trim($item['old_name']) : '';
			$new_name = isset($item['new_name']) ? trim($item['new_name']) : '';
			if ($old_name === '' || $new_name === '') {
				$errors[] = array('old_name' => $old_name, 'new_name' => $new_name, 'message' => 'old_name and new_name are required.');
				continue;
			}
			if ($old_name === $new_name) {
				continue;
			}
			$valid = $this->validate_variable_name_for_rename($new_name);
			if (!$valid['valid']) {
				$errors[] = array('old_name' => $old_name, 'new_name' => $new_name, 'message' => $valid['message']);
				continue;
			}
			if (!isset($names_in_use[$old_name])) {
				$errors[] = array('old_name' => $old_name, 'new_name' => $new_name, 'message' => 'Variable not found.');
				continue;
			}
			if (isset($names_in_use[$new_name])) {
				$errors[] = array('old_name' => $old_name, 'new_name' => $new_name, 'message' => 'Another variable already has this name.');
				continue;
			}
			$this->db->where('sid', $sid);
			$this->db->where('fid', $fid);
			$this->db->where('name', $old_name);
			$this->db->update('editor_variables', array('name' => $new_name) + $this->edit_stamp());
			if ($this->db->affected_rows() > 0) {
				$applied[] = array('old_name' => $old_name, 'new_name' => $new_name);
				$rename_map[$old_name] = $new_name;
				unset($names_in_use[$old_name]);
				$names_in_use[$new_name] = true;
			}
		}

		return array('applied' => $applied, 'errors' => $errors, 'rename_map' => $rename_map);
	}


    /**
     * 
     * Validate variable against schema
     * 
     */
    function validate_schema($data)
    {
        return $this->Editor_model->validate_schema('variable', $data);
    }


    function validate_variables($sid)
    {
        foreach($this->chunk_reader_generator($sid) as $variable){
            try{
                $result=$this->validate_schema(array_remove_empty($variable['metadata']));
            }
            catch(ValidationException $e){
                $validation_errors=$e->GetValidationErrors();

                foreach($validation_errors as $idx=>$error)
                {
                    if (isset($error['message'])){
                        $validation_errors[$idx]['property']= 'variables/' . $variable['fid'];
                        $validation_errors[$idx]['message']=$error['message'] . ' - FILE: ' . $variable['fid'] . ' - Variable: ' . $variable['metadata']['name'];
                    }                    
                }

                throw new ValidationException("VALIDATION_ERROR: ".$e->getMessage(),$validation_errors);
            }
            
            //yield $variable['metadata'];
        }
    }


	/**
     * 
     * 
     * insert new variable
     * 
     * 
     */
    public function insert($sid,$options)
    {
        $this->Editor_model->check_project_editable($sid);
        $microdata = $this->Editor_model->is_microdata_sid($sid);
        $payload = null;

        foreach($options as $key=>$value){
            if(!in_array($key,$this->fields)){
                unset($options[$key]);
            }
        }
        if (isset($options['name'])) {
            $options['name'] = trim($options['name']);
        }

        $fid = isset($options['fid']) ? $options['fid'] : null;
        if (($fid === null || $fid === '') && isset($options['metadata']) && is_array($options['metadata'])) {
            $fid = isset($options['metadata']['fid']) ? $options['metadata']['fid'] : (isset($options['metadata']['file_id']) ? $options['metadata']['file_id'] : null);
        }
        $name = isset($options['name']) ? $options['name'] : '';
        if ($name === '' && isset($options['metadata']['name'])) {
            $name = $options['metadata']['name'];
        }
        if ($fid !== null && $fid !== '' && trim((string) $name) !== '') {
            $this->load->library('Variable_service');
            $this->variable_service->assert_name_available($sid, $fid, $name);
        }

        $options['sid']=$sid;

        //metadata
        if(isset($options['metadata'])){
            $payload = $options['metadata'];
            // Sync var_invalrng.values and is_missing on categories
            $options['metadata'] = $this->sync_invalrng_and_is_missing($options['metadata']);
            $payload = $options['metadata'];
            // Remove var_catgry when freq is disabled
            $options['metadata'] = $this->remove_catgry_when_freq_disabled($options['metadata']);
            $payload = $options['metadata'];
            $this->normalize_variable_metadata($options['metadata']);
            
            $core=$this->get_variable_core_fields($options['metadata']);
            $options=array_merge($options,$core);
            if ($microdata) {
                // Tables are the store; do not refresh leftover blob columns.
                unset($options['metadata'], $options['user_missings']);
            } else {
                $options['metadata']=$this->Editor_model->encode_metadata($options['metadata']);
            }
        }

        // vid is unique per project (review P0-11): an empty vid gets a new one, a vid
        // already used is resolved the way imports do (file prefix, then a suffix).
        // Callers that resolve their own vids (imports) pass free ones; this is one
        // indexed lookup for them.
        $this->load->library('Variable_service');
        $vid = isset($options['vid']) ? trim((string) $options['vid']) : '';
        if ($vid === '') {
            $options['vid'] = $this->variable_service->mint_vid($sid);
        } else {
            $taken = $this->db->select('uid')->where('sid', (int) $sid)->where('vid', $vid)->limit(1)
                ->get('editor_variables')->row_array();
            $options['vid'] = $taken
                ? $this->variable_service->resolve_import_vid($sid, $vid, isset($options['fid']) ? $options['fid'] : null)
                : $vid;
        }

        $options = array_merge($options, $this->edit_stamp());
        $this->db->insert("editor_variables",$options);
        $insert_id=$this->db->insert_id();

        if ($microdata && is_array($payload) && $insert_id) {
            $this->load->library('Variable_service');
            $payload['fid'] = isset($options['fid']) ? $options['fid'] : (isset($payload['fid']) ? $payload['fid'] : null);
            $payload['file_id'] = $payload['fid'];
            $payload['name'] = isset($options['name']) ? $options['name'] : (isset($payload['name']) ? $payload['name'] : '');
            $payload['vid'] = isset($options['vid']) ? $options['vid'] : (isset($payload['vid']) ? $payload['vid'] : '');
            $this->variable_service->persist($sid, (int) $insert_id, $payload);
        }

        return $insert_id;
    }

    public function update($sid,$uid,$options)
    {        
        $this->Editor_model->check_project_editable($sid);
        $microdata = $this->Editor_model->is_microdata_sid($sid);
        $payload = null;

        foreach($options as $key=>$value){
            if(!in_array($key,$this->fields)){
                unset($options[$key]);
            }
        }
        if (isset($options['name'])) {
            $options['name'] = trim($options['name']);
        }

        $options['sid']=$sid;
        

        //metadata
        if(isset($options['metadata'])){
            $options['metadata'] = $this->sync_invalrng_and_is_missing($options['metadata']);
            $options['metadata'] = $this->remove_catgry_when_freq_disabled($options['metadata']);
            $this->normalize_variable_metadata($options['metadata']);
            $payload = $options['metadata'];
            
            $core=$this->get_variable_core_fields($options['metadata']);
            $options=array_merge($options,$core);
            if ($microdata) {
                unset($options['metadata'], $options['user_missings']);
            } else {
                $options['metadata']=$this->Editor_model->encode_metadata($options['metadata']);
            }
        }

        if ($microdata && is_array($payload)) {
            $this->load->library('Variable_service');
            $payload['fid'] = isset($options['fid']) ? $options['fid'] : (isset($payload['fid']) ? $payload['fid'] : null);
            $payload['file_id'] = $payload['fid'];
            if (isset($options['name'])) {
                $payload['name'] = $options['name'];
            }
            if (isset($options['vid'])) {
                $payload['vid'] = $options['vid'];
            }
            $this->variable_service->persist($sid, (int) $uid, $payload);
            $this->touch($sid, $uid);
            return $uid;
        }

        $options = array_merge($options, $this->edit_stamp());
        $this->db->where('sid',$sid);
        $this->db->where('uid',$uid);
        $this->db->update("editor_variables",$options);
        return $uid;
    }


    /**
     * Extract core DB columns from variable metadata. Mutates $variable to keep var_wgt_id in metadata
     * aligned with the editor rules: character variables cannot reference a weight; 0 / empty / "0" mean none.
     *
     * @param array $variable Metadata array (by reference)
     * @return array Core fields for editor_variables row
     */
    function get_variable_core_fields(&$variable)
    {
        //fid,vid,name,labl,sort_order,user_missings,is_weight,field_dtype, field_format
        $missings=(array)array_data_get($variable,'var_invalrng.values','');
        $missings=implode(",",$missings);
        $dtype=array_data_get($variable,'var_format.type','');
        $interval_type=array_data_get($variable,'var_intrvl','');

        $var_wgt_id_out = 0;
        if ($dtype === 'character') {
            unset($variable['var_wgt_id']);
        } elseif (isset($variable['var_wgt_id'])) {
            $raw = $variable['var_wgt_id'];
            if ($raw !== '' && $raw !== null && is_numeric($raw) && (int)$raw > 0) {
                $var_wgt_id_out = (int)$raw;
                $variable['var_wgt_id'] = $var_wgt_id_out;
            } else {
                unset($variable['var_wgt_id']);
            }
        }

        $core_fields=array(
            'fid'=>$variable['fid'],
            'vid'=>$variable['vid'],
            'name'=>$variable['name'],
            'labl'=>isset($variable['labl']) ? $variable['labl'] : '',
            'user_missings'=>$missings,
            'is_weight'=> isset($variable['var_wgt']) ? (int)$variable['var_wgt'] : 0,
            'is_key'=> isset($variable['is_key']) ? (int)$variable['is_key'] : 0,
            'field_dtype'=>$dtype,
            'interval_type'=>$interval_type,
            'var_wgt_id'=>$var_wgt_id_out,
        );

        return $core_fields;
    }

    /**
     * 
     * Sync var_invalrng.values and is_missing on categories
     *      
     * 1. var_invalrng.values is populated from categories with is_missing=1
     * 2. is_missing on each category is set from var_invalrng.values (omitted when not missing)
     * 
     * @param array $variable Variable metadata array
     * @return array Variable with synced var_invalrng.values and is_missing
     */
    private function sync_invalrng_and_is_missing($variable)
    {
        // Check if var_invalrng.values was set
        $var_invalrng_was_set = isset($variable['var_invalrng']) && 
                                 isset($variable['var_invalrng']['values']);
        
        // Initialize var_invalrng structure if not exists
        if (!isset($variable['var_invalrng'])) {
            $variable['var_invalrng'] = array('values' => array());
        }
        if (!isset($variable['var_invalrng']['values'])) {
            $variable['var_invalrng']['values'] = array();
        }

        // Step 1: Extract is_missing from categories and populate var_invalrng.values
        if (!$var_invalrng_was_set && isset($variable['var_catgry']) && is_array($variable['var_catgry'])) {
            $missing_from_categories = array();
            foreach($variable['var_catgry'] as $cat) {
                if (isset($cat['is_missing']) && 
                    ($cat['is_missing'] == '1' || $cat['is_missing'] == 'Y' || $cat['is_missing'] == 1 || $cat['is_missing'] === true)) {
                    if (isset($cat['value']) && $cat['value'] !== null && $cat['value'] !== '') {
                        $missing_from_categories[] = (string)$cat['value'];
                    }
                }
            }
            
            if (!empty($missing_from_categories)) {
                $variable['var_invalrng']['values'] = array_values(array_unique($missing_from_categories));
            }
        }

        // Step 2: Set is_missing on each category from var_invalrng.values (omit key when not missing)
        if (isset($variable['var_catgry']) && is_array($variable['var_catgry'])) {
            $missing_vals = array();
            if (isset($variable['var_invalrng']['values']) && is_array($variable['var_invalrng']['values'])) {
                $missing_vals = array_map('strval', $variable['var_invalrng']['values']);
            }
            foreach($variable['var_catgry'] as &$cat) {
                if (!isset($cat['value'])) {
                    continue;
                }
                $cv = (string)$cat['value'];
                if (in_array($cv, $missing_vals, true)) {
                    $cat['is_missing'] = '1';
                } else {
                    unset($cat['is_missing']);
                }
            }
            unset($cat);
        }

        return $variable;
    }

    /**
     * Remove var_catgry from metadata when sum_stats_options.freq is false.
     * var_catgry_labels is kept so user-edited labels can be restored when freq is re-enabled.
     *
     * @param array $variable Variable metadata array
     * @return array Variable with var_catgry removed when freq is disabled
     */
    private function remove_catgry_when_freq_disabled($variable)
    {
        if (isset($variable['sum_stats_options']['freq']) && $variable['sum_stats_options']['freq'] === false) {
            unset($variable['var_catgry']);
        }
        return $variable;
    }

    function get_name_by_var_wgt_id($sid,$uid)
    {
        $this->db->select("uid,name");
        $this->db->where("sid",$sid);
        $this->db->where("uid",$uid);
        $row=$this->db->get("editor_variables")->row_array();
        
        if ($row){
            return $row['name'];
        }

        return '';
    }


    /**
     * Ordered variable uids for one data file (codebook order).
     */
    function list_uids_ordered_for_file($sid, $fid)
    {
        $this->db->select('uid');
        $this->db->where('sid', (int) $sid);
        $this->db->where('fid', $fid);
        $this->db->order_by('sort_order', 'asc');
        $this->db->order_by('uid', 'asc');
        $rows = $this->db->get('editor_variables')->result_array();
        $out = array();
        foreach ($rows as $row) {
            $out[] = (int) $row['uid'];
        }
        return $out;
    }

    /**
     * Move one variable within a file: insert $moved_uid immediately before $before_uid.
     * When $before_uid is null, append to the end of the file's order.
     */
    /**
     * Move a variable before $before_uid, or right after $after_uid (a drop on the last slot
     * of a page that is not the last page, review P1-7); with neither, to the end of the file.
     */
    function move_variable_in_file($sid, $fid, $moved_uid, $before_uid = null, $after_uid = null)
    {
        $sid = (int) $sid;
        $moved_uid = (int) $moved_uid;
        $uids = $this->list_uids_ordered_for_file($sid, $fid);
        $pos = array_search($moved_uid, $uids, true);
        if ($pos === false) {
            throw new Exception('Variable not found in this data file');
        }
        array_splice($uids, $pos, 1);
        if (($before_uid === null || $before_uid === '') && $after_uid !== null && $after_uid !== '') {
            $after_at = array_search((int) $after_uid, $uids, true);
            if ($after_at === false) {
                throw new Exception('Target position not found in this data file');
            }
            array_splice($uids, $after_at + 1, 0, array($moved_uid));
        } elseif ($before_uid === null || $before_uid === '') {
            $uids[] = $moved_uid;
        } else {
            $before_uid = (int) $before_uid;
            $insert_at = array_search($before_uid, $uids, true);
            if ($insert_at === false) {
                throw new Exception('Target position not found in this data file');
            }
            array_splice($uids, $insert_at, 0, array($moved_uid));
        }
        $this->apply_sort_order_to_uids($sid, $fid, $uids);
        // Only the moved variable was edited; the others just shifted.
        $this->touch($sid, $moved_uid);
        return $uids;
    }

    /**
     * Set the order of variables in one file. Variables whose position changes are marked
     * as edited. Positions are compared, not sort_order: imported rows can all hold 0.
     */
    function reorder_file($sid, $fid, array $uids)
    {
        $uids = array_map('intval', $uids);
        $before = $this->list_uids_ordered_for_file($sid, $fid);
        $this->apply_sort_order_to_uids($sid, $fid, $uids);
        $this->touch($sid, array_values(array_diff_assoc($this->list_uids_ordered_for_file($sid, $fid), $before)));
    }

    /**
     * Renumber sort_order for variables in one file only (0..n-1).
     */
    function apply_sort_order_to_uids($sid, $fid, array $uids)
    {
        $this->Editor_model->check_project_editable($sid);
        $sid = (int) $sid;
        foreach ($uids as $idx => $uid) {
            $this->db->where('sid', $sid);
            $this->db->where('fid', $fid);
            $this->db->where('uid', (int) $uid);
            $this->db->update('editor_variables', array('sort_order' => (int) $idx));
        }
    }

    /**
     * Variable names that appear more than once in a data file.
     *
     * @return array{count: int, names: array<string, int>}
     */
    function duplicate_variable_names_in_file($sid, $fid)
    {
        $sql = 'SELECT name, COUNT(*) AS cnt FROM editor_variables
            WHERE sid = ? AND fid = ?
            GROUP BY name HAVING cnt > 1';
        $rows = $this->db->query($sql, array((int) $sid, $fid))->result_array();
        $names = array();
        foreach ($rows as $row) {
            if ($row['name'] !== null && $row['name'] !== '') {
                $names[$row['name']] = (int) $row['cnt'];
            }
        }
        return array(
            'count' => count($names),
            'names' => $names,
        );
    }

    function set_sort_order($sid, $values)
    {
        $this->Editor_model->check_project_editable($sid);
        //delete existing sort order
        $this->delete_sort_tmp($sid);

        //insert into a temp table
        $this->insert_sort_tmp($sid,$values);

        //variables that keep their position are not marked as edited; a separate query
        //because MySQL does not order the assignments of a multi-table update
        $stamp = $this->edit_stamp();
        $this->db->query('update editor_variables v
                                inner join editor_variables_sort_tmp tmp on tmp.var_uid=v.uid
                                set v.changed=?, v.changed_by=?
                                where v.sid=? and not (v.sort_order <=> tmp.sort_order)',
            array($stamp['changed'], $stamp['changed_by'], (int) $sid));

        //update sort order
        $this->db->query('update editor_variables v
                                inner join editor_variables_sort_tmp tmp on tmp.var_uid=v.uid
                                set v.sort_order=tmp.sort_order
                                where v.sid='.(int)$sid);

        $this->delete_sort_tmp($sid);
    }

    function insert_sort_tmp($sid,$values)
    {
        $options=array();
        foreach($values as $idx=>$value){
            $options[]=array(
                'sid'=>$sid,
                'var_uid'=>$value,
                'sort_order'=>$idx
            );
        }

        $this->db->insert_batch("editor_variables_sort_tmp",$options);
    }

    function delete_sort_tmp($sid)
    {
        $this->db->where('sid',$sid);
        $this->db->delete("editor_variables_sort_tmp");
    }


    /**
     * 
     * Populate variable category value/labels 
     * 
     * Note: this will replace existing values/labels from variable var_catgry field
     * 
     * 
     */
    function populate_categry_labels($sid)
    {
        $output=[
            'skipped'=>[],
            'updated'=>[],
        ];

        // Blob-era repair. Microdata value labels are rows in variable_categories, so
        // there is nothing to populate; running the loop would persist every assembled
        // variable back over itself (review P0-5 / P2-4).
        if ($this->Editor_model->is_microdata_sid($sid)) {
            $output['note'] = 'Not needed: value labels are stored per category.';
            return $output;
        }
        foreach($this->chunk_reader_generator($sid) as $variable){

            if (isset($variable['metadata']['var_catgry_labels']) && 
                    is_array($variable['metadata']['var_catgry_labels']) && 
                    count($variable['metadata']['var_catgry_labels'])>0)
                {
                $output['skipped'][]=$variable['uid'];
                continue;
            }

            if (isset($variable['metadata']['var_catgry'])){

                //ignore if stats_option is set to not include frequencies
                if (isset($variable['metadata']['sum_stats_options']) && 
                    isset($variable['metadata']['sum_stats_options']['freq']) &&
                    $variable['metadata']['sum_stats_options']['freq'] == false
                    ){
                    $output['skipped_stats'][]=$variable['uid'];
                    continue;
                }

                $labels=array();                
                foreach($variable['metadata']['var_catgry'] as $i=>$catgry){

                    if (!isset($catgry['value'])) {
                        continue;
                    }

                    // var_catgry lists every observed value; only labelled ones are labels.
                    if (!isset($catgry['labl']) || trim((string)$catgry['labl'])===''){
                        continue;
                    }

                    $labels[]=array(
                        'value'=>$catgry['value'],
                        'labl'=> $catgry['labl']
                    );                    
                }

                $variable['metadata']['var_catgry_labels']=$labels;
                $output['updated'][]=$variable['uid'];
                $this->update($sid,$variable['uid'],array('metadata'=>$variable['metadata']));
            }
            else {
                $output['skipped'][]=$variable['uid'];
            }
        }
        return $output;  
    }


    function get_variable_names_by_file($sid,$file_id)
    {
        $this->db->select("name");
        $this->db->where("sid",$sid);
        $this->db->where("fid",$file_id);
        $result=$this->db->get("editor_variables")->result_array();

        $names=array();
        foreach($result as $row){
            $names[]=$row['name'];
        }

        return $names;
    }


    /**
     * 
     * Return variable by data file name + variable name
     * 
     */
    function get_variable_by_filename($sid,$file_name, $var_name)
    {
        $this->db->select("v.*");
        $this->db->from("editor_variables v");
        // file ids (F1, F2…) repeat across projects: join on the project too.
        $this->db->join("editor_data_files f","f.file_id=v.fid AND f.sid=v.sid");
        $this->db->where("v.sid",$sid);
        $this->db->where("f.file_name",$file_name);
        $this->db->where("v.name",$var_name);
        $variable=$this->db->get()->row_array();

        // Microdata: the blob is not the variable any more; callers use the uid.
        if ($variable && $this->Editor_model->is_microdata_sid($sid)) {
            unset($variable['metadata']);
            return $variable;
        }

        if(isset($variable['metadata'])){
			$variable['metadata']=$this->Editor_model->decode_metadata($variable['metadata']);
			$this->normalize_variable_metadata($variable['metadata']);
		}

        return $variable;
    }


    /**
     * 
     * Get key variables
     *  
     * 
     **/
    function key_variables($sid,$file_id=null)
    {
        $this->db->select("uid,sid,fid,vid,name,labl,field_dtype,sort_order,is_key");
        $this->db->where("sid",$sid);
        $this->db->where("is_key",1);
        $this->db->order_by("sort_order,uid","asc");

        if($file_id){
            $this->db->where("fid",$file_id);
        }

        $variables=$this->db->get("editor_variables")->result_array();

        return $variables;
    }



    /**
     * 
     * 
     * Get key variable names or VIDs
     * 
     * @param $use_vid - true|false - use vid or name
     * 
     */
    function get_key_variable_names($sid,$file_id=null, $use_vid=true)
    {
       $key_variables=$this->key_variables($sid,$file_id);

        $names=array();
        foreach($key_variables as $row){
            if ($use_vid){
                $names[]=$row['vid'];
            }
            else{
                $names[]=$row['name'];
            }
        }

        return $names;
    }


    /**
     * Typed editor_variables row (no metadata blob). Used by Variable_service.
     *
     * @param int $uid
     * @param int|null $sid
     * @return array|false
     */
    function get_by_uid($uid, $sid = null)
    {
        $this->db->select($this->row_select_fields());
        $this->db->where('uid', (int) $uid);
        if ($sid !== null) {
            $this->db->where('sid', (int) $sid);
        }
        $row = $this->db->get('editor_variables')->row_array();
        if (!$row) {
            return false;
        }
        return $this->decode_row($row);
    }

    /**
     * @param int[] $uids
     * @return array keyed by uid
     */
    function get_by_uids(array $uids)
    {
        $uids = array_values(array_unique(array_map('intval', $uids)));
        if (!$uids) {
            return array();
        }
        $this->db->select($this->row_select_fields());
        $this->db->where_in('uid', $uids);
        $rows = $this->db->get('editor_variables')->result_array();
        $out = array();
        foreach ($rows as $row) {
            $row = $this->decode_row($row);
            $out[(int) $row['uid']] = $row;
        }
        return $out;
    }

    /**
     * Compact rows for the table-backed list (no blob, no categories).
     *
     * $filters: normalized by Variable_service::normalize_list_filters (keys listed in
     * LIST_FILTER_KEYS there, values 0/1 or a type name). A bool is the old is_weight flag.
     *
     * @return array{rows: array, total: int}
     */
    function list_rows($sid, $fid = null, $offset = 0, $limit = 200, $q = null, $filters = array())
    {
        $sid = (int) $sid;
        $offset = max(0, (int) $offset);
        $limit = max(1, (int) $limit);
        $q = ($q !== null && trim((string) $q) !== '') ? trim((string) $q) : null;
        if (!is_array($filters)) {
            $filters = !empty($filters) ? array('is_weight' => 1) : array();
        }

        // Same alias and filter code as the page query, so the total always matches it.
        $this->db->from('editor_variables v');
        $this->apply_list_rows_filter($sid, $fid, $q, $filters);
        $total = $this->db->count_all_results();

        $this->db->select(
            'v.uid, v.sid, v.fid, v.vid, v.name, v.labl, v.field_dtype, v.is_weight, v.var_wgt_id, v.sort_order, v.is_key, v.interval_type, '
            . 'IFNULL(s.is_stale, 0) AS is_stale, '
            // Counted per returned row (index lookup on variable_uid). A GROUP BY derived
            // table here is materialized over every project's categories/frequencies on
            // each page load.
            . '(SELECT COUNT(*) FROM variable_categories c WHERE c.variable_uid = v.uid) AS category_count, '
            . '(SELECT COUNT(*) FROM variable_frequencies f WHERE f.variable_uid = v.uid) AS frequency_count, '
            . 's.frequencies_skipped_reason, s.distinct_value_count, s.labelled_value_count, '
            // Date category for the list icon (Date_formats); JSON null reads as NULL.
            . "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(v.doc, '$.var_format.category')), 'null') AS date_category",
            false
        );
        $this->db->from('editor_variables v');
        $this->db->join('variable_stats s', 's.variable_uid = v.uid', 'left');
        $this->apply_list_rows_filter($sid, $fid, $q, $filters);
        $this->db->order_by('v.sort_order, v.uid', 'asc');
        $this->db->limit($limit, $offset);
        $rows = $this->db->get()->result_array();

        return array('rows' => $rows, 'total' => $total);
    }

    /**
     * WHERE for list_rows on editor_variables aliased `v`. Filters on other
     * tables are EXISTS subqueries (index lookups on variable_uid), so the count query
     * needs no joins. Values are fixed by normalize_list_filters; no user text reaches SQL
     * here except $q, which goes through like().
     */
    private function apply_list_rows_filter($sid, $fid, $q, array $filters)
    {
        $this->db->where('v.sid', $sid);
        if ($fid !== null && $fid !== '') {
            $this->db->where('v.fid', $fid);
        }
        if ($q !== null && $q !== '') {
            $this->db->group_start();
            $this->db->like('v.name', $q);
            $this->db->or_like('v.labl', $q);
            $this->db->group_end();
        }

        $flag = function ($key) use ($filters) {
            return array_key_exists($key, $filters) ? (int) $filters[$key] : null;
        };
        $exists = function ($on, $sql) {
            $this->db->where(($on ? 'EXISTS ' : 'NOT EXISTS ') . '(' . $sql . ')', null, false);
        };

        if (isset($filters['uids']) && is_array($filters['uids'])) {
            if ($filters['uids']) {
                $this->db->where_in('v.uid', array_map('intval', $filters['uids']));
            } else {
                $this->db->where('1 = 0', null, false);
            }
        }
        if (isset($filters['interval_type'])) {
            $this->db->where('v.interval_type', $filters['interval_type']);
        }
        if (isset($filters['type'])) {
            if ($filters['type'] === 'numeric') {
                $this->db->where('v.field_dtype', 'numeric');
            } elseif ($filters['type'] === 'character') {
                $this->db->where_in('v.field_dtype', array('character', 'fixed'));
            }
        }
        if (($f = $flag('is_weight')) !== null) {
            $this->db->where('IFNULL(v.is_weight, 0) ' . ($f ? '= 1' : '= 0'), null, false);
        }
        if (($f = $flag('weighted')) !== null) {
            $this->db->where('IFNULL(v.var_wgt_id, 0) ' . ($f ? '> 0' : '= 0'), null, false);
        }
        if (($f = $flag('is_key')) !== null) {
            $this->db->where('IFNULL(v.is_key, 0) ' . ($f ? '= 1' : '= 0'), null, false);
        }
        if (($f = $flag('has_categories')) !== null) {
            $exists($f, 'SELECT 1 FROM variable_categories fc WHERE fc.variable_uid = v.uid');
        }
        if (($f = $flag('has_frequencies')) !== null) {
            $exists($f, 'SELECT 1 FROM variable_frequencies ff WHERE ff.variable_uid = v.uid');
        }
        if (($f = $flag('stale')) !== null) {
            $exists($f, 'SELECT 1 FROM variable_stats fs WHERE fs.variable_uid = v.uid AND fs.is_stale = 1');
        }
        if (($f = $flag('frequency_issue')) !== null) {
            // Same rule as hasFrequencyIssue() in vue-variables-component.js.
            $exists($f, "SELECT 1 FROM variable_stats fi WHERE fi.variable_uid = v.uid"
                . " AND fi.labelled_value_count > 0"
                . " AND fi.frequencies_skipped_reason IN ('over_auto_limit','over_max_limit')");
        }
        if (($f = $flag('has_warnings')) !== null) {
            // Anything the grid or header flags: stale stats, a frequency issue, or a name
            // that is empty, invalid (validate_variable_name_for_rename rules) or duplicated
            // in the file (same grouping as duplicate_variable_names_in_file). Duplicates are
            // grouped once per file: a correlated per-row lookup is O(n²) without a name index.
            $dup_scope = 'sid = ' . (int) $sid
                . (($fid !== null && $fid !== '') ? ' AND fid = ' . $this->db->escape($fid) : '');
            $warn = "("
                . "EXISTS (SELECT 1 FROM variable_stats ws WHERE ws.variable_uid = v.uid AND ws.is_stale = 1)"
                . " OR EXISTS (SELECT 1 FROM variable_stats wf WHERE wf.variable_uid = v.uid"
                . " AND wf.labelled_value_count > 0"
                . " AND wf.frequencies_skipped_reason IN ('over_auto_limit','over_max_limit'))"
                . " OR v.name IS NULL"
                . " OR CHAR_LENGTH(TRIM(v.name)) > 32"
                . " OR TRIM(v.name) NOT REGEXP '^[A-Za-z][A-Za-z0-9_]*$'"
                . " OR v.name IN (SELECT dn.name FROM (SELECT name FROM editor_variables"
                . " WHERE " . $dup_scope . " AND name <> '' GROUP BY fid, name HAVING COUNT(*) > 1) dn)"
                . ")";
            $this->db->where($f ? $warn : 'NOT ' . $warn, null, false);
        }
        if (($f = $flag('empty_label')) !== null) {
            $this->db->where($f ? "(v.labl IS NULL OR v.labl = '')" : "(v.labl IS NOT NULL AND v.labl <> '')", null, false);
        }
    }

    function insert_row($sid, array $options)
    {
        $options['sid'] = (int) $sid;
        $options = $this->encode_row($options);
        $this->db->insert('editor_variables', $options);
        return (int) $this->db->insert_id();
    }

    /**
     * Who edited a variable and when. changed_by is NULL when there is no user (CLI, workers).
     * Use for user edits only: recomputing statistics and project upgrades are not edits.
     *
     * @return array{changed: int, changed_by: int|null}
     */
    public function edit_stamp()
    {
        $user_id = null;
        if (!is_cli()) {
            $ci = &get_instance();
            if (method_exists($ci, 'get_api_user_id')) {
                $user_id = $ci->get_api_user_id();
            } elseif (isset($ci->session)) {
                $user_id = $ci->session->userdata('user_id');
            }
        }
        return array(
            'changed' => (int) date('U'),
            'changed_by' => $user_id ? (int) $user_id : null,
        );
    }

    /**
     * Mark variables as edited when the edit itself is stored elsewhere.
     *
     * @param int $sid
     * @param int|int[] $uids
     */
    public function touch($sid, $uids)
    {
        $uids = array_map('intval', (array) $uids);
        if (!$uids) {
            return;
        }
        $this->db->where('sid', (int) $sid);
        $this->db->where_in('uid', $uids);
        $this->db->update('editor_variables', $this->edit_stamp());
    }

    function update_row($sid, $uid, array $options)
    {
        $options = $this->encode_row($options);
        unset($options['uid']);
        $options['sid'] = (int) $sid;
        $this->db->where('sid', (int) $sid);
        $this->db->where('uid', (int) $uid);
        $this->db->update('editor_variables', $options);
        return (int) $uid;
    }

    private function row_fields()
    {
        return array(
            'sid', 'fid', 'vid', 'name', 'labl', 'sort_order',
            'user_missings', 'is_weight', 'is_key', 'field_dtype', 'field_format',
            'var_wgt_id', 'interval_type', 'var_dcml', 'missing_codes',
            'show_wgt', 'show_freq', 'show_missing', 'show_vald', 'show_invd',
            'show_min', 'show_max', 'show_mean', 'show_mean_wgt', 'show_stdev', 'show_stdev_wgt',
            'doc', 'created', 'created_by', 'changed', 'changed_by',
        );
    }

    private function row_select_fields()
    {
        return 'uid,' . implode(',', $this->row_fields());
    }

    private function encode_row(array $options)
    {
        $out = array();
        foreach ($this->row_fields() as $key) {
            if (!array_key_exists($key, $options)) {
                continue;
            }
            $value = $options[$key];
            if ($key === 'missing_codes' || $key === 'doc') {
                if ($value === null) {
                    $out[$key] = null;
                } else {
                    $out[$key] = is_string($value) ? $value : json_encode($value);
                }
                continue;
            }
            if ($key === 'name' && is_string($value)) {
                $value = trim($value);
            }
            if ($key === 'interval_type' && $value === '') {
                $value = null;
            }
            $out[$key] = $value;
        }
        return $out;
    }

    private function decode_row(array $row)
    {
        foreach (array('missing_codes', 'doc') as $key) {
            if (!isset($row[$key]) || $row[$key] === '' || $row[$key] === null) {
                $row[$key] = null;
                continue;
            }
            if (!is_array($row[$key])) {
                $decoded = json_decode($row[$key], true);
                $row[$key] = is_array($decoded) ? $decoded : null;
            }
        }
        return $row;
    }

    /**
     * Decode metadata blobs for the migrator. An empty blob comes back as metadata = null
     * (row written by the table store); a non-empty blob that fails to decode throws.
     *
     * @param int $sid
     * @return array
     */
    /**
     * Rows of a project with their decoded blob. With $collect_errors an unreadable blob
     * does not stop the read: the row gets `blob_error` and `metadata` null (the upgrade
     * reports it as a bad variable, review P0-13); otherwise it throws as before.
     */
    function rows_with_blob($sid, $collect_errors = false)
    {
        $this->db->select('uid,sid,fid,vid,name,labl,sort_order,is_weight,var_wgt_id,interval_type,metadata');
        $this->db->where('sid', (int) $sid);
        $this->db->order_by('uid', 'asc');
        $rows = $this->db->get('editor_variables')->result_array();

        foreach ($rows as $key => $row) {
            if ($row['metadata'] === null || trim((string) $row['metadata']) === '') {
                $rows[$key]['metadata'] = null;
                continue;
            }
            $decoded = $this->Editor_model->decode_metadata($row['metadata']);
            if (!is_array($decoded)) {
                $length = strlen($row['metadata']);
                $truncated = in_array($length, array(65535, 16777215, 4294967295), true);
                $message = 'VARIABLES_BLOB_DECODE_FAILED: uid ' . $row['uid']
                    . ' (' . $row['name'] . ', ' . $length . ' bytes'
                    . ($truncated ? ', truncated at the column size limit' : '') . ')';
                if ($collect_errors) {
                    $rows[$key]['metadata'] = null;
                    $rows[$key]['blob_error'] = $message;
                    continue;
                }
                throw new Exception($message);
            }
            $this->normalize_variable_metadata($decoded);
            $rows[$key]['metadata'] = $decoded;
        }

        return $rows;
    }

}    