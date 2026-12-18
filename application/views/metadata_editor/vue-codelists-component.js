// Global codelists listing (used by codelists/index.php). Remove uses POST /api/codelists/delete/{id} (not HTTP DELETE).
Vue.component('codelists', {
    props: [],
    data: function () {
        return {
            loading: false,
            loadError: '',
            deletingId: null,
            codelists: [],
            allAgencies: [],
            total: 0,
            search: '',
            agencyFilter: 'all',
            statusFilter: 'all',
            selectedIds: [],
            expandedId: null,
            versionsByHead: {},
            versionsLoading: {},
            batchDeleting: false,
            menu: false,
            menu_x: 0,
            menu_y: 0,
            menu_item: null,
            importDialog: false,
            importFormat: 'sdmx',
            importSource: 'file',
            importFile: null,
            importUrl: '',
            importDryRun: false,
            importReplace: false,
            importing: false,
            statusUpdatingId: null
        };
    },
    mounted: function () {
        var vm = this;
        this.loadCodelists();
        if (typeof EventBus !== 'undefined') {
            EventBus.$on('codelist-sdmx-open', vm.openImportDialog);
        }
    },
    beforeDestroy: function () {
        if (typeof EventBus !== 'undefined') {
            EventBus.$off('codelist-sdmx-open', this.openImportDialog);
        }
    },
    computed: {
        importCanSubmit: function () {
            if (this.importFormat === 'json') {
                return !!this.importFile;
            }
            if (this.importSource === 'url') {
                return (this.importUrl || '').trim().length > 0;
            }
            return !!this.importFile;
        },
        isAdmin: function () {
            return CI && CI.user_info && CI.user_info.is_admin === true;
        },
        canEditCodelist: function () {
            return CI && CI.user_info && CI.user_info.can_edit_codelist === true;
        },
        canImportCodelist: function () {
            return CI && CI.user_info && CI.user_info.can_import_codelist === true;
        },
        canDeleteCodelist: function () {
            return CI && CI.user_info && CI.user_info.can_delete_codelist === true;
        },
        hasFilters: function () {
            return (this.search || '').trim() !== '' || this.agencyFilter !== 'all' || this.statusFilter !== 'all';
        },
        statusOptions: function () {
            return ['active', 'draft', 'locked', 'archived'];
        },
        agencyLabel: function () {
            return this.agencyFilter === 'all' ? this.$t('all_agencies') : this.agencyFilter;
        },
        statusFilterLabel: function () {
            return this.statusFilter === 'all' ? this.$t('all_statuses') : this.statusLabel(this.statusFilter);
        },
        selectableRows: function () {
            var vm = this;
            return (this.codelists || []).filter(function (row) {
                return vm.isRowSelectable(row);
            });
        },
        selectedRows: function () {
            var vm = this;
            var ids = this.selectedIds;
            return (this.codelists || []).filter(function (row) {
                return ids.indexOf(String(row.id)) !== -1;
            });
        },
        allSelectableChecked: function () {
            return this.selectableRows.length > 0 && this.selectedIds.length === this.selectableRows.length;
        },
        someSelectableChecked: function () {
            return this.selectedIds.length > 0 && this.selectedIds.length < this.selectableRows.length;
        },
        columnCount: function () {
            return this.canDeleteCodelist ? 8 : 7;
        }
    },
    methods: {
        apiBase: function () {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/api/codelists';
        },
        notifyFail: function (err) {
            var m = 'Request failed';
            if (err && err.response && err.response.data && err.response.data.message) {
                m = err.response.data.message;
            }
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onFail', m);
            } else {
                alert(m);
            }
        },
        notifySuccess: function (msg) {
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onSuccess', msg);
            }
        },
        loadCodelists: function () {
            var vm = this;
            vm.loading = true;
            vm.loadError = '';
            vm.expandedId = null;
            vm.versionsByHead = {};
            vm.selectedIds = [];
            var params = ['with_counts=1'];
            var q = (vm.search || '').trim();
            if (q) {
                params.push('search=' + encodeURIComponent(q));
            }
            if (vm.agencyFilter !== 'all') {
                params.push('agency=' + encodeURIComponent(vm.agencyFilter));
            }
            if (vm.statusFilter !== 'all') {
                params.push('status=' + encodeURIComponent(vm.statusFilter));
            }
            axios.get(vm.apiBase() + '?' + params.join('&'))
                .then(function (res) {
                    vm.loading = false;
                    if (res.data && res.data.status === 'success') {
                        vm.codelists = res.data.codelists || [];
                        vm.total = res.data.total != null ? res.data.total : vm.codelists.length;
                        vm.mergeAgencies(vm.codelists);
                    } else {
                        vm.codelists = [];
                        vm.total = 0;
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.loadError = (err && err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : vm.$t('failed_to_load_codelists');
                    vm.notifyFail(err);
                });
        },
        mergeAgencies: function (rows) {
            var set = {};
            (this.allAgencies || []).forEach(function (a) { set[a] = true; });
            (rows || []).forEach(function (r) {
                if (r && r.agency) {
                    set[String(r.agency)] = true;
                }
            });
            this.allAgencies = Object.keys(set).sort(function (a, b) {
                return a.localeCompare(b);
            });
        },
        setAgencyFilter: function (agency) {
            if (this.agencyFilter === agency) return;
            this.agencyFilter = agency;
            this.loadCodelists();
        },
        setStatusFilter: function (status) {
            if (this.statusFilter === status) return;
            this.statusFilter = status;
            this.loadCodelists();
        },
        clearFilters: function () {
            this.search = '';
            this.agencyFilter = 'all';
            this.statusFilter = 'all';
            this.loadCodelists();
        },
        clearSearch: function () {
            this.search = '';
            this.loadCodelists();
        },
        toggleExpand: function (row) {
            if (!row || !this.hasMultipleVersions(row)) {
                return;
            }
            if (this.expandedId === row.id) {
                this.expandedId = null;
                return;
            }
            this.expandedId = row.id;
            if (!this.versionsByHead[row.id] && !this.versionsLoading[row.id]) {
                this.loadVersions(row);
            }
        },
        loadVersions: function (head) {
            var vm = this;
            if (!head || !head.name) {
                return;
            }
            var headId = head.id;
            vm.$set(vm.versionsLoading, headId, true);
            var url = vm.apiBase() + '/versions/' + encodeURIComponent(head.name) + '?with_counts=1';
            if (head.agency) {
                url += '&agency=' + encodeURIComponent(head.agency);
            }
            axios.get(url)
                .then(function (res) {
                    vm.$set(vm.versionsLoading, headId, false);
                    if (res.data && res.data.status === 'success') {
                        vm.$set(vm.versionsByHead, headId, res.data.codelists || []);
                    }
                })
                .catch(function (err) {
                    vm.$set(vm.versionsLoading, headId, false);
                    vm.notifyFail(err);
                });
        },
        versionRowsFor: function (head) {
            if (!head) {
                return [];
            }
            var loaded = this.versionsByHead[head.id];
            if (loaded && loaded.length) {
                return loaded;
            }
            return [head];
        },
        hasMultipleVersions: function (item) {
            return !!(item && item.versions_count != null && Number(item.versions_count) > 1);
        },
        goCreate: function () {
            this.$router.push('/edit');
        },
        goView: function (row) {
            this.$router.push('/view/' + row.id);
        },
        goEdit: function (row) {
            this.$router.push('/edit/' + row.id);
        },
        openCodelist: function (row) {
            if (this.canEditCodelist && this.isContentMutable(row)) {
                this.goEdit(row);
            } else {
                this.goView(row);
            }
        },
        rowUrl: function (row) {
            if (this.canEditCodelist && this.isContentMutable(row)) {
                return '#/edit/' + encodeURIComponent(row.id);
            }
            return '#/view/' + encodeURIComponent(row.id);
        },
        exportJsonUrl: function (row) {
            return this.apiBase() + '/export_json/' + row.id + '?download=1';
        },
        sdmxExportUrl: function (row, version) {
            return this.apiBase() + '/export_sdmx/' + row.id + '?version=' + version;
        },
        showMenu: function (event, item) {
            var rect = event.currentTarget.getBoundingClientRect();
            this.menu = false;
            this.menu_x = rect.right;
            this.menu_y = rect.bottom;
            this.menu_item = item;
            this.$nextTick(function () { this.menu = true; });
        },
        hasDeleteMenuItem: function (item) {
            return !!(this.canDeleteCodelist && item && this.isContentMutable(item));
        },
        toggleSelectAll: function (event) {
            if (event.target.checked) {
                this.selectedIds = this.selectableRows.map(function (r) { return String(r.id); });
            } else {
                this.selectedIds = [];
            }
        },
        isSelected: function (row) {
            return this.selectedIds.indexOf(String(row.id)) !== -1;
        },
        clearSelection: function () {
            this.selectedIds = [];
        },
        deleteCodelist: function (row) {
            var vm = this;
            var label = vm.codelistLabel(row);
            PageConfirm.ask({
                title: vm.$t('delete_codelist_title'),
                message: 'Delete codelist "' + label + '" and all its items? This cannot be undone.',
                confirmLabel: vm.$t('delete'),
                danger: true
            }).then(function (ok) {
                if (!ok) return;
                vm.deletingId = row.id;
                axios.post(vm.apiBase() + '/delete/' + row.id)
                    .then(function () {
                        vm.deletingId = null;
                        vm.notifySuccess('Codelist deleted');
                        vm.loadCodelists();
                    })
                    .catch(function (err) {
                        vm.deletingId = null;
                        vm.notifyFail(err);
                    });
            });
        },
        openImportDialog: function (format) {
            this.importFormat = format === 'json' ? 'json' : 'sdmx';
            this.importSource = 'file';
            this.importFile = null;
            this.importUrl = '';
            this.importDryRun = false;
            this.importReplace = false;
            this.importDialog = true;
        },
        closeImportDialog: function () {
            if (this.importing) {
                return;
            }
            this.importDialog = false;
            this.importFile = null;
            this.importUrl = '';
        },
        submitImport: function () {
            if (this.importFormat === 'json') {
                this.submitJsonImport();
            } else {
                this.submitSdmxImport();
            }
        },
        submitJsonImport: function () {
            var vm = this;
            if (!vm.importFile) {
                vm.notifyFail({
                    response: { data: { message: 'Choose a .json file' } }
                });
                return;
            }
            var url = vm.apiBase() + '/import_json';
            var q = [];
            if (vm.importDryRun) {
                q.push('dry_run=1');
            }
            if (vm.importReplace) {
                q.push('replace=1');
            }
            if (q.length) {
                url += '?' + q.join('&');
            }
            var fd = new FormData();
            fd.append('file', vm.importFile);
            vm.importing = true;
            axios.post(url, fd)
                .then(function (res) {
                    vm.importing = false;
                    var d = res.data || {};
                    var msg = vm._formatJsonImportSummary(d);
                    if (d.warnings && d.warnings.length) {
                        msg += ' — ' + d.warnings.slice(0, 4).join(' · ');
                    }
                    if (d.status === 'failed') {
                        vm.notifyFail({ response: { data: { message: msg || 'Import failed' } } });
                        return;
                    }
                    vm.notifySuccess(msg || 'Import finished');
                    if (!vm.importDryRun) {
                        vm.loadCodelists();
                    }
                    vm.closeImportDialog();
                })
                .catch(function (err) {
                    vm.importing = false;
                    vm.notifyFail(err);
                });
        },
        submitSdmxImport: function () {
            var vm = this;
            if (!vm.importCanSubmit) {
                vm.notifyFail({
                    response: {
                        data: {
                            message: vm.importSource === 'url'
                                ? 'Enter a URL to SDMX-ML (https://…)'
                                : 'Choose an SDMX-ML (.xml) file'
                        }
                    }
                });
                return;
            }
            var url = vm.apiBase() + '/import_sdmx';
            var q = [];
            if (vm.importDryRun) {
                q.push('dry_run=1');
            }
            if (vm.importReplace) {
                q.push('replace=1');
            }
            if (q.length) {
                url += '?' + q.join('&');
            }
            vm.importing = true;
            var req;
            if (vm.importSource === 'url') {
                req = axios.post(url, { url: (vm.importUrl || '').trim() }, {
                    headers: { 'Content-Type': 'application/json' }
                });
            } else {
                var fd = new FormData();
                fd.append('file', vm.importFile);
                req = axios.post(url, fd);
            }
            req
                .then(function (res) {
                    vm.importing = false;
                    var d = res.data || {};
                    var msg = vm._formatImportSummary(d);
                    if (d.warnings && d.warnings.length) {
                        msg += ' — ' + d.warnings.slice(0, 4).join(' · ');
                        if (d.warnings.length > 4) {
                            msg += '…';
                        }
                    }
                    if (d.status === 'failed') {
                        vm.notifyFail({ response: { data: { message: msg || 'Import failed' } } });
                        return;
                    }
                    vm.notifySuccess(msg || 'Import finished');
                    if (!vm.importDryRun) {
                        vm.loadCodelists();
                    }
                    vm.closeImportDialog();
                })
                .catch(function (err) {
                    vm.importing = false;
                    vm.notifyFail(err);
                });
        },
        _formatJsonImportSummary: function (d) {
            if (!d || typeof d !== 'object') {
                return '';
            }
            var row = (d.imported && d.imported[0]) ? d.imported[0] : null;
            if (d.dry_run && row) {
                return 'Preview: ' + (row.planned_action || row.action || 'ok')
                    + ' — ' + (row.codes_count != null ? row.codes_count : 0) + ' codes (nothing saved)';
            }
            if (!row) {
                return 'Done';
            }
            if (row.action === 'skipped') {
                return 'Skipped (already exists; enable Replace to overwrite items)';
            }
            if (row.action === 'created') {
                return 'Created codelist ' + (row.name || row.id)
                    + ' with ' + (row.codes_imported != null ? row.codes_imported : 0) + ' codes';
            }
            if (row.action === 'updated') {
                return 'Updated codelist ' + (row.name || row.id)
                    + ' — ' + (row.codes_imported != null ? row.codes_imported : 0) + ' codes';
            }
            return 'Import finished';
        },
        _formatImportSummary: function (d) {
            if (!d || typeof d !== 'object') {
                return '';
            }
            if (d.dry_run) {
                var n = 0;
                (d.imported || []).forEach(function (x) {
                    n += x.codes_count != null ? x.codes_count : 0;
                });
                return 'Preview: ' + (d.imported || []).length + ' codelist(s), ~' + n + ' codes (nothing saved)';
            }
            var parts = [];
            if ((d.imported || []).length) {
                parts.push('Imported ' + d.imported.length + ' list(s)');
            }
            if ((d.skipped || []).length) {
                parts.push('Skipped ' + d.skipped.length + ' (already exist)');
            }
            if ((d.failed || []).length) {
                parts.push('Failed ' + d.failed.length);
            }
            if (d.sdmx_version) {
                parts.push('SDMX ' + d.sdmx_version);
            }
            var s = parts.join(' · ') || 'Done';
            if (d.status === 'partial') {
                s = 'Partial: ' + s;
            }
            return s;
        },
        statusLabel: function (status) {
            var s = (status || 'active').toLowerCase();
            var key = 'codelist_status_' + s;
            var t = this.$t(key);
            if (t && t !== key) {
                return t;
            }
            return s.charAt(0).toUpperCase() + s.slice(1);
        },
        statusBadgeClass: function (status) {
            var s = (status || 'active').toLowerCase();
            if (s === 'active') return 'is-default';
            if (s === 'locked') return 'is-draft';
            return '';
        },
        isContentMutable: function (item) {
            var s = (item && item.status) ? String(item.status).toLowerCase() : 'active';
            return s === 'draft' || s === 'active';
        },
        codelistLabel: function (row) {
            return (row.title && String(row.title).trim()) || row.name || row.idno || row.id;
        },
        deleteBlockedReason: function (item) {
            if (!item || !item.id) {
                return 'invalid row';
            }
            if (!this.isContentMutable(item)) {
                return 'status is ' + (item.status || 'locked') + ' (only draft/active can be deleted)';
            }
            if (item.dsd_component_count != null && Number(item.dsd_component_count) > 0) {
                var n = Number(item.dsd_component_count);
                return 'in use by ' + n + ' data structure component' + (n === 1 ? '' : 's');
            }
            return null;
        },
        isRowSelectable: function (item) {
            return !this.deleteBlockedReason(item);
        },
        deleteSelectedCodelists: function () {
            var vm = this;
            var deletable = vm.selectedRows.filter(function (item) {
                return vm.isRowSelectable(item);
            });
            if (!deletable.length) {
                return;
            }
            var labels = deletable.map(function (r) { return vm.codelistLabel(r); });
            var preview = labels.slice(0, 3).join(', ') + (labels.length > 3 ? '…' : '');
            var confirmMsg = 'Delete ' + deletable.length + ' codelist(s)? ' + preview + ' — This cannot be undone.';

            PageConfirm.ask({
                title: vm.$t('delete_selected'),
                message: confirmMsg,
                confirmLabel: vm.$t('delete'),
                danger: true
            }).then(function (ok) {
                if (!ok) return;
                vm.batchDeleting = true;
                var chain = Promise.resolve();
                var failed = 0;
                var lastErrorMessage = '';
                deletable.forEach(function (row) {
                    chain = chain.then(function () {
                        return axios.post(vm.apiBase() + '/delete/' + row.id).catch(function (err) {
                            failed++;
                            if (err && err.response && err.response.data && err.response.data.message) {
                                lastErrorMessage = err.response.data.message;
                            }
                        });
                    });
                });
                chain.then(function () {
                    vm.batchDeleting = false;
                    vm.clearSelection();
                    if (failed) {
                        var message = failed + ' of ' + deletable.length + ' could not be deleted.';
                        if (lastErrorMessage) {
                            message += ' ' + lastErrorMessage;
                        }
                        vm.notifyFail({ response: { data: { message: message } } });
                    } else {
                        vm.notifySuccess('Deleted ' + deletable.length + ' codelist(s)');
                    }
                    vm.loadCodelists();
                });
            });
        },
        setCodelistStatus: function (item, newStatus) {
            var vm = this;
            if (!item || !item.id) return;
            vm.statusUpdatingId = item.id;
            axios.post(vm.apiBase() + '/update/' + item.id, { status: newStatus })
                .then(function () {
                    vm.statusUpdatingId = null;
                    vm.notifySuccess('Status updated');
                    vm.loadCodelists();
                })
                .catch(function (err) {
                    vm.statusUpdatingId = null;
                    vm.notifyFail(err);
                });
        }
    },
    template: `
        <div class="container-fluid projects-page codelists-page">

            <div class="projects-head">
                <h1 class="projects-title">{{ $t('codelists') }}</h1>
                <v-menu v-if="canImportCodelist" offset-y left nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <v-btn class="page-btn" small outlined v-bind="attrs" v-on="on">
                            <v-icon small left>mdi-upload</v-icon>{{ $t('import') }}<v-icon small right>mdi-chevron-down</v-icon>
                        </v-btn>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="openImportDialog('sdmx')">
                            <v-list-item-icon><v-icon small>mdi-file-xml-box</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('import_sdmx') }}</v-list-item-title>
                        </v-list-item>
                        <v-list-item @click="openImportDialog('json')">
                            <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('import_json') }}</v-list-item-title>
                        </v-list-item>
                    </v-list>
                </v-menu>
                <v-btn v-if="canEditCodelist" class="page-btn page-btn-primary" color="primary" small depressed @click="goCreate">
                    <v-icon small left>mdi-plus</v-icon>{{ $t('new_codelist') }}
                </v-btn>
            </div>

            <div class="projects-toolbar">
                <div class="projects-search">
                    <v-icon small>mdi-magnify</v-icon>
                    <input
                        type="text"
                        dir="auto"
                        v-model="search"
                        :placeholder="$t('search_codelists')"
                        :aria-label="$t('search_codelists')"
                        @keyup.enter="loadCodelists"
                    >
                    <button v-if="search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                        <v-icon small>mdi-close</v-icon>
                    </button>
                </div>

                <v-menu v-if="allAgencies.length" offset-y nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': agencyFilter !== 'all' }" v-bind="attrs" v-on="on">
                            <span>{{ agencyLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="setAgencyFilter('all')">
                            <v-list-item-title>{{ $t('all_agencies') }}</v-list-item-title>
                            <v-icon v-if="agencyFilter === 'all'" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                        <v-list-item v-for="agency in allAgencies" :key="agency" @click="setAgencyFilter(agency)">
                            <v-list-item-title>{{ agency }}</v-list-item-title>
                            <v-icon v-if="agencyFilter === agency" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <v-menu offset-y nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': statusFilter !== 'all' }" v-bind="attrs" v-on="on">
                            <span>{{ statusFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="setStatusFilter('all')">
                            <v-list-item-title>{{ $t('all_statuses') }}</v-list-item-title>
                            <v-icon v-if="statusFilter === 'all'" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                        <v-list-item v-for="st in statusOptions" :key="st" @click="setStatusFilter(st)">
                            <v-list-item-title>{{ statusLabel(st) }}</v-list-item-title>
                            <v-icon v-if="statusFilter === st" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
                <span class="flex-grow-1"></span>
                <span v-if="!loading && !loadError" class="projects-count">{{ total.toLocaleString() }}</span>
            </div>

            <div v-if="loading && !codelists.length" class="page-card templates-state page-empty-state">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
                <div>{{ $t('loading') }}…</div>
            </div>

            <div v-else-if="loadError" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-alert-circle-outline</v-icon>
                <div>{{ loadError }}</div>
                <v-btn class="page-btn" small outlined @click="loadCodelists">{{ $t('retry') }}</v-btn>
            </div>

            <div v-else-if="!codelists.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-format-list-bulleted-type</v-icon>
                <div>{{ hasFilters ? $t('no_codelists_match') : $t('no_codelists') }}</div>
                <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
                <v-btn v-else-if="canEditCodelist" class="page-btn" small outlined @click="goCreate">
                    <v-icon small left>mdi-plus</v-icon>{{ $t('new_codelist') }}
                </v-btn>
            </div>

            <v-card v-else class="page-card projects-card">
                <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th v-if="canDeleteCodelist" class="projects-col-check">
                                    <input
                                        type="checkbox"
                                        :checked="allSelectableChecked"
                                        :indeterminate.prop="someSelectableChecked"
                                        :disabled="!selectableRows.length"
                                        :aria-label="$t('select_all')"
                                        @change="toggleSelectAll"
                                    >
                                </th>
                                <th>
                                    <div v-if="canDeleteCodelist && selectedIds.length" class="projects-batch">
                                        <span class="projects-batch-count" aria-live="polite">{{ selectedIds.length }} {{ $t('selected') }}</span>
                                        <button
                                            type="button"
                                            class="projects-batch-button codelists-batch-danger"
                                            :disabled="batchDeleting"
                                            @click="deleteSelectedCodelists"
                                        >
                                            <v-icon x-small>mdi-delete-outline</v-icon>
                                            <span>{{ $t('delete_selected') }}</span>
                                        </button>
                                        <button type="button" class="projects-link" :disabled="batchDeleting" @click="clearSelection">{{ $t('clear') }}</button>
                                    </div>
                                    <span v-else>{{ $t('codelist') }}</span>
                                </th>
                                <th class="codelists-col-agency">{{ $t('agency') }}</th>
                                <th class="codelists-col-version">{{ $t('version') }}</th>
                                <th class="codelists-col-num">{{ $t('codelist_items') }}</th>
                                <th class="codelists-col-num">{{ $t('codelist_dsd') }}</th>
                                <th class="codelists-col-status">{{ $t('status') }}</th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="item in codelists">
                                <tr
                                    :key="item.id"
                                    :class="{ 'is-selected': isSelected(item), 'has-versions-open': expandedId === item.id }"
                                >
                                    <td v-if="canDeleteCodelist" class="projects-col-check">
                                        <input
                                            type="checkbox"
                                            v-model="selectedIds"
                                            :value="String(item.id)"
                                            :disabled="!isRowSelectable(item)"
                                            :title="deleteBlockedReason(item) || ''"
                                            :aria-label="codelistLabel(item)"
                                        >
                                    </td>
                                    <td>
                                        <div class="projects-item">
                                            <div class="projects-thumb codelists-thumb" aria-hidden="true">
                                                <v-icon size="20">mdi-format-list-bulleted-type</v-icon>
                                            </div>
                                            <div class="projects-item-text">
                                                <a class="projects-item-title" :href="rowUrl(item)" dir="auto" @click.prevent="openCodelist(item)">{{ codelistLabel(item) }}</a>
                                                <div v-if="item.description" class="templates-description" dir="auto" :title="item.description">{{ item.description }}</div>
                                                <div class="templates-uid">{{ item.name }}<span v-if="item.idno && item.idno !== item.name"> · {{ item.idno }}</span></div>
                                                <div v-if="hasMultipleVersions(item)" class="projects-chips">
                                                    <button type="button" class="projects-chip is-versions" @click="toggleExpand(item)">
                                                        <span>{{ item.versions_count }} {{ $t('codelist_versions') }}</span>
                                                        <v-icon x-small>{{ expandedId === item.id ? 'mdi-chevron-up' : 'mdi-chevron-down' }}</v-icon>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="codelists-col-agency">
                                        <span v-if="item.agency">{{ item.agency }}</span>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="codelists-col-version">
                                        <span v-if="item.version" class="codelists-mono">{{ item.version }}</span>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="codelists-col-num">
                                        <span v-if="item.item_count != null">{{ Number(item.item_count).toLocaleString() }}</span>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="codelists-col-num">
                                        <span v-if="item.dsd_component_count > 0" class="codelists-dsd-used">{{ Number(item.dsd_component_count).toLocaleString() }}</span>
                                        <span v-else-if="item.dsd_component_count != null" class="projects-not-shared">0</span>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="codelists-col-status">
                                        <span class="templates-badge" :class="statusBadgeClass(item.status)">
                                            <v-icon v-if="item.status === 'locked'" x-small>mdi-lock-outline</v-icon>
                                            <v-icon v-else-if="item.status === 'archived'" x-small>mdi-archive-outline</v-icon>
                                            {{ statusLabel(item.status) }}
                                        </span>
                                    </td>
                                    <td class="projects-col-actions">
                                        <v-btn
                                            small
                                            icon
                                            :loading="deletingId === item.id || statusUpdatingId === item.id"
                                            :title="$t('more_options')"
                                            :aria-label="$t('more_options') + ': ' + codelistLabel(item)"
                                            aria-haspopup="menu"
                                            @click.stop="showMenu($event, item)"
                                        >
                                            <v-icon>mdi-dots-vertical</v-icon>
                                        </v-btn>
                                    </td>
                                </tr>
                                <tr v-if="expandedId === item.id" :key="'ver-' + item.id" class="projects-versions-row">
                                    <td :colspan="columnCount">
                                        <div class="versions-list" :class="{ 'codelists-versions-indent': canDeleteCodelist }">
                                            <v-progress-linear v-if="versionsLoading[item.id]" indeterminate height="2"></v-progress-linear>
                                            <table v-else class="versions-table">
                                                <thead>
                                                    <tr>
                                                        <th class="versions-col-number">{{ $t('version') }}</th>
                                                        <th>{{ $t('status') }}</th>
                                                        <th>{{ $t('title') }}</th>
                                                        <th class="codelists-col-num">{{ $t('codelist_items') }}</th>
                                                        <th class="codelists-col-num">{{ $t('codelist_dsd') }}</th>
                                                        <th class="versions-col-actions"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr v-for="ver in versionRowsFor(item)" :key="ver.id">
                                                        <td class="codelists-mono">{{ ver.version }}</td>
                                                        <td>
                                                            <span class="templates-badge" :class="statusBadgeClass(ver.status)">{{ statusLabel(ver.status) }}</span>
                                                        </td>
                                                        <td dir="auto">{{ codelistLabel(ver) }}</td>
                                                        <td class="codelists-col-num">{{ ver.item_count != null ? Number(ver.item_count).toLocaleString() : '–' }}</td>
                                                        <td class="codelists-col-num">{{ ver.dsd_component_count != null ? Number(ver.dsd_component_count).toLocaleString() : '–' }}</td>
                                                        <td class="versions-col-actions">
                                                            <button type="button" class="projects-link" @click="openCodelist(ver)">{{ $t('codelist_open') }}</button>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div v-if="!loading && total > codelists.length" class="codelists-footer-note">
                    Showing {{ codelists.length.toLocaleString() }} of {{ total.toLocaleString() }}
                </div>
            </v-card>

            <v-menu v-model="menu" :position-x="menu_x" :position-y="menu_y" absolute left offset-y>
                <v-list v-if="menu_item" dense class="datafiles-menu">
                    <v-list-item @click="goView(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-eye-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('codelist_view') }}</v-list-item-title>
                    </v-list-item>
                    <v-list-item v-if="canEditCodelist && isContentMutable(menu_item)" @click="goEdit(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-pencil-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('edit') }}</v-list-item-title>
                    </v-list-item>

                    <template v-if="isAdmin">
                        <v-divider class="my-1"></v-divider>
                        <v-list-item v-if="isContentMutable(menu_item)" @click="setCodelistStatus(menu_item, 'locked')">
                            <v-list-item-icon><v-icon small>mdi-lock-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('codelist_lock') }}</v-list-item-title>
                        </v-list-item>
                        <v-list-item v-if="menu_item.status === 'locked'" @click="setCodelistStatus(menu_item, 'active')">
                            <v-list-item-icon><v-icon small>mdi-lock-open-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('codelist_unlock') }}</v-list-item-title>
                        </v-list-item>
                        <v-list-item v-if="menu_item.status !== 'archived'" @click="setCodelistStatus(menu_item, 'archived')">
                            <v-list-item-icon><v-icon small>mdi-archive-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('codelist_archive') }}</v-list-item-title>
                        </v-list-item>
                        <v-list-item v-if="menu_item.status === 'archived'" @click="setCodelistStatus(menu_item, 'active')">
                            <v-list-item-icon><v-icon small>mdi-archive-arrow-up-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('codelist_restore') }}</v-list-item-title>
                        </v-list-item>
                    </template>

                    <v-divider class="my-1"></v-divider>
                    <v-list-item :href="exportJsonUrl(menu_item)" target="_blank" rel="noopener noreferrer">
                        <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('export_json') }}</v-list-item-title>
                    </v-list-item>
                    <v-list-item :href="sdmxExportUrl(menu_item, '2.1')">
                        <v-list-item-icon><v-icon small>mdi-download-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>SDMX 2.1</v-list-item-title>
                    </v-list-item>
                    <v-list-item :href="sdmxExportUrl(menu_item, '3.0')">
                        <v-list-item-icon><v-icon small>mdi-download-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>SDMX 3.0</v-list-item-title>
                    </v-list-item>

                    <template v-if="hasDeleteMenuItem(menu_item)">
                        <v-divider class="my-1"></v-divider>
                        <v-list-item v-if="isRowSelectable(menu_item)" class="datafiles-menu-danger" @click="deleteCodelist(menu_item)">
                            <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ $t('delete') }}</v-list-item-title>
                        </v-list-item>
                        <v-list-item v-else disabled>
                            <v-list-item-icon><v-icon small>mdi-delete-off-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{ deleteBlockedReason(menu_item) }}</v-list-item-title>
                        </v-list-item>
                    </template>
                </v-list>
            </v-menu>

            <v-dialog v-model="importDialog" max-width="540" :persistent="importing" content-class="page-dialog" @click:outside="closeImportDialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ importFormat === 'json' ? $t('import_codelist_json') : $t('import_codelists_sdmx') }}</div>
                        <v-btn icon small :disabled="importing" :aria-label="$t('cancel')" @click="closeImportDialog"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <template v-if="importFormat === 'json'">
                            <label class="page-dialog-label" for="codelist-import-json-file">JSON file</label>
                            <v-file-input
                                id="codelist-import-json-file"
                                v-model="importFile"
                                class="page-field"
                                dense
                                outlined
                                hide-details
                                accept=".json,application/json"
                                prepend-icon=""
                                prepend-inner-icon="mdi-code-json"
                                placeholder="Choose a .json file"
                                :disabled="importing"
                                show-size
                            ></v-file-input>
                        </template>
                        <template v-else>
                            <p class="page-dialog-help mt-0">
                                SDMX structure message (2.1 or 3.0) with <code class="schemas-code">Codelist</code> or <code class="schemas-code">HierarchicalCodelist</code> elements.
                            </p>
                            <div class="page-dialog-section">
                                <v-radio-group v-model="importSource" row hide-details dense>
                                    <v-radio label="Upload file" value="file" :disabled="importing"></v-radio>
                                    <v-radio label="From URL" value="url" :disabled="importing"></v-radio>
                                </v-radio-group>
                            </div>
                            <div v-show="importSource === 'file'" class="page-dialog-section">
                                <label class="page-dialog-label" for="codelist-import-sdmx-file">SDMX-ML file</label>
                                <v-file-input
                                    id="codelist-import-sdmx-file"
                                    v-model="importFile"
                                    class="page-field"
                                    dense
                                    outlined
                                    hide-details
                                    accept=".xml,text/xml,application/xml"
                                    prepend-icon=""
                                    prepend-inner-icon="mdi-file-xml-box"
                                    placeholder="Choose an .xml file"
                                    :disabled="importing"
                                    show-size
                                ></v-file-input>
                            </div>
                            <div v-show="importSource === 'url'" class="page-dialog-section">
                                <label class="page-dialog-label" for="codelist-import-sdmx-url">URL to SDMX-ML</label>
                                <v-text-field
                                    id="codelist-import-sdmx-url"
                                    v-model="importUrl"
                                    class="page-field"
                                    dense
                                    outlined
                                    hide-details
                                    clearable
                                    placeholder="https://example.org/structure.xml"
                                    prepend-inner-icon="mdi-link"
                                    :disabled="importing"
                                ></v-text-field>
                                <p class="page-dialog-help mt-1 mb-0">Server fetches this URL (http/https only; private networks blocked).</p>
                            </div>
                        </template>
                        <div class="page-dialog-section page-dialog-checks">
                            <v-checkbox v-if="importFormat !== 'json'" v-model="importDryRun" hide-details dense label="Preview only (dry run — do not save)" :disabled="importing"></v-checkbox>
                            <v-checkbox
                                v-model="importReplace"
                                hide-details
                                dense
                                :label="importFormat === 'json' ? 'Overwrite if already exists?' : 'Replace existing lists with the same agency, id, and version'"
                                :disabled="importing"
                            ></v-checkbox>
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small :disabled="importing" @click="closeImportDialog">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="importing" :disabled="!importCanSubmit" @click="submitImport">{{ $t('import') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>

        </div>
    `
});
