<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('pending_activation'),
    'active' => 'users',
));

$message = $this->session->flashdata('message');
$error = $this->session->flashdata('error');
$keywords = (string) $this->input->get('keywords');
$field = (string) $this->input->get('field');
if ($field === '') {
    $field = 'all';
}
$total_count = isset($total) ? (int) $total : 0;
$base_list_url = site_url('admin/users/pending_activation');
$page_nums = $this->pagination->create_links();
?>

<a href="<?php echo html_escape(site_url('admin/users')); ?>" class="members-back">
  <span class="mdi mdi-arrow-left" aria-hidden="true"></span>
  <span><?php echo html_escape(t('back_to_users')); ?></span>
</a>

<div class="projects-head">
  <div>
    <h1 class="projects-title">
      <?php echo html_escape(t('pending_activation')); ?>
      <span class="templates-badge is-draft" style="margin-left: 8px; vertical-align: middle;"><?php echo $total_count; ?></span>
    </h1>
    <p class="projects-sub">Users who have registered but have not yet activated their accounts via email verification.</p>
  </div>
  <div class="projects-head-actions">
    <a href="<?php echo html_escape(site_url('admin/users/export_pending_emails')); ?>" class="profile-btn" title="Export all email addresses">
      <span class="mdi mdi-download-outline" aria-hidden="true"></span>
      <span>Export Emails</span>
    </a>
  </div>
</div>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<div id="pending-feedback" class="schemas-note" role="status" style="display: none;"></div>

<form method="get" action="<?php echo html_escape($base_list_url); ?>" class="projects-toolbar users-filter-bar" id="user-search">
  <div class="projects-search">
    <span class="mdi mdi-magnify" aria-hidden="true"></span>
    <input
      type="text"
      name="keywords"
      id="keywords"
      value="<?php echo html_escape($keywords); ?>"
      placeholder="<?php echo html_escape(t('search_users')); ?>"
      aria-label="<?php echo html_escape(t('keywords')); ?>"
    >
  </div>

  <select name="field" id="field" class="profile-input users-filter-select" aria-label="<?php echo html_escape(t('search_in')); ?>">
    <option value="all" <?php echo $field === 'all' ? 'selected' : ''; ?>><?php echo html_escape(t('all_fields')); ?></option>
    <option value="username" <?php echo $field === 'username' ? 'selected' : ''; ?>><?php echo html_escape(t('username')); ?></option>
    <option value="email" <?php echo $field === 'email' ? 'selected' : ''; ?>><?php echo html_escape(t('email')); ?></option>
  </select>

  <button type="submit" class="profile-btn is-primary">
    <?php echo html_escape(t('search')); ?>
  </button>

  <?php if (trim($keywords) !== ''): ?>
    <a href="<?php echo html_escape($base_list_url); ?>" class="profile-btn">
      <?php echo html_escape(t('reset')); ?>
    </a>
  <?php endif; ?>
</form>

<?php if (!empty($rows)): ?>
  <div id="bulk-actions-card" class="users-bulk-bar" style="display: none;">
    <span class="users-bulk-count"><strong id="selected-count">0</strong> user(s) selected</span>
    <div class="users-bulk-actions">
      <button type="button" class="profile-btn" id="btn-resend-bulk">
        <span class="mdi mdi-email-outline" aria-hidden="true"></span>
        <span>Resend Activation Email</span>
      </button>
      <button type="button" class="profile-btn is-primary" id="btn-activate-bulk">
        <span class="mdi mdi-check" aria-hidden="true"></span>
        <span>Activate Now</span>
      </button>
      <button type="button" class="profile-btn is-danger" id="btn-delete-bulk">
        <span class="mdi mdi-delete-outline" aria-hidden="true"></span>
        <span><?php echo html_escape(t('delete')); ?></span>
      </button>
    </div>
  </div>

  <v-card class="page-card projects-card">
    <div class="projects-table-wrap">
      <table class="table page-table projects-table codelists-table users-table">
        <thead>
          <tr>
            <th class="users-col-check">
              <input type="checkbox" id="select-all" aria-label="Select all pending users">
            </th>
            <th><?php echo html_escape(t('username')); ?></th>
            <th><?php echo html_escape(t('email')); ?></th>
            <th><?php echo html_escape(t('country')); ?></th>
            <th class="users-col-date"><?php echo html_escape(t('registered')); ?></th>
            <th>Days Waiting</th>
            <th class="tr-actions-cell"><?php echo html_escape(t('actions')); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php
              $uid = (int) $row['id'];
              $created_on = (int) $row['created_on'];
              $days_waiting = max(0, (int) floor((time() - $created_on) / 86400));
              $waiting_badge = $days_waiting > 7 ? 'is-error' : ($days_waiting > 3 ? 'is-draft' : '');
            ?>
            <tr>
              <td class="users-col-check">
                <input type="checkbox" class="user-checkbox" value="<?php echo $uid; ?>" aria-label="<?php echo html_escape($row['username']); ?>">
              </td>
              <td><strong><?php echo html_escape(character_limiter($row['username'], 30)); ?></strong></td>
              <td class="users-col-email"><?php echo html_escape($row['email']); ?></td>
              <td><?php echo $row['country'] !== '' && $row['country'] !== null ? html_escape($row['country']) : '<span class="projects-not-shared">&mdash;</span>'; ?></td>
              <td class="users-col-date"><?php echo date('Y-m-d H:i', $created_on); ?></td>
              <td>
                <span class="templates-badge <?php echo $waiting_badge; ?>">
                  <?php echo $days_waiting; ?> day<?php echo $days_waiting !== 1 ? 's' : ''; ?>
                </span>
              </td>
              <td class="tr-actions-cell">
                <button type="button" class="profile-icon-btn" data-action="resend" data-id="<?php echo $uid; ?>" title="Resend activation email" aria-label="Resend activation email">
                  <span class="mdi mdi-email-outline" aria-hidden="true"></span>
                </button>
                <button type="button" class="profile-icon-btn" data-action="activate" data-id="<?php echo $uid; ?>" title="Activate now" aria-label="Activate now">
                  <span class="mdi mdi-check-circle-outline" aria-hidden="true"></span>
                </button>
                <button type="button" class="profile-icon-btn is-danger" data-action="delete" data-id="<?php echo $uid; ?>" title="Delete user" aria-label="Delete user">
                  <span class="mdi mdi-delete-outline" aria-hidden="true"></span>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if (!empty($page_nums)): ?>
      <div class="users-pager">
        <span class="users-pager-info">Total pending: <?php echo $total_count; ?></span>
        <div class="users-pager-links"><?php echo $page_nums; ?></div>
      </div>
    <?php endif; ?>
  </v-card>
