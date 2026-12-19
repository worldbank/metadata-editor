<!DOCTYPE html>
<html>

<head>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url()?>themes/nada52/fontawesome/css/all.css" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo base_url(); ?>themes/nada52/css/bootstrap.min.css">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">

  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>

  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-router.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vuex.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/session_channel.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-session-handler.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/global-login-plugin.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/lodash.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-deepset.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/ajv.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/deepdash.min.js"></script>
  <script src="<?php echo base_url(); ?>vue-app/assets/vue-json-pretty.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/vue-json-pretty.min.css" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
</head>


<body class="layout-top-nav">
    <?php
      $user=$this->session->userdata('username');
      $this->load->library('Editor_acl');
      $can_template_admin=false;
      $can_import_template=false;
      $can_duplicate_template=false;
      try{
        $can_template_admin=$this->editor_acl->has_access('template_manager','admin');
      }catch(Exception $e){
        $can_template_admin=false;
      }
      try{
        $can_import_template=$this->editor_acl->has_access('template_manager','edit');
      }catch(Exception $e){
        $can_import_template=false;
      }
      try{
        $can_duplicate_template=$this->editor_acl->has_access('template_manager','duplicate');
      }catch(Exception $e){
        $can_duplicate_template=false;
      }
      
      $user_info=array_merge(array(
        'username'=> $user,
        'user_id'=> (int)$this->session->userdata('user_id'),
        'is_logged_in'=> !empty($user),
        'is_admin'=> $this->ion_auth->is_admin(),
        'can_access_site_admin'=> $this->ion_auth->can_access_site_admin(),
        'can_access_admin_dashboard'=> $this->ion_auth->can_access_admin_dashboard(),
        'can_template_admin'=> $can_template_admin,
        'can_import_template'=> $can_import_template,
        'can_duplicate_template'=> $can_duplicate_template,
      ), registry_acl_user_info_flags());
      
    ?>

  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

  <div id="app" data-app>
    <div class="wrapper">
      <v-app>
        <vue-global-site-header></vue-global-site-header>
        <global-sidebar active="templates"></global-sidebar>
        <v-login v-model="login_dialog"></v-login>
        <alert-dialog></alert-dialog>
        <page-confirm-dialog></page-confirm-dialog>
        <v-toast></v-toast>
        <router-view></router-view>
      </v-app>
    </div>
  </div>

  <script>
    <?php
      echo $this->load->view("metadata_editor/vue-login-component.js", null, true);
      echo $this->load->view("vue/vue-global-eventbus.js", null, true);
      echo $this->load->view("vue/vue-alert-dialog-component.js", null, true);
      echo $this->load->view("metadata_editor/vue-toast-component.js", null, true);
      echo $this->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
      echo $this->load->view("project/short-date.js", null, true);
      echo $this->load->view("project/user-initials.js", null, true);
      echo $this->load->view("editor_common/global-site-header-component.js", null, true);
      echo $this->load->view("editor_common/global-sidebar-component.js", null, true);
    ?>
    <?php include_once("vue-template-revision-history.js"); ?>
    <?php include_once("vue-template-people-component.js"); ?>
    <?php include_once("vue-template-share-component.js"); ?>
    <?php include_once("vue-template-acl-component.js"); ?>
    <?php include_once("vue-template-uuid-component.js"); ?>
    <?php include_once("vue-template-import-component.js"); ?>
    <?php include_once("vue-templates-component.js"); ?>

    const translation_messages = {
      default: <?php echo json_encode($translations,JSON_HEX_APOS);?>
    }

    const i18n = new VueI18n({
      locale: 'default',
      messages: translation_messages,
    })

    const routes = [{
      path: '*',
      component: {template: '<vue-templates-component></vue-templates-component>'},
      name: 'home'
    }]

    const router = new VueRouter({
      routes
    })

    const vuetify = new Vuetify({
      theme: {
        themes: {
          light: {
            primary: '#526bc7',
            "primary-dark": '#0c1a4d',
            secondary: '#b0bec5',
            accent: '#8c9eff',
            error: '#b71c1c',
          },
        },
      },
    })

    if (typeof GlobalLoginPlugin !== 'undefined') {
      Vue.use(GlobalLoginPlugin);
    }

    Vue.component('VueJsonPretty', VueJsonPretty.default)

    vue_app = new Vue({
      i18n,
      el: '#app',
      vuetify: vuetify,
      router: router,
      data: {}
    })
  </script>
</body>

</html>
