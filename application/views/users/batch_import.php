<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('batch_import_users'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
$csv_value = get_form_value('csv', isset($csv) ? $csv : '');
$sep_value = get_form_value('sep', isset($sep) ? $sep : ',');
?>

<a href="<?php echo html_escape(site_url('admin/users')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('back_to_users')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('batch_import_users')); ?></h1>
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

<v-card class="page-card schemas-section users-form-card">
  <div class="schemas-section-body">
    <?php echo form_open('admin/users/batch_import', array('class' => 'profile-form')); ?>
      <div class="profile-field">
        <label for="csv"><?php echo html_escape(t('csv_file_content')); ?> <span class="profile-required">*</span></label>
        <textarea class="tr-textarea" name="csv" id="csv" rows="16"><?php echo html_escape($csv_value); ?></textarea>
      </div>

      <div class="profile-field" style="max-width: 140px;">
        <label for="sep"><?php echo html_escape(t('field_seperator')); ?> <span class="profile-required">*</span></label>
        <input class="profile-input" name="sep" type="text" id="sep" maxlength="5" value="<?php echo html_escape($sep_value); ?>">
      </div>

      <div class="profile-form-actions">
        <button type="submit" name="submit" value="1" class="profile-btn is-primary">
          <?php echo html_escape(t('batch_import')); ?>
        </button>
        <a href="<?php echo html_escape(site_url('admin/users')); ?>" class="profile-btn">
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
