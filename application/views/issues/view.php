<!DOCTYPE html>
<html>

<head>
  <title><?php echo html_escape(($this->lang->line('issue_detail') ?: 'Issue') . ' #' . (isset($issue_id) ? (int) $issue_id : 0)); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
  <?php
    $user = $this->session->userdata('username');
    $this->load->library('Editor_acl');
    $can_edit_issues = false;
    try {
      $can_edit_issues = (bool) $this->editor_acl->has_access('editor', 'edit');
    } catch (Exception $e) {
      $can_edit_issues = false;
    }
    $user_info = array_merge(array(
      'username' => $user,
      'is_logged_in' => !empty($user),
      'is_admin' => $this->ion_auth->is_admin(),
      'can_access_site_admin' => $this->ion_auth->can_access_site_admin(),
      'can_access_admin_dashboard' => $this->ion_auth->can_access_admin_dashboard(),
    ), registry_acl_user_info_flags());
  ?>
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
        <global-sidebar active="issues"></global-sidebar>
        <page-confirm-dialog></page-confirm-dialog>

        <div class="container-fluid projects-page schemas-page schemas-form-page issues-detail-page" v-cloak>
          <issue-detail-view :issue-id="issueId" :can-edit="canEdit"></issue-detail-view>
        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/json-diff-kit/json-diff-kit.umd.min.js"></script>
  <link href="<?php echo base_url();?>vue-app/assets/json-diff-kit/viewer.css" rel="stylesheet">

  <script>
    <?php
      echo $this->load->view('vue/vue-global-eventbus.js', null, true);
      echo $this->load->view('editor_common/global-site-header-component.js', null, true);
      echo $this->load->view('editor_common/global-sidebar-component.js', null, true);
      echo $this->load->view('metadata_editor/vue-page-confirm-component.js', null, true);
      echo $this->load->view('issues/vue-issue-detail-view-component.js', null, true);
    ?>
  </script>

  <script>
    (function () {
      var translations = <?php echo json_encode(isset($translations) ? $translations : array(), JSON_UNESCAPED_UNICODE); ?>;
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
        vuetify: vuetify,
        data: function () {
          return {
            issueId: <?php echo isset($issue_id) ? (int) $issue_id : 0; ?>,
            canEdit: <?php echo !empty($can_edit_issues) ? 'true' : 'false'; ?>
          };
        }
      });
    })();
  </script>
</body>

</html>
