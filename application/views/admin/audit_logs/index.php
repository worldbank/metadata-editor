<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($title) && $title !== '' ? $title : t('audit_logs'),
    'active' => 'audit_logs',
));
?>

<vue-audit-logs-component></vue-audit-logs-component>

<?php
$component_js = $this->load->view('admin/audit_logs/vue-audit-logs-component.js', null, true);
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'before_mount_scripts' => $component_js,
));
?>
