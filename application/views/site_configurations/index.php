<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('site_configurations'),
    'active' => 'configurations',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
if (($message === '' || $message === null) && isset($this->message) && $this->message !== '') {
    $message = $this->message;
}

$_avail = isset($available_folders) && is_array($available_folders) ? $available_folders : array();
$_map = isset($lang_mapping) && is_array($lang_mapping) ? $lang_mapping : array();
$_iso = isset($iso_languages) && is_array($iso_languages) ? $iso_languages : array();

$_def_opts = array();
foreach ($_avail as $_folder) {
    $_di = isset($_map[$_folder]) ? $_map[$_folder] : null;
    $_def_opts[$_folder] = $_di && !empty($_di['display']) ? $_di['display'] : ucfirst($_folder);
}
$_selected_lang = get_form_value('language', isset($language) ? $language : 'english');

$_registry_schemas = isset($registry_schemas) && is_array($registry_schemas) ? $registry_schemas : array();
$_enabled_uids = isset($enabled_project_schema_uids) && is_array($enabled_project_schema_uids) ? $enabled_project_schema_uids : array();
$_all_enabled = !empty($enabled_project_schemas_all);

$_sp = isset($editor_storage_path) ? (string) $editor_storage_path : '';
$_appRoot = rtrim((string) realpath(FCPATH), DIRECTORY_SEPARATOR);
$_spAbs = ($_sp !== '' && $_sp[0] !== '/') ? FCPATH . ltrim($_sp, '/') : $_sp;
$_spResolved = $_spAbs !== '' ? (realpath($_spAbs) ?: $_spAbs) : '';
$_spNorm = rtrim(str_replace('\\', '/', $_spResolved), '/');
$_rootNorm = rtrim(str_replace('\\', '/', $_appRoot), '/');
$_pathIsInApp = ($_spNorm !== '' && strpos($_spNorm . '/', $_rootNorm . '/') === 0);

$_has_email_config = file_exists(APPPATH . '/config/email.php');
$_mail_protocol = isset($mail_protocol) ? (string) $mail_protocol : 'mail';

$sections = array(
    array('id' => 'cfg-language', 'icon' => 'mdi-translate', 'label' => t('language')),
    array('id' => 'cfg-access', 'icon' => 'mdi-account-cog-outline', 'label' => t('editor_user_access_settings')),
    array('id' => 'cfg-features', 'icon' => 'mdi-tune-variant', 'label' => t('editor_features_settings')),
    array('id' => 'cfg-storage', 'icon' => 'mdi-folder-outline', 'label' => t('editor_storage_settings')),
    array('id' => 'cfg-analytics', 'icon' => 'mdi-chart-bar', 'label' => t('builtin_analytics_settings')),
    array('id' => 'cfg-mail', 'icon' => 'mdi-email-outline', 'label' => t('mail_settings')),
    array('id' => 'cfg-support', 'icon' => 'mdi-lifebuoy', 'label' => t('support_and_updates')),
);
?>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('site_configurations')); ?></h1>
  </div>
  <div class="projects-head-actions">
    <button type="submit" name="submit" value="<?php echo html_escape(t('update')); ?>" form="form_site_configurations" class="profile-btn is-primary">
      <?php echo html_escape(t('update')); ?>
    </button>
  </div>
</div>

<?php if (validation_errors()): ?>
  <div class="schemas-note is-error users-form-note" role="alert">
    <?php echo validation_errors('<div>', '</div>'); ?>
  </div>
