<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('Edit role'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
$role_val = set_value('role', isset($name) ? $name : '', false);
$desc_val = set_value('description', isset($description) ? $description : '', false);
$weight_val = set_value('weight', isset($weight) ? $weight : '', false);
?>

<a href="<?php echo html_escape(site_url('admin/permissions/roles')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('Manage roles')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('Edit role')); ?></h1>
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

<v-card class="page-card schemas-section profile-edit-card">
  <div class="schemas-section-body">
    <?php echo form_open(current_url(), array('class' => 'profile-form', 'autocomplete' => 'off')); ?>
      <div class="profile-form-grid">
        <div class="profile-field">
          <label for="role"><?php echo html_escape(t('Role name')); ?> <span class="profile-required">*</span></label>
          <input class="profile-input" name="role" type="text" id="role" maxlength="100" required value="<?php echo html_escape($role_val); ?>">
        </div>
        <div class="profile-field">
          <label for="weight"><?php echo html_escape(t('weight')); ?></label>
          <input class="profile-input" name="weight" type="text" id="weight" maxlength="3" inputmode="numeric" value="<?php echo html_escape($weight_val); ?>">
        </div>
      </div>

      <div class="profile-field">
        <label for="description"><?php echo html_escape(t('description')); ?></label>
        <textarea class="tr-textarea" name="description" id="description" maxlength="255" rows="3"><?php echo html_escape($desc_val); ?></textarea>
      </div>

      <div class="profile-form-actions">
        <button type="submit" name="submit" value="1" class="profile-btn is-primary">
          <?php echo html_escape(t('update')); ?>
        </button>
        <a href="<?php echo html_escape(site_url('admin/permissions/roles')); ?>" class="profile-btn">
          <?php echo html_escape(t('cancel')); ?>
        </a>
      </div>
    <?php echo form_close(); ?>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
