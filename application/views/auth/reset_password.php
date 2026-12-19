<?php
$error = (string) $this->session->flashdata('error');
$message = (string) $this->session->flashdata('message');
$new_attr = is_array($new_password)
    ? array_merge($new_password, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'required' => 'required'))
    : $new_password;
$confirm_attr = is_array($new_password_confirm)
    ? array_merge($new_password_confirm, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'required' => 'required'))
    : $new_password_confirm;

$this->load->view('auth/_shell_start', array(
    'page_title' => t('reset_password'),
));
?>

<h1 class="auth-title is-standalone"><?php echo html_escape(t('reset_password')); ?></h1>

<?php if (validation_errors()): ?>
  <div class="schemas-note is-error" role="alert"><?php echo validation_errors(); ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
  <div class="schemas-note is-info" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<form method="post" autocomplete="off" class="profile-form">
  <div class="profile-field">
    <label for="new"><?php echo html_escape(t('new_password')); ?> <span class="profile-required">*</span></label>
    <?php echo form_input($new_attr); ?>
  </div>

  <div class="profile-field">
    <label for="new_confirm"><?php echo html_escape(t('confirm_new_password')); ?> <span class="profile-required">*</span></label>
    <?php echo form_input($confirm_attr); ?>
  </div>

  <button type="submit" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('submit')); ?>
  </button>
<?php echo form_close(); ?>

<div class="auth-links">
  <a class="auth-link" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('back_to_login')); ?></a>
</div>

<script type="text/javascript">
  (function () {
    var el = document.getElementById('new');
    if (el) {
      el.focus();
    }
  })();
</script>

<?php $this->load->view('auth/_shell_end'); ?>
