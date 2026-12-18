<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => t('import_language'),
    'active' => 'translate',
));
?>

<a href="<?php echo html_escape(site_url('admin/translate')); ?>" class="members-back">
  <v-icon small>mdi-arrow-left</v-icon>
  <span><?php echo html_escape(t('all_languages')); ?></span>
</a>

<div class="projects-head">
  <h1 class="projects-title"><?php echo html_escape(t('import_language')); ?></h1>
</div>

<?php if (!empty($import_error)): ?>
  <div class="schemas-note is-error" role="alert">
    <div>
      <div><?php echo html_escape($import_error); ?></div>
      <?php if (!empty($import_skipped)): ?>
        <ul class="dash-notes-list" style="margin-top: 6px; color: inherit;">
          <?php foreach ($import_skipped as $s): ?>
            <li><?php echo html_escape($s); ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<v-card class="page-card schemas-section profile-edit-card">
  <div class="page-card-head">
    <h2 class="page-card-title"><?php echo html_escape(t('import_language')); ?></h2>
  </div>
  <div class="schemas-section-body">
    <p style="font-size: 13.5px; line-height: 1.55; color: #5c6378; margin: 0 0 16px;"><?php echo html_escape(t('import_language_hint')); ?></p>
    <form method="post" action="<?php echo html_escape(site_url('admin/translate/import_lang')); ?>" enctype="multipart/form-data" class="profile-form">
      <div class="profile-field">
        <label for="lang_zip"><?php echo html_escape(t('import_zip_label')); ?> <span class="profile-required">*</span></label>
        <input type="file" id="lang_zip" name="lang_zip" accept=".zip" required style="font-size: 13px;">
      </div>
      <div class="profile-form-actions">
        <button type="submit" name="import_submit" value="1" class="profile-btn is-primary">
          <?php echo html_escape(t('import_language')); ?>
        </button>
        <a href="<?php echo html_escape(site_url('admin/translate')); ?>" class="profile-btn">
          <?php echo html_escape(t('cancel')); ?>
        </a>
      </div>
    </form>
  </div>
</v-card>

<?php
$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
));
?>
