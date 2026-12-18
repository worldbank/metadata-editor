<?php
$ci = get_instance();
$ci->load->helper('registry_acl');
$session_username = $ci->session->userdata('username');
$user_info = array_merge(array(
    'username' => $session_username,
    'is_logged_in' => !empty($session_username),
    'is_admin' => $ci->ion_auth->is_admin(),
    'can_access_site_admin' => $ci->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $ci->ion_auth->can_access_admin_dashboard(),
), function_exists('registry_acl_user_info_flags') ? registry_acl_user_info_flags() : array());

$page_title = isset($page_title) && $page_title !== '' ? $page_title : t('site_administration');
$active = isset($active) ? $active : 'dashboard';
$show_nav = !isset($show_nav) || $show_nav;
$page_class = 'container-fluid projects-page admin-page' . (!empty($extra_class) ? ' ' . $extra_class : '');
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title><?php echo html_escape($page_title); ?></title>
  <link rel="icon" href="<?php echo base_url('favicon.ico'); ?>">
  <link href="https://fonts.googleapis.com/css?family=Roboto:300,400,500,600,700" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/mdi.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/vuetify.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/styles.css'); ?>?v=<?php echo @filemtime(FCPATH . 'vue-app/assets/styles.css'); ?>" rel="stylesheet">
  <script src="<?php echo base_url('vue-app/assets/moment-with-locales.min.js'); ?>"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
</head>
<body class="layout-top-nav">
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
        <global-sidebar active="admin"></global-sidebar>

        <div class="<?php echo html_escape($page_class); ?>" v-cloak>
          <?php if ($show_nav): ?>
            <?php $this->load->view('admin/_nav', array('active' => $active)); ?>
          <?php endif; ?>
