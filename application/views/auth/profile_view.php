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

  $full_name = trim((isset($user->first_name) ? $user->first_name : '') . ' ' . (isset($user->last_name) ? $user->last_name : ''));
  $flash_message = $ci->session->flashdata('message');
  $flash_error = $ci->session->flashdata('error');
  $csrf_fields = '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['name']) . '" value="' . html_escape($api_key_csrf['name']) . '" />'
      . '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['value']) . '" value="' . html_escape($api_key_csrf['value']) . '" />';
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

        <div class="container-fluid projects-page schemas-page schemas-form-page" v-cloak>
          <div class="projects-head justify-space-between">
            <h1 class="projects-title"><?php echo html_escape(t('profile')); ?></h1>
            <div class="d-flex align-center flex-wrap" style="gap: 8px;">
              <a href="<?php echo site_url('auth/change_password'); ?>" class="profile-btn">
                <?php echo html_escape(t('change_password') !== 'change_password' ? t('change_password') : t('password')); ?>
              </a>
              <a href="<?php echo site_url('auth/edit_profile'); ?>" class="profile-btn is-primary">
                <?php echo html_escape(t('edit')); ?>
              </a>
            </div>
          </div>

          <?php if (!empty($flash_message)) : ?>
            <div class="schemas-note is-info mb-3" role="status"><?php echo html_escape($flash_message); ?></div>
          <?php endif; ?>

          <?php if (!empty($flash_error)) : ?>
            <div class="schemas-note is-error mb-3" role="alert"><?php echo html_escape($flash_error); ?></div>
          <?php endif; ?>

          <div class="page-card schemas-section mb-4">
            <div class="page-card-head d-flex align-center justify-space-between">
              <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                <h2 class="page-card-title"><?php echo html_escape($full_name !== '' ? $full_name : t('profile')); ?></h2>
                <?php if (!empty($user->username)) : ?>
                  <span class="templates-badge"><?php echo html_escape($user->username); ?></span>
                <?php endif; ?>
              </div>
            </div>
            <div class="schemas-section-body">
              <div class="notif-detail-list">
                <div class="notif-detail-row">
                  <div class="notif-detail-label"><?php echo html_escape(t('name')); ?></div>
                  <div class="notif-detail-val"><?php echo $full_name !== '' ? html_escape($full_name) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
                </div>
                <div class="notif-detail-row">
                  <div class="notif-detail-label"><?php echo html_escape(t('email')); ?></div>
                  <div class="notif-detail-val"><?php echo !empty($user->email) ? html_escape($user->email) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
                </div>
                <div class="notif-detail-row">
                  <div class="notif-detail-label"><?php echo html_escape(t('company')); ?></div>
                  <div class="notif-detail-val"><?php echo !empty($user->company) ? html_escape($user->company) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
                </div>
                <div class="notif-detail-row">
                  <div class="notif-detail-label"><?php echo html_escape(t('phone')); ?></div>
                  <div class="notif-detail-val"><?php echo !empty($user->phone) ? html_escape($user->phone) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
                </div>
                <div class="notif-detail-row">
                  <div class="notif-detail-label"><?php echo html_escape(t('country')); ?></div>
                  <div class="notif-detail-val"><?php echo !empty($user->country) ? html_escape($user->country) : '<span class="projects-not-shared">&ndash;</span>'; ?></div>
                </div>
              </div>
            </div>
          </div>

          <div class="page-card schemas-section">
            <div class="page-card-head d-flex align-center justify-space-between flex-wrap" style="gap: 10px;">
              <h2 class="page-card-title"><?php echo html_escape(t('api_keys')); ?></h2>
              <?php if (!empty($api_key_can_generate)) : ?>
                <form method="post" action="<?php echo site_url('auth/generate_api_key'); ?>" class="profile-key-form">
                  <?php echo $csrf_fields; ?>
                  <label class="profile-sr-only" for="api_key_name"><?php echo html_escape(t('api_key_name')); ?></label>
                  <input type="text" class="profile-input" id="api_key_name" name="name" maxlength="100" placeholder="<?php echo html_escape(t('api_key_name_placeholder')); ?>">
                  <button type="submit" class="profile-btn is-primary"><?php echo html_escape(t('generate_api_key')); ?></button>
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

            <?php if (is_array($api_keys) && count($api_keys) > 0) : ?>
              <div class="projects-table-wrap">
                <table class="table page-table projects-table codelists-table">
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
                        <td><span class="codelists-mono"><?php echo html_escape($key_data['prefix']); ?></span></td>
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
                          <form method="post" action="<?php echo site_url('auth/delete_api_key'); ?>" class="d-inline mb-0" onsubmit="return confirm(<?php echo html_escape(json_encode(t('confirm_delete_api_key'))); ?>);">
                            <?php echo $csrf_fields; ?>
                            <input type="hidden" name="key_id" value="<?php echo (int) $key_data['id']; ?>">
                            <button type="submit" class="projects-link profile-link-danger"><?php echo html_escape(t('delete')); ?></button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else : ?>
              <div class="schemas-section-body codelists-muted"><?php echo html_escape(t('no_api_keys_found')); ?></div>
            <?php endif; ?>
          </div>
        </div>
      </v-app>
    </div>
  </div>

  <?php if (!empty($new_api_key)) : ?>
    <script>
      (function () {
        var btn = document.getElementById('copy_new_api_key');
        if (!btn) { return; }
        btn.addEventListener('click', function () {
          var input = document.getElementById('new_api_key');
          input.select();
          var done = function () { btn.textContent = <?php echo json_encode(t('api_key_copied')); ?>; };
          if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(input.value).then(done);
          } else {
            document.execCommand('copy');
            done();
          }
        });
      })();
    </script>
  <?php endif; ?>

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
