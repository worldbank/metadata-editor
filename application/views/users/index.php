<?php
$this->load->view('admin/_shell_start', array(
    'page_title' => isset($page_title) ? $page_title : t('title_user_management'),
    'active' => 'users',
));

$message = $this->session->flashdata('message');
$error = $this->session->flashdata('error');

$keywords = (string) $this->input->get('keywords');
$field = (string) $this->input->get('field');
if ($field === '') {
    $field = 'all';
}
$status_filter = $this->input->get('status_filter');
$status_active = ($status_filter !== '' && $status_filter !== null);
$role_filter = (string) $this->input->get('role_filter');
$last_login_filter = (string) $this->input->get('last_login_filter');

$has_filters = (trim($keywords) !== '' || $status_active || $role_filter !== '' || $last_login_filter !== '');

$sort_by = (string) $this->input->get('sort_by');
$sort_order = strtolower((string) $this->input->get('sort_order')) === 'desc' ? 'desc' : 'asc';
$base_list_url = site_url('admin/users');

$render_sort = function ($col, $label) use ($sort_by, $sort_order, $base_list_url, $keywords, $field, $status_filter, $status_active, $role_filter, $last_login_filter) {
    $is_current = ($sort_by === $col);
    $next_order = ($is_current && $sort_order === 'asc') ? 'desc' : 'asc';
    $params = array(
        'sort_by' => $col,
        'sort_order' => $next_order,
    );
    if ($keywords !== '') {
        $params['keywords'] = $keywords;
    }
    if ($field !== '' && $field !== 'all') {
        $params['field'] = $field;
    }
    if ($status_active) {
        $params['status_filter'] = $status_filter;
    }
    if ($role_filter !== '') {
        $params['role_filter'] = $role_filter;
    }
    if ($last_login_filter !== '') {
        $params['last_login_filter'] = $last_login_filter;
    }
    $url = $base_list_url . '?' . http_build_query($params);
    $icon = '';
    if ($is_current) {
        $icon = $sort_order === 'asc'
            ? ' <span class="mdi mdi-menu-up users-sort-icon" aria-hidden="true"></span>'
            : ' <span class="mdi mdi-menu-down users-sort-icon" aria-hidden="true"></span>';
    }
    return '<a class="users-sort-link' . ($is_current ? ' is-active' : '') . '" href="' . html_escape($url) . '">' . html_escape($label) . $icon . '</a>';
};

$total_rows = (int) $this->pagination->get_total_rows();
?>

<div class="projects-head">
  <div>
    <h1 class="projects-title"><?php echo html_escape(t('title_user_management')); ?></h1>
  </div>
  <?php if (!isset($hide_form)): ?>
    <div class="projects-head-actions">
      <a href="<?php echo html_escape(site_url('admin/permissions')); ?>" class="profile-btn">
        <span class="mdi mdi-shield-account-outline" aria-hidden="true"></span>
        <span><?php echo html_escape(t('User roles')); ?></span>
      </a>
      <a href="<?php echo html_escape(site_url('admin/users/pending_activation')); ?>" class="profile-btn">
        <span class="mdi mdi-clock-outline" aria-hidden="true"></span>
        <span><?php echo html_escape(t('pending_activation')); ?></span>
      </a>
      <a href="<?php echo html_escape(site_url('admin/users/add')); ?>" class="profile-btn is-primary">
        <span class="mdi mdi-plus" aria-hidden="true"></span>
        <span><?php echo html_escape(t('create_user_account')); ?></span>
      </a>
    </div>
  <?php endif; ?>
</div>

<?php if ($message !== '' && $message !== null): ?>
  <div class="schemas-note is-success" role="status"><?php echo html_escape($message); ?></div>
<?php endif; ?>

<?php if ($error !== '' && $error !== null): ?>
  <div class="schemas-note is-error" role="alert"><?php echo html_escape($error); ?></div>
<?php endif; ?>

<div id="users-feedback" class="schemas-note is-error" role="alert" style="display: none;"></div>

