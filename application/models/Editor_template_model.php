<?php

use Swaggest\JsonDiff\JsonDiff;
use Swaggest\JsonDiff\JsonPatch;
use Swaggest\JsonDiff\JsonPointer;
use Swaggest\JsonDiff\JsonMergePatch;

/**
 * 
 * Editor templates
 * 
 */

class Editor_template_model extends ci_model {
 
	private $fields=array(
		"id",
		"uid",
		"data_type", 
		"lang", 
		"template_type",
		"name", 
		"version", 
		"organization", 
		"author", 
		"description", 
		"instructions",
		"template", 
		"created",
		"created_by", 
		"changed",
		"changed_by",
		"owner_id",
		"deleted_at",
		"deleted_by",
		"is_deleted",
		"is_private",
		"is_published"
	);


	private $permissions=array(
		'view'=>'View',
		'edit'=>'Edit',		
		'admin'=>'Admin'
	);

	private $core_templates=[];
	private $data_type_alias_map=array(
		'survey'=>'microdata',
		'timeseries'=>'indicator',
		'timeseries-db'=>'indicator-db'
	);
	private $generated_suffix='__core';
	private $core_template_base_path=null;
	private $ci;

    public function __construct()
    {
        parent::__construct();		
		$this->ci =& get_instance();
		$this->ci->config->load('editor');
		$this->init_core_template_base_path();
		$this->init_core_templates();
		$this->ci->load->model('Template_acl_model');
		$this->ci->load->model('Edit_history_model');
		$this->ci->load->model('Editor_templates_codelists_model');
		$this->ci->load->library('Metadata_change_log');
		$this->ci->load->library('Audit_log');
		$this->Edit_history_model=$this->ci->Edit_history_model;
    }

	private function is_soft_deleted_row($template)
	{
		return is_array($template) && isset($template['is_deleted']) && (int)$template['is_deleted'] === 1;
	}

	private function active_template_filter_sql()
	{
		return "(`is_deleted` IS NULL OR `is_deleted` != 1)";
	}


	private function canonical_data_type($type)
	{
		if (!$type){
			return $type;
		}

		if (isset($this->data_type_alias_map[$type])){
			return $this->data_type_alias_map[$type];
		}

		return $type;
	}

	private function matching_data_types($type)
	{
		if (!$type){
			return array();
		}

		$canonical=$this->canonical_data_type($type);
		$types=array($canonical);

		foreach($this->data_type_alias_map as $legacy=>$normalized){
			if ($normalized===$canonical){
				$types[]=$legacy;
			}
		}

		if ($type!==$canonical){
			$types[]=$type;
		}

		return array_values(array_unique($types));
	}

	private function is_generated_template_uid($uid)
	{
		if (!is_string($uid) || $uid === ''){
			return false;
		}

		return substr($uid, -strlen($this->generated_suffix)) === $this->generated_suffix;
	}

	private function decorate_template_row($row)
	{
		if (is_array($row) && isset($row['uid'])){
			if (!isset($row['template_type']) || $row['template_type']===''){
				$row['template_type']=$this->is_generated_template_uid($row['uid']) ? 'generated' : 'custom';
			}

			$row['is_generated']=($row['template_type']==='generated');
		}
		return $row;
	}

	private function decorate_template_rows($rows)
	{
		if (!is_array($rows)){
			return $rows;
		}

		foreach($rows as $idx=>$row){
			$rows[$idx]=$this->decorate_template_row($row);
		}

		return $rows;
	}

	/**
	 * Add display names (first and last name, or the username) for user id columns, in one query.
	 * $columns: user id column => name column to add, e.g. ['owner_id' => 'owner_name']
	 */
	private function add_user_names($rows, $columns)
	{
		if (empty($rows)){
			return $rows;
		}

		$user_ids=array();
		foreach(array_keys($columns) as $column){
			$user_ids=array_merge($user_ids, array_column($rows, $column));
		}

		$this->ci->load->model('Editor_owners_model');
		$names=$this->ci->Editor_owners_model->get_display_names($user_ids);

		$usernames=array(
			'owner_id'=>'owner_username',
			'changed_by'=>'changed_by_username',
			'deleted_by'=>'deleted_by_username',
			'user_id'=>'username'
		);

		foreach($rows as $idx=>$row){
			foreach($columns as $column=>$name_column){
				$username=isset($usernames[$column], $row[$usernames[$column]]) ? $row[$usernames[$column]] : null;
				$rows[$idx][$name_column]=empty($row[$column])
					? null
					: $this->ci->Editor_owners_model->display_name($names, $row[$column], $username);
			}
		}

		return $rows;
	}

	private function init_core_template_base_path()
	{
		$editor_config = $this->ci->config->item('editor');
		$base_path = APPPATH . 'editor_templates';

		if (is_array($editor_config) && !empty($editor_config['core_template_path'])) {
			$base_path = $editor_config['core_template_path'];
		}

		$this->core_template_base_path = unix_path(rtrim($base_path, '/'));
	}

	public function get_core_template_base_path()
	{
		if ($this->core_template_base_path === null) {
			$this->init_core_template_base_path();
		}

		return $this->core_template_base_path;
	}

	private function resolve_core_template_path($relative_path)
	{
		$relative_path = ltrim(str_replace('\\', '/', (string)$relative_path), '/');
		return unix_path($this->get_core_template_base_path() . '/' . $relative_path);
	}

	function init_core_templates()
	{
		require_once(APPPATH.'config/editor_templates.php');

		if (!isset($config)){		
			throw new Exception("config/editor_templates not loaded");
		}

		foreach($config as $key=>$templates){

			if ($key === 'editor_template_defaults' || !is_array($templates)){
				continue;
			}

			foreach($templates as $idx=>$template){

				if (!is_array($template) || !isset($template['uid'], $template['template'])){
					continue;
				}

				$template_json='';
				$template_path=$this->resolve_core_template_path($template['template']);

				if (file_exists($template_path)){
					$template_json=$template['template'];
				}
				else{
					//throw new Exception("template not found" .$template_path);
				}

				$this->core_templates[]=array(
					'uid'=>$template['uid'],
					'template_type'=>'core',
					'name'=> $template['name'],
					'data_type'=>$this->canonical_data_type($key),
					'lang'=>$template['lang'],
					'template'=>$template_json
				);
			}
		}
	}

