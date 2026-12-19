<?php
$is_popup = !empty($popup_mode);
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$default_login_url = isset($login_url) && $login_url !== '' ? $login_url : site_url('auth/login');
$default_home_url = isset($home_url) && $home_url !== '' ? $home_url : site_url();
$callback_api = isset($callback_api_url) && $callback_api_url !== '' ? $callback_api_url : site_url('auth/oidc_callback_api');

$this->load->view('auth/_shell_start', array(
    'page_title' => isset($title) && $title !== '' ? $title : t('login'),
    'popup_mode' => $is_popup,
    'centered' => true,
    'include_jquery' => true,
));
?>

<div id="loading">
  <div class="auth-status-icon is-info" aria-hidden="true">
    <span class="mdi mdi-loading mdi-spin"></span>
  </div>
  <h1 class="auth-title">Completing login</h1>
  <p class="auth-sub">Please wait while we verify your session...</p>
</div>

<div id="error" style="display: none;">
  <div class="auth-status-icon is-error" aria-hidden="true">
    <span class="mdi mdi-alert-circle-outline"></span>
  </div>
  <h1 class="auth-title">Authentication failed</h1>
  <p id="error-message" class="auth-sub"></p>
  <div class="auth-status-actions">
    <a id="error-login-link" href="<?php echo html_escape($default_login_url); ?>" class="profile-btn is-primary">Return to login</a>
  </div>
</div>

<div id="success" style="display: none;">
  <div class="auth-status-icon is-success" aria-hidden="true">
    <span class="mdi mdi-check-circle-outline"></span>
  </div>
  <h1 class="auth-title">Login successful</h1>
  <p class="auth-sub">Redirecting...</p>
</div>

<script type="text/javascript">
$(function () {
  var code = <?php echo json_encode(isset($code) ? (string) $code : '', $json_flags); ?>;
  var state = <?php echo json_encode(isset($state) ? (string) $state : '', $json_flags); ?>;
  var error = <?php echo json_encode(isset($error) ? (string) $error : '', $json_flags); ?>;
  var errorDescription = <?php echo json_encode(isset($error_description) ? (string) $error_description : '', $json_flags); ?>;
  var callbackApiUrl = <?php echo json_encode((string) $callback_api, $json_flags); ?>;
  var homeUrl = <?php echo json_encode((string) $default_home_url, $json_flags); ?>;
  var loginUrl = <?php echo json_encode((string) $default_login_url, $json_flags); ?>;
  var popupHomeUrl = <?php echo json_encode(site_url('auth/login_success?mode=popup'), $json_flags); ?>;
  var popupLoginUrl = <?php echo json_encode(site_url('auth/login?mode=popup'), $json_flags); ?>;

  var urlParams = new URLSearchParams(window.location.search);
  var popupMode = urlParams.get('mode') === 'popup';
  if (!popupMode) {
    popupMode = sessionStorage.getItem('oidc_popup_mode') === 'true';
  }
  if (popupMode) {
    homeUrl = popupHomeUrl;
    loginUrl = popupLoginUrl;
    $('#error-login-link').attr('href', loginUrl);
  }

  function showError(msg, redirect) {
    $('#loading').hide();
    $('#error-message').text(msg);
    $('#error').show();
    if (redirect) {
      setTimeout(function () {
        window.location.replace(loginUrl);
      }, 3000);
    }
  }

  function clearPkce() {
    sessionStorage.removeItem('oidc_code_verifier');
    sessionStorage.removeItem('oidc_state');
    sessionStorage.removeItem('oidc_nonce');
  }

  if (error) {
    showError(error + (errorDescription ? ': ' + errorDescription : ''), true);
    return;
  }

  if (!code || !state) {
    showError('Missing authorization code or state parameter.', false);
    return;
  }

  var codeVerifier = sessionStorage.getItem('oidc_code_verifier');
  var storedState = sessionStorage.getItem('oidc_state');
  var nonce = sessionStorage.getItem('oidc_nonce');

  if (state !== storedState) {
    clearPkce();
    showError('Invalid state parameter. Please try again.', false);
    return;
  }

  if (!codeVerifier || !nonce) {
    showError('Session expired. Please try logging in again.', false);
    return;
  }

  $.ajax({
    url: callbackApiUrl,
    method: 'POST',
    dataType: 'json',
    xhrFields: { withCredentials: true },
    data: {
      code: code,
      state: state,
      code_verifier: codeVerifier,
      nonce: nonce
    },
    success: function (data) {
      if (data && data.id_token && data.user) {
        localStorage.setItem('id_token', data.id_token);
        if (data.access_token) {
          localStorage.setItem('access_token', data.access_token);
        }
        localStorage.setItem('user_info', JSON.stringify(data.user));
        clearPkce();
        sessionStorage.removeItem('oidc_popup_mode');

        $('#loading').hide();
        $('#success').show();

        setTimeout(function () {
          window.location.replace(homeUrl);
        }, 1000);
      } else {
        showError((data && data.error) || 'Authentication failed: Invalid response from server.', true);
      }
    },
    error: function (xhr) {
      var errorMsg = 'Failed to complete authentication';
      try {
        var response = JSON.parse(xhr.responseText);
        errorMsg = response.error || errorMsg;
      } catch (e) {
        if (xhr.status === 0) {
          errorMsg = 'Network error. Please check your connection.';
        } else {
          errorMsg = 'Server error: ' + xhr.status;
        }
      }
      clearPkce();
      sessionStorage.removeItem('oidc_popup_mode');
      showError(errorMsg, true);
    }
  });
});
</script>

<?php if ($is_popup): ?>
<script src="<?php echo html_escape(base_url()); ?>vue-app/assets/session_channel.js"></script>
<?php endif; ?>

<?php $this->load->view('auth/_shell_end'); ?>
