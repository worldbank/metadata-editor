/**
 * Generate or regenerate a dat/micro external resource (full page).
 */
const VueExternalResourcesGenerateMicrodata = Vue.component('external-resources-generate-microdata', {
    props: {
        resource_id: { type: [Number, String], default: null }
    },
    data() {
        return {
            export_format: 'dta',
            stata_version: 14,
            stata_version_options: [8, 9, 10, 11, 12, 13, 14, 15].map(v => ({ value: v, label: 'Stata ' + v })),
            available_formats: [
                { value: 'csv', label: 'CSV' },
                { value: 'dta', label: 'Stata (DTA)' },
                { value: 'sav', label: 'SPSS (SAV)' },
                { value: 'json', label: 'JSON' },
                { value: 'xpt', label: 'SAS (XPT)' }
            ],
            selected_file_ids: [],
            file_modes: {},
            zip_option: true,
            overwrite: false,
            refresh_description: false,
            state: 'config',
            progress_message: '',
            error_message: null,
            info_message: null,
            exists_resource: null,
            result: null,
            prefill_loaded: false
        };
    },
    created() {
        this.initializeForm();
    },
    mounted() {
        if (!this.dataFiles.length && this.projectId) {
            this.$store.dispatch('loadDataFiles', { dataset_id: this.projectId });
        }
    },
    watch: {
        resource_id() {
            this.initializeForm();
        },
        dataFiles() {
            this.syncSelectedWithAvailableFiles();
            this.syncFileModes();
        },
        selected_file_ids() {
            this.applyZipDefaultForSelection();
            this.syncFileModes();
        },
        export_format() {
            this.syncFileModes();
        },
        stata_version() {
            this.syncFileModes();
        }
    },
    computed: {
        projectId() {
            return this.$store.state.project_id;
        },
        dataFiles() {
            return this.$store.state.data_files || [];
        },
        isRegenerate() {
            return this.resource_id !== null && this.resource_id !== '' && Number(this.resource_id) > 0;
        },
        pageTitle() {
            return this.isRegenerate
                ? (this.$t('regenerate_microdata_resource') || 'Regenerate microdata resource')
                : (this.$t('generate_microdata_resource') || 'Generate microdata resource');
        },
        isProjectEditable() {
            return this.$store.getters.getUserHasEditAccess;
        },
        allFilesSelected() {
            return this.dataFiles.length > 0
                && this.selected_file_ids.length === this.dataFiles.length;
        },
        someFilesSelected() {
            return this.selected_file_ids.length > 0
                && this.selected_file_ids.length < this.dataFiles.length;
        },
        multipleFilesSelected() {
            return this.selected_file_ids.length > 1;
        },
        zipRequired() {
            return this.multipleFilesSelected;
        },
        effectiveZip() {
            return this.zipRequired || this.zip_option;
        },
        showZipOption() {
            return this.selected_file_ids.length > 0;
        },
        zipCheckboxLabel() {
            if (this.zipRequired) {
                return this.$t('batch_export_zip_option') || 'Zip all exported files into a single ZIP';
            }
            return this.$t('microdata_zip_single_recommended') || 'Zip exported file (recommended)';
        },
        generateOnlyFormat() {
            return this.export_format === 'json' || this.export_format === 'xpt';
        }
    },
    methods: {
        initializeForm() {
            this.state = 'config';
            this.progress_message = '';
            this.error_message = null;
            this.info_message = null;
            this.exists_resource = null;
            this.result = null;
            this.export_format = 'dta';
            this.stata_version = 14;
            this.zip_option = true;
            this.overwrite = false;
            this.refresh_description = !!this.isRegenerate;
            this.file_modes = {};
            this.selected_file_ids = this.dataFiles.map(f => f.file_id);
            this.prefill_loaded = false;

            if (this.isRegenerate) {
                this.loadRegeneratePrefill();
            } else {
                this.syncFileModes();
            }
        },
        loadRegeneratePrefill() {
            const vm = this;
            const url = CI.base_url + '/api/resources/microdata_status/' + this.projectId;
            axios.get(url)
                .then(function(response) {
                    if (!response.data || response.data.status !== 'success') {
                        vm.syncFileModes();
                        return;
                    }
                    const entry = (response.data.microdata_resources || []).find(function(row) {
                        return row.resource && String(row.resource.id) === String(vm.resource_id);
                    });
                    if (!entry) {
                        vm.syncFileModes();
                        return;
                    }
                    if (entry.export_format) {
                        vm.export_format = entry.export_format;
                    }
                    if (entry.export_version != null && entry.export_version !== '') {
                        vm.stata_version = Number(entry.export_version) || 14;
                    }
                    const fileIds = [];
                    const modes = {};
                    (entry.links || []).forEach(function(link) {
                        if (link.link_type === 'generated' && link.file_id) {
                            fileIds.push(link.file_id);
                            if (link.source_mode === 'original' || link.source_mode === 'generate') {
                                modes[link.file_id] = link.source_mode;
                            }
                        }
                    });
                    if (fileIds.length > 0) {
                        vm.selected_file_ids = fileIds;
                    }
                    vm.file_modes = modes;
                    vm.syncFileModes();
                    vm.prefill_loaded = true;
                })
                .catch(function() {
                    vm.syncFileModes();
                    vm.prefill_loaded = true;
                });
        },
        stataVersionFromRelease(release) {
            const map = {
                104: 8, 105: 9, 108: 10, 114: 11, 115: 12,
                117: 13, 118: 14, 119: 15, 120: 16, 121: 17, 122: 18, 123: 19
            };
            const n = parseInt(release, 10);
            if (isNaN(n)) {
                return null;
            }
            if (n <= 30) {
                return n;
            }
            return map[n] || null;
        },
        sourceExtOnDisk(file) {
            if (!file) {
                return null;
            }
            const fmt = (file.source_format || '').toLowerCase();
            if (file.file_info && file.file_info.original && file.file_info.original.file_exists && file.file_info.original.filename) {
                const name = String(file.file_info.original.filename).toLowerCase();
                if (name.endsWith('.dta')) {
                    return 'dta';
                }
                if (name.endsWith('.sav')) {
                    return 'sav';
                }
            }
            if ((fmt === 'dta' || fmt === 'sav') && (file.source_status === 'present' || file.source_status === 'unknown')) {
                return fmt;
            }
            return null;
        },
        originalFormatLabel(file) {
            if (!file) {
                return '—';
            }
            const ext = this.sourceExtOnDisk(file);
            const fmt = (file.source_format || ext || '').toLowerCase();
            if (fmt === 'dta') {
                const ver = this.stataVersionFromRelease(file.source_format_version);
                if (ver) {
                    return 'Stata ' + ver;
                }
                return 'Stata';
            }
            if (fmt === 'sav') {
                if (file.source_format_version) {
                    return 'SPSS ' + file.source_format_version;
                }
                return 'SPSS';
            }
            if (this.hasWorkingCsv(file)) {
                return 'CSV';
            }
            return '—';
        },
        originalSizeLabel(file) {
            if (!file || !file.file_info) {
                return '';
            }
            if (file.file_info.original && file.file_info.original.file_exists && file.file_info.original.file_size) {
                const ext = this.sourceExtOnDisk(file);
                if (ext === 'dta' || ext === 'sav') {
                    return file.file_info.original.file_size;
                }
            }
            if (this.export_format === 'csv' && file.file_info.csv && file.file_info.csv.file_exists && file.file_info.csv.file_size) {
                return file.file_info.csv.file_size;
            }
            return '';
        },
        hasWorkingCsv(file) {
            return !!(file && file.file_info && file.file_info.csv && file.file_info.csv.file_exists);
        },
        canUseOriginal(file) {
            if (!file || this.generateOnlyFormat) {
                return false;
            }
            if (this.export_format === 'csv') {
                return this.hasWorkingCsv(file);
            }
            const ext = this.sourceExtOnDisk(file);
            return ext === this.export_format;
        },
        versionMismatch(file) {
            if (!file || this.export_format !== 'dta' || !this.canUseOriginal(file)) {
                return false;
            }
            const originalVer = this.stataVersionFromRelease(file.source_format_version);
            if (originalVer === null) {
                return false;
            }
            return Number(originalVer) !== Number(this.stata_version);
        },
        outputFormatLabel() {
            if (this.export_format === 'dta') {
                return 'Stata ' + this.stata_version;
            }
            const found = this.available_formats.find(f => f.value === this.export_format);
            return found ? found.label : String(this.export_format).toUpperCase();
        },
        defaultFileMode() {
            return 'generate';
        },
        syncFileModes() {
            const modes = Object.assign({}, this.file_modes);
            const vm = this;
            this.dataFiles.forEach(function(file) {
                const fid = file.file_id;
                if (vm.selected_file_ids.indexOf(fid) === -1) {
                    return;
                }
                if (!modes[fid] || !vm.canUseOriginal(file)) {
                    modes[fid] = vm.defaultFileMode();
                } else if (modes[fid] === 'original' && !vm.canUseOriginal(file)) {
                    modes[fid] = 'generate';
                }
            });
            this.file_modes = modes;
        },
        setFileMode(fileId, mode) {
            this.$set(this.file_modes, fileId, mode);
        },
        publishSourceOptionLabel(file, mode) {
            if (mode === 'original') {
                return (this.$t('microdata_option_original') || 'Original') + ' (' + this.originalFormatLabel(file) + ')';
            }
            if (this.generateOnlyFormat) {
                return this.$t('microdata_generate_only_format') || 'Will be generated from CSV';
            }
            return (this.$t('microdata_option_from_csv') || 'From CSV') + ' (' + this.outputFormatLabel() + ')';
        },
        publishSourceOptions(file) {
            return [
                { value: 'generate', label: this.publishSourceOptionLabel(file, 'generate') },
                { value: 'original', label: this.publishSourceOptionLabel(file, 'original') }
            ];
        },
        cancel() {
            if (this.state === 'running') {
                return;
            }
            router.push('/external-resources');
        },
        goToResource() {
            if (this.result && this.result.resource_id) {
                router.push('/external-resources/' + this.result.resource_id);
                return;
            }
            if (this.result && this.result.resource && this.result.resource.id) {
                router.push('/external-resources/' + this.result.resource.id);
                return;
            }
            router.push('/external-resources');
        },
        goToExistingResource() {
            if (this.exists_resource && this.exists_resource.id) {
                router.push('/external-resources/' + this.exists_resource.id);
            }
        },
        syncSelectedWithAvailableFiles() {
            const available = this.dataFiles.map(f => f.file_id);
            this.selected_file_ids = this.selected_file_ids.filter(function(id) {
                return available.indexOf(id) !== -1;
            });
            if (this.selected_file_ids.length === 0 && available.length > 0 && !this.isRegenerate) {
                this.selected_file_ids = available.slice();
            }
        },
        toggleSelectAllFiles() {
            if (this.allFilesSelected) {
                this.selected_file_ids = [];
            } else {
                this.selected_file_ids = this.dataFiles.map(f => f.file_id);
            }
        },
        applyZipDefaultForSelection() {
            if (this.zipRequired) {
                this.zip_option = true;
            }
        },
        async startGenerate() {
            if (!this.isProjectEditable) {
                return;
            }
            if (this.dataFiles.length === 0) {
                this.error_message = this.$t('microdata_no_data_files') || 'No data files in this project.';
                return;
            }

            const file_ids = this.selected_file_ids.filter(Boolean);

            if (!file_ids || file_ids.length === 0) {
                this.error_message = this.$t('microdata_select_at_least_one_file') || 'Select at least one data file.';
                return;
            }

            const file_modes = {};
            const vm = this;
            file_ids.forEach(function(fid) {
                file_modes[fid] = vm.file_modes[fid] || 'generate';
            });

            const payload = {
                export_format: this.export_format,
                zip: this.effectiveZip,
                max_wait_seconds: 900,
                file_ids: file_ids,
                file_modes: file_modes
            };

            if (this.export_format === 'dta') {
                payload.export_version = this.stata_version;
            }
            if (!this.isRegenerate && this.overwrite) {
                payload.overwrite = true;
            }
            if (this.isRegenerate && this.refresh_description) {
                payload.refresh_description = true;
            }

            this.state = 'running';
            this.error_message = null;
            this.info_message = null;
            this.exists_resource = null;
            this.progress_message = this.$t('microdata_generating') || 'Exporting data files and creating resource…';

            const url = this.isRegenerate
                ? CI.base_url + '/api/resources/regenerate/' + this.projectId + '/' + this.resource_id
                : CI.base_url + '/api/resources/generate_microdata/' + this.projectId;

            try {
                const response = await axios.post(url, payload);
                const data = response.data || {};

                if (data.status === 'failed') {
                    throw new Error(data.message || 'Generation failed');
                }

                if (data.status === 'exists') {
                    this.state = 'config';
                    this.exists_resource = data.resource || null;
                    this.info_message = this.$t('microdata_resource_exists_hint') || (
                        (data.message || this.$t('microdata_resource_exists'))
                        + ' '
                        + (this.$t('microdata_resource_exists_action') || 'Select another format, or check Replace existing resource for this format.')
                    );
                    return;
                }

                this.state = 'done';
                this.result = data;
                this.progress_message = this.$t('microdata_generate_success') || 'Microdata resource created successfully.';
                await this.$store.dispatch('loadExternalResources', { dataset_id: this.projectId });
            } catch (e) {
                this.state = 'config';
                this.error_message = (e.response && e.response.data && e.response.data.message)
                    ? e.response.data.message
                    : (e.message || 'Generation failed');
            }
        }
    },
    template: `
        <div class="external-resources-generate-microdata container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                        <v-btn v-if="state !== 'running'" outlined small class="page-btn page-btn-icon" @click="cancel" :title="$t('Back')">
                            <v-icon small>mdi-arrow-left</v-icon>
                        </v-btn>
                        <div style="min-width: 0;">
                            <h1 class="page-card-title">{{ pageTitle }}</h1>
                            <div class="page-card-sub">{{ $t('microdata_generate_page_description') }}</div>
                        </div>
                    </div>
                </div>

                <div class="pa-5">
                    <v-alert v-if="dataFiles.length === 0" type="warning" dense text class="mb-0">
                        {{ $t('microdata_no_data_files') || 'No data files in this project.' }}
                    </v-alert>

                    <template v-if="state === 'config' && dataFiles.length > 0">
                        <v-alert v-if="info_message" type="info" dense text class="mb-4">
                            <div>{{ info_message }}</div>
                            <v-btn
                                v-if="exists_resource && exists_resource.id"
                                outlined
                                small
                                class="page-btn mt-2"
                                @click="goToExistingResource"
                            >{{ $t('view_existing_resource') || 'View existing resource' }}</v-btn>
                        </v-alert>
                        <v-alert v-if="error_message" type="error" dense text class="mb-4">{{ error_message }}</v-alert>

                        <div class="d-flex flex-wrap align-start" style="gap: 16px;">
                            <div style="min-width: 200px; flex: 1; max-width: 300px;">
                                <label class="pissues-field-label">{{ $t('microdata_output_format') || 'Output format' }}</label>
                                <v-select
                                    v-model="export_format"
                                    :items="available_formats"
                                    item-text="label"
                                    item-value="value"
                                    :disabled="!isProjectEditable"
                                    outlined
                                    dense
                                    hide-details
                                    class="page-field"
                                ></v-select>
                            </div>
                            <div v-if="export_format === 'dta'" style="min-width: 140px; max-width: 180px;">
                                <label class="pissues-field-label">{{ $t('stata_version') || 'Stata version' }}</label>
                                <v-select
                                    v-model="stata_version"
                                    :items="stata_version_options"
                                    item-text="label"
                                    item-value="value"
                                    :disabled="!isProjectEditable"
                                    outlined
                                    dense
                                    hide-details
                                    class="page-field"
                                ></v-select>
                            </div>
                        </div>
                        <div class="page-card-sub mt-2 mb-4">
                            {{ $t('microdata_output_format_hint') }}
                        </div>

                        <div class="d-flex align-center mb-2">
                            <label class="pissues-field-label mb-0">
                                {{ $t('microdata_data_files') || 'Data files' }}
                            </label>
                            <span class="data-explorer-range ml-2">
                                ({{ selected_file_ids.length }} / {{ dataFiles.length }} {{ $t('selected') || 'selected' }})
                            </span>
                        </div>

                        <v-simple-table fixed-header class="idsd-data-table er-gen-table mb-4">
                            <template v-slot:default>
                                <thead>
                                    <tr>
                                        <th class="text-left" style="width: 90px;">{{ $t('id') || 'ID' }}</th>
                                        <th class="text-left" style="width: 44px;">
                                            <v-checkbox
                                                :value="allFilesSelected"
                                                :indeterminate="someFilesSelected"
                                                @change="toggleSelectAllFiles"
                                                :disabled="!isProjectEditable"
                                                color="primary"
                                                hide-details dense class="ma-0 pa-0"
                                            ></v-checkbox>
                                        </th>
                                        <th class="text-left">{{ $t('file') || 'File' }}</th>
                                        <th class="text-left">{{ $t('microdata_original_column') || 'Original' }}</th>
                                        <th class="text-left">{{ $t('microdata_options') || 'Options' }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="file in dataFiles" :key="file.file_id">
                                        <td class="text-no-wrap"><code class="schemas-code">{{ file.file_id }}</code></td>
                                        <td>
                                            <v-checkbox
                                                v-model="selected_file_ids"
                                                :value="file.file_id"
                                                :disabled="!isProjectEditable"
                                                color="primary"
                                                hide-details dense class="ma-0 pa-0"
                                            ></v-checkbox>
                                        </td>
                                        <td>{{ file.file_name || file.file_id }}</td>
                                        <td class="text-no-wrap">
                                            <div>{{ originalFormatLabel(file) }}</div>
                                            <div v-if="originalSizeLabel(file)" class="text-caption text--secondary">{{ originalSizeLabel(file) }}</div>
                                        </td>
                                        <td style="min-width: 190px;">
                                            <template v-if="selected_file_ids.indexOf(file.file_id) === -1">
                                                <span class="text--secondary">—</span>
                                            </template>
                                            <template v-else-if="canUseOriginal(file) && !generateOnlyFormat">
                                                <select
                                                    class="form-control er-gen-select"
                                                    :value="file_modes[file.file_id] || 'generate'"
                                                    @change="setFileMode(file.file_id, $event.target.value)"
                                                    :disabled="!isProjectEditable"
                                                >
                                                    <option
                                                        v-for="opt in publishSourceOptions(file)"
                                                        :key="opt.value"
                                                        :value="opt.value"
                                                    >{{ opt.label }}</option>
                                                </select>
                                                <div v-if="versionMismatch(file) && file_modes[file.file_id] === 'original'" class="er-gen-warn mt-1">
                                                    {{ $t('microdata_version_mismatch') }}
                                                </div>
                                            </template>
                                        </td>
                                    </tr>
                                </tbody>
                            </template>
                        </v-simple-table>

                        <v-checkbox
                            v-if="showZipOption"
                            v-model="zip_option"
                            :label="zipCheckboxLabel"
                            :disabled="!isProjectEditable || zipRequired"
                            color="primary"
                            hide-details dense class="mt-0 mb-2 er-gen-check"
                        ></v-checkbox>

                        <v-checkbox
                            v-if="!isRegenerate"
                            v-model="overwrite"
                            :label="$t('microdata_overwrite_existing') || 'Replace existing resource for this format'"
                            :disabled="!isProjectEditable"
                            color="primary"
                            hide-details dense class="mt-0 mb-2 er-gen-check"
                        ></v-checkbox>

                        <v-checkbox
                            v-if="isRegenerate"
                            v-model="refresh_description"
                            :label="$t('microdata_refresh_description') || 'Refresh description from data files'"
                            :disabled="!isProjectEditable"
                            color="primary"
                            hide-details dense class="mt-0 mb-0 er-gen-check"
                        ></v-checkbox>
                    </template>

                    <template v-if="state === 'running'">
                        <div class="er-gen-running">
                            <v-progress-circular indeterminate color="primary" size="40" width="3" class="mb-3"></v-progress-circular>
                            <div class="pissues-body-title">{{ progress_message }}</div>
                            <div class="page-card-sub mt-1">{{ $t('microdata_generate_wait') || 'This may take several minutes.' }}</div>
                        </div>
                    </template>

                    <template v-if="state === 'done'">
                        <v-alert :type="result && result.status === 'exists' ? 'info' : 'success'" dense text class="mb-4">
                            {{ progress_message }}
                        </v-alert>
                        <div v-if="result && result.resource" class="ir-stat">
                            <div class="ir-meta-value font-weight-medium">{{ result.resource.title }}</div>
                            <div v-if="result.resource.filename" class="mt-1">
                                <code class="schemas-code">{{ result.resource.filename }}</code>
                            </div>
                        </div>
                    </template>
                </div>

                <div v-if="state === 'config' && dataFiles.length > 0" class="pissues-form-actions">
                    <v-btn outlined small class="page-btn" @click="cancel">{{ $t('cancel') }}</v-btn>
                    <v-btn
                        color="primary"
                        small
                        depressed
                        class="page-btn page-btn-primary"
                        :disabled="!isProjectEditable || dataFiles.length === 0"
                        @click="startGenerate"
                    >
                        {{ isRegenerate ? ($t('regenerate') || 'Regenerate') : ($t('generate') || 'Generate') }}
                    </v-btn>
                </div>

                <div v-if="state === 'done'" class="pissues-form-actions">
                    <v-btn outlined small class="page-btn" @click="cancel">{{ $t('back_to_list') || 'Back to list' }}</v-btn>
                    <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="goToResource">
                        {{ $t('view_resource') || 'View resource' }}
                    </v-btn>
                </div>
            </v-card>
        </div>
    `
});
