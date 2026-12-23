Vue.component('dialog-datafile-export', {
    props: {
        value: { type: Boolean, default: false },
        file_id: { type: [String, Number], default: null },
        file_name: { type: String, default: '' },
        file_physical_name: { type: String, default: '' }
    },
    data() {
        return {
            selected_format: '',
            available_formats: [
                { value: 'csv', label: 'CSV' },
                { value: 'dta', label: 'Stata (DTA)' },
                { value: 'sav', label: 'SPSS (SAV)' },
                { value: 'json', label: 'JSON' },
                { value: 'xpt', label: 'SAS' }
            ],
            /** Stata .dta format version (8-15). Only used when selected_format === 'dta'. */
            selected_stata_version: 14,
            stata_version_options: [8, 9, 10, 11, 12, 13, 14, 15].map(v => ({ value: v, label: 'Stata ' + v })),
            zip_option: true,
            remove_after_zip: true,
            zip_download_url: null,
            zip_creating: false,
            zip_error: null,
            individual_file_removed: false,
            export_dialog: {
                show: false,
                title: '',
                loading_message: '',
                message_success: '',
                warnings: [],
                message_error: '',
                is_loading: false,
                download_links: []
            },
            validation_dialog: {
                show: false,
                errors: [],
                missing_value_errors: [],
                value_label_errors: [],
                error_summary: {},
                format: ''
            }
        }
    },
    watch: {
        value(val) {
            if (!val) {
                this.zip_download_url = null;
                this.zip_creating = false;
                this.zip_error = null;
                this.individual_file_removed = false;
            }
        }
    },
    mounted: function () {
        
    },      
    methods: {   
        closeDialog: function(){
            this.$emit('input', false);
        },
        
        async exportFile() {
            if (!this.selected_format) {
                return;
            }

            this.export_dialog = {
                show: true,
                title: this.$t('export_file') + '[' + this.selected_format + ']',
                loading_message: this.$t('validating_value_labels'),
                message_success: '',
                warnings: [],
                message_error: '',
                is_loading: true
            };

            try {
                // First validate export compatibility for STATA/SPSS exports
                if (this.selected_format === 'dta' || this.selected_format === 'sav') {
                    this.export_dialog.loading_message = this.$t('validating_export_compatibility');
                    
                    let validationResult = await this.$store.dispatch('validateExport', {
                        file_id: this.file_id, 
                        format: this.selected_format,
                        show_all_errors: true
                    });
                    
                    if (!validationResult.data.data.validation_passed) {
                        // Show warning dialog with validation errors
                        this.showValidationWarning(validationResult.data.data);
                        return;
                    }
                }

                // Proceed with export
                this.export_dialog.loading_message = this.$t('processing_please_wait');
                let payload = { file_id: this.file_id, format: this.selected_format };
                if (this.selected_format === 'dta' && this.selected_stata_version != null) {
                    payload.export_options = { version: this.selected_stata_version };
                }
                let result = await this.$store.dispatch('exportDatafileQueue', payload);
                console.log("queued for export", result);
                const outputFilename = (result.data && result.data.output_filename) ? result.data.output_filename : null;
                this.exportFileStatusCheck(this.file_id, result.data.job_id, this.selected_format, outputFilename);
            } catch(e) {
                console.log("failed", e);
                this.export_dialog.is_loading = false;
                this.export_dialog.message_error = this.$t("failed") + ": " + e.response.data.message;

                //check if detail is present
                if (e.response.data.detail) {
                    this.export_dialog.message_error += "\n\n" + e.response.data.detail;
                }
            }
        },
        
        showValidationWarning: function(validationData) {
            // Store validation data and show dialog
            this.validation_dialog.errors = validationData.all_errors || [];
            this.validation_dialog.missing_value_errors = validationData.missing_value_errors || [];
            this.validation_dialog.value_label_errors = validationData.value_label_errors || [];
            this.validation_dialog.error_summary = validationData.error_summary || {};
            this.validation_dialog.format = this.selected_format;
            this.validation_dialog.show = true;
        },
        
        async proceedWithExport() {
            this.export_dialog = {
                show: true,
                title: this.$t('export_file') + '[' + this.selected_format + ']',
                loading_message: this.$t('processing_please_wait'),
                message_success: '',
                warnings: [],
                message_error: '',
                is_loading: true
            };

            try {
                let payload = { file_id: this.file_id, format: this.selected_format };
                if (this.selected_format === 'dta' && this.selected_stata_version != null) {
                    payload.export_options = { version: this.selected_stata_version };
                }
                let result = await this.$store.dispatch('exportDatafileQueue', payload);
                console.log("queued for export", result);
                const outputFilename = (result.data && result.data.output_filename) ? result.data.output_filename : null;
                this.exportFileStatusCheck(this.file_id, result.data.job_id, this.selected_format, outputFilename);
            } catch(e) {
                console.log("failed", e);
                this.export_dialog.is_loading = false;
                this.export_dialog.message_error = this.$t("failed") + ": " + e.response.data.message;

                //check if detail is present
                if (e.response.data.detail) {
                    this.export_dialog.message_error += "\n\n" + e.response.data.detail;
                }
            }
        },
        
        async exportFileStatusCheck(file_id, job_id, format, outputFilename) {
            this.export_dialog = {
                show: true,
                title: '',
                loading_message: '',
                message_success: '',
                warnings: [],
                message_error: '',
                is_loading: false,
                download_links: []
            };

            this.export_dialog.is_loading = true;
            this.export_dialog.title = this.$t('export_file');
            this.export_dialog.loading_message = this.$t('processing_please_wait');
            
            try {
                await this.sleep(5000);
                let result = await this.$store.dispatch('getJobStatus', {job_id: job_id});
                console.log("export status", result);
                this.export_dialog.is_loading = true;
                this.export_dialog.loading_message = this.$t('job_status') + ": " + result.data.job_status;

                if (result.data.job_status === 'failed' || result.data.job_status === 'error') {
                    const msg = result.data.message || (typeof result.data.detail === 'string' ? result.data.detail : '') || 'Job failed';
                    this.export_dialog.is_loading = false;
                    this.export_dialog.message_error = this.$t("failed") + ": " + msg;
                    return;
                }
                if (result.data.job_status !== 'done') {
                    this.exportFileStatusCheck(file_id, job_id, format, outputFilename);
                } else if (result.data.job_status === 'done') {
                    let download_url = CI.base_url + '/api/datafiles/download_tmp_file/' + this.ProjectID + '/' + file_id + '/' + format;
                    if (outputFilename) {
                        download_url += '?filename=' + encodeURIComponent(outputFilename);
                    }
                    this.export_dialog = Object.assign({}, this.export_dialog, {
                        is_loading: false,
                        message_success: this.$t('file_generated_success'),
                        warnings: Array.isArray(result.data.warnings) ? result.data.warnings : [],
                        download_links: [{ url: download_url, format: format }]
                    });
                    if (this.zip_option && this.file_physical_name) {
                        this.createZipSingle(format, outputFilename);
                    }
                }
            } catch(e) {
                console.log("failed", e);
                this.export_dialog.is_loading = false;
                this.export_dialog.message_error = this.$t("failed") + ": " + e.response.data.message;

                //check if detail is present
                if (e.response.data.detail) {
                    this.export_dialog.message_error += "\n\n" + e.response.data.detail;
                }
            }
        },
        
        sleep: function(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },
        filenamePart(name) {
            if (!name) return '';
            const i = name.lastIndexOf('.');
            return i >= 0 ? name.substring(0, i) : name;
        },
        async createZipSingle(format, outputFilename) {
            const base = this.filenamePart(this.file_physical_name);
            if (!base) return;
            const filename = outputFilename || (base + '.' + format);
            const payload = { filenames: [filename], remove_files: this.remove_after_zip };
            if (format === 'dta' && this.selected_stata_version != null) {
                payload.stata_version = this.selected_stata_version;
            }
            this.zip_creating = true;
            this.zip_error = null;
            try {
                const resp = await this.$store.dispatch('createBatchExportZip', payload);
                const zip_filename = resp.data && resp.data.zip_filename ? resp.data.zip_filename : null;
                if (zip_filename) {
                    this.zip_download_url = CI.base_url + '/api/datafiles/export_file/' + this.ProjectID + '?filename=' + encodeURIComponent(zip_filename);
                    this.individual_file_removed = this.remove_after_zip;
                } else {
                    this.zip_error = this.$t('batch_export_zip_failed') || 'Could not create zip';
                }
            } catch (e) {
                this.zip_error = (e.response && e.response.data && e.response.data.message) ? e.response.data.message : (e.message || 'Could not create zip');
            }
            this.zip_creating = false;
        },
        confirmValidationWarning: function() {
            // User confirmed, proceed with export
            this.validation_dialog.show = false;
            this.proceedWithExport();
        },
        
        cancelValidationWarning: function() {
            // User cancelled, close all dialogs
            this.validation_dialog.show = false;
            this.export_dialog = {
                show: false,
                title: '',
                loading_message: '',
                message_success: '',
                warnings: [],
                message_error: '',
                is_loading: false
            };
        }
    },
    computed: {
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        },        
        ProjectID(){
            return this.$store.state.project_id;
        }        
    },
    template: `
        <div class="vue-dialog-datafile-export-component">
            <!-- Export Format Selection Dialog -->
            <v-dialog v-model="dialog" max-width="500" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t('export_file')}} — {{file_name}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="closeDialog">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div class="pissues-field-group">
                            <label class="pissues-field-label">{{$t('select_export_format')}}</label>
                            <v-select
                                v-model="selected_format"
                                :items="available_formats"
                                item-text="label"
                                item-value="value"
                                outlined
                                dense
                                hide-details
                                required
                                class="page-field"
                            ></v-select>
                        </div>
                        <div class="pissues-field-group" v-if="selected_format === 'dta'">
                            <label class="pissues-field-label">{{ $t('stata_version') || 'Stata version' }}</label>
                            <v-select
                                v-model="selected_stata_version"
                                :items="stata_version_options"
                                item-text="label"
                                item-value="value"
                                outlined
                                dense
                                hide-details
                                class="page-field"
                            ></v-select>
                        </div>
                        <v-checkbox
                            v-model="zip_option"
                            :label="$t('single_export_zip_option') || 'Zip the exported file'"
                            color="primary"
                            hide-details
                            dense
                            class="er-gen-check mt-1"
                        ></v-checkbox>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="closeDialog">
                            {{$t('cancel')}}
                        </v-btn>
                        <v-btn
                            color="primary"
                            small
                            depressed
                            class="page-btn page-btn-primary"
                            @click="exportFile"
                            :disabled="!selected_format"
                        >
                            {{$t('export')}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>

            <!-- Export Progress Dialog -->
            <v-dialog v-model="export_dialog.show" max-width="560" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{export_dialog.title}}</h2>
                        <v-btn v-if="!export_dialog.is_loading" icon small class="page-dialog-close" @click="export_dialog.show = false">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div v-if="export_dialog.is_loading" class="geo-import-meta">
                            <div class="text-body-2 mb-2">{{export_dialog.loading_message}}</div>
                            <v-progress-linear
                                indeterminate
                                color="primary"
                                height="6"
                                rounded
                            ></v-progress-linear>
                        </div>

                        <div v-if="export_dialog.message_success" class="text-center py-2">
                            <v-icon color="success" size="44" class="mb-2">mdi-check-circle-outline</v-icon>
                            <div class="text-body-1 font-weight-medium mb-4">{{export_dialog.message_success}}</div>
                            <v-alert v-if="export_dialog.warnings && export_dialog.warnings.length" type="warning" dense text class="text-left mb-4 export-warnings">
                                <div>{{$t('export_notes')}}</div>
                                <ul class="mb-0 mt-1">
                                    <li v-for="(w, i) in export_dialog.warnings" :key="'ew-' + i">{{w}}</li>
                                </ul>
                            </v-alert>
                            <div v-if="zip_option" class="mb-3">
                                <div v-if="zip_creating" class="idsd-loading justify-center">
                                    <v-progress-circular indeterminate size="18" width="2" color="primary"></v-progress-circular>
                                    <span>{{ $t('batch_export_creating_zip') || 'Creating ZIP...' }}</span>
                                </div>
                                <v-btn v-else-if="zip_download_url" color="primary" small depressed class="page-btn page-btn-primary" :href="zip_download_url" target="_blank" download>
                                    <v-icon left small>mdi-folder-zip-outline</v-icon>{{ $t('single_export_download_zip') || 'Download (ZIP)' }}
                                </v-btn>
                                <div v-else-if="zip_error" class="schemas-note is-error mt-2 mb-0 text-left" role="alert"><v-icon small>mdi-alert-circle-outline</v-icon><div>{{ zip_error }}</div></div>
                            </div>
                            <!-- Direct file download when ZIP is not selected -->
                            <div v-if="(export_dialog.download_links || []).length && !individual_file_removed" class="d-flex flex-column" style="gap: 8px;">
                                <v-btn
                                    v-for="(link, index) in (export_dialog.download_links || [])"
                                    :key="'dl-' + index"
                                    color="primary"
                                    depressed
                                    block
                                    class="page-btn page-btn-primary"
                                    :href="link.url"
                                    target="_blank"
                                    download
                                >
                                    <v-icon left small>mdi-download</v-icon>
                                    [{{(link.format || '').toUpperCase()}}] {{$t('download')}}
                                </v-btn>
                            </div>
                        </div>

                        <div v-if="export_dialog.message_error" class="schemas-note is-error mb-0" role="alert">
                            <v-icon small>mdi-alert-circle-outline</v-icon>
                            <div style="white-space: pre-wrap; overflow-wrap: anywhere; min-width: 0;">{{export_dialog.message_error}}</div>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="export_dialog.show = false" v-if="export_dialog.is_loading">
                            {{$t('cancel')}}
                        </v-btn>
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="export_dialog.show = false" v-if="!export_dialog.is_loading">
                            {{$t('close')}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>

            <!-- Validation Warning Dialog -->
            <v-dialog v-model="validation_dialog.show" max-width="680" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t('export_warning')}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="cancelValidationWarning">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <v-alert type="warning" dense text class="mb-3">
                            <div class="font-weight-medium">{{$t('export_compatibility_issues')}}</div>
                            <div class="text-caption mt-1">
                                {{$t('validation_issues_found')}}:
                                <span class="font-weight-medium">{{validation_dialog.error_summary.total_errors || 0}} total</span>
                                <span v-if="validation_dialog.error_summary.missing_value_errors > 0" class="ml-1">
                                    ({{validation_dialog.error_summary.missing_value_errors}} missing value issues,
                                    {{validation_dialog.error_summary.value_label_errors}} value label issues)
                                </span>
                            </div>
                        </v-alert>

                        <!-- Missing Value Errors -->
                        <div v-if="validation_dialog.missing_value_errors.length > 0" class="mb-3">
                            <div class="pissues-field-label error--text mb-1">
                                {{$t('missing_value_issues')}} ({{validation_dialog.missing_value_errors.length}})
                            </div>
                            <div class="validation-issues-container dfi-report-item pa-3" style="max-height: 160px; overflow-y: auto; background: #fff8f8; border-color: #f3c6c6;">
                                <ul class="text-body-2 mb-0 pl-4">
                                    <li
                                        v-for="(error, index) in validation_dialog.missing_value_errors"
                                        :key="'missing-' + index"
                                        class="mb-1"
                                    >
                                        <span class="font-weight-medium">{{error.variable_name}}:</span> {{error.error}}
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Value Label Errors -->
                        <div v-if="validation_dialog.value_label_errors.length > 0">
                            <div class="pissues-field-label warning--text text--darken-2 mb-1">
                                {{$t('value_label_issues')}} ({{validation_dialog.value_label_errors.length}})
                            </div>
                            <div class="validation-issues-container dfi-report-item pa-3" style="max-height: 160px; overflow-y: auto; background: #fffaf2; border-color: #f5d08a;">
                                <ul class="text-body-2 mb-0 pl-4">
                                    <li
                                        v-for="(error, index) in validation_dialog.value_label_errors"
                                        :key="'label-' + index"
                                        class="mb-1"
                                    >
                                        <span class="font-weight-medium">{{error.variable_name}}:</span> {{error.error}}
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="cancelValidationWarning">
                            {{$t('cancel')}}
                        </v-btn>
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="confirmValidationWarning">
                            {{$t('continue_export')}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});