<?php endif; ?>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<div class="tr-edit-grid cfg-layout">
  <v-card class="page-card schemas-section cfg-nav-card">
    <nav class="tr-file-list" aria-label="<?php echo html_escape(t('site_configurations')); ?>">
      <?php foreach ($sections as $idx => $sec): ?>
        <a class="tr-file-item cfg-nav-link<?php echo $idx === 0 ? ' is-active' : ''; ?>" href="#<?php echo html_escape($sec['id']); ?>">
          <span class="mdi <?php echo html_escape($sec['icon']); ?> tr-file-dot" aria-hidden="true"></span>
          <span><?php echo html_escape($sec['label']); ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </v-card>

  <div class="cfg-sections">
    <?php echo form_open('', array('id' => 'form_site_configurations', 'name' => 'form_site_configurations', 'class' => 'cfg-sections')); ?>

      <!-- Language -->
      <v-card id="cfg-language" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('language')); ?></h2>
        </div>
        <div class="schemas-section-body cfg-rows">
          <div class="cfg-row">
            <div class="cfg-row-label">
              <label for="language"><?php echo html_escape(t('default_language')); ?></label>
            </div>
            <div class="cfg-row-control">
              <?php echo form_dropdown('language', $_def_opts, $_selected_lang, 'id="language" class="profile-input cfg-input-md"'); ?>
              <p class="cfg-note"><?php echo html_escape(t('default_language_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row is-stacked">
            <div class="cfg-row-label">
              <label><?php echo html_escape(t('enabled_languages')); ?></label>
              <p class="cfg-note"><?php echo html_escape(t('enabled_languages_note')); ?></p>
            </div>
            <div class="projects-table-wrap cfg-subtable-wrap">
              <table class="table page-table projects-table codelists-table" id="languages-table">
                <thead>
                  <tr>
                    <th class="users-col-check">Enabled</th>
                    <th>Folder</th>
                    <th>ISO Language</th>
                    <th>Display Name</th>
                    <th>Direction</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($_avail as $_folder): ?>
                    <?php
                      $_curr = isset($_map[$_folder]) ? $_map[$_folder] : null;
                      $_curr_code = ($_curr && isset($_curr['code'])) ? $_curr['code'] : '';
                      $_curr_disp = ($_curr && isset($_curr['display'])) ? $_curr['display'] : '';
                      $_curr_dir = ($_curr && isset($_curr['direction'])) ? $_curr['direction'] : '';
                      $_is_enabled = ($_curr !== null);
                    ?>
                    <tr>
                      <td class="users-col-check">
                        <input type="checkbox" name="lang_enabled[<?php echo html_escape($_folder); ?>]" value="1"<?php echo $_is_enabled ? ' checked' : ''; ?> aria-label="<?php echo html_escape($_folder); ?>">
                      </td>
                      <td><code class="dash-code"><?php echo html_escape($_folder); ?></code></td>
                      <td>
                        <select name="lang_code[<?php echo html_escape($_folder); ?>]" class="profile-input cfg-iso-select" data-folder="<?php echo html_escape($_folder); ?>">
                          <option value="">-- select --</option>
                          <?php foreach ($_iso as $_code => $_info): ?>
                            <option value="<?php echo html_escape($_code); ?>"<?php echo ($_curr_code === $_code) ? ' selected' : ''; ?>>
                              <?php echo html_escape($_info['name'] . ' — ' . $_info['display'] . ' (' . $_code . ')'); ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td><span id="lang_display_<?php echo html_escape($_folder); ?>"><?php echo html_escape($_curr_disp); ?></span></td>
                      <td>
                        <span id="lang_dir_<?php echo html_escape($_folder); ?>" class="cfg-dir-text"><?php echo html_escape($_curr_dir); ?></span>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </v-card>

      <!-- User access -->
      <v-card id="cfg-access" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('editor_user_access_settings')); ?></h2>
        </div>
        <div class="schemas-section-body cfg-rows">
          <div class="cfg-row">
            <div class="cfg-row-label">
              <span><?php echo html_escape(t('default_editor_role')); ?></span>
            </div>
            <div class="cfg-row-control">
              <input type="hidden" name="grant_editor_default" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="grant_editor_default" value="1"<?php echo !empty($grant_editor_default) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('default_editor_role_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('default_editor_role_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <span><?php echo html_escape(t('editor_project_sharing')); ?></span>
            </div>
            <div class="cfg-row-control">
              <input type="hidden" name="project_sharing" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="project_sharing" value="1"<?php echo !empty($project_sharing_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('editor_project_sharing_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('editor_project_sharing_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <span><?php echo html_escape(t('metadata_assessment')); ?></span>
            </div>
            <div class="cfg-row-control">
              <input type="hidden" name="metadata_assessment_enabled" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="metadata_assessment_enabled" value="1"<?php echo !empty($metadata_assessment_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('metadata_assessment_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('metadata_assessment_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <label for="metadata_assessment_monthly_limit"><?php echo html_escape(t('metadata_assessment_monthly_limit')); ?></label>
            </div>
            <div class="cfg-row-control">
              <input
                type="number"
                id="metadata_assessment_monthly_limit"
                name="metadata_assessment_monthly_limit"
                class="profile-input cfg-input-sm"
                min="0"
                step="1"
                value="<?php echo isset($metadata_assessment_monthly_limit) ? (int) $metadata_assessment_monthly_limit : 200; ?>"
              >
              <p class="cfg-note"><?php echo html_escape(t('metadata_assessment_monthly_limit_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <label for="variable_frequency_auto_limit"><?php echo html_escape(t('variable_frequency_auto_limit')); ?></label>
            </div>
            <div class="cfg-row-control">
              <input
                type="number"
                id="variable_frequency_auto_limit"
                name="variable_frequency_auto_limit"
                class="profile-input cfg-input-sm"
                min="0"
                step="1"
                value="<?php echo isset($variable_frequency_auto_limit) ? (int) $variable_frequency_auto_limit : 5000; ?>"
              >
              <p class="cfg-note"><?php echo html_escape(t('variable_frequency_auto_limit_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <label for="variable_frequency_max_limit"><?php echo html_escape(t('variable_frequency_max_limit')); ?></label>
            </div>
            <div class="cfg-row-control">
              <input
                type="number"
                id="variable_frequency_max_limit"
                name="variable_frequency_max_limit"
                class="profile-input cfg-input-sm"
                min="0"
                step="1"
                value="<?php echo isset($variable_frequency_max_limit) ? (int) $variable_frequency_max_limit : 10000; ?>"
              >
              <p class="cfg-note"><?php echo html_escape(t('variable_frequency_max_limit_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label">
              <label for="notifications_retention_days"><?php echo html_escape(t('notifications_retention_days')); ?></label>
            </div>
            <div class="cfg-row-control">
              <input
                type="number"
                id="notifications_retention_days"
                name="notifications_retention_days"
                class="profile-input cfg-input-sm"
                min="1"
                max="365"
                step="1"
                value="<?php echo isset($notifications_retention_days) ? (int) $notifications_retention_days : 30; ?>"
              >
              <p class="cfg-note"><?php echo html_escape(t('notifications_retention_days_note')); ?></p>
            </div>
          </div>
        </div>
      </v-card>

      <!-- Features -->
      <v-card id="cfg-features" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('editor_features_settings')); ?></h2>
        </div>
        <div class="schemas-section-body cfg-rows">
          <div class="cfg-row is-stacked">
            <div class="cfg-row-label">
              <span><?php echo html_escape(t('enabled_project_schemas')); ?></span>
              <p class="cfg-note"><?php echo html_escape(t('enabled_project_schemas_note')); ?></p>
            </div>
            <div>
              <input type="hidden" name="enabled_project_schemas_all" value="0">
              <label class="cfg-check-label" style="margin-bottom: 10px;">
                <input type="checkbox" name="enabled_project_schemas_all" value="1" id="enabled_project_schemas_all"<?php echo $_all_enabled ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('enabled_project_schemas_all')); ?></span>
              </label>
              <div class="projects-table-wrap cfg-subtable-wrap" id="enabled-project-schemas-table"<?php echo $_all_enabled ? ' style="opacity: 0.6;"' : ''; ?>>
                <table class="table page-table projects-table codelists-table">
                  <thead>
                    <tr>
                      <th class="users-col-check">Enabled</th>
                      <th>UID</th>
                      <th>Title</th>
                      <th>Type</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($_registry_schemas as $_schema): ?>
                      <?php
                        $_uid = isset($_schema['uid']) ? (string) $_schema['uid'] : '';
                        if ($_uid === '') continue;
                        $_title = isset($_schema['title']) ? (string) $_schema['title'] : $_uid;
                        $_is_core = !empty($_schema['is_core']);
                        $_checked = $_all_enabled || in_array($_uid, $_enabled_uids, true);
                      ?>
                      <tr>
                        <td class="users-col-check">
                          <input
                            type="checkbox"
                            class="enabled-project-schema-cb"
                            name="enabled_project_schema[]"
                            value="<?php echo html_escape($_uid); ?>"
                            <?php echo $_checked ? ' checked' : ''; ?>
                            <?php echo $_all_enabled ? ' disabled' : ''; ?>
                            aria-label="<?php echo html_escape($_title); ?>"
                          >
                        </td>
                        <td><code class="dash-code"><?php echo html_escape($_uid); ?></code></td>
                        <td><?php echo html_escape($_title); ?></td>
                        <td>
                          <span class="templates-badge <?php echo $_is_core ? 'is-info' : 'is-draft'; ?>">
                            <?php echo html_escape($_is_core ? t('schema_core') : t('schema_custom')); ?>
                          </span>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('feature_issues')); ?></span></div>
            <div class="cfg-row-control">
              <input type="hidden" name="issues_enabled" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="issues_enabled" value="1"<?php echo !empty($issues_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('feature_issues_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('feature_issues_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('feature_data_structures')); ?></span></div>
            <div class="cfg-row-control">
              <input type="hidden" name="data_structures_enabled" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="data_structures_enabled" value="1"<?php echo !empty($data_structures_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('feature_data_structures_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('feature_data_structures_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('feature_schemas')); ?></span></div>
            <div class="cfg-row-control">
              <input type="hidden" name="schemas_enabled" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="schemas_enabled" value="1"<?php echo !empty($schemas_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('feature_schemas_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('feature_schemas_note')); ?></p>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('feature_tags')); ?></span></div>
            <div class="cfg-row-control">
              <input type="hidden" name="tags_enabled" value="0">
              <label class="cfg-check-label">
                <input type="checkbox" name="tags_enabled" value="1"<?php echo !empty($tags_enabled) ? ' checked' : ''; ?>>
                <span><?php echo html_escape(t('feature_tags_enable')); ?></span>
              </label>
              <p class="cfg-note"><?php echo html_escape(t('feature_tags_note')); ?></p>
            </div>
          </div>
        </div>
      </v-card>

      <!-- Storage (read-only) -->
      <v-card id="cfg-storage" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('editor_storage_settings')); ?></h2>
          <span class="dash-card-meta">Read-only</span>
        </div>
        <div class="schemas-section-body cfg-rows">
          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('editor_storage_path')); ?></span></div>
            <div class="cfg-row-control">
              <code class="dash-code"><?php echo html_escape($_sp); ?></code>
              <p class="cfg-note"><?php echo html_escape(t('editor_storage_path_note')); ?></p>
              <?php if ($_pathIsInApp): ?>
                <div class="schemas-note is-warning" role="alert" style="margin-top: 8px; margin-bottom: 0;">
                  <span class="mdi mdi-alert-outline" aria-hidden="true"></span>
                  <span><?php echo html_escape(t('editor_storage_path_inside_app_warning')); ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('editor_user_schema_path')); ?></span></div>
            <div class="cfg-row-control">
              <code class="dash-code"><?php echo html_escape(isset($editor_user_schema_path) ? $editor_user_schema_path : ''); ?></code>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('editor_data_api_url')); ?></span></div>
            <div class="cfg-row-control">
              <code class="dash-code"><?php echo html_escape(isset($editor_data_api_url) ? $editor_data_api_url : ''); ?></code>
            </div>
          </div>

          <p class="cfg-note cfg-card-foot"><?php echo t('editor_storage_config_file_note'); ?></p>
        </div>
      </v-card>

      <!-- Analytics (read-only) -->
      <v-card id="cfg-analytics" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('builtin_analytics_settings')); ?></h2>
          <span class="dash-card-meta">Read-only</span>
        </div>
        <div class="schemas-section-body cfg-rows">
          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('analytics_enabled')); ?></span></div>
            <div class="cfg-row-control">
              <span class="templates-badge <?php echo !empty($analytics_enabled) ? 'is-default' : ''; ?>">
                <?php echo html_escape(!empty($analytics_enabled) ? t('yes') : t('no')); ?>
              </span>
            </div>
          </div>

          <div class="cfg-row">
            <div class="cfg-row-label"><span><?php echo html_escape(t('analytics_track_hash_changes')); ?></span></div>
            <div class="cfg-row-control">
              <span class="templates-badge <?php echo !empty($analytics_track_hash_changes) ? 'is-default' : ''; ?>">
                <?php echo html_escape(!empty($analytics_track_hash_changes) ? t('yes') : t('no')); ?>
              </span>
              <p class="cfg-note"><?php echo html_escape(t('analytics_track_hash_changes_note')); ?></p>
            </div>
          </div>

          <p class="cfg-note cfg-card-foot"><?php echo t('analytics_config_file_note'); ?></p>
        </div>
      </v-card>

      <!-- Mail -->
      <v-card id="cfg-mail" class="page-card schemas-section cfg-card">
        <div class="page-card-head">
          <h2 class="page-card-title"><?php echo html_escape(t('mail_settings')); ?></h2>
          <a class="profile-btn" href="<?php echo html_escape(site_url('admin/configurations/test_email')); ?>">
            <span class="mdi mdi-email-fast-outline" aria-hidden="true"></span>
            <span><?php echo html_escape(t('test_email_configurations')); ?></span>
          </a>
        </div>
        <div class="schemas-section-body cfg-rows">
          <?php if ($_has_email_config): ?>
            <div class="schemas-note is-info" role="status" style="margin-bottom: 0;">
              <span class="mdi mdi-information-outline" aria-hidden="true"></span>
              <span><?php echo t('edit_email_settings'); ?></span>
            </div>
          <?php else: ?>
            <div class="cfg-row">
              <div class="cfg-row-label"><span><?php echo html_escape(t('select_mail_protocol')); ?></span></div>
              <div class="cfg-row-control">
                <div class="users-radio-group" style="height: auto;">
                  <label class="users-radio-option">
                    <input type="radio" value="mail" name="mail_protocol"<?php echo $_mail_protocol === 'mail' ? ' checked' : ''; ?>>
                    <span><?php echo html_escape(t('use_php_mail')); ?></span>
                  </label>
                  <label class="users-radio-option">
                    <input type="radio" value="smtp" name="mail_protocol"<?php echo $_mail_protocol === 'smtp' ? ' checked' : ''; ?>>
                    <span><?php echo html_escape(t('use_smtp')); ?></span>
                  </label>
                </div>
              </div>
            </div>

            <div class="cfg-row">
              <div class="cfg-row-label"><label for="smtp_host"><?php echo html_escape(t('smtp_host')); ?></label></div>
              <div class="cfg-row-control">
                <input class="profile-input cfg-input-md" name="smtp_host" type="text" id="smtp_host" value="<?php echo html_escape(get_form_value('smtp_host', isset($smtp_host) ? $smtp_host : '')); ?>">
              </div>
            </div>

            <div class="cfg-row">
              <div class="cfg-row-label"><label for="smtp_port"><?php echo html_escape(t('smtp_port')); ?></label></div>
              <div class="cfg-row-control">
                <input class="profile-input cfg-input-sm" name="smtp_port" type="text" id="smtp_port" value="<?php echo html_escape(get_form_value('smtp_port', isset($smtp_port) ? $smtp_port : '')); ?>">
              </div>
            </div>

            <div class="cfg-row">
              <div class="cfg-row-label"><label for="smtp_user"><?php echo html_escape(t('smtp_user')); ?></label></div>
              <div class="cfg-row-control">
                <input class="profile-input cfg-input-md" name="smtp_user" type="text" id="smtp_user" value="<?php echo html_escape(get_form_value('smtp_user', isset($smtp_user) ? $smtp_user : '')); ?>">
              </div>
            </div>

            <div class="cfg-row">
              <div class="cfg-row-label"><label for="smtp_pass"><?php echo html_escape(t('smtp_password')); ?></label></div>
              <div class="cfg-row-control">
                <input class="profile-input cfg-input-md" name="smtp_pass" type="password" id="smtp_pass" autocomplete="new-password" value="<?php echo html_escape(get_form_value('smtp_pass', isset($smtp_pass) ? $smtp_pass : '')); ?>">
              </div>
            </div>
          <?php endif; ?>
        </div>
      </v-card>

      <div class="perms-form-footer">
        <button type="submit" name="submit" value="<?php echo html_escape(t('update')); ?>" class="profile-btn is-primary">
          <?php echo html_escape(t('update')); ?>
        </button>
      </div>

    <?php echo form_close(); ?>

    <!-- Support & updates -->
    <v-card id="cfg-support" class="page-card schemas-section cfg-card">
      <div class="page-card-head">
        <h2 class="page-card-title"><?php echo html_escape(t('support_and_updates')); ?></h2>
      </div>
      <div class="schemas-section-body cfg-rows">
        <div class="cfg-row">
          <div class="cfg-row-label"><span><?php echo html_escape(t('installed_version')); ?></span></div>
          <div class="cfg-row-control">
            <span class="templates-badge is-info">v<?php echo html_escape(APP_VERSION); ?></span>
          </div>
        </div>

        <div class="cfg-row">
          <div class="cfg-row-label"><span><?php echo html_escape(t('latest_version')); ?></span></div>
          <div class="cfg-row-control cfg-update-row">
            <button type="button" class="profile-btn" id="btn-check-updates">
              <span class="mdi mdi-refresh" aria-hidden="true"></span>
              <span><?php echo html_escape(t('check_for_updates')); ?></span>
            </button>
            <span id="update-status" class="cfg-update-status"></span>
          </div>
        </div>

        <div class="cfg-row">
          <div class="cfg-row-label"><span><?php echo html_escape(t('support')); ?></span></div>
          <div class="cfg-row-control cfg-support-links">
            <a href="https://github.com/worldbank/metadata-editor/releases" target="_blank" rel="noopener">
              <span class="mdi mdi-github" aria-hidden="true"></span>
              <span><?php echo html_escape(t('github_releases')); ?></span>
            </a>
            <a href="mailto:datatools@worldbank.org">
              <span class="mdi mdi-email-outline" aria-hidden="true"></span>
              <span>datatools@worldbank.org</span>
            </a>
          </div>
        </div>
      </div>
    </v-card>
  </div>
</div>

<?php ob_start(); ?>
<script>
(function () {
  // Language ISO selector -> update display name and direction
  var isoData = <?php echo json_encode($_iso, JSON_HEX_TAG); ?>;
  Array.prototype.slice.call(document.querySelectorAll('.cfg-iso-select')).forEach(function (sel) {
    sel.addEventListener('change', function () {
      var folder = sel.getAttribute('data-folder');
      var info = isoData[sel.value];
      var dispEl = document.getElementById('lang_display_' + folder);
      var dirEl = document.getElementById('lang_dir_' + folder);
      if (dispEl) dispEl.textContent = info ? info.display : '';
      if (dirEl) dirEl.textContent = info ? info.direction : '';
    });
  });

  // Enable all project schemas toggle
  var allCb = document.getElementById('enabled_project_schemas_all');
  var schemaWrap = document.getElementById('enabled-project-schemas-table');
  if (allCb && schemaWrap) {
    var syncSchemas = function () {
      var all = allCb.checked;
      schemaWrap.style.opacity = all ? '0.6' : '1';
      Array.prototype.slice.call(schemaWrap.querySelectorAll('.enabled-project-schema-cb')).forEach(function (cb) {
        cb.disabled = all;
      });
    };
    allCb.addEventListener('change', syncSchemas);
    syncSchemas();
  }

  // Highlight active section nav link on click
  var navLinks = Array.prototype.slice.call(document.querySelectorAll('.cfg-nav-link'));
  navLinks.forEach(function (link) {
    link.addEventListener('click', function () {
      navLinks.forEach(function (l) { l.classList.remove('is-active'); });
      link.classList.add('is-active');
    });
  });

  // Check GitHub for latest release
  var checkBtn = document.getElementById('btn-check-updates');
  var statusEl = document.getElementById('update-status');
  if (checkBtn && statusEl) {
    var currentVersion = <?php echo json_encode((string) APP_VERSION, JSON_HEX_TAG); ?>;
    var labels = {
      available: <?php echo json_encode(t('update_available'), JSON_HEX_TAG); ?>,
      viewRelease: <?php echo json_encode(t('view_release'), JSON_HEX_TAG); ?>,
      upToDate: <?php echo json_encode(t('up_to_date'), JSON_HEX_TAG); ?>,
      failed: <?php echo json_encode(t('update_check_failed'), JSON_HEX_TAG); ?>
    };

    function parseSemver(v) {
      var m = String(v || '').replace(/^v/, '').match(/^(\d+)\.(\d+)\.(\d+)/);
      return m ? [parseInt(m[1], 10), parseInt(m[2], 10), parseInt(m[3], 10)] : null;
    }

    function semverGt(a, b) {
      for (var i = 0; i < 3; i++) {
        if (a[i] > b[i]) return true;
        if (a[i] < b[i]) return false;
      }
      return false;
    }

    checkBtn.addEventListener('click', function () {
      checkBtn.disabled = true;
      statusEl.textContent = '';

      fetch('https://api.github.com/repos/worldbank/metadata-editor/releases/latest', {
        headers: { 'Accept': 'application/vnd.github+json' }
      })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
        .then(function (data) {
          var latest = String((data && data.tag_name) || '').replace(/^v/, '');
          var cur = parseSemver(currentVersion);
          var lat = parseSemver(latest);
          if (!cur || !lat) throw new Error('parse');
          statusEl.textContent = '';
          if (semverGt(lat, cur)) {
            var badge = document.createElement('span');
            badge.className = 'templates-badge is-draft';
            badge.textContent = labels.available + ' (v' + latest + ')';
            statusEl.appendChild(badge);
            var href = (data && typeof data.html_url === 'string' && data.html_url.indexOf('https://') === 0)
              ? data.html_url
              : 'https://github.com/worldbank/metadata-editor/releases';
            var a = document.createElement('a');
            a.href = href;
            a.target = '_blank';
            a.rel = 'noopener';
            a.textContent = labels.viewRelease;
            a.style.marginLeft = '8px';
            statusEl.appendChild(a);
          } else {
            var ok = document.createElement('span');
            ok.className = 'templates-badge is-default';
            ok.textContent = labels.upToDate;
            statusEl.appendChild(ok);
          }
        })
        .catch(function () {
          statusEl.textContent = labels.failed;
        })
        .finally(function () {
          checkBtn.disabled = false;
        });
    });
  }
})();
</script>
<?php
$extra_scripts = ob_get_clean();

$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'extra_scripts' => $extra_scripts,
));
?>
