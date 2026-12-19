<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : 'Migration Output',
    'active' => 'database_migration',
));
?>

<a href="<?php echo html_escape(site_url('admin/database_migration')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('Database Updates')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(isset($page_title) ? $page_title : 'Migration Output'); ?></h1>
    <p class="projects-sub">
      Target: <code class="dash-code"><?php echo html_escape($version); ?></code>
      <?php if (!empty($before_version) && !empty($after_version)): ?>
        &middot; Version: <code class="dash-code"><?php echo html_escape($before_version); ?></code> &rarr; <code class="dash-code"><?php echo html_escape($after_version); ?></code>
      <?php endif; ?>
    </p>
  </div>
  <div class="projects-head-actions">
    <a href="<?php echo html_escape(site_url('admin/database_migration')); ?>" class="profile-btn is-primary">
      <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
      <span>Return to Migrations</span>
    </a>
  </div>
</div>

<?php if (!empty($migration_success)): ?>
  <div class="schemas-note dash-key-alert is-success" role="status">
    <span class="dash-key-icon" aria-hidden="true">
      <span class="mdi mdi-check-circle-outline" style="font-size: 24px;"></span>
    </span>
    <div class="dash-key-body">
      <div class="dash-key-title">Migration completed successfully</div>
      <?php if (!empty($db_debug_was_enabled)): ?>
        <div class="dash-key-foot">Note: Database debug mode was temporarily disabled during migration.</div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <div class="schemas-note dash-key-alert is-error" role="alert">
    <span class="dash-key-icon" aria-hidden="true">
      <span class="mdi mdi-alert-circle-outline" style="font-size: 24px;"></span>
    </span>
    <div class="dash-key-body">
      <div class="dash-key-title">Migration failed</div>
      <?php if (!empty($error_message)): ?>
        <div class="dash-key-msg"><?php echo html_escape($error_message); ?></div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($migration_output)): ?>
  <v-card class="page-card schemas-section">
    <div class="page-card-head">
      <h2 class="page-card-title">Captured Output</h2>
    </div>
    <div class="dash-card-body" style="padding: 0;">
      <pre class="dash-pre mig-output"><?php echo html_escape($migration_output); ?></pre>
    </div>
  </v-card>
<?php else: ?>
  <div class="schemas-note is-info" role="status">
    <span class="mdi mdi-information-outline" aria-hidden="true"></span>
    <span>No output was captured from the migration.</span>
  </div>
<?php endif; ?>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
