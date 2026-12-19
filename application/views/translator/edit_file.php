<?php
$is_rtl = !empty($is_rtl);
if (!empty($template_file) && is_array($template_file)):
    $total_keys = count($template_file);
    $missing_keys = 0;
    foreach ($template_file as $k => $v) {
        if (!array_key_exists($k, $edit_file)) {
            $missing_keys++;
        }
    }
?>
<form method="post">
  <div class="tr-editor-bar">
    <div class="tr-editor-filters">
      <input
        type="text"
        id="tr-filter-search"
        class="profile-input"
        placeholder="<?php echo html_escape(t('search')); ?>..."
        aria-label="<?php echo html_escape(t('search')); ?>"
      >
      <?php if ($missing_keys > 0): ?>
      <label class="tr-missing-toggle">
        <input type="checkbox" id="tr-filter-missing">
        <span>Missing only (<?php echo $missing_keys; ?>)</span>
      </label>
      <?php endif; ?>
      <span class="dash-card-meta"><?php echo $total_keys; ?> keys</span>
    </div>
    <button type="submit" name="save" value="Save" class="profile-btn is-primary">
      <?php echo html_escape(t('save')); ?>
    </button>
  </div>

  <div class="projects-table-wrap">
    <table class="page-table tr-table" id="tr-keys-table">
      <thead>
        <tr>
          <th class="tr-col-key">Key</th>
          <th>Translation</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($template_file as $key => $value): ?>
          <?php
            $edit_key_found = array_key_exists($key, $edit_file);
            $edit_value = $edit_key_found ? $edit_file[$key] : '';
            $lines = max(2, count(explode("\n", (string) $edit_value)));
            $field_name = nada_hash($key);
            $search_hay = strtolower($key . ' ' . $value . ' ' . $edit_value);
          ?>
          <tr class="<?php echo $edit_key_found ? '' : 'tr-row-missing'; ?>" data-missing="<?php echo $edit_key_found ? '0' : '1'; ?>" data-search="<?php echo html_escape($search_hay); ?>">
            <td class="tr-col-key">
              <div class="tr-key-name"><?php echo html_escape($key); ?></div>
              <?php if (!$edit_key_found): ?>
                <span class="templates-badge is-error" style="margin-top: 6px;">Missing</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="tr-master"><?php echo nl2br(html_escape($value)); ?></div>
              <textarea
                name="<?php echo html_escape($field_name); ?>"
                class="tr-textarea"
                rows="<?php echo $lines; ?>"
                dir="<?php echo $is_rtl ? 'rtl' : 'auto'; ?>"
              ><?php echo html_escape(set_value($field_name, $edit_value, false)); ?></textarea>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="tr-editor-footer">
    <button type="submit" name="save" value="Save" class="profile-btn is-primary">
      <?php echo html_escape(t('save')); ?>
    </button>
  </div>
</form>
<?php else: ?>
  <div class="schemas-section-body">
    <h2 class="page-card-title" style="margin-bottom: 8px;"><?php echo html_escape(t('translator_help_title')); ?></h2>
    <p style="font-size: 13.5px; line-height: 1.6; color: #5c6378; margin: 0;"><?php echo t('translator_help_text'); ?></p>
  </div>
<?php endif; ?>
