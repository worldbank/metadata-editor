<?php
$error = (string) $this->session->flashdata('error');
$message = (string) $this->session->flashdata('message');

$first_attr = is_array($first_name)
    ? array_merge($first_name, array('class' => 'profile-input', 'autocomplete' => 'given-name', 'required' => 'required'))
    : $first_name;
$last_attr = is_array($last_name)
    ? array_merge($last_name, array('class' => 'profile-input', 'autocomplete' => 'family-name', 'required' => 'required'))
    : $last_name;
$email_attr = is_array($email)
    ? array_merge($email, array('type' => 'email', 'class' => 'profile-input', 'autocomplete' => 'email', 'required' => 'required'))
    : $email;
$password_attr = is_array($password)
    ? array_merge($password, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'value' => '', 'required' => 'required'))
    : $password;
$confirm_attr = is_array($password_confirm)
    ? array_merge($password_confirm, array('class' => 'profile-input', 'autocomplete' => 'new-password', 'value' => '', 'required' => 'required'))
    : $password_confirm;

$this->load->view('auth/_shell_start', array(
    'page_title' => t('user_registration'),
    'wide' => true,
));
?>

<h1 class="auth-title is-standalone"><?php echo html_escape(t('user_registration')); ?></h1>

<?php if (validation_errors()): ?>
  <div class="schemas-note is-error" role="alert"><?php echo validation_errors(); ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
  <div class="schemas-note is-info" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<?php echo form_open(site_url('auth/register'), array('class' => 'profile-form register', 'autocomplete' => 'off')); ?>
  <input type="hidden" name="<?php echo html_escape($csrf['keys']['name']); ?>" value="<?php echo html_escape($csrf['name']); ?>" />
  <input type="hidden" name="<?php echo html_escape($csrf['keys']['value']); ?>" value="<?php echo html_escape($csrf['value']); ?>" />

  <div class="profile-form-grid">
    <div class="profile-field">
      <label for="first_name"><?php echo html_escape(t('first_name')); ?> <span class="profile-required">*</span></label>
      <?php echo form_input($first_attr); ?>
    </div>

    <div class="profile-field">
      <label for="last_name"><?php echo html_escape(t('last_name')); ?> <span class="profile-required">*</span></label>
      <?php echo form_input($last_attr); ?>
    </div>
  </div>

  <div class="profile-field">
    <label for="email"><?php echo html_escape(t('email')); ?> <span class="profile-required">*</span></label>
    <?php echo form_input($email_attr); ?>
  </div>

  <div class="profile-field">
    <label for="password"><?php echo html_escape(t('password')); ?> <span class="profile-required">*</span></label>
    <?php echo form_input($password_attr); ?>
  </div>

  <div class="profile-field">
    <label for="password_confirm"><?php echo html_escape(t('password_confirmation')); ?> <span class="profile-required">*</span></label>
    <?php echo form_input($confirm_attr); ?>
  </div>

  <?php if (!empty($captcha_question)): ?>
  <div class="captcha_container">
    <?php echo $captcha_question; ?>
  </div>
  <?php endif; ?>

  <button type="submit" name="submit" value="<?php echo html_escape(t('register')); ?>" class="profile-btn is-primary auth-btn-block">
    <?php echo html_escape(t('register')); ?>
  </button>
<?php echo form_close(); ?>

<div class="auth-links">
  <a class="auth-link" href="<?php echo html_escape(site_url('auth/login')); ?>"><?php echo html_escape(t('back_to_login')); ?></a>
</div>

<?php $this->load->view('auth/_shell_end'); ?>
