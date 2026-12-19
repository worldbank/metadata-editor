<?php
  $ci = get_instance();
  $ci->load->library('Editor_acl');
  $ci->load->helper('registry_acl');
  $session_username = $ci->session->userdata('username');
  $is_admin = (bool) $ci->ion_auth->is_admin();
  $user_info = array_merge(array(
    'username' => $session_username,
    'is_logged_in' => !empty($session_username),
    'is_admin' => $is_admin,
    'can_access_site_admin' => $ci->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $ci->ion_auth->can_access_admin_dashboard(),
  ), function_exists('registry_acl_user_info_flags') ? registry_acl_user_info_flags() : array());

  $first = trim(isset($user->first_name) ? (string) $user->first_name : '');
  $last = trim(isset($user->last_name) ? (string) $user->last_name : '');
  $full_name = trim($first . ' ' . $last);
  $initials = '';
  if ($first !== '') { $initials .= strtoupper(substr($first, 0, 1)); }
  if ($last !== '') { $initials .= strtoupper(substr($last, 0, 1)); }
  if ($initials === '' && !empty($user->username)) { $initials = strtoupper(substr($user->username, 0, 2)); }
  if ($initials === '') { $initials = 'U'; }

  $flash_message = $ci->session->flashdata('message');
  $flash_error = $ci->session->flashdata('error');
  $csrf_fields = '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['name']) . '" value="' . html_escape($api_key_csrf['name']) . '" />'
      . '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['value']) . '" value="' . html_escape($api_key_csrf['value']) . '" />';
  $change_pw_label = t('change_password') !== 'change_password' ? t('change_password') : t('password');
  $api_key_count = is_array($api_keys) ? count($api_keys) : 0;
