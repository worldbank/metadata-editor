<?php
  $ci = get_instance();
  $ci->load->library('Editor_acl');
  $ci->load->helper('registry_acl');
  $session_username = $ci->session->userdata('username');
  $user_info = array_merge(array(
    'username' => $session_username,
    'is_logged_in' => !empty($session_username),
    'is_admin' => $ci->ion_auth->is_admin(),
    'can_access_site_admin' => $ci->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $ci->ion_auth->can_access_admin_dashboard(),
  ), function_exists('registry_acl_user_info_flags') ? registry_acl_user_info_flags() : array());

  $error = $this->session->flashdata('error');
  $message = $this->session->flashdata('message');
  $old_attr = is_array($old_password) ? array_merge($old_password, array('class' => 'profile-input', 'autocomplete' => 'current-password', 'required' => 'required')) : $old_password;
  $new_attr = is_array($new_password) ? array_merge($new_password, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'required' => 'required')) : $new_password;
  $confirm_attr = is_array($new_password_confirm) ? array_merge($new_password_confirm, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'required' => 'required')) : $new_password_confirm;
?>
<!DOCTYPE html>
<html>
<head>
  <title><?php echo html_escape(t('change_password')); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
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
        <global-sidebar active="profile"></global-sidebar>

        <div class="container-fluid projects-page schemas-page schemas-form-page" v-cloak>
          <a href="<?php echo site_url('auth/profile'); ?>" class="members-back">
            <v-icon small>mdi-arrow-left</v-icon>
            <span><?php echo html_escape(t('profile')); ?></span>
          </a>

          <div class="projects-head">
            <h1 class="projects-title"><?php echo html_escape(t('change_password')); ?></h1>
          </div>

          <?php if (validation_errors()) : ?>
            <div class="schemas-note is-error mb-3" role="alert"><?php echo validation_errors(); ?></div>
          <?php endif; ?>

          <?php if ($error != '') : ?>
            <div class="schemas-note is-error mb-3" role="alert"><?php echo html_escape($error); ?></div>
          <?php endif; ?>

          <?php if ($message != '') : ?>
            <div class="schemas-note is-info mb-3" role="status"><?php echo html_escape($message); ?></div>
          <?php endif; ?>

          <v-card class="page-card schemas-section profile-edit-card">
            <div class="page-card-head">
              <h2 class="page-card-title"><?php echo html_escape(t('change_password')); ?></h2>
            </div>
            <div class="schemas-section-body">
              <form method="post" autocomplete="off" class="profile-form">
                <input type="hidden" name="<?php echo html_escape($csrf['keys']['name']); ?>" value="<?php echo html_escape($csrf['name']); ?>" />
                <input type="hidden" name="<?php echo html_escape($csrf['keys']['value']); ?>" value="<?php echo html_escape($csrf['value']); ?>" />
                <?php echo form_input($user_id); ?>

                <div class="profile-field">
                  <label for="old"><?php echo html_escape(t('old_password')); ?> <span class="profile-required">*</span></label>
                  <?php echo form_input($old_attr); ?>
                </div>

                <div class="profile-field">
                  <label for="new"><?php echo html_escape(t('new_password')); ?> <span class="profile-required">*</span></label>
                  <?php echo form_input($new_attr); ?>
                </div>

                <div class="profile-field">
                  <label for="new_confirm"><?php echo html_escape(t('confirm_new_password')); ?> <span class="profile-required">*</span></label>
                  <?php echo form_input($confirm_attr); ?>
                </div>

                <div class="profile-form-actions">
                  <button type="submit" class="profile-btn is-primary"><?php echo html_escape(t('change')); ?></button>
                  <a href="<?php echo site_url('auth/profile'); ?>" class="profile-btn"><?php echo html_escape(t('cancel')); ?></a>
                </div>
              </form>
            </div>
          </v-card>
        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>

  <script>
    <?php
      echo $ci->load->view("vue/vue-global-eventbus.js", null, true);
      echo $ci->load->view("editor_common/global-site-header-component.js", null, true);
      echo $ci->load->view("editor_common/global-sidebar-component.js", null, true);
    ?>
  </script>

  <script>
    (function () {
      var translations = <?php echo json_encode($ci->lang->language, JSON_UNESCAPED_UNICODE); ?>;
      var i18n = new VueI18n({ locale: 'default', messages: { default: translations } });
      var vuetify = new Vuetify({
        theme: {
          themes: {
            light: {
              primary: '#526bc7',
              'primary-dark': '#0c1a4d',
              secondary: '#b0bec5',
              accent: '#8c9eff',
              error: '#b71c1c'
            }
          }
        }
      });

      new Vue({
        el: '#app',
        i18n: i18n,
        vuetify: vuetify
      });
    })();
  </script>
</body>
</html>
