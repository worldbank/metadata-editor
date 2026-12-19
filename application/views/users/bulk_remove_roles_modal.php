<?php if (validation_errors()): ?>
  <div class="schemas-note is-error users-form-note" role="alert">
    <?php echo validation_errors('<div>', '</div>'); ?>
  </div>
<?php endif; ?>

<?php $error = $this->session->flashdata('error'); ?>
<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php $message = $this->session->flashdata('message'); ?>
<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<p class="users-modal-sub">
  Remove roles from <strong><?php echo count($users); ?></strong> selected user<?php echo count($users) !== 1 ? 's' : ''; ?>.
</p>

<?php
$all_roles = array();
$role_counts = array();
foreach ($user_roles as $uid => $roles) {
    foreach ($roles as $role) {
        $rid = (int) $role['role_id'];
        if (!isset($all_roles[$rid])) {
            $all_roles[$rid] = $role;
            $role_counts[$rid] = 0;
        }
        $role_counts[$rid]++;
    }
}
?>

<?php echo form_open('admin/users/process_bulk_remove_roles', array('id' => 'bulkRoleRemovalForm', 'class' => 'profile-form')); ?>
  <input type="hidden" name="user_ids" value="<?php echo html_escape($user_ids); ?>">
  <?php if (empty($all_roles)): ?>
    <div class="schemas-note is-info" role="status">
      <span class="mdi mdi-information-outline" aria-hidden="true"></span>
      <span>None of the selected users have any assignable roles.</span>
    </div>
  <?php else: ?>
    <div class="users-role-list">
      <?php foreach ($all_roles as $rid => $role): ?>
        <label class="users-role-option">
          <input type="checkbox" name="role_ids[]" value="<?php echo $rid; ?>">
          <span class="users-role-label">
            <strong><?php echo html_escape($role['name']); ?></strong>
            <?php if (!empty($role['description'])): ?>
              <span class="users-role-desc"><?php echo html_escape($role['description']); ?></span>
            <?php endif; ?>
            <span class="users-role-count">
              <?php echo (int) $role_counts[$rid]; ?> of <?php echo count($users); ?> selected users
            </span>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php echo form_close(); ?>
