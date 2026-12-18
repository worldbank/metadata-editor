<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('confirm_delete'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
$destination = (string) $this->input->get_post('destination');
?>

<a href="<?php echo html_escape(site_url('admin/permissions/roles')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('Manage roles')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('confirm_delete')); ?></h1>
  </div>
</div>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<v-card class="page-card schemas-section profile-edit-card">
  <div class="schemas-section-body">
    <p class="users-delete-msg"><?php echo html_escape(t('confirm_delete_records')); ?></p>

    <?php if (!empty($role)): ?>
      <ul class="users-delete-list">
        <li>
          <strong><?php echo html_escape($role['name']); ?></strong>
          <?php if (!empty($role['description'])): ?>
            &mdash; <?php echo html_escape($role['description']); ?>
          <?php endif; ?>
        </li>
      </ul>
    <?php endif; ?>

    <?php echo form_open('', array('class' => 'profile-form')); ?>
      <input type="hidden" name="destination" value="<?php echo html_escape($destination); ?>">
      <div class="profile-form-actions">
        <button type="submit" name="submit" value="<?php echo html_escape(t('yes')); ?>" class="profile-btn is-danger">
          <?php echo html_escape(t('yes')); ?>
        </button>
        <button type="submit" name="cancel" value="<?php echo html_escape(t('no')); ?>" class="profile-btn">
          <?php echo html_escape(t('no')); ?>
        </button>
      </div>
    <?php echo form_close(); ?>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