	function get_core_template_by_uid($uid)
	{
		foreach($this->core_templates as $template){
			if ($template['uid']==$uid){
				return $template;
			}
		}
	}

	function get_core_templates_by_type($type)
	{
		$type=$this->canonical_data_type($type);
		$templates_=array();
		foreach($this->core_templates as $idx=>$template){
			if ($type==$template['data_type']){
				$templates_[]= $template;
			}
		}
		return $templates_;
	}

	public function resolve_core_template_uid($identifier)
	{
		if (!$identifier){
			return null;
		}

		foreach($this->core_templates as $template){
			if ($template['uid']===$identifier){
				return $template['uid'];
			}
		}

		$core=$this->get_core_template_by_data_type($identifier);
		if (!empty($core)){
			return $core[0]['uid'];
		}

		return null;
	}

	public function build_generated_template_uid($schema_uid)
	{
		return $schema_uid . '__core';
	}

	public function upsert_generated_template($schema, $template_payload)
	{
		if (empty($schema['uid'])) {
			throw new Exception("Schema UID is required to generate template.");
		}

		$template_uid = $this->build_generated_template_uid($schema['uid']);
		$name = !empty($schema['title'])
			? $schema['title'] . ' (Generated)'
			: ucfirst($schema['uid']) . ' (Generated)';

		$data = array(
			'uid' => $template_uid,
			'data_type' => $schema['uid'],
			'lang' => 'en',
			'name' => $name,
			'description' => 'Auto-generated template for schema ' . $schema['uid'],
			'template' => json_encode($template_payload),
			'template_type' => 'generated',
			'is_private' => 0,
			'is_published' => 1,
			'is_deleted' => 0,
			'owner_id' => null
		);

		$existing = $this->get_custom_template_by_uid($template_uid);

		if ($existing){
			$this->update($template_uid, $data);
		}else{
			$this->insert($data);
		}

		$this->set_default_template($schema['uid'], $template_uid);

		return $template_uid;
	}


	function get_custom_template_by_uid($uid)
	{
		return $this->select_single($uid);
	}

	function get_template_by_uid($uid)
	{
		//check core
		$template=$this->get_core_template_by_uid($uid);
		if ($template){
			$template['template']=$this->get_core_template_json($template['uid']);
			$template['is_generated']=false;
			return $template;
		}

		//custom
		$template=$this->get_custom_template_by_uid($uid);
		if ($template){
			$template['template']=json_decode($template['template'],true);
		}
		return $template;
	}

	
	/**
	 * 
	 * Return the data type of a template by UID
	 * 
	 */
	function get_template_data_type($uid)
	{
		$template=$this->get_template_by_uid($uid);

		if ($template){
			return $template['data_type'];
		}

		return false;
	}


	function get_templates_by_type($type)
	{
		$types=$this->matching_data_types($type);

		if (empty($types)){
			return array();
		}

		$fields=array_diff($this->fields,["template"]);
		$fields[]="'custom' as template_type";
		$this->db->select($fields);
		$this->db->order_by('name','ASC');
		$this->db->order_by('changed','DESC');
		$this->db->where_in("data_type",$types);

		//exclude deleted
		$this->db->where("(`is_deleted` IS NULL OR `is_deleted` != 1)");
		$result= $this->db->get('editor_templates')->result_array();

		$result=$this->decorate_template_rows($result);
		$result=$this->decorate_template_rows($result);

		if (!empty($result)){
			usort($result,function($a,$b){
				$aFlag=!empty($a['is_generated']) ? 1 : 0;
				$bFlag=!empty($b['is_generated']) ? 1 : 0;

				if ($aFlag !== $bFlag){
					return $aFlag ? -1 : 1;
				}

				$aName=isset($a['name']) ? strtolower($a['name']) : '';
				$bName=isset($b['name']) ? strtolower($b['name']) : '';
				return strcmp($aName,$bName);
			});
		}

		$core=$this->get_core_template_by_data_type($type);

		array_splice($result,0,0,$core);
		return $result;
	}

	function get_core_template_by_data_type($data_type)
	{
		$data_type=$this->canonical_data_type($data_type);
		$core_=array();
		foreach($this->core_templates as $template){
			if ($template['data_type']==$data_type){
				$template['is_generated']=false;
				$core_[]=$template;
			}
		}
		
		return $core_;
	}

	function get_core_template_json($uid)
	{
		foreach($this->core_templates as $template){
			if ($template['uid']==$uid){				
				$template_path=$this->resolve_core_template_path($template["template"]);
				if (!file_exists($template_path)){
					throw new Exception("Template not found:",$template['template']);
				}

				try{
					$template_content=file_get_contents($template_path);
				} catch (Exception $e) {
					throw new Exception("Failed to read template file: ".$template_path. " - ".$e->getMessage());
				}

				return json_decode($template_content,true);
			}
		}
		throw new Exception("Core template not found: " . $uid);
	}

