<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : 'Database Migrations',
    'active' => 'database_migration',
));

$message = $this->session->flashdata('message');
$error = $this->session->flashdata('error');
$migrations = isset($available_migrations) && is_array($available_migrations) ? $available_migrations : array();
$current = isset($current_version) ? (string) $current_version : '0';

$pending_count = 0;
foreach ($migrations as $m) {
    if ((int) $m['version'] > (int) $current) {
        $pending_count++;
    }
}
$latest_example = !empty($migrations) ? $migrations[count($migrations) - 1]['version'] : 'YYYYMMDDHHIISS';
?>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('Database Updates')); ?></h1>
  </div>
  <?php if (!empty($migrations)): ?>
    <div class="projects-head-actions">
      <?php if (!empty($migration_enabled) && $pending_count > 0): ?>
        <a
          href="<?php echo html_escape(site_url('admin/database_migration/run/latest')); ?>"
          class="profile-btn is-primary"
          data-mig-action="latest"
        >
          <span class="mdi mdi-play" aria-hidden="true"></span>
          <span>Migrate to Latest</span>
        </a>
      <?php elseif (empty($migration_enabled)): ?>
        <button type="button" class="profile-btn" disabled>Migrations Disabled</button>
      <?php else: ?>
        <button type="button" class="profile-btn" disabled>Up to Date</button>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if (empty($migration_enabled)): ?>
  <div class="schemas-note dash-key-alert is-warning" role="alert">
    <span class="dash-key-icon" aria-hidden="true">
      <span class="mdi mdi-alert-outline" style="font-size: 24px;"></span>
    </span>
    <div class="dash-key-body">
      <div class="dash-key-title">Migrations are currently disabled</div>
      <div class="dash-key-msg">To enable migrations, edit <code class="dash-code">application/config/migration.php</code> and set:</div>
      <pre class="dash-pre mig-code-inline">$config['migration_enabled'] = TRUE;</pre>
      <div class="dash-key-foot"><strong>Important:</strong> Re-disable migrations after running them for security.</div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($db_debug_enabled)): ?>
  <div class="schemas-note dash-key-alert is-warning" role="alert">
    <span class="dash-key-icon" aria-hidden="true">
      <span class="mdi mdi-shield-alert-outline" style="font-size: 24px;"></span>
    </span>
    <div class="dash-key-body">
      <div class="dash-key-title">Security warning: Database debug mode is enabled</div>
      <div class="dash-key-msg">Database debug mode can expose sensitive information in error messages during migrations. It will be automatically disabled during execution, but for production environments you should permanently disable it:</div>
      <pre class="dash-pre mig-code-inline">// In application/config/database.php
$db['default']['db_debug'] = FALSE;</pre>
    </div>
  </div>
<?php endif; ?>

<div class="dash-grid-2">
  <v-card class="page-card schemas-section">
    <div class="page-card-head">
      <h2 class="page-card-title">Current Database Version</h2>
      <?php if ($pending_count > 0): ?>
        <span class="templates-badge is-draft"><?php echo $pending_count; ?> pending</span>
      <?php else: ?>
        <span class="templates-badge is-default">Up to date</span>
      <?php endif; ?>
    </div>
    <div class="dash-card-body">
      <div class="mig-version-val">
        <?php if ($current && $current !== '0'): ?>
          <code class="dash-code mig-version-code"><?php echo html_escape($current); ?></code>
        <?php else: ?>
          <span>No migrations run yet</span>
        <?php endif; ?>
      </div>
      <p class="cfg-note">The stored version is a watermark: all migrations up to and including this version are considered applied.</p>
    </div>
  </v-card>

  <v-card class="page-card schemas-section">
    <div class="page-card-head">
      <h2 class="page-card-title">Manual Upgrades</h2>
    </div>
    <div class="dash-card-body">
      <p class="mig-info-text">
        If you applied database changes outside this tool (direct SQL, DBA scripts, etc.), use <strong>Mark as applied</strong> to update the tracked version without running any SQL.
      </p>
      <p class="cfg-note">
        <strong>Mark as applied</strong> sets the watermark through the selected migration and all prior ones. <strong>Unmark</strong> lowers the watermark so the selected migration and all later ones become pending again. Neither changes schema or data.
      </p>
    </div>
  </v-card>
</div>

