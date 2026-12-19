<?php
$reason = (string) $this->session->flashdata('reason');
$message = (string) $this->session->flashdata('message');
$err_msg = '';
if (isset($error) && $error !== '') {
    $err_msg = (string) $error;
} elseif (validation_errors()) {
    $err_msg = (string) validation_errors();
} else {
    $flash_err = (string) $this->session->flashdata('error');
    if ($flash_err !== '') {
        $err_msg = $flash_err;
    }
}
$email_attr = is_array($email)
    ? array_merge($email, array('type' => 'email', 'class' => 'profile-input', 'autocomplete' => 'email', 'required' => 'required'))
    : $email;

$this->load->view('auth/_shell_start', array(
    'page_title' => t('forgot_password'),
));
?>

<h1 class="auth-title"><?php echo html_escape(t('forgot_password')); ?></h1>
<p class="auth-sub"><?php echo html_escape(t('enter_email_to_reset_password')); ?></p>

<?php if ($reason !== ''): ?>
  <div class="schemas-note is-warning" role="status"><?php echo $reason; ?></div>
<?php endif; ?>

<?php if ($err_msg !== ''): ?>
  <div class="schemas-note is-error" role="alert"><?php echo $err_msg; ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
  <div class="schemas-note is-info" role="status"><?php echo $message; ?></div>
<?php endif; ?>

<form method="post" class="profile-form" autocomplete="on">
  <div class="profile-field">
    <label for="email"><?php echo html_escape(t('email')); ?></label>
    <?php echo form_input($email_attr); ?>
  </div>

  <button type="submit" name="submit" value="<?php echo html_escape(t('submit')); ?>" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('submit')); ?>
  </button>
<?php echo form_close(); ?>

<div class="auth-links">
  <a class="auth-link" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('back_to_login')); ?></a>
</div>

<script type="text/javascript">
  (function () {
    var el = document.getElementById('email');
    if (el && !el.value) {
      el.focus();
    }
  })();
</script>

<?php $this->load->view('auth/_shell_end'); ?>
