<?php
$is_popup = !empty($popup_mode);
$reason = (string) $this->session->flashdata('reason');
$message = (string) $this->session->flashdata('message');
$err_msg = '';
if (isset($error) && $error !== '') {
    $err_msg = (string) $error;
} else {
    $flash_err = (string) $this->session->flashdata('error');
    if ($flash_err !== '') {
        $err_msg = $flash_err;
    }
}
$show_default = !isset($show_default_login) || $show_default_login;
$show_oidc = !empty($show_oidc_button);
$can_register = $this->config->item('site_user_register') !== 'no' && $this->config->item('site_password_protect') !== 'yes';
$privacy = (string) t('site_login_privacy_terms');
if ($privacy === 'site_login_privacy_terms') {
    $privacy = '';
}

$this->load->view('auth/_shell_start', array(
    'page_title' => t('login'),
    'popup_mode' => $is_popup,
    'frame_bust' => true,
));
?>

<h1 class="auth-title is-standalone"><?php echo html_escape(t('log_in')); ?></h1>

<?php if ($reason !== ''): ?>
  <div class="schemas-note is-warning" role="status"><?php echo $reason; ?></div>
<?php endif; ?>

<?php if ($err_msg !== ''): ?>
  <div class="schemas-note is-error" role="alert"><?php echo $err_msg; ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
  <div class="schemas-note is-info" role="status"><?php echo $message; ?></div>
<?php endif; ?>

<?php if ($show_default): ?>
<form method="post" class="profile-form" autocomplete="on">
  <?php if ($is_popup): ?>
    <input type="hidden" name="mode" value="popup">
  <?php endif; ?>

  <?php if (isset($email)): ?>
  <div class="profile-field">
    <label for="email"><?php echo html_escape(t('email')); ?></label>
    <input
      class="profile-input"
      name="email"
      type="text"
      id="email"
      autocomplete="username"
      value="<?php echo html_escape(isset($email['value']) ? $email['value'] : ''); ?>"
      required
    >
  </div>
  <?php endif; ?>

  <?php if (isset($password)): ?>
  <div class="profile-field">
    <div class="auth-field-head">
      <label for="password"><?php echo html_escape(t('password')); ?></label>
      <?php if (!$is_popup): ?>
        <a class="auth-field-link" href="<?php echo html_escape(site_url('auth/forgot_password')); ?>"><?php echo html_escape(t('forgot_password')); ?></a>
      <?php endif; ?>
    </div>
    <input
      class="profile-input"
      name="password"
      type="password"
      id="password"
      autocomplete="current-password"
      value=""
      required
    >
  </div>
  <?php endif; ?>

  <?php if (!empty($captcha_question)): ?>
  <div class="captcha_container">
    <?php echo $captcha_question; ?>
  </div>
  <?php endif; ?>

  <button type="submit" name="submit" value="<?php echo html_escape(t('login')); ?>" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('login')); ?>
  </button>
</form>
<?php endif; ?>

<?php if ($show_oidc && $show_default): ?>
  <div class="auth-divider"><span><?php echo html_escape(t('or')); ?></span></div>
<?php endif; ?>

<?php if ($show_oidc): ?>
  <?php
  $oidc_login_url = site_url('auth/oidc_login') . ($is_popup ? '?mode=popup' : '');
  $provider_name = !empty($oidc_provider_name) ? $oidc_provider_name : 'Login with OIDC';
  ?>
  <a href="<?php echo html_escape($oidc_login_url); ?>" class="profile-btn auth-btn-block auth-oidc-btn">
    <?php if (!empty($oidc_provider_icon)): ?>
      <img src="<?php echo html_escape($oidc_provider_icon); ?>" alt="">
    <?php endif; ?>
    <span><?php echo html_escape($provider_name); ?></span>
  </a>
<?php endif; ?>

<?php if ($show_default && !$is_popup && $can_register): ?>
  <div class="auth-links">
    <a class="auth-link" href="<?php echo html_escape(site_url('auth/register')); ?>"><?php echo html_escape(t('register')); ?></a>
  </div>
<?php endif; ?>

<script type="text/javascript">
  (function () {
    var el = document.getElementById('email');
    if (el && !el.value) {
      el.focus();
    }
  })();
</script>

<?php
$this->load->view('auth/_shell_end', array(
    'footer_html' => $is_popup ? '' : $privacy,
));
?>
