// Read-only preview of a codelist (metadata, header translations, items + labels).
Vue.component('codelist-view', {
    props: {
        id: { type: [String, Number], required: true }
    },
    data: function () {
        return {
            loading: false,
            codelist: null,
            translations: [],
            loadError: null,
            // codes + server-side pagination/search
            codes: [],
            codesLoading: false,
            codesTotal: 0,
            codesPage: 1,
            codesPerPage: 50,
            codesSearchInput: '',
            codesSearch: ''
        };
    },
    computed: {
        numericId: function () {
            var n = parseInt(this.id, 10);
            return isNaN(n) ? null : n;
        },
        codesOffset: function () {
            return (this.codesPage - 1) * this.codesPerPage;
        },
        codeById: function () {
            var m = {};
            (this.codes || []).forEach(function (c) {
                m[c.id] = c.code || '';
            });
            return m;
        },
        itemRows: function () {
            var vm = this;
            return (this.codes || []).map(function (c) {
                var pid = c.parent_id != null && c.parent_id !== '' ? parseInt(c.parent_id, 10) : null;
                var parentCode = '';
                if (pid && vm.codeById[pid]) {
                    parentCode = vm.codeById[pid];
                } else if (pid) {
                    parentCode = '#' + pid;
                }
                var labels = c.labels || [];
                var labelParts = labels.map(function (l) {
                    var s = (l.language || '') + ': ' + (l.label || '');
                    if (l.description) {
                        s += ' — ' + l.description;
                    }
                    return s;
                });
                return {
                    id: c.id,
                    code: c.code || '',
                    sort_order: c.sort_order != null && c.sort_order !== '' ? c.sort_order : '—',
                    parent_code: parentCode || '—',
                    labels: labels,
                    labels_text: labelParts.length ? labelParts.join(' · ') : '—'
                };
            });
        },
        statusBadgeClass: function () {
            var s = ((this.codelist && this.codelist.status) || 'active').toLowerCase();
            if (s === 'active') return 'is-default';
            if (s === 'locked') return 'is-draft';
            return '';
        },
        statusLabel: function () {
            var s = ((this.codelist && this.codelist.status) || 'active').toLowerCase();
            var key = 'codelist_status_' + s;
            var translated = this.$t ? this.$t(key) : '';
            if (translated && translated !== key) return translated;
            return s.charAt(0).toUpperCase() + s.slice(1);
        },
        itemHeaders: function () {
            return [
                { text: 'Code', value: 'code', sortable: false },
                { text: 'Sort', value: 'sort_order', sortable: false, width: '80px' },
                { text: 'Parent', value: 'parent_code', sortable: false, width: '120px' },
                { text: 'Labels', value: 'labels_text', sortable: false }
            ];
        },
        translationHeaders: function () {
            return [
                { text: 'Language', value: 'language', width: '100px' },
                { text: 'Label', value: 'label' },
                { text: 'Description', value: 'description' }
            ];
        }
    },
    watch: {
        id: function () {
            this.loadAll();
        },
        '$route.params.id': function () {
            this.loadAll();
        }
    },
    mounted: function () {
        this.loadAll();
    },
    methods: {
        apiBase: function () {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/api/codelists';
        },
        notifyFail: function (err) {
            var m = 'Request failed';
            if (err.response && err.response.data && err.response.data.message) {
                m = err.response.data.message;
            }
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onFail', m);
            } else {
                alert(m);
            }
        },
        loadAll: function () {
            var vm = this;
            vm.loadError = null;
            if (!vm.numericId) {
                vm.loadError = 'Invalid codelist id';
                return;
            }
            vm.loading = true;
            vm.codelist = null;
            vm.translations = [];
            vm.codes = [];
            vm.codesTotal = 0;
            vm.codesPage = 1;
            vm.codesSearch = '';
            vm.codesSearchInput = '';
            var base = vm.apiBase();
            var id = vm.numericId;
            Promise.all([
                axios.get(base + '/single/' + id),
                axios.get(base + '/codelist_translations/' + id)
            ])
                .then(function (results) {
                    vm.loading = false;
                    if (results[0].data && results[0].data.status === 'success' && results[0].data.codelist) {
                        vm.codelist = results[0].data.codelist;
                    } else {
                        vm.loadError = 'Codelist not found';
                        return;
                    }
                    if (results[1].data && results[1].data.status === 'success') {
                        vm.translations = results[1].data.translations || [];
                    }
                    vm.loadCodes();
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.loadError = 'Could not load codelist';
                    vm.notifyFail(err);
                });
        },
        loadCodes: function () {
            var vm = this;
            if (!vm.numericId) return;
            vm.codesLoading = true;
            var params = [
                'offset=' + vm.codesOffset,
                'limit=' + vm.codesPerPage
            ];
            if (vm.codesSearch) {
                params.push('search=' + encodeURIComponent(vm.codesSearch));
            }
            axios.get(vm.apiBase() + '/codes/' + vm.numericId + '?' + params.join('&'))
                .then(function (res) {
                    vm.codesLoading = false;
                    if (res.data && res.data.status === 'success') {
                        vm.codes = res.data.codes || [];
                        vm.codesTotal = res.data.total != null ? res.data.total : vm.codes.length;
                    }
                })
                .catch(function (err) {
                    vm.codesLoading = false;
                    vm.notifyFail(err);
                });
        },
        onCodesSearchInput: function () {
            var vm = this;
            if (vm._searchTimer) clearTimeout(vm._searchTimer);
            vm._searchTimer = setTimeout(function () {
                vm.codesSearch = (vm.codesSearchInput || '').trim();
                vm.codesPage = 1;
                vm.loadCodes();
            }, 400);
        },
        onCodesSearchSubmit: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.codesSearch = (this.codesSearchInput || '').trim();
            this.codesPage = 1;
            this.loadCodes();
        },
        onCodesSearchClear: function () {
            if (this._searchTimer) clearTimeout(this._searchTimer);
            this.codesSearchInput = '';
            this.codesSearch = '';
            this.codesPage = 1;
            this.loadCodes();
        },
        prevPage: function () {
            if (this.codesPage > 1) {
                this.codesPage--;
                this.loadCodes();
            }
        },
        nextPage: function () {
            if (this.codesOffset + this.codesPerPage < this.codesTotal) {
                this.codesPage++;
                this.loadCodes();
            }
        },
        sdmxExportUrl: function (version) {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/api/codelists/export_sdmx/' + this.numericId + '?version=' + version;
        },
        exportJsonUrl: function () {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/api/codelists/export_json/' + this.numericId + '?download=1';
        },
        backToList: function () {
            this.$router.push('/');
        },
        goEdit: function () {
            if (this.numericId) {
                this.$router.push('/edit/' + this.numericId);
            }
        }
    },
    template: `
        <div class="schemas-form-page codelists-view-page">
            <a href="#/" class="members-back" @click.prevent="backToList">
                <v-icon small>mdi-arrow-left</v-icon>{{ $t('back_to_codelists') }}
            </a>

            <div class="projects-head">
                <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                    <h1 class="projects-title" dir="auto">
                        {{ codelist ? (codelist.title || codelist.name) : $t('codelist') }}
                        <span v-if="codelist && codelist.idno" class="members-collection schemas-mono">{{ codelist.idno }}</span>
                    </h1>
                    <span v-if="codelist && codelist.status" class="templates-badge" :class="statusBadgeClass">{{ statusLabel }}</span>
                </div>
                <div class="projects-head-actions">
                    <v-btn small outlined class="page-btn" :disabled="!numericId" tag="a"
                        :href="exportJsonUrl()" title="Download JSON">
                        <v-icon left small>mdi-code-json</v-icon>{{ $t('export_json') }}
                    </v-btn>
                    <v-btn small outlined class="page-btn" :disabled="!numericId" tag="a"
                        :href="sdmxExportUrl('2.1')" title="Download SDMX 2.1 Structure XML">
                        <v-icon left small>mdi-download-outline</v-icon>SDMX 2.1
                    </v-btn>
                    <v-btn small outlined class="page-btn" :disabled="!numericId" tag="a"
                        :href="sdmxExportUrl('3.0')" title="Download SDMX 3.0 Structure XML">
                        <v-icon left small>mdi-download-outline</v-icon>SDMX 3.0
                    </v-btn>
                    <v-btn color="primary" depressed small class="page-btn page-btn-primary" :disabled="!numericId" @click="goEdit">
                        <v-icon left small>mdi-pencil-outline</v-icon>{{ $t('edit') }}
                    </v-btn>
                </div>
            </div>

            <div v-if="loadError && !loading" class="schemas-note is-error mb-4">
                <v-icon small>mdi-alert-circle-outline</v-icon>
                <div>{{ loadError }}</div>
            </div>

            <v-progress-linear v-if="loading" indeterminate height="2" color="primary" class="mb-4"></v-progress-linear>

            <template v-if="codelist && !loading">
                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title">{{ $t('codelist_details') }}</h2>
                    </div>
                    <div class="schemas-section-body">
                        <dl class="codelists-meta-grid">
                            <div>
                                <dt>Agency</dt>
                                <dd class="schemas-mono">{{ codelist.agency || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Name</dt>
                                <dd class="schemas-mono">{{ codelist.name || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Version</dt>
                                <dd class="schemas-mono">{{ codelist.version || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Database ID</dt>
                                <dd class="schemas-mono">{{ codelist.id }}</dd>
                            </div>
                            <div class="codelists-meta-span-2">
                                <dt>Title</dt>
                                <dd dir="auto">{{ codelist.title || '—' }}</dd>
                            </div>
                            <div class="codelists-meta-span-2">
                                <dt>Idno</dt>
                                <dd class="schemas-mono">{{ codelist.idno || '—' }}</dd>
                            </div>
                            <div v-if="codelist.description" class="codelists-meta-span-4">
                                <dt>Description</dt>
                                <dd class="codelist-view-pre" dir="auto">{{ codelist.description }}</dd>
                            </div>
                            <div v-if="codelist.uri" class="codelists-meta-span-4">
                                <dt>URI</dt>
                                <dd class="schemas-mono">
                                    <a :href="codelist.uri" target="_blank" rel="noopener" class="codelists-uri-link">{{ codelist.uri }}</a>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </v-card>

                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <div class="d-flex align-center" style="gap: 8px;">
                            <h2 class="page-card-title">{{ $t('codelist_translations') }}</h2>
                            <span v-if="translations.length" class="page-group-count">{{ translations.length }}</span>
                        </div>
                    </div>
                    <div v-if="translations.length" class="projects-table-wrap">
                        <table class="page-table codelists-view-table">
                            <thead>
                                <tr>
                                    <th style="width: 110px;">Language</th>
                                    <th>Label</th>
                                    <th>Description</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(tr, ti) in translations" :key="tr.id || ti">
                                    <td><span class="codelists-lang-tag">{{ tr.language || '—' }}</span></td>
                                    <td dir="auto">{{ tr.label || '—' }}</td>
                                    <td class="codelists-muted codelist-view-pre" dir="auto">{{ tr.description || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="schemas-section-body schemas-empty">No translation rows.</div>
                </v-card>

                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <div class="d-flex align-center" style="gap: 8px;">
                            <h2 class="page-card-title">{{ $t('codelist_items') }}</h2>
                            <span class="page-group-count">{{ codesTotal }}</span>
                        </div>
                        <div class="projects-search">
                            <v-icon small>mdi-magnify</v-icon>
                            <input
                                type="search"
                                v-model="codesSearchInput"
                                placeholder="Search codes"
                                aria-label="Search codes"
                                @input="onCodesSearchInput"
                                @keyup.enter="onCodesSearchSubmit"
                            />
                            <button v-if="codesSearchInput" type="button" class="codelists-search-clear" @click="onCodesSearchClear" aria-label="Clear search">
                                <v-icon x-small>mdi-close</v-icon>
                            </button>
                        </div>
                    </div>
                    <v-progress-linear v-if="codesLoading" indeterminate height="2" color="primary"></v-progress-linear>
                    <div v-if="itemRows.length" class="projects-table-wrap">
                        <table class="page-table codelists-view-table codelist-view-items">
                            <thead>
                                <tr>
                                    <th style="width: 140px;">Code</th>
                                    <th style="width: 80px;">Sort</th>
                                    <th style="width: 130px;">Parent</th>
                                    <th>Labels</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in itemRows" :key="row.id">
                                    <td class="schemas-mono codelists-code-cell">{{ row.code }}</td>
                                    <td class="schemas-mono codelists-muted">{{ row.sort_order }}</td>
                                    <td class="schemas-mono codelists-muted">{{ row.parent_code }}</td>
                                    <td>
                                        <div v-if="row.labels && row.labels.length" class="codelists-labels-list">
                                            <div v-for="(l, li) in row.labels" :key="l.id || li" class="codelists-label-line">
                                                <span class="codelists-lang-tag">{{ l.language || '—' }}</span>
                                                <span class="codelists-label-text" dir="auto">{{ l.label || '' }}</span>
                                                <span v-if="l.description" class="codelists-label-desc" dir="auto">— {{ l.description }}</span>
                                            </div>
                                        </div>
                                        <span v-else class="codelists-muted">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else-if="!codesLoading" class="schemas-section-body schemas-empty">
                        {{ codesSearch ? 'No codes match \u201c' + codesSearch + '\u201d.' : 'No items in this codelist.' }}
                    </div>
                    <div v-if="codesTotal > codesPerPage || codesPage > 1" class="codelists-pager">
                        <span class="projects-count">
                            {{ codesOffset + 1 }}–{{ Math.min(codesOffset + codesPerPage, codesTotal) }} of {{ codesTotal }}
                        </span>
                        <div class="d-flex align-center" style="gap: 4px;">
                            <v-btn icon small class="page-btn" :disabled="codesPage <= 1 || codesLoading" @click="prevPage" aria-label="Previous page">
                                <v-icon small>mdi-chevron-left</v-icon>
                            </v-btn>
                            <v-btn icon small class="page-btn" :disabled="codesOffset + codesPerPage >= codesTotal || codesLoading" @click="nextPage" aria-label="Next page">
                                <v-icon small>mdi-chevron-right</v-icon>
                            </v-btn>
                        </div>
                    </div>
                </v-card>
            </template>
        </div>
    `
});
