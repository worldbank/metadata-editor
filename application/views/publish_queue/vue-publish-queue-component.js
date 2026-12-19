Vue.component('vue-publish-queue-component', {
    data: function () {
        return {
            viewTab: 'queue',
            historyLoadedOnce: false,
            loading: false,
            loadedOnce: false,
            error: '',
            rows: [],
            total: 0,
            page: 1,
            perPage: 25,
            filterCatalogId: null,
            detailDialog: false,
            selectedRow: null,
            resolveAction: null,
            resolveNote: '',
            resolveRemoteId: '',
            resolveRemoteUrl: '',
            resolving: false,
            resolveError: '',
            selectedIds: [],
            batchAction: null,
            batchNote: '',
            batchDialog: false,
            batchApplying: false,
            batchError: '',
            noticeMessage: '',
            historyLoading: false,
            historyError: '',
            historyRows: [],
            historyTotal: 0,
            historyPage: 1,
            accessPolicyLabels: {
                open: 'Open access',
                direct: 'Direct access',
                public: 'Public use files',
                licensed: 'Licensed data files',
                remote: 'Data accessible only in data enclave',
                enclave: 'Data available from external repository',
                '': 'Data not available',
                data_na: 'Data not available'
            },
            historyDetailDialog: false,
            historyDetailRow: null
        };
    },

    mounted: function () {
        this.syncTabFromUrl();
        this.loadQueue();
        if (this.viewTab === 'history') {
            this.loadHistory();
        }
    },

    computed: {
        apiBase: function () {
            return (CI.site_url || CI.base_url || '').replace(/\/?$/, '/') + 'api/publish_requests';
        },

        editorBase: function () {
            return (CI.site_url || CI.base_url || '').replace(/\/?$/, '/');
        },

        isQueueTab: function () {
            return this.viewTab === 'queue';
        },

        pageOffset: function () {
            return (this.page - 1) * this.perPage;
        },

        historyOffset: function () {
            return (this.historyPage - 1) * this.perPage;
        },

        queueActionOptions: function () {
            return [
                { value: 'published', text: this.tr('queue_action_published', 'Published') },
                { value: 'return', text: this.tr('queue_action_return', 'Return') },
                { value: 'closed', text: this.tr('queue_action_closed', 'Closed') },
                { value: 'cancel', text: this.tr('queue_action_cancel', 'Cancel') }
            ];
        },

        canSubmitResolve: function () {
            if (!this.resolveAction || this.resolving) {
                return false;
            }
            return Boolean((this.resolveNote || '').trim());
        },

        selectedCount: function () {
            return this.selectedIds.length;
        },

        allSelected: function () {
            return this.rows.length > 0 && this.selectedIds.length === this.rows.length;
        },

        someSelected: function () {
            return this.selectedIds.length > 0 && this.selectedIds.length < this.rows.length;
        },

        selectedLabel: function () {
            return this.tr('queue_batch_selected', '{n} selected').replace('{n}', this.selectedCount);
        },

        canSubmitBatch: function () {
            if (this.batchApplying || this.selectedCount < 1 || !this.batchAction) {
                return false;
            }
            return Boolean((this.batchNote || '').trim());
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

        syncTabFromUrl: function () {
            try {
                var params = new URLSearchParams(window.location.search || '');
                if (params.get('tab') === 'history') {
                    this.viewTab = 'history';
                }
            } catch (e) {}
        },

        updateTabInUrl: function () {
            try {
                var url = new URL(window.location.href);
                if (this.viewTab === 'history') {
                    url.searchParams.set('tab', 'history');
                } else {
                    url.searchParams.delete('tab');
                }
                var query = url.searchParams.toString();
                window.history.replaceState({}, '', url.pathname + (query ? '?' + query : ''));
            } catch (e) {}
        },

        setTab: function (tab) {
            if (this.viewTab === tab) {
                return;
            }
            this.viewTab = tab;
            this.updateTabInUrl();
            if (tab === 'history' && !this.historyLoadedOnce) {
                this.loadHistory();
            }
        },

        refreshCurrentTab: function () {
            if (this.isQueueTab) {
                this.loadQueue();
            } else {
                this.loadHistory();
            }
        },

        loadQueue: function () {
            var vm = this;
            vm.loading = true;
            vm.error = '';
            var params = {
                limit: vm.perPage,
                offset: vm.pageOffset
            };
            if (vm.filterCatalogId) {
                params.catalog_id = vm.filterCatalogId;
            }
            axios.get(vm.apiBase + '/queue', { params: params })
                .then(function (response) {
                    var rows = (response.data && response.data.rows) ? response.data.rows : [];
                    var total = (response.data && response.data.total != null) ? Number(response.data.total) : 0;
                    vm.total = total;
                    if (!rows.length && total > 0 && vm.page > 1) {
                        vm.page = Math.max(1, Math.ceil(total / vm.perPage));
                        vm.loadQueue();
                        return;
                    }
                    vm.rows = rows;
                    vm.selectedIds = [];
                    vm.loadedOnce = true;
                })
                .catch(function (err) {
                    vm.error = (err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : (err.message || 'Failed to load queue.');
                    vm.rows = [];
                    vm.total = 0;
                    vm.loadedOnce = true;
                })
                .finally(function () {
                    vm.loading = false;
                });
        },

        loadHistory: function () {
            var vm = this;
            vm.historyLoading = true;
            vm.historyError = '';
            axios.get(vm.apiBase + '/queue/history', {
                params: {
                    limit: vm.perPage,
                    offset: vm.historyOffset
                }
            })
                .then(function (response) {
                    var rows = (response.data && response.data.rows) ? response.data.rows : [];
                    var total = (response.data && response.data.total != null) ? Number(response.data.total) : 0;
                    vm.historyTotal = total;
                    if (!rows.length && total > 0 && vm.historyPage > 1) {
                        vm.historyPage = Math.max(1, Math.ceil(total / vm.perPage));
                        vm.loadHistory();
                        return;
                    }
                    vm.historyRows = rows;
                    vm.historyLoadedOnce = true;
                })
                .catch(function (err) {
                    vm.historyError = (err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : (err.message || 'Failed to load history.');
                    vm.historyRows = [];
                    vm.historyTotal = 0;
                    vm.historyLoadedOnce = true;
                })
                .finally(function () {
                    vm.historyLoading = false;
                });
        },

        refreshHistoryIfLoaded: function () {
            if (this.historyLoadedOnce || this.viewTab === 'history') {
                this.loadHistory();
            }
        },

        prevQueuePage: function () {
            if (this.page <= 1 || this.loading) { return; }
            this.page -= 1;
            this.loadQueue();
        },

        nextQueuePage: function () {
            if (this.pageOffset + this.perPage >= this.total || this.loading) { return; }
            this.page += 1;
            this.loadQueue();
        },

        prevHistoryPage: function () {
            if (this.historyPage <= 1 || this.historyLoading) { return; }
            this.historyPage -= 1;
            this.loadHistory();
        },

        nextHistoryPage: function () {
            if (this.historyOffset + this.perPage >= this.historyTotal || this.historyLoading) { return; }
            this.historyPage += 1;
            this.loadHistory();
        },

        isSelected: function (row) {
            return Boolean(row && row.id && this.selectedIds.indexOf(row.id) !== -1);
        },

        toggleSelect: function (row) {
            if (!row || !row.id) { return; }
            var idx = this.selectedIds.indexOf(row.id);
            if (idx === -1) {
                this.selectedIds.push(row.id);
            } else {
                this.selectedIds.splice(idx, 1);
            }
        },

        toggleSelectAll: function () {
            if (this.allSelected) {
                this.selectedIds = [];
            } else {
                this.selectedIds = this.rows.map(function (r) { return r.id; }).filter(Boolean);
            }
        },

        clearSelection: function () {
            this.selectedIds = [];
            this.batchError = '';
        },

        onQueueRowClick: function (row, event) {
            if (event && event.target && event.target.closest('input, button, a, .projects-col-check, .projects-col-actions')) {
                return;
            }
            this.openDetailDialog(row);
        },

        onHistoryRowClick: function (row, event) {
            if (event && event.target && event.target.closest('a, button')) {
                return;
            }
            this.openHistoryDetailDialog(row);
        },

        historyEventLabel: function (row) {
            return window.HistoryEventDisplay ? window.HistoryEventDisplay.eventLabel(row, this) : (row.event || '–');
        },

        historyEventBadgeClass: function (row) {
            var color = window.HistoryEventDisplay ? window.HistoryEventDisplay.eventColor(row) : '';
            if (!color) { return ''; }
            var c = String(color).toLowerCase();
            if (c.indexOf('green') !== -1 || c.indexOf('success') !== -1) { return 'is-default'; }
            if (c.indexOf('blue') !== -1 || c.indexOf('info') !== -1 || c.indexOf('primary') !== -1) { return 'is-info'; }
            if (c.indexOf('orange') !== -1 || c.indexOf('amber') !== -1 || c.indexOf('warning') !== -1) { return 'is-draft'; }
            if (c.indexOf('red') !== -1 || c.indexOf('error') !== -1) { return 'is-error'; }
            return '';
        },

        historyEventNotePreview: function (row) {
            return window.HistoryEventDisplay ? window.HistoryEventDisplay.notePreview(row, this, 110) : (row.note || '');
        },

        openHistoryDetailDialog: function (row) {
            this.historyDetailRow = row;
            this.historyDetailDialog = true;
        },

        accessPolicyLabel: function (row) {
            var code = row && row.options && row.options.access_policy;
            if (code === undefined || code === null || code === '') {
                return '–';
            }
            var key = String(code);
            return this.accessPolicyLabels[key] || key;
        },

        rowRepositoryId: function (row) {
            return row && row.options && row.options.repositoryid ? row.options.repositoryid : '–';
        },

        rowTypeLabel: function (row) {
            return row && row.is_update ? this.tr('update', 'Update') : this.tr('new', 'New');
        },

        projectEditUrl: function (row) {
            row = row || this.selectedRow;
            if (!row || !row.sid) {
                return '#';
            }
            return this.editorBase + 'editor/edit/' + row.sid;
        },

        publishProjectUrl: function (row) {
            row = row || this.selectedRow;
            if (!row || !row.sid) {
                return '#';
            }
            var url = this.editorBase + 'editor/edit/' + row.sid + '#/publish?tab=nada';
            if (row.id) {
                url += '&publication_id=' + encodeURIComponent(row.id);
            }
            return url;
        },

        formatTimestamp: function (ts) {
            if (!ts) {
                return '–';
            }
            if (typeof moment !== 'undefined') {
                return moment.unix(ts).format('YYYY-MM-DD HH:mm');
            }
            return String(ts);
        },

        resetDetailDialogForm: function () {
            this.resolveAction = null;
            this.resolveNote = '';
            this.resolveRemoteId = '';
            this.resolveRemoteUrl = '';
            this.resolveError = '';
            this.resolving = false;
        },

        openDetailDialog: function (row) {
            this.resetDetailDialogForm();
            this.selectedRow = row || null;
            this.detailDialog = Boolean(row);
        },

        closeDetailDialog: function () {
            this.detailDialog = false;
            this.selectedRow = null;
            this.resetDetailDialogForm();
        },

        submitResolve: function () {
            var vm = this;
            var row = vm.selectedRow;
            if (!row || !row.id || !vm.resolveAction) {
                return;
            }
            var note = (vm.resolveNote || '').trim();
            if (!note) {
                vm.resolveError = vm.tr('queue_action_note_required', 'A note is required.');
                return;
            }
            vm.resolving = true;
            vm.resolveError = '';
            var payload = {
                action: vm.resolveAction,
                note: note
            };
            if (vm.resolveAction === 'published') {
                payload.status = 'published';
                if ((vm.resolveRemoteId || '').trim()) {
                    payload.remote_id = vm.resolveRemoteId.trim();
                }
                if ((vm.resolveRemoteUrl || '').trim()) {
                    payload.remote_url = vm.resolveRemoteUrl.trim();
                }
            }
            axios.post(vm.apiBase + '/' + row.id + '/resolve', payload)
                .then(function () {
                    vm.closeDetailDialog();
                    vm.noticeMessage = vm.tr('queue_action_done', 'Queue item updated.');
                    vm.loadQueue();
                    vm.refreshHistoryIfLoaded();
                })
                .catch(function (err) {
                    vm.resolveError = (err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : (err.message || 'Failed to resolve queue item.');
                })
                .finally(function () {
                    vm.resolving = false;
                });
        },

        openBatchDialog: function () {
            if (this.selectedCount < 1) {
                return;
            }
            this.batchError = '';
            this.batchAction = null;
            this.batchNote = '';
            this.batchDialog = true;
        },

        closeBatchDialog: function () {
            this.batchDialog = false;
            this.batchError = '';
        },

        submitBatch: function () {
            var vm = this;
            if (!vm.canSubmitBatch) {
                vm.batchError = vm.tr('queue_action_note_required', 'A note is required.');
                return;
            }
            var publicationIds = vm.selectedIds.filter(function (id) { return Number(id) > 0; });
            if (!publicationIds.length) {
                return;
            }
            vm.batchApplying = true;
            vm.batchError = '';
            var payload = {
                publication_ids: publicationIds,
                action: vm.batchAction,
                note: (vm.batchNote || '').trim()
            };
            if (vm.batchAction === 'published') {
                payload.status = 'published';
            }
            axios.post(vm.apiBase + '/resolve_batch', payload)
                .then(function (response) {
                    var data = response.data || {};
                    var succeeded = data.succeeded_count != null ? data.succeeded_count : 0;
                    var failed = data.failed_count != null ? data.failed_count : 0;
                    vm.closeBatchDialog();
                    vm.clearSelection();
                    vm.batchAction = null;
                    vm.batchNote = '';
                    vm.noticeMessage = vm.tr('queue_batch_action_done', '{n} succeeded, {f} failed.')
                        .replace('{n}', succeeded)
                        .replace('{f}', failed);
                    vm.loadQueue();
                    vm.refreshHistoryIfLoaded();
                })
                .catch(function (err) {
                    vm.batchError = (err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : (err.message || 'Batch action failed.');
                })
                .finally(function () {
                    vm.batchApplying = false;
                });
        }
    },

    template: `
        <div class="publish-queue-page">
            <div class="projects-head justify-space-between">
                <div>
                    <h1 class="projects-title">{{ tr('publishing_queue', 'Publishing queue') }}</h1>
                    <p class="projects-sub mb-0">{{ tr('publishing_queue_page_note', 'Projects queued for publishing by catalog owners.') }}</p>
                </div>
                <v-btn class="page-btn" small outlined :loading="isQueueTab ? loading : historyLoading" @click="refreshCurrentTab">
                    <v-icon left small>mdi-refresh</v-icon>
                    {{ tr('refresh', 'Refresh') }}
                </v-btn>
            </div>

            <div class="projects-tabs" role="tablist">
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': isQueueTab }"
                    :aria-selected="isQueueTab ? 'true' : 'false'"
                    @click="setTab('queue')"
                >
                    <v-icon small class="mr-1" :color="isQueueTab ? 'primary' : ''">mdi-cloud-upload-outline</v-icon>
                    <span>{{ tr('publishing_queue_tab', 'Queue') }}</span>
                    <span v-if="loadedOnce" class="page-group-count ml-2">{{ total.toLocaleString() }}</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': !isQueueTab }"
                    :aria-selected="!isQueueTab ? 'true' : 'false'"
                    @click="setTab('history')"
                >
                    <v-icon small class="mr-1" :color="!isQueueTab ? 'primary' : ''">mdi-history</v-icon>
                    <span>{{ tr('publishing_queue_history_tab', 'History') }}</span>
                    <span v-if="historyLoadedOnce" class="page-group-count ml-2">{{ historyTotal.toLocaleString() }}</span>
                </button>
            </div>

            <div v-if="noticeMessage" class="schemas-note is-info mb-3 d-flex align-center justify-space-between" role="status">
                <span>{{ noticeMessage }}</span>
                <v-btn icon x-small @click="noticeMessage = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <template v-if="isQueueTab">
                <div v-if="error" class="schemas-note is-error mb-3" role="alert">{{ error }}</div>
                <div v-if="batchError && !batchDialog" class="schemas-note is-error mb-3" role="alert">{{ batchError }}</div>

                <div v-if="loading && !loadedOnce" class="page-card templates-state">
                    <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
                </div>

                <div v-else-if="!rows.length" class="page-card templates-state page-empty-state">
                    <v-icon size="40">mdi-cloud-check-outline</v-icon>
                    <div>{{ tr('no_publishing_queue_items', 'No projects waiting in the publishing queue.') }}</div>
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
                                            :disabled="!rows.length || batchApplying"
                                            :aria-label="tr('select_all', 'Select all')"
                                            @change="toggleSelectAll"
                                        >
                                    </th>
                                    <th>
                                        <div v-if="selectedCount" class="projects-batch">
                                            <span class="projects-batch-count" aria-live="polite">{{ selectedLabel }}</span>
                                            <button type="button" class="projects-batch-button" @click="openBatchDialog">
                                                {{ tr('queue_batch_action', 'Batch action') }}
                                            </button>
                                            <button type="button" class="projects-link" @click="clearSelection">
                                                {{ tr('clear', 'Clear') }}
                                            </button>
                                        </div>
                                        <span v-else>{{ tr('project', 'Project') }}</span>
                                    </th>
                                    <th>{{ tr('catalog', 'Catalog') }}</th>
                                    <th class="codelists-col-version">{{ tr('type', 'Type') }}</th>
                                    <th>{{ tr('data_access', 'Data access') }}</th>
                                    <th class="codelists-col-agency">{{ tr('collection', 'Collection') }}</th>
                                    <th class="codelists-col-agency">{{ tr('submitter', 'Submitter') }}</th>
                                    <th class="codelists-col-date">{{ tr('queued_since', 'Queued since') }}</th>
                                    <th class="projects-col-actions"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in rows"
                                    :key="item.id"
                                    class="jobs-row-clickable"
                                    :class="{ 'is-selected': isSelected(item) }"
                                    @click="onQueueRowClick(item, $event)"
                                >
                                    <td class="projects-col-check">
                                        <input
                                            type="checkbox"
                                            :checked="isSelected(item)"
                                            :aria-label="(item.project_title || ('Project #' + item.sid))"
                                            @change="toggleSelect(item)"
                                        >
                                    </td>
                                    <td>
                                        <div class="projects-item-title" dir="auto">{{ item.project_title || ('Project #' + item.sid) }}</div>
                                        <div v-if="item.project_idno" class="projects-item-sub">
                                            <span class="codelists-mono">{{ item.project_idno }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div dir="auto">{{ item.catalog_title || '–' }}</div>
                                        <div v-if="item.catalog_url" class="projects-item-sub pq-url-sub" :title="item.catalog_url">{{ item.catalog_url }}</div>
                                    </td>
                                    <td class="codelists-col-version">
                                        <span class="templates-badge" :class="item.is_update ? 'is-info' : 'is-default'">{{ rowTypeLabel(item) }}</span>
                                    </td>
                                    <td class="codelists-muted">{{ accessPolicyLabel(item) }}</td>
                                    <td class="codelists-col-agency codelists-muted">{{ rowRepositoryId(item) }}</td>
                                    <td class="codelists-col-agency">
                                        <span v-if="item.ready_by_username" class="codelists-muted issues-user-name" :title="item.ready_by_username">{{ item.ready_by_username }}</span>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="codelists-col-date">{{ formatTimestamp(item.ready_at) }}</td>
                                    <td class="projects-col-actions">
                                        <v-btn icon small :title="tr('view_details', 'View details')" :aria-label="tr('view_details', 'View details')" @click.stop="openDetailDialog(item)">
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
                            <v-btn icon small class="page-btn" :disabled="page <= 1 || loading" @click="prevQueuePage" aria-label="Previous page">
                                <v-icon small>mdi-chevron-left</v-icon>
                            </v-btn>
                            <v-btn icon small class="page-btn" :disabled="pageOffset + perPage >= total || loading" @click="nextQueuePage" aria-label="Next page">
                                <v-icon small>mdi-chevron-right</v-icon>
                            </v-btn>
                        </div>
                    </div>
                </v-card>
            </template>

            <template v-else>
                <div v-if="historyError" class="schemas-note is-error mb-3" role="alert">{{ historyError }}</div>

                <div v-if="historyLoading && !historyLoadedOnce" class="page-card templates-state">
                    <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
                </div>

                <div v-else-if="!historyRows.length" class="page-card templates-state page-empty-state">
                    <v-icon size="40">mdi-history</v-icon>
                    <div>{{ tr('no_publishing_queue_history', 'No queue history yet.') }}</div>
                </div>

                <v-card v-else class="page-card projects-card">
                    <v-progress-linear v-if="historyLoading" indeterminate height="2" color="primary"></v-progress-linear>
                    <div class="projects-table-wrap" :class="{ 'is-updating': historyLoading }">
                        <table class="table page-table projects-table codelists-table">
                            <thead>
                                <tr>
                                    <th>{{ tr('project', 'Project') }}</th>
                                    <th>{{ tr('catalog', 'Catalog') }}</th>
                                    <th class="codelists-col-status">{{ tr('event', 'Event') }}</th>
                                    <th class="codelists-col-agency">{{ tr('queue_history_requester', 'Requester') }}</th>
                                    <th class="codelists-col-agency">{{ tr('queue_history_reviewer', 'Reviewer') }}</th>
                                    <th>{{ tr('note', 'Note') }}</th>
                                    <th class="codelists-col-date">{{ tr('date', 'Date') }}</th>
                                    <th class="projects-col-actions"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in historyRows"
                                    :key="item.id"
                                    class="jobs-row-clickable"
                                    @click="onHistoryRowClick(item, $event)"
                                >
                                    <td>
                                        <a
                                            v-if="item.sid"
                                            :href="projectEditUrl(item)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="projects-item-title"
                                            dir="auto"
                                            @click.stop
                                        >{{ item.project_title || ('Project #' + item.sid) }}</a>
                                        <span v-else class="projects-item-title" dir="auto">{{ item.project_title || '–' }}</span>
                                        <div v-if="item.project_idno" class="projects-item-sub">
                                            <span class="codelists-mono">{{ item.project_idno }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div dir="auto">{{ item.catalog_title || ('Catalog #' + item.catalog_id) }}</div>
                                        <div v-if="item.catalog_url" class="projects-item-sub pq-url-sub" :title="item.catalog_url">{{ item.catalog_url }}</div>
                                    </td>
                                    <td class="codelists-col-status">
                                        <span class="templates-badge" :class="historyEventBadgeClass(item)">{{ historyEventLabel(item) }}</span>
                                    </td>
                                    <td class="codelists-col-agency codelists-muted">{{ item.requester_username || '–' }}</td>
                                    <td class="codelists-col-agency codelists-muted">{{ item.reviewer_username || '–' }}</td>
                                    <td class="codelists-muted pq-note-cell">{{ historyEventNotePreview(item) || '–' }}</td>
                                    <td class="codelists-col-date">{{ formatTimestamp(item.created) }}</td>
                                    <td class="projects-col-actions">
                                        <v-btn icon small :title="tr('view_details', 'View details')" :aria-label="tr('view_details', 'View details')" @click.stop="openHistoryDetailDialog(item)">
                                            <v-icon small>mdi-chevron-right</v-icon>
                                        </v-btn>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="historyTotal > perPage || historyPage > 1" class="codelists-pager">
                        <span class="projects-count">
                            {{ (historyOffset + 1).toLocaleString() }}–{{ Math.min(historyOffset + perPage, historyTotal).toLocaleString() }} of {{ historyTotal.toLocaleString() }}
                        </span>
                        <div class="d-flex align-center" style="gap: 4px;">
                            <v-btn icon small class="page-btn" :disabled="historyPage <= 1 || historyLoading" @click="prevHistoryPage" aria-label="Previous page">
                                <v-icon small>mdi-chevron-left</v-icon>
                            </v-btn>
                            <v-btn icon small class="page-btn" :disabled="historyOffset + perPage >= historyTotal || historyLoading" @click="nextHistoryPage" aria-label="Next page">
                                <v-icon small>mdi-chevron-right</v-icon>
                            </v-btn>
                        </div>
                    </div>
                </v-card>
            </template>

            <v-dialog v-model="detailDialog" max-width="640" scrollable content-class="page-dialog" @click:outside="closeDetailDialog">
                <v-card v-if="selectedRow" class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ tr('queue_item_details', 'Queue item details') }}</h2>
                        <v-btn
                            class="page-btn"
                            small
                            outlined
                            color="primary"
                            :href="publishProjectUrl(selectedRow)"
                            target="_blank"
                            rel="noopener noreferrer"
                            :title="tr('queue_open_to_publish_tooltip', 'Opens publish tab with catalog and owner hints prefilled')"
                        >
                            {{ tr('queue_open_publish_tab', 'Open publish tab') }}
                            <v-icon x-small class="ml-1">mdi-open-in-new</v-icon>
                        </v-btn>
                        <v-btn icon small @click="closeDetailDialog" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body" style="max-height: 70vh;">
                        <div class="pq-project-box mb-4">
                            <a
                                :href="projectEditUrl(selectedRow)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="projects-item-title d-inline-flex align-center"
                                style="gap: 4px;"
                                dir="auto"
                            >
                                <span>{{ selectedRow.project_title || ('Project #' + selectedRow.sid) }}</span>
                                <v-icon x-small>mdi-open-in-new</v-icon>
                            </a>
                            <div v-if="selectedRow.project_idno" class="projects-item-sub">
                                <span class="codelists-mono">{{ selectedRow.project_idno }}</span>
                            </div>
                        </div>

                        <div class="pq-detail-grid mb-4">
                            <div v-if="selectedRow.project_type">
                                <div class="jobs-detail-label">{{ tr('project_type', 'Project type') }}</div>
                                <div>{{ selectedRow.project_type }}</div>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('type', 'Type') }}</div>
                                <span class="templates-badge" :class="selectedRow.is_update ? 'is-info' : 'is-default'">{{ rowTypeLabel(selectedRow) }}</span>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('submitter', 'Submitter') }}</div>
                                <div>{{ selectedRow.ready_by_username || '–' }}</div>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('queued_since', 'Queued since') }}</div>
                                <div>{{ formatTimestamp(selectedRow.ready_at) }}</div>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('catalog', 'Catalog') }}</div>
                                <div>{{ selectedRow.catalog_title || '–' }}</div>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('data_access', 'Data access') }}</div>
                                <div>{{ accessPolicyLabel(selectedRow) }}</div>
                            </div>
                            <div>
                                <div class="jobs-detail-label">{{ tr('collection', 'Collection') }}</div>
                                <div>{{ rowRepositoryId(selectedRow) }}</div>
                            </div>
                            <div v-if="selectedRow.catalog_url" class="jobs-detail-meta-wide">
                                <div class="jobs-detail-label">{{ tr('url', 'URL') }}</div>
                                <a :href="selectedRow.catalog_url" target="_blank" rel="noopener noreferrer" class="projects-link" style="word-break: break-all;">{{ selectedRow.catalog_url }}</a>
                            </div>
                            <div v-if="selectedRow.remote_url" class="jobs-detail-meta-wide">
                                <div class="jobs-detail-label">{{ tr('previously_published', 'Previously published on catalog') }}</div>
                                <a :href="selectedRow.remote_url" target="_blank" rel="noopener noreferrer" class="projects-link" style="word-break: break-all;">{{ selectedRow.remote_id || selectedRow.remote_url }}</a>
                            </div>
                            <div v-if="selectedRow.options && selectedRow.options.data_remote_url" class="jobs-detail-meta-wide">
                                <div class="jobs-detail-label">{{ tr('data_access_link', 'Remote data URL') }}</div>
                                <a :href="selectedRow.options.data_remote_url" target="_blank" rel="noopener noreferrer" class="projects-link" style="word-break: break-all;">{{ selectedRow.options.data_remote_url }}</a>
                            </div>
                        </div>

                        <div class="pq-action-box">
                            <div class="page-dialog-section">
                                <div class="page-dialog-label">{{ tr('queue_action_label', 'Action') }}</div>
                                <v-select
                                    v-model="resolveAction"
                                    :items="queueActionOptions"
                                    item-text="text"
                                    item-value="value"
                                    outlined
                                    dense
                                    clearable
                                    hide-details
                                    :disabled="resolving"
                                    class="page-field"
                                ></v-select>
                            </div>

                            <template v-if="resolveAction === 'published'">
                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('study_idno', 'Study ID / remote ID') }}</div>
                                    <v-text-field
                                        v-model="resolveRemoteId"
                                        outlined
                                        dense
                                        hide-details
                                        :disabled="resolving"
                                        class="page-field"
                                    ></v-text-field>
                                </div>

                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('url', 'Catalog URL') }}</div>
                                    <v-text-field
                                        v-model="resolveRemoteUrl"
                                        outlined
                                        dense
                                        hide-details
                                        :disabled="resolving"
                                        class="page-field"
                                    ></v-text-field>
                                </div>
                            </template>

                            <div v-if="resolveError" class="page-dialog-section">
                                <div class="schemas-note is-error" role="alert">{{ resolveError }}</div>
                            </div>

                            <div class="page-dialog-section">
                                <div class="page-dialog-label">{{ tr('note', 'Note') }}</div>
                                <v-textarea
                                    v-model="resolveNote"
                                    outlined
                                    dense
                                    rows="3"
                                    auto-grow
                                    hide-details
                                    :disabled="resolving"
                                    class="page-field"
                                ></v-textarea>
                            </div>

                            <div class="page-dialog-section">
                                <v-btn
                                    class="page-btn"
                                    small
                                    color="primary"
                                    depressed
                                    :loading="resolving"
                                    :disabled="!canSubmitResolve"
                                    @click="submitResolve"
                                >{{ tr('queue_action_submit', 'Submit action') }}</v-btn>
                            </div>
                        </div>
                    </div>

                    <v-card-actions class="px-5 py-3" style="border-top: 1px solid #eef0f5;">
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text @click="closeDetailDialog">{{ tr('close', 'Close') }}</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <v-dialog v-model="batchDialog" max-width="520" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ tr('queue_batch_dialog_title', 'Batch action') }}</h2>
                        <v-btn icon small :disabled="batchApplying" @click="closeBatchDialog" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <p class="page-dialog-help">{{ tr('queue_batch_dialog_subtitle', '{n} selected on this page').replace('{n}', selectedCount) }}</p>

                        <div class="page-dialog-section">
                            <div class="page-dialog-label">{{ tr('queue_action_label', 'Action') }}</div>
                            <v-select
                                v-model="batchAction"
                                :items="queueActionOptions"
                                item-text="text"
                                item-value="value"
                                outlined
                                dense
                                clearable
                                hide-details
                                :disabled="batchApplying"
                                class="page-field"
                            ></v-select>
                        </div>

                        <div v-if="batchError" class="page-dialog-section">
                            <div class="schemas-note is-error" role="alert">{{ batchError }}</div>
                        </div>

                        <div class="page-dialog-section">
                            <div class="page-dialog-label">{{ tr('note', 'Note') }}</div>
                            <v-textarea
                                v-model="batchNote"
                                outlined
                                dense
                                rows="3"
                                auto-grow
                                hide-details
                                :disabled="batchApplying"
                                class="page-field"
                            ></v-textarea>
                        </div>
                    </div>
                    <v-card-actions class="px-5 py-3" style="gap: 8px; border-top: 1px solid #eef0f5;">
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text :disabled="batchApplying" @click="closeBatchDialog">{{ tr('cancel', 'Cancel') }}</v-btn>
                        <v-btn class="page-btn" small color="primary" depressed :loading="batchApplying" :disabled="!canSubmitBatch" @click="submitBatch">
                            {{ tr('queue_batch_apply', 'Apply to selected') }}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <history-event-detail-dialog
                v-model="historyDetailDialog"
                :row="historyDetailRow"
                variant="global"
            ></history-event-detail-dialog>
        </div>
    `
});