    /**
	*
	* Return all templates
	*
	**/
	function select_all()
	{
		$fields=array_diff($this->fields,["template"]);
		
		//add prefix to fields
		$fields=array_map(function($field){
			return 'editor_templates.'.$field;
		},$fields);

		$this->db->select($fields);

		//get user info
		$this->db->join('users','users.id=editor_templates.owner_id','left');
		$this->db->select('users.username as owner_username, users.email as owner_email');

		//get changed by
		$this->db->join('users as changed_by','changed_by.id=editor_templates.changed_by','left');
		$this->db->select('changed_by.username as changed_by_username, changed_by.email as changed_by_email');

		//get created by
		$this->db->join('users as created_by','created_by.id=editor_templates.created_by','left');
		$this->db->select('created_by.username as created_by_username, created_by.email as created_by_email');

		$this->db->order_by('editor_templates.changed','DESC');
		$this->db->order_by('editor_templates.name','ASC');
		$this->db->where('editor_templates.is_deleted is NULL or editor_templates.is_deleted =0',null, false);

		$result= $this->db->get('editor_templates')->result_array();
		$result=$this->decorate_template_rows($result);
		$result=$this->add_user_names($result, array('owner_id'=>'owner_name', 'changed_by'=>'changed_by_name'));
		$default_templates=$this->get_all_default_templates();

		$defaults=array();
		foreach($default_templates as $row)
		{
			$defaults[$row['data_type']]=$row['template_uid'];
		}

		foreach($result as $idx=>$row)
		{
			if (isset($defaults[$row['data_type']]) && $defaults[$row['data_type']] == $row['uid']){				
				$result[$idx]["default"]=true;
			}else
			{
				$result[$idx]["default"]=false;
			}
		}

		$core_templates=$this->core_templates;
		$usage=$this->get_project_counts();

		foreach($result as $idx=>$row)
		{
			$result[$idx]=$this->add_usage($row, $usage);
		}

		foreach($core_templates as $idx=>$row)
		{
			$core_templates[$idx]=$this->add_usage($row, $usage);
			if (isset($defaults[$row['data_type']]) && $defaults[$row['data_type']] == $row['uid']){				
				$core_templates[$idx]["default"]=true;
			}else
			{
				$core_templates[$idx]["default"]=false;
			}

			$core_templates[$idx]['is_generated']=false;
		}	

		return [
			'core'=>$core_templates,
			'custom'=>$result
		];
	}

	/**
	 * Return soft-deleted custom templates.
	 */
	function select_deleted()
	{
		$fields=array_diff($this->fields,["template"]);

		$fields=array_map(function($field){
			return 'editor_templates.'.$field;
		},$fields);

		$this->db->select($fields);
		$this->db->join('users','users.id=editor_templates.owner_id','left');
		$this->db->select('users.username as owner_username, users.email as owner_email');
		$this->db->join('users as deleted_by_user','deleted_by_user.id=editor_templates.deleted_by','left');
		$this->db->select('deleted_by_user.username as deleted_by_username, deleted_by_user.email as deleted_by_email');
		$this->db->order_by('editor_templates.deleted_at','DESC');
		$this->db->order_by('editor_templates.name','ASC');
		$this->db->where('editor_templates.is_deleted', 1);

		$result=$this->db->get('editor_templates')->result_array();
		$result=$this->decorate_template_rows($result);
		$result=$this->add_user_names($result, array('owner_id'=>'owner_name', 'deleted_by'=>'deleted_by_name'));
		$usage=$this->get_project_counts();
		foreach($result as $idx=>$row){
			$result[$idx]=$this->add_usage($row, $usage);
		}

		return array(
			'core' => array(),
			'custom' => $result,
		);
	}

    function select_single($uid)
	{
		$this->db->select('*');
		$this->db->where('uid',$uid);
		$row=$this->db->get('editor_templates')->row_array();
		return $this->decorate_template_row($row);
	}

	function get_id_by_uid($uid)
	{
		$this->db->select('id');
		$this->db->where('uid',$uid);
		$result=$this->db->get('editor_templates')->row_array();

		if (isset($result['id'])){
			return $result['id'];
		}
		return false;
	}

	function check_uid_exists($uid)
	{
		if ($this->check_core_uid_exists($uid)){
			return true;
		}

		$this->db->select('uid,is_deleted');
		$this->db->where('uid',$uid);
		$result=$this->db->get('editor_templates')->row_array();

		return isset($result['uid']);
	}

	function check_uid_exists_active($uid)
	{
		if ($this->check_core_uid_exists($uid)){
			return true;
		}

		$this->db->select('uid');
		$this->db->where('uid',$uid);
		$this->db->where($this->active_template_filter_sql(), null, false);
		$result=$this->db->get('editor_templates')->row_array();

		return isset($result['uid']);
	}

	function get_soft_deleted_template_by_uid($uid)
	{
		$this->db->select('*');
		$this->db->where('uid',$uid);
		$this->db->where('is_deleted',1);
		$row=$this->db->get('editor_templates')->row_array();

		return $this->decorate_template_row($row);
	}

	function get_uid_conflict_status($uid)
	{
		if ($this->check_core_uid_exists($uid)){
			return array(
				'exists' => true,
				'status' => 'active',
			);
		}

		$this->db->select('uid,is_deleted');
		$this->db->where('uid',$uid);
		$result=$this->db->get('editor_templates')->row_array();

		if (!isset($result['uid'])){
			return array(
				'exists' => false,
				'status' => null,
			);
		}

		if ((int)$result['is_deleted'] === 1){
			return array(
				'exists' => true,
				'status' => 'deleted',
			);
		}

		return array(
			'exists' => true,
			'status' => 'active',
		);
	}

	function check_core_uid_exists($uid)
	{
		foreach($this->core_templates as $template){
			if ($template['uid']==$uid){
				return true;
			}
		}
		return false;
	}


    function delete($uid, $user_id=null)
	{
		return $this->soft_delete($uid, $user_id);
	}

	function purge($uid, $user_id=null)
	{
		$template=$this->select_single($uid);

		if (!$template){
			throw new Exception("Template not found: " .$uid);
		}

		if (in_array($template['template_type'], array('generated','core'), true)){
			throw new Exception("Template is read-only and cannot be deleted.");
		}

		if (!$this->is_soft_deleted_row($template)){
			throw new Exception("Template must be soft-deleted before it can be permanently deleted.");
		}

		$count=$this->get_project_count($uid);

		if ($count>0){
			throw new Exception("Template is in use by ".$count. " projects");
		}

		return $this->purge_template_row($template, $user_id);
	}

