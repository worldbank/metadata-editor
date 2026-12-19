<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => t('translate'),
    'active' => 'translate',
));
?>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('translate')); ?></h1>
    <p class="projects-sub"><?php echo html_escape(t('base_language')); ?>: English</p>
  </div>
  <div class="projects-head-actions">
    <a href="<?php echo html_escape(site_url('admin/translate/import_lang')); ?>" class="profile-btn">
      <span class="mdi mdi-file-import-outline" aria-hidden="true"></span>
      <span><?php echo html_escape(t('import_language')); ?></span>
    </a>
  </div>
</div>

<?php if (!empty($error)): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<?php if (!empty($success)): ?>
  <div class="schemas-note is-info" role="status"><?php echo html_escape($success); ?></div>
<?php endif; ?>

<v-card class="page-card projects-card" style="margin-bottom: 16px;">
  <div class="projects-table-wrap">
    <table class="table page-table projects-table codelists-table">
      <thead>
        <tr>
          <th><?php echo html_escape(t('Language')); ?></th>
          <th><?php echo html_escape(t('source')); ?></th>
          <th><?php echo html_escape(t('completion')); ?></th>
          <th class="tr-actions-cell"><?php echo html_escape(t('actions')); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($languages as $lang): ?>
          <?php
            $c = isset($completeness[$lang]) ? $completeness[$lang] : null;
            $info = isset($lang_info[$lang]) ? $lang_info[$lang] : array('has_official' => false, 'has_userdata' => false);
            $pct = $c ? (int) $c['percent'] : 0;
            $bar_class = $pct >= 100 ? 'is-complete' : ($pct >= 50 ? 'is-mid' : 'is-low');
          ?>
          <tr>
            <td><strong><?php echo html_escape(ucfirst($lang)); ?></strong></td>
            <td>
              <?php if ($lang === 'english'): ?>
                <span class="templates-badge"><?php echo html_escape(t('base_language')); ?></span>
              <?php elseif ($info['has_official'] && $info['has_userdata']): ?>
                <span class="templates-badge is-info" title="<?php echo html_escape(t('lang_modified_title')); ?>"><?php echo html_escape(t('lang_modified')); ?></span>
              <?php elseif ($info['has_official']): ?>
                <span class="templates-badge is-default" title="<?php echo html_escape(t('lang_official_title')); ?>"><?php echo html_escape(t('lang_official')); ?></span>
              <?php else: ?>
                <span class="templates-badge is-draft" title="<?php echo html_escape(t('lang_custom_title')); ?>"><?php echo html_escape(t('lang_custom')); ?></span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($lang === 'english'): ?>
                <span class="projects-not-shared">&mdash;</span>
              <?php elseif ($c): ?>
                <div class="tr-progress-wrap">
                  <div class="tr-progress" role="progressbar" aria-valuenow="<?php echo $pct; ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="tr-progress-bar <?php echo $bar_class; ?>" style="width: <?php echo min(100, max(0, $pct)); ?>%;"></div>
                  </div>
                  <span class="tr-progress-pct"><?php echo $pct; ?>%</span>
                </div>
                <div class="tr-progress-meta">
                  <?php echo (int) $c['translated']; ?>/<?php echo (int) $c['total']; ?> <?php echo html_escape(t('keys_translated')); ?>
                  <?php if (!empty($c['missing_files'])): ?>
                    <span class="tr-progress-missing">
                      &middot; <?php echo count($c['missing_files']); ?> <?php echo html_escape(t('files_missing')); ?>: <?php echo html_escape(implode(', ', $c['missing_files'])); ?>
                    </span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="tr-actions-cell">
              <a href="<?php echo html_escape(site_url('admin/translate/edit/' . $lang)); ?>" class="profile-btn"><?php echo html_escape(t('edit')); ?></a>
              <a href="<?php echo html_escape(site_url('admin/translate/download/' . $lang)); ?>" class="profile-btn"><?php echo html_escape(t('download')); ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</v-card>

<v-card class="page-card schemas-section">
  <div class="page-card-head">
    <h2 class="page-card-title"><?php echo html_escape(t('create_new_language')); ?></h2>
  </div>
  <div class="schemas-section-body">
    <form method="post" action="<?php echo html_escape(site_url('admin/translate/create_lang')); ?>" class="tr-create-form">
      <input
        type="text"
        class="profile-input"
        id="language_name"
        name="language_name"
        placeholder="e.g. arabic"
        pattern="[a-z][a-z0-9_]{1,29}"
        required
        aria-label="<?php echo html_escape(t('language_name')); ?>"
        title="<?php echo html_escape(t('language_name_hint')); ?>"
      >
      <button type="submit" class="profile-btn is-primary"><?php echo html_escape(t('create_new_language')); ?></button>
      <span class="tr-create-hint"><?php echo html_escape(t('language_name_hint')); ?></span>
    </form>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