<v-card class="page-card schemas-section">
  <div class="page-card-head">
    <h2 class="page-card-title">Available Migrations</h2>
    <span class="dash-card-meta"><?php echo count($migrations); ?> total</span>
  </div>

  <?php if (empty($migrations)): ?>
    <div class="dash-card-body">
      <p class="mig-info-text" style="margin: 0;">No migration files found in <code class="dash-code">application/migrations/</code>.</p>
    </div>
  <?php else: ?>
    <div class="mig-warn-strip">
      <div class="schemas-note is-warning" role="note" style="margin-bottom: 0;">
        <span class="mdi mdi-alert-outline" aria-hidden="true"></span>
        <span><strong>Warning:</strong> Migrations are one-way only. Make sure you have a database backup before proceeding.</span>
      </div>
    </div>

    <div class="projects-table-wrap">
      <table class="table page-table projects-table codelists-table">
        <thead>
          <tr>
            <th>Version</th>
            <th>Name</th>
            <th>File</th>
            <th>Status</th>
            <th class="tr-actions-cell">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($migrations as $migration): ?>
            <?php
              $ver = (string) $migration['version'];
              $is_pending = (int) $ver > (int) $current;
              $is_current = $ver === $current;
            ?>
            <tr>
              <td class="users-col-date"><code class="dash-code"><?php echo html_escape($ver); ?></code></td>
              <td><strong><?php echo html_escape($migration['name']); ?></strong></td>
              <td><span class="mig-file"><?php echo html_escape($migration['file']); ?></span></td>
              <td>
                <?php if ($is_pending): ?>
                  <span class="templates-badge is-draft">Pending</span>
                <?php elseif ($is_current): ?>
                  <span class="templates-badge is-default">Current</span>
                <?php else: ?>
                  <span class="templates-badge">Applied</span>
                <?php endif; ?>
              </td>
              <td class="tr-actions-cell">
                <?php if ($is_pending): ?>
                  <?php if (!empty($migration_enabled)): ?>
                    <a
                      href="<?php echo html_escape(site_url('admin/database_migration/run/' . $ver)); ?>"
                      class="profile-btn is-primary"
                      data-mig-action="run"
                      data-mig-version="<?php echo html_escape($ver); ?>"
                    >Run</a>
                  <?php else: ?>
                    <button type="button" class="profile-btn" disabled>Run (disabled)</button>
                  <?php endif; ?>
                  <a
                    href="<?php echo html_escape(site_url('admin/database_migration/mark_applied/' . $ver)); ?>"
                    class="profile-btn"
                    data-mig-action="mark"
                    data-mig-version="<?php echo html_escape($ver); ?>"
                  >Mark as applied</a>
                <?php else: ?>
                  <a
                    href="<?php echo html_escape(site_url('admin/database_migration/unmark/' . $ver)); ?>"
                    class="profile-btn"
                    data-mig-action="unmark"
                    data-mig-version="<?php echo html_escape($ver); ?>"
                  >Unmark</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</v-card>

<v-card class="page-card schemas-section">
  <div class="page-card-head">
    <h2 class="page-card-title">Command Line Usage</h2>
  </div>
  <div class="dash-card-body mig-cli">
    <p class="mig-info-text">Run migrations:</p>
    <pre class="dash-pre">php index.php cli/migrate latest
php index.php cli/migrate version <?php echo html_escape($latest_example); ?></pre>

    <p class="mig-info-text" style="margin-top: 14px;">Mark or unmark without running SQL (sets the stored version directly):</p>
    <pre class="dash-pre">php index.php cli/migrate set_version <?php echo html_escape($latest_example); ?></pre>
    <p class="cfg-note">To unmark from a version via CLI, set the version to the migration immediately before it.</p>
  </div>
</v-card>

<?php ob_start(); ?>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var link = e.target.closest ? e.target.closest('[data-mig-action]') : null;
    if (!link) return;
    var action = link.getAttribute('data-mig-action');
    var version = link.getAttribute('data-mig-version') || '';
    var msg = '';

    if (action === 'latest') {
      msg = 'Migrate to the latest version?\n\nThis will run all pending migrations and cannot be undone.\n\nMake sure you have a database backup.';
    } else if (action === 'run') {
      msg = 'Run migration ' + version + '?\n\nThis will execute SQL/PHP and cannot be undone.\n\nMake sure you have a database backup.';
    } else if (action === 'mark') {
      msg = 'Mark migrations as applied through version ' + version + '?\n\n' +
        'This does NOT run any SQL or PHP.\n' +
        'Only use this if you have already applied these migrations manually.\n\n' +
        'All migrations up to and including this version will be marked as applied.';
    } else if (action === 'unmark') {
      msg = 'Unmark from version ' + version + '?\n\n' +
        'This does NOT change your database schema or data.\n' +
        'It only lowers the tracked version so this migration and all later ones become pending again.\n\n' +
        'Re-running migrations may fail or duplicate data unless they are idempotent.\n\n' +
        'Make sure you have a database backup before re-running.';
    }

    if (msg && !window.confirm(msg)) {
      e.preventDefault();
    }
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