	function restore($uid, $user_id=null)
	{
		$template=$this->select_single($uid);

		if (!$template){
			throw new Exception("Template not found: " .$uid);
		}

		if (in_array($template['template_type'], array('generated','core'), true)){
			throw new Exception("Template is read-only and cannot be restored.");
		}

		if (!$this->is_soft_deleted_row($template)){
			throw new Exception("Template is not deleted.");
		}

		if ($this->check_uid_exists_active($uid)){
			throw new Exception("An active template with this UID already exists.");
		}

		$update=array(
			'is_deleted' => 0,
			'deleted_at' => null,
			'deleted_by' => null,
			'changed' => date("U"),
			'changed_by' => $user_id,
		);

		$this->db->where('uid', $uid);
		$result=$this->db->update('editor_templates', $update);

		if ($result === false){
			throw new Exception("Restore failed");
		}

		$this->log_template_audit_event($template, 'restore', $user_id);

		return $result;
	}

	/**
	 * 
	 * 
	 * Flag template as deleted
	 * 
	 * 
	 * 
	 */
	function soft_delete($uid, $user_id=null)
	{
		$template=$this->select_single($uid);
		
		if (!$template){
			throw new Exception("Template not found: " .$uid);
		}

		if (in_array($template['template_type'], array('generated','core'), true)){
			throw new Exception("Template is read-only and cannot be deleted.");
		}

		if ($this->is_soft_deleted_row($template)){
			throw new Exception("Template is already deleted.");
		}

		$count=$this->get_project_count($uid);

		if ($count>0){
			throw new Exception("Template is in use by ".$count. " projects");
		}

		$update=array(
			'deleted_at' => date("U"),
			'deleted_by' => $user_id,
			'is_deleted' => 1,
			'changed' => date("U"),
			'changed_by' => $user_id,
		);

		$this->db->where('uid', $uid);
		$result=$this->db->update('editor_templates', $update);

		if ($result === false){
			throw new Exception("Delete failed");
		}

		$this->clear_default_template_by_uid($uid);
		$this->log_template_audit_event($template, 'soft_delete', $user_id);

		return $result;
	}

    /**
	*
	*	uid
	* 	options	array
	**/
	function update($uid,$options)
	{
		$template=$this->select_single($uid);

		if (!$template){
			throw new Exception("Template not found: " .$uid);
		}

		if ($this->is_soft_deleted_row($template)){
			throw new Exception("Template is deleted. Restore it before editing.");
		}

		$valid_fields = array_diff(
			$this->fields,
			array(
				'id',
				'uid',
				'template_type',
				'owner_id',
				'created',
				'created_by',
				'deleted_at',
				'deleted_by',
				'is_deleted',
			)
		);

		$options['changed']=date("U");	
		
		if (!isset($options['changed'])){
			$options["changed"]=date("U");
		}
		
		$update_arr=array();

		foreach($options as $key=>$value){
			if (in_array($key,$valid_fields)){
				$update_arr[$key]=$value;
			}
		}

		if (isset($update_arr['template_type'])){
			unset($update_arr['template_type']);
		}

		if (isset($update_arr['template'])){
			$this->assert_template_vocabulary_valid($update_arr['template']);
			// Only encode if it's not already a JSON string
			if (!is_string($update_arr['template'])){
				$update_arr['template']= json_encode($update_arr['template']);
			}
		}

		if (isset($update_arr['data_type'])){
			$update_arr['data_type']=$this->canonical_data_type($update_arr['data_type']);
		}
		
		$this->db->where('uid', $uid);
		$result=$this->db->update('editor_templates', $update_arr);

		if ($result==false){
			throw new Exception("Update failed");
		}

		//generate diff for template JSON only
		$compare_fields=array('template');
		$template_id=$template['id'];
		$changed_by=isset($options['changed_by']) ? $options['changed_by'] : null;

		$before_payload=array(
			'template'=>json_decode($template['template'],true)
		);

		$after_options=array_intersect_key($options,array_flip($compare_fields));
		$after_template=isset($after_options['template']) ? $after_options['template'] : null;
		if (is_string($after_template)){
			$after_template=json_decode($after_template,true);
		}
		if ($after_template===null){
			$after_template=$before_payload['template'];
		}

		$this->ci->metadata_change_log->record_template_change(
			$template_id,
			$before_payload,
			array('template'=>$after_template),
			'update',
			$changed_by
		);

		if (isset($update_arr['template'])) {
			$this->sync_template_codelist_refs($template_id, $after_template);
		}

		return $result;
	}

