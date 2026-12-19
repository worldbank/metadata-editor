<?php
$this->load->view('auth/_shell_start', array(
    'page_title' => t('user_account_activation'),
    'centered' => true,
));
?>

<?php if (!empty($success)): ?>
  <div class="auth-status-icon is-success" aria-hidden="true">
    <span class="mdi mdi-check-circle-outline"></span>
  </div>
  <h1 class="auth-title"><?php echo html_escape(t('account_activation_successful')); ?></h1>
  <p class="auth-sub"><?php echo html_escape(t('user_account_activated')); ?></p>
  <div class="auth-status-actions">
    <a class="profile-btn is-primary" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('click_here_to_login')); ?></a>
  </div>
<?php endif; ?>

<?php if (!empty($failed)): ?>
  <div class="auth-status-icon is-error" aria-hidden="true">
    <span class="mdi mdi-alert-circle-outline"></span>
  </div>
  <h1 class="auth-title"><?php echo html_escape(t('account_activation_failed')); ?></h1>
  <p class="auth-sub">
    <?php echo html_escape(t('user_account_not_activated')); ?>.
    <?php echo sprintf(t('try_reset_password'), anchor('auth/forgot_password', t('forgot_password'), 'class="auth-link"')); ?>.
  </p>
  <div class="auth-status-actions">
    <a class="profile-btn" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('back_to_login')); ?></a>
  </div>
<?php endif; ?>

<?php $this->load->view('auth/_shell_end'); ?>
