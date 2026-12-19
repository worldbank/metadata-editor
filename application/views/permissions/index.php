<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('manage_permissions'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = !empty($saved_message) ? $saved_message : $this->session->flashdata('message');
$current_role_name = !empty($current_role['name']) ? $current_role['name'] : '';
?>

<a href="<?php echo html_escape(site_url('admin/permissions/roles')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('Manage roles')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title">
      <?php echo html_escape(t('manage_permissions')); ?>
      <?php if ($current_role_name !== ''): ?>
        <span class="templates-badge is-info perms-role-name" style="margin-left: 8px; vertical-align: middle;"><?php echo html_escape($current_role_name); ?></span>
      <?php endif; ?>
    </h1>
    <?php if (!empty($current_role['description'])): ?>
      <p class="projects-sub"><?php echo html_escape($current_role['description']); ?></p>
    <?php endif; ?>
  </div>
  <div class="projects-head-actions">
    <button type="submit" form="permissions-form" class="profile-btn is-primary">
      <?php echo html_escape(t('submit')); ?>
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

<div class="tr-edit-grid">
  <v-card class="page-card schemas-section">
    <div class="page-card-head">
      <h2 class="page-card-title"><?php echo html_escape(t('Roles')); ?></h2>
    </div>
    <nav class="tr-file-list" aria-label="<?php echo html_escape(t('Roles')); ?>">
      <?php foreach ($roles as $role): ?>
        <?php
          $rid = (int) $role['id'];
          $is_active = ($rid === (int) $active_id);
          $is_locked = !empty($role['is_locked']);
        ?>
        <?php if ($is_locked): ?>
          <span class="tr-file-item perms-role-locked" title="System role cannot be edited">
            <span class="mdi mdi-lock-outline tr-file-dot" aria-hidden="true"></span>
            <span><?php echo html_escape($role['name']); ?></span>
          </span>
        <?php else: ?>
          <a class="tr-file-item<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo html_escape(site_url('admin/permissions/manage/' . $rid)); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
            <span class="mdi mdi-shield-account-outline tr-file-dot" aria-hidden="true"></span>
            <span><?php echo html_escape($role['name']); ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </v-card>

  <div>
    <?php echo form_open('', array('id' => 'permissions-form', 'class' => 'perms-groups')); ?>
      <?php $group_idx = 0; ?>
      <?php foreach ($permissions as $resource => $rule): ?>
        <?php
          $group_idx++;
          $group_key = 'perm-group-' . $group_idx;
          $group_perms = isset($rule['permissions']) && is_array($rule['permissions']) ? $rule['permissions'] : array();
          $checked_in_group = 0;
          foreach ($group_perms as $perm) {
              if (isset($post_values[$resource]) && in_array($perm['permission'], $post_values[$resource])) {
                  $checked_in_group++;
              }
          }
          $all_checked = !empty($group_perms) && $checked_in_group === count($group_perms);
        ?>
        <v-card class="page-card schemas-section">
          <div class="page-card-head perms-group-head">
            <div>
              <h2 class="page-card-title"><?php echo html_escape(t($rule['title'])); ?></h2>
              <?php if (!empty($rule['description'])): ?>
                <p class="perms-group-desc"><?php echo html_escape(t($rule['description'])); ?></p>
              <?php endif; ?>
            </div>
            <?php if (!empty($group_perms)): ?>
              <label class="tr-missing-toggle">
                <input type="checkbox" class="perms-group-toggle" data-group="<?php echo html_escape($group_key); ?>" <?php echo $all_checked ? 'checked' : ''; ?>>
                <span>Select all</span>
              </label>
            <?php endif; ?>
          </div>
          <div class="schemas-section-body">
            <div class="users-roles-grid">
              <?php foreach ($group_perms as $perm): ?>
                <?php
                  $perm_val = $perm['permission'];
                  $is_checked = isset($post_values[$resource]) && in_array($perm_val, $post_values[$resource]);
                  $input_id = $resource . '.' . $perm_val;
                ?>
                <label class="users-role-option" for="<?php echo html_escape($input_id); ?>">
                  <input
                    type="checkbox"
                    id="<?php echo html_escape($input_id); ?>"
                    name="resource[<?php echo html_escape($resource); ?>][]"
                    value="<?php echo html_escape($perm_val); ?>"
                    data-group-item="<?php echo html_escape($group_key); ?>"
                    <?php echo $is_checked ? 'checked' : ''; ?>
                  >
                  <span class="users-role-label">
                    <strong><?php echo html_escape($perm_val); ?></strong>
                    <?php if (!empty($perm['description'])): ?>
                      <span class="users-role-desc"><?php echo html_escape($perm['description']); ?></span>
                    <?php endif; ?>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </v-card>
      <?php endforeach; ?>

      <div class="perms-form-footer">
        <button type="submit" class="profile-btn is-primary">
          <?php echo html_escape(t('submit')); ?>
        </button>
      </div>
    <?php echo form_close(); ?>
  </div>
</div>

<?php ob_start(); ?>
<script>
(function () {
  var toggles = Array.prototype.slice.call(document.querySelectorAll('.perms-group-toggle'));
  toggles.forEach(function (toggle) {
    var group = toggle.getAttribute('data-group');
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-group-item="' + group + '"]'));
    function syncToggle() {
      var checked = items.filter(function (cb) { return cb.checked; }).length;
      toggle.checked = items.length > 0 && checked === items.length;
      toggle.indeterminate = checked > 0 && checked < items.length;
    }
    syncToggle();
    toggle.addEventListener('change', function () {
      items.forEach(function (cb) { cb.checked = toggle.checked; });
      toggle.indeterminate = false;
    });
    items.forEach(function (cb) {
      cb.addEventListener('change', syncToggle);
    });
  });
})();
</script>
<?php
$extra_scripts = ob_get_clean();

$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'extra_scripts' => $extra_scripts,
));
?>
