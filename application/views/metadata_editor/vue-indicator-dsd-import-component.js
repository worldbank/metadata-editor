// Indicator CSV import: upload CSV, pick indicator ID from distinct values, save to binding, import.
Vue.component('indicator-dsd-import', {
    props: {
        embedded: { type: Boolean, default: false }
    },
    data: function() {
        return {
            dataset_id: project_sid,
            file: null,
            loading: false,
            savingIndicatorId: false,
            errors: [],
            binding: null,
            bindingLoading: true,
            csvValidated: false,
            headerError: '',
            missingInCsv: [],
            ignoredColumns: [],
            expectedColumns: [],
            indicatorColumn: '',
            seriesIdno: '',
            savedIndicatorIdValue: '',
            indicatorValues: [],
            indicatorValuesTruncated: false,
            indicatorValuesLimit: 2000,
            seriesIdnoInCsv: false,
            selectedIndicatorId: '',
            impliedFreqCode: '',
            savedImpliedFreqCode: '',
            savingImpliedFreq: false,
            freqCodes: [],
            importStatus: '',
            importProgress: 0,
            /** Resumable upload: determinate bar during chunks */
            show_upload_chunk_progress: false,
            upload_chunk_percent: 0,
            /** false = remove extra CSV columns (default); true = keep in imported data */
            keepExtraCsvColumns: false,
            keepExtraCsvColumnsApplied: false
        };
    },
    created: function() {
        this.loadBinding();
    },
    computed: {
        canUpload: function() {
            return this.binding && this.binding.bound && (this.binding.column_count || 0) > 0;
        },
        canEditProjectDsd: function () {
            if (typeof this.$store === 'undefined' || !this.$store.getters.getUserHasEditAccess) {
                return false;
            }
            return this.$store.getters.getUserHasEditAccess && !this.$store.state.project_is_locked;
        },
        structureReady: function() {
            if (this.binding && this.binding.structure_validation) {
                return !!this.binding.structure_validation.valid;
            }
            return false;
        },
        structureBlockedReasons: function() {
            var reasons = (this.binding && this.binding.import_blocked_reasons)
                ? this.binding.import_blocked_reasons.slice()
                : [];
            return reasons.filter(function(r) {
                return r.indexOf('Indicator ID') === -1;
            });
        },
        indicatorValueCodes: function() {
            return (this.indicatorValues || []).map(function(item) {
                return item.value;
            });
        },
        selectedIndicatorIdTrimmed: function() {
            return String(this.selectedIndicatorId || '').trim();
        },
        indicatorSelectionDirty: function() {
            return this.selectedIndicatorIdTrimmed !== String(this.savedIndicatorIdValue || '').trim();
        },
        canValidateCsv: function() {
            return this.structureReady && this.file && this.impliedFreqReady && !this.loading;
        },
        validateCsvBlockedHint: function() {
            if (!this.structureReady) {
                return 'Fix structure validation issues before validating the CSV.';
            }
            if (!this.file) {
                return 'Select a CSV file first.';
            }
            if (this.needsImpliedFreq && !this.impliedFreqReady) {
                return 'Choose series FREQ before validating the CSV.';
            }
            return '';
        },
        needsImpliedFreq: function() {
            return !!(this.binding && this.binding.needs_implied_freq_code);
        },
        impliedFreqReady: function() {
            if (!this.needsImpliedFreq) {
                return true;
            }
            return String(this.impliedFreqCode || '').trim() !== '';
        },
        canImport: function() {
            return this.csvValidated
                && this.selectedIndicatorIdTrimmed !== ''
                && this.impliedFreqReady
                && !this.loading
                && !this.savingIndicatorId
                && !this.savingImpliedFreq;
        },
        globalStructureLabel: function() {
            if (!this.binding || !this.binding.global_structure) {
                return '';
            }
            var ds = this.binding.global_structure;
            return (ds.title || ds.name || ds.idno || 'Data structure');
        },
        indicatorIdColumn: function() {
            if (this.indicatorColumn) {
                return this.indicatorColumn;
            }
            return (this.binding && this.binding.indicator_id_column) ? this.binding.indicator_id_column : '';
        },
        ignoredColumnsPreview: function() {
            var cols = this.ignoredColumns || [];
            if (cols.length <= 12) {
                return cols.join(', ');
            }
            return cols.slice(0, 12).join(', ') + ' … (+' + (cols.length - 12) + ' more)';
        },
        hasExtraCsvColumns: function() {
            return (this.ignoredColumns || []).length > 0;
        }
    },
    methods: {
        formatIndicatorItemLabel: function(value) {
            var item = (this.indicatorValues || []).find(function(row) {
                return row.value === value;
            });
            if (item && item.count != null && item.count !== '') {
                return item.value + ' (' + item.count + ' rows)';
            }
            return value;
        },
        applyBindingContext: function(binding) {
            binding = binding || {};
            this.seriesIdno = binding.series_idno
                || binding.default_indicator_id_value
                || '';
            this.savedIndicatorIdValue = binding.indicator_id_value
                ? String(binding.indicator_id_value).trim()
                : '';
            this.savedImpliedFreqCode = binding.implied_freq_code
                ? String(binding.implied_freq_code).trim()
                : '';
            this.impliedFreqCode = this.savedImpliedFreqCode;
            this.freqCodes = Array.isArray(binding.freq_codes) ? binding.freq_codes : [];
        },
        resetCsvValidation: function() {
            this.csvValidated = false;
            this.indicatorValues = [];
            this.indicatorValuesTruncated = false;
            this.seriesIdnoInCsv = false;
            this.selectedIndicatorId = '';
            this.headerError = '';
            this.missingInCsv = [];
            this.ignoredColumns = [];
            this.expectedColumns = [];
            this.indicatorColumn = '';
        },
        applyPrepareResult: function(data) {
            var vm = this;
            data = data || {};
            vm.csvValidated = true;
            vm.indicatorValues = Array.isArray(data.indicator_values) ? data.indicator_values : [];
            vm.indicatorValuesTruncated = !!data.indicator_values_truncated;
            vm.indicatorValuesLimit = data.indicator_values_limit || 2000;
            vm.seriesIdnoInCsv = !!data.series_idno_in_csv;
            vm.ignoredColumns = Array.isArray(data.ignored_columns)
                ? data.ignored_columns
                : (Array.isArray(data.extra_in_csv) ? data.extra_in_csv : []);
            vm.expectedColumns = data.expected_columns || [];
            vm.indicatorColumn = data.indicator_column || '';
            vm.keepExtraCsvColumnsApplied = !!data.keep_extra_csv_columns;
            vm.applyDefaultIndicatorSelection();
        },
        applyDefaultIndicatorSelection: function() {
            var vm = this;
            var values = vm.indicatorValueCodes;
            var saved = String(vm.savedIndicatorIdValue || '').trim();
            var series = String(vm.seriesIdno || '').trim();

            if (saved && values.indexOf(saved) >= 0) {
                vm.selectedIndicatorId = saved;
            } else if (series && values.indexOf(series) >= 0) {
                vm.selectedIndicatorId = series;
            } else if (values.length === 1) {
                vm.selectedIndicatorId = values[0];
            } else {
                vm.selectedIndicatorId = '';
            }
        },
        loadBinding: function() {
            var vm = this;
            vm.bindingLoading = true;
            axios.get(CI.base_url + '/api/indicator_dsd/binding/' + vm.dataset_id)
                .then(function(res) {
                    vm.binding = res.data || {};
                    vm.applyBindingContext(vm.binding);
                    if (vm.binding.pending_import_job_id) {
                        vm.resumePendingImport(vm.binding.pending_import_job_id);
                    }
                })
                .catch(function() {
                    vm.binding = { bound: false, column_count: 0 };
                    vm.seriesIdno = '';
                    vm.savedIndicatorIdValue = '';
                })
                .then(function() {
                    vm.bindingLoading = false;
                });
        },
        goToDsd: function() {
            this.$router.push('/indicator-dsd-overview');
        },
        onImportComplete: function(result) {
            if (this.embedded) {
                this.$emit('imported', result || {});
                return;
            }
            this.$router.push('/data-explorer/INDICATOR_DATA?tab=browse');
        },
        goToDataStructures: function() {
            window.location.href = CI.base_url + '/data_structures';
        },
        onFileSelected: function(event) {
            var f = null;
            if (!event || event === null || (Array.isArray(event) && event.length === 0)) {
                f = null;
            } else if (event instanceof File) {
                f = event;
            } else if (event && event.target && event.target.files && event.target.files.length > 0) {
                f = event.target.files[0];
            } else if (Array.isArray(event) && event.length > 0 && event[0] instanceof File) {
                f = event[0];
            }
            this.file = f;
            this.errors = [];
            this.show_upload_chunk_progress = false;
            this.upload_chunk_percent = 0;
            this.resetCsvValidation();
        },
        saveImpliedFreqCode: function(value) {
            var vm = this;
            value = String(value != null ? value : vm.impliedFreqCode).trim();
            if (!value) {
                vm.errors = ['Series FREQ is required when the structure has no FREQ column.'];
                return Promise.reject(new Error('empty-freq'));
            }
            vm.savingImpliedFreq = true;
            vm.errors = [];
            return axios.post(CI.base_url + '/api/indicator_dsd/update_binding/' + vm.dataset_id, {
                implied_freq_code: value
            })
                .then(function() {
                    vm.savedImpliedFreqCode = value;
                    vm.impliedFreqCode = value;
                })
                .catch(function(err) {
                    var msg = (err.response && err.response.data && err.response.data.message) || 'Could not save series FREQ';
                    vm.errors = [msg];
                    throw err;
                })
                .then(function() {
                    vm.savingImpliedFreq = false;
                });
        },
        saveIndicatorIdValue: function(value) {
            var vm = this;
            value = String(value != null ? value : vm.selectedIndicatorIdTrimmed).trim();
            if (!value) {
                vm.errors = ['Indicator ID value cannot be empty.'];
                return Promise.reject(new Error('empty'));
            }
            vm.savingIndicatorId = true;
            vm.errors = [];
            var payload = { indicator_id_value: value };
            return axios.post(CI.base_url + '/api/indicator_dsd/update_binding/' + vm.dataset_id, payload)
                .then(function() {
                    vm.savedIndicatorIdValue = value;
                    vm.selectedIndicatorId = value;
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', 'Indicator ID value saved');
                    }
                })
                .catch(function(err) {
                    var msg = (err.response && err.response.data && err.response.data.message) || 'Could not save indicator ID value';
                    vm.errors = [msg];
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                    throw err;
                })
                .then(function() {
                    vm.savingIndicatorId = false;
                });
        },
        ensureIndicatorIdSaved: function() {
            var vm = this;
            var value = vm.selectedIndicatorIdTrimmed;
            var chain = Promise.resolve();
            if (value !== String(vm.savedIndicatorIdValue || '').trim()) {
                chain = chain.then(function() { return vm.saveIndicatorIdValue(value); });
            }
            if (vm.needsImpliedFreq) {
                var freq = String(vm.impliedFreqCode || '').trim();
                if (freq !== String(vm.savedImpliedFreqCode || '').trim()) {
                    chain = chain.then(function() { return vm.saveImpliedFreqCode(freq); });
                }
            }
            return chain;
        },
        validateCsv: function() {
            var vm = this;
            if (vm.validateCsvBlockedHint) {
                vm.errors = [vm.validateCsvBlockedHint];
                return;
            }
            if (!vm.structureReady) {
                vm.errors = vm.structureBlockedReasons.length
                    ? vm.structureBlockedReasons.slice()
                    : ['Fix structure validation issues before importing data.'];
                return;
            }

            if (typeof ResumableChunkUploader === 'undefined') {
                vm.errors = ['Resumable upload is not available. Please reload the page.'];
                return;
            }

            vm.loading = true;
            vm.errors = [];
            vm.resetCsvValidation();
            vm.show_upload_chunk_progress = false;
            vm.upload_chunk_percent = 0;
            vm.importStatus = 'Preparing upload…';
            vm.importProgress = 5;

            var chain = Promise.resolve();
            if (vm.needsImpliedFreq) {
                var freq = String(vm.impliedFreqCode || '').trim();
                if (freq !== String(vm.savedImpliedFreqCode || '').trim()) {
                    chain = chain.then(function() { return vm.saveImpliedFreqCode(freq); });
                }
            }

            chain.then(function() {
                return ResumableChunkUploader.uploadFileChunks(vm.file, {
                    projectId: vm.dataset_id,
                    fileType: 'data',
                    maxRetries: 3,
                    retryDelay: 1000,
                    exponentialBackoff: true,
                    onInitializing: function(isInit) {
                        vm.show_upload_chunk_progress = false;
                        if (isInit) {
                            vm.upload_chunk_percent = 0;
                            vm.importStatus = 'Preparing upload…';
                            vm.importProgress = 5;
                        }
                    },
                    onProgress: function(p) {
                        vm.show_upload_chunk_progress = true;
                        vm.upload_chunk_percent = p.progress;
                        vm.importStatus = 'Uploading: ' + p.uploaded_chunks + '/' + p.total_chunks + ' (' + p.progress + '%)';
                        vm.importProgress = Math.round(p.progress * 0.7);
                    }
                });
            })
                .then(function(chunkResult) {
                    vm.show_upload_chunk_progress = false;
                    vm.importStatus = 'Validating CSV headers…';
                    vm.importProgress = 75;

                    var form = new FormData();
                    form.append('upload_id', chunkResult.upload_id);
                    form.append('keep_extra_csv_columns', vm.keepExtraCsvColumns ? '1' : '0');

                    return axios.post(CI.base_url + '/api/indicator_dsd/data_upload_prepare/' + vm.dataset_id, form, {
                        headers: { 'Content-Type': 'multipart/form-data' }
                    });
                })
                .then(function(res) {
                    var d = res.data || {};
                    if (d.status !== 'success') {
                        throw new Error(d.message || 'Validation failed');
                    }
                    vm.applyPrepareResult(d);
                    vm.importProgress = 100;
                    vm.importStatus = '';
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', 'CSV validated. Choose an indicator ID to import.');
                    }
                })
                .catch(function(err) {
                    var d = err.response && err.response.data ? err.response.data : {};
                    vm.headerError = d.message || err.message || 'Upload failed';
                    vm.missingInCsv = d.missing_in_csv || [];
                    vm.ignoredColumns = d.ignored_columns || d.extra_in_csv || [];
                    vm.errors = [vm.headerError];
                    if (vm.missingInCsv.length) {
                        vm.errors.push('Missing in CSV: ' + vm.missingInCsv.join(', '));
                    }
                    if (typeof EventBus !== 'undefined' && vm.headerError) {
                        EventBus.$emit('onFail', vm.headerError);
                    }
                })
                .then(function() {
                    vm.loading = false;
                    vm.show_upload_chunk_progress = false;
                    vm.upload_chunk_percent = 0;
                    if (!vm.csvValidated) {
                        vm.importProgress = 0;
                        vm.importStatus = '';
                    }
                });
        },
        /**
         * Poll the FastAPI import job (via the editor proxy), then finalize it.
         * Resolves with the finalize result (status success); rejects on failure.
         */
        waitForImportJob: function(jobId) {
            var vm = this;
            var started = Date.now();
            var base = CI.base_url + '/api/indicator_dsd/';
            return new Promise(function(resolve, reject) {
                function later(fn) {
                    if (vm._isDestroyed) {
                        return;
                    }
                    setTimeout(fn, 3000);
                }
                function finalize() {
                    vm.importStatus = 'Finishing import…';
                    vm.importProgress = 90;
                    axios.post(base + 'data_upload_finalize/' + vm.dataset_id, { job_id: jobId })
                        .then(function(res) {
                            var d = res.data || {};
                            if (d.status === 'running') {
                                later(poll);
                                return;
                            }
                            if (d.status !== 'success') {
                                reject(new Error(d.message || 'Import failed'));
                                return;
                            }
                            resolve(d);
                        })
                        .catch(reject);
                }
                function poll() {
                    axios.get(base + 'job/' + vm.dataset_id, { params: { job_id: jobId } })
                        .then(function(res) {
                            var job = (res.data && res.data.job) || {};
                            if (job.status === 'queued' || job.status === 'processing') {
                                var secs = Math.round((Date.now() - started) / 1000);
                                var elapsed = secs >= 60 ? Math.floor(secs / 60) + 'm ' + (secs % 60) + 's' : secs + 's';
                                vm.importStatus = (job.status === 'queued' ? 'Waiting to start import… ' : 'Importing data… ') + '(' + elapsed + ')';
                                vm.importProgress = Math.min(85, 30 + Math.floor(secs / 6));
                                later(poll);
                                return;
                            }
                            // Done, failed or not found: finalize reports the outcome.
                            finalize();
                        })
                        .catch(function() {
                            later(poll);
                        });
                }
                poll();
            });
        },
        onImportFinished: function(d) {
            this.importProgress = 100;
            this.importStatus = 'Import complete.';
            if (typeof EventBus !== 'undefined') {
                var successMsg = 'Indicator data imported successfully';
                if (d.export_warning) {
                    successMsg += ' (archive CSV export: ' + d.export_warning + ')';
                }
                EventBus.$emit('onSuccess', successMsg);
            }
            this.onImportComplete(d);
        },
        /** An import started earlier is still running (page reopened): keep waiting for it. */
        resumePendingImport: function(jobId) {
            var vm = this;
            if (!jobId || vm.loading) {
                return;
            }
            vm.loading = true;
            vm.errors = [];
            vm.importStatus = 'Importing data…';
            vm.importProgress = 30;
            vm.waitForImportJob(jobId)
                .then(function(d) {
                    vm.onImportFinished(d);
                })
                .catch(function(err) {
                    var d = err.response && err.response.data ? err.response.data : {};
                    var msg = d.message || err.message || 'Import failed';
                    vm.errors = [msg];
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                })
                .then(function() {
                    vm.loading = false;
                    if (vm.importProgress < 100) {
                        vm.importStatus = '';
                        vm.importProgress = 0;
                    }
                });
        },
        importData: function() {
            var vm = this;
            if (!vm.csvValidated) {
                vm.errors = ['Validate the CSV file before importing.'];
                return;
            }
            if (!vm.selectedIndicatorIdTrimmed) {
                vm.errors = ['Choose an indicator ID from the CSV before importing.'];
                return;
            }

            vm.loading = true;
            vm.errors = [];
            vm.importStatus = 'Saving indicator ID…';
            vm.importProgress = 10;

            vm.ensureIndicatorIdSaved()
                .then(function() {
                    vm.importStatus = 'Starting import…';
                    vm.importProgress = 20;
                    var importBody = {
                        wait: false,
                        keep_extra_csv_columns: !!vm.keepExtraCsvColumns
                    };
                    if (vm.needsImpliedFreq && vm.impliedFreqCode) {
                        importBody.implied_freq_code = String(vm.impliedFreqCode).trim();
                    }
                    return axios.post(CI.base_url + '/api/indicator_dsd/data_upload_import/' + vm.dataset_id, importBody);
                })
                .then(function(res) {
                    var d = res.data || {};
                    if (d.status !== 'success' || !d.job_id) {
                        throw new Error(d.message || 'Import failed');
                    }
                    return vm.waitForImportJob(d.job_id);
                })
                .then(function(d) {
                    vm.onImportFinished(d);
                })
                .catch(function(err) {
                    if (err && err.message === 'empty') {
                        return;
                    }
                    var d = err.response && err.response.data ? err.response.data : {};
                    var msg = d.message || err.message || 'Import failed';
                    vm.errors = [msg];
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                })
                .then(function() {
                    vm.loading = false;
                    if (vm.importProgress < 100) {
                        vm.importStatus = '';
                        vm.importProgress = 0;
                    }
                });
        }
    },
    template: `
        <div class="indicator-dsd-import-component" :class="embedded ? '' : 'container-fluid pt-5 mt-5 mb-5 pb-5'">
            <div v-if="!embedded" class="mb-4">
                <h5 class="page-card-title">{{ $t('import_indicator_data') || 'Import indicator data' }}</h5>
                <div class="page-card-sub">
                    Upload a CSV whose headers match the bound data structure, then choose which indicator ID to import.
                </div>
            </div>

            <v-progress-linear v-if="bindingLoading" indeterminate color="primary" class="mb-4"></v-progress-linear>

            <div v-else-if="!canUpload" class="schemas-note is-warning">
                <v-icon small>mdi-alert-outline</v-icon>
                <div>
                    <div>Attach a data structure before importing data.</div>
                    <div class="d-flex flex-wrap mt-2" style="gap: 8px;">
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="goToDsd">Data structure overview</v-btn>
                        <v-btn class="page-btn" small outlined @click="goToDataStructures">Data structures registry</v-btn>
                    </div>
                </div>
            </div>

            <div v-else-if="canUpload && !canEditProjectDsd" class="schemas-note is-info">
                <v-icon small>mdi-information-outline</v-icon>
                <div>You have view-only access to this project. Importing data requires edit permission.</div>
            </div>

            <template v-else-if="canUpload && canEditProjectDsd">
                <div v-if="!embedded" class="schemas-note is-info">
                    <v-icon small>mdi-sitemap</v-icon>
                    <div>
                        Bound structure: <strong>{{ globalStructureLabel }}</strong>
                        ({{ binding.column_count }} columns)
                    </div>
                </div>

                <div v-if="!structureReady" class="schemas-note is-warning">
                    <v-icon small>mdi-alert-outline</v-icon>
                    <div>
                        <div class="schemas-note-title mb-1">Structure issues block import</div>
                        <ul class="ds-validation-list mb-2">
                            <li v-for="(r, i) in structureBlockedReasons" :key="'block-' + i">{{ r }}</li>
                        </ul>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="goToDsd">Review structure</v-btn>
                    </div>
                </div>

                <div v-if="structureReady && needsImpliedFreq" class="idsd-import-step">
                    <div class="idsd-step-title">{{ $t('dsd_series_freq_import') || 'Series frequency (FREQ)' }}</div>
                    <p class="idsd-step-sub">
                        {{ $t('dsd_series_freq_import_help') || 'This structure has no FREQ column. Choose the frequency code for TIME_PERIOD values in this CSV (e.g. A = annual, M = monthly), then validate the CSV.' }}
                    </p>
                    <label class="page-dialog-label" style="display:block; margin-bottom:6px; font-size:12px; font-weight:600; color:#5c6378;">FREQ</label>
                    <v-select
                        v-model="impliedFreqCode"
                        :items="freqCodes"
                        item-text="label"
                        item-value="code"
                        outlined
                        dense
                        hide-details="auto"
                        class="page-field"
                        style="max-width:320px;"
                        :disabled="loading || savingImpliedFreq"
                    >
                        <template v-slot:item="{ item }">
                            {{ item.label }} ({{ item.code }})
                        </template>
                        <template v-slot:selection="{ item }">
                            {{ item ? item.label + ' (' + item.code + ')' : impliedFreqCode }}
                        </template>
                    </v-select>
                    <div v-if="impliedFreqReady && savedImpliedFreqCode" class="caption mt-2 mb-0" style="color:#1e6b3c;">
                        Saved as series FREQ for this project.
                    </div>
                </div>

                <div v-if="structureReady" class="idsd-import-step">
                    <div class="idsd-step-title">Upload CSV</div>
                    <p class="idsd-step-sub">
                        The CSV must include all columns from the bound data structure.
                    </p>
                    <div class="idsd-upload-row">
                        <div class="idsd-upload-input">
                            <v-file-input
                                accept=".csv,text/csv"
                                :placeholder="$t('select_csv_file') || 'Select CSV file'"
                                outlined
                                dense
                                clearable
                                show-size
                                hide-details
                                prepend-icon=""
                                prepend-inner-icon="mdi-file-delimited-outline"
                                truncate-length="50"
                                class="page-field mt-0 pt-0 mb-0"
                                :disabled="loading"
                                :value="file"
                                @change="onFileSelected"
                            ></v-file-input>
                        </div>
                        <v-btn
                            class="page-btn page-btn-primary idsd-upload-btn"
                            color="primary"
                            depressed
                            :loading="loading && !csvValidated"
                            :disabled="!canValidateCsv"
                            @click="validateCsv"
                        >
                            <v-icon left small>mdi-upload</v-icon>{{ $t('upload_csv') || 'Upload CSV' }}
                        </v-btn>
                    </div>
                    <div v-if="validateCsvBlockedHint && file" class="idsd-summary-meta mt-2">
                        {{ validateCsvBlockedHint }}
                    </div>
                </div>

                <div v-if="csvValidated" class="idsd-import-step">
                    <div v-if="hasExtraCsvColumns" class="idsd-import-step is-subtle mb-4">
                        <div class="idsd-step-title">
                            {{ ignoredColumns.length }} extra CSV column(s)
                        </div>
                        <p class="idsd-step-sub mb-2">
                            Not in the data structure: <code class="schemas-code">{{ ignoredColumnsPreview }}</code>
                        </p>
                        <p class="idsd-step-sub mb-2">
                            The uploaded file is kept on the server. Choose which columns to load into published data:
                        </p>
                        <v-radio-group
                            v-model="keepExtraCsvColumns"
                            row
                            dense
                            hide-details
                            class="mt-0"
                            :disabled="loading"
                        >
                            <v-radio :value="false" :label="$t('csv_extra_remove') || 'Do not import'"></v-radio>
                            <v-radio :value="true" :label="$t('csv_extra_keep') || 'Import into published data'"></v-radio>
                        </v-radio-group>
                    </div>

                    <div v-if="needsImpliedFreq && impliedFreqReady" class="schemas-note is-info">
                        <v-icon small>mdi-information-outline</v-icon>
                        <div>
                            Series FREQ: <strong>{{ impliedFreqCode }}</strong>
                            <span v-if="savedImpliedFreqCode"> (saved on project)</span>
                        </div>
                    </div>

                    <div class="idsd-step-title">Indicator ID for import</div>
                    <p class="idsd-step-sub">
                        Choose the value from column <code class="schemas-code">{{ indicatorIdColumn }}</code>. Only rows with this ID will be imported.
                    </p>

                    <div v-if="seriesIdno && seriesIdnoInCsv" class="schemas-note is-info mb-3">
                        <v-icon small>mdi-check-circle-outline</v-icon>
                        <div>Series ID from metadata (<strong>{{ seriesIdno }}</strong>) was found in this CSV.</div>
                    </div>

                    <div v-if="seriesIdno && !seriesIdnoInCsv && indicatorValues.length" class="schemas-note is-warning mb-3">
                        <v-icon small>mdi-alert-outline</v-icon>
                        <div>Series ID from metadata (<strong>{{ seriesIdno }}</strong>) was not found in this CSV. Pick a value from the list below.</div>
                    </div>

                    <div v-if="!indicatorValues.length" class="schemas-note is-warning mb-3">
                        <v-icon small>mdi-alert-outline</v-icon>
                        <div>No indicator ID values were found in the CSV column.</div>
                    </div>

                    <div v-if="indicatorValuesTruncated" class="schemas-note is-warning mb-3">
                        <v-icon small>mdi-alert-outline</v-icon>
                        <div>More than {{ indicatorValuesLimit }} distinct indicator IDs were found. Only the first {{ indicatorValuesLimit }} are listed; you can type an ID manually below.</div>
                    </div>

                    <label style="display:block; margin-bottom:6px; font-size:12px; font-weight:600; color:#5c6378;">Indicator ID</label>
                    <v-combobox
                        v-model="selectedIndicatorId"
                        :items="indicatorValueCodes"
                        :item-text="formatIndicatorItemLabel"
                        placeholder="Select from the CSV or type an indicator ID"
                        hint="Select from the CSV or type an indicator ID"
                        persistent-hint
                        outlined
                        dense
                        clearable
                        hide-details="auto"
                        class="page-field"
                        style="max-width:480px;"
                        :disabled="loading || savingIndicatorId"
                    ></v-combobox>

                    <div class="mt-4 d-flex align-center flex-wrap" style="gap: 10px;">
                        <v-btn
                            class="page-btn page-btn-primary"
                            color="primary"
                            depressed
                            small
                            :loading="loading"
                            :disabled="!canImport"
                            @click="importData"
                        >
                            <v-icon left small>mdi-database-import-outline</v-icon>Import data
                        </v-btn>
                        <span v-if="!selectedIndicatorIdTrimmed" class="idsd-summary-meta mt-0">
                            Choose an indicator ID before importing.
                        </span>
                        <span v-else-if="needsImpliedFreq && !impliedFreqReady" class="idsd-summary-meta mt-0">
                            Choose series FREQ before importing.
                        </span>
                    </div>
                </div>
            </template>

            <div v-for="(e, i) in errors" :key="'err-' + i" class="schemas-note is-error mb-2">
                <v-icon small>mdi-alert-circle-outline</v-icon>
                <div>{{ e }}</div>
            </div>

            <v-progress-linear
                v-if="show_upload_chunk_progress"
                :value="upload_chunk_percent"
                color="primary"
                class="mt-2"
            ></v-progress-linear>
            <v-progress-linear
                v-else-if="importProgress > 0 && importProgress < 100"
                :value="importProgress"
                color="primary"
                class="mt-2"
            ></v-progress-linear>
            <div v-if="importStatus" class="idsd-summary-meta mt-1">{{ importStatus }}</div>
        </div>
    `
});
