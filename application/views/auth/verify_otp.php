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

$this->load->view('auth/_shell_start', array(
    'page_title' => t('verify_otp'),
    'frame_bust' => true,
));
?>

<h1 class="auth-title is-standalone"><?php echo html_escape(t('verification_code')); ?></h1>

<?php if ($reason !== ''): ?>
  <div class="schemas-note is-warning" role="status"><?php echo $reason; ?></div>
<?php endif; ?>

<?php if ($err_msg !== ''): ?>
  <div class="schemas-note is-error" role="alert"><?php echo $err_msg; ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
  <div class="schemas-note is-info" role="status"><?php echo $message; ?></div>
<?php endif; ?>

<form method="post" class="profile-form" autocomplete="off">
  <div class="profile-field">
    <label for="code"><?php echo html_escape(t('verification_code')); ?></label>
    <input
      class="profile-input auth-otp-input"
      name="code"
      type="text"
      inputmode="numeric"
      autocomplete="one-time-code"
      maxlength="10"
      id="code"
      value=""
      required
    >
  </div>

  <button type="submit" name="submit" value="<?php echo html_escape(t('submit')); ?>" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('submit')); ?>
  </button>
</form>

<div class="auth-links">
  <a class="auth-link" href="<?php echo html_escape(site_url('auth/send_otp_code')); ?>"><?php echo html_escape(t('send_me_new_code')); ?></a>
</div>

<script type="text/javascript">
  (function () {
    var el = document.getElementById('code');
    if (el) {
      el.focus();
    }
  })();
</script>

<?php $this->load->view('auth/_shell_end'); ?>
