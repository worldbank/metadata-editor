<?php
$ci = get_instance();
$ci->lang->load('site_menu');
$active = isset($active) ? $active : 'dashboard';
$items = array(
    array('id' => 'dashboard', 'url' => 'admin', 'label' => t('Dashboard')),
    array('id' => 'users', 'url' => 'admin/users', 'label' => t('Users')),
    array('id' => 'configurations', 'url' => 'admin/configurations', 'label' => t('Settings')),
    array('id' => 'translate', 'url' => 'admin/translate', 'label' => t('Translate')),
    array('id' => 'audit_logs', 'url' => 'admin/audit_logs', 'label' => t('Audit Logs')),
    array('id' => 'database_migration', 'url' => 'admin/database_migration', 'label' => t('Database Updates')),
);
?>
<nav class="projects-tabs admin-nav-tabs" aria-label="<?php echo html_escape(t('site_administration')); ?>">
  <?php foreach ($items as $item): ?>
    <a
      href="<?php echo html_escape(site_url($item['url'])); ?>"
      class="projects-tab<?php echo $item['id'] === $active ? ' is-on' : ''; ?>"
      <?php echo $item['id'] === $active ? 'aria-current="page"' : ''; ?>
    ><?php echo html_escape($item['label']); ?></a>
  <?php endforeach; ?>
</nav>
