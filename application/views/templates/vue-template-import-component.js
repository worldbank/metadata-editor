/**
 * Import a template from a JSON file. If its UID is already used, the user can import it with a new UID.
 * v-model: open; emits imported(template) after a successful import.
 */
Vue.component('vue-template-import', {
    props: ['value'],
    data() {
        return {
            dialog_key: 0,
            import_template_file: null,
            import_parse_error: null,
            import_api_error: null,
            import_template_loading: false,
            import_uid_in_use: false,
            import_assign_new_uid: false,
            importJSON: null
        };
    },
    watch: {
        value: function(open) {
            if (open) {
                this.resetImportTemplateDialogState();
            }
        },
        import_template_file: function() {
            this.onImportTemplateFileChange();
        },
        import_assign_new_uid: function() {
            if (this.import_assign_new_uid) {
                this.import_api_error = null;
            }
        }
    },
    methods: {
        getApiErrorMessage: function(error) {
            const data = error && error.response && error.response.data;
            if (typeof data === 'string' && data.trim()) {
                return data;
            }
            if (data && (data.message || data.error)) {
                return data.message || data.error;
            }
            return this.$t('failed');
        },
        resetImportTemplateDialogState: function() {
            this.import_template_file = null;
            this.importJSON = null;
            this.import_parse_error = null;
            this.import_api_error = null;
            this.import_template_loading = false;
            this.import_uid_in_use = false;
            this.import_assign_new_uid = false;
        },
        closeImportTemplateDialog: function() {
            if (this.import_template_loading) {
                return;
            }
            this.$emit('input', false);
            this.dialog_key++;
        },
        onImportTemplateFileChange: function() {
            this.import_parse_error = null;
            this.import_api_error = null;
            this.importJSON = null;
            this.import_uid_in_use = false;
            this.import_assign_new_uid = false;

            if (!this.import_template_file) {
                return;
            }

            const vm = this;
            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    const parsed = JSON.parse(e.target.result);
                    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                        vm.import_parse_error = vm.$t('invalid_file_failed_to_read');
                        return;
                    }
                    vm.importJSON = parsed;
                    vm.preflightImportTemplateUid();
                } catch (err) {
                    vm.import_parse_error = vm.$t('invalid_file_failed_to_read');
                }
            };
            reader.onerror = function() {
                vm.import_parse_error = vm.$t('invalid_file_failed_to_read');
            };
            reader.readAsText(this.import_template_file);
        },
        preflightImportTemplateUid: function() {
            const uid = this.importJSON && this.importJSON.uid;
            if (!uid) {
                this.import_uid_in_use = false;
                this.import_assign_new_uid = false;
                return;
            }
            const vm = this;
            axios.get(CI.site_url + '/api/templates/uid/' + encodeURIComponent(uid))
                .then(function(response) {
                    vm.import_uid_in_use = !!(response.data && response.data.found);
                    if (!vm.import_uid_in_use) {
                        vm.import_assign_new_uid = false;
                    }
                })
                .catch(function() {
                    vm.import_uid_in_use = false;
                    vm.import_assign_new_uid = false;
                });
        },
        isImportTemplateUidConflictError: function(error) {
            if (!error || !error.response) {
                return false;
            }
            const data = error.response.data;
            if (error.response.status === 409) {
                return true;
            }
            if (data && (data.code === 'TEMPLATE_UID_DELETED' || data.code === 'TEMPLATE_UID_ACTIVE')) {
                return true;
            }
            return false;
        },
        resolveImportOnUidConflict: function() {
            if (this.import_uid_in_use && this.import_assign_new_uid) {
                return 'assign_new_uid';
            }
            return 'fail';
        },
        runImportTemplateCreate: function(onUidConflict) {
            const vm = this;
            if (!vm.importJSON) {
                return Promise.reject(new Error('missing payload'));
            }
            const payload = Object.assign({}, vm.importJSON, {
                on_uid_conflict: onUidConflict || 'fail',
            });
            const url = CI.site_url + '/api/templates/create';
            vm.import_template_loading = true;
            vm.import_api_error = null;

            return axios.post(url, payload).then(function(response) {
                return response;
            }).catch(function(error) {
                throw error;
            }).finally(function() {
                vm.import_template_loading = false;
            });
        },
        handleImportTemplateSuccess: function(response) {
            const data = (response && response.data) || {};
            const template = data.template || {};
            EventBus.$emit('onSuccess', data.uid_reassigned && data.original_uid && template.uid
                ? this.$t('import_template_success_new_uid', {original_uid: data.original_uid, new_uid: template.uid})
                : this.$t('imported_successfully'));
            this.closeImportTemplateDialog();
            this.$emit('imported', template);
        },
        importTemplate: function() {
            const vm = this;
            vm.runImportTemplateCreate(vm.resolveImportOnUidConflict())
                .then(function(response) {
                    vm.handleImportTemplateSuccess(response);
                })
                .catch(function(error) {
                    if (vm.isImportTemplateUidConflictError(error)) {
                        vm.import_uid_in_use = true;
                        vm.import_api_error = vm.$t('import_template_uid_conflict_enable_checkbox');
                    } else {
                        vm.import_api_error = vm.getApiErrorMessage(error);
                    }
                    });
        },
    },
    template: `
        <v-dialog :value="value" :key="dialog_key" max-width="540" :persistent="import_template_loading" content-class="page-dialog" @input="closeImportTemplateDialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('import_template') }}</div>
                    <v-btn icon small :disabled="import_template_loading" @click="closeImportTemplateDialog" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <p class="page-dialog-help mt-0">{{ $t('import_template_help') }}</p>
                    <label class="page-dialog-label" for="template-import-file">{{ $t('template_json_file') }}</label>
                    <v-file-input
                        id="template-import-file"
                        v-model="import_template_file"
                        class="page-field"
                        accept=".json,application/json"
                        truncate-length="50"
                        outlined
                        dense
                        hide-details
                        prepend-icon=""
                        prepend-inner-icon="mdi-code-json"
                        :placeholder="$t('select_file')"
                        :disabled="import_template_loading"
                    ></v-file-input>

                    <div v-if="import_parse_error" class="page-dialog-note is-error" role="alert">{{ import_parse_error }}</div>

                    <dl v-if="importJSON && !import_parse_error" class="template-import-summary">
                        <template v-if="importJSON.name"><dt>{{ $t('name') }}</dt><dd dir="auto">{{ importJSON.name }}</dd></template>
                        <template v-if="importJSON.data_type"><dt>{{ $t('project_type') }}</dt><dd>{{ $te(importJSON.data_type) ? $t(importJSON.data_type) : importJSON.data_type }}</dd></template>
                        <template v-if="importJSON.lang"><dt>{{ $t('language') }}</dt><dd>{{ String(importJSON.lang).toUpperCase() }}</dd></template>
                        <template v-if="importJSON.uid"><dt>{{ $t('template_uid') }}</dt><dd class="template-dialog-uid">{{ importJSON.uid }}</dd></template>
                    </dl>

                    <div v-if="importJSON && importJSON.uid && import_uid_in_use && !import_parse_error" class="page-dialog-note is-warning">
                        <div>{{ $t('import_template_uid_in_use_warning') }}</div>
                        <label class="template-import-option">
                            <input type="checkbox" v-model="import_assign_new_uid" :disabled="import_template_loading">
                            {{ $t('import_template_assign_new_uid_checkbox') }}
                        </label>
                    </div>

                    <div v-if="import_api_error" class="page-dialog-note is-error" role="alert">{{ import_api_error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="import_template_loading" @click="closeImportTemplateDialog">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn" color="primary" depressed small :loading="import_template_loading"
                        :disabled="!importJSON || !!import_parse_error || (import_uid_in_use && !import_assign_new_uid)" @click="importTemplate">{{ $t('import') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
