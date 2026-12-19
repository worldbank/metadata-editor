<?php
$is_popup = !empty($popup_mode);

$this->load->view('auth/_shell_start', array(
    'page_title' => 'Login Successful',
    'popup_mode' => $is_popup,
    'centered' => true,
));
?>

<div class="auth-status-icon is-success" aria-hidden="true">
  <span class="mdi mdi-check-circle-outline"></span>
</div>

<h1 class="auth-title">You have successfully logged in</h1>
<p class="auth-sub">Your session has been restored.</p>

<?php if ($is_popup): ?>
  <div class="schemas-note is-info" role="status">
    This window will close automatically. If it doesn't, you can safely close it.
  </div>
  <div class="auth-status-actions">
    <button type="button" class="profile-btn is-primary" onclick="closeWindow()">Close window</button>
  </div>
<?php else: ?>
  <div class="auth-status-actions">
    <a class="profile-btn is-primary" href="<?php echo html_escape(site_url()); ?>">Continue</a>
  </div>
<?php endif; ?>

<?php if ($is_popup): ?>
<script src="<?php echo html_escape(base_url()); ?>vue-app/assets/session_channel.js"></script>
<script type="text/javascript">
  (function () {
    var messageSent = false;

    function closeWindow() {
      if (typeof SessionChannel !== 'undefined' && !messageSent) {
        try {
          var sessionChannel = new SessionChannel('session');
          sessionChannel.postMessage({ type: 'sessionRestored', ts: Date.now() });
          messageSent = true;
        } catch (e) {
          console.warn('Could not send SessionChannel message:', e);
        }
      }

      if (window.opener) {
        try {
          window.close();
        } catch (e) {
          console.warn('Could not close window:', e);
        }
      }
    }

    setTimeout(closeWindow, 1500);
    setTimeout(function () {
      if (window.opener && !window.closed) {
        try { window.close(); } catch (e) {}
      }
    }, 2000);
    setTimeout(function () {
      if (window.opener && !window.closed) {
        try { window.close(); } catch (e) {}
      }
    }, 3000);

    window.closeWindow = closeWindow;
  })();
</script>
<?php endif; ?>

<?php $this->load->view('auth/_shell_end'); ?>
