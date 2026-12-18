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
$provider_name = !empty($oidc_provider_name) ? $oidc_provider_name : 'Login with OIDC';
$provider_icon = !empty($oidc_provider_icon) ? $oidc_provider_icon : '';
$privacy = (string) t('site_login_privacy_terms');
if ($privacy === 'site_login_privacy_terms') {
    $privacy = '';
}
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$this->load->view('auth/_shell_start', array(
    'page_title' => t('login'),
    'popup_mode' => $is_popup,
    'frame_bust' => true,
    'include_jquery' => true,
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

<div id="oidc-error" class="schemas-note is-error" role="alert" style="display: none;"></div>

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
  <button type="button" id="oidc-login-btn" class="profile-btn auth-btn-block auth-oidc-btn">
    <?php if ($provider_icon !== ''): ?>
      <img src="<?php echo html_escape($provider_icon); ?>" alt="">
    <?php endif; ?>
    <span id="oidc-login-label"><?php echo html_escape($provider_name); ?></span>
  </button>
<?php endif; ?>

<?php if ($show_default && !$is_popup && $can_register): ?>
  <div class="auth-links">
    <a class="auth-link" href="<?php echo html_escape(site_url('auth/register')); ?>"><?php echo html_escape(t('register')); ?></a>
  </div>
<?php endif; ?>

<script type="text/javascript">
$(function () {
  <?php if (isset($email) && isset($email['id'])): ?>
  var $email = $('#email');
  if ($email.length && !$email.val()) {
    $email.focus();
  }
  <?php endif; ?>

  <?php if ($show_oidc): ?>
  var providerName = <?php echo json_encode($provider_name, $json_flags); ?>;
  var authorizeUrl = <?php echo json_encode(site_url('auth/oidc_authorize_api'), $json_flags); ?>;
  var serverPopupMode = <?php echo $is_popup ? 'true' : 'false'; ?>;
  var $btn = $('#oidc-login-btn');
  var $label = $('#oidc-login-label');
  var $error = $('#oidc-error');

  function showOidcError(msg) {
    $error.text(msg).show();
    $btn.prop('disabled', false);
    $label.text(providerName);
  }

  $btn.on('click', function () {
    $error.hide().text('');
    $btn.prop('disabled', true);
    $label.text('Loading...');

    var popupMode = serverPopupMode;
    if (!popupMode) {
      var urlParams = new URLSearchParams(window.location.search);
      popupMode = urlParams.get('mode') === 'popup';
    }
    if (popupMode) {
      sessionStorage.setItem('oidc_popup_mode', 'true');
    }

    $.ajax({
      url: authorizeUrl,
      method: 'GET',
      dataType: 'json',
      success: function (data) {
        if (data && data.auth_url) {
          sessionStorage.setItem('oidc_code_verifier', data.code_verifier);
          sessionStorage.setItem('oidc_state', data.state);
          sessionStorage.setItem('oidc_nonce', data.nonce);
          window.location.href = data.auth_url;
        } else {
          showOidcError((data && data.error) || 'Failed to get authorization URL');
        }
      },
      error: function (xhr) {
        var errorMsg = 'Failed to initiate login';
        try {
          var response = JSON.parse(xhr.responseText);
          errorMsg = response.error || errorMsg;
        } catch (e) {}
        showOidcError(errorMsg);
      }
    });
  });
  <?php endif; ?>
});
</script>

<?php
$this->load->view('auth/_shell_end', array(
    'footer_html' => $is_popup ? '' : $privacy,
));
?>