<?php if (!isset($hide_form)): ?>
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

    <select name="status_filter" id="status_filter" class="profile-input users-filter-select" aria-label="<?php echo html_escape(t('status')); ?>" onchange="this.form.submit()">
      <option value=""><?php echo html_escape(t('status')); ?>: <?php echo html_escape(t('all_users')); ?></option>
      <option value="1" <?php echo $status_active && (string) $status_filter === '1' ? 'selected' : ''; ?>><?php echo html_escape(t('active')); ?></option>
      <option value="0" <?php echo $status_active && (string) $status_filter === '0' ? 'selected' : ''; ?>><?php echo html_escape(t('inactive')); ?></option>
    </select>

    <select name="role_filter" id="role_filter" class="profile-input users-filter-select" aria-label="<?php echo html_escape(t('role')); ?>" onchange="this.form.submit()">
      <option value=""><?php echo html_escape(t('all_roles')); ?></option>
      <?php if (isset($roles) && is_array($roles)): ?>
        <?php foreach ($roles as $role): ?>
          <option value="<?php echo (int) $role['id']; ?>" <?php echo $role_filter !== '' && (int) $role_filter === (int) $role['id'] ? 'selected' : ''; ?>>
            <?php echo html_escape($role['name']); ?>
          </option>
        <?php endforeach; ?>
      <?php endif; ?>
    </select>

    <select name="last_login_filter" id="last_login_filter" class="profile-input users-filter-select" aria-label="<?php echo html_escape(t('last_login')); ?>" onchange="this.form.submit()">
      <option value=""><?php echo html_escape(t('last_login')); ?>: <?php echo html_escape(t('all_users')); ?></option>
      <option value="today" <?php echo $last_login_filter === 'today' ? 'selected' : ''; ?>><?php echo html_escape(t('today')); ?></option>
      <option value="week" <?php echo $last_login_filter === 'week' ? 'selected' : ''; ?>><?php echo html_escape(t('this_week')); ?></option>
      <option value="month" <?php echo $last_login_filter === 'month' ? 'selected' : ''; ?>><?php echo html_escape(t('this_month')); ?></option>
      <option value="never" <?php echo $last_login_filter === 'never' ? 'selected' : ''; ?>><?php echo html_escape(t('never')); ?></option>
    </select>

    <button type="submit" class="profile-btn is-primary">
      <?php echo html_escape(t('search')); ?>
    </button>

    <?php if ($has_filters): ?>
      <a href="<?php echo html_escape($base_list_url); ?>" class="profile-btn">
        <?php echo html_escape(t('reset')); ?>
      </a>
    <?php endif; ?>
  </form>

  <?php if (!empty($rows)): ?>
    <?php
      $page_nums = $this->pagination->create_links();
      $current_page = ($this->pagination->cur_page == 0) ? 1 : (int) $this->pagination->cur_page;
      if ($this->pagination->cur_page > 0) {
          $from_row = (($current_page - 1) * (int) $this->pagination->per_page) + 1;
          $to_row = min((int) $this->pagination->per_page * $current_page, $total_rows);
      } else {
          $from_row = 1;
          $to_row = min(count($rows), $total_rows);
      }
      $pager = sprintf(t('showing %d-%d of %d'), $from_row, $to_row, $total_rows);
    ?>

    <div id="bulk-actions-toolbar" class="users-bulk-bar" style="display: none;">
      <span class="users-bulk-count"><strong id="bulk-selected-count">0</strong> selected</span>
      <div class="users-bulk-actions">
        <button type="button" class="profile-btn" data-bulk-action="activate">
          <span class="mdi mdi-check" aria-hidden="true"></span>
          <span><?php echo html_escape(t('activate_users')); ?></span>
        </button>
        <button type="button" class="profile-btn" data-bulk-action="deactivate">
          <span class="mdi mdi-cancel" aria-hidden="true"></span>
          <span><?php echo html_escape(t('deactivate_users')); ?></span>
        </button>
        <button type="button" class="profile-btn" data-bulk-action="assign-roles">
          <span class="mdi mdi-account-plus-outline" aria-hidden="true"></span>
          <span><?php echo html_escape(t('assign_roles')); ?></span>
        </button>
        <button type="button" class="profile-btn" data-bulk-action="remove-roles">
          <span class="mdi mdi-account-minus-outline" aria-hidden="true"></span>
          <span><?php echo html_escape(t('remove_roles')); ?></span>
        </button>
        <button type="button" class="profile-btn is-danger" data-bulk-action="delete">
          <span class="mdi mdi-delete-outline" aria-hidden="true"></span>
          <span><?php echo html_escape(t('delete_users')); ?></span>
        </button>
        <button type="button" class="profile-btn" id="bulk-clear-btn">
          <?php echo html_escape(t('clear_selection')); ?>
        </button>
      </div>
    </div>

    <v-card class="page-card projects-card">
      <div class="projects-table-wrap">
        <table class="table page-table projects-table codelists-table users-table">
          <thead>
            <tr>
              <th class="users-col-check">
                <input type="checkbox" id="select-all-users" aria-label="Select all users">
              </th>
              <th><?php echo $render_sort('username', t('username')); ?></th>
              <th><?php echo $render_sort('email', t('email')); ?></th>
              <th><?php echo $render_sort('group_name', t('group')); ?></th>
              <th><?php echo $render_sort('active', t('status')); ?></th>
              <th><?php echo $render_sort('country', t('country')); ?></th>
              <th class="users-col-date"><?php echo $render_sort('created_on', t('join_date')); ?></th>
              <th class="users-col-date"><?php echo $render_sort('last_login', t('last_login')); ?></th>
              <th class="tr-actions-cell"><?php echo html_escape(t('actions')); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
                $row = (object) $row;
                $uid = (int) $row->id;
                $is_active = ((int) $row->active) === 1;
                $groups = isset($user_groups[$uid]) ? $user_groups[$uid] : array();
              ?>
              <tr>
                <td class="users-col-check">
                  <input type="checkbox" class="user-checkbox" value="<?php echo $uid; ?>" aria-label="<?php echo html_escape($row->username); ?>">
                </td>
                <td>
                  <a class="projects-item-title" href="<?php echo html_escape(site_url('admin/users/edit/' . $uid)); ?>">
                    <?php echo html_escape($row->username); ?>
                  </a>
                </td>
                <td class="users-col-email"><?php echo html_escape($row->email); ?></td>
                <td>
                  <?php if (!empty($groups)): ?>
                    <div class="users-role-badges">
                      <?php foreach ($groups as $group): ?>
                        <span class="templates-badge is-info"><?php echo html_escape($group['name']); ?></span>
                      <?php endforeach; ?>
                    </div>
                  <?php else: ?>
                    <span class="projects-not-shared">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="templates-badge <?php echo $is_active ? 'is-default' : 'is-error'; ?>">
                    <?php echo html_escape($is_active ? t('ACTIVE') : t('DISABLED')); ?>
                  </span>
                </td>
                <td><?php echo $row->country !== '' && $row->country !== null ? html_escape($row->country) : '<span class="projects-not-shared">&mdash;</span>'; ?></td>
                <td class="users-col-date"><?php echo date('Y-m-d', (int) $row->created_on); ?></td>
                <td class="users-col-date">
                  <?php if ((int) $row->last_login > (int) $row->created_on): ?>
                    <?php echo date('Y-m-d', (int) $row->last_login); ?>
                  <?php else: ?>
                    <span class="projects-not-shared">&mdash;</span>
                  <?php endif; ?>
                </td>
                <td class="tr-actions-cell">
                  <a href="<?php echo html_escape(site_url('admin/users/edit/' . $uid)); ?>" class="profile-btn">
                    <?php echo html_escape(t('edit')); ?>
                  </a>
                  <a href="<?php echo html_escape(site_url('admin/users/delete/' . $uid)); ?>" class="profile-btn is-danger">
                    <?php echo html_escape(t('delete')); ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="users-pager">
        <span class="users-pager-info"><?php echo html_escape($pager); ?></span>
        <?php if (!empty($page_nums)): ?>
          <div class="users-pager-links"><?php echo $page_nums; ?></div>
        <?php endif; ?>
      </div>
    </v-card>

    <div class="users-modal-backdrop" id="bulkRoleModal" role="dialog" aria-modal="true" aria-labelledby="bulkRoleModalLabel" hidden>
      <div class="users-modal">
        <div class="users-modal-head">
          <h2 class="users-modal-title" id="bulkRoleModalLabel"><?php echo html_escape(t('bulk_assign_roles')); ?></h2>
          <button type="button" class="profile-icon-btn" id="bulkRoleModalClose" aria-label="<?php echo html_escape(t('cancel')); ?>">
            <span class="mdi mdi-close" aria-hidden="true"></span>
          </button>
        </div>
        <div class="users-modal-body" id="roleAssignmentContent">
          <p class="users-modal-loading"><?php echo html_escape(t('loading')); ?>...</p>
        </div>
        <div class="users-modal-foot">
          <button type="button" class="profile-btn" id="bulkRoleModalCancel"><?php echo html_escape(t('cancel')); ?></button>
          <button type="button" class="profile-btn is-primary" id="assignRolesBtn" style="display: none;">
            <?php echo html_escape(t('assign_roles')); ?>
          </button>
          <button type="button" class="profile-btn is-danger" id="removeRolesBtn" style="display: none;">
            <?php echo html_escape(t('remove_roles')); ?>
          </button>
        </div>
      </div>
    </div>
  <?php else: ?>
    <div class="schemas-note is-info" role="status">
      <span class="mdi mdi-information-outline" aria-hidden="true"></span>
      <span><?php echo html_escape(t('no_records_found')); ?></span>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php ob_start(); ?>