	function create_template($options)
	{
		$on_uid_conflict = isset($options['on_uid_conflict']) ? $options['on_uid_conflict'] : 'fail';
		unset($options['on_uid_conflict']);

		if (!in_array($on_uid_conflict, array('fail', 'assign_new_uid'), true)) {
			throw new Exception("Invalid on_uid_conflict value. Allowed: fail, assign_new_uid");
		}

		$template_options=array();

		$remove_fields=array(
			"id",
			"owner_id",
			"is_private",
			"is_published",
			"is_deleted",
			"deleted_by",
			"deleted_at"
		);

		if (isset($options['result']['template'])){
			$options=$options['result'];
		}

		foreach($options as $key=>$value){
			if (in_array($key,$this->fields) && !in_array($key,$remove_fields)){
				$template_options[$key]=$value;
			}
		}

		if (!isset($template_options['owner_id'])){
			$template_options['owner_id']=$template_options['created_by'];
		}

		if (!isset($template_options['data_type'])){
			throw new Exception("Template::Data type is not set");
		}

		if (empty($template_options['template_type'])){
			$template_options['template_type']='custom';
		}

		$template_options['data_type']=$this->canonical_data_type($template_options['data_type']);

		$uid_reassigned = false;
		$original_uid = null;

		if (!isset($template_options['uid']) || $template_options['uid'] === '') {
			$template_options["uid"]=$this->generate_template_uid($template_options['data_type']);
		}
		else {
			$requested_uid = $template_options['uid'];
			$conflict = $this->get_uid_conflict_status($requested_uid);

			if ($on_uid_conflict === 'assign_new_uid') {
				if (!$conflict['exists']) {
					throw new Exception("assign_new_uid is only allowed when the template UID already exists.");
				}
				$original_uid = $requested_uid;
				$template_options['uid'] = $this->generate_template_uid($template_options['data_type']);
				$uid_reassigned = true;
			}
			else if ($conflict['exists']) {
				if ($conflict['status'] === 'deleted') {
					$deleted_template = $this->get_soft_deleted_template_by_uid($requested_uid);
					require_once APPPATH.'libraries/Template_uid_conflict_exception.php';
					throw new Template_uid_conflict_exception($requested_uid, is_array($deleted_template) ? $deleted_template : array());
				}

				require_once APPPATH.'libraries/Template_uid_active_conflict_exception.php';
				throw new Template_uid_active_conflict_exception($requested_uid);
			}
		}

		if (isset($template_options['template'])){
			$template_options['template']=json_encode($template_options['template']);
		}

		if (!isset($template_options['created'])){
			$template_options["created"]=date("U");
		}

		if (!isset($template_options['changed'])){
			$template_options["changed"]=date("U");
		}

		$insert_id = $this->insert($template_options);

		return array(
			'id' => $insert_id,
			'uid' => $template_options['uid'],
			'uid_reassigned' => $uid_reassigned,
			'original_uid' => $original_uid,
		);
	}
	
	
	/**
	* 
	*	Create new template
	*
	**/
	function insert($options)
	{
		//allowed fields
		$valid_fields=$this->fields;

		$options['created']=date("U");
		$options['changed']=date("U");

		$data=array();
		foreach($options as $key=>$value){
			if (in_array($key,$valid_fields)){
				$data[$key]=$value;
			}
		}

		if (isset($data['data_type'])){
			$data['data_type']=$this->canonical_data_type($data['data_type']);
		}

		if (isset($data['template'])) {
			$this->assert_template_vocabulary_valid($data['template']);
		}

		$this->db->insert('editor_templates', $data);
		$insert_id = (int) $this->db->insert_id();

		if ($insert_id > 0 && isset($data['template'])) {
			$this->sync_template_codelist_refs($insert_id, $data['template']);
		}

		return $insert_id;
	}


	function duplicate_template($uid, $user_id=null)
	{
		//check core template for uid
		$template=$this->get_core_template_by_uid($uid);
		$template_json='';

		if(!$template){
			$template=$this->get_custom_template_by_uid($uid);
			if($template){
				$template['template']=json_decode($template['template'],true);
			}
		}else{
			$template['template']=$this->get_core_template_json($template['uid']);
		}

		if(!$template){
			throw new Exception("Template ".$uid. " not found");
		}

		//create template
		$data_type=$this->canonical_data_type($template['data_type']);
		$template_options=array(
			"uid"=>$this->generate_template_uid($data_type),
			"data_type"=>$data_type,
			"lang"=>'en', 
			"name"=>$template['name']. ' - copy', 
			"template"=>json_encode($template['template']),
			"created"=>date("U"), 
			"changed"=>date("U"),
			"created_by"=>$user_id,
			"changed_by"=>$user_id,
			"owner_id"=>$user_id,
			"template_type"=>'custom'
		);
		
		return array(
			'id'=>$this->insert($template_options),
			'uid'=>$template_options['uid']
		);
	}

	function get_template_parts_by_uid($uid)
	{
		$template=$this->get_template_by_uid($uid);

		if($template)
		{
			$output=[];
			$this->get_template_part($template,null,$output);
			return $output;
		}
	}

	function get_template_part($items, $parent = null, &$output)
	{
		foreach ($items as $item) {
			if (isset($item['items'])) {
				$parent_ = isset($item['key']) ? $item['key'] : null;
				$this->get_template_part($item['items'], $parent_, $output);
			}
			if (isset($item['key'])) {
				$item["parent"] = $parent;
				$output[$item['key']] = $item;
			}
		}
	}


	function get_all_default_templates()
	{
		$this->db->select("*");
		return $this->db->get("editor_templates_default")->result_array();
	}

	function get_default_template($type)
	{
		$type=$this->canonical_data_type($type);
		$this->db->select("*");
		$this->db->where("data_type",$type);
		return $this->db->get("editor_templates_default")->row_array();
	}

	function set_default_template($type,$template_uid)
	{
		$type=$this->canonical_data_type($type);
		$template=$this->select_single($template_uid);

		if ($template && $this->is_soft_deleted_row($template)){
			throw new Exception("Cannot set a deleted template as default.");
		}

		$this->remove_default_template($type);

		$options=array(
			'template_uid'=>$template_uid,
			'data_type'=>$type
		);

		return $this->db->insert("editor_templates_default",$options);
	}

	function remove_default_template($type)
	{
		$type=$this->canonical_data_type($type);
		$this->db->where("data_type",$type);
		return $this->db->delete("editor_templates_default");
	}

	/**
	 * Permanently remove all DB templates for a schema data type (including generated).
	 * Used when deleting a custom schema definition.
	 *
	 * @param string $type Schema UID / data_type
	 * @param int|null $user_id
	 * @return int Number of templates removed
	 */
	public function delete_all_for_data_type($type, $user_id = null)
	{
		$types = $this->matching_data_types($type);
		$removed = 0;

		if (!empty($types)) {
			$this->db->select('*');
			$this->db->where_in('data_type', $types);
			$rows = $this->db->get('editor_templates')->result_array();

			foreach ($rows as $row) {
				$template = $this->decorate_template_row($row);
				if (empty($template['id'])) {
					continue;
				}
				$this->purge_template_row($template, $user_id);
				$removed++;
			}
		}

		$this->remove_default_template($type);

		return $removed;
	}

