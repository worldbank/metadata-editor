<?php
class Admin extends MY_Controller {

    public function __construct()
    {
        parent::__construct();
		$this->template->set_template('admin5'); 
		$this->lang->load("general");
		$this->lang->load("dashboard");
		$this->load->library("Editor_acl");
		//$this->output->enable_profiler(TRUE);
    }

	function index()
	{
		$this->editor_acl->has_access_or_die($resource_='dashboard',$privilege='view');
		$this->lang->load("site_menu");
		$data['title']=t('Dashboard');
		$data['translations']=$this->lang->language;
		echo $this->load->view('admin/dashboard/index', $data, true);
	}


	

}
/* End of file admin.php */
/* Location: ./controllers/admin/admin.php */