<?php else: ?>
  <div class="schemas-note is-info" role="status">
    <span class="mdi mdi-information-outline" aria-hidden="true"></span>
    <span>No users pending activation found.</span>
  </div>
<?php endif; ?>

<?php ob_start(); ?>
<script>
(function () {
  var feedbackEl = document.getElementById('pending-feedback');
  var selectAll = document.getElementById('select-all');
  var bulkBar = document.getElementById('bulk-actions-card');
  var countEl = document.getElementById('selected-count');

  if (!bulkBar) return;

  var urls = {
    resend: <?php echo json_encode(site_url('admin/users/resend_activation_email'), JSON_HEX_TAG); ?>,
    activate: <?php echo json_encode(site_url('admin/users/manual_activate'), JSON_HEX_TAG); ?>,
    remove: <?php echo json_encode(site_url('admin/users/delete_pending'), JSON_HEX_TAG); ?>
  };

  function showFeedback(msg, isError) {
    if (!feedbackEl) return;
    feedbackEl.className = 'schemas-note ' + (isError ? 'is-error' : 'is-success');
    feedbackEl.textContent = msg;
    feedbackEl.style.display = 'flex';
  }

  function getCheckboxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.user-checkbox'));
  }

  function getSelectedIds() {
    return getCheckboxes().filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
  }

  function updateBulk() {
    var boxes = getCheckboxes();
    var count = 0;
    boxes.forEach(function (cb) {
      var tr = cb.closest('tr');
      if (cb.checked) {
        count++;
        if (tr) tr.classList.add('is-selected');
      } else if (tr) {
        tr.classList.remove('is-selected');
      }
    });
    if (countEl) countEl.textContent = String(count);
    bulkBar.style.display = count > 0 ? 'flex' : 'none';
    if (selectAll) {
      selectAll.checked = count > 0 && count === boxes.length;
      selectAll.indeterminate = count > 0 && count < boxes.length;
    }
  }

  if (selectAll) {
    selectAll.addEventListener('change', function () {
      var checked = selectAll.checked;
      getCheckboxes().forEach(function (cb) { cb.checked = checked; });
      updateBulk();
    });
  }

  getCheckboxes().forEach(function (cb) {
    cb.addEventListener('change', updateBulk);
  });

  function postIds(url, ids, fallbackError) {
    var body = new URLSearchParams();
    body.set('user_ids', JSON.stringify(ids));
    fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.success) {
          showFeedback(data.message || 'Done.', false);
          window.setTimeout(function () { window.location.reload(); }, 600);
        } else {
          showFeedback((data && data.message) || fallbackError, true);
        }
      })
      .catch(function () {
        showFeedback(fallbackError, true);
      });
  }

  function runAction(action, ids, single) {
    if (!ids.length) {
      showFeedback('Please select users first.', true);
      return;
    }
    var n = ids.length;
    if (action === 'resend') {
      var msg = single ? 'Resend activation email to this user?' : 'Resend activation email to ' + n + ' user(s)?';
      if (window.confirm(msg)) postIds(urls.resend, ids, 'An error occurred while sending activation emails.');
    } else if (action === 'activate') {
      var msgA = single ? 'Manually activate this user?' : 'Manually activate ' + n + ' user(s)? They will be able to log in immediately.';
      if (window.confirm(msgA)) postIds(urls.activate, ids, 'An error occurred while activating users.');
    } else if (action === 'delete') {
      var msgD = single ? 'Delete this user? This action cannot be undone.' : 'Delete ' + n + ' user(s)? This action cannot be undone.';
      if (window.confirm(msgD)) postIds(urls.remove, ids, 'An error occurred while deleting users.');
    }
  }

  var btnResend = document.getElementById('btn-resend-bulk');
  var btnActivate = document.getElementById('btn-activate-bulk');
  var btnDelete = document.getElementById('btn-delete-bulk');
  if (btnResend) btnResend.addEventListener('click', function () { runAction('resend', getSelectedIds(), false); });
  if (btnActivate) btnActivate.addEventListener('click', function () { runAction('activate', getSelectedIds(), false); });
  if (btnDelete) btnDelete.addEventListener('click', function () { runAction('delete', getSelectedIds(), false); });

  Array.prototype.slice.call(document.querySelectorAll('[data-action][data-id]')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      runAction(btn.getAttribute('data-action'), [btn.getAttribute('data-id')], true);
    });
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