	function clear_default_template_by_uid($template_uid)
	{
		$this->db->where('template_uid', $template_uid);
		return $this->db->delete('editor_templates_default');
	}


	function resolve_template_for_project($project)
	{
		if (!is_array($project) || empty($project['type'])){
			throw new Exception("Project type is required to resolve template.");
		}

		$template = null;

		if (isset($project['template_uid']) && $project['template_uid'] !== ''){
			$template = $this->get_template_by_uid($project['template_uid']);
			if ($template && isset($template['is_deleted']) && $template['is_deleted'] == 1){
				$template = null;
			}
		}

		if (!$template){
			$default_template = $this->get_default_template($project['type']);
			if (!empty($default_template['template_uid'])){
				$template = $this->get_template_by_uid($default_template['template_uid']);
				if ($template && isset($template['is_deleted']) && $template['is_deleted'] == 1){
					$template = null;
				}
			}
		}

		if (!$template){
			$core_templates = $this->get_core_templates_by_type($project['type']);
			if (empty($core_templates)){
				throw new Exception("Template not found for type: " . $project['type']);
			}
			$template = $this->get_template_by_uid($core_templates[0]['uid']);
		}

		if (!$template || !isset($template['template'])){
			throw new Exception("Template structure invalid for project type: " . $project['type']);
		}

		return $template;
	}

	function get_project_template($sid)
	{
		$this->db->select("template_uid, type");
		$this->db->where("id",$sid);
		$result=$this->db->get("editor_projects")->row_array();

		if (!$result){
			throw new Exception("Project not found: " . $sid);
		}

		return $this->resolve_template_for_project($result);
	}


	function set_template_owner($uid,$user_id)
	{
		$this->db->where('uid',$uid);
		$this->db->update('editor_templates',array('owner_id'=>$user_id));
	}


	function share_template($options, $user_id=null)
	{
		if (!is_array($options)){
			throw new Exception("Invalid options. Must be an array");
		}

		foreach($options as $key=>$value)
		{
			if (!isset($value['template_uid'])){
				throw new Exception("Missing parameter: Template UID");
			}

			if (!isset($value['user_id'])){
				throw new Exception("Missing parameter: User ID");
			}

			if (!isset($value['permissions'])){
				$value['permissions']='view';
			}else{
				if (!array_key_exists($value['permissions'],$this->permissions)){
					throw new Exception("Invalid permission: ".$value['permissions']);
				}
			}

			//validate template_uid
			$template_id=$this->get_id_by_uid($value['template_uid']);

			if (!$template_id){
				throw new Exception("Template not found: " .$value['template_uid']);
			}

			//validate user_id
			if ($this->ion_auth_model->is_user_id_valid($value['user_id'])==false){
				throw new Exception("User not found: ".$value['user_id']);
			}

			$this->Template_acl_model->add_user($template_id,$value['user_id'],$value['permissions']);
		}		
	}


	/**
	 * 
	 * Get a list of users that have access to a template
	 * 
	 */
	function template_users($uid)
	{
		$template_id=$this->get_id_by_uid($uid);

		if (!$template_id){
			throw new Exception("Template not found: " .$uid);
		}

		$this->ci->load->model('Editor_owners_model');
		return $this->ci->Editor_owners_model->add_names_to_users($this->Template_acl_model->list_users($template_id));
	}


	function unshare_template($template_uid, $user_id)
	{
		$template_id=$this->get_id_by_uid($template_uid);

		if (!$template_id){
			throw new Exception("Template not found: " .$template_uid);
		}

		return $this->Template_acl_model->remove_user($template_id,$user_id);
	}


	
	/**
	 * Number of projects and of saved project versions using each template, in one query.
	 * Returns template_uid => ['projects' => n, 'versions' => n]
	 */
	/**
	 * Usage, owner name and default flag of one template, for the template editor's menu
	 */
	function get_editor_info($template)
	{
		$uid=$template['uid'];
		$info=array('project_count'=>0, 'version_count'=>0, 'owner_name'=>null, 'changed_by_name'=>null, 'default'=>false);

		$this->db->select('(version_number IS NULL) as is_project, count(*) as total', false);
		$this->db->where('template_uid', $uid);
		$this->db->group_by('is_project');
		foreach($this->db->get('editor_projects')->result_array() as $row){
			$info[(int)$row['is_project'] ? 'project_count' : 'version_count']=(int)$row['total'];
		}

		$people=array(
			'owner_id'=>isset($template['owner_id']) ? $template['owner_id'] : null,
			'changed_by'=>isset($template['changed_by']) ? $template['changed_by'] : null
		);
		$named=$this->add_user_names(array($people), array('owner_id'=>'owner_name', 'changed_by'=>'changed_by_name'));
		$info['owner_name']=$named[0]['owner_name'];
		$info['changed_by_name']=$named[0]['changed_by_name'];

		if (!empty($template['data_type'])){
			$default=$this->get_default_template($template['data_type']);
			$info['default']=!empty($default['template_uid']) && $default['template_uid']===$uid;
		}

		return $info;
	}

	function get_project_counts()
	{
		$this->db->select('template_uid, (version_number IS NULL) as is_project, count(*) as total', false);
		$this->db->where('template_uid IS NOT NULL', null, false);
		$this->db->group_by(array('template_uid', 'is_project'));
		$rows=$this->db->get('editor_projects')->result_array();

		$output=array();
		foreach($rows as $row){
			$uid=$row['template_uid'];
			if (!isset($output[$uid])){
				$output[$uid]=array('projects'=>0, 'versions'=>0);
			}
			$output[$uid][(int)$row['is_project'] ? 'projects' : 'versions']=(int)$row['total'];
		}
		return $output;
	}

	private function add_usage($row, $usage)
	{
		$counts=isset($usage[$row['uid']]) ? $usage[$row['uid']] : array('projects'=>0, 'versions'=>0);
		$row['project_count']=$counts['projects'];
		$row['version_count']=$counts['versions'];
		return $row;
	}

