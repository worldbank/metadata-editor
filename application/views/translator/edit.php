<?php
$is_rtl = in_array($language, $rtl_languages);
$page_heading = ucfirst($language) . ($active_lang_file ? ' / ' . str_replace('_', ' ', $active_lang_file) : '');
$this->load->view('admin/_shell_start', array(
    'page_title' => t('translate') . ' — ' . ucfirst($language),
    'active' => 'translate',
));
?>

<a href="<?php echo html_escape(site_url('admin/translate')); ?>" class="members-back">
  <v-icon small>mdi-arrow-left</v-icon>
  <span><?php echo html_escape(t('all_languages')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('translate')); ?>: <?php echo html_escape($page_heading); ?></h1>
    <?php if (!empty($active_lang_file) && !empty($edit_file_fullpath)): ?>
      <p class="projects-sub tr-filepath"><?php echo html_escape($edit_file_fullpath); ?></p>
    <?php endif; ?>
  </div>
  <div class="projects-head-actions">
    <a href="<?php echo html_escape(site_url('admin/translate/download/' . $language)); ?>" class="profile-btn">
      <span class="mdi mdi-download-outline" aria-hidden="true"></span>
      <span><?php echo html_escape(t('download')); ?></span>
    </a>
  </div>
</div>

<?php if (isset($save_status) && $save_status): $save_obj = (object) $save_status; ?>
  <?php if ($save_obj->type === 'success'): ?>
    <div class="schemas-note is-info" role="status"><?php echo html_escape($save_obj->msg); ?></div>
  <?php elseif ($save_obj->type === 'error'): ?>
    <div class="schemas-note is-error" role="alert"><?php echo html_escape($save_obj->msg); ?></div>
  <?php endif; ?>
<?php endif; ?>

<div class="tr-edit-grid">
  <v-card class="page-card schemas-section">
    <div class="tr-sidebar-top">
      <form method="post" action="<?php echo html_escape(site_url('admin/translate/change_lang')); ?>" id="form-change-lang">
        <label for="lang"><?php echo html_escape(t('select_language_to_translate')); ?></label>
        <select class="profile-input" name="lang" id="lang" onchange="this.form.submit()">
          <?php foreach ($languages as $lang): ?>
            <option value="<?php echo html_escape($lang); ?>" <?php echo ($language === $lang) ? 'selected="selected"' : ''; ?>>
              <?php echo html_escape(ucfirst($lang)); ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="file" value="<?php echo html_escape($active_lang_file); ?>">
      </form>
    </div>

    <div class="tr-file-list">
      <?php foreach ($files as $file): ?>
        <?php
          $lang_filename = str_replace('_lang.php', '', $file);
          $sname = str_replace('_', ' ', $lang_filename);
          $file_complete = isset($file_status[$lang_filename]) ? $file_status[$lang_filename] : null;
          $is_active = ($active_lang_file === $lang_filename);
        ?>
        <a
          class="tr-file-item<?php echo $is_active ? ' is-active' : ''; ?>"
          href="<?php echo html_escape(site_url('admin/translate/edit/' . $language . '/' . $lang_filename)); ?>"
          <?php echo $is_active ? 'aria-current="page"' : ''; ?>
        >
          <?php if ($file_complete === true): ?>
            <span class="mdi mdi-check-circle tr-file-dot is-ok" title="Complete" aria-hidden="true"></span>
          <?php elseif ($file_complete === false): ?>
            <span class="mdi mdi-alert-circle tr-file-dot is-missing" title="Incomplete" aria-hidden="true"></span>
          <?php endif; ?>
          <span><?php echo html_escape($sname); ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </v-card>

  <v-card class="page-card schemas-section">
    <?php $this->load->view('translator/edit_file', array('is_rtl' => $is_rtl)); ?>
  </v-card>
</div>

<?php
$filter_script = <<<'HTML'
<script>
(function () {
  var search = document.getElementById('tr-filter-search');
  var onlyMissing = document.getElementById('tr-filter-missing');
  var table = document.getElementById('tr-keys-table');
  if (!table) return;
  function applyFilter() {
    var q = search ? search.value.trim().toLowerCase() : '';
    var miss = onlyMissing ? onlyMissing.checked : false;
    var rows = table.querySelectorAll('tbody tr');
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var isMiss = r.getAttribute('data-missing') === '1';
      var hay = r.getAttribute('data-search') || '';
      var show = (!miss || isMiss) && (!q || hay.indexOf(q) !== -1);
      r.style.display = show ? '' : 'none';
    }
  }
  if (search) search.addEventListener('input', applyFilter);
  if (onlyMissing) onlyMissing.addEventListener('change', applyFilter);
})();
</script>
HTML;

$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'extra_scripts' => $filter_script,
));
?>
