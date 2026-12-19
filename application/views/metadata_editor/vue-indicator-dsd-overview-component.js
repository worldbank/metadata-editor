Vue.component('indicator-dsd-overview', {
    data() {
        return {
            dataset_id: project_sid,
            loading: false,
            componentsLoading: false,
            error: null,
            report: null,
            binding: null,
            components: [],
            bindGlobalDialog: false,
            globalStructuresList: [],
            globalStructuresLoading: false,
            bindStructureId: null,
            bindingGlobal: false,
            removeDialog: false,
            removing: false,
            isValidating: false,
            compHeaders: [
                { text: 'Order', value: 'sort_order', width: '72px' },
                { text: 'Name', value: 'name' },
                { text: 'Label', value: 'label' },
                { text: 'Column type', value: 'column_type' },
                { text: 'Data type', value: 'data_type' },
                { text: 'Codelist', value: 'codelist_ref' }
            ]
        };
    },

    mounted() {
        this.loadAll();
    },

    computed: {
        structure() {
            return this.report && this.report.structure ? this.report.structure : null;
        },
        summary() {
            return this.structure && this.structure.summary ? this.structure.summary : null;
        },
        totalColumns() {
            if (this.binding && this.binding.column_count) {
                return this.binding.column_count;
            }
            return this.summary ? (this.summary.total_columns || 0) : 0;
        },
        structureValid() {
            return this.structure ? this.structure.valid : null;
        },
        structureErrors() {
            return this.structure ? (this.structure.errors || []) : [];
        },
        structureWarnings() {
            return this.structure ? (this.structure.warnings || []) : [];
        },
        hasValidationIssues() {
            if (this.structureErrors.length > 0 || this.structureWarnings.length > 0) {
                return true;
            }
            var dv = this.dataValidation;
            if (this.hasPublishedData && dv && !dv.skipped) {
                if (Array.isArray(dv.errors) && dv.errors.length > 0) {
                    return true;
                }
                if (Array.isArray(dv.warnings) && dv.warnings.length > 0) {
                    return true;
                }
            }
            return false;
        },
        hasPublishedData() {
            return !!(this.binding && this.binding.has_published_data);
        },
        dataValidation() {
            return (this.report && this.report.data_validation) ? this.report.data_validation : null;
        },
        overallValid() {
            return this.report ? this.report.valid : null;
        },
        isBound() {
            return !!(this.binding && this.binding.bound);
        },
        globalStructure() {
            return (this.binding && this.binding.global_structure) ? this.binding.global_structure : null;
        },
        globalStructureTitle() {
            var ds = this.globalStructure;
            if (!ds) {
                return 'Data structure';
            }
            return ds.title || ds.name || ds.idno || 'Data structure';
        },
        globalStructureDetailUrl() {
            var ds = this.globalStructure;
            if (!ds || !ds.id) {
                return null;
            }
            var root = (typeof CI !== 'undefined' && CI.base_url) ? String(CI.base_url).replace(/\/?$/, '') : '';
            return root + '/data_structures#/view/' + parseInt(ds.id, 10);
        },
        canEditProjectDsd() {
            if (typeof this.$store === 'undefined' || !this.$store.getters.getUserHasEditAccess) {
                return false;
            }
            return this.$store.getters.getUserHasEditAccess && !this.$store.state.project_is_locked;
        },
        canRemoveStructure() {
            return this.canEditProjectDsd && (this.isBound || this.totalColumns > 0);
        },
        removeConfirmMessage() {
            return 'Remove the data structure from this project?';
        }
    },

    methods: {
        async loadAll() {
            this.loading = true;
            this.error = null;
            try {
                await Promise.all([this.loadReport(), this.loadBinding()]);
                await this.loadComponents();
            } catch (e) {
                this.error = (e.response && e.response.data && e.response.data.message) || e.message || 'Could not load DSD summary';
            } finally {
                this.loading = false;
            }
        },

        async loadReport() {
            this.isValidating = true;
            try {
                const res = await axios.get(CI.base_url + '/api/indicator_dsd/validate/' + this.dataset_id);
                this.report = res.data || null;
            } finally {
                this.isValidating = false;
            }
        },

        refreshValidation() {
            return this.loadReport();
        },

        formatObservationKeyColumns(cols) {
            if (!cols || !cols.length) {
                return '';
            }
            return cols.map(function(kc) {
                var nm = (kc && kc.dsd_name) ? String(kc.dsd_name) : '';
                var tp = (kc && kc.column_type) ? String(kc.column_type) : '';
                return tp ? (nm + ' (' + tp + ')') : nm;
            }).join(', ');
        },

        async loadBinding() {
            try {
                const res = await axios.get(CI.base_url + '/api/indicator_dsd/binding/' + this.dataset_id);
                this.binding = res.data || {};
            } catch (e) {
                this.binding = { bound: false, column_count: 0 };
            }
        },

        async loadComponents() {
            this.components = [];
            this.componentsLoading = true;
            try {
                var ds = this.globalStructure;
                if (ds && ds.id) {
                    const res = await axios.get(
                        CI.base_url + '/api/data_structures/single/' + parseInt(ds.id, 10) + '?with_components=1'
                    );
                    if (res.data && res.data.status === 'success' && res.data.data_structure) {
                        var structure = res.data.data_structure;
                        this.components = (structure.components || []).map(function(c) {
                            var ref = '';
                            if (c.codelist_reference && c.codelist_reference.idno) {
                                ref = c.codelist_reference.idno;
                            } else if (c.codelist_reference && c.codelist_reference.name) {
                                ref = (c.codelist_reference.agency || '') + ':' + c.codelist_reference.name;
                            } else if (c.codelist_type && c.codelist_type !== 'none') {
                                ref = c.codelist_type;
                            }
                            return Object.assign({}, c, { codelist_ref: ref });
                        });
                        return;
                    }
                }

                if (this.totalColumns > 0) {
                    const res = await axios.get(CI.base_url + '/api/indicator_dsd/' + this.dataset_id, {
                        params: { detailed: 1 }
                    });
                    var cols = Array.isArray(res.data && res.data.columns) ? res.data.columns : [];
                    this.components = cols.map(function(c, idx) {
                        var ref = '';
                        if (c.codelist_type === 'global' && c.global_codelist_id) {
                            ref = 'registry #' + c.global_codelist_id;
                        }
                        return {
                            sort_order: c.sort_order != null ? c.sort_order : (idx + 1),
                            name: c.name || '',
                            label: c.label || '',
                            column_type: c.column_type || '',
                            data_type: c.data_type || '',
                            codelist_ref: ref
                        };
                    });
                }
            } catch (e) {
                // Non-fatal: validation summary still useful without component rows
            } finally {
                this.componentsLoading = false;
            }
        },

        openBindGlobalDialog() {
            var vm = this;
            vm.bindStructureId = null;
            vm.bindGlobalDialog = true;
            vm.globalStructuresLoading = true;
            axios.get(CI.base_url + '/api/data_structures', { params: { page: 1, per_page: 200 } })
                .then(function(res) {
                    var data = res.data || {};
                    vm.globalStructuresList = Array.isArray(data.data_structures) ? data.data_structures : [];
                })
                .catch(function() {
                    vm.globalStructuresList = [];
                })
                .then(function() {
                    vm.globalStructuresLoading = false;
                });
        },

        submitBindGlobal() {
            var vm = this;
            if (!vm.bindStructureId) {
                return;
            }
            vm.bindingGlobal = true;
            axios.post(CI.base_url + '/api/indicator_dsd/bind_global/' + vm.dataset_id, {
                data_structure_id: parseInt(vm.bindStructureId, 10)
            })
                .then(function() {
                    vm.bindingGlobal = false;
                    vm.bindGlobalDialog = false;
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', vm.isBound ? 'Data structure updated' : 'Data structure attached');
                    }
                    if (typeof vm.$store !== 'undefined') {
                        vm.$store.dispatch('loadProject', { dataset_id: vm.dataset_id });
                    }
                    return vm.loadAll();
                })
                .catch(function(err) {
                    vm.bindingGlobal = false;
                    var m = (err.response && err.response.data && err.response.data.message) || 'Attach failed';
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', m);
                    }
                });
        },

        submitRemoveStructure() {
            var vm = this;
            vm.removing = true;
            axios.post(CI.base_url + '/api/indicator_dsd/unbind/' + vm.dataset_id)
                .then(function(res) {
                    vm.removing = false;
                    vm.removeDialog = false;
                    var d = res.data || {};
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', 'Data structure removed');
                        if (Array.isArray(d.warnings) && d.warnings.length) {
                            EventBus.$emit('onFail', d.warnings.join(' '));
                        }
                    }
                    return vm.loadAll();
                })
                .catch(function(err) {
                    vm.removing = false;
                    var m = (err.response && err.response.data && err.response.data.message) || 'Remove failed';
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', m);
                    }
                });
        },

        globalStructureLabel(ds) {
            if (!ds) {
                return '';
            }
            var t = ds.title || ds.name || '';
            var id = ds.idno || ((ds.agency || '') + ':' + (ds.name || ''));
            return t + ' (' + id + ')';
        },

        formatNumber(n) {
            if (n == null) return '—';
            return Number(n).toLocaleString();
        }
    },

    template: `
<div class="container-fluid pt-5 mt-5 mb-5 pb-5 indicator-dsd-overview">

    <v-card class="page-card mb-4">
        <div class="page-card-head">
            <div>
                <h5 class="page-card-title">
                    <v-icon class="page-card-title-icon">mdi-sitemap</v-icon>
                    {{ $t('data_structure_definition') || 'Data structure definition' }}
                </h5>
                <div class="page-card-sub">
                    Attach a data structure for this project. Import and browse indicator data from <strong>Data</strong> in the sidebar.
                </div>
            </div>
            <div v-if="!loading && !error && totalColumns > 0" class="page-card-actions">
                <v-btn
                    v-if="globalStructureDetailUrl"
                    class="page-btn"
                    small
                    outlined
                    :href="globalStructureDetailUrl"
                    target="_blank"
                    rel="noopener"
                >
                    <v-icon left small>mdi-open-in-new</v-icon>View in registry
                </v-btn>
                <v-btn v-if="canEditProjectDsd" class="page-btn" small outlined @click="openBindGlobalDialog">
                    <v-icon left small>mdi-swap-horizontal</v-icon>Change structure
                </v-btn>
                <v-btn v-if="canRemoveStructure" class="page-btn page-btn-danger" small outlined @click="removeDialog = true">
                    <v-icon left small>mdi-link-off</v-icon>Remove structure
                </v-btn>
            </div>
        </div>

        <v-card-text class="page-card-body">
            <div v-if="loading" class="idsd-loading">
                <v-progress-circular indeterminate color="primary" size="20" width="2"></v-progress-circular>
                <span>Loading data structure…</span>
            </div>

            <div v-else-if="error" class="schemas-note is-error mb-0">
                <v-icon small>mdi-alert-circle-outline</v-icon>
                <div>{{ error }}</div>
            </div>

            <div v-else-if="totalColumns === 0" class="page-empty-state">
                <v-icon size="40">mdi-table-off</v-icon>
                <div class="page-empty-title">No data structure attached</div>
                <div>
                    Attach a data structure from the registry. You can import indicator data later from <strong>Data</strong> in the sidebar.
                </div>
                <v-btn v-if="canEditProjectDsd" class="page-btn page-btn-primary mt-3" color="primary" depressed small @click="openBindGlobalDialog">
                    <v-icon left small>mdi-sitemap</v-icon>Attach data structure
                </v-btn>
            </div>

            <div v-else class="idsd-summary-grid">
                <div>
                    <div class="idsd-summary-name" dir="auto">{{ globalStructureTitle }}</div>
                    <div v-if="globalStructure" class="idsd-summary-meta">
                        <span v-if="globalStructure.agency">{{ globalStructure.agency }}</span>
                        <span v-if="globalStructure.name"> · <span class="schemas-mono">{{ globalStructure.name }}</span></span>
                        <span v-if="globalStructure.version"> · v{{ globalStructure.version }}</span>
                    </div>
                    <div class="idsd-summary-stats">
                        <span class="idsd-summary-count">
                            <strong>{{ totalColumns }}</strong>
                            {{ totalColumns === 1 ? 'component' : 'components' }}
                        </span>
                        <span v-if="overallValid === true && !hasValidationIssues" class="templates-badge is-default">
                            <v-icon x-small>mdi-check-circle-outline</v-icon>Valid
                        </span>
                        <span v-else-if="overallValid === false" class="templates-badge is-error">
                            <v-icon x-small>mdi-alert-circle-outline</v-icon>
                            {{ (report && report.errors ? report.errors.length : structureErrors.length) }}
                            {{ (report && report.errors && report.errors.length === 1) ? 'error' : 'errors' }}
                        </span>
                        <span v-if="hasPublishedData && binding.published_row_count != null" class="templates-badge">
                            {{ formatNumber(binding.published_row_count) }} {{ $t('rows') || 'rows' }}
                        </span>
                    </div>
                </div>
            </div>
        </v-card-text>
    </v-card>

    <template v-if="!loading && !error && totalColumns > 0">

        <details v-if="structureErrors.length > 0" class="idsd-issue-box is-error">
            <summary class="idsd-issue-summary">
                <v-icon small color="error">mdi-alert-circle-outline</v-icon>
                <span>{{ structureErrors.length }} structure {{ structureErrors.length === 1 ? 'issue' : 'issues' }}</span>
                <v-icon small class="idsd-issue-chevron">mdi-chevron-down</v-icon>
            </summary>
            <ul class="idsd-issue-list">
                <li v-for="(e, i) in structureErrors" :key="i">{{ e }}</li>
            </ul>
        </details>

        <details v-if="structureWarnings.length > 0" class="idsd-issue-box is-warning">
            <summary class="idsd-issue-summary">
                <v-icon small color="warning">mdi-alert-outline</v-icon>
                <span>{{ structureWarnings.length }} {{ structureWarnings.length === 1 ? 'warning' : 'warnings' }}</span>
                <v-icon small class="idsd-issue-chevron">mdi-chevron-down</v-icon>
            </summary>
            <ul class="idsd-issue-list">
                <li v-for="(w, i) in structureWarnings" :key="'w' + i">{{ w }}</li>
            </ul>
        </details>

        <v-card v-if="hasPublishedData && dataValidation" class="page-card mb-4">
            <div class="page-card-head">
                <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                    <h5 class="page-card-title">
                        <v-icon class="page-card-title-icon">mdi-database-check-outline</v-icon>
                        {{ $t('dsd_validation_section_data') || 'Data validation' }}
                    </h5>
                    <span v-if="dataValidation.skipped" class="templates-badge">
                        <v-icon x-small>mdi-minus-circle-outline</v-icon>
                        {{ $t('skipped') || 'Skipped' }}
                    </span>
                    <span v-else class="templates-badge" :class="dataValidation.valid ? 'is-default' : 'is-error'">
                        <v-icon x-small>{{ dataValidation.valid ? 'mdi-check-circle-outline' : 'mdi-close-circle-outline' }}</v-icon>
                        {{ dataValidation.valid ? ($t('validation_passed') || 'Passed') : ($t('validation_failed') || 'Failed') }}
                    </span>
                </div>
                <div class="page-card-actions">
                    <v-btn class="page-btn" small outlined :loading="isValidating" @click="refreshValidation">
                        <v-icon left small>mdi-refresh</v-icon>{{ $t('validate') || 'Re-run' }}
                    </v-btn>
                </div>
            </div>
            <v-card-text class="page-card-body">
                <div v-if="dataValidation.skipped" class="idsd-summary-meta mt-0">
                    {{ dataValidation.reason }}
                </div>
                <template v-else>
                    <div v-if="dataValidation.source || dataValidation.row_count != null" class="idsd-summary-meta mt-0 mb-3">
                        <span v-if="dataValidation.source">{{ $t('source') || 'Source' }}: <strong class="schemas-mono">{{ dataValidation.source }}</strong></span>
                        <span v-if="dataValidation.row_count != null">
                            <span v-if="dataValidation.source"> · </span>{{ formatNumber(dataValidation.row_count) }} {{ $t('rows') || 'rows' }}
                        </span>
                    </div>

                    <div v-if="dataValidation.observation_key" class="idsd-obs-key">
                        <div v-if="dataValidation.observation_key.skipped" class="idsd-obs-key-label">
                            {{ dataValidation.observation_key.reason }}
                        </div>
                        <template v-else>
                            <div v-if="dataValidation.observation_key.key_columns && dataValidation.observation_key.key_columns.length" class="idsd-obs-key-row">
                                <span class="idsd-obs-key-label">{{ $t('key') || 'Key' }}: </span>
                                <span class="text-wrap">{{ formatObservationKeyColumns(dataValidation.observation_key.key_columns) }}</span>
                            </div>
                            <div v-if="dataValidation.observation_key.value_column" class="idsd-obs-key-row">
                                <span class="idsd-obs-key-label">{{ $t('value') || 'Value' }}: </span>
                                <span class="schemas-mono">{{ dataValidation.observation_key.value_column.dsd_name }}</span>
                                <span class="idsd-obs-key-label"> — {{ dataValidation.observation_key.value_column.physical_name }}</span>
                            </div>
                            <div class="idsd-obs-key-row">
                                <span v-if="dataValidation.observation_key.rows_with_observation_value != null">
                                    {{ $t('dsd_validation_rows_with_value') || 'Rows with value' }}: <strong>{{ dataValidation.observation_key.rows_with_observation_value }}</strong>
                                </span>
                                <span v-if="dataValidation.observation_key.unique_observation_count != null" class="ml-2">
                                    · {{ $t('dsd_validation_unique_observations') || 'Unique keys' }}: <strong>{{ dataValidation.observation_key.unique_observation_count }}</strong>
                                </span>
                                <span v-if="dataValidation.observation_key.table_rows_read != null" class="ml-2 idsd-obs-key-label">
                                    · {{ $t('dsd_validation_rows_scanned') || 'Counted' }}: {{ dataValidation.observation_key.table_rows_read }}
                                </span>
                            </div>
                            <div v-if="dataValidation.observation_key.scan_truncated" class="caption warning--text mt-2">
                                {{ $t('dsd_validation_observation_key_truncated') || 'Counts may be incomplete (scan truncated).' }}
                            </div>
                        </template>
                    </div>

                    <template v-if="dataValidation.errors && dataValidation.errors.length">
                        <div class="idsd-val-group-title">{{ $t('data_errors') || 'Data errors' }}</div>
                        <div v-for="(err, idx) in dataValidation.errors" :key="'vde-' + idx" class="idsd-val-item is-error">
                            <v-icon color="error" small class="flex-shrink-0" style="margin-top:2px;">mdi-close-circle-outline</v-icon>
                            <span class="text-wrap" style="min-width: 0;">{{ err }}</span>
                        </div>
                    </template>
                    <template v-if="dataValidation.warnings && dataValidation.warnings.length">
                        <div class="idsd-val-group-title">{{ $t('data_warnings') || 'Data warnings' }}</div>
                        <div v-for="(warning, idx) in dataValidation.warnings" :key="'vdw-' + idx" class="idsd-val-item is-warning">
                            <v-icon color="warning" small class="flex-shrink-0" style="margin-top:2px;">mdi-alert-outline</v-icon>
                            <span class="text-wrap" style="min-width: 0;">{{ warning }}</span>
                        </div>
                    </template>
                </template>
            </v-card-text>
        </v-card>

        <v-card class="page-card">
            <div class="page-card-head">
                <div class="d-flex align-center" style="gap: 8px;">
                    <h5 class="page-card-title">{{ $t('dsd_components') || 'Components' }}</h5>
                    <span class="page-group-count">{{ components.length }}</span>
                    <v-progress-circular v-if="componentsLoading" indeterminate size="14" width="2" color="primary"></v-progress-circular>
                </div>
            </div>
            <div v-if="componentsLoading && !components.length" class="page-card-body">
                <div class="idsd-loading py-2">
                    <span>Loading components…</span>
                </div>
            </div>
            <div v-else-if="components.length" class="projects-table-wrap">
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
                        <tr v-for="(comp, ci) in components" :key="comp.id || comp.name || ci">
                            <td class="schemas-mono codelists-muted">{{ comp.sort_order != null ? comp.sort_order : '—' }}</td>
                            <td class="schemas-mono codelists-code-cell">{{ comp.name || '—' }}</td>
                            <td dir="auto">{{ comp.label || '—' }}</td>
                            <td>
                                <span v-if="comp.column_type" class="codelists-lang-tag">{{ comp.column_type }}</span>
                                <span v-else class="codelists-muted">—</span>
                            </td>
                            <td class="schemas-mono codelists-muted">{{ comp.data_type || '—' }}</td>
                            <td>
                                <span v-if="comp.codelist_ref" class="schemas-mono">{{ comp.codelist_ref }}</span>
                                <span v-else class="codelists-muted">—</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="page-card-body">
                <div class="idsd-summary-meta mt-0">No components found.</div>
            </div>
        </v-card>

    </template>

    <v-dialog v-model="bindGlobalDialog" max-width="560" persistent content-class="page-dialog">
        <v-card class="page-card">
            <div class="page-dialog-head">
                <h3 class="page-dialog-title">{{ isBound ? 'Change data structure' : 'Attach data structure' }}</h3>
                <v-btn icon small class="page-dialog-close" :disabled="bindingGlobal" @click="bindGlobalDialog = false">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>
            <div class="page-dialog-body">
                <p class="page-dialog-help">
                    Link this project to a data structure from the registry.
                </p>
                <label class="page-dialog-label">Data structure</label>
                <v-select
                    v-model="bindStructureId"
                    :items="globalStructuresList"
                    :item-text="globalStructureLabel"
                    item-value="id"
                    placeholder="Select a data structure"
                    outlined
                    dense
                    hide-details
                    class="page-field"
                    :loading="globalStructuresLoading"
                    clearable
                ></v-select>
            </div>
            <div class="page-dialog-actions">
                <v-btn class="page-btn" outlined small :disabled="bindingGlobal" @click="bindGlobalDialog = false">Cancel</v-btn>
                <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="bindingGlobal" :disabled="!bindStructureId" @click="submitBindGlobal">
                    {{ isBound ? 'Replace' : 'Attach' }}
                </v-btn>
            </div>
        </v-card>
    </v-dialog>

    <v-dialog v-model="removeDialog" max-width="460" persistent content-class="page-dialog">
        <v-card class="page-card">
            <div class="page-dialog-head">
                <h3 class="page-dialog-title">Remove data structure</h3>
                <v-btn icon small class="page-dialog-close" :disabled="removing" @click="removeDialog = false">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>
            <div class="page-dialog-body">
                <p class="mb-0">{{ removeConfirmMessage }}</p>
            </div>
            <div class="page-dialog-actions">
                <v-btn class="page-btn" outlined small :disabled="removing" @click="removeDialog = false">Cancel</v-btn>
                <v-btn class="page-btn fm-btn-danger" depressed small :loading="removing" @click="submitRemoveStructure">Remove</v-btn>
            </div>
        </v-card>
    </v-dialog>

</div>
    `
});
