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
            const template = (response && response.data && response.data.template) || {};
            EventBus.$emit('onSuccess', this.$t('imported_successfully'));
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
        <v-dialog
          :value="value"
          width="520"
          :key="dialog_key"
          :persistent="import_template_loading"
          @input="closeImportTemplateDialog"
        >
          <v-card class="import-template-dialog">
            <v-card-title class="text-h6 grey lighten-3 py-3">
              {{$t('import_template')}}
            </v-card-title>

            <v-card-text class="pb-2">
              <div class="mb-3">
                <div class="import-template-field-label">{{$t('select_file')}} (JSON)</div>
                <v-file-input
                  accept=".json,application/json"
                  label=""
                  truncate-length="50"
                  dense
                  outlined
                  hide-details
                  v-model="import_template_file"
                  prepend-icon=""
                  prepend-inner-icon="mdi-file-upload"
                  :disabled="import_template_loading"
                ></v-file-input>
              </div>

              <v-alert
                v-if="import_parse_error"
                type="error"
                dense
                outlined
                text
                color="error"
                icon="mdi-alert-circle-outline"
                class="mb-3 import-template-error-alert"
              >
                {{import_parse_error}}
              </v-alert>

              <div
                v-if="importJSON && !import_parse_error"
                class="import-template-summary mb-3"
              >
                <div v-if="importJSON.name"><strong>{{$t('name')}}:</strong> {{importJSON.name}}</div>
                <div v-if="importJSON.data_type"><strong>{{$t('data_type')}}:</strong> {{importJSON.data_type}}</div>
                <div v-if="importJSON.uid"><strong>{{$t('template_uid')}}:</strong> {{importJSON.uid}}</div>
              </div>

              <div
                v-if="importJSON && importJSON.uid && import_uid_in_use && !import_parse_error"
                class="import-template-uid-options mb-2"
              >
                <div class="import-template-uid-warning">
                  <v-icon small>mdi-alert-circle-outline</v-icon>
                  <span class="import-template-uid-warning-text">{{$t('import_template_uid_in_use_warning')}}</span>
                </div>

                <v-checkbox
                  v-model="import_assign_new_uid"
                  :disabled="import_template_loading"
                  hide-details
                  color="primary"
                  class="import-template-uid-checkbox ml-1"
                  :label="$t('import_template_assign_new_uid_checkbox')"
                ></v-checkbox>
              </div>

              <v-alert
                v-if="import_api_error"
                type="error"
                dense
                outlined
                text
                color="error"
                icon="mdi-alert-circle-outline"
                class="mt-2 import-template-error-alert"
              >
                {{import_api_error}}
              </v-alert>
            </v-card-text>

            <v-divider></v-divider>

            <v-card-actions class="px-4 py-3">
              <v-spacer></v-spacer>
              <v-btn color="grey darken-1" text @click="closeImportTemplateDialog" :disabled="import_template_loading">
                {{$t('cancel')}}
              </v-btn>
              <v-btn color="primary" depressed @click="importTemplate" :loading="import_template_loading" :disabled="!importJSON || import_template_loading || !!import_parse_error">
                {{$t('import')}}
              </v-btn>
            </v-card-actions>
          </v-card>
        </v-dialog>
    `
});
