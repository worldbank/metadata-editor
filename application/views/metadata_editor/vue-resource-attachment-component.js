/**
 * Resource attachment: the one place to set an external resource's file or link (resource.filename).
 *
 *   <resource-attachment v-model="resource.filename" :project-id="ProjectID" :resource-id="resource.id"
 *       :disabled="..." @pending="attachment_pending = $event"></resource-attachment>
 *
 * Two ways to set it: upload a file (stored in the project's documentation folder) or a link.
 * Microdata resources also pick related data files, in microdata-resource-datafile-links.
 * The value only changes when an upload finishes, the link is edited or the user detaches;
 * switching between the two only changes which one is shown.
 * Emits "pending" (true while a selected file is not uploaded yet), so the page can hold Save.
 */
Vue.component('resource-attachment', {
    props: {
        value: { type: String, default: '' },
        projectId: { type: [String, Number], required: true },
        resourceId: { type: [String, Number], default: null },
        disabled: { type: Boolean, default: false }
    },
    data: function () {
        return {
            mode: '',
            link: '',
            files: [],
            files_loaded: false,
            upload_selected: false,
            upload_in_progress: false,
            upload_replaces: false,
            emitted: null
        };
    },
    watch: {
        value: {
            handler: function (val) {
                // values this component sent itself (e.g. a link being typed) must not switch the view
                if (val === this.emitted) {
                    return;
                }
                this.syncFromValue(val);
            },
            immediate: true
        },
        pending: function (val) {
            this.$emit('pending', val);
        },
        resourceId: function () {
            this.emitted = null;
            this.syncFromValue(this.value);
        }
    },
    created: function () {
        this.loadFiles();
    },
    computed: {
        isLink: function () {
            return this.isUrl(this.value);
        },
        pending: function () {
            return this.upload_selected || this.upload_in_progress;
        },
        // project files in documentation/, as paths relative to that folder (what resource.filename stores)
        documentationFiles: function () {
            return this.files
                .filter(function (f) {
                    return !f.is_dir && (f.dir_path === 'documentation' || f.dir_path.indexOf('documentation/') === 0);
                })
                .map(function (f) {
                    const sub = f.dir_path === 'documentation' ? '' : f.dir_path.substring('documentation/'.length) + '/';
                    return { path: sub + f.name, size_human: f.size_human, timestamp: f.timestamp };
                })
                .sort(function (a, b) {
                    return a.path.localeCompare(b.path);
                });
        },
        selectedFile: function () {
            const vm = this;
            if (!vm.value || vm.isLink) {
                return null;
            }
            return vm.documentationFiles.find(function (f) { return f.path === vm.value; }) || null;
        },
        fileMissing: function () {
            return this.files_loaded && !!this.value && !this.isLink && !this.selectedFile;
        },
        // other resources of this project that point at the same file
        usedByOtherResources: function () {
            const vm = this;
            const resources = (vm.$store && vm.$store.state.external_resources) || [];
            return resources.some(function (r) {
                return r && r.filename === vm.value && String(r.id) !== String(vm.resourceId);
            });
        }
    },
    methods: {
        isUrl: function (text) {
            if (!text) {
                return false;
            }
            try {
                const url = new URL(text);
                return url.protocol === 'http:' || url.protocol === 'https:';
            } catch (e) {
                return false;
            }
        },
        syncFromValue: function (val) {
            if (this.isUrl(val)) {
                this.mode = 'link';
                this.link = val;
            } else {
                this.mode = 'upload';
            }
        },
        loadFiles: function () {
            const vm = this;
            return axios.get(CI.base_url + '/api/files/' + vm.projectId)
                .then(function (response) {
                    vm.files = (response.data && response.data.files) || [];
                })
                .catch(function () {
                    vm.files = [];
                })
                .then(function () {
                    vm.files_loaded = true;
                });
        },
        formatDate: function (iso) {
            if (!iso) {
                return '';
            }
            const d = new Date(iso);
            return isNaN(d) ? '' : d.toLocaleDateString();
        },
        setValue: function (val) {
            this.emitted = val;
            this.$emit('input', val);
        },
        onLinkInput: function (text) {
            this.link = text;
            this.setValue((text || '').trim());
        },
        onFileSelected: function (event) {
            const file = event && (event.file || event);
            if (!(file instanceof File)) {
                this.onFileCleared();
                return;
            }
            this.upload_selected = true;
            this.upload_replaces = this.documentationFiles.some(function (f) { return f.path === file.name; });
        },
        onFileCleared: function () {
            this.upload_selected = false;
            this.upload_in_progress = false;
            this.upload_replaces = false;
        },
        onUploadProgress: function () {
            this.upload_in_progress = true;
        },
        onUploadComplete: function (event) {
            const vm = this;
            vm.upload_selected = false;
            vm.upload_in_progress = false;
            vm.upload_replaces = false;
            vm.loadFiles().then(function () {
                vm.setValue(event.filename);
                if (vm.$refs.upload) {
                    vm.$refs.upload.clearFile();
                }
            });
        },
        onUploadError: function (event) {
            this.upload_in_progress = false;
            alert(this.$t('failed_to_upload_file') + ': ' + ((event && event.message) || this.$t('unknown_error')));
        },
        detach: function () {
            const vm = this;
            if (vm.isLink || vm.fileMissing || vm.usedByOtherResources) {
                vm.link = '';
                vm.setValue('');
                return;
            }
            PageConfirm.askWithOption({
                title: vm.$t('detach_file'),
                message: vm.$t('confirm_detach_file', { file: vm.value }),
                optionLabel: vm.$t('also_delete_project_file'),
                confirmLabel: vm.$t('detach'),
                danger: false
            }).then(function (result) {
                if (!result.confirmed) {
                    return;
                }
                const path = vm.value;
                vm.setValue('');
                if (result.checked) {
                    vm.deleteProjectFile(path);
                }
            });
        },
        deleteProjectFile: function (path) {
            const vm = this;
            const formData = new FormData();
            formData.append('file', 'documentation/' + path);
            axios.post(CI.base_url + '/api/files/delete/' + vm.projectId, formData)
                .then(function () {
                    vm.loadFiles();
                })
                .catch(function () {
                    alert(vm.$t('failed_to_delete_file'));
                });
        }
    },
    template: `
        <v-card outlined class="mt-4 sub-card attachment-card">
            <v-card-title class="sub-card-title">{{ $t('resource_attachment') }}</v-card-title>
            <v-card-text>

                <div class="attachment-current">
                    <template v-if="value">
                        <v-icon small class="attachment-current-icon">{{ isLink ? 'mdi-link-variant' : 'mdi-file-document-outline' }}</v-icon>
                        <a v-if="isLink" :href="value" target="_blank" rel="noopener">{{ value }}</a>
                        <span v-else>{{ value }}</span>
                        <span v-if="selectedFile" class="attachment-meta">{{ selectedFile.size_human }} · {{ formatDate(selectedFile.timestamp) }}</span>
                        <button v-if="!disabled" type="button" class="attachment-remove" @click="detach">{{ $t('detach') }}</button>
                    </template>
                    <span v-else class="attachment-empty">{{ $t('no_file_attached') }}</span>
                </div>

                <div v-if="fileMissing" class="attachment-warning">
                    <v-icon small>mdi-alert-outline</v-icon>
                    {{ $t('attachment_file_missing', { file: value }) }}
                </div>

                <v-btn-toggle v-model="mode" mandatory dense class="attachment-modes">
                    <v-btn value="upload" small :disabled="disabled">
                        <v-icon small left>mdi-upload</v-icon>{{ $t('upload_file') }}
                    </v-btn>
                    <v-btn value="link" small :disabled="disabled">
                        <v-icon small left>mdi-link-variant</v-icon>{{ $t('link') }}
                    </v-btn>
                </v-btn-toggle>

                <div v-show="mode === 'upload'" class="attachment-pane">
                    <resumable-file-upload
                        ref="upload"
                        :project-id="projectId"
                        file-type="documentation"
                        :disabled="disabled"
                        @file-selected="onFileSelected"
                        @file-cleared="onFileCleared"
                        @upload-cancelled="onFileCleared"
                        @upload-progress="onUploadProgress"
                        @upload-complete="onUploadComplete"
                        @upload-error="onUploadError"
                    ></resumable-file-upload>
                    <div v-if="upload_replaces" class="attachment-pending">{{ $t('upload_replaces_file') }}</div>
                    <div v-else-if="upload_selected && !upload_in_progress" class="attachment-pending">{{ $t('file_selected_but_not_uploaded') }}</div>
                </div>

                <div v-show="mode === 'link'" class="attachment-pane">
                    <v-text-field
                        :value="link"
                        :disabled="disabled"
                        :placeholder="'https://'"
                        :error-messages="link && !isUrl(link) ? [$t('link_must_start_with_http')] : []"
                        prepend-inner-icon="mdi-link-variant"
                        outlined
                        dense
                        @input="onLinkInput"
                    ></v-text-field>
                </div>

            </v-card-text>
        </v-card>
    `
});
