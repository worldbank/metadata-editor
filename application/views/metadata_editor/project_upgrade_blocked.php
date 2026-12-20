<!DOCTYPE html>
<html>
<head>
  <link rel="icon" href="<?php echo base_url(); ?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url(); ?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo html_escape(t('project_data_upgrade_blocked_title')); ?></title>
  <style>
    body { margin: 0; font-family: Roboto, sans-serif; background: #f5f5f5; }
    .wrap { max-width: 42rem; margin: 4rem auto; padding: 0 1.5rem; }
    .card { background: #fff; border-radius: 4px; box-shadow: 0 2px 8px rgba(0,0,0,.08); padding: 2rem; }
    h1 { font-size: 1.35rem; margin: 0 0 1rem; color: #333; }
    p { color: #555; line-height: 1.5; margin: 0 0 1rem; }
    code { display: block; background: #263238; color: #eceff1; padding: 1rem; border-radius: 4px; font-size: 0.85rem; overflow-x: auto; margin: 1rem 0; }
    a.back { color: #1976d2; text-decoration: none; }
    a.back:hover { text-decoration: underline; }
    .btn { background: #1976d2; color: #fff; border: 0; border-radius: 4px; padding: .6rem 1.4rem; font-size: .95rem; font-weight: 500; cursor: pointer; }
    .btn:disabled { background: #90a4ae; cursor: default; }
    .status { margin: 1rem 0; padding: .75rem 1rem; border-radius: 4px; display: none; }
    .status.info { display: block; background: #e3f2fd; color: #0d47a1; }
    .status.ok { display: block; background: #e8f5e9; color: #1b5e20; }
    .status.err { display: block; background: #ffebee; color: #b71c1c; white-space: pre-wrap; }
    details { margin: 1rem 0; color: #555; }
    summary { cursor: pointer; color: #1976d2; }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="card">
      <h1><?php echo html_escape(t('project_data_upgrade_blocked_title')); ?></h1>
      <p><?php echo html_escape(t('project_data_upgrade_blocked_message')); ?></p>
      <p><strong><?php echo html_escape(t('project')); ?>:</strong>
        <?php echo html_escape(isset($title) ? $title : ''); ?>
        (<?php echo html_escape(isset($idno) ? $idno : ''); ?>, ID <?php echo (int) $sid; ?>)
      </p>

      <?php if (!empty($user_has_edit_permission)): ?>
        <p><button type="button" class="btn" id="upgrade-btn"><?php echo html_escape(t('project_data_upgrade_update_now')); ?></button></p>
        <div class="status" id="upgrade-status" role="status" aria-live="polite"></div>
      <?php else: ?>
        <p><?php echo html_escape(t('project_data_upgrade_no_permission')); ?></p>
      <?php endif; ?>

      <details<?php echo empty($user_has_edit_permission) ? ' open' : ''; ?>>
        <summary><?php echo html_escape(t('project_data_upgrade_cli_toggle')); ?></summary>
        <p><?php echo html_escape(t('project_data_upgrade_blocked_cli_hint')); ?></p>
        <code>php index.php cli/migrate_variables/project/<?php echo (int) $sid; ?></code>
        <p style="font-size: 0.875rem; color: #777;">
          <?php echo html_escape(t('project_data_upgrade_blocked_after')); ?>
        </p>
      </details>

      <p><a class="back" href="<?php echo site_url('projects'); ?>"><?php echo html_escape(t('projects')); ?></a></p>
    </div>
  </div>

  <?php if (!empty($user_has_edit_permission)): ?>
  <script>
    (function () {
      var url = <?php echo json_encode(site_url('api/editor/migrate_variables/' . (int) $sid)); ?>;
      var msg = <?php echo json_encode(array(
        'running' => t('project_data_upgrade_running'),
        'done' => t('project_data_upgrade_done'),
        'failed' => t('migrate_variables_failed'),
      )); ?>;
      var btn = document.getElementById('upgrade-btn');
      var status = document.getElementById('upgrade-status');

      function show(cls, text) {
        status.className = 'status ' + cls;
        status.textContent = text;
      }

      btn.addEventListener('click', function () {
        btn.disabled = true;
        show('info', msg.running);
        fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: '{}'
        })
          .then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (body) {
              return { ok: resp.ok, status: resp.status, body: body };
            });
          })
          .then(function (r) {
            var report = r.body && r.body.report;
            if (r.ok && r.body.status === 'success') {
              show('ok', msg.done);
              window.location.reload();
              return;
            }
            var detail = (r.body && r.body.message) || (report && (report.message || report.reason)) || ('HTTP ' + r.status);
            show('err', msg.failed + '\n' + detail);
            btn.disabled = false;
          })
          .catch(function (e) {
            show('err', msg.failed + '\n' + (e && e.message ? e.message : e));
            btn.disabled = false;
          });
      });
    })();
  </script>
  <?php endif; ?>
</body>
</html>
