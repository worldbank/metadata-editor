Vue.component('vue-notifications-component', {
    data: function () {
        return {
            notifications: [],
            loading: false,
            loadedOnce: false,
            marking_all: false,
            error_message: '',
            filter_mode: 'all',
            family_mode: 'all',
            unread_count: 0,
            total: 0,
            page: 1,
            perPage: 25,
            detail_dialog: false,
            selected_notification: null
        };
    },

    mounted: function () {
        this.loadNotifications();
        this.openFromQuery();
    },

    computed: {
        apiBase: function () {
            return (CI.site_url || '').replace(/\/?$/, '/') + 'api/notifications';
        },

        pageTitle: function () {
            return this.tr('notifications', 'Notifications');
        },

        pageOffset: function () {
            return (this.page - 1) * this.perPage;
        },

        family_options: function () {
            return [
                { value: 'all', text: this.tr('notification_all', 'All') },
                { value: 'publish', text: this.tr('notification_family_publish', 'Publish') },
                { value: 'sharing', text: this.tr('notification_family_sharing', 'Sharing') },
                { value: 'ownership', text: this.tr('notification_family_ownership', 'Ownership') },
                { value: 'collection', text: this.tr('notification_family_collection', 'Collection') },
                { value: 'template', text: this.tr('notification_family_template', 'Template') }
            ];
        },

        familyFilterLabel: function () {
            if (this.family_mode === 'all') {
                return this.tr('notification_type', 'Type');
            }
            var mode = this.family_mode;
            var match = this.family_options.find(function (o) { return o.value === mode; });
            return match ? match.text : mode;
        },

        unread_only: function () {
            return this.filter_mode === 'unread';
        },

        emptyMessage: function () {
            if (this.unread_only) {
                return this.tr('notifications_empty_unread', 'No unread notifications.');
            }
            return this.tr('notifications_empty', 'You have no notifications.');
        },

        hasActiveFilters: function () {
            return this.family_mode !== 'all';
        }
    },

    methods: {
        tr: function (key, fallback) {
            if (this.$te && this.$te(key)) {
                return this.$t(key);
            }
            var val = this.$t ? this.$t(key) : key;
            return (val && val !== key) ? val : fallback;
        },

        loadNotifications: function () {
            var vm = this;
            vm.loading = true;
            vm.error_message = '';
            var params = {
                limit: vm.perPage,
                offset: vm.pageOffset
            };
            if (vm.unread_only) {
                params.unread = 1;
            }
            if (vm.family_mode && vm.family_mode !== 'all') {
                params.family = vm.family_mode;
            }
            axios.get(vm.apiBase, { params: params })
                .then(function (response) {
                    var data = response.data || {};
                    var rows = data.notifications || [];
                    var total = data.total != null ? Number(data.total) : 0;
                    vm.total = total;
                    if (typeof data.unread_count === 'number') {
                        vm.unread_count = data.unread_count;
                    }
                    if (!rows.length && total > 0 && vm.page > 1) {
                        vm.page = Math.max(1, Math.ceil(total / vm.perPage));
                        vm.loadNotifications();
                        return;
                    }
                    vm.notifications = rows;
                    vm.loadedOnce = true;
                })
                .catch(function (err) {
                    vm.error_message = vm.extractError(err);
                    vm.loadedOnce = true;
                })
                .finally(function () {
                    vm.loading = false;
                });
        },

        refresh: function () {
            this.loadNotifications();
        },

        setFilterMode: function (mode) {
            if (this.filter_mode === mode) {
                return;
            }
            this.filter_mode = mode;
            this.page = 1;
            this.loadNotifications();
        },

        setFamilyMode: function (mode) {
            this.family_mode = mode;
            this.page = 1;
            this.loadNotifications();
        },

        clearFilters: function () {
            this.family_mode = 'all';
            this.page = 1;
            this.loadNotifications();
        },

        prevPage: function () {
            if (this.page <= 1 || this.loading) { return; }
            this.page -= 1;
            this.loadNotifications();
        },

        nextPage: function () {
            if (this.pageOffset + this.perPage >= this.total || this.loading) { return; }
            this.page += 1;
            this.loadNotifications();
        },

        onRowClick: function (item, event) {
            if (event && event.target && event.target.closest('button, a')) {
                return;
            }
            this.openNotification(item);
        },

        openFromQuery: function () {
            try {
                var params = new URLSearchParams(window.location.search || '');
                var id = parseInt(params.get('id'), 10);
                if (!id) {
                    return;
                }
                var vm = this;
                axios.get(vm.apiBase + '/' + id)
                    .then(function (response) {
                        if (response.data && response.data.notification) {
                            vm.openNotification(response.data.notification);
                        }
                    })
                    .catch(function () {});
            } catch (e) {}
        },

        openNotification: function (item) {
            if (!item) {
                return;
            }
            this.selected_notification = item;
            this.detail_dialog = true;
            this.markRead(item);
        },

        closeDetail: function () {
            this.detail_dialog = false;
            this.selected_notification = null;
        },

        markRead: function (item) {
            var vm = this;
            if (!item || item.read_at) {
                return;
            }
            axios.post(vm.apiBase + '/' + item.id + '/read')
                .then(function (response) {
                    if (response.data && typeof response.data.unread_count === 'number') {
                        vm.unread_count = response.data.unread_count;
                    }
                    var readAt = (response.data && response.data.notification)
                        ? response.data.notification.read_at
                        : Math.floor(Date.now() / 1000);
                    item.read_at = readAt;
                    item.is_unread = false;
                    if (vm.selected_notification && vm.selected_notification.id === item.id) {
                        vm.selected_notification.read_at = readAt;
                        vm.selected_notification.is_unread = false;
                    }
                })
                .catch(function () {});
        },

        markAllRead: function () {
            var vm = this;
            if (vm.marking_all || vm.unread_count < 1) {
                return;
            }
            vm.marking_all = true;
            axios.post(vm.apiBase + '/read_all')
                .then(function () {
                    vm.unread_count = 0;
                    vm.loadNotifications();
                    if (vm.selected_notification) {
                        vm.selected_notification.read_at = Math.floor(Date.now() / 1000);
                        vm.selected_notification.is_unread = false;
                    }
                })
                .catch(function (err) {
                    vm.error_message = vm.extractError(err);
                })
                .finally(function () {
                    vm.marking_all = false;
                });
        },

        relatedUrl: function (item) {
            if (!item || !item.href) {
                return '';
            }
            var href = String(item.href).replace(/^\/+/, '');
            if (!href || /^[a-z]+:/i.test(href)) {
                return '';
            }
            return (CI.site_url || '').replace(/\/?$/, '/') + href;
        },

        openRelated: function (item) {
            var url = this.relatedUrl(item);
            if (!url) {
                return;
            }
            window.location.href = url;
        },

        relatedLabel: function (item) {
            if (!item || !item.href) {
                return '';
            }
            if (item.type === 'publish.project_ready' || String(item.href).indexOf('publish-queue') === 0) {
                return this.tr('publishing_queue', 'Publishing queue');
            }
            if (item.type && String(item.type).indexOf('collection.project.') === 0) {
                return this.tr('my_projects', 'My projects');
            }
            if (String(item.href).indexOf('collections') === 0) {
                return this.tr('open_collection', 'Open collection');
            }
            if (String(item.href).indexOf('templates') === 0) {
                return this.tr('open_template', 'Open template');
            }
            return this.tr('open_project', 'Open project');
        },

        payloadValue: function (item, key) {
            if (!item || !item.payload || item.payload[key] === undefined || item.payload[key] === null || item.payload[key] === '') {
                return '';
            }
            return String(item.payload[key]);
        },

        permissionLabel: function (value) {
            var key = String(value || '').toLowerCase();
            var map = {
                view: this.tr('notification_permission_view', 'View'),
                edit: this.tr('notification_permission_edit', 'Edit'),
                admin: this.tr('notification_permission_admin', 'Admin')
            };
            return map[key] || value;
        },

        isAccessNotification: function (item) {
            return Boolean(item && item.type && String(item.type).indexOf('.access_') !== -1);
        },

        detailAction: function (item) {
            if (!item) {
                return '';
            }
            if (item.family === 'publish' && item.action_label) {
                return item.action_label;
            }
            return item.title || '';
        },

        detailRows: function (item) {
            var rows = [];
            if (!item) {
                return rows;
            }
            var push = function (label, value, extra) {
                if (value === undefined || value === null || String(value).trim() === '') {
                    return;
                }
                rows.push({
                    label: label,
                    value: String(value),
                    extra: extra ? String(extra) : ''
                });
            };

            push(this.tr('notification_type', 'Type'), item.family_label || item.family);
            push(this.tr('notification_action', 'Action'), this.detailAction(item));
            push(this.tr('project', 'Project'), this.payloadValue(item, 'project_title'), this.payloadValue(item, 'project_idno'));
            push(this.tr('catalog', 'Catalog'), this.payloadValue(item, 'catalog_title'), this.payloadValue(item, 'catalog_url'));
            push(this.tr('collection', 'Collection'), this.payloadValue(item, 'collection_title') || this.payloadValue(item, 'repositoryid'));
            push(this.tr('template', 'Template'), this.payloadValue(item, 'template_title'), this.payloadValue(item, 'template_uid'));
            push(this.tr('data_access', 'Data access'), this.payloadValue(item, 'access_policy'));

            if (this.isAccessNotification(item)) {
                var permission = item.action_label || this.permissionLabel(this.payloadValue(item, 'permission'));
                push(this.tr('notification_permission', 'Permission'), permission);
                var previous = this.payloadValue(item, 'previous_permission');
                if (previous) {
                    push(this.tr('notification_previous_permission', 'Previous permission'), this.permissionLabel(previous));
                }
            }

            push(this.tr('notification_new_owner', 'New owner'), this.payloadValue(item, 'new_owner'));
            push(this.tr('user', 'User'), item.actor_label || '');
            push(this.tr('date', 'Date'), this.formatTime(item.created));
            var noteLabel = this.tr('note', 'Note');
            if (noteLabel.slice(-1) === ':') {
                noteLabel = noteLabel.slice(0, -1);
            }
            push(noteLabel, this.payloadValue(item, 'note') || this.payloadValue(item, 'return_reason'));
            return rows;
        },

        formatTime: function (value) {
            if (!value) {
                return '–';
            }
            if (typeof moment !== 'undefined') {
                return moment.unix(value).format('YYYY-MM-DD HH:mm:ss');
            }
            return value;
        },

        formatRelativeTime: function (value) {
            if (!value) {
                return '–';
            }
            if (typeof moment !== 'undefined') {
                return moment.unix(value).fromNow();
            }
            return this.formatTime(value);
        },

        familyBadgeClass: function (item) {
            var family = item && item.family ? item.family : '';
            if (family === 'publish') { return 'is-info'; }
            if (family === 'ownership') { return 'is-draft'; }
            if (family === 'collection') { return 'is-default'; }
            return '';
        },

        extractError: function (err) {
            if (err && err.response && err.response.data && err.response.data.message) {
                return err.response.data.message;
            }
            return this.tr('unknown_error', 'Unknown error.');
        }
    },

    template: `
        <div class="notifications-page">
            <div class="projects-head justify-space-between">
                <h1 class="projects-title">{{ pageTitle }}</h1>
                <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                    <v-btn
                        class="page-btn"
                        small
                        outlined
                        :disabled="unread_count < 1 || marking_all"
                        :loading="marking_all"
                        @click="markAllRead"
                    >
                        <v-icon left small>mdi-check-all</v-icon>
                        {{ tr('mark_all_read', 'Mark all as read') }}
                    </v-btn>
                    <v-btn class="page-btn" small outlined :loading="loading" @click="refresh">
                        <v-icon left small>mdi-refresh</v-icon>
                        {{ tr('refresh', 'Refresh') }}
                    </v-btn>
                </div>
            </div>

            <div class="projects-tabs" role="tablist">
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': !unread_only }"
                    :aria-selected="!unread_only ? 'true' : 'false'"
                    @click="setFilterMode('all')"
                >
                    <v-icon small class="mr-1" :color="!unread_only ? 'primary' : ''">mdi-bell-outline</v-icon>
                    <span>{{ tr('notification_all', 'All') }}</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': unread_only }"
                    :aria-selected="unread_only ? 'true' : 'false'"
                    @click="setFilterMode('unread')"
                >
                    <v-icon small class="mr-1" :color="unread_only ? 'primary' : ''">mdi-bell-badge-outline</v-icon>
                    <span>{{ tr('notification_unread', 'Unread') }}</span>
                    <span class="page-group-count ml-2">{{ unread_count.toLocaleString() }}</span>
                </button>
            </div>

            <div class="projects-toolbar">
                <v-menu offset-y nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': family_mode !== 'all' }" v-bind="attrs" v-on="on">
                            <span>{{ familyFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item v-for="opt in family_options" :key="opt.value" @click="setFamilyMode(opt.value)">
                            <v-list-item-title>{{ opt.text }}</v-list-item-title>
                            <v-icon v-if="family_mode === opt.value" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <button v-if="hasActiveFilters" type="button" class="projects-link" @click="clearFilters">
                    {{ tr('clear_filters', 'Clear filters') }}
                </button>

                <v-spacer></v-spacer>
                <span v-if="loadedOnce" class="projects-count">{{ total.toLocaleString() }}</span>
            </div>

            <div v-if="error_message" class="schemas-note is-error mb-3 d-flex align-center justify-space-between" role="alert">
                <span>{{ error_message }}</span>
                <v-btn icon x-small @click="error_message = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <div v-if="loading && !loadedOnce" class="page-card templates-state">
                <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
            </div>

            <div v-else-if="!notifications.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-bell-check-outline</v-icon>
                <div>{{ emptyMessage }}</div>
                <button v-if="hasActiveFilters" type="button" class="projects-link" @click="clearFilters">
                    {{ tr('clear_filters', 'Clear filters') }}
                </button>
            </div>

            <v-card v-else class="page-card projects-card">
                <v-progress-linear v-if="loading || marking_all" indeterminate height="2" color="primary"></v-progress-linear>
                <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th class="notif-col-dot"></th>
                                <th>{{ tr('summary', 'Summary') }}</th>
                                <th class="codelists-col-status">{{ tr('notification_type', 'Type') }}</th>
                                <th class="codelists-col-agency">{{ tr('user', 'User') }}</th>
                                <th class="codelists-col-date">{{ tr('created', 'Created') }}</th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in notifications"
                                :key="item.id"
                                class="jobs-row-clickable"
                                :class="{ 'notif-row-unread': item.is_unread }"
                                @click="onRowClick(item, $event)"
                            >
                                <td class="notif-col-dot">
                                    <span
                                        class="notif-dot"
                                        :class="{ 'is-unread': item.is_unread }"
                                        :title="item.is_unread ? tr('notification_unread', 'Unread') : tr('notification_read', 'Read')"
                                    ></span>
                                </td>
                                <td>
                                    <div class="notif-title" dir="auto">{{ item.subject || item.title }}</div>
                                    <div v-if="item.subject && item.title && item.title !== item.subject" class="projects-item-sub">
                                        <span class="issues-category-chip">{{ item.title }}</span>
                                    </div>
                                </td>
                                <td class="codelists-col-status">
                                    <span class="templates-badge" :class="familyBadgeClass(item)">{{ item.family_label || item.family }}</span>
                                </td>
                                <td class="codelists-col-agency">
                                    <span v-if="item.actor_label" class="codelists-muted issues-user-name" :title="item.actor_label">{{ item.actor_label }}</span>
                                    <span v-else class="projects-not-shared">–</span>
                                </td>
                                <td class="codelists-col-date" :title="formatTime(item.created)">
                                    {{ formatRelativeTime(item.created) }}
                                </td>
                                <td class="projects-col-actions">
                                    <v-btn icon small :title="tr('view_details', 'View details')" :aria-label="tr('view_details', 'View details')" @click.stop="openNotification(item)">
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

            <v-dialog v-model="detail_dialog" max-width="600" scrollable content-class="page-dialog" @input="function (v) { if (!v) { closeDetail(); } }">
                <v-card v-if="selected_notification" class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ tr('notification_details', 'Notification details') }}</h2>
                        <v-btn icon small @click="closeDetail" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body" style="max-height: 70vh;">
                        <div class="notif-detail-list">
                            <div v-for="(row, index) in detailRows(selected_notification)" :key="index" class="notif-detail-row">
                                <div class="notif-detail-label">{{ row.label }}</div>
                                <div class="notif-detail-val">
                                    <div>{{ row.value }}</div>
                                    <div v-if="row.extra" class="notif-detail-extra">{{ row.extra }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <v-card-actions class="px-5 py-3" style="gap: 8px; border-top: 1px solid #eef0f5;">
                        <v-btn
                            v-if="relatedUrl(selected_notification)"
                            class="page-btn"
                            small
                            outlined
                            color="primary"
                            @click="openRelated(selected_notification)"
                        >
                            {{ relatedLabel(selected_notification) }}
                        </v-btn>
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text @click="closeDetail">{{ tr('close', 'Close') }}</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    `
});
