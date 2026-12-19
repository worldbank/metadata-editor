<?php
$this->load->view('auth/_shell_start', array(
    'page_title' => t('forgot_password'),
    'centered' => true,
));
?>

<div class="auth-status-icon is-info" aria-hidden="true">
  <span class="mdi mdi-email-check-outline"></span>
</div>

<h1 class="auth-title"><?php echo html_escape(t('forgot_password')); ?></h1>
<p class="auth-sub"><?php echo html_escape(t('message_sent_to_your_email')); ?></p>

<div class="auth-status-actions">
  <a class="profile-btn is-primary" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('back_to_login')); ?></a>
</div>

<?php $this->load->view('auth/_shell_end'); ?>
