Vue.component('import-report', {
    data: function () {
        return {
            loading: false,
            error: null,
            report: null,
            poll_timer: null,
            retrying_file_id: null
        };
    },
    mounted: function () {
        this.loadReport();
        this.startPolling();
    },
    beforeDestroy: function () {
        this.stopPolling();
    },
    computed: {
        ProjectID: function () {
            return this.$store.state.project_id;
        },
        ProjectType: function () {
            return this.$store.state.project_type;
        },
        hasReport: function () {
            return !!this.report;
        },
        overallStatus: function () {
            return this.report && this.report.overall_status ? this.report.overall_status : '';
        },
        overallBadgeClass: function () {
            var status = this.overallStatus;
            if (status === 'complete') {
                return 'is-default';
            }
            if (status === 'csv_in_progress') {
                return 'is-info';
            }
            if (status === 'csv_failed') {
                return 'is-error';
            }
            if (status === 'complete_with_warnings') {
                return 'is-draft';
            }
            return '';
        },
        microdata: function () {
            return this.report && this.report.extras && this.report.extras.microdata
                ? this.report.extras.microdata
                : null;
        },
        geospatial: function () {
            return this.report && this.report.extras && this.report.extras.geospatial
                ? this.report.extras.geospatial
                : null;
        },
        indicator: function () {
            return this.report && this.report.extras && this.report.extras.indicator
                ? this.report.extras.indicator
                : null;
        },
        hasPendingCsv: function () {
            if (!this.microdata || !this.microdata.files) {
                return false;
            }
            return this.microdata.files.some(function (file) {
                return ['queued', 'generating', 'processing', 'pending'].indexOf(file.csv_status) !== -1;
            });
        },
        dataFileHeaders: function () {
            return [
                { text: this.$t('file_name') || 'File name', value: 'file_name' },
                { text: this.$t('source_file') || 'Source', value: 'physical' },
                { text: this.$t('working_csv') || 'Working CSV', value: 'csv_status' },
                { text: this.$t('actions') || '', value: 'actions', sortable: false, width: '120px' }
            ];
        }
    },
    methods: {
        loadReport: async function () {
            var vm = this;
            vm.loading = true;
            vm.error = null;
            try {
                var response = await axios.get(CI.base_url + '/api/importproject/report/' + this.ProjectID);
                vm.report = response.data && response.data.report ? response.data.report : null;
            } catch (e) {
                vm.error = (e.response && e.response.data && (e.response.data.errors || e.response.data.message))
                    ? (e.response.data.errors || e.response.data.message)
                    : (e.message || String(e));
            } finally {
                vm.loading = false;
            }
        },
        startPolling: function () {
            var vm = this;
            this.stopPolling();
            this.poll_timer = setInterval(function () {
                if (vm.hasPendingCsv) {
                    vm.loadReport();
                }
            }, 4000);
        },
        stopPolling: function () {
            if (this.poll_timer) {
                clearInterval(this.poll_timer);
                this.poll_timer = null;
            }
        },
        retryCsv: async function (file) {
            if (!file || !file.file_id) {
                return;
            }
            var vm = this;
            vm.retrying_file_id = file.file_id;
            try {
                var form = new FormData();
                form.append('file_id', file.file_id);
                var response = await axios.post(CI.base_url + '/api/importproject/retry_csv/' + this.ProjectID, form);
                if (response.data && response.data.report) {
                    vm.report = response.data.report;
                } else {
                    await vm.loadReport();
                }
            } catch (e) {
                vm.error = (e.response && e.response.data && (e.response.data.errors || e.response.data.message))
                    ? (e.response.data.errors || e.response.data.message)
                    : (e.message || String(e));
            } finally {
                vm.retrying_file_id = null;
            }
        },
        momentDate: function (value) {
            if (!value) {
                return '';
            }
            return moment(value).format('YYYY-MM-DD HH:mm:ss');
        },
        statusLabel: function (status) {
            var map = {
                complete: this.$t('import_report_complete') || 'Complete',
                complete_with_warnings: this.$t('import_report_complete_with_warnings') || 'Complete with warnings',
                csv_in_progress: this.$t('import_report_csv_in_progress') || 'Generating working CSV',
                csv_failed: this.$t('import_report_csv_failed') || 'CSV generation failed'
            };
            return map[status] || status;
        },
        csvStatusLabel: function (status) {
            var map = {
                present: this.$t('import_report_csv_present') || 'Present',
                queued: this.$t('import_report_csv_queued') || 'Queued',
                generating: this.$t('import_report_csv_generating') || 'Generating',
                processing: this.$t('import_report_csv_generating') || 'Generating',
                pending: this.$t('import_report_csv_queued') || 'Queued',
                failed: this.$t('import_report_csv_failed') || 'Failed',
                queue_failed: this.$t('import_report_csv_queue_failed') || 'Could not queue',
                unmatched: this.$t('import_report_unmatched') || 'Not found',
                missing: this.$t('import_report_csv_missing') || 'Missing',
                skipped: this.$t('skipped') || 'Skipped'
            };
            return map[status] || status;
        },
        csvStatusBadgeClass: function (status) {
            if (status === 'present') {
                return 'is-default';
            }
            if (status === 'failed' || status === 'queue_failed' || status === 'unmatched') {
                return 'is-error';
            }
            if (status === 'queued' || status === 'generating' || status === 'processing' || status === 'pending') {
                return 'is-info';
            }
            return '';
        },
        canRetryCsv: function (file) {
            return file && ['failed', 'queue_failed', 'missing'].indexOf(file.csv_status) !== -1
                && file.physical && file.source_ext && file.source_ext !== 'csv';
        }
    },
    template: `
        <div class="import-report-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-alert v-if="error" type="error" dense text class="mb-4">{{ error }}</v-alert>

            <v-card class="page-card mb-4">
                <div class="page-card-head">
                    <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                        <h1 class="page-card-title">{{ $t('import_report') || 'Import report' }}</h1>
                        <span v-if="hasReport && overallStatus" class="templates-badge" :class="overallBadgeClass">
                            {{ statusLabel(overallStatus) }}
                        </span>
                    </div>
                    <span v-if="hasReport && report.imported_at" class="data-explorer-range">
                        {{ momentDate(report.imported_at) }}
                    </span>
                </div>

                <div v-if="loading && !report" class="pa-5">
                    <div class="idsd-loading">
                        <v-progress-circular indeterminate size="20" width="2" color="primary"></v-progress-circular>
                        <span>Loading...</span>
                    </div>
                </div>

                <div v-else-if="!hasReport" class="pa-5">
                    <div class="page-empty-state">
                        {{ $t('import_report_empty') || 'No package import has been recorded for this project.' }}
                    </div>
                </div>

                <div v-else class="pa-5">
                    <div class="ir-meta-grid">
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('type') || 'Type' }}</div>
                            <div class="ir-meta-value">{{ report.package && report.package.type ? report.package.type : ProjectType }}</div>
                        </div>
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('idno') || 'IDNO' }}</div>
                            <div class="ir-meta-value">
                                <code v-if="report.package && report.package.idno" class="schemas-code">{{ report.package.idno }}</code>
                                <span v-else class="text--secondary">—</span>
                            </div>
                        </div>
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('import_report_source') || 'Source' }}</div>
                            <div class="ir-meta-value">{{ report.source || '—' }}</div>
                        </div>
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('import_report_metadata_file') || 'Metadata file' }}</div>
                            <div class="ir-meta-value">
                                <code v-if="report.metadata && (report.metadata.file_path || report.metadata.file_used)" class="schemas-code">{{ report.metadata.file_path || report.metadata.file_used }}</code>
                                <span v-else class="text--secondary">—</span>
                            </div>
                        </div>
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('external-resources') || 'Resources' }}</div>
                            <div class="ir-meta-value">{{ report.resources && report.resources.imported != null ? report.resources.imported : 0 }}</div>
                        </div>
                        <div class="ir-meta-item">
                            <div class="ir-meta-label">{{ $t('thumbnail') || 'Thumbnail' }}</div>
                            <div class="ir-meta-value">{{ report.thumbnail ? report.thumbnail : '—' }}</div>
                        </div>
                    </div>
                </div>
            </v-card>

            <template v-if="hasReport">
                <v-card v-if="microdata" class="page-card mb-4">
                    <div class="page-card-head">
                        <h2 class="page-card-title">{{ $t('data-files') || 'Data files' }}</h2>
                    </div>
                    <div class="pa-5">
                        <div class="ir-stats mb-4">
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_data_files_imported') || 'Data files imported' }}</div>
                                <div class="ir-stat-value">{{ microdata.data_files_imported || 0 }}</div>
                            </div>
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_variables_imported') || 'Variables imported' }}</div>
                                <div class="ir-stat-value">{{ microdata.variables_imported || 0 }}</div>
                            </div>
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_variables_skipped') || 'Variables skipped' }}</div>
                                <div class="ir-stat-value">{{ microdata.variables_skipped || 0 }}</div>
                            </div>
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_unmatched') || 'Unmatched' }}</div>
                                <div class="ir-stat-value">{{ microdata.unmatched || 0 }}</div>
                            </div>
                        </div>

                        <v-alert v-if="microdata.fastapi_online === false" type="error" dense text class="mb-3">
                            {{ $t('import_report_fastapi_offline') || 'FastAPI is not running. Working CSV was not generated.' }}
                        </v-alert>
                        <v-alert v-else-if="microdata.errors && microdata.errors.length" type="warning" dense text class="mb-3">
                            <div v-for="(err, idx) in microdata.errors" :key="'md-err-' + idx">{{ err }}</div>
                        </v-alert>
                        <v-alert v-if="hasPendingCsv" type="info" dense text class="mb-3">
                            {{ $t('import_report_csv_in_progress') || 'Generating working CSV' }}
                        </v-alert>

                        <v-data-table
                            :headers="dataFileHeaders"
                            :items="microdata.files || []"
                            :items-per-page="25"
                            hide-default-footer
                            dense
                            class="idsd-data-table elevation-0"
                        >
                            <template v-slot:item.physical="{ item }">
                                <code v-if="item.physical" class="schemas-code">{{ item.physical }}</code>
                                <span v-else class="text--secondary">—</span>
                            </template>
                            <template v-slot:item.csv_status="{ item }">
                                <span class="templates-badge" :class="csvStatusBadgeClass(item.csv_status)">
                                    {{ csvStatusLabel(item.csv_status) }}
                                </span>
                                <div v-if="item.csv_job && item.csv_job.error_message" class="admin-meta-json-error">
                                    {{ item.csv_job.error_message }}
                                </div>
                            </template>
                            <template v-slot:item.actions="{ item }">
                                <v-btn
                                    v-if="canRetryCsv(item)"
                                    outlined
                                    small
                                    class="page-btn"
                                    :loading="retrying_file_id === item.file_id"
                                    @click="retryCsv(item)"
                                >{{ $t('retry') || 'Retry' }}</v-btn>
                            </template>
                        </v-data-table>

                        <div v-if="microdata.variables_skipped_detail && microdata.variables_skipped_detail.length" class="mt-4">
                            <div class="pissues-field-label">{{ $t('import_report_skipped_variables') || 'Skipped variables' }}</div>
                            <ul class="ir-list">
                                <li v-for="(detail, idx) in microdata.variables_skipped_detail" :key="'var-skip-' + idx">{{ detail }}</li>
                            </ul>
                        </div>
                        <div v-if="microdata.unmatched_on_disk && microdata.unmatched_on_disk.length" class="mt-4">
                            <div class="pissues-field-label">{{ $t('import_report_unmatched_on_disk') || 'Files in data/ not linked to a data file' }}</div>
                            <ul class="ir-list">
                                <li v-for="(name, idx) in microdata.unmatched_on_disk" :key="'disk-' + idx">{{ name }}</li>
                            </ul>
                        </div>
                    </div>
                </v-card>

                <v-card v-if="geospatial && (geospatial.features_imported != null || geospatial.characteristics_imported != null)" class="page-card mb-4">
                    <div class="page-card-head">
                        <h2 class="page-card-title">{{ $t('feature_catalogue') || 'Feature catalogue' }}</h2>
                    </div>
                    <div class="pa-5">
                        <div class="ir-stats">
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_features_imported') || 'Features imported' }}</div>
                                <div class="ir-stat-value">{{ geospatial.features_imported || 0 }}</div>
                            </div>
                            <div class="ir-stat">
                                <div class="ir-meta-label">{{ $t('import_report_characteristics_imported') || 'Characteristics imported' }}</div>
                                <div class="ir-stat-value">{{ geospatial.characteristics_imported || 0 }}</div>
                            </div>
                        </div>
                    </div>
                </v-card>

                <v-card v-if="indicator" class="page-card mb-4">
                    <div class="page-card-head">
                        <h2 class="page-card-title">{{ $t('indicator_data') || 'Indicator data' }}</h2>
                    </div>
                    <div class="pa-5">
                        <div class="ir-kv-list">
                            <div>
                                <span class="ir-meta-label mr-2">{{ $t('import_report_indicator_file') || 'Data file' }}</span>
                                <code v-if="indicator.data_file_present && indicator.data_file" class="schemas-code">{{ indicator.data_file }}</code>
                                <span v-else>{{ indicator.data_file_present ? 'yes' : ($t('none') || 'None') }}</span>
                            </div>
                            <div v-if="indicator.dsd_binding && indicator.dsd_binding.status === 'bound'">
                                <span class="templates-badge is-default">Data structure: linked</span>
                            </div>
                            <div v-if="indicator.dsd_binding && indicator.dsd_binding.status === 'failed'">
                                <span class="templates-badge is-error">Data structure not linked</span>
                                <span class="admin-meta-json-error ml-2">{{ indicator.dsd_binding.message }}</span>
                            </div>
                            <template v-if="indicator.notes">
                                <div v-if="indicator.notes.status === 'success'">
                                    Notes imported: <strong>{{ indicator.notes.summary ? (indicator.notes.summary.added + indicator.notes.summary.updated + indicator.notes.summary.unchanged) : 0 }}</strong>
                                </div>
                                <div v-else>
                                    <div class="admin-meta-json-error font-weight-medium">Notes not imported:</div>
                                    <ul class="ir-list admin-meta-json-error">
                                        <li v-for="(e, i) in indicator.notes.errors" :key="'ne' + i">{{ e }}</li>
                                    </ul>
                                </div>
                                <ul v-if="indicator.notes.warnings && indicator.notes.warnings.length" class="ir-list text--secondary">
                                    <li v-for="(w, i) in indicator.notes.warnings" :key="'nw' + i">{{ w }}</li>
                                </ul>
                            </template>
                            <div v-if="indicator.note" class="text--secondary">{{ indicator.note }}</div>
                        </div>
                    </div>
                </v-card>
            </template>
        </div>
    `
});