	/**
	 * 
	 * 
	 * Get a count of projects using a template
	 * 
	 * 
	 */
	function get_project_count($template_uid)
	{
		$this->db->select("count(id) as count");
		$this->db->where("template_uid",$template_uid);
		$result=$this->db->get("editor_projects")->row_array();

		if (isset($result['count'])){
			return $result['count'];
		}
		return 0;
	}


	/**
	 * 
	 * Return patch for metadata diff
	 * 
	 */
	/**
	 * @deprecated Use Metadata_change_log::build_change_record_safe() instead.
	 */
	function get_metadata_diff($metadata_original, $metadata_updated, $ignore_errors=false)
	{
		$record = Metadata_change_log::build_change_record_safe(
			$metadata_original,
			$metadata_updated,
			Metadata_change_log::SCOPE_TEMPLATE
		);

		if ($record === null) {
			return false;
		}

		if ($ignore_errors && isset($record['status']) && $record['status'] === 'diff_failed') {
			return false;
		}

		return $record;
	}


	/**
	 * 
	 * 
	 * Get template revision history
	 */
	function get_template_revision_history($template_uid, $offset=0, $limit=15)
	{
		$template_id=$this->get_id_by_uid($template_uid);

		if (!$template_id){
			throw new Exception("Template not found: " .$template_uid);
		}

		$output=array();
		$output['total']=$this->get_template_revision_history_count($template_uid);
		$output['limit']=$limit;
		$output['offset']=$offset;

		$this->db->select('edit_history.*,users.username');
		$this->db->join('users','users.id=edit_history.user_id','left');
		$this->db->where('obj_type','template');
		$this->db->where('obj_id',$template_id);		
		$this->db->limit($limit,$offset);		

		$this->db->order_by('created','desc');
		$result = $this->db->get("edit_history")->result_array();		

		foreach($result as $idx=>$row)
		{
			$result[$idx]['metadata']=json_decode($row['metadata'],true);
		}

		$result=$this->add_user_names($result, array('user_id'=>'user_name'));

		$output['found']=count($result);
		$output['history']=$result;
		return $output;
	}

	/**
	 * 
	 * 
	 * Get template revision history count
	 * 
	 */
	function get_template_revision_history_count($template_uid)
	{
		$template_id=$this->get_id_by_uid($template_uid);

		if (!$template_id){
			throw new Exception("Template not found: " .$template_uid);
		}

		$this->db->select('count(id) as count');
		$this->db->where('obj_type','template');
		$this->db->where('obj_id',$template_id);		
		$result = $this->db->get("edit_history")->row_array();		

		if (isset($result['count'])){
			return $result['count'];
		}
		return 0;
	}



	function replace_uid($old_uid, $new_uid)
	{
		//check if old uid exists
		if (!$this->check_uid_exists($old_uid)){
			throw new Exception("Old UID not found: " .$old_uid);
		}

		//validate new uid
		$this->validate_uid_format($new_uid);

		//check if new uid exists
		if ($this->check_uid_exists_active($new_uid)){
			throw new Exception("New UID already exists: " .$new_uid);
		}

		//the uid column is unique, deleted templates included
		if ($this->check_uid_exists($new_uid)){
			throw new Exception("New UID is used by a deleted template: " .$new_uid. ". Delete that template permanently first, or choose another UID.");
		}

		//projects (and their saved versions) and the project type defaults refer to the template by its UID
		$this->db->trans_start();

		$this->db->where('uid',$old_uid);
		$this->db->update('editor_templates',array('uid'=>$new_uid));

		$this->db->where('template_uid',$old_uid);
		$this->db->update('editor_projects',array('template_uid'=>$new_uid));

		$this->db->where('template_uid',$old_uid);
		$this->db->update('editor_templates_default',array('template_uid'=>$new_uid));

		$this->db->trans_complete();

		if ($this->db->trans_status()===false){
			throw new Exception("Failed to change the template UID");
		}

		return true;
	}


	/**
	 * 
	 * 
	 * Validate uid format
	 * 
	 *  - alphanumeric
	 *  - between 3 and 32 characters
	 *  - can contain dashes
	 * 
	 */
	function validate_uid_format($uid)
	{
		if (!preg_match('/^[a-zA-Z0-9-]{3,32}$/', $uid)){
			throw new Exception("Invalid UID format. Must be alphanumeric and between 3 and 32 characters");
		}
	}

	/**
	 * Generate a unique, URL-safe lowercase template UID (e.g. tpl-7k3m9x2p, adm-7k3m9x2p).
	 * Uses Crockford base32 (32 chars, no i/l/o/u) and checks existing active/deleted/core UIDs.
	 *
	 * @param string|null $data_type
	 * @param int $length Random suffix length (default 8 = 40 bits)
	 * @return string
	 */
	function generate_template_uid($data_type = null, $length = 8)
	{
		$canonical = $data_type !== null ? $this->canonical_data_type($data_type) : '';
		$prefix = ($canonical === 'admin_meta') ? 'adm' : 'tpl';
		$alphabet = '0123456789abcdefghjkmnpqrstvwxyz';

		for ($attempt = 0; $attempt < 10; $attempt++) {
			$bytes = random_bytes($length);
			$suffix = '';
			for ($i = 0; $i < $length; $i++) {
				$suffix .= $alphabet[ord($bytes[$i]) & 31];
			}
			$uid = $prefix . '-' . $suffix;
			if (!$this->check_uid_exists($uid)) {
				return $uid;
			}
		}

		throw new Exception("Unable to generate a unique template UID");
	}



	/**
	 * 
	 * 
	 * Get admin metadata templates [custom only]
	 * 
	 * 
	 */
	function get_admin_metadata_templates($template_uid=null)
	{
		$fields=array_diff($this->fields,["template"]);
		$this->db->select($fields);
		$this->db->order_by('name','ASC');
		$this->db->order_by('changed','DESC');
		$this->db->where("data_type","admin_meta");

		if ($template_uid){
			$this->db->where("uid",$template_uid);
		}

		$result= $this->db->get('editor_templates')->result_array();
		return $result;
	}

