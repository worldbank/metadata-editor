<?php
$is_popup = !empty($popup_mode);
$reason = (string) $this->session->flashdata('reason');
$admin_name = isset($local_admin_name) && $local_admin_name !== '' ? $local_admin_name : t('local_administrator');

$this->load->view('auth/_shell_start', array(
    'page_title' => t('login'),
    'popup_mode' => $is_popup,
    'frame_bust' => true,
));
?>

<h1 class="auth-title"><?php echo html_escape(t('log_in')); ?></h1>
<p class="auth-sub"><?php echo html_escape(t('local_mode_login_message')); ?></p>

<?php if ($reason !== ''): ?>
  <div class="schemas-note is-warning" role="status"><?php echo $reason; ?></div>
<?php endif; ?>

<?php if (!empty($error)): ?>
  <div class="schemas-note is-error" role="alert"><?php echo $error; ?></div>
<?php endif; ?>

<?php if (!empty($message)): ?>
  <div class="schemas-note is-info" role="status"><?php echo $message; ?></div>
<?php endif; ?>

<div class="auth-account-pill">
  <span class="mdi mdi-account-circle-outline" aria-hidden="true"></span>
  <span><?php echo html_escape($admin_name); ?></span>
</div>

<p class="auth-sub"><?php echo html_escape(t('local_mode_no_password_required')); ?></p>

<form method="post" class="profile-form" autocomplete="off">
  <input type="hidden" name="zero_auth_login" value="1">
  <?php if ($is_popup): ?>
    <input type="hidden" name="mode" value="popup">
  <?php endif; ?>
  <button type="submit" name="submit" value="<?php echo html_escape(t('login')); ?>" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('login')); ?>
  </button>
</form>

<?php $this->load->view('auth/_shell_end'); ?>
