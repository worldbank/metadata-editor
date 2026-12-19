<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('Manage roles'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
?>

<a href="<?php echo html_escape(site_url('admin/users')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('users')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('Manage roles')); ?></h1>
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

<v-card class="page-card projects-card" style="margin-bottom: 16px;">
  <div class="projects-table-wrap">
    <table class="table page-table projects-table codelists-table">
      <thead>
        <tr>
          <th><?php echo html_escape(t('Role')); ?></th>
          <th><?php echo html_escape(t('Description')); ?></th>
          <th class="tr-actions-cell"><?php echo html_escape(t('actions')); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($roles as $role): ?>
          <?php $rid = (int) $role['id']; ?>
          <?php $is_locked = !empty($role['is_locked']); ?>
          <tr>
            <td>
              <span class="perms-role-name"><?php echo html_escape($role['name']); ?></span>
              <?php if ($is_locked): ?>
                <span class="templates-badge" style="margin-left: 6px;">
                  <span class="mdi mdi-lock-outline" aria-hidden="true" style="font-size: 12px; margin-right: 2px;"></span>System
                </span>
              <?php endif; ?>
            </td>
            <td>
              <?php echo isset($role['description']) && $role['description'] !== '' ? html_escape($role['description']) : '<span class="projects-not-shared">&mdash;</span>'; ?>
            </td>
            <td class="tr-actions-cell">
              <?php if (!$is_locked): ?>
                <a href="<?php echo html_escape(site_url('admin/permissions/manage/' . $rid)); ?>" class="profile-btn">
                  <?php echo html_escape(t('permissions')); ?>
                </a>
                <a href="<?php echo html_escape(site_url('admin/permissions/edit_role/' . $rid)); ?>" class="profile-btn">
                  <?php echo html_escape(t('edit')); ?>
                </a>
                <a href="<?php echo html_escape(site_url('admin/permissions/delete_role/' . $rid)); ?>" class="profile-btn is-danger">
                  <?php echo html_escape(t('delete')); ?>
                </a>
              <?php else: ?>
                <span class="projects-not-shared">&mdash;</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</v-card>

<v-card class="page-card schemas-section">
  <div class="page-card-head">
    <h2 class="page-card-title"><?php echo html_escape(t('Create a new role')); ?></h2>
  </div>
  <div class="schemas-section-body">
    <?php echo form_open(site_url('admin/permissions/create_role'), array('class' => 'tr-create-form', 'autocomplete' => 'off')); ?>
      <input
        type="text"
        name="role"
        id="user_role"
        class="profile-input"
        placeholder="Role/Group name"
        maxlength="100"
        required
        aria-label="<?php echo html_escape(t('Role')); ?>"
      >
      <input
        type="text"
        name="description"
        id="description"
        class="profile-input perms-create-desc"
        placeholder="Short description"
        maxlength="255"
        aria-label="<?php echo html_escape(t('Description')); ?>"
      >
      <button type="submit" class="profile-btn is-primary">
        <span class="mdi mdi-plus" aria-hidden="true"></span>
        <span><?php echo html_escape(t('Create a new role')); ?></span>
      </button>
    <?php echo form_close(); ?>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
