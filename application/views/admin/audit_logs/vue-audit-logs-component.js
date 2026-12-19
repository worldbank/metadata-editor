// Vue Audit Logs Component
Vue.component('vue-audit-logs-component', {
    data: function () {
        return {
            audit_logs: [],
            loading: false,
            pagination: {
                page: 1,
                itemsPerPage: 15,
                total: 0,
                totalPages: 0
            },
            filters: {
                user_id: '',
                obj_type: '',
                action_type: '',
                obj_ref_id: ''
            },
            filter_options: {
                users: [],
                object_types: [
                    { value: 'project', text: 'Project' },
                    { value: 'collection', text: 'Collection' },
                    { value: 'template', text: 'Template' },
                    { value: 'datafile', text: 'Data File' },
                    { value: 'variable', text: 'Variable' },
                    { value: 'user', text: 'User' }
                ],
                action_types: [
                    { value: 'create', text: 'Create' },
                    { value: 'update', text: 'Update' },
                    { value: 'delete', text: 'Delete' },
                    { value: 'patch', text: 'Patch' }
                ]
            },
            expanded_id: null,
            error_message: '',
            success_message: '',
            loading_details: {},
            detailed_logs: {}
        };
    },

    mounted: function () {
        this.loadAuditLogs();
        this.loadUsers();
    },

    computed: {
        hasActiveFilters: function () {
            return Boolean(
                this.filters.user_id ||
                this.filters.obj_type ||
                this.filters.action_type ||
                this.filters.obj_ref_id
            );
        },

        current_offset: function () {
            return (this.pagination.page - 1) * this.pagination.itemsPerPage;
        },

        totalPages: function () {
            return Math.max(1, Math.ceil((this.pagination.total || 0) / this.pagination.itemsPerPage));
        },

        rangeStart: function () {
            return this.pagination.total > 0 ? this.current_offset + 1 : 0;
        },

        rangeEnd: function () {
            return Math.min(this.current_offset + this.pagination.itemsPerPage, this.pagination.total || 0);
        }
    },

    methods: {
        tr: function (key, fallback) {
            var text = this.$t ? this.$t(key) : '';
            return text && text !== key ? text : (fallback || key);
        },

        apiBase: function () {
            return (CI.site_url || '').replace(/\/?$/, '/') + 'api/';
        },

        loadAuditLogs: function () {
            var vm = this;
            vm.loading = true;
            vm.error_message = '';

            var params = new URLSearchParams();
            params.append('limit', vm.pagination.itemsPerPage);
            params.append('offset', vm.current_offset);

            if (vm.filters.user_id) {
                params.append('user_id', vm.filters.user_id);
            }
            if (vm.filters.obj_type) {
                params.append('obj_type', vm.filters.obj_type);
            }
            if (vm.filters.action_type) {
                params.append('action_type', vm.filters.action_type);
            }
            if (vm.filters.obj_ref_id !== '' && vm.filters.obj_ref_id !== null) {
                params.append('obj_ref_id', vm.filters.obj_ref_id);
            }

            fetch(vm.apiBase() + 'audit_logs/index?' + params.toString(), {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.status === 'success') {
                    var total = (data.pagination && data.pagination.total) || 0;
                    var maxPage = Math.max(1, Math.ceil(total / vm.pagination.itemsPerPage));
                    if (vm.pagination.page > maxPage) {
                        vm.pagination.page = maxPage;
                        vm.loadAuditLogs();
                        return;
                    }
                    vm.audit_logs = data.data || [];
                    vm.pagination.total = total;
                    vm.pagination.totalPages = (data.pagination && data.pagination.total_pages) || maxPage;
                } else {
                    vm.error_message = (data && data.message) || vm.tr('error_loading_logs', 'Failed to load audit logs.');
                }
            })
            .catch(function (error) {
                console.error('Error loading audit logs:', error);
                vm.error_message = vm.tr('error_loading_logs', 'Failed to load audit logs.');
            })
            .finally(function () {
                vm.loading = false;
            });
        },

        loadUsers: function () {
            var vm = this;
            fetch(vm.apiBase() + 'users', {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.status === 'success' && data.users) {
                    vm.filter_options.users = data.users.map(function (user) {
                        return {
                            value: String(user.id),
                            text: user.display_name || user.username || ('User #' + user.id)
                        };
                    });
                }
            })
            .catch(function (error) {
                console.error('Error loading users:', error);
            });
        },

        applyFilters: function () {
            this.pagination.page = 1;
            this.expanded_id = null;
            this.loadAuditLogs();
        },

        clearFilters: function () {
            this.filters = {
                user_id: '',
                obj_type: '',
                action_type: '',
                obj_ref_id: ''
            };
            this.pagination.page = 1;
            this.expanded_id = null;
            this.loadAuditLogs();
        },

        goToPage: function (page) {
            if (page < 1 || page > this.totalPages || page === this.pagination.page) {
                return;
            }
            this.pagination.page = page;
            this.expanded_id = null;
            this.loadAuditLogs();
        },

        onItemsPerPageChange: function () {
            this.pagination.page = 1;
            this.expanded_id = null;
            this.loadAuditLogs();
        },

        refreshLogs: function () {
            this.loadAuditLogs();
        },

        formatDate: function (dateString) {
            if (!dateString) return '';
            return moment(dateString).format('YYYY-MM-DD HH:mm:ss');
        },

        formatDateRelative: function (dateString) {
            if (!dateString) return '';
            return moment.utc(dateString).local().fromNow();
        },

        formatMetadata: function (metadata) {
            if (!metadata) return '';
            if (typeof metadata === 'string') {
                try {
                    return JSON.stringify(JSON.parse(metadata), null, 2);
                } catch (e) {
                    return metadata;
                }
            }
            return JSON.stringify(metadata, null, 2);
        },

        combinedMetadata: function (logEntry) {
            if (!logEntry) return '';
            var combined = {};
            if (logEntry.metadata) {
                Object.assign(combined, logEntry.metadata);
            }
            if (logEntry.project_info) {
                combined.project_info = logEntry.project_info;
            }
            if (logEntry.collection_info) {
                combined.collection_info = logEntry.collection_info;
            }
            return this.formatMetadata(combined);
        },

        actionBadgeClass: function (action) {
            var map = {
                create: 'is-default',
                update: 'is-info',
                delete: 'is-error',
                patch: 'is-draft'
            };
            return map[action] || '';
        },

        toggleRow: function (item) {
            if (this.expanded_id === item.id) {
                this.expanded_id = null;
                return;
            }
            this.expanded_id = item.id;
            this.loadLogDetails(item.id);
        },

        loadLogDetails: function (logId, force) {
            var vm = this;
            if (!force && vm.detailed_logs[logId]) {
                return;
            }
            vm.$set(vm.loading_details, logId, true);
            fetch(vm.apiBase() + 'audit_logs/info/' + logId, {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data && data.status === 'success') {
                    vm.$set(vm.detailed_logs, logId, data.data);
                } else {
                    vm.$delete(vm.detailed_logs, logId);
                }
            })
            .catch(function (error) {
                console.error('Error loading log details:', error);
                vm.$delete(vm.detailed_logs, logId);
            })
            .finally(function () {
                vm.$set(vm.loading_details, logId, false);
            });
        }
    },

    template: `
        <div class="audit-logs-page">
            <div class="projects-head">
                <div>
                    <h1 class="projects-title">{{ tr('audit_logs', 'Audit logs') }}</h1>
                </div>
                <div class="projects-head-actions">
                    <v-btn class="page-btn" outlined small @click="refreshLogs" :loading="loading">
                        <v-icon left small>mdi-refresh</v-icon>
                        {{ tr('refresh', 'Refresh') }}
                    </v-btn>
                </div>
            </div>

            <div class="projects-toolbar audit-filter-bar">
                <select class="profile-input audit-filter-select" v-model="filters.user_id" @change="applyFilters" :aria-label="tr('user', 'User')">
                    <option value="">{{ tr('user', 'User') }}: All</option>
                    <option v-for="u in filter_options.users" :key="u.value" :value="u.value">{{ u.text }}</option>
                </select>

                <select class="profile-input audit-filter-select" v-model="filters.obj_type" @change="applyFilters" :aria-label="tr('object_type', 'Object type')">
                    <option value="">{{ tr('object_type', 'Object type') }}: All</option>
                    <option v-for="t in filter_options.object_types" :key="t.value" :value="t.value">{{ t.text }}</option>
                </select>

                <select class="profile-input audit-filter-select" v-model="filters.action_type" @change="applyFilters" :aria-label="tr('action_type', 'Action')">
                    <option value="">{{ tr('action_type', 'Action') }}: All</option>
                    <option v-for="a in filter_options.action_types" :key="a.value" :value="a.value">{{ a.text }}</option>
                </select>

                <input
                    type="number"
                    class="profile-input audit-filter-ref"
                    v-model="filters.obj_ref_id"
                    :placeholder="tr('object_reference_id', 'Object ref ID')"
                    :aria-label="tr('object_reference_id', 'Object ref ID')"
                    @keydown.enter="applyFilters"
                >

                <v-btn class="page-btn" outlined small @click="applyFilters" :loading="loading">
                    {{ tr('apply_filters', 'Apply') }}
                </v-btn>

                <button v-if="hasActiveFilters" type="button" class="projects-link" @click="clearFilters">
                    {{ tr('clear_filters', 'Clear filters') }}
                </button>
            </div>

            <div v-if="success_message" class="schemas-note is-info" role="status">
                <v-icon small>mdi-check-circle-outline</v-icon>
                <div style="flex: 1 1 auto;">{{ success_message }}</div>
                <v-btn icon x-small @click="success_message = ''"><v-icon small>mdi-close</v-icon></v-btn>
            </div>

            <div v-if="error_message" class="schemas-note is-error" role="alert">
                <v-icon small>mdi-alert-circle-outline</v-icon>
                <div style="flex: 1 1 auto;">{{ error_message }}</div>
                <v-btn icon x-small @click="error_message = ''"><v-icon small>mdi-close</v-icon></v-btn>
            </div>

            <v-card class="page-card projects-card">
                <div v-if="loading && audit_logs.length === 0" class="page-empty-state">
                    <v-progress-circular indeterminate color="primary" size="32"></v-progress-circular>
                </div>

                <div v-else-if="audit_logs.length === 0" class="page-empty-state">
                    <v-icon size="40">mdi-history</v-icon>
                    <div>{{ tr('no_audit_logs_found', 'No audit logs found') }}</div>
                    <div class="dash-card-meta">{{ tr('try_adjusting_filters', 'Try adjusting your filters.') }}</div>
                    <v-btn v-if="hasActiveFilters" class="page-btn" outlined small @click="clearFilters">
                        {{ tr('clear_filters', 'Clear filters') }}
                    </v-btn>
                </div>

                <div v-else class="projects-table-wrap" :class="{ 'is-updating': loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th class="audit-col-toggle"></th>
                                <th class="audit-col-date">{{ tr('date_time', 'Date / time') }}</th>
                                <th>{{ tr('user', 'User') }}</th>
                                <th>{{ tr('object_type', 'Object type') }}</th>
                                <th>{{ tr('object_id', 'Object ID') }}</th>
                                <th>{{ tr('action', 'Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="item in audit_logs">
                                <tr :key="'row-' + item.id" class="audit-row" :class="{ 'is-expanded': expanded_id === item.id }" @click="toggleRow(item)">
                                    <td class="audit-col-toggle">
                                        <v-icon small>{{ expanded_id === item.id ? 'mdi-chevron-down' : 'mdi-chevron-right' }}</v-icon>
                                    </td>
                                    <td class="audit-col-date">
                                        <div style="font-weight: 500; font-size: 13px;">{{ formatDate(item.created) }}</div>
                                        <div class="dash-card-meta">{{ formatDateRelative(item.created) }}</div>
                                    </td>
                                    <td>{{ item.username || tr('system', 'System') }}</td>
                                    <td><span class="templates-badge">{{ item.obj_type }}</span></td>
                                    <td><code class="dash-code">{{ item.obj_id }}</code></td>
                                    <td><span class="templates-badge" :class="actionBadgeClass(item.action_type)">{{ item.action_type }}</span></td>
                                </tr>
                                <tr v-if="expanded_id === item.id" :key="'det-' + item.id" class="audit-detail-row">
                                    <td colspan="6">
                                        <div class="audit-detail-panel">
                                            <div v-if="loading_details[item.id]" class="dash-empty">
                                                <v-progress-circular indeterminate color="primary" size="22"></v-progress-circular>
                                            </div>
                                            <div v-else-if="detailed_logs[item.id]" class="dash-grid-2" style="margin-bottom: 0;">
                                                <div class="dash-kv-grid">
                                                    <div>
                                                        <div class="dash-kv-label">{{ tr('object_id', 'Object ID') }}</div>
                                                        <div class="dash-kv-value"><code class="dash-code">{{ detailed_logs[item.id].obj_id }}</code></div>
                                                    </div>
                                                    <div v-if="detailed_logs[item.id].obj_ref_id">
                                                        <div class="dash-kv-label">{{ tr('object_reference_id', 'Object ref ID') }}</div>
                                                        <div class="dash-kv-value">{{ detailed_logs[item.id].obj_ref_id }}</div>
                                                    </div>
                                                    <div v-if="detailed_logs[item.id].email">
                                                        <div class="dash-kv-label">{{ tr('user_email', 'Email') }}</div>
                                                        <div class="dash-kv-value">{{ detailed_logs[item.id].email }}</div>
                                                    </div>
                                                    <div>
                                                        <div class="dash-kv-label">{{ tr('date_time', 'Date / time') }}</div>
                                                        <div class="dash-kv-value">{{ formatDate(detailed_logs[item.id].created) }}</div>
                                                    </div>
                                                    <div>
                                                        <div class="dash-kv-label">{{ tr('action_type', 'Action') }}</div>
                                                        <div class="dash-kv-value">{{ detailed_logs[item.id].action_type }}</div>
                                                    </div>
                                                </div>
                                                <div>
                                                    <div class="dash-kv-label" style="margin-bottom: 6px;">{{ tr('metadata', 'Metadata') }}</div>
                                                    <pre class="dash-pre" style="max-height: 240px;">{{ combinedMetadata(detailed_logs[item.id]) || '{}' }}</pre>
                                                </div>
                                            </div>
                                            <div v-else class="dash-empty">
                                                <div style="margin-bottom: 8px;">{{ tr('error_loading_details', 'Failed to load log details.') }}</div>
                                                <v-btn class="page-btn" outlined small @click.stop="loadLogDetails(item.id, true)">
                                                    {{ tr('retry', 'Retry') }}
                                                </v-btn>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div v-if="pagination.total > 0" class="codelists-pager">
                    <span class="dash-card-meta">
                        {{ rangeStart }}&ndash;{{ rangeEnd }} / {{ pagination.total.toLocaleString() }}
                    </span>
                    <div class="d-flex align-center" style="gap: 8px;">
                        <select class="profile-input audit-pager-size" v-model.number="pagination.itemsPerPage" @change="onItemsPerPageChange" aria-label="Rows per page">
                            <option :value="10">10</option>
                            <option :value="15">15</option>
                            <option :value="25">25</option>
                            <option :value="50">50</option>
                        </select>
                        <v-btn class="page-btn" icon small :disabled="pagination.page <= 1 || loading" @click="goToPage(pagination.page - 1)" aria-label="Previous page">
                            <v-icon small>mdi-chevron-left</v-icon>
                        </v-btn>
                        <span class="dash-card-meta">{{ pagination.page }} / {{ totalPages }}</span>
                        <v-btn class="page-btn" icon small :disabled="pagination.page >= totalPages || loading" @click="goToPage(pagination.page + 1)" aria-label="Next page">
                            <v-icon small>mdi-chevron-right</v-icon>
                        </v-btn>
                    </div>
                </div>
            </v-card>
        </div>
    `
});
