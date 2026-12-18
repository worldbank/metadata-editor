<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('edit_user_account'),
    'active' => 'users',
));

$error = $this->session->flashdata('error');
$message = $this->session->flashdata('message');
$selected_country = get_form_value('country', isset($country) ? $country : '');
$target_id = isset($user_id) ? (int) $user_id : (int) $this->uri->segment(4);
$form_action_url = site_url('admin/users/edit/' . $target_id);
?>

<a href="<?php echo html_escape(site_url('admin/users')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('back_to_users')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape($page_title); ?></h1>
  </div>
</div>

<?php if (validation_errors()): ?>
  <div class="schemas-note is-error users-form-note" role="alert">
    <?php echo validation_errors('<div>', '</div>'); ?>
  </div>
<?php endif; ?>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<v-card class="page-card schemas-section users-form-card">
  <div class="schemas-section-body">
    <?php echo form_open($form_action_url, array('class' => 'profile-form', 'autocomplete' => 'off')); ?>
      <?php echo form_input($id); ?>

      <div class="profile-form-grid">
        <div class="profile-field">
          <label for="username"><?php echo html_escape(t('username')); ?> <span class="profile-required">*</span></label>
          <?php echo form_input($username); ?>
        </div>
        <div class="profile-field">
          <label for="email"><?php echo html_escape(t('email')); ?> <span class="profile-required">*</span></label>
          <?php echo form_input($email); ?>
        </div>
        <div class="profile-field">
          <label for="first_name"><?php echo html_escape(t('first_name')); ?> <span class="profile-required">*</span></label>
          <?php echo form_input($first_name); ?>
        </div>
        <div class="profile-field">
          <label for="last_name"><?php echo html_escape(t('last_name')); ?> <span class="profile-required">*</span></label>
          <?php echo form_input($last_name); ?>
        </div>
        <div class="profile-field">
          <label for="company"><?php echo html_escape(t('company')); ?></label>
          <?php echo form_input($company); ?>
        </div>
        <div class="profile-field">
          <label for="phone1"><?php echo html_escape(t('phone')); ?></label>
          <?php echo form_input($phone1); ?>
        </div>
        <div class="profile-field">
          <label for="country"><?php echo html_escape(t('country')); ?></label>
          <?php echo form_dropdown('country', $options_country, $selected_country, 'id="country" class="profile-input"'); ?>
        </div>
        <div class="profile-field">
          <label><?php echo html_escape(t('user_account_status')); ?></label>
          <div class="users-radio-group">
            <label class="users-radio-option">
              <?php echo form_radio('active', '1', $active == 1); ?>
              <span><?php echo html_escape(t('user_active')); ?></span>
            </label>
            <label class="users-radio-option">
              <?php echo form_radio('active', '0', $active != 1); ?>
              <span><?php echo html_escape(t('user_blocked')); ?></span>
            </label>
          </div>
        </div>
      </div>

      <div class="users-form-divider"></div>

      <div>
        <p class="users-form-hint"><?php echo html_escape(t('leave_password_blank')); ?></p>
        <div class="profile-form-grid">
          <div class="profile-field">
            <label for="password"><?php echo html_escape(t('password')); ?></label>
            <?php echo form_input($password); ?>
          </div>
          <div class="profile-field">
            <label for="password_confirm"><?php echo html_escape(t('password_confirmation')); ?></label>
            <?php echo form_input($password_confirm); ?>
          </div>
        </div>
      </div>

      <div class="users-form-divider"></div>

      <div class="profile-field">
        <label><?php echo html_escape(t('User roles')); ?></label>
        <div class="users-roles-grid">
          <?php foreach ($roles as $role): ?>
            <?php $role_selected = isset($user_role) && is_array($user_role) && in_array($role['id'], $user_role); ?>
            <label class="users-role-option">
              <input type="checkbox" name="role[]" value="<?php echo (int) $role['id']; ?>" <?php echo $role_selected ? 'checked' : ''; ?>>
              <span class="users-role-label">
                <strong><?php echo html_escape(t($role['name'])); ?></strong>
                <?php if (!empty($role['description'])): ?>
                  <span class="users-role-desc"><?php echo html_escape($role['description']); ?></span>
                <?php endif; ?>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="profile-form-actions">
        <button type="submit" name="submit" value="1" class="profile-btn is-primary">
          <?php echo html_escape(t('update')); ?>
        </button>
        <a href="<?php echo html_escape(site_url('admin/users')); ?>" class="profile-btn">
          <?php echo html_escape(t('cancel')); ?>
        </a>
      </div>
    <?php echo form_close(); ?>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