	function get_admin_metadata_template($uid)
	{
		$template=$this->get_admin_metadata_templates($uid);

		if (!$template){
			throw new Exception("Template not found: " .$uid);
		}

		return $this->get_template_by_uid($uid);
	}

	/**
	 * 
	 * 
	 * Get translation keys for a template
	 * 
	 * Returns a flat array of all key, prop_key and title from all items for a template
	 * 
	 * @param string $uid Template UID
	 * @param string $format Format: 'compact' for key:value pairs, 'full' for detailed array (default)
	 * 
	 */
	function get_template_translation_keys($uid, $format='full')
	{
		$template=$this->get_template_by_uid($uid);

		if(!$template){
			return false;
		}

		$translation_keys=array();
		$this->extract_translation_keys($template['template']['items'], $translation_keys);
		
		if($format === 'compact'){
			return $this->format_translation_keys_compact($translation_keys);
		}
		
		return $translation_keys;
	}

	/**
	 * 
	 * 
	 * Recursively extract translation keys from template items
	 * 
	 */
	private function extract_translation_keys($items, &$translation_keys)
	{
		if (!is_array($items)){
			return;
		}

		foreach ($items as $item) {
			// Extract key and title from main item
			if (isset($item['key']) && isset($item['title'])) {
				$translation_keys[] = array(
					'key' => $item['key'],
					'title' => $item['title'],
					'prop_key' => null
				);
			}

			// Extract keys from props array
			if (isset($item['props']) && is_array($item['props'])) {
				foreach ($item['props'] as $prop) {
					if (isset($prop['key']) && isset($prop['title'])) {
						$translation_keys[] = array(
							'key' => $prop['key'],
							'title' => $prop['title'],
							'prop_key' => isset($prop['prop_key']) ? $prop['prop_key'] : null
						);
					}
				}
			}

			// Recursively process nested items
			if (isset($item['items']) && is_array($item['items'])) {
				$this->extract_translation_keys($item['items'], $translation_keys);
			}
		}
	}

	/**
	 * 
	 * 
	 * Format translation keys into compact key:value format
	 * 
	 * Uses prop_key if available, otherwise uses key
	 * 
	 */
	private function format_translation_keys_compact($translation_keys)
	{
		$compact_translations = array();
		
		foreach ($translation_keys as $translation_key) {
			// Use prop_key if set, otherwise use key
			$key = !empty($translation_key['prop_key']) ? $translation_key['prop_key'] : $translation_key['key'];
			$compact_translations[$key] = $translation_key['title'];
		}
		
		return $compact_translations;
	}

	private function purge_template_row($template, $user_id=null)
	{
		$template_id=(int)$template['id'];
		$uid=$template['uid'];

		$this->delete_template_related_data($template_id, $uid);

		$this->db->where('uid', $uid);
		$result=$this->db->delete('editor_templates');

		if ($result === false){
			throw new Exception("Permanent delete failed");
		}

		$this->log_template_audit_event($template, 'purge', $user_id);

		return $result;
	}

	private function delete_template_related_data($template_id, $template_uid)
	{
		$this->db->where('template_id', $template_id);
		$this->db->delete('editor_template_acl');

		$this->db->where('template_id', $template_id);
		$this->db->delete('admin_metadata_acl');

		$this->db->where('template_id', $template_id);
		$this->db->delete('admin_metadata');

		$this->db->where('obj_type', 'template');
		$this->db->where('obj_id', $template_id);
		$this->db->delete('edit_history');

		$this->clear_default_template_by_uid($template_uid);
	}

	/**
	 * Validate global vocabulary settings before persisting template JSON.
	 *
	 * @param array|string|null $template_payload
	 * @throws Exception
	 */
	private function assert_template_vocabulary_valid($template_payload)
	{
		if ($template_payload === null || $template_payload === '') {
			return;
		}
		require_once APPPATH . 'libraries/Editor_template_vocabulary_validate.php';
		Editor_template_vocabulary_validate::assert_valid_template_or_throw($template_payload);
	}

	/**
	 * Rebuild editor_templates_codelists from template JSON (global vocabulary fields).
	 *
	 * @param int         $template_id
	 * @param array|string|null $template_payload
	 */
	private function sync_template_codelist_refs($template_id, $template_payload)
	{
		$template_id = (int) $template_id;
		if ($template_id <= 0) {
			return;
		}

		if (!$this->ci->Editor_templates_codelists_model->table_exists()) {
			return;
		}

		require_once APPPATH . 'libraries/Editor_template_codelist_util.php';
		$refs = Editor_template_codelist_util::collect_global_codelist_refs($template_payload);

		try {
			$this->ci->Editor_templates_codelists_model->replace_for_template($template_id, $refs);
		} catch (Exception $e) {
			log_message('error', 'sync_template_codelist_refs failed for template_id '
				. $template_id . ': ' . $e->getMessage());
			throw $e;
		}
	}

	private function log_template_audit_event($template, $action, $user_id=null, array $extra=array())
	{
		if (!is_array($template) || empty($template['id'])){
			return;
		}

		$metadata=array_merge(array(
			'uid' => isset($template['uid']) ? $template['uid'] : null,
			'name' => isset($template['name']) ? $template['name'] : null,
			'data_type' => isset($template['data_type']) ? $template['data_type'] : null,
			'template_type' => isset($template['template_type']) ? $template['template_type'] : null,
			'deleted_at' => isset($template['deleted_at']) ? $template['deleted_at'] : null,
			'deleted_by' => isset($template['deleted_by']) ? $template['deleted_by'] : null,
		), $extra);

		$this->ci->audit_log->log_event(
			'template',
			(int)$template['id'],
			$action,
			$metadata,
			$user_id
		);
	}
    
}