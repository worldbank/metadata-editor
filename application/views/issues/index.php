<!DOCTYPE html>
<html>

<head>
  <title><?php echo html_escape($this->lang->line('issues') ?: 'Issues'); ?></title>
  <link rel="icon" href="<?php echo base_url();?>favicon.ico">
  <link href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700,900" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/mdi.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/vuetify.min.css" rel="stylesheet">
  <link href="<?php echo base_url();?>vue-app/assets/styles.css?v=<?php echo @filemtime(FCPATH.'vue-app/assets/styles.css');?>" rel="stylesheet">
  <script src="<?php echo base_url();?>vue-app/assets/jquery.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/bootstrap.bundle.min.js"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
  <?php
    $user = $this->session->userdata('username');
    $this->load->helper('user_access');
    $user_info = array_merge(array(
      'username' => $user,
      'is_logged_in' => !empty($user),
      'is_admin' => $this->ion_auth->is_admin(),
      'can_access_site_admin' => $this->ion_auth->can_access_site_admin(),
      'can_access_admin_dashboard' => $this->ion_auth->can_access_admin_dashboard(),
    ), registry_acl_user_info_flags());
  ?>
</head>

<body class="layout-top-nav">
  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

  <div id="app" data-app>
    <div class="wrapper">
      <v-app>
        <vue-global-site-header></vue-global-site-header>
        <global-sidebar active="issues"></global-sidebar>
        <page-confirm-dialog></page-confirm-dialog>

        <div class="container-fluid projects-page codelists-page" v-cloak>
          <div class="projects-head">
            <h1 class="projects-title">{{ $t('issues') }}</h1>
          </div>

          <div v-if="feedback" class="schemas-note mb-4 d-flex align-center" :class="feedback.error ? 'is-error' : 'is-info'" style="gap: 8px;" role="status">
            <v-icon small>{{ feedback.error ? 'mdi-alert-circle-outline' : 'mdi-check-circle-outline' }}</v-icon>
            <span class="flex-grow-1">{{ feedback.text }}</span>
            <v-btn icon x-small @click="feedback = null" :aria-label="$t('clear')">
              <v-icon small>mdi-close</v-icon>
            </v-btn>
          </div>

          <div class="projects-tabs" role="tablist">
            <button
              type="button"
              role="tab"
              class="projects-tab d-inline-flex align-center"
              :class="{ 'is-on': statusScope === 'open' }"
              :aria-selected="statusScope === 'open' ? 'true' : 'false'"
              @click="setScope('open')"
            >
              <v-icon small class="mr-1" :color="statusScope === 'open' ? 'primary' : ''">mdi-alert-circle-outline</v-icon>
              <span>{{ $t('open') }}</span>
              <span class="page-group-count ml-2">{{ openCount.toLocaleString() }}</span>
            </button>
            <button
              type="button"
              role="tab"
              class="projects-tab d-inline-flex align-center"
              :class="{ 'is-on': statusScope === 'closed' }"
              :aria-selected="statusScope === 'closed' ? 'true' : 'false'"
              @click="setScope('closed')"
            >
              <v-icon small class="mr-1" :color="statusScope === 'closed' ? 'primary' : ''">mdi-check-circle-outline</v-icon>
              <span>{{ $t('closed') }}</span>
              <span class="page-group-count ml-2">{{ closedCount.toLocaleString() }}</span>
            </button>
          </div>

          <div class="projects-toolbar">
            <div class="projects-search">
              <v-icon small>mdi-magnify</v-icon>
              <input
                type="text"
                dir="auto"
                v-model="search"
                :placeholder="$t('placeholder_search_issues')"
                :aria-label="$t('placeholder_search_issues')"
                @input="onSearchInput"
                @keyup.enter="submitSearch"
              >
              <button
                v-if="search"
                type="button"
                class="projects-search-clear"
                :title="$t('clear')"
                :aria-label="$t('clear')"
                @click="clearSearch"
              >
                <v-icon small>mdi-close</v-icon>
              </button>
            </div>

            <v-menu offset-y nudge-bottom="4" :close-on-content-click="false">
              <template v-slot:activator="{ on, attrs }">
                <button type="button" class="projects-filter" :class="{ 'is-on': filters.status.length > 0 }" v-bind="attrs" v-on="on">
                  <span>{{ filterButtonLabel('status', $t('filter_status')) }}</span>
                  <v-icon small>mdi-chevron-down</v-icon>
                </button>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item v-for="opt in scopedStatusOptions" :key="opt.value" @click="toggleFilter('status', opt.value)">
                  <v-list-item-title>{{ opt.text }}</v-list-item-title>
                  <v-icon v-if="filters.status.indexOf(opt.value) !== -1" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
              </v-list>
            </v-menu>

            <v-menu offset-y nudge-bottom="4" :close-on-content-click="false">
              <template v-slot:activator="{ on, attrs }">
                <button type="button" class="projects-filter" :class="{ 'is-on': filters.severity.length > 0 }" v-bind="attrs" v-on="on">
                  <span>{{ filterButtonLabel('severity', $t('filter_severity')) }}</span>
                  <v-icon small>mdi-chevron-down</v-icon>
                </button>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item v-for="opt in severityOptions" :key="opt.value" @click="toggleFilter('severity', opt.value)">
                  <v-list-item-title>{{ opt.text }}</v-list-item-title>
                  <v-icon v-if="filters.severity.indexOf(opt.value) !== -1" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
              </v-list>
            </v-menu>

            <v-menu offset-y nudge-bottom="4" :close-on-content-click="false">
              <template v-slot:activator="{ on, attrs }">
                <button type="button" class="projects-filter" :class="{ 'is-on': filters.category.length > 0 }" v-bind="attrs" v-on="on">
                  <span>{{ filterButtonLabel('category', $t('filter_category')) }}</span>
                  <v-icon small>mdi-chevron-down</v-icon>
                </button>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item v-for="opt in categoryOptions" :key="opt.value" @click="toggleFilter('category', opt.value)">
                  <v-list-item-title>{{ opt.text }}</v-list-item-title>
                  <v-icon v-if="filters.category.indexOf(opt.value) !== -1" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
              </v-list>
            </v-menu>

            <v-menu offset-y nudge-bottom="4" :close-on-content-click="false">
              <template v-slot:activator="{ on, attrs }">
                <button type="button" class="projects-filter" :class="{ 'is-on': filters.applied.length > 0 }" v-bind="attrs" v-on="on">
                  <span>{{ filterButtonLabel('applied', $t('filter_applied')) }}</span>
                  <v-icon small>mdi-chevron-down</v-icon>
                </button>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item v-for="opt in appliedOptions" :key="opt.value" @click="toggleFilter('applied', opt.value)">
                  <v-list-item-title>{{ opt.text }}</v-list-item-title>
                  <v-icon v-if="filters.applied.indexOf(opt.value) !== -1" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
              </v-list>
            </v-menu>

            <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('filter_clear') }}</button>
            <span class="flex-grow-1"></span>
            <span v-if="!loading && !loadError" class="projects-count">{{ total.toLocaleString() }}</span>
          </div>

          <div v-if="loading && !issues.length" class="page-card templates-state page-empty-state">
            <v-progress-circular indeterminate color="primary"></v-progress-circular>
            <div>{{ $t('loading_issues') }}</div>
          </div>

          <div v-else-if="loadError" class="page-card templates-state page-empty-state">
            <v-icon size="40">mdi-alert-circle-outline</v-icon>
            <div>{{ loadError }}</div>
            <v-btn class="page-btn" small outlined @click="loadIssues">{{ $t('retry') }}</v-btn>
          </div>

          <div v-else-if="!issues.length" class="page-card templates-state page-empty-state">
            <v-icon size="40">{{ statusScope === 'closed' ? 'mdi-check-circle-outline' : 'mdi-alert-circle-outline' }}</v-icon>
            <div>{{ $t('no_issues_found') }}</div>
            <div v-if="hasFilters" class="text-caption grey--text">{{ $t('try_adjusting_filters') }}</div>
            <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('filter_clear') }}</button>
          </div>

          <v-card v-else class="page-card projects-card">
            <v-progress-linear v-if="loading" indeterminate height="2" color="primary"></v-progress-linear>
            <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
              <table class="table page-table projects-table codelists-table">
                <thead>
                  <tr>
                    <th class="projects-col-check">
                      <input
                        type="checkbox"
                        :checked="allSelected"
                        :indeterminate.prop="someSelected"
                        :disabled="!issues.length || bulkBusy"
                        :aria-label="$t('select_all') || 'Select all'"
                        @change="toggleSelectAll"
                      >
                    </th>
                    <th :aria-sort="ariaSort('title')">
                      <div v-if="selected.length" class="projects-batch">
                        <span class="projects-batch-count" aria-live="polite">{{ selectedLabel }}</span>
                        <v-menu offset-y nudge-bottom="4">
                          <template v-slot:activator="{ on, attrs }">
                            <button type="button" class="projects-batch-button" :disabled="bulkBusy" v-bind="attrs" v-on="on">
                              {{ $t('issue_status') }}
                              <v-icon x-small>mdi-chevron-down</v-icon>
                            </button>
                          </template>
                          <v-list dense class="datafiles-menu">
                            <v-list-item @click="bulkUpdateStatus('accepted')">
                              <v-list-item-icon><v-icon small>mdi-check</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('action_accept') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="bulkUpdateStatus('fixed')">
                              <v-list-item-icon><v-icon small>mdi-wrench</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('action_mark_fixed') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="bulkUpdateStatus('dismissed')">
                              <v-list-item-icon><v-icon small>mdi-minus-circle-outline</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('action_dismiss') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="bulkUpdateStatus('false_positive')">
                              <v-list-item-icon><v-icon small>mdi-alert-remove-outline</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('bulk_false_positive') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="bulkUpdateStatus('rejected')">
                              <v-list-item-icon><v-icon small>mdi-close</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('action_reject') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item v-if="statusScope === 'closed'" @click="bulkUpdateStatus('open')">
                              <v-list-item-icon><v-icon small>mdi-refresh</v-icon></v-list-item-icon>
                              <v-list-item-title>{{ $t('action_reopen') }}</v-list-item-title>
                            </v-list-item>
                          </v-list>
                        </v-menu>
                        <button type="button" class="projects-batch-button codelists-batch-danger" :disabled="bulkBusy" @click="bulkDelete">
                          {{ $t('action_delete') }}
                        </button>
                        <button type="button" class="projects-link" :disabled="bulkBusy" @click="selected = []">
                          {{ $t('clear') }}
                        </button>
                      </div>
                      <button v-else type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'title' }" @click="setSort('title')">
                        <span>{{ $t('issue_title') }}</span>
                        <v-icon x-small>{{ sortIcon('title') }}</v-icon>
                      </button>
                    </th>
                    <th class="codelists-col-status" :aria-sort="ariaSort('severity')">
                      <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'severity' }" @click="setSort('severity')">
                        <span>{{ $t('issue_severity') }}</span>
                        <v-icon x-small>{{ sortIcon('severity') }}</v-icon>
                      </button>
                    </th>
                    <th class="codelists-col-status" :aria-sort="ariaSort('status')">
                      <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'status' }" @click="setSort('status')">
                        <span>{{ $t('issue_status') }}</span>
                        <v-icon x-small>{{ sortIcon('status') }}</v-icon>
                      </button>
                    </th>
                    <th class="codelists-col-agency">{{ $t('user') }}</th>
                    <th class="codelists-col-date" :aria-sort="ariaSort('created')">
                      <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'created' }" @click="setSort('created')">
                        <span>{{ $t('activity_created') }}</span>
                        <v-icon x-small>{{ sortIcon('created') }}</v-icon>
                      </button>
                    </th>
                    <th class="projects-col-actions"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in issues" :key="item.id" :class="{ 'is-selected': isSelected(item) }">
                    <td class="projects-col-check">
                      <input
                        type="checkbox"
                        :checked="isSelected(item)"
                        :disabled="bulkBusy"
                        :aria-label="'#' + item.id + ' ' + (item.title || '')"
                        @change="toggleSelect(item)"
                      >
                    </td>
                    <td>
                      <div class="projects-item">
                        <div class="projects-thumb codelists-thumb" aria-hidden="true">
                          <v-icon size="18" :color="isOpenStatus(item.status) ? 'primary' : 'grey'">
                            {{ isOpenStatus(item.status) ? 'mdi-alert-circle-outline' : 'mdi-check-circle-outline' }}
                          </v-icon>
                        </div>
                        <div class="projects-item-body">
                          <div class="d-flex align-center flex-wrap" style="gap: 6px;">
                            <span class="codelists-mono projects-not-shared">#{{ item.id }}</span>
                            <a :href="issueUrl(item)" class="projects-item-title" dir="auto">{{ item.title || '(no title)' }}</a>
                            <span v-if="Number(item.applied) === 1" class="templates-badge is-default">{{ $t('issue_applied') }}</span>
                          </div>
                          <div class="projects-item-sub">
                            <span v-if="item.category" class="issues-category-chip">{{ getFilterLabel('category', item.category) }}</span>
                            <a :href="projectUrl(item)" target="_blank" rel="noopener noreferrer" class="projects-link" dir="auto">
                              {{ item.project_title || ('Project ' + item.project_id) }}
                            </a>
                          </div>
                        </div>
                      </div>
                    </td>
                    <td class="codelists-col-status">
                      <span v-if="item.severity" class="templates-badge" :class="severityBadgeClass(item.severity)">
                        {{ formatSeverity(item.severity) }}
                      </span>
                      <span v-else class="projects-not-shared">–</span>
                    </td>
                    <td class="codelists-col-status">
                      <span class="templates-badge" :class="statusBadgeClass(item.status)">
                        {{ formatStatus(item.status) }}
                      </span>
                    </td>
                    <td class="codelists-col-agency">
                      <span v-if="item.created_by_username" class="codelists-muted issues-user-name" :title="item.created_by_username">{{ item.created_by_username }}</span>
                      <span v-else class="projects-not-shared">–</span>
                    </td>
                    <td class="codelists-col-date" :title="formatDateTitle(item.created)">
                      {{ formatDate(item.created) }}
                    </td>
                    <td class="projects-col-actions">
                      <v-btn icon small :href="issueUrl(item)" :title="$t('action_view')" :aria-label="$t('action_view') + ' #' + item.id">
                        <v-icon small>mdi-chevron-right</v-icon>
                      </v-btn>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="total > perPage || page > 1" class="codelists-pager">
              <span class="projects-count">
                {{ (pageOffset + 1).toLocaleString() }}–{{ Math.min(pageOffset + perPage, total).toLocaleString() }} of {{ total.toLocaleString() }}
              </span>
              <div class="d-flex align-center" style="gap: 4px;">
                <v-btn icon small class="page-btn" :disabled="page <= 1 || loading" @click="prevPage" aria-label="Previous page">
                  <v-icon small>mdi-chevron-left</v-icon>
                </v-btn>
                <v-btn icon small class="page-btn" :disabled="pageOffset + perPage >= total || loading" @click="nextPage" aria-label="Next page">
                  <v-icon small>mdi-chevron-right</v-icon>
                </v-btn>
              </div>
            </div>
          </v-card>
        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/moment-with-locales.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vuetify.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/axios.min.js"></script>

  <script>
    <?php
      echo $this->load->view('vue/vue-global-eventbus.js', null, true);
      echo $this->load->view('editor_common/global-site-header-component.js', null, true);
      echo $this->load->view('editor_common/global-sidebar-component.js', null, true);
      echo $this->load->view('metadata_editor/vue-page-confirm-component.js', null, true);
    ?>
  </script>

  <script>
    (function () {
      var translations = <?php echo json_encode(isset($translations) ? $translations : array(), JSON_UNESCAPED_UNICODE); ?>;
      var i18n = new VueI18n({ locale: 'default', messages: { default: translations } });
      var vuetify = new Vuetify({
        theme: {
          themes: {
            light: {
              primary: '#526bc7',
              'primary-dark': '#0c1a4d',
              secondary: '#b0bec5',
              accent: '#8c9eff',
              error: '#b71c1c'
            }
          }
        }
      });

      var siteBase = (typeof CI !== 'undefined' && CI.site_url ? CI.site_url : '').replace(/\/+$/, '');
      var apiBase = siteBase + '/api/issues';

      new Vue({
        el: '#app',
        i18n: i18n,
        vuetify: vuetify,
        data: function () {
          return {
            issues: [],
            total: 0,
            openCount: 0,
            closedCount: 0,
            selected: [],
            statusScope: 'open',
            search: '',
            sortBy: 'created',
            sortOrder: 'desc',
            page: 1,
            perPage: 15,
            loading: false,
            bulkBusy: false,
            loadError: null,
            feedback: null,
            filters: {
              status: [],
              category: [],
              severity: [],
              applied: []
            },
            statusOptions: [
              { text: this.$t('status_open'), value: 'open' },
              { text: this.$t('status_accepted'), value: 'accepted' },
              { text: this.$t('status_fixed'), value: 'fixed' },
              { text: this.$t('status_rejected'), value: 'rejected' },
              { text: this.$t('status_dismissed'), value: 'dismissed' },
              { text: this.$t('status_false_positive'), value: 'false_positive' }
            ],
            categoryOptions: [
              { text: this.$t('category_typo_wording'), value: 'typo_wording' },
              { text: this.$t('category_inconsistency'), value: 'inconsistency' },
              { text: this.$t('category_missing_data'), value: 'missing_data' },
              { text: this.$t('category_format_issue'), value: 'format_issue' },
              { text: this.$t('category_completeness'), value: 'completeness' },
              { text: this.$t('category_other'), value: 'other' }
            ],
            severityOptions: [
              { text: this.$t('severity_critical'), value: 'critical' },
              { text: this.$t('severity_high'), value: 'high' },
              { text: this.$t('severity_medium'), value: 'medium' },
              { text: this.$t('severity_low'), value: 'low' }
            ],
            appliedOptions: [
              { text: this.$t('issue_applied'), value: '1' },
              { text: this.$t('issue_not_applied'), value: '0' }
            ],
            _searchTimer: null
          };
        },
        computed: {
          pageOffset: function () {
            return (this.page - 1) * this.perPage;
          },
          scopedStatusOptions: function () {
            if (this.statusScope === 'open') {
              return this.statusOptions.filter(function (o) {
                return o.value === 'open' || o.value === 'accepted';
              });
            }
            return this.statusOptions.filter(function (o) {
              return o.value === 'fixed' || o.value === 'rejected' || o.value === 'dismissed' || o.value === 'false_positive';
            });
          },
          hasFilters: function () {
            return (this.search || '').trim() !== '' ||
              this.filters.status.length > 0 ||
              this.filters.category.length > 0 ||
              this.filters.severity.length > 0 ||
              this.filters.applied.length > 0;
          },
          allSelected: function () {
            return this.issues.length > 0 && this.selected.length === this.issues.length;
          },
          someSelected: function () {
            return this.selected.length > 0 && this.selected.length < this.issues.length;
          },
          selectedLabel: function () {
            return String(this.$t('activity_selected')).replace(':count', this.selected.length);
          }
        },
        created: function () {
          this.readFromUrl();
          this.loadIssues();
        },
        methods: {
          extractError: function (err, fallback) {
            if (err && err.response && err.response.data && err.response.data.message) {
              return err.response.data.message;
            }
            return (err && err.message) ? err.message : (fallback || 'Request failed.');
          },
          setFeedback: function (text, isError) {
            this.feedback = { text: text, error: Boolean(isError) };
          },
          askConfirm: function (opts) {
            if (typeof PageConfirm !== 'undefined') {
              return PageConfirm.ask(opts);
            }
            return Promise.resolve(window.confirm(opts.message));
          },
          loadIssues: function () {
            var vm = this;
            vm.loading = true;
            vm.loadError = null;

            var params = {
              limit: vm.perPage,
              offset: vm.pageOffset,
              scope: vm.statusScope,
              sort_by: vm.sortBy,
              sort_order: vm.sortOrder.toUpperCase()
            };
            var q = (vm.search || '').trim();
            if (q) params.search = q;
            if (vm.filters.status.length) params.status = vm.filters.status.join(',');
            if (vm.filters.category.length) params.category = vm.filters.category.join(',');
            if (vm.filters.severity.length) params.severity = vm.filters.severity.join(',');
            if (vm.filters.applied.length) params.applied = vm.filters.applied.join(',');

            axios.get(apiBase, { params: params })
              .then(function (res) {
                vm.loading = false;
                if (res.data && res.data.status === 'success') {
                  var rows = res.data.issues || [];
                  var total = res.data.total != null ? Number(res.data.total) : rows.length;
                  if (res.data.open_count != null) vm.openCount = Number(res.data.open_count);
                  if (res.data.closed_count != null) vm.closedCount = Number(res.data.closed_count);
                  if (rows.length === 0 && vm.page > 1 && total > 0) {
                    vm.page = Math.ceil(total / vm.perPage);
                    vm.loadIssues();
                    return;
                  }
                  vm.issues = rows;
                  vm.total = total;
                  vm.selected = [];
                  vm.updateUrl();
                } else {
                  vm.issues = [];
                  vm.total = 0;
                  vm.loadError = (res.data && res.data.message) || vm.$t('error_load_issues');
                }
              })
              .catch(function (err) {
                vm.loading = false;
                vm.issues = [];
                vm.total = 0;
                vm.loadError = vm.extractError(err, vm.$t('error_load_issues'));
              });
          },
          setScope: function (scope) {
            if (this.statusScope === scope) return;
            this.statusScope = scope;
            this.filters.status = [];
            this.page = 1;
            this.loadIssues();
          },
          onSearchInput: function () {
            var vm = this;
            if (vm._searchTimer) clearTimeout(vm._searchTimer);
            vm._searchTimer = setTimeout(function () {
              vm.page = 1;
              vm.loadIssues();
            }, 300);
          },
          submitSearch: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.page = 1;
            this.loadIssues();
          },
          clearSearch: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.search = '';
            this.page = 1;
            this.loadIssues();
          },
          toggleFilter: function (type, value) {
            var arr = this.filters[type].slice();
            var idx = arr.indexOf(value);
            if (idx === -1) {
              arr.push(value);
            } else {
              arr.splice(idx, 1);
            }
            this.filters[type] = arr;
            this.page = 1;
            this.loadIssues();
          },
          clearFilters: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.search = '';
            this.filters = { status: [], category: [], severity: [], applied: [] };
            this.page = 1;
            this.loadIssues();
          },
          filterButtonLabel: function (type, baseLabel) {
            var vals = this.filters[type] || [];
            if (vals.length === 0) return baseLabel;
            if (vals.length === 1) return this.getFilterLabel(type, vals[0]);
            return baseLabel + ' (' + vals.length + ')';
          },
          getFilterLabel: function (type, value) {
            var maps = {
              status: this.statusOptions,
              category: this.categoryOptions,
              severity: this.severityOptions,
              applied: this.appliedOptions
            };
            var list = maps[type] || [];
            for (var i = 0; i < list.length; i++) {
              if (list[i].value === value) return list[i].text;
            }
            return value;
          },
          setSort: function (col) {
            if (this.sortBy === col) {
              this.sortOrder = this.sortOrder === 'asc' ? 'desc' : 'asc';
            } else {
              this.sortBy = col;
              this.sortOrder = (col === 'created' || col === 'severity') ? 'desc' : 'asc';
            }
            this.page = 1;
            this.loadIssues();
          },
          sortIcon: function (col) {
            if (this.sortBy !== col) return 'mdi-unfold-more-horizontal';
            return this.sortOrder === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down';
          },
          ariaSort: function (col) {
            if (this.sortBy !== col) return 'none';
            return this.sortOrder === 'asc' ? 'ascending' : 'descending';
          },
          prevPage: function () {
            if (this.page > 1 && !this.loading) {
              this.page--;
              this.loadIssues();
            }
          },
          nextPage: function () {
            if (this.pageOffset + this.perPage < this.total && !this.loading) {
              this.page++;
              this.loadIssues();
            }
          },
          isSelected: function (item) {
            return this.selected.indexOf(item.id) !== -1;
          },
          toggleSelect: function (item) {
            var idx = this.selected.indexOf(item.id);
            if (idx === -1) {
              this.selected.push(item.id);
            } else {
              this.selected.splice(idx, 1);
            }
          },
          toggleSelectAll: function () {
            if (this.allSelected) {
              this.selected = [];
            } else {
              this.selected = this.issues.map(function (i) { return i.id; });
            }
          },
          bulkUpdateStatus: function (status) {
            var vm = this;
            if (!vm.selected.length) return;
            vm.bulkBusy = true;
            vm.feedback = null;
            axios.post(apiBase + '/bulk_status', { ids: vm.selected, status: status })
              .then(function (res) {
                vm.bulkBusy = false;
                if (res.data && res.data.status === 'success') {
                  var n = res.data.affected != null ? res.data.affected : vm.selected.length;
                  vm.setFeedback(String(vm.$t('issues_updated')).replace(':count', n), false);
                  vm.selected = [];
                  vm.loadIssues();
                } else {
                  vm.setFeedback((res.data && res.data.message) || vm.$t('error_update_status'), true);
                }
              })
              .catch(function (err) {
                vm.bulkBusy = false;
                vm.setFeedback(vm.extractError(err, vm.$t('error_update_status')), true);
              });
          },
          bulkDelete: function () {
            var vm = this;
            if (!vm.selected.length) return;
            var count = vm.selected.length;
            vm.askConfirm({
              title: vm.$t('action_delete_selected'),
              message: String(vm.$t('confirm_delete_selected')).replace(':count', count),
              confirmLabel: vm.$t('action_delete'),
              danger: true
            }).then(function (ok) {
              if (!ok) return;
              vm.bulkBusy = true;
              vm.feedback = null;
              axios.post(apiBase + '/bulk_delete', { ids: vm.selected })
                .then(function (res) {
                  vm.bulkBusy = false;
                  if (res.data && res.data.status === 'success') {
                    var n = res.data.affected != null ? res.data.affected : count;
                    vm.setFeedback(String(vm.$t('issues_deleted')).replace(':count', n), false);
                    vm.selected = [];
                    vm.loadIssues();
                  } else {
                    vm.setFeedback((res.data && res.data.message) || vm.$t('error_delete_issue'), true);
                  }
                })
                .catch(function (err) {
                  vm.bulkBusy = false;
                  vm.setFeedback(vm.extractError(err, vm.$t('error_delete_issue')), true);
                });
            });
          },
          isOpenStatus: function (status) {
            return status === 'open' || status === 'accepted';
          },
          formatStatus: function (status) {
            var key = 'status_' + status;
            return this.$te(key) ? this.$t(key) : (status || '').replace(/_/g, ' ');
          },
          formatSeverity: function (severity) {
            var key = 'severity_' + severity;
            return this.$te(key) ? this.$t(key) : (severity || '');
          },
          severityBadgeClass: function (severity) {
            if (severity === 'critical' || severity === 'high') return 'is-error';
            if (severity === 'medium') return 'is-draft';
            if (severity === 'low') return 'is-info';
            return '';
          },
          statusBadgeClass: function (status) {
            if (status === 'fixed') return 'is-default';
            if (status === 'open' || status === 'accepted') return 'is-info';
            if (status === 'rejected') return 'is-error';
            if (status === 'false_positive') return 'is-draft';
            return '';
          },
          formatDate: function (ts) {
            if (!ts) return '–';
            return moment.unix(Number(ts)).format('YYYY-MM-DD');
          },
          formatDateTitle: function (ts) {
            if (!ts) return '';
            return moment.unix(Number(ts)).format('YYYY-MM-DD HH:mm');
          },
          issueUrl: function (item) {
            return siteBase + '/issues/edit/' + encodeURIComponent(item.id);
          },
          projectUrl: function (item) {
            return siteBase + '/editor/edit/' + encodeURIComponent(item.project_id);
          },
          updateUrl: function () {
            var params = new URLSearchParams();
            if ((this.search || '').trim()) params.set('q', this.search.trim());
            if (this.statusScope !== 'open') params.set('scope', this.statusScope);
            if (this.sortBy !== 'created' || this.sortOrder !== 'desc') {
              params.set('sort', this.sortBy);
              params.set('dir', this.sortOrder);
            }
            if (this.page > 1) params.set('page', String(this.page));
            var vm = this;
            ['status', 'category', 'severity', 'applied'].forEach(function (key) {
              if (vm.filters[key] && vm.filters[key].length) {
                params.set(key, vm.filters[key].join(','));
              }
            });
            var qs = params.toString();
            history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
          },
          readFromUrl: function () {
            var params = new URLSearchParams(window.location.search);
            if (params.get('q')) this.search = params.get('q');
            var scope = params.get('scope');
            if (scope === 'open' || scope === 'closed') this.statusScope = scope;
            var sort = params.get('sort');
            if (sort) {
              var legacy = {
                created_desc: ['created', 'desc'],
                created_asc: ['created', 'asc'],
                title_asc: ['title', 'asc'],
                title_desc: ['title', 'desc'],
                severity_desc: ['severity', 'desc']
              };
              if (legacy[sort]) {
                this.sortBy = legacy[sort][0];
                this.sortOrder = legacy[sort][1];
              } else if (['created', 'title', 'severity', 'status'].indexOf(sort) !== -1) {
                this.sortBy = sort;
                this.sortOrder = params.get('dir') === 'asc' ? 'asc' : 'desc';
              }
            }
            var page = parseInt(params.get('page'), 10);
            if (!isNaN(page) && page > 0) this.page = page;
            var vm = this;
            ['status', 'category', 'severity', 'applied'].forEach(function (key) {
              var val = params.get(key);
              if (val) vm.filters[key] = val.split(',').filter(Boolean);
            });
          }
        }
      });
    })();
  </script>
</body>

</html>
