Vue.component('data-structure-view', {
    props: { id: { type: [String, Number], required: true } },
    data: function () {
        return {
            loading: false,
            loadError: '',
            structure: null,
            components: []
        };
    },
    computed: {
        numericId: function () {
            return parseInt(this.id, 10);
        },
        canEditDataStructure: function () {
            return typeof CI !== 'undefined' && CI && CI.user_info && CI.user_info.can_edit_data_structure === true;
        },
        canEdit: function () {
            if (!this.structure || !this.canEditDataStructure) {
                return false;
            }
            var s = (this.structure.status || 'draft').toLowerCase();
            return s !== 'published' && s !== 'archived';
        },
        statusLabel: function () {
            var s = ((this.structure && this.structure.status) || 'draft').toLowerCase();
            if (s === 'draft') return 'Draft';
            if (s === 'review') return 'Review';
            if (s === 'published') return 'Published';
            if (s === 'deprecated') return 'Deprecated';
            if (s === 'archived') return 'Archived';
            return s;
        },
        statusBadgeClass: function () {
            var s = ((this.structure && this.structure.status) || 'draft').toLowerCase();
            if (s === 'published') return 'is-default';
            if (s === 'review') return 'is-info';
            if (s === 'deprecated') return 'is-draft';
            return '';
        }
    },
    watch: {
        id: function () { this.load(); }
    },
    mounted: function () { this.load(); },
    methods: {
        siteBase: function () {
            return (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
        },
        apiBase: function () {
            return this.siteBase() + '/api/data_structures';
        },
        codelistUrl: function (comp) {
            if (!comp || !comp.codelist_id) return null;
            return this.siteBase() + '/codelists#/view/' + parseInt(comp.codelist_id, 10);
        },
        load: function () {
            var vm = this;
            vm.loading = true;
            vm.loadError = '';
            vm.structure = null;
            vm.components = [];
            axios.get(vm.apiBase() + '/single/' + vm.numericId + '?with_components=1')
                .then(function (res) {
                    vm.loading = false;
                    if (res.data && res.data.status === 'success' && res.data.data_structure) {
                        var ds = res.data.data_structure;
                        vm.structure = ds;
                        vm.components = (ds.components || []).map(function (c) {
                            var ref = '';
                            if (c.codelist_reference && c.codelist_reference.idno) {
                                ref = c.codelist_reference.idno;
                            } else if (c.codelist_reference && c.codelist_reference.name) {
                                ref = (c.codelist_reference.agency || '') + ':' + c.codelist_reference.name;
                            }
                            return Object.assign({}, c, { codelist_ref: ref });
                        });
                    } else {
                        vm.loadError = 'Data structure not found.';
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    var msg = (err.response && err.response.data && err.response.data.message) || 'Load failed';
                    vm.loadError = msg;
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                });
        },
        exportUrl: function () {
            return this.apiBase() + '/export/' + this.numericId + '?download=1';
        },
        back: function () {
            this.$router.push('/');
        },
        goEdit: function () {
            this.$router.push('/edit/' + this.numericId);
        },
        goProjects: function () {
            this.$router.push('/projects/' + this.numericId);
        }
    },
    template: `
        <div class="schemas-form-page codelists-view-page">
            <a href="#/" class="members-back" @click.prevent="back">
                <v-icon small>mdi-arrow-left</v-icon>{{ $t('back_to_data_structures') }}
            </a>

            <div class="projects-head">
                <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                    <h1 class="projects-title" dir="auto">
                        {{ structure ? (structure.title || structure.name) : $t('data_structure') }}
                        <span v-if="structure && structure.idno" class="members-collection schemas-mono">{{ structure.idno }}</span>
                    </h1>
                    <span v-if="structure && structure.status" class="templates-badge" :class="statusBadgeClass">{{ statusLabel }}</span>
                </div>
                <div class="projects-head-actions" v-if="structure && !loading">
                    <v-btn small outlined class="page-btn" @click="goProjects">
                        <v-icon left small>mdi-folder-outline</v-icon>{{ $t('dsd_projects') }}
                    </v-btn>
                    <v-btn small outlined class="page-btn" tag="a" :href="exportUrl()" target="_blank" rel="noopener noreferrer">
                        <v-icon left small>mdi-code-json</v-icon>{{ $t('export_json') }}
                    </v-btn>
                    <v-btn v-if="canEdit" color="primary" depressed small class="page-btn page-btn-primary" @click="goEdit">
                        <v-icon left small>mdi-pencil-outline</v-icon>{{ $t('edit') }}
                    </v-btn>
                </div>
            </div>

            <div v-if="loadError && !loading" class="schemas-note is-error mb-4">
                <v-icon small>mdi-alert-circle-outline</v-icon>
                <div>{{ loadError }}</div>
            </div>

            <v-progress-linear v-if="loading" indeterminate height="2" color="primary" class="mb-4"></v-progress-linear>

            <template v-if="structure && !loading">
                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title">{{ $t('codelist_details') }}</h2>
                    </div>
                    <div class="schemas-section-body">
                        <dl class="codelists-meta-grid">
                            <div>
                                <dt>Agency</dt>
                                <dd class="schemas-mono">{{ structure.agency || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Name</dt>
                                <dd class="schemas-mono">{{ structure.name || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Version</dt>
                                <dd class="schemas-mono">{{ structure.version || '—' }}</dd>
                            </div>
                            <div>
                                <dt>Database ID</dt>
                                <dd class="schemas-mono">{{ structure.id }}</dd>
                            </div>
                            <div class="codelists-meta-span-2">
                                <dt>Title</dt>
                                <dd dir="auto">{{ structure.title || '—' }}</dd>
                            </div>
                            <div class="codelists-meta-span-2">
                                <dt>Idno</dt>
                                <dd class="schemas-mono">{{ structure.idno || '—' }}</dd>
                            </div>
                            <div v-if="structure.description" class="codelists-meta-span-4">
                                <dt>Description</dt>
                                <dd class="codelist-view-pre" dir="auto">{{ structure.description }}</dd>
                            </div>
                        </dl>
                    </div>
                </v-card>

                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <div class="d-flex align-center" style="gap: 8px;">
                            <h2 class="page-card-title">{{ $t('dsd_components') }}</h2>
                            <span class="page-group-count">{{ components.length }}</span>
                        </div>
                    </div>
                    <div v-if="components.length" class="projects-table-wrap">
                        <table class="page-table codelists-view-table">
                            <thead>
                                <tr>
                                    <th style="width: 72px;">Order</th>
                                    <th style="width: 170px;">Name</th>
                                    <th>Label</th>
                                    <th style="width: 130px;">Column type</th>
                                    <th style="width: 110px;">Data type</th>
                                    <th>Codelist</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(comp, ci) in components" :key="comp.id || ci">
                                    <td class="schemas-mono codelists-muted">{{ comp.sort_order != null ? comp.sort_order : '—' }}</td>
                                    <td class="schemas-mono codelists-code-cell">{{ comp.name }}</td>
                                    <td dir="auto">{{ comp.label || '—' }}</td>
                                    <td><span v-if="comp.column_type" class="codelists-lang-tag">{{ comp.column_type }}</span><span v-else class="codelists-muted">—</span></td>
                                    <td class="schemas-mono codelists-muted">{{ comp.data_type || '—' }}</td>
                                    <td>
                                        <a v-if="comp.codelist_ref && codelistUrl(comp)" :href="codelistUrl(comp)" class="codelists-uri-link schemas-mono">{{ comp.codelist_ref }}</a>
                                        <span v-else-if="comp.codelist_ref" class="schemas-mono">{{ comp.codelist_ref }}</span>
                                        <span v-else class="codelists-muted">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="schemas-section-body schemas-empty">No components defined.</div>
                </v-card>

                <data-structure-validation-panel :structure-id="numericId"></data-structure-validation-panel>
            </template>
        </div>
    `
});
