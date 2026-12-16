/// datafile add/edit form
const VueDatafileEdit= Vue.component('datafile-edit', {
    data: function () {    
        return {
            form_local: {},
            is_dirty: false,
            is_loading: true,
            save_error: '',
            is_saving: false,
            is_deleting: false,
            load_error: '',
            dialog_replace: false
        }
    },
    mounted: function () {
        window.onbeforeunload = function () {
            if (this.is_dirty) {
                return "You have unsaved changes. Are you sure you want to leave?";
            }
        }.bind(this);
        
        this.loadFile();
    },
    beforeRouteLeave(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    beforeRouteUpdate(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    watch: {
        form_local: {
            handler: function (newVal, oldVal) {                
                if (this.is_loading){return;}
                if (!oldVal.file_id){return;}                
                this.is_dirty=true;
            },
            deep: true
        },
    },
    methods:{
        // resolves true when the user may leave the page
        showUnsavedMessage: function(){
            if (this.is_dirty){
                return PageConfirm.leaveUnsaved(this);
            }
            return Promise.resolve(true);
        },
        saveForm: function (){    
            this.saveFile();
        },
        saveErrorMessage: function(error){
            if (error && error.response && error.response.data) {
                if (error.response.data.message) {
                    return error.response.data.message;
                }
                if (error.response.data.status === 'failed' && typeof error.response.data === 'object') {
                    return JSON.stringify(error.response.data);
                }
            }
            if (error && error.message) {
                return error.message;
            }
            return this.$t('failed') || 'Save failed';
        },
        cancelForm: function (){
            const vm = this;
            vm.showUnsavedMessage().then(function(ok){
                if (!ok){
                    return;
                }
                vm.is_dirty=false;
                router.push('/datafiles/');
            });
        },
        fetchFile: function(){
            let url=CI.base_url + '/api/datafiles/'+ this.ProjectID + '/' + this.ActiveDatafileIndex;
            return axios.get(url).then(function(response){
                if (!response.data || !response.data.datafile) {
                    throw new Error(response.data && response.data.message ? response.data.message : '');
                }
                return response.data.datafile;
            });
        },
        loadFile: function(){
            const vm=this;
            vm.is_loading=true;
            vm.load_error='';
            vm.fetchFile().then(function(datafile){
                vm.form_local=datafile;
            })
            .catch(function(error){
                vm.load_error = vm.saveErrorMessage(error);
            })
            .finally(function(){
                vm.is_loading=false;
            });
        },
        // after a replace, update the file facts but keep unsaved edits to the description fields
        refreshFileFacts: function(){
            const vm=this;
            const editable=vm.descriptionFields.map(function(f){ return f.key; });
            vm.save_error='';
            return vm.fetchFile().then(function(datafile){
                // checked here, not before the request: the user can keep typing while it runs
                const was_dirty=vm.is_dirty;
                Object.keys(datafile).forEach(function(key){
                    if (editable.indexOf(key) === -1) {
                        vm.$set(vm.form_local, key, datafile[key]);
                    }
                });
                vm.$nextTick(function(){
                    vm.is_dirty=was_dirty;
                });
            })
            .catch(function(error){
                vm.save_error = vm.$t('datafile_refresh_failed') + ': ' + vm.saveErrorMessage(error);
            });
        },
        onFileReplaced: function(){
            this.$store.dispatch('loadDataFiles',{dataset_id:this.ProjectID});
            this.refreshFileFacts();
        },
        deleteFile: async function(){
            const vm=this;
            const confirmed = await PageConfirm.ask({
                title: vm.$t('delete_data_file'),
                message: vm.$t('confirm_delete_data_file', {file: vm.form_local.file_name || vm.form_local.file_id}),
                confirmLabel: vm.$t('delete'),
                danger: true
            });
            if (!confirmed) {
                return;
            }
            vm.is_deleting=true;
            vm.save_error='';
            try {
                await axios.post(CI.base_url + '/api/datafiles/delete/' + vm.ProjectID + '/' + vm.form_local.file_id, {});
                vm.$store.dispatch('loadDataFiles',{dataset_id:vm.ProjectID});
                vm.is_dirty=false;
                router.push('/datafiles/');
            } catch (error) {
                vm.save_error = vm.saveErrorMessage(error);
            } finally {
                vm.is_deleting=false;
            }
        },
        saveFile: function(){
            const vm=this;
            vm.save_error='';
            vm.is_saving=true;
            let url=CI.base_url + '/api/datafiles/'+ this.ProjectID;
            // only what this form edits, so file facts changed by a replace are never overwritten
            let payload={ id: vm.form_local.id, file_id: vm.form_local.file_id };
            vm.descriptionFields.forEach(function(field){
                payload[field.key]=vm.form_local[field.key];
            });
            axios.post( url, payload)
            .then(function(response){
                vm.is_saving=false;
                if (response.data && response.data.status === 'failed') {
                    vm.save_error = response.data.message || vm.$t('failed');
                    return;
                }
                vm.$store.dispatch('loadDataFiles',{dataset_id:vm.ProjectID});
                vm.is_dirty=false;
                router.push('/datafiles/');
            })
            .catch(function(error){
                vm.is_saving=false;
                vm.save_error = vm.saveErrorMessage(error);
            });
        },
        displayDash: function(){
            return '—';
        },
        stataReleaseToVersion: function(release){
            const map = {
                104: 8, 105: 9, 108: 10, 114: 11, 115: 12,
                117: 13, 118: 14, 119: 15, 120: 16, 121: 17, 122: 18, 123: 19
            };
            const n = parseInt(release, 10);
            if (isNaN(n)) {
                return null;
            }
            if (n <= 30) {
                return String(n);
            }
            if (map[n]) {
                return String(map[n]);
            }
            return null;
        },
        sourceFormatDisplay: function(){
            const fmt = this.resolveSourceFormat();
            if (fmt === 'dta') {
                return 'Stata';
            }
            if (fmt === 'sav') {
                return 'SPSS';
            }
            if (fmt === 'csv') {
                return 'CSV';
            }
            return null;
        },
        resolveSourceFormat: function(){
            const fmt = (this.form_local.source_format || '').toLowerCase();
            if (fmt) {
                return fmt;
            }
            const physical = (this.form_local.file_physical_name || '').toLowerCase();
            if (physical.endsWith('.dta')) {
                return 'dta';
            }
            if (physical.endsWith('.sav')) {
                return 'sav';
            }
            const original = this.form_local.file_info && this.form_local.file_info.original;
            if (original && original.filename) {
                const name = String(original.filename).toLowerCase();
                if (name.endsWith('.dta')) {
                    return 'dta';
                }
                if (name.endsWith('.sav')) {
                    return 'sav';
                }
            }
            return '';
        },
        sourceVersionDisplay: function(){
            const fmt = this.resolveSourceFormat();
            const version = this.form_local.source_format_version;
            if (version === null || version === undefined || version === '') {
                return null;
            }
            if (fmt === 'dta') {
                const mapped = this.stataReleaseToVersion(version);
                if (mapped) {
                    return mapped;
                }
                return String(version);
            }
            if (fmt === 'sav') {
                return String(version);
            }
            return null;
        },
        sourceFileNameDisplay: function(){
            if (this.form_local.source_upload_filename) {
                return this.form_local.source_upload_filename;
            }
            if (this.form_local.file_physical_name) {
                return this.form_local.file_physical_name;
            }
            const original = this.form_local.file_info && this.form_local.file_info.original;
            if (original && original.filename) {
                return original.filename;
            }
            return this.displayDash();
        },
        sourceFileSizeDisplay: function(){
            const original = this.form_local.file_info && this.form_local.file_info.original;
            if (original && original.file_exists && original.file_size) {
                return original.file_size;
            }
            return this.displayDash();
        },
        workingDataSizeDisplay: function(){
            const csv = this.form_local.file_info && this.form_local.file_info.csv;
            if (csv && csv.file_exists && csv.file_size) {
                return csv.file_size;
            }
            return this.displayDash();
        },
        sourceStatusDisplay: function(){
            const status = (this.form_local.source_status || 'unknown').toLowerCase();
            const fmt = (this.form_local.source_format || '').toLowerCase();
            const original = this.form_local.file_info && this.form_local.file_info.original;
            const onDisk = !!(original && original.file_exists);

            if (status === 'missing') {
                return { label: this.$t('source_file_not_stored'), warning: true };
            }
            if (status === 'unknown') {
                return { label: this.$t('source_original_format_unknown'), warning: false };
            }
            if ((fmt === 'dta' || fmt === 'sav') && onDisk) {
                return { label: this.$t('source_file_stored'), warning: false };
            }
            if (fmt === 'dta' || fmt === 'sav') {
                return { label: this.$t('source_file_not_stored'), warning: true };
            }
            return null;
        }
    },
    computed:{
        ActiveDatafileIndex(){
            return this.$route.params.file_id;
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        isProjectEditable(){
            return this.$store.getters.getUserHasEditAccess;
        },
        hasData(){
            const csv = this.form_local.file_info && this.form_local.file_info.csv;
            return !!(csv && csv.file_exists) || this.form_local.store_data == 1;
        },
        descriptionFields(){
            return [
                { key: 'file_name', label: this.$t('file_name'), multiline: false },
                { key: 'description', label: this.$t('description'), multiline: true },
                { key: 'producer', label: this.$t('datafile_producer'), multiline: true },
                { key: 'data_checks', label: this.$t('datafile_data_checks'), multiline: true },
                { key: 'missing_data', label: this.$t('datafile_missing_data'), multiline: true },
                { key: 'version', label: this.$t('version'), multiline: false },
                { key: 'notes', label: this.$t('datafile_notes'), multiline: true }
            ];
        },
        uploadedAsCsvNote: function(){
            const fmt = (this.form_local.source_format || '').toLowerCase();
            const status = (this.form_local.source_status || '').toLowerCase();
            return fmt === 'csv' && status === 'not_applicable';
        },
        showSourceSection: function(){
            if (this.uploadedAsCsvNote) {
                return false;
            }
            const fmt = (this.form_local.source_format || '').toLowerCase();
            const status = (this.form_local.source_status || 'unknown').toLowerCase();
            if (fmt === 'dta' || fmt === 'sav') {
                return true;
            }
            if (status === 'missing' || status === 'unknown') {
                return true;
            }
            const physical = (this.form_local.file_physical_name || '').toLowerCase();
            return physical.endsWith('.dta') || physical.endsWith('.sav');
        }
    },  
    template: `
            <div class="datafile-edit-component container-fluid">

            <section style="display: flex; flex-flow: column;height: calc(100vh - 140px);">

                <v-card class="page-card mt-4 mb-3">
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">
                                <v-icon class="page-card-title-icon">mdi-file-table-outline</v-icon>
                                {{ form_local.file_name || $t('data_file') }}
                            </h5>
                            <div class="page-card-sub">
                                {{ $t('data_file') }}<template v-if="form_local.file_id"> · {{ form_local.file_id }}</template><template v-if="form_local.var_count != null"> · {{ $tc('variables_count', Number(form_local.var_count), {count: form_local.var_count}) }}</template><template v-if="form_local.case_count != null"> · {{ $tc('cases_count', Number(form_local.case_count), {count: form_local.case_count}) }}</template>
                            </div>
                        </div>
                        <div class="page-card-actions">
                            <v-btn class="page-btn" outlined small @click="cancelForm" :disabled="is_saving || is_deleting">{{$t("cancel")}}</v-btn>
                            <v-btn color="primary" class="page-btn page-btn-primary" depressed small
                                :loading="is_saving"
                                :disabled="!isProjectEditable || is_loading || !!load_error || is_saving || is_deleting"
                                @click="saveForm">{{$t("save_datafile")}} <span v-if="is_dirty">*</span></v-btn>
                            <v-menu v-if="form_local.file_id" offset-y left>
                                <template v-slot:activator="{ on, attrs }">
                                    <v-btn class="page-btn page-btn-icon" outlined small v-bind="attrs" v-on="on" :aria-label="$t('more_options')" :disabled="is_saving || is_deleting" :loading="is_deleting">
                                        <v-icon small>mdi-dots-horizontal</v-icon>
                                    </v-btn>
                                </template>
                                <v-list dense class="datafiles-menu">
                                    <v-list-item :to="'/variables/' + form_local.file_id">
                                        <v-list-item-icon><v-icon small>mdi-table</v-icon></v-list-item-icon>
                                        <v-list-item-title>{{$t("Variables")}}</v-list-item-title>
                                    </v-list-item>
                                    <v-list-item v-if="hasData" :to="'/data-explorer/' + form_local.file_id">
                                        <v-list-item-icon><v-icon small>mdi-table-eye</v-icon></v-list-item-icon>
                                        <v-list-item-title>{{$t("data")}}</v-list-item-title>
                                    </v-list-item>
                                    <template v-if="isProjectEditable">
                                        <v-divider class="my-1"></v-divider>
                                        <v-list-item @click="dialog_replace=true">
                                            <v-list-item-icon><v-icon small>mdi-file-replace-outline</v-icon></v-list-item-icon>
                                            <v-list-item-title>{{$t("Replace file")}}</v-list-item-title>
                                        </v-list-item>
                                        <v-list-item class="datafiles-menu-danger" @click="deleteFile">
                                            <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
                                            <v-list-item-title>{{$t("delete")}}</v-list-item-title>
                                        </v-list-item>
                                    </template>
                                </v-list>
                            </v-menu>
                        </div>
                    </div>
                    <v-progress-linear v-if="is_loading" indeterminate color="primary" height="2"></v-progress-linear>
                </v-card>

                <v-alert v-if="save_error" type="error" dense outlined dismissible class="mb-3" style="background-color: #fff;" @input="save_error=''">
                    {{save_error}}
                </v-alert>

                <v-card v-if="load_error" class="page-card">
                    <div class="page-empty-state">
                        <v-icon size="40">mdi-alert-circle-outline</v-icon>
                        <div class="page-empty-title">{{$t("datafile_load_failed")}}</div>
                        <div>{{load_error}}</div>
                        <v-btn class="page-btn mt-2" small outlined :to="'/datafiles'">{{$t("back_to_data_files")}}</v-btn>
                    </div>
                </v-card>

                <div v-else-if="!is_loading" class="datafile-edit-body">
                    <div class="row">
                        <div class="col-md-8">
                            <v-card class="page-card">
                                <div class="page-card-body pa-5">
                                    <div v-for="field in descriptionFields" :key="field.key" class="datafile-field">
                                        <label :for="'datafile-' + field.key">{{field.label}}</label>
                                        <v-textarea v-if="field.multiline"
                                            :id="'datafile-' + field.key"
                                            v-model="form_local[field.key]"
                                            outlined dense auto-grow rows="2" hide-details
                                            dir="auto"
                                            :disabled="!isProjectEditable"
                                        ></v-textarea>
                                        <v-text-field v-else
                                            :id="'datafile-' + field.key"
                                            v-model="form_local[field.key]"
                                            outlined dense hide-details
                                            dir="auto"
                                            :disabled="!isProjectEditable"
                                        ></v-text-field>
                                    </div>
                                </div>
                            </v-card>
                        </div>
                        <div class="col-md-4">
                            <v-card class="page-card">
                                <div class="page-card-head">
                                    <h5 class="page-card-title">{{$t("file_information")}}</h5>
                                </div>
                                <div class="page-card-body pa-5">
                                    <div class="datafile-facts-group">{{$t("working_data")}}</div>
                                    <dl class="datafile-facts">
                                        <div><dt>{{$t("file_size")}}</dt><dd>{{workingDataSizeDisplay()}}</dd></div>
                                        <div>
                                            <dt>{{$t("variables")}}</dt>
                                            <dd>
                                                <router-link v-if="form_local.var_count != null" class="page-table-link" :to="'/variables/' + form_local.file_id">{{form_local.var_count}}</router-link>
                                                <template v-else>{{displayDash()}}</template>
                                            </dd>
                                        </div>
                                        <div><dt>{{$t("cases")}}</dt><dd>{{form_local.case_count != null ? form_local.case_count : displayDash()}}</dd></div>
                                    </dl>

                                    <div v-if="uploadedAsCsvNote" class="datafile-facts-note">{{$t("uploaded_as_csv")}}</div>

                                    <template v-if="showSourceSection">
                                        <div class="datafile-facts-group mt-4">{{$t("source_file")}}</div>
                                        <dl class="datafile-facts">
                                            <div><dt>{{$t("source_file_format")}}</dt><dd>{{sourceFormatDisplay() || displayDash()}}</dd></div>
                                            <div><dt>{{$t("source_file_version")}}</dt><dd>{{sourceVersionDisplay() || displayDash()}}</dd></div>
                                            <div><dt>{{$t("physical_name")}}</dt><dd class="datafile-facts-wrap">{{sourceFileNameDisplay()}}</dd></div>
                                            <div><dt>{{$t("file_size")}}</dt><dd>{{sourceFileSizeDisplay()}}</dd></div>
                                            <div v-if="sourceStatusDisplay()">
                                                <dt>{{$t("status")}}</dt>
                                                <dd><span class="datafile-status" :class="{'is-warning': sourceStatusDisplay().warning}">{{sourceStatusDisplay().label}}</span></dd>
                                            </div>
                                        </dl>
                                    </template>
                                </div>
                            </v-card>
                        </div>
                    </div>
                </div>

            </section>

            <dialog-datafile-replace
                v-model="dialog_replace"
                :file_id="form_local.file_id"
                v-on:file-replaced="onFileReplaced"
            ></dialog-datafile-replace>

            </div>
            `
})