?>
<!DOCTYPE html>
<html>
<head>
  <title><?php echo html_escape(t('profile')); ?></title>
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
        <page-confirm-dialog></page-confirm-dialog>

        <div class="container-fluid projects-page schemas-page profile-page" v-cloak>
          <div class="projects-head justify-space-between">
            <h1 class="projects-title"><?php echo html_escape(t('profile')); ?></h1>
            <div class="d-flex align-center flex-wrap" style="gap: 8px;">
              <v-btn class="page-btn" small outlined href="<?php echo site_url('auth/change_password'); ?>">
                <v-icon left small>mdi-lock-outline</v-icon>
                <?php echo html_escape($change_pw_label); ?>
              </v-btn>
              <v-btn class="page-btn" small color="primary" depressed href="<?php echo site_url('auth/edit_profile'); ?>">
                <v-icon left small>mdi-pencil-outline</v-icon>
                <?php echo html_escape(t('edit')); ?>
              </v-btn>
            </div>
          </div>

          <?php if (!empty($flash_message)) : ?>
            <div class="schemas-note is-info mb-4" role="status">
              <v-icon small>mdi-check-circle-outline</v-icon>
              <span><?php echo html_escape($flash_message); ?></span>
            </div>
          <?php endif; ?>

          <?php if (!empty($flash_error)) : ?>
            <div class="schemas-note is-error mb-4" role="alert">
              <v-icon small>mdi-alert-circle-outline</v-icon>
              <span><?php echo html_escape($flash_error); ?></span>
            </div>
          <?php endif; ?>

          <v-card class="page-card schemas-section mb-4">
            <div class="profile-identity">
              <div class="profile-avatar" aria-hidden="true"><?php echo html_escape($initials); ?></div>
              <div class="profile-identity-body">
                <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                  <h2 class="profile-name"><?php echo html_escape($full_name !== '' ? $full_name : (!empty($user->username) ? $user->username : t('profile'))); ?></h2>
                  <?php if (!empty($user->username)) : ?>
                    <span class="templates-badge">@<?php echo html_escape($user->username); ?></span>
                  <?php endif; ?>
                  <?php if ($is_admin) : ?>
                    <span class="templates-badge is-info"><?php echo html_escape(t('admin') !== 'admin' ? t('admin') : 'Admin'); ?></span>
                  <?php endif; ?>
                </div>
                <?php if (!empty($user->email)) : ?>
                  <div class="profile-email"><?php echo html_escape($user->email); ?></div>
                <?php endif; ?>
              </div>
            </div>
            <div class="profile-meta-grid">
              <div class="profile-meta-item">
                <div class="profile-meta-label"><?php echo html_escape(t('name')); ?></div>
                <div class="profile-meta-val"><?php echo $full_name !== '' ? html_escape($full_name) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
              </div>
              <div class="profile-meta-item">
                <div class="profile-meta-label"><?php echo html_escape(t('email')); ?></div>
                <div class="profile-meta-val"><?php echo !empty($user->email) ? html_escape($user->email) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
              </div>
              <div class="profile-meta-item">
                <div class="profile-meta-label"><?php echo html_escape(t('company')); ?></div>
                <div class="profile-meta-val"><?php echo !empty($user->company) ? html_escape($user->company) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
              </div>
              <div class="profile-meta-item">
                <div class="profile-meta-label"><?php echo html_escape(t('phone')); ?></div>
                <div class="profile-meta-val"><?php echo !empty($user->phone) ? html_escape($user->phone) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
              </div>
              <div class="profile-meta-item">
                <div class="profile-meta-label"><?php echo html_escape(t('country')); ?></div>
                <div class="profile-meta-val"><?php echo !empty($user->country) ? html_escape($user->country) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
              </div>
            </div>
          </v-card>

          <v-card class="page-card schemas-section">
            <div class="page-card-head d-flex align-center justify-space-between flex-wrap" style="gap: 12px;">
              <div class="d-flex align-center" style="gap: 8px;">
                <h2 class="page-card-title"><?php echo html_escape(t('api_keys')); ?></h2>
                <span class="page-group-count"><?php echo (int) $api_key_count; ?></span>
              </div>
              <?php if (!empty($api_key_can_generate)) : ?>
                <form method="post" action="<?php echo site_url('auth/generate_api_key'); ?>" class="profile-key-form">
                  <?php echo $csrf_fields; ?>
                  <label class="profile-sr-only" for="api_key_name"><?php echo html_escape(t('api_key_name')); ?></label>
                  <input type="text" class="profile-input" id="api_key_name" name="name" maxlength="100" placeholder="<?php echo html_escape(t('api_key_name_placeholder')); ?>">
                  <button type="submit" class="profile-btn is-primary">
                    <v-icon left small dark>mdi-plus</v-icon>
                    <?php echo html_escape(t('generate_api_key')); ?>
                  </button>
                </form>
              <?php endif; ?>
            </div>

            <?php if (!empty($api_key_error)) : ?>
              <div class="schemas-section-body pb-0">
                <div class="schemas-note is-warning" role="alert"><?php echo html_escape($api_key_error); ?></div>
              </div>
            <?php endif; ?>

            <?php if (!empty($new_api_key)) : ?>
              <div class="schemas-section-body pb-0">
                <div class="schemas-note is-info profile-new-key" role="alert">
                  <div class="font-weight-medium mb-1"><?php echo html_escape(t('new_api_key_generated')); ?></div>
                  <div class="mb-2" style="font-size: 12.5px;"><?php echo html_escape(t('api_key_save_now')); ?></div>
                  <div class="profile-key-copy">
                    <input type="text" class="profile-input codelists-mono" id="new_api_key" value="<?php echo html_escape($new_api_key); ?>" readonly>
                    <button class="profile-btn" type="button" id="copy_new_api_key"><?php echo html_escape(t('copy')); ?></button>
                  </div>
                </div>
              </div>
            <?php endif; ?>

            <?php if ($api_key_count > 0) : ?>
              <div class="projects-table-wrap">
                <table class="table page-table projects-table codelists-table profile-keys-table">
                  <thead>
                    <tr>
                      <th><?php echo html_escape(t('api_key')); ?></th>
                      <th><?php echo html_escape(t('name')); ?></th>
                      <th class="codelists-col-date"><?php echo html_escape(t('created')); ?></th>
                      <th class="codelists-col-date"><?php echo html_escape(t('last_used')); ?></th>
                      <th class="codelists-col-status"><?php echo html_escape(t('status')); ?></th>
                      <th class="projects-col-actions"></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($api_keys as $key_data) : ?>
                      <tr>
                        <td><span class="profile-key-prefix"><?php echo html_escape($key_data['prefix']); ?></span></td>
                        <td><?php echo !empty($key_data['name']) ? html_escape($key_data['name']) : '<span class="projects-not-shared">&ndash;</span>'; ?></td>
                        <td class="codelists-col-date"><?php echo !empty($key_data['date_created']) ? date('Y-m-d H:i', (int) $key_data['date_created']) : '&ndash;'; ?></td>
                        <td class="codelists-col-date"><?php echo !empty($key_data['last_used_at']) ? date('Y-m-d H:i', (int) $key_data['last_used_at']) : html_escape(t('never')); ?></td>
                        <td class="codelists-col-status">
                          <?php if (!empty($key_data['is_expired'])) : ?>
                            <span class="templates-badge is-draft"><?php echo html_escape(t('expired')); ?></span>
                          <?php else : ?>
                            <span class="templates-badge is-default"><?php echo html_escape(t('active')); ?></span>
                          <?php endif; ?>
                        </td>
                        <td class="projects-col-actions">
                          <form method="post" action="<?php echo site_url('auth/delete_api_key'); ?>" class="d-inline mb-0" data-confirm-delete="<?php echo html_escape(t('confirm_delete_api_key')); ?>">
                            <?php echo $csrf_fields; ?>
                            <input type="hidden" name="key_id" value="<?php echo (int) $key_data['id']; ?>">
                            <button type="submit" class="profile-icon-btn is-danger" title="<?php echo html_escape(t('delete')); ?>" aria-label="<?php echo html_escape(t('delete')); ?>">
                              <v-icon small>mdi-trash-can-outline</v-icon>
                            </button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else : ?>
              <div class="templates-state page-empty-state" style="border: 0; border-radius: 0;">
                <v-icon size="36">mdi-key-outline</v-icon>
                <div><?php echo html_escape(t('no_api_keys_found')); ?></div>
              </div>
            <?php endif; ?>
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
      echo $ci->load->view("metadata_editor/vue-page-confirm-component.js", null, true);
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
        vuetify: vuetify,
        mounted: function () {
          var copyBtn = document.getElementById('copy_new_api_key');
          if (copyBtn) {
            copyBtn.addEventListener('click', function () {
              var input = document.getElementById('new_api_key');
              input.select();
              var done = function () { copyBtn.textContent = <?php echo json_encode(t('api_key_copied')); ?>; };
              if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(done);
              } else {
                document.execCommand('copy');
                done();
              }
            });
          }

          var forms = document.querySelectorAll('form[data-confirm-delete]');
          forms.forEach(function (form) {
            form.addEventListener('submit', function (e) {
              var msg = form.getAttribute('data-confirm-delete') || 'Delete this API key?';
              if (typeof PageConfirm !== 'undefined') {
                e.preventDefault();
                PageConfirm.ask({
                  title: <?php echo json_encode(t('delete')); ?>,
                  message: msg,
                  confirmLabel: <?php echo json_encode(t('delete')); ?>,
                  danger: true
                }).then(function (ok) {
                  if (ok) { form.submit(); }
                });
              } else if (!window.confirm(msg)) {
                e.preventDefault();
              }
            });
          });
        }
      });
    })();
  </script>
</body>
</html>
