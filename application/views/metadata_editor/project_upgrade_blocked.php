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
      <p><?php echo html_escape(t('project_data_upgrade_blocked_cli_hint')); ?></p>
      <code>php index.php cli/migrate_variables/project/<?php echo (int) $sid; ?></code>
      <p class="text-muted" style="font-size: 0.875rem; color: #777;">
        <?php echo html_escape(t('project_data_upgrade_blocked_after')); ?>
      </p>
      <p><a class="back" href="<?php echo site_url('projects'); ?>"><?php echo html_escape(t('projects')); ?></a></p>
    </div>
  </div>
</body>
</html>
