<?php


/**
 * 
 * Editor project access and sharing
 * 
 * 
 */
class Editor_owners_model extends ci_model {
 
 
    private $permissions=array(
        'view'=>'View',
        'edit'=>'Edit',
        //'delete'=>'Delete',
        'admin'=>'Admin'
    );

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Editor_model');
    }

    /**
	*
	* Return all owners of a project
	*
	*
	**/
	function select_all($sid)
	{        
		$this->db->select('editor_project_owners.id,editor_project_owners.user_id,users.username,editor_project_owners.permissions');
        $this->db->join('users','users.id=editor_project_owners.user_id');
		$this->db->where('sid',$sid);
		$users=$this->db->get('editor_project_owners')->result_array();
		return $this->add_display_names($users);
	}

    /**
     * First and last names of many users, in one query.
     *
     * @param array $user_ids
     * @return array [ user_id => name ], without the users that have no name in their profile
     */
    function get_display_names($user_ids)
    {
        $user_ids=array_unique(array_filter(array_map('intval',(array)$user_ids)));
        if (empty($user_ids)){
            return array();
        }

        $this->db->select('user_id,first_name,last_name');
        $this->db->where_in('user_id',$user_ids);
        $rows=$this->db->get('meta')->result_array();

        $output=array();
        foreach($rows as $row){
            $name=trim($this->format_name_part($row['first_name']).' '.$this->format_name_part($row['last_name']));
            if ($name!==''){
                $output[(int)$row['user_id']]=$name;
            }
        }
        return $output;
    }

    /**
     * Add `display_name` to rows that have a `user_id`: first and last name, or the username.
     */
    function add_display_names($rows)
    {
        $names=$this->get_display_names(array_column($rows,'user_id'));
        foreach($rows as $idx=>$row){
            $user_id=(int)$row['user_id'];
            $rows[$idx]['display_name']=$this->display_name($names,$user_id,$row['username']);
        }
        return $rows;
    }

    /**
     * Name from get_display_names(), or the username.
     * Usernames are stored in lower case and are often a full name: "john doe" is shown as "John Doe".
     */
    function display_name($names,$user_id,$username)
    {
        if (isset($names[(int)$user_id])){
            return $names[(int)$user_id];
        }
        return strpos((string)$username,' ')!==false ? $this->format_name_part($username) : $username;
    }

    //"john" to "John". Names typed with any capital letter are kept as they are, e.g. McDonald
    private function format_name_part($name)
    {
        $name=trim((string)$name);
        return $name===mb_strtolower($name,'UTF-8') ? mb_convert_case($name,MB_CASE_TITLE,'UTF-8') : $name;
    }


    /**
     * Collaborators of many projects in one query, for the projects list.
     *
     * Returns only the first $max names per project (admins first, then editors)
     * and the total, so that the response stays small.
     *
     * @param array $sids Project IDs
     * @param int $max Names to return per project
     * @return array [ sid => ['total' => int, 'users' => [['user_id', 'username', 'permissions'], ...]] ]
     */
    function get_collaborators_by_projects($sids, $max=3)
    {
        $sids=array_filter(array_map('intval',(array)$sids));
        if (empty($sids)){
            return array();
        }

        $this->db->select('editor_project_owners.sid,editor_project_owners.user_id,users.username,editor_project_owners.permissions');
        $this->db->join('users','users.id=editor_project_owners.user_id');
        $this->db->where_in('editor_project_owners.sid',$sids);
        $rows=$this->db->get('editor_project_owners')->result_array();

        $rank=array('admin'=>0,'edit'=>1,'view'=>2);
        usort($rows, function($a,$b) use ($rank){
            $rank_a=isset($rank[$a['permissions']]) ? $rank[$a['permissions']] : 3;
            $rank_b=isset($rank[$b['permissions']]) ? $rank[$b['permissions']] : 3;
            return $rank_a!=$rank_b ? $rank_a-$rank_b : strcasecmp($a['username'],$b['username']);
        });

        $output=array();
        foreach($rows as $row){
            $sid=(int)$row['sid'];
            if (!isset($output[$sid])){
                $output[$sid]=array('total'=>0,'users'=>array());
            }
            $output[$sid]['total']++;
            if (count($output[$sid]['users'])<$max){
                $output[$sid]['users'][]=array(
                    'user_id'=>$row['user_id'],
                    'username'=>$row['username'],
                    'permissions'=>$row['permissions']
                );
            }
        }
        return $output;
    }


    /**
     * Directory listing for pickers. Email is omitted unless $include_email is true (admin tools).
     */
    function list_users($include_email = false)
    {
        $fields = 'users.id,username,meta.first_name,meta.last_name';
        if ($include_email) {
            $fields .= ',email';
        }
        $this->db->select($fields);
        $this->db->join('meta','users.id=meta.user_id');
        $this->db->where('users.active', 1);
		$this->db->order_by('username','ASC');
		return $this->add_names_to_users($this->db->get('users')->result_array());
    }

    /**
     * @param bool $include_email When false (default), email is not returned — used by share pickers.
     */
    function user_by_id($user_id, $include_email = false)
    {
        $fields = $include_email
            ? 'id,id as user_id,username,email'
            : 'id,id as user_id,username';
        $this->db->select($fields);
        $this->db->where("id",$user_id);
		$this->db->order_by('username','ASC');
		return $this->db->get('users')->row_array();
    }


    function get_project_owner($sid)
	{
		$this->db->select('created_by');
		$this->db->where('id',$sid);
		$owner= $this->db->get('editor_projects')->row_array();

        if ($owner){
            $user=$this->user_by_id($owner['created_by']);
            if ($user){
                $user=current($this->add_display_names(array($user)));
            }
            return $user;
        }

        return $owner;
	}


    /**
     * 
     * Remove project member
     * 
     */
    function delete($sid,$user_id)
	{
		$this->db->where('sid',$sid);
        $this->db->where('user_id',$user_id);
		$result=$this->db->delete('editor_project_owners');
        $this->set_project_is_shared($sid);
        return $result;
	}


    function add($sid,$users, $permissions=null)
    {
        $result=array();
        foreach($users as $user_id){
            $result[]=$this->add_single_user($sid,$user_id,$permissions);
        }
        return $result;
    }


    function add_single_user($sid,$user_id, $permissions=null)
    {
        //check if user is the owner
        $owner=$this->get_project_owner($sid);

        if ($owner['id']==$user_id){
            return false;
        }

        //check if user is already a member
        $is_member=$this->is_project_member($sid,$user_id);

        if ($is_member){
            $this->delete($sid,$user_id);
        }

        //whitelist permissions
        if (!array_key_exists($permissions,$this->permissions)){
            $permissions='view';
        }

        $data=array(
            'sid'=>$sid,
            'user_id'=>$user_id,
            'permissions'=>$permissions,
            'created'=>time()
        );

        $this->db->insert('editor_project_owners',$data);
        $id=$this->db->insert_id();
        $this->set_project_is_shared($sid);
        return $id;
    }

    function is_project_member($sid,$user_id)
    {
        $this->db->where('sid',$sid);
        $this->db->where('user_id',$user_id);
        $result=$this->db->get('editor_project_owners')->row_array();
        return $result;
    }

    function set_project_is_shared($sid)
    {
        $is_shared=$this->is_project_shared($sid);
        $is_shared=$is_shared>0 ? 1 : 0;

        $this->db->where('id',$sid);
        $this->db->update('editor_projects',array('is_shared'=>$is_shared));
    }

    function is_project_shared($sid)
    {
        $this->db->where('sid',$sid);
        return $this->db->count_all_results('editor_project_owners');
    }


    /**
     * Find users for collaborator pickers. Matches username, name, and email so typing
     * an address still works, but email is omitted from the payload unless $include_email.
     */
    function search_users($keywords, $include_email = false)
    {
        $keywords = trim((string) $keywords);
        if ($keywords === '' || strlen($keywords) < 2 || strlen($keywords) > 100) {
            return array();
        }

        $fields = 'users.id,username,meta.first_name,meta.last_name';
        if ($include_email) {
            $fields .= ',email';
        }
        $this->db->select($fields);
        $this->db->join('meta', 'users.id=meta.user_id');
        $this->db->where('users.active', 1);

        if (strpos($keywords, '@') !== false) {
            // Email-shaped query: exact match only (no prefix dump of the address book)
            $this->db->group_start();
            $this->db->where('email', $keywords);
            $this->db->or_where('username', $keywords);
            $this->db->group_end();
        } else {
            // CI escapes %/_ in like(); keep matching email so an address prefix still finds people
            $this->db->group_start();
            $this->db->like('username', $keywords, 'after');
            $this->db->or_like('email', $keywords, 'after');
            $this->db->or_like('meta.first_name', $keywords, 'after');
            $this->db->or_like('meta.last_name', $keywords, 'after');
            $this->db->or_like("concat(meta.first_name,' ',meta.last_name)", $keywords, 'after');
            $this->db->group_end();
        }

        $this->db->order_by('username', 'ASC');
        $this->db->limit(25);
        return $this->add_names_to_users($this->db->get('users')->result_array());
    }

    //add `display_name` to user rows that have `first_name` and `last_name`
    function add_names_to_users($users)
    {
        foreach($users as $idx=>$user){
            $name=trim($this->format_name_part($user['first_name']).' '.$this->format_name_part($user['last_name']));
            $user_id=isset($user['id']) ? $user['id'] : (isset($user['user_id']) ? $user['user_id'] : 0);
            $users[$idx]['display_name']=$name!=='' ? $name : $this->display_name(array(),$user_id,$user['username']);
        }
        return $users;
    }

}
