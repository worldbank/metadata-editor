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
  Assign roles to <strong><?php echo count($users); ?></strong> selected user<?php echo count($users) !== 1 ? 's' : ''; ?>. Existing roles are kept.
</p>

<?php echo form_open('admin/users/process_bulk_assign_roles', array('id' => 'bulkRoleForm', 'class' => 'profile-form')); ?>
  <input type="hidden" name="user_ids" value="<?php echo html_escape($user_ids); ?>">
  <div class="users-role-list">
    <?php foreach ($roles as $role): ?>
      <label class="users-role-option">
        <input type="checkbox" name="role_ids[]" value="<?php echo (int) $role['id']; ?>">
        <span class="users-role-label">
          <strong><?php echo html_escape($role['name']); ?></strong>
          <?php if (!empty($role['description'])): ?>
            <span class="users-role-desc"><?php echo html_escape($role['description']); ?></span>
          <?php endif; ?>
        </span>
      </label>
    <?php endforeach; ?>
  </div>
<?php echo form_close(); ?>
