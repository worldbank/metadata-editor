/**
 * Batch export dialog: export multiple data files to one or more formats
 */
Vue.component('dialog-batch-export', {
    props: {
        value: { type: Boolean, default: false },
        selectedFiles: { type: Array, default: () => [] }  // [{ file_id, file_name }]
    },
    data() {
        return {
            selected_formats: [],
            available_formats: [
                { value: 'csv', label: 'CSV' },
                { value: 'dta', label: 'Stata (DTA)' },
                { value: 'sav', label: 'SPSS (SAV)' },
                { value: 'json', label: 'JSON' },
                { value: 'xpt', label: 'SAS' }
            ],
            /** Stata .dta format version (8-15). Used when any selected format is dta. */
            selected_stata_version: 14,
            stata_version_options: [8, 9, 10, 11, 12, 13, 14, 15].map(v => ({ value: v, label: 'Stata ' + v })),
            state: 'config',  // 'config' | 'running' | 'done'
            progress: {
                current: 0,
                total: 0,
                message: ''
            },
            results: [],  // { file_id, file_name, format, job_id, status: 'pending'|'done'|'failed', download_url?, error? }
            pollIntervalMs: 5000,
            pollTimer: null,
            zip_download_url: null,
            zip_creating: false,
            zip_error: null,
            zip_option: true,   // user option: zip all exported files into a single ZIP
            remove_after_zip: true,   // when zip_option is on: remove individual tmp files after successful zip
            individual_files_removed: false   // set true after we delete tmp files (links would 404)
        };
    },
    computed: {
        dialog: {
            get() { return this.value; },
            set(val) { this.$emit('input', val); }
        },
        projectId() {
            return this.$store.state.project_id;
        },
        taskCount() {
            if (this.selectedFiles.length === 0 || this.selected_formats.length === 0) return 0;
            return this.selectedFiles.length * this.selected_formats.length;
        },
        doneCount() {
            return this.results.filter(r => r.status === 'done' || r.status === 'failed').length;
        },
        successCount() {
            return this.results.filter(r => r.status === 'done').length;
        },
        failedCount() {
            return this.results.filter(r => r.status === 'failed').length;
        }
    },
    watch: {
        value(val) {
            if (!val) {
                this.resetState();
                if (this.pollTimer) {
                    clearTimeout(this.pollTimer);
                    this.pollTimer = null;
                }
            }
        }
    },
    methods: {
        resetState() {
            this.state = 'config';
            this.selected_formats = [];
            this.selected_stata_version = 14;
            this.progress = { current: 0, total: 0, message: '' };
            this.results = [];
            this.zip_download_url = null;
            this.zip_creating = false;
            this.zip_error = null;
            this.zip_option = true;
            this.remove_after_zip = true;
            this.individual_files_removed = false;
        },
        /** Filename without extension (matches backend filename_part). */
        filenamePart(name) {
            if (!name) return '';
            const i = name.lastIndexOf('.');
            return i >= 0 ? name.substring(0, i) : name;
        },
        async createZip() {
            const successful = this.results.filter(r => r.status === 'done');
            if (successful.length === 0) return;
            const filenames = [];
            for (const r of successful) {
                if (r.output_filename) {
                    filenames.push(r.output_filename);
                } else {
                    const file = this.selectedFiles.find(f => f.file_id === r.file_id);
                    const physical = (file && file.file_physical_name) ? file.file_physical_name : '';
                    const base = this.filenamePart(physical);
                    if (base) filenames.push(base + '.' + r.format);
                }
            }
            if (filenames.length === 0) return;
            const payload = { filenames: filenames, remove_files: this.remove_after_zip };
            if (this.selected_formats.indexOf('dta') !== -1 && this.selected_stata_version != null) {
                payload.stata_version = this.selected_stata_version;
            }
            this.zip_creating = true;
            this.zip_error = null;
            try {
                const resp = await this.$store.dispatch('createBatchExportZip', payload);
                const zip_filename = resp.data && resp.data.zip_filename ? resp.data.zip_filename : null;
                if (zip_filename) {
                    this.zip_download_url = CI.base_url + '/api/datafiles/export_file/' + this.projectId + '?filename=' + encodeURIComponent(zip_filename);
                    this.individual_files_removed = this.remove_after_zip;
                } else {
                    this.zip_error = this.$t('batch_export_zip_failed') || 'Could not create zip';
                }
            } catch (e) {
                this.zip_error = (e.response && e.response.data && e.response.data.message) ? e.response.data.message : (e.message || 'Could not create zip');
            }
            this.zip_creating = false;
        },
        closeDialog() {
            this.dialog = false;
        },
        buildDownloadUrl(file_id, format, outputFilename) {
            let url = CI.base_url + '/api/datafiles/download_tmp_file/' + this.projectId + '/' + file_id + '/' + format;
            if (outputFilename) {
                url += '?filename=' + encodeURIComponent(outputFilename);
            }
            return url;
        },
        async startExport() {
            if (this.selectedFiles.length === 0 || this.selected_formats.length === 0) return;

            const tasks = [];
            this.selectedFiles.forEach(f => {
                this.selected_formats.forEach(format => {
                    tasks.push({ file_id: f.file_id, file_name: f.file_name, format: format });
                });
            });

            this.results = tasks.map(t => ({
                file_id: t.file_id,
                file_name: t.file_name,
                format: t.format,
                job_id: null,
                output_filename: null,
                status: 'pending',
                download_url: null,
                error: null,
                warnings: []
            }));

            this.state = 'running';
            this.progress = { current: 0, total: tasks.length, message: this.$t('batch_export_queuing') || 'Queuing exports...' };

            try {
                for (let i = 0; i < tasks.length; i++) {
                    const t = tasks[i];
                    this.progress.current = i;
                    this.progress.message = (this.$t('batch_export_queuing') || 'Queuing...') + ' ' + (i + 1) + ' / ' + tasks.length;
                    const payload = { file_id: t.file_id, format: t.format };
                    if (t.format === 'dta' && this.selected_stata_version != null) {
                        payload.export_options = { version: this.selected_stata_version };
                    }
                    let resp;
                    try {
                        resp = await this.$store.dispatch('exportDatafileQueue', payload);
                    } catch (e) {
                        // One file that cannot be exported does not stop the others
                        this.results[i].status = 'failed';
                        this.results[i].error = e.response && e.response.data && e.response.data.message ? e.response.data.message : (e.message || 'Export failed');
                        continue;
                    }
                    const job_id = resp.data && resp.data.job_id ? resp.data.job_id : null;
                    if (job_id) {
                        this.results[i].job_id = job_id;
                        if (resp.data && resp.data.output_filename) {
                            this.results[i].output_filename = resp.data.output_filename;
                        }
                    } else {
                        this.results[i].status = 'failed';
                        this.results[i].error = resp.data && resp.data.message ? resp.data.message : 'No job_id returned';
                    }
                }
                this.progress.current = tasks.length;
                this.progress.message = (this.$t('batch_export_processing') || 'Processing...') + ' ' + this.$t('job_status') + '...';
                this.pollUntilDone();
            } catch (e) {
                const msg = e.response && e.response.data && e.response.data.message ? e.response.data.message : (e.message || 'Export failed');
                this.results.forEach(r => {
                    if (r.status === 'pending') {
                        r.status = 'failed';
                        r.error = msg;
                    }
                });
                this.state = 'done';
            }
        },
        pollUntilDone() {
            const pending = this.results.filter(r => r.status === 'pending' && r.job_id);
            if (pending.length === 0) {
                this.state = 'done';
                this.pollTimer = null;
                if (this.successCount > 0 && this.zip_option) {
                    this.createZip();
                }
                return;
            }

            this.pollTimer = setTimeout(async () => {
                this.progress.message = (this.$t('batch_export_processing') || 'Processing...') + ' ' + this.doneCount + ' / ' + this.results.length + ' ' + this.$t('job_status');
                for (const r of pending) {
                    try {
                        const resp = await this.$store.dispatch('getJobStatus', { job_id: r.job_id });
                        const status = resp.data && resp.data.job_status ? resp.data.job_status : null;
                        if (status === 'done') {
                            r.status = 'done';
                            r.download_url = this.buildDownloadUrl(r.file_id, r.format, r.output_filename);
                            r.warnings = Array.isArray(resp.data.warnings) ? resp.data.warnings : [];
                        } else if (status === 'failed' || status === 'error') {
                            r.status = 'failed';
                            r.error = (resp.data && resp.data.message) ? resp.data.message : (status || 'Job failed');
                        }
                    } catch (e) {
                        r.status = 'failed';
                        r.error = e.response && e.response.data && e.response.data.message ? e.response.data.message : (e.message || 'Request failed');
                    }
                }
                this.pollUntilDone();
            }, this.pollIntervalMs);
        },
        closeAndClear() {
            if (this.pollTimer) {
                clearTimeout(this.pollTimer);
                this.pollTimer = null;
            }
            this.resetState();
            this.closeDialog();
        }
    },
    template: `
        <div class="vue-dialog-batch-export-component">
            <v-dialog v-model="dialog" max-width="580" persistent scrollable content-class="page-dialog" @input="function(v){ if(!v) resetState(); }">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ $t('batch_export') || 'Batch export' }}</h2>
                        <v-btn v-if="state !== 'running'" icon small class="page-dialog-close" @click="state === 'done' ? closeAndClear() : closeDialog()">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <!-- Config: select formats -->
                        <template v-if="state === 'config'">
                            <div class="pissues-field-group">
                                <label class="pissues-field-label">{{ $t('batch_export_selected_files') || 'Selected files' }} ({{ selectedFiles.length }})</label>
                                <div class="geo-import-meta" style="max-height: 120px; overflow-y: auto;">
                                    <ul class="text-caption pl-4 mb-0">
                                        <li v-for="f in selectedFiles" :key="f.file_id">{{ f.file_name || f.file_id }}</li>
                                    </ul>
                                </div>
                            </div>
                            <div class="pissues-field-group">
                                <label class="pissues-field-label">{{ $t('batch_export_select_formats') || 'Select export format(s)' }}</label>
                                <v-simple-table dense class="idsd-data-table batch-export-formats-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 72px;">{{ $t('batch_export_export') || 'Export' }}</th>
                                            <th>{{ $t('batch_export_format') || 'Format' }}</th>
                                            <th>{{ $t('batch_export_options') || 'Options' }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="fmt in available_formats" :key="fmt.value">
                                            <td>
                                                <v-checkbox
                                                    v-model="selected_formats"
                                                    :value="fmt.value"
                                                    color="primary"
                                                    hide-details
                                                    dense
                                                    class="mt-0 pt-0 shrink"
                                                ></v-checkbox>
                                            </td>
                                            <td class="font-weight-medium">{{ fmt.label }}</td>
                                            <td>
                                                <select
                                                    v-if="fmt.value === 'dta'"
                                                    v-model.number="selected_stata_version"
                                                    class="er-gen-select"
                                                    style="max-width: 120px;"
                                                >
                                                    <option v-for="opt in stata_version_options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                                                </select>
                                                <span v-else class="text-caption text--secondary">—</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </v-simple-table>
                            </div>
                            <div class="mt-2">
                                <v-checkbox
                                    v-model="zip_option"
                                    :label="$t('batch_export_zip_option') || 'Zip all exported files into a single ZIP'"
                                    color="primary"
                                    hide-details
                                    dense
                                    class="er-gen-check mt-0"
                                ></v-checkbox>
                                <v-checkbox
                                    v-if="zip_option"
                                    v-model="remove_after_zip"
                                    :label="$t('batch_export_remove_after_zip') || 'Remove individual exports after zipping'"
                                    color="primary"
                                    hide-details
                                    dense
                                    class="er-gen-check mt-1 ml-6"
                                ></v-checkbox>
                            </div>
                            <div v-if="taskCount > 0" class="page-card-sub mt-3">
                                {{ $t('batch_export_task_count') || 'Total exports' }}: <strong>{{ taskCount }}</strong>
                            </div>
                        </template>

                        <!-- Running: progress -->
                        <template v-if="state === 'running'">
                            <div class="geo-import-meta">
                                <div class="text-body-2 mb-2">{{ progress.message }}</div>
                                <v-progress-linear
                                    :value="results.length > 0 ? (doneCount / results.length) * 100 : 0"
                                    color="primary"
                                    height="8"
                                    rounded
                                ></v-progress-linear>
                                <div class="text-caption text--secondary mt-1">{{ doneCount }} / {{ results.length }} {{ $t('job_status') }}</div>
                            </div>
                        </template>

                        <!-- Done: results with zip + download links -->
                        <template v-if="state === 'done'">
                            <div class="d-flex align-center flex-wrap mb-3" style="gap: 8px;">
                                <span v-if="successCount > 0" class="templates-badge is-default">{{ successCount }} {{ $t('file_generated_success') }}</span>
                                <span v-if="failedCount > 0" class="templates-badge is-error">{{ failedCount }} {{ $t('failed') }}</span>
                            </div>
                            <div v-if="successCount > 0 && zip_option" class="mb-3">
                                <div v-if="zip_creating" class="idsd-loading">
                                    <v-progress-circular indeterminate size="18" width="2" color="primary"></v-progress-circular>
                                    <span>{{ $t('batch_export_creating_zip') || 'Creating ZIP...' }}</span>
                                </div>
                                <v-btn v-else-if="zip_download_url" color="primary" small depressed class="page-btn page-btn-primary" :href="zip_download_url" target="_blank" download>
                                    <v-icon left small>mdi-folder-zip-outline</v-icon>{{ $t('batch_export_download_zip') || 'Download all (ZIP)' }}
                                </v-btn>
                                <div v-else-if="zip_error" class="schemas-note is-error mb-0" role="alert"><v-icon small>mdi-alert-circle-outline</v-icon><div>{{ zip_error }}</div></div>
                            </div>
                            <div class="dfi-report-item" style="max-height: 240px; overflow-y: auto;">
                                <div v-for="(r, idx) in results" :key="idx" class="d-flex align-center px-3 py-2" :style="idx > 0 ? 'border-top: 1px solid #eef0f5;' : ''">
                                    <div class="text-body-2 flex-grow-1" style="min-width: 0; overflow-wrap: anywhere;">
                                        {{ r.file_name }} <span class="schemas-code ml-1">{{ r.format.toUpperCase() }}</span>
                                        <div v-if="r.status !== 'done'" class="text-caption error--text">{{ r.error || $t('failed') }}</div>
                                        <div v-else-if="r.warnings && r.warnings.length" class="text-caption warning--text text--darken-2 export-warnings">
                                            <div v-for="(w, wi) in r.warnings" :key="'bw-' + wi">{{ w }}</div>
                                        </div>
                                    </div>
                                    <v-btn v-if="r.status === 'done' && !individual_files_removed" outlined small class="page-btn" :href="r.download_url" target="_blank" download>
                                        <v-icon small left>mdi-download</v-icon>{{ $t('download') }}
                                    </v-btn>
                                    <span v-else-if="r.status === 'done' && individual_files_removed" class="text-caption text--secondary">{{ $t('batch_export_removed') || 'Removed' }}</span>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="page-dialog-actions">
                        <template v-if="state === 'config'">
                            <v-btn outlined small class="page-btn" @click="closeDialog">{{ $t('cancel') }}</v-btn>
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" :disabled="selected_formats.length === 0 || selectedFiles.length === 0" @click="startExport">
                                {{ $t('export') }}
                            </v-btn>
                        </template>
                        <template v-if="state === 'running'">
                            <v-btn outlined small class="page-btn" disabled>{{ $t('cancel') }}</v-btn>
                        </template>
                        <template v-if="state === 'done'">
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="closeAndClear">{{ $t('close') }}</v-btn>
                        </template>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
