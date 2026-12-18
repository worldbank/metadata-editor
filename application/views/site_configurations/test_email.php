<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('test_email_configurations'),
    'active' => 'configurations',
));

$user_agents = array(
    'CodeIgniter' => 'Default',
    'PHPMailer' => 'PHPMailer',
);
?>

<a href="<?php echo html_escape(site_url('admin/configurations')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('site_configurations')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title">Test email configurations</h1>
  </div>
</div>

<v-card class="page-card schemas-section users-form-card">
  <div class="schemas-section-body">
    <form method="post" id="email-form" class="profile-form" autocomplete="off">
      <div class="profile-form-grid">
        <div class="profile-field">
          <label for="smtp-host">SMTP host</label>
          <input type="text" class="profile-input" name="smtp_host" id="smtp-host" value="<?php echo html_escape(set_value('smtp_host', $smtp_host, false)); ?>" placeholder="e.g. smtp.example.com">
        </div>
        <div class="profile-field">
          <label for="smtp-port">Port</label>
          <input type="number" class="profile-input" name="smtp_port" id="smtp-port" value="<?php echo html_escape(set_value('smtp_port', $smtp_port, false)); ?>" placeholder="587">
        </div>
        <div class="profile-field">
          <label for="useragent">Email library</label>
          <?php echo form_dropdown('useragent', $user_agents, $useragent, 'id="useragent" class="profile-input"'); ?>
          <p class="cfg-note">Email engine/library to use for sending out emails.</p>
        </div>
        <div class="profile-field">
          <label>SMTP authentication</label>
          <div class="users-radio-group">
            <label class="users-radio-option" for="smtp_auth">
              <?php echo form_checkbox('smtp_auth', 'true', (bool) $smtp_auth, array('id' => 'smtp_auth')); ?>
              <span>Use SMTP authentication</span>
            </label>
          </div>
        </div>
      </div>

      <div class="profile-field">
        <label>Secure connection</label>
        <div class="users-radio-group">
          <label class="users-radio-option" for="smtp_secure_none">
            <input type="radio" name="smtp_crypto" id="smtp_secure_none" value=""<?php echo $smtp_crypto == '' ? ' checked' : ''; ?>>
            <span>None</span>
          </label>
          <label class="users-radio-option" for="smtp_secure_tls">
            <input type="radio" name="smtp_crypto" id="smtp_secure_tls" value="tls"<?php echo $smtp_crypto == 'tls' ? ' checked' : ''; ?>>
            <span>TLS</span>
          </label>
          <label class="users-radio-option" for="smtp_secure_ssl">
            <input type="radio" name="smtp_crypto" id="smtp_secure_ssl" value="ssl"<?php echo $smtp_crypto == 'ssl' ? ' checked' : ''; ?>>
            <span>SSL</span>
          </label>
        </div>
      </div>

      <div class="users-form-divider"></div>

      <div class="profile-form-grid">
        <div class="profile-field">
          <label for="smtp_user">Username / Email</label>
          <input type="email" class="profile-input" name="smtp_user" id="smtp_user" value="<?php echo html_escape(set_value('smtp_user', $smtp_user, false)); ?>" placeholder="Email">
        </div>
        <div class="profile-field">
          <label for="smtp_pass">Password</label>
          <input type="password" class="profile-input" name="smtp_pass" id="smtp_pass" autocomplete="new-password" value="" placeholder="Leave empty to use config/email.php">
        </div>
        <div class="profile-field">
          <label for="mail_from">Email from</label>
          <input type="email" class="profile-input" name="mail_from" id="mail_from" value="<?php echo html_escape(set_value('mail_from', $mail_from, false)); ?>" placeholder="Leave empty if same as Username/Email">
        </div>
        <div class="profile-field">
          <label for="email_to">Email to</label>
          <input type="email" class="profile-input" name="mail_to" id="email_to" placeholder="Recipient email address">
        </div>
      </div>

      <div class="profile-form-actions">
        <button type="button" id="btn_submit" class="profile-btn is-primary">
          <span class="mdi mdi-send-outline" aria-hidden="true"></span>
          <span>Send email</span>
        </button>
        <a href="<?php echo html_escape(site_url('admin/configurations')); ?>" class="profile-btn">
          <?php echo html_escape(t('cancel')); ?>
        </a>
      </div>
    </form>

    <pre class="dash-pre cfg-email-output" id="email_output" style="display: none;"></pre>
  </div>
</v-card>

<?php ob_start(); ?>
<script>
(function () {
  var btn = document.getElementById('btn_submit');
  var form = document.getElementById('email-form');
  var output = document.getElementById('email_output');
  var sendUrl = <?php echo json_encode(site_url('admin/configurations/send_test_email'), JSON_HEX_TAG); ?>;

  if (!btn || !form || !output) return;

  btn.addEventListener('click', function () {
    btn.disabled = true;
    output.style.display = 'block';
    output.textContent = 'Sending...';

    fetch(sendUrl, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin'
    })
      .then(function (r) { return r.text(); })
      .then(function (text) {
        output.textContent = text;
      })
      .catch(function () {
        output.textContent = 'Request failed.';
      })
      .finally(function () {
        btn.disabled = false;
      });
  });
})();
</script>
<?php
$extra_scripts = ob_get_clean();

$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'extra_scripts' => $extra_scripts,
));
?>