<script>
(function () {
  var feedbackEl = document.getElementById('users-feedback');
  var selectAll = document.getElementById('select-all-users');
  var toolbar = document.getElementById('bulk-actions-toolbar');
  var countEl = document.getElementById('bulk-selected-count');
  var clearBtn = document.getElementById('bulk-clear-btn');
  var modal = document.getElementById('bulkRoleModal');
  var modalTitle = document.getElementById('bulkRoleModalLabel');
  var modalContent = document.getElementById('roleAssignmentContent');
  var modalClose = document.getElementById('bulkRoleModalClose');
  var modalCancel = document.getElementById('bulkRoleModalCancel');
  var assignBtn = document.getElementById('assignRolesBtn');
  var removeBtn = document.getElementById('removeRolesBtn');

  if (!toolbar) return;

  var urls = {
    bulkAction: <?php echo json_encode(site_url('admin/users/bulk_action'), JSON_HEX_TAG); ?>,
    assignRoles: <?php echo json_encode(site_url('admin/users/bulk_assign_roles'), JSON_HEX_TAG); ?>,
    processAssign: <?php echo json_encode(site_url('admin/users/process_bulk_assign_roles'), JSON_HEX_TAG); ?>,
    removeRoles: <?php echo json_encode(site_url('admin/users/bulk_remove_roles'), JSON_HEX_TAG); ?>,
    processRemove: <?php echo json_encode(site_url('admin/users/process_bulk_remove_roles'), JSON_HEX_TAG); ?>
  };

  var labels = {
    selectUsers: <?php echo json_encode(t('please_select_users'), JSON_HEX_TAG); ?>,
    failed: <?php echo json_encode(t('operation_failed'), JSON_HEX_TAG); ?>,
    error: <?php echo json_encode(t('error_occurred'), JSON_HEX_TAG); ?>,
    loading: <?php echo json_encode(t('loading'), JSON_HEX_TAG); ?>,
    assignTitle: <?php echo json_encode(t('bulk_assign_roles'), JSON_HEX_TAG); ?>,
    removeTitle: <?php echo json_encode(t('remove_roles'), JSON_HEX_TAG); ?>,
    assignBtn: <?php echo json_encode(t('assign_roles'), JSON_HEX_TAG); ?>,
    removeBtn: <?php echo json_encode(t('remove_roles'), JSON_HEX_TAG); ?>
  };

  function showFeedback(msg) {
    if (!feedbackEl) return;
    feedbackEl.textContent = msg;
    feedbackEl.style.display = 'flex';
  }

  function clearFeedback() {
    if (!feedbackEl) return;
    feedbackEl.textContent = '';
    feedbackEl.style.display = 'none';
  }

  function getCheckboxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.user-checkbox'));
  }

  function getSelectedIds() {
    return getCheckboxes().filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
  }

  function updateToolbar() {
    var boxes = getCheckboxes();
    var selected = 0;
    boxes.forEach(function (cb) {
      var tr = cb.closest('tr');
      if (cb.checked) {
        selected++;
        if (tr) tr.classList.add('is-selected');
      } else if (tr) {
        tr.classList.remove('is-selected');
      }
    });
    if (countEl) countEl.textContent = String(selected);
    toolbar.style.display = selected > 0 ? 'flex' : 'none';
    if (selectAll) {
      selectAll.checked = selected > 0 && selected === boxes.length;
      selectAll.indeterminate = selected > 0 && selected < boxes.length;
    }
  }

  if (selectAll) {
    selectAll.addEventListener('change', function () {
      var checked = selectAll.checked;
      getCheckboxes().forEach(function (cb) { cb.checked = checked; });
      updateToolbar();
    });
  }

  getCheckboxes().forEach(function (cb) {
    cb.addEventListener('change', updateToolbar);
  });

  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      getCheckboxes().forEach(function (cb) { cb.checked = false; });
      updateToolbar();
    });
  }

  function performBulkAction(action, userIds) {
    clearFeedback();
    var body = new FormData();
    body.append('action', action);
    body.append('user_ids', JSON.stringify(userIds));
    fetch(urls.bulkAction, {
      method: 'POST',
      body: body,
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.success) {
          window.location.reload();
        } else {
          showFeedback((data && data.message) || labels.failed);
        }
      })
      .catch(function () {
        showFeedback(labels.error);
      });
  }

  function openModal(mode, userIds) {
    if (!modal) return;
    clearFeedback();
    var isAssign = mode === 'assign';
    modalTitle.textContent = isAssign ? labels.assignTitle : labels.removeTitle;
    modalContent.innerHTML = '<p class="users-modal-loading"></p>';
    modalContent.querySelector('p').textContent = labels.loading + '...';
    assignBtn.style.display = 'none';
    removeBtn.style.display = 'none';
    modal.hidden = false;

    var url = (isAssign ? urls.assignRoles : urls.removeRoles) + '?user_ids=' + encodeURIComponent(userIds.join(','));
    fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.text();
      })
      .then(function (html) {
        modalContent.innerHTML = html;
        if (isAssign) {
          assignBtn.textContent = labels.assignBtn + ' (' + userIds.length + ')';
          assignBtn.style.display = 'inline-flex';
        } else {
          var hasChecks = modalContent.querySelectorAll('input[type="checkbox"]').length > 0;
          if (hasChecks) {
            removeBtn.textContent = labels.removeBtn + ' (' + userIds.length + ')';
            removeBtn.style.display = 'inline-flex';
          }
        }
      })
      .catch(function () {
        var note = document.createElement('div');
        note.className = 'schemas-note is-error';
        note.textContent = labels.error;
        modalContent.innerHTML = '';
        modalContent.appendChild(note);
      });
  }

  function closeModal() {
    if (modal) modal.hidden = true;
  }

  function submitModalForm(url) {
    var form = modalContent.querySelector('form');
    if (!form) return;
    fetch(url, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        closeModal();
        window.location.reload();
      })
      .catch(function () {
        var note = document.createElement('div');
        note.className = 'schemas-note is-error';
        note.textContent = labels.error;
        modalContent.insertBefore(note, modalContent.firstChild);
      });
  }

  Array.prototype.slice.call(toolbar.querySelectorAll('[data-bulk-action]')).forEach(function (btn) {
    btn.addEventListener('click', function () {
      var action = btn.getAttribute('data-bulk-action');
      var userIds = getSelectedIds();
      if (userIds.length === 0) {
        showFeedback(labels.selectUsers);
        return;
      }
      if (action === 'delete') {
        if (window.confirm('Are you sure you want to delete ' + userIds.length + ' user(s)? This action cannot be undone.')) {
          performBulkAction('delete', userIds);
        }
      } else if (action === 'activate') {
        if (window.confirm('Are you sure you want to activate ' + userIds.length + ' user(s)?')) {
          performBulkAction('activate', userIds);
        }
      } else if (action === 'deactivate') {
        if (window.confirm('Are you sure you want to deactivate ' + userIds.length + ' user(s)?')) {
          performBulkAction('deactivate', userIds);
        }
      } else if (action === 'assign-roles') {
        openModal('assign', userIds);
      } else if (action === 'remove-roles') {
        openModal('remove', userIds);
      }
    });
  });

  if (modalClose) modalClose.addEventListener('click', closeModal);
  if (modalCancel) modalCancel.addEventListener('click', closeModal);
  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeModal();
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal && !modal.hidden) closeModal();
  });
  if (assignBtn) assignBtn.addEventListener('click', function () { submitModalForm(urls.processAssign); });
  if (removeBtn) removeBtn.addEventListener('click', function () { submitModalForm(urls.processRemove); });
})();
</script>
<?php
$extra_scripts = ob_get_clean();

$this->load->view('admin/_shell_end', array(
    'translations' => isset($translations) ? $translations : null,
    'extra_scripts' => $extra_scripts,
));
?>
