// Global data structures registry listing (NADA-aligned catalogue, Vue 2).
Vue.component('data-structures', {
    data: function () {
        return {
            loading: false,
            loadError: '',
            structures: [],
            total: 0,
            page: 1,
            perPage: 15,
            search: '',
            agencyFilter: 'all',
            allAgencies: [],
            statusFilter: 'all',
            sortBy: '',
            sortDir: 'asc',
            selectedIds: [],
            expandedId: null,
            versionsByHead: {},
            versionsLoading: {},
            batchDeleting: false,
            deletingId: null,
            duplicatingId: null,
            menu: false,
            menu_x: 0,
            menu_y: 0,
            menu_item: null,
            importDialog: false,
            importFormat: 'json',
            importFile: null,
            importDsdId: '',
            importOverwriteCodelists: false,
            importing: false
        };
    },
    mounted: function () {
        this.loadAgencies();
        this.loadStructures();
    },
    computed: {
        importCanSubmit: function () {
            return !!this.importFile;
        },
        canEditDataStructure: function () {
            return CI && CI.user_info && CI.user_info.can_edit_data_structure === true;
        },
        canImportDataStructure: function () {
            return CI && CI.user_info && CI.user_info.can_import_data_structure === true;
        },
        canDeleteDataStructure: function () {
            return CI && CI.user_info && CI.user_info.can_delete_data_structure === true;
        },
        hasFilters: function () {
            return (this.search || '').trim() !== '' || this.agencyFilter !== 'all' || this.statusFilter !== 'all';
        },
        statusOptions: function () {
            return ['draft', 'review', 'published', 'deprecated', 'archived'];
        },
        agencyLabel: function () {
            return this.agencyFilter === 'all' ? this.$t('all_agencies') : this.agencyFilter;
        },
        statusFilterLabel: function () {
            return this.statusFilter === 'all' ? this.$t('all_statuses') : this.statusLabel(this.statusFilter);
        },
        selectableRows: function () {
            var vm = this;
            return (this.structures || []).filter(function (row) {
                return vm.isRowSelectable(row);
            });
        },
        allSelectableChecked: function () {
            return this.selectableRows.length > 0 && this.selectedIds.length === this.selectableRows.length;
        },
        someSelectableChecked: function () {
            return this.selectedIds.length > 0 && this.selectedIds.length < this.selectableRows.length;
        },
        columnCount: function () {
            return this.canDeleteDataStructure ? 8 : 7;
        },
        pageOffset: function () {
            return (this.page - 1) * this.perPage;
        }
    },
    methods: {
        apiBase: function () {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/api/data_structures';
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
        loadAgencies: function () {
            var vm = this;
            axios.get(vm.apiBase() + '/agencies')
                .then(function (res) {
                    if (res.data && res.data.status === 'success' && Array.isArray(res.data.agencies)) {
                        vm.allAgencies = res.data.agencies;
                    }
                })
                .catch(function () {});
        },
        loadStructures: function () {
            var vm = this;
            vm.loading = true;
            vm.loadError = '';
            vm.expandedId = null;
            vm.versionsByHead = {};
            vm.selectedIds = [];
            var params = {
                page: vm.page,
                per_page: vm.perPage
            };
            var q = (vm.search || '').trim();
            if (q) {
                params.search = q;
            }
            if (vm.agencyFilter !== 'all') {
                params.agency = vm.agencyFilter;
            }
            if (vm.statusFilter !== 'all') {
                params.status = vm.statusFilter;
            }
            if (vm.sortBy) {
                params.sort_by = vm.sortBy;
                params.sort_order = vm.sortDir;
            }
            axios.get(vm.apiBase(), { params: params })
                .then(function (res) {
                    vm.loading = false;
                    if (res.data && res.data.status === 'success') {
                        vm.structures = res.data.data_structures || [];
                        vm.total = res.data.total != null ? Number(res.data.total) : vm.structures.length;
                        if (res.data.page != null) {
                            vm.page = Number(res.data.page) || 1;
                        }
                    } else {
                        vm.structures = [];
                        vm.total = 0;
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.loadError = (err && err.response && err.response.data && err.response.data.message)
                        ? err.response.data.message
                        : vm.$t('failed_to_load_data_structures');
                    vm.notifyFail(err);
                });
        },
        submitSearch: function () {
            this.page = 1;
            this.loadStructures();
        },
        clearSearch: function () {
            this.search = '';
            this.page = 1;
            this.loadStructures();
        },
        setAgencyFilter: function (agency) {
            if (this.agencyFilter === agency) return;
            this.agencyFilter = agency;
            this.page = 1;
            this.loadStructures();
        },
        setStatusFilter: function (status) {
            if (this.statusFilter === status) return;
            this.statusFilter = status;
            this.page = 1;
            this.loadStructures();
        },
        clearFilters: function () {
            this.search = '';
            this.agencyFilter = 'all';
            this.statusFilter = 'all';
            this.page = 1;
            this.loadStructures();
        },
        setSort: function (key) {
            if (this.sortBy === key) {
                this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                this.sortBy = key;
                this.sortDir = (key === 'projects' || key === 'modified') ? 'desc' : 'asc';
            }
            this.page = 1;
            this.loadStructures();
        },
        sortIcon: function (key) {
            if (this.sortBy !== key) return 'mdi-swap-vertical';
            return this.sortDir === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down';
        },
        ariaSort: function (key) {
            if (this.sortBy !== key) return 'none';
            return this.sortDir === 'asc' ? 'ascending' : 'descending';
        },
        prevPage: function () {
            if (this.page > 1 && !this.loading) {
                this.page--;
                this.loadStructures();
            }
        },
        nextPage: function () {
            if (this.pageOffset + this.perPage < this.total && !this.loading) {
                this.page++;
                this.loadStructures();
            }
        },
        dsLabel: function (item) {
            if (!item) return '';
            return item.title || item.name || ('#' + item.id);
        },
        dsSubtitle: function (item) {
            if (!item) return '';
            var parts = [];
            if (item.name && item.name !== item.title) {
                parts.push(item.name);
            }
            if (item.idno && item.idno !== item.name) {
                parts.push(item.idno);
            }
            return parts.join(' · ');
        },
        hasMultipleVersions: function (item) {
            return item && Number(item.versions_count) > 1;
        },
        toggleExpand: function (row) {
            if (!this.hasMultipleVersions(row)) {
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
            if (!head || !head.id) return;
            var headId = head.id;
            vm.$set(vm.versionsLoading, headId, true);
            axios.get(vm.apiBase() + '/versions/' + headId)
                .then(function (res) {
                    vm.$set(vm.versionsLoading, headId, false);
                    if (res.data && res.data.status === 'success') {
                        vm.$set(vm.versionsByHead, headId, res.data.data_structures || []);
                    }
                })
                .catch(function (err) {
                    vm.$set(vm.versionsLoading, headId, false);
                    vm.notifyFail(err);
                });
        },
        versionRowsFor: function (head) {
            if (!head) return [];
            var loaded = this.versionsByHead[head.id];
            return (loaded && loaded.length) ? loaded : [head];
        },
        statusLabel: function (status) {
            var s = (status || 'draft').toString().toLowerCase();
            if (s === 'draft') return 'Draft';
            if (s === 'review') return 'Review';
            if (s === 'published') return 'Published';
            if (s === 'deprecated') return 'Deprecated';
            if (s === 'archived') return 'Archived';
            return s;
        },
        statusBadgeClass: function (status) {
            var s = (status || 'draft').toString().toLowerCase();
            if (s === 'published') return 'is-default';
            if (s === 'review') return 'is-info';
            if (s === 'deprecated') return 'is-draft';
            return '';
        },
        parseTimestamp: function (val) {
            if (val == null || val === '') return null;
            var n = Number(val);
            if (Number.isFinite(n) && n > 0) {
                var d = new Date(n > 1e12 ? n : n * 1000);
                return Number.isNaN(d.getTime()) ? null : d;
            }
            var iso = String(val).indexOf('T') === -1 ? String(val).replace(' ', 'T') : String(val);
            var d2 = new Date(iso);
            return Number.isNaN(d2.getTime()) ? null : d2;
        },
        formatUpdated: function (item) {
            var d = this.parseTimestamp(item && (item.updated || item.created));
            if (!d) return '–';
            return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        },
        formatUpdatedTitle: function (item) {
            var d = this.parseTimestamp(item && (item.updated || item.created));
            return d ? d.toLocaleString() : '';
        },
        isRowLocked: function (row) {
            var s = (row && row.status) ? String(row.status).toLowerCase() : 'draft';
            return s === 'published' || s === 'archived';
        },
        isRowSelectable: function (item) {
            if (!item || !item.id) return false;
            if (this.isRowLocked(item)) return false;
            if (item.projects_count != null && Number(item.projects_count) > 0) return false;
            return true;
        },
        isSelected: function (item) {
            return this.selectedIds.indexOf(String(item.id)) !== -1;
        },
        toggleSelect: function (item) {
            if (!this.isRowSelectable(item)) return;
            var id = String(item.id);
            var idx = this.selectedIds.indexOf(id);
            if (idx === -1) {
                this.selectedIds.push(id);
            } else {
                this.selectedIds.splice(idx, 1);
            }
        },
        toggleSelectAll: function () {
            if (this.allSelectableChecked) {
                this.selectedIds = [];
            } else {
                this.selectedIds = this.selectableRows.map(function (r) { return String(r.id); });
            }
        },
        clearSelection: function () {
            this.selectedIds = [];
        },
        showMenu: function (e, item) {
            var vm = this;
            vm.menu = false;
            vm.menu_item = item;
            vm.menu_x = e.clientX;
            vm.menu_y = e.clientY;
            vm.$nextTick(function () {
                vm.menu = true;
            });
        },
        askConfirm: function (opts) {
            if (typeof PageConfirm !== 'undefined') {
                return PageConfirm.ask(opts);
            }
            return Promise.resolve(window.confirm(opts.message));
        },
        confirmDelete: function (row) {
            var vm = this;
            if (!row || !row.id) return;
            vm.askConfirm({
                title: vm.$t('delete_data_structure_title'),
                message: 'Delete "' + vm.dsLabel(row) + '" (' + (row.agency || '') + ' / ' + (row.version || '') + ')? Components are removed with it.',
                confirmLabel: vm.$t('delete'),
                danger: true
            }).then(function (ok) {
                if (!ok) return;
                vm.deletingId = row.id;
                axios.post(vm.apiBase() + '/delete/' + row.id)
                    .then(function () {
                        vm.deletingId = null;
                        vm.notifySuccess('Data structure deleted');
                        vm.loadStructures();
                        vm.loadAgencies();
                    })
                    .catch(function (err) {
                        vm.deletingId = null;
                        vm.notifyFail(err);
                    });
            });
        },
        confirmBatchDelete: function () {
            var vm = this;
            var ids = vm.selectedIds.slice();
            if (!ids.length) return;
            vm.askConfirm({
                title: vm.$t('delete_data_structures_title'),
                message: 'Delete ' + ids.length + ' selected data structure(s)? Published or archived definitions, or structures linked to projects, cannot be removed.',
                confirmLabel: vm.$t('delete'),
                danger: true
            }).then(function (ok) {
                if (!ok) return;
                vm.batchDeleting = true;
                axios.post(vm.apiBase() + '/batch_delete', { ids: ids.map(Number) })
                    .then(function (res) {
                        vm.batchDeleting = false;
                        vm.clearSelection();
                        var d = res.data || {};
                        var failed = d.failed_count || 0;
                        if (failed > 0) {
                            vm.notifyFail({
                                response: {
                                    data: {
                                        message: 'Deleted ' + (d.deleted_count || 0) + ', failed ' + failed
                                            + ' (locked, in use by projects, or other constraint).'
                                    }
                                }
                            });
                        } else {
                            vm.notifySuccess('Deleted ' + (d.deleted_count || ids.length) + ' data structure(s)');
                        }
                        vm.loadStructures();
                        vm.loadAgencies();
                    })
                    .catch(function (err) {
                        vm.batchDeleting = false;
                        vm.notifyFail(err);
                    });
            });
        },
        duplicateStructure: function (row) {
            var vm = this;
            if (!row || !row.id) return;
            vm.askConfirm({
                title: vm.$t('duplicate_data_structure_title'),
                message: 'Duplicate data structure "' + vm.dsLabel(row) + '"? A new draft copy will be created.',
                confirmLabel: 'Duplicate'
            }).then(function (ok) {
                if (!ok) return;
                vm.duplicatingId = row.id;
                axios.post(vm.apiBase() + '/duplicate/' + row.id)
                    .then(function (res) {
                        vm.duplicatingId = null;
                        if (res.data && res.data.status === 'success' && res.data.id) {
                            vm.notifySuccess('Data structure duplicated');
                            vm.$router.push('/edit/' + res.data.id);
                        } else {
                            vm.loadStructures();
                        }
                    })
                    .catch(function (err) {
                        vm.duplicatingId = null;
                        vm.notifyFail(err);
                    });
            });
        },
        goView: function (row) {
            this.$router.push('/view/' + row.id);
        },
        goCreate: function () {
            this.$router.push('/edit');
        },
        goEdit: function (row) {
            this.$router.push('/edit/' + row.id);
        },
        openVersion: function (ver) {
            if (this.canEditDataStructure && !this.isRowLocked(ver)) {
                this.goEdit(ver);
            } else {
                this.goView(ver);
            }
        },
        goProjects: function (row) {
            this.$router.push('/projects/' + row.id);
        },
        exportUrl: function (row) {
            return this.apiBase() + '/export/' + row.id + '?download=1';
        },
        openImport: function (fmt) {
            this.importFormat = fmt === 'sdmx' ? 'sdmx' : 'json';
            this.importFile = null;
            this.importDsdId = '';
            this.importOverwriteCodelists = false;
            this.importDialog = true;
        },
        closeImport: function () {
            if (!this.importing) {
                this.importDialog = false;
            }
        },
        submitImport: function () {
            var vm = this;
            if (!vm.importCanSubmit) return;
            vm.importing = true;
            var url = vm.apiBase() + (vm.importFormat === 'json' ? '/import_json' : '/import_sdmx');
            var fd = new FormData();
            fd.append('file', vm.importFile);
            if (vm.importFormat === 'sdmx' && vm.importDsdId) {
                fd.append('dsd_id', vm.importDsdId);
            }
            if (vm.importOverwriteCodelists) {
                fd.append('overwrite_codelists', '1');
            }
            axios.post(url, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
                .then(function (res) {
                    vm.importing = false;
                    vm.importDialog = false;
                    vm.notifySuccess('Import completed');
                    vm.loadStructures();
                    vm.loadAgencies();
                    var id = null;
                    if (res.data && res.data.summary && res.data.summary.data_structure) {
                        id = res.data.summary.data_structure.id;
                    } else if (res.data && res.data.result && res.data.result.data_structure) {
                        id = res.data.result.data_structure.id;
                    }
                    if (id) {
                        vm.$router.push('/edit/' + id);
                    }
                })
                .catch(function (err) {
                    vm.importing = false;
                    vm.notifyFail(err);
                });
        }
    },
    template: `
        <div class="container-fluid projects-page codelists-page">
            <div class="projects-head">
                <h1 class="projects-title">{{ $t('data_structures') }}</h1>
                <div class="projects-head-actions">
                    <v-menu v-if="canImportDataStructure" offset-y nudge-bottom="4">
                        <template v-slot:activator="{ on, attrs }">
                            <v-btn class="page-btn" outlined small v-bind="attrs" v-on="on">
                                <v-icon small left>mdi-upload</v-icon>{{ $t('import') }}
                                <v-icon small right>mdi-chevron-down</v-icon>
                            </v-btn>
                        </template>
                        <v-list dense class="datafiles-menu">
                            <v-list-item @click="openImport('json')">
                                <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                                <v-list-item-title>{{ $t('import_json') }}</v-list-item-title>
                            </v-list-item>
                            <v-list-item @click="openImport('sdmx')">
                                <v-list-item-icon><v-icon small>mdi-file-xml-box</v-icon></v-list-item-icon>
                                <v-list-item-title>{{ $t('import_sdmx') }}</v-list-item-title>
                            </v-list-item>
                        </v-list>
                    </v-menu>
                    <v-btn v-if="canEditDataStructure" class="page-btn page-btn-primary" color="primary" depressed small @click="goCreate">
                        <v-icon small left>mdi-plus</v-icon>{{ $t('new_data_structure') }}
                    </v-btn>
                </div>
            </div>

            <div class="projects-toolbar">
                <div class="projects-search">
                    <v-icon small>mdi-magnify</v-icon>
                    <input
                        type="text"
                        dir="auto"
                        v-model="search"
                        :placeholder="$t('search_data_structures')"
                        :aria-label="$t('search_data_structures')"
                        @keyup.enter="submitSearch"
                    >
                    <button v-if="search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                        <v-icon small>mdi-close</v-icon>
                    </button>
                </div>

                <span v-if="allAgencies.length" class="d-inline-flex">
                    <v-menu offset-y nudge-bottom="4">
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
                </span>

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

            <div v-if="loading && !structures.length" class="page-card templates-state page-empty-state">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
                <div>{{ $t('loading') }}…</div>
            </div>

            <div v-else-if="loadError" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-alert-circle-outline</v-icon>
                <div>{{ loadError }}</div>
                <v-btn class="page-btn" small outlined @click="loadStructures">{{ $t('retry') }}</v-btn>
            </div>

            <div v-else-if="!structures.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-table-cog</v-icon>
                <div>{{ hasFilters ? $t('no_data_structures_match') : $t('no_data_structures') }}</div>
                <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
                <v-btn v-else-if="canEditDataStructure" class="page-btn" small outlined @click="goCreate">
                    <v-icon small left>mdi-plus</v-icon>{{ $t('new_data_structure') }}
                </v-btn>
            </div>

            <v-card v-else class="page-card projects-card">
                <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th v-if="canDeleteDataStructure" class="projects-col-check">
                                    <input
                                        type="checkbox"
                                        :checked="allSelectableChecked"
                                        :indeterminate.prop="someSelectableChecked"
                                        :disabled="!selectableRows.length"
                                        :aria-label="$t('select_all')"
                                        @change="toggleSelectAll"
                                    >
                                </th>
                                <th :aria-sort="ariaSort('title')">
                                    <div v-if="canDeleteDataStructure && selectedIds.length" class="projects-batch">
                                        <span class="projects-batch-count" aria-live="polite">{{ selectedIds.length }} {{ $t('selected') }}</span>
                                        <button
                                            type="button"
                                            class="projects-batch-button codelists-batch-danger"
                                            :disabled="batchDeleting"
                                            @click="confirmBatchDelete"
                                        >
                                            <v-icon x-small>mdi-delete-outline</v-icon>
                                            <span>{{ $t('delete_selected') }}</span>
                                        </button>
                                        <button type="button" class="projects-link" :disabled="batchDeleting" @click="clearSelection">{{ $t('clear') }}</button>
                                    </div>
                                    <button v-else type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'title' }" @click="setSort('title')">
                                        <span>{{ $t('data_structure') }}</span>
                                        <v-icon x-small>{{ sortIcon('title') }}</v-icon>
                                    </button>
                                </th>
                                <th class="codelists-col-agency" :aria-sort="ariaSort('agency')">
                                    <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'agency' }" @click="setSort('agency')">
                                        <span>{{ $t('agency') }}</span>
                                        <v-icon x-small>{{ sortIcon('agency') }}</v-icon>
                                    </button>
                                </th>
                                <th class="codelists-col-version">{{ $t('version') }}</th>
                                <th class="codelists-col-num" :aria-sort="ariaSort('projects')">
                                    <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'projects' }" @click="setSort('projects')">
                                        <span>{{ $t('dsd_projects') }}</span>
                                        <v-icon x-small>{{ sortIcon('projects') }}</v-icon>
                                    </button>
                                </th>
                                <th class="codelists-col-date" :aria-sort="ariaSort('modified')">
                                    <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'modified' }" @click="setSort('modified')">
                                        <span>{{ $t('modified') }}</span>
                                        <v-icon x-small>{{ sortIcon('modified') }}</v-icon>
                                    </button>
                                </th>
                                <th class="codelists-col-status" :aria-sort="ariaSort('status')">
                                    <button type="button" class="fm-sort" :class="{ 'is-sorted': sortBy === 'status' }" @click="setSort('status')">
                                        <span>{{ $t('status') }}</span>
                                        <v-icon x-small>{{ sortIcon('status') }}</v-icon>
                                    </button>
                                </th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="item in structures">
                                <tr
                                    :key="item.id"
                                    :class="{ 'is-selected': isSelected(item), 'has-versions-open': expandedId === item.id }"
                                >
                                    <td v-if="canDeleteDataStructure" class="projects-col-check">
                                        <input
                                            type="checkbox"
                                            :checked="isSelected(item)"
                                            :disabled="!isRowSelectable(item)"
                                            :aria-label="dsLabel(item)"
                                            @change="toggleSelect(item)"
                                        >
                                    </td>
                                    <td>
                                        <div class="projects-item">
                                            <div class="projects-thumb codelists-thumb" aria-hidden="true">
                                                <v-icon size="18">mdi-table-cog</v-icon>
                                            </div>
                                            <div class="projects-item-body">
                                                <a :href="'#/view/' + item.id" class="projects-item-title" dir="auto" @click.prevent="goView(item)">{{ dsLabel(item) }}</a>
                                                <div v-if="dsSubtitle(item)" class="projects-item-sub codelists-mono" dir="auto">{{ dsSubtitle(item) }}</div>
                                                <div v-if="item.description" class="projects-item-sub" dir="auto">{{ item.description }}</div>
                                                <div v-if="hasMultipleVersions(item)" class="projects-item-chips">
                                                    <button
                                                        type="button"
                                                        class="projects-chip is-versions"
                                                        :class="{ 'is-open': expandedId === item.id }"
                                                        :aria-expanded="expandedId === item.id ? 'true' : 'false'"
                                                        @click.stop="toggleExpand(item)"
                                                    >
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
                                        <button
                                            v-if="item.projects_count > 0"
                                            type="button"
                                            class="codelists-dsd-used"
                                            :title="$t('view_projects_using_dsd')"
                                            @click.stop="goProjects(item)"
                                        >{{ Number(item.projects_count).toLocaleString() }}</button>
                                        <span v-else class="projects-not-shared">0</span>
                                    </td>
                                    <td class="codelists-col-date" :title="formatUpdatedTitle(item)">
                                        {{ formatUpdated(item) }}
                                    </td>
                                    <td class="codelists-col-status">
                                        <span class="templates-badge" :class="statusBadgeClass(item.status)">
                                            <v-icon v-if="item.status === 'published'" x-small>mdi-check-circle-outline</v-icon>
                                            <v-icon v-else-if="item.status === 'archived'" x-small>mdi-archive-outline</v-icon>
                                            {{ statusLabel(item.status) }}
                                        </span>
                                    </td>
                                    <td class="projects-col-actions">
                                        <v-btn
                                            small
                                            icon
                                            :loading="deletingId === item.id || duplicatingId === item.id"
                                            :title="$t('more_options')"
                                            :aria-label="$t('more_options') + ': ' + dsLabel(item)"
                                            aria-haspopup="menu"
                                            @click.stop="showMenu($event, item)"
                                        >
                                            <v-icon>mdi-dots-vertical</v-icon>
                                        </v-btn>
                                    </td>
                                </tr>
                                <tr v-if="expandedId === item.id" :key="'ver-' + item.id" class="projects-versions-row">
                                    <td :colspan="columnCount">
                                        <div class="versions-list" :class="{ 'codelists-versions-indent': canDeleteDataStructure }">
                                            <v-progress-linear v-if="versionsLoading[item.id]" indeterminate height="2"></v-progress-linear>
                                            <table v-else class="versions-table">
                                                <thead>
                                                    <tr>
                                                        <th class="versions-col-number">{{ $t('version') }}</th>
                                                        <th>{{ $t('status') }}</th>
                                                        <th>{{ $t('idno') }}</th>
                                                        <th class="codelists-col-date">{{ $t('modified') }}</th>
                                                        <th class="versions-col-actions"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr v-for="ver in versionRowsFor(item)" :key="ver.id">
                                                        <td class="codelists-mono">{{ ver.version }}</td>
                                                        <td>
                                                            <span class="templates-badge" :class="statusBadgeClass(ver.status)">{{ statusLabel(ver.status) }}</span>
                                                        </td>
                                                        <td class="codelists-mono">{{ ver.idno || '–' }}</td>
                                                        <td class="codelists-col-date" :title="formatUpdatedTitle(ver)">{{ formatUpdated(ver) }}</td>
                                                        <td class="versions-col-actions">
                                                            <button type="button" class="projects-link" @click="openVersion(ver)">{{ $t('codelist_open') }}</button>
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
                    <v-list-item @click="goView(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-eye-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('codelist_view') }}</v-list-item-title>
                    </v-list-item>
                    <v-list-item v-if="canEditDataStructure" @click="goEdit(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-pencil-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('edit') }}</v-list-item-title>
                    </v-list-item>
                    <v-list-item v-if="canEditDataStructure" @click="duplicateStructure(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-content-duplicate</v-icon></v-list-item-icon>
                        <v-list-item-title>Duplicate</v-list-item-title>
                    </v-list-item>
                    <v-list-item v-if="menu_item.projects_count > 0" @click="goProjects(menu_item)">
                        <v-list-item-icon><v-icon small>mdi-folder-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('dsd_projects') }}</v-list-item-title>
                    </v-list-item>
                    <v-divider></v-divider>
                    <v-list-item :href="exportUrl(menu_item)" target="_blank" rel="noopener noreferrer">
                        <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                        <v-list-item-title>{{ $t('export_json') }}</v-list-item-title>
                    </v-list-item>
                    <v-divider v-if="canDeleteDataStructure"></v-divider>
                    <v-list-item v-if="canDeleteDataStructure" :disabled="isRowLocked(menu_item) || (menu_item.projects_count > 0)" @click="confirmDelete(menu_item)">
                        <v-list-item-icon><v-icon small color="error">mdi-delete-outline</v-icon></v-list-item-icon>
                        <v-list-item-title class="error--text">{{ $t('delete') }}</v-list-item-title>
                    </v-list-item>
                </v-list>
            </v-menu>

            <v-dialog v-model="importDialog" max-width="560" content-class="page-dialog" @click:outside="closeImport">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h3 class="page-dialog-title">{{ importFormat === 'json' ? $t('import_dsd_json') : $t('import_dsd_sdmx') }}</h3>
                        <v-btn icon small class="page-dialog-close" :disabled="importing" @click="closeImport">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <label class="page-dialog-label" for="ds-import-file">{{ importFormat === 'json' ? 'JSON file' : 'SDMX-ML XML file' }}</label>
                        <v-file-input
                            id="ds-import-file"
                            v-model="importFile"
                            dense
                            outlined
                            hide-details
                            prepend-icon=""
                            prepend-inner-icon="mdi-paperclip"
                            class="page-field"
                            :accept="importFormat === 'json' ? '.json' : '.xml'"
                            :placeholder="importFormat === 'json' ? 'Choose a JSON file' : 'Choose an SDMX-ML XML file'"
                            :disabled="importing"
                            show-size
                        ></v-file-input>
                        <template v-if="importFormat === 'sdmx'">
                            <div class="mt-3">
                                <label class="page-dialog-label" for="ds-import-id">DataStructure @id (optional)</label>
                                <v-text-field
                                    id="ds-import-id"
                                    v-model="importDsdId"
                                    dense
                                    outlined
                                    hide-details
                                    class="page-field schemas-mono"
                                    :disabled="importing"
                                ></v-text-field>
                                <p class="page-dialog-help mt-1 mb-0">When the file contains multiple DSDs.</p>
                            </div>
                            <div class="page-dialog-section page-dialog-checks mt-3">
                                <v-checkbox
                                    v-model="importOverwriteCodelists"
                                    hide-details
                                    dense
                                    label="Overwrite existing codelists (same agency, name, version)"
                                    :disabled="importing"
                                ></v-checkbox>
                            </div>
                        </template>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small :disabled="importing" @click="closeImport">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="importing" :disabled="!importCanSubmit" @click="submitImport">{{ $t('import') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
