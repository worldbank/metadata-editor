<!DOCTYPE html>
<html>

<head>
  <title><?php echo html_escape($this->lang->line('tags') ?: 'Tags'); ?></title>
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
    $this->load->library('Editor_acl');
    $can_delete_tag = false;
    try {
      $can_delete_tag = (bool) $this->editor_acl->has_access('tag', 'delete');
    } catch (Exception $e) {
      $can_delete_tag = false;
    }
    $user_info = array_merge(array(
      'username' => $user,
      'is_logged_in' => !empty($user),
      'is_admin' => $this->ion_auth->is_admin(),
      'can_access_site_admin' => $this->ion_auth->can_access_site_admin(),
      'can_access_admin_dashboard' => $this->ion_auth->can_access_admin_dashboard(),
      'can_delete_tag' => $can_delete_tag,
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
        <global-sidebar active="tags"></global-sidebar>
        <page-confirm-dialog></page-confirm-dialog>

        <div class="container-fluid projects-page codelists-page" v-cloak>
          <div class="projects-head">
            <h1 class="projects-title">{{ $t('tags') }}</h1>
            <div class="projects-head-actions">
              <v-btn
                v-if="canDeleteTag"
                class="page-btn"
                outlined
                small
                :loading="removingUnused"
                :disabled="loading || unusedCount === 0"
                @click="confirmRemoveUnused"
              >
                <v-icon small left>mdi-tag-remove-outline</v-icon>
                {{ $t('remove_unused_tags') }}
                <span v-if="unusedCount > 0" class="ml-1">({{ unusedCount.toLocaleString() }})</span>
              </v-btn>
            </div>
          </div>

          <div v-if="feedback" class="schemas-note mb-4 d-flex align-center" :class="feedback.error ? 'is-error' : 'is-info'" style="gap: 8px;" role="status">
            <v-icon small>{{ feedback.error ? 'mdi-alert-circle-outline' : 'mdi-check-circle-outline' }}</v-icon>
            <span class="flex-grow-1">{{ feedback.text }}</span>
            <v-btn icon x-small @click="feedback = null" :aria-label="$t('clear')">
              <v-icon small>mdi-close</v-icon>
            </v-btn>
          </div>

          <div class="projects-toolbar">
            <div class="projects-search">
              <v-icon small>mdi-magnify</v-icon>
              <input
                type="text"
                dir="auto"
                v-model="search"
                :placeholder="$t('search_tags_placeholder')"
                :aria-label="$t('search_tags_placeholder')"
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

            <v-menu offset-y nudge-bottom="4">
              <template v-slot:activator="{ on, attrs }">
                <button type="button" class="projects-filter" :class="{ 'is-on': usageFilter !== 'all' }" v-bind="attrs" v-on="on">
                  <span>{{ usageFilterLabel }}</span>
                  <v-icon small>mdi-chevron-down</v-icon>
                </button>
              </template>
              <v-list dense class="datafiles-menu">
                <v-list-item @click="setUsageFilter('all')">
                  <v-list-item-title>{{ $t('all_usage') }}</v-list-item-title>
                  <v-icon v-if="usageFilter === 'all'" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
                <v-list-item @click="setUsageFilter('used')">
                  <v-list-item-title>{{ $t('used_tags') }}</v-list-item-title>
                  <v-icon v-if="usageFilter === 'used'" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
                <v-list-item @click="setUsageFilter('unused')">
                  <v-list-item-title>{{ $t('unused_tags') }}</v-list-item-title>
                  <v-icon v-if="usageFilter === 'unused'" small color="primary" class="ml-3">mdi-check</v-icon>
                </v-list-item>
              </v-list>
            </v-menu>

            <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
            <span class="flex-grow-1"></span>
            <span v-if="!loading && !loadError" class="projects-count">{{ total.toLocaleString() }}</span>
          </div>

          <div v-if="loading && !tags.length" class="page-card templates-state page-empty-state">
            <v-progress-circular indeterminate color="primary"></v-progress-circular>
            <div>{{ $t('loading') }}…</div>
          </div>

          <div v-else-if="loadError" class="page-card templates-state page-empty-state">
            <v-icon size="40">mdi-alert-circle-outline</v-icon>
            <div>{{ loadError }}</div>
            <v-btn class="page-btn" small outlined @click="loadTags">{{ $t('retry') }}</v-btn>
          </div>

          <div v-else-if="!tags.length" class="page-card templates-state page-empty-state">
            <v-icon size="40">mdi-tag-outline</v-icon>
            <div>{{ hasFilters ? $t('no_tags_match') : $t('no_tags') }}</div>
            <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
          </div>

          <v-card v-else class="page-card projects-card">
            <v-progress-linear v-if="loading" indeterminate height="2" color="primary"></v-progress-linear>
            <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
              <table class="table page-table projects-table codelists-table">
                <thead>
                  <tr>
                    <th :aria-sort="ariaSort('tag')">
                      <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'tag' }" @click="setSort('tag')">
                        <span>{{ $t('tag_name') }}</span>
                        <v-icon x-small>{{ sortIcon('tag') }}</v-icon>
                      </button>
                    </th>
                    <th class="codelists-col-num" :aria-sort="ariaSort('projects')">
                      <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'projects' }" @click="setSort('projects')">
                        <span>{{ $t('projects') }}</span>
                        <v-icon x-small>{{ sortIcon('projects') }}</v-icon>
                      </button>
                    </th>
                    <th class="projects-col-actions"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in tags" :key="item.id">
                    <td>
                      <div class="projects-item align-center">
                        <div class="projects-thumb codelists-thumb" aria-hidden="true">
                          <v-icon size="18">mdi-tag-outline</v-icon>
                        </div>
                        <div class="projects-item-body d-flex align-center flex-wrap" style="gap: 6px;">
                          <a :href="projectsUrl(item)" class="projects-item-title" dir="auto">{{ item.tag }}</a>
                          <span v-if="Number(item.is_core) === 1" class="templates-badge is-info">{{ $t('core') }}</span>
                        </div>
                      </div>
                    </td>
                    <td class="codelists-col-num">
                      <a
                        v-if="item.project_count > 0"
                        :href="projectsUrl(item)"
                        class="codelists-dsd-used"
                        :title="$t('view_projects_with_tag')"
                      >{{ Number(item.project_count).toLocaleString() }}</a>
                      <span v-else class="projects-not-shared">0</span>
                    </td>
                    <td class="projects-col-actions">
                      <v-btn
                        v-if="canDeleteTag || item.project_count > 0"
                        small
                        icon
                        :loading="deletingId === item.id"
                        :title="$t('more_options')"
                        :aria-label="$t('more_options') + ': ' + item.tag"
                        aria-haspopup="menu"
                        @click.stop="showMenu($event, item)"
                      >
                        <v-icon>mdi-dots-vertical</v-icon>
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

          <v-menu v-model="menu" :position-x="menu_x" :position-y="menu_y" absolute left offset-y>
            <v-list v-if="menu_item" dense class="datafiles-menu">
              <v-list-item v-if="menu_item.project_count > 0" :href="projectsUrl(menu_item)">
                <v-list-item-icon><v-icon small>mdi-folder-outline</v-icon></v-list-item-icon>
                <v-list-item-title>{{ $t('view_projects_with_tag') }}</v-list-item-title>
              </v-list-item>
              <v-divider v-if="canDeleteTag && menu_item.project_count > 0"></v-divider>
              <v-list-item
                v-if="canDeleteTag"
                :disabled="menu_item.project_count > 0"
                :title="menu_item.project_count > 0 ? $t('tag_in_use_cannot_delete') : $t('delete')"
                @click="confirmDelete(menu_item)"
              >
                <v-list-item-icon><v-icon small color="error">mdi-delete-outline</v-icon></v-list-item-icon>
                <v-list-item-title class="error--text">{{ $t('delete') }}</v-list-item-title>
              </v-list-item>
            </v-list>
          </v-menu>
        </div>
      </v-app>
    </div>
  </div>

  <script src="<?php echo base_url();?>vue-app/assets/vue-i18n.min.js"></script>
  <script src="<?php echo base_url();?>vue-app/assets/vue.min.js"></script>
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
      var apiBase = siteBase + '/api/tags';

      new Vue({
        el: '#app',
        i18n: i18n,
        vuetify: vuetify,
        data: function () {
          return {
            tags: [],
            total: 0,
            unusedCount: 0,
            page: 1,
            perPage: 15,
            search: '',
            usageFilter: 'all',
            sortBy: 'tag',
            sortOrder: 'asc',
            loading: false,
            loadError: null,
            removingUnused: false,
            deletingId: null,
            feedback: null,
            menu: false,
            menu_x: 0,
            menu_y: 0,
            menu_item: null,
            _searchTimer: null
          };
        },
        computed: {
          canDeleteTag: function () {
            return Boolean(typeof CI !== 'undefined' && CI.user_info && CI.user_info.can_delete_tag);
          },
          pageOffset: function () {
            return (this.page - 1) * this.perPage;
          },
          hasFilters: function () {
            return (this.search || '').trim() !== '' || this.usageFilter !== 'all';
          },
          usageFilterLabel: function () {
            if (this.usageFilter === 'used') return this.$t('used_tags');
            if (this.usageFilter === 'unused') return this.$t('unused_tags');
            return this.$t('all_usage');
          }
        },
        created: function () {
          this.loadTags();
        },
        methods: {
          projectsUrl: function (item) {
            return siteBase + '/editor?tag=' + encodeURIComponent(item.id);
          },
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
          loadTags: function () {
            var vm = this;
            vm.loading = true;
            vm.loadError = null;
            var params = {
              with_counts: 1,
              limit: vm.perPage,
              offset: vm.pageOffset,
              sort_by: vm.sortBy,
              sort_order: vm.sortOrder
            };
            var q = (vm.search || '').trim();
            if (q) params.search = q;
            if (vm.usageFilter !== 'all') params.usage = vm.usageFilter;

            axios.get(apiBase, { params: params })
              .then(function (res) {
                vm.loading = false;
                if (res.data && res.data.status === 'success') {
                  var rows = res.data.tags || [];
                  var total = res.data.total != null ? Number(res.data.total) : rows.length;
                  vm.unusedCount = res.data.unused_count != null ? Number(res.data.unused_count) : 0;
                  if (rows.length === 0 && vm.page > 1 && total > 0) {
                    vm.page = Math.ceil(total / vm.perPage);
                    vm.loadTags();
                    return;
                  }
                  vm.tags = rows;
                  vm.total = total;
                } else {
                  vm.tags = [];
                  vm.total = 0;
                  vm.loadError = (res.data && res.data.message) || vm.$t('failed_to_load_tags');
                }
              })
              .catch(function (err) {
                vm.loading = false;
                vm.tags = [];
                vm.total = 0;
                vm.loadError = vm.extractError(err, vm.$t('failed_to_load_tags'));
              });
          },
          onSearchInput: function () {
            var vm = this;
            if (vm._searchTimer) clearTimeout(vm._searchTimer);
            vm._searchTimer = setTimeout(function () {
              vm.page = 1;
              vm.loadTags();
            }, 300);
          },
          submitSearch: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.page = 1;
            this.loadTags();
          },
          clearSearch: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.search = '';
            this.page = 1;
            this.loadTags();
          },
          setUsageFilter: function (val) {
            if (this.usageFilter === val) return;
            this.usageFilter = val;
            this.page = 1;
            this.loadTags();
          },
          clearFilters: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.search = '';
            this.usageFilter = 'all';
            this.page = 1;
            this.loadTags();
          },
          setSort: function (col) {
            if (this.sortBy === col) {
              this.sortOrder = this.sortOrder === 'asc' ? 'desc' : 'asc';
            } else {
              this.sortBy = col;
              this.sortOrder = col === 'projects' ? 'desc' : 'asc';
            }
            this.page = 1;
            this.loadTags();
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
              this.loadTags();
            }
          },
          nextPage: function () {
            if (this.pageOffset + this.perPage < this.total && !this.loading) {
              this.page++;
              this.loadTags();
            }
          },
          showMenu: function (e, item) {
            var vm = this;
            vm.menu = false;
            vm.menu_item = item;
            var rect = e.currentTarget.getBoundingClientRect();
            vm.menu_x = rect.right;
            vm.menu_y = rect.bottom;
            vm.$nextTick(function () {
              vm.menu = true;
            });
          },
          confirmDelete: function (item) {
            var vm = this;
            if (!item || !item.id || item.project_count > 0) return;
            vm.askConfirm({
              title: vm.$t('delete_tag_title'),
              message: 'Delete tag "' + item.tag + '"?',
              confirmLabel: vm.$t('delete'),
              danger: true
            }).then(function (ok) {
              if (!ok) return;
              vm.deletingId = item.id;
              vm.feedback = null;
              axios.post(apiBase + '/delete/' + item.id)
                .then(function (res) {
                  vm.deletingId = null;
                  if (res.data && res.data.status === 'success') {
                    vm.setFeedback(vm.$t('tag_deleted'), false);
                    vm.loadTags();
                  } else {
                    vm.setFeedback((res.data && res.data.message) || 'Delete failed.', true);
                  }
                })
                .catch(function (err) {
                  vm.deletingId = null;
                  vm.setFeedback(vm.extractError(err, 'Delete failed.'), true);
                });
            });
          },
          confirmRemoveUnused: function () {
            var vm = this;
            if (vm.unusedCount === 0) return;
            vm.askConfirm({
              title: vm.$t('remove_unused_tags_title'),
              message: vm.$t('confirm_remove_unused_tags'),
              confirmLabel: vm.$t('remove_unused_tags'),
              danger: true
            }).then(function (ok) {
              if (!ok) return;
              vm.removingUnused = true;
              vm.feedback = null;
              axios.post(apiBase + '/remove_unused')
                .then(function (res) {
                  vm.removingUnused = false;
                  if (res.data && res.data.status === 'success') {
                    var n = res.data.deleted != null ? res.data.deleted : 0;
                    vm.setFeedback(String(vm.$t('unused_tags_removed')).replace('{n}', n), false);
                    vm.loadTags();
                  } else {
                    vm.setFeedback((res.data && res.data.message) || 'Request failed.', true);
                  }
                })
                .catch(function (err) {
                  vm.removingUnused = false;
                  vm.setFeedback(vm.extractError(err, 'Request failed.'), true);
                });
            });
          }
        }
      });
    })();
  </script>
</body>

</html>
