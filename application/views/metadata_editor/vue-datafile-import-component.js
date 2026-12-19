/// datafile import form
Vue.component('datafile-import', {
    data: function () {    
        return {
            files:[],
            file:'',
            file_id:'',
            file_exists:false,
            data_dictionary:{},
            is_processing:false,
            update_status:'',
            errors:'',
            upload_report:[],
            has_errors:false,
            file_type:'',
            sleep_time:500,
            sleep_counter:0,
            overwrite_if_exists:false,
            file_types:{
                "DTA": this.$t("Stata (DTA)"),
                "SAV": this.$t("SPSS (SAV)"),
                "CSV": this.$t("CSV"),
                "ZIP": this.$t("ZIP")
            },
            allowed_file_types:["dta","sav","csv","zip"],
            /** Cleared after each pick so the list below is the source of truth */
            filePickerModel: null,
            dialog_process:false,
            keep_data:'store', // store | remove — default store
            /** Resumable upload: determinate bar during chunks; otherwise indeterminate */
            show_upload_chunk_progress:false,
            upload_chunk_percent:0,
            current_upload_filename:'',
            import_dialog_phase:'idle',
            current_import_file_index:0,
            total_import_files:0
        }
    },
    watch: { 
        MaxFileID(newVal){
            if ('F' + newVal==this.file_id){
                return;
            }
            
            this.file_id='F'+(newVal+1);
        }
    },    
    mounted: function () {
        if (this.file_id==''){
            this.file_id='F'+(this.MaxFileID+1);
        }        
    },   
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        MaxFileID(){
            return this.$store.getters["getMaxFileId"];
        },
        MaxVariableID(){
            return this.$store.getters["getMaxVariableId"];
        },
        FilesCount: function(){            
            if (!this.files){
                return 0;
            }

            return this.files.length;
        },
        isImportDisabled()
        {
            if (this.FilesCount==0){
                return true;
            }
            if (this.keep_data==''){
                return true;
            }

            return false;
        },
        topLevelErrorText: function () {
            if (!this.errors) {
                return '';
            }
            var e = this.errors;
            if (e instanceof Error) {
                return e.message || String(e);
            }
            if (typeof e === 'string') {
                return e;
            }
            return String(e);
        }
    },
    methods:{

        dialogClose: function(){
            this.dialog_process = false;
            this.import_dialog_phase = 'idle';

            if (this.has_errors==false){
                this.$router.push('/datafiles');
            }
        },

        importReportStatusBadgeStyle: function (report) {
            var ok = report && report.status === 'success';
            return {
                backgroundColor: ok ? '#2E7D32' : '#C62828',
                color: '#FFFFFF',
                borderRadius: '4px',
                fontSize: '11px',
                fontWeight: '600',
                padding: '2px 8px',
                lineHeight: '18px',
                textTransform: 'uppercase',
                display: 'inline-flex',
                alignItems: 'center',
                flexShrink: '0'
            };
        },

        getReportErrorDetail: function (report) {
            if (!report || !report.error) {
                return '';
            }
            var e = report.error;
            if (e.response && e.response.data) {
                var d = e.response.data;
                if (d && typeof d.message === 'string') {
                    return d.message;
                }
                if (typeof d === 'string') {
                    return d;
                }
                try {
                    return JSON.stringify(d);
                } catch (err) {
                    return String(d);
                }
            }
            if (e.message) {
                return e.message;
            }
            if (typeof e === 'string') {
                return e;
            }
            try {
                return JSON.stringify(e);
            } catch (err2) {
                return String(e);
            }
        },

        processImport: async function()
        {
            this.errors='';
            this.has_errors=false;
            this.is_processing=true;
            this.upload_report=[];            
            this.dialog_process=true;
            this.show_upload_chunk_progress=false;
            this.upload_chunk_percent=0;
            this.current_upload_filename='';
            this.import_dialog_phase='working';
            this.total_import_files=this.files.length;
            this.current_import_file_index=0;
            this.update_status='';

            try{
                let service_status=await this.pingDataService();
            }
            catch (error) {
                this.is_processing=false;                
                this.errors = error instanceof Error ? error.message : (error && error.message) ? error.message : String(error);
                this.has_errors=true;
                this.import_dialog_phase='error';
                this.show_upload_chunk_progress=false;
                this.upload_chunk_percent=0;

                this.upload_report.push({
                    'file_name': this.$t("Data service error"),
                    'status': 'error',
                    'error': error
                });
                return false;    
            }

            let csvJobs = [];

            for(i=0;i<this.files.length;){
                this.current_import_file_index = i + 1;
                let result = await this.processFile(i);
                if (result && Array.isArray(result.csvJobs) && result.csvJobs.length > 0) {
                    csvJobs = csvJobs.concat(result.csvJobs);
                } else if (result && result.csvJob) {
                    csvJobs.push(result.csvJob);
                }
                i++;
            }

            if (csvJobs.length > 0) {
                this.update_status=this.$t("Waiting for CSV generation to complete...");
                await this.waitForAllCsvJobs(csvJobs);
            }

            this.update_status="completed";
            this.is_processing=false;
            this.show_upload_chunk_progress=false;
            this.upload_chunk_percent=0;
            this.current_upload_filename='';
            this.import_dialog_phase = this.has_errors ? 'partial' : 'success';
            await this.$store.dispatch('loadDataFiles',{dataset_id:this.ProjectID});
            this.$store.dispatch('loadAllVariables',{dataset_id:this.ProjectID});
            this.$store.dispatch('loadVariableGroups',{dataset_id:this.ProjectID}); 
        },
        pingDataService: async function() {
            vm = this;
            let url = CI.base_url + '/api/data/status/';

            let resp = await axios.get(url,{
            headers: {
                'Content-Type': 'application/json'
            }
            });

            if (resp.status !== 200) {
                throw new Error('Failed to ping data service. error: ' + JSON.stringify(resp.data));
            }

            if (resp.data.status === 'failed') {
                throw new Error('Data service returned an error' + JSON.stringify(resp.data));
            }

            return resp.data;
        },

        /**
         * 
         *  - Upload file
         *  - Generate data dictionary
         *  - Generate CSV
         *  - import data dictionary
         *  - import csv
         */
        processFile: async function(fileIdx)
        {
            try{
                let resp=await this.uploadFile(fileIdx);
                let fileIds = [];
                if (resp.result && Array.isArray(resp.result.file_ids) && resp.result.file_ids.length > 0) {
                    fileIds = resp.result.file_ids.filter(function (id) { return !!id; });
                } else if (resp.result && resp.result.file_id) {
                    fileIds = [resp.result.file_id];
                }

                if (!fileIds.length){
                    throw new Error('File upload failed for file ' + this.files[fileIdx].name);
                }

                let csvJobs = [];
                let notes = [];
                let uploadedNames = (resp.result && resp.result.uploaded && resp.result.uploaded.uploaded_file_names)
                    ? resp.result.uploaded.uploaded_file_names
                    : [];
                for (let f = 0; f < fileIds.length; f++) {
                    let fileid = fileIds[f];
                    let extractedName = uploadedNames[f] || '';
                    let statusLabel = fileIds.length > 1
                        ? this.files[fileIdx].name + ' (' + (f + 1) + '/' + fileIds.length + ')'
                        : this.files[fileIdx].name;

                    this.update_status=this.$t("Generating summary statistics and frequencies") + " " + statusLabel;
                    let statsResult = await this.importDataFileSummaryStatistics(fileIdx, fileid);
                    notes = notes.concat(this.csvNormalizationNotes(statsResult, fileIds.length > 1 ? (extractedName || statusLabel) : ''));

                    if (this.keep_data=='store'){
                        let physicalExt = extractedName
                            ? extractedName.split('.').pop().toLowerCase()
                            : (this.files[fileIdx].type && this.files[fileIdx].type.match('csv.*') ? 'csv' : '');
                        if (physicalExt !== 'csv') {
                            this.update_status=this.$t("Exporting data to CSV") + " " + statusLabel;
                            let csvJob = await this.generateCSV(fileIdx, fileid);
                            if (csvJob) {
                                csvJobs.push(csvJob);
                            }
                        }
                    }
                }

                this.upload_report.push(
                    {
                        'file_name':this.files[fileIdx].name,
                        'status': 'success',
                        'notes': notes
                    }
                );

                return {
                    fileIdx: fileIdx,
                    fileid: fileIds[0],
                    fileids: fileIds,
                    csvJob: csvJobs.length === 1 ? csvJobs[0] : null,
                    csvJobs: csvJobs
                };

            } catch (error) {
                this.has_errors=true;
                this.show_upload_chunk_progress=false;
                this.upload_chunk_percent=0;
                this.upload_report.push({
                        'file_name':this.files[fileIdx].name,
                        'status': 'error',
                        'error': error
                });
                return {
                    fileIdx: fileIdx,
                    fileid: null,
                    csvJob: null,
                    error: error
                };
            }
        },
        uploadFile: async function (fileIdx)
        {
            const file = this.files[fileIdx];
            if (typeof ResumableChunkUploader === 'undefined') {
                throw new Error('ResumableChunkUploader is not loaded');
            }

            const vm = this;
            this.current_upload_filename = file.name;
            this.show_upload_chunk_progress = false;
            this.upload_chunk_percent = 0;
            this.update_status =
                this.$t('import') +
                ': ' +
                file.name +
                ' — ' +
                this.$t('data_import_preparing_upload');

            const chunkResult = await ResumableChunkUploader.uploadFileChunks(file, {
                projectId: this.ProjectID,
                fileType: 'data',
                uploadMetadata: {
                    allowed_types: 'dta,sav,csv,zip'
                },
                maxRetries: 3,
                retryDelay: 1000,
                exponentialBackoff: true,
                onInitializing: function (isInit) {
                    vm.show_upload_chunk_progress = false;
                    if (isInit) {
                        vm.upload_chunk_percent = 0;
                        vm.update_status =
                            vm.$t('import') +
                            ': ' +
                            file.name +
                            ' — ' +
                            vm.$t('data_import_preparing_upload');
                    }
                },
                onProgress: function (p) {
                    vm.show_upload_chunk_progress = true;
                    vm.upload_chunk_percent = p.progress;
                    vm.update_status =
                        vm.$t('import') +
                        ': ' +
                        file.name +
                        ' — ' +
                        p.uploaded_chunks +
                        '/' +
                        p.total_chunks +
                        ' (' +
                        p.progress +
                        '%)';
                }
            });

            this.show_upload_chunk_progress = true;
            this.upload_chunk_percent = 100;
            this.update_status =
                this.$t('import') +
                ': ' +
                file.name +
                ' — ' +
                this.$t('data_import_saving_file');

            const formData = new FormData();
            formData.append('upload_id', chunkResult.upload_id);
            formData.append('store_data', this.keep_data);
            if (this.overwrite_if_exists) {
                formData.append('overwrite', '1');
            }

            const url = CI.base_url + '/api/data/datafile/' + this.ProjectID;
            const resp = await axios.post(url, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            });

            this.show_upload_chunk_progress = false;
            this.upload_chunk_percent = 0;

            return resp.data;
        },        
        importDataFileSummaryStatistics:async function(fileIdx,file_id)
        {
            let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueue',{file_id:file_id});
            return await this.importSummaryStatisticsQueueStatusCheck(file_id,result.data.job_id);            
        },
        importSummaryStatisticsQueueStatusCheck: async function(file_id,job_id){
            await this.sleep(this.sleep_time);
            let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueueStatusCheck',{file_id:file_id, job_id:job_id});

            if (result.data.job_status === 'failed' || result.data.job_status === 'error') {
                const msg = result.data.message || (typeof result.data.detail === 'string' ? result.data.detail : '') || 'Job failed';
                throw new Error(msg);
            }
            if (result.data.job_status!=='done'){
                return await this.importSummaryStatisticsQueueStatusCheck(file_id,job_id);
            }else if (result.data.job_status==='done'){
                //await this.reloadDataFileVariables();
                return result.data;
            }
        },
        /** Notes for the import report when FastAPI converted a CSV (delimiter/encoding) or found lost characters. */
        csvNormalizationNotes: function(statsResult, prefix)
        {
            let notes = [];
            let info = statsResult && statsResult.csv_normalization;
            if (!info) {
                return notes;
            }
            let label = prefix ? prefix + ': ' : '';
            if (info.converted) {
                notes.push({
                    type: 'info',
                    text: label + this.$t('csv_import_converted', {
                        delimiter: this.$t('csv_delimiter_' + (info.source_delimiter_label || 'comma')),
                        encoding: (info.source_encoding || '').toUpperCase()
                    })
                });
            }
            (statsResult.warnings || []).forEach(function (w) {
                notes.push({ type: 'warning', text: label + w });
            });
            return notes;
        },
        sleep: function(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },
        generateCSV: async function(fileIdx,file_id)
        {
            let result=await this.$store.dispatch('generateCsvQueue',{file_id:file_id});
            return {
                file_id: file_id,
                job_id: result.data.job_id,
                file_name: this.files[fileIdx].name
            };
        },         
        generateCsvQueueStatusCheck: async function(file_id,job_id){
            await this.sleep(this.sleep_time);
            let result=await this.$store.dispatch('generateCsvQueueStatusCheck',{file_id:file_id, job_id:job_id});

            if (result.data.job_status === 'failed' || result.data.job_status === 'error') {
                const msg = result.data.message || (typeof result.data.detail === 'string' ? result.data.detail : '') || 'Job failed';
                throw new Error(msg);
            }
            if (result.data.job_status!=='done'){
                return await this.generateCsvQueueStatusCheck(file_id,job_id);
            }else if (result.data.job_status==='done'){
                return true;
            }                
        },
        waitForAllCsvJobs: async function(csvJobs)
        {
            for (let i = 0; i < csvJobs.length; i++) {
                const job = csvJobs[i];
                
                try {
                    await this.generateCsvQueueStatusCheck(job.file_id, job.job_id);
                } catch (error) {
                    // Continue with other jobs even if one fails
                }
            }
        },
        cleanUpData:async function()
        {
            let result=await this.$store.dispatch('cleanUpData');
            return result;            
        },

        validateFilename: function(file){
            return /^[a-zA-Z0-9\.\-_ ()]*$/.test(file.name);
        },   
        checkFileDuplicate(name){
            for(i=0;i<this.files.length;i++){
                if (this.files[i].name==name){
                    return true;
                }
            }
            return false;
        }, 
        addFile(e) {
            let droppedFiles = e.dataTransfer.files;
            if(!droppedFiles) return;
            ([...droppedFiles]).forEach(f => {
                if (!this.checkFileDuplicate(f.name) && this.isAllowedFileType(f.name)){
                    this.files.push(f);
                }
            });
        },
        isAllowedFileType(name){
            if (_.includes(this.allowed_file_types,this.fileExtension(name))){
                return true;
            }

            return false;
        },
        removeFile(file_idx){
            this.files.splice(file_idx, 1);
        },        
        handleFileUpload(event)
        {
            this.file = event.target.files[0];
            this.errors='';
            this.checkFileExists();
        },
        handleMultiFileUpload: function (picked) {
            var source = picked !== undefined && picked !== null ? picked : this.filePickerModel;
            var list = [];
            if (!source) {
                return;
            }
            if (Array.isArray(source)) {
                list = source;
            } else if (source.target && source.target.files) {
                list = Array.prototype.slice.call(source.target.files);
            } else if (source instanceof File) {
                list = [source];
            }
            for (var i = 0; i < list.length; i++) {
                var f = list[i];
                if (f && !this.checkFileDuplicate(f.name) && this.isAllowedFileType(f.name)) {
                    this.files.push(f);
                }
            }
            var vm = this;
            this.$nextTick(function () {
                vm.filePickerModel = null;
            });
        },
        checkFileExists: async function()
        {
            let url=CI.base_url + '/api/datafiles/by_name/'+this.ProjectID+'?filename='+this.file.name;
            this.errors='';
            vm=this;

            try {
                const resp = await axios.get(url);                
                vm.errors=this.$t("File with the name already exists.");
                return false;
            } catch (err) {
                console.error(err);
                return true;
            }
        },
        fileExtension: function(name){
            return name.split(".").pop().toLowerCase();
        }
    },
    template: `
        <div class="datafile-import-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                        <v-btn outlined small class="page-btn page-btn-icon" to="/datafiles" :title="$t('Back')">
                            <v-icon small>mdi-arrow-left</v-icon>
                        </v-btn>
                        <div style="min-width: 0;">
                            <h1 class="page-card-title">{{$t("import_data_files")}}</h1>
                            <div class="page-card-sub">{{$t("upload_one_or_more_data_files")}}</div>
                        </div>
                    </div>
                </div>

                <div class="pa-5">
                    <div @drop.prevent="addFile" @dragover.prevent class="geo-import-dropzone mb-4">
                        <v-icon size="32" class="geo-import-dropzone-icon">mdi-cloud-upload-outline</v-icon>
                        <div class="geo-import-dropzone-title mb-3">{{$t("drag_drop_data_files")}}</div>
                        <div style="width: 100%; max-width: 460px;">
                            <v-file-input
                                v-model="filePickerModel"
                                multiple
                                show-size
                                prepend-icon=""
                                prepend-inner-icon="mdi-paperclip"
                                :placeholder="$t('choose_files')"
                                @change="handleMultiFileUpload"
                                hide-details
                                outlined
                                dense
                                clearable
                                class="page-field"
                                background-color="#fff"
                            ></v-file-input>
                        </div>
                    </div>

                    <div v-if="files.length > 0" class="mb-4">
                        <label class="pissues-field-label">{{files.length}} {{$t("selected")}}</label>
                        <v-simple-table dense class="idsd-data-table">
                            <template v-slot:default>
                                <thead>
                                    <tr>
                                        <th class="text-left">{{$t("File")}}</th>
                                        <th class="text-left" style="width: 120px;">{{$t("Size")}}</th>
                                        <th class="text-right" style="width: 70px;">{{$t("Remove")}}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(file, file_index) in files" :key="file.name + '-' + file_index">
                                        <td>{{ file.name }}</td>
                                        <td class="text-no-wrap">{{ file.size | kbmb }}</td>
                                        <td class="text-right">
                                            <v-btn icon small :aria-label="$t('Remove')" @click="removeFile(file_index)">
                                                <v-icon small color="error">mdi-delete-outline</v-icon>
                                            </v-btn>
                                        </td>
                                    </tr>
                                </tbody>
                            </template>
                        </v-simple-table>
                    </div>

                    <div class="mb-4" v-if="files && files.length > 0">
                        <div class="schemas-note is-info mb-0" role="note">
                            <v-icon small>mdi-information-outline</v-icon>
                            <div>
                                <div class="datafile-import-notice" v-html='$t("data_upload_notice")'></div>
                                <v-radio-group v-model="keep_data" dense hide-details class="mt-3 pt-0 er-gen-check">
                                    <v-radio value="store" color="primary" :label="$t('Store data')" class="mb-1"></v-radio>
                                    <v-radio value="remove" color="primary" :label="$t('Do not store data')"></v-radio>
                                </v-radio-group>
                            </div>
                        </div>
                    </div>

                    <v-checkbox
                        v-model="overwrite_if_exists"
                        :label="$t('Overwrite (if file already exists)')"
                        color="primary"
                        dense
                        hide-details
                        class="mt-0 mb-0 er-gen-check"
                    ></v-checkbox>
                </div>

                <div class="pissues-form-actions">
                    <v-btn outlined small class="page-btn" to="/datafiles">{{$t("cancel") || "Cancel"}}</v-btn>
                    <v-btn color="primary" small depressed class="page-btn page-btn-primary" :disabled="isImportDisabled" @click="processImport">
                        <v-icon left small>mdi-upload</v-icon>
                        {{$t("import")}}
                    </v-btn>
                </div>
            </v-card>

            <v-dialog
                v-model="dialog_process"
                max-width="820"
                persistent
                scrollable
                content-class="page-dialog datafile-import-dialog"
            >
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t("import_data_files")}}</h2>
                        <v-btn v-if="!is_processing" icon small class="page-dialog-close" @click="dialogClose()">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div role="status" aria-live="polite">
                            <v-alert
                                v-if="import_dialog_phase === 'error' && topLevelErrorText"
                                type="error"
                                dense
                                text
                                class="mb-3"
                            >
                                {{ topLevelErrorText }}
                            </v-alert>

                            <div v-if="import_dialog_phase === 'working' && is_processing" class="er-gen-running">
                                <div class="pissues-body-title">{{ update_status }}</div>
                                <div v-if="total_import_files > 1" class="page-card-sub mt-1">
                                    {{ $t('data_import_file_progress', { current: current_import_file_index, total: total_import_files }) }}
                                </div>
                                <div class="mt-3" style="width: 100%; max-width: 420px;">
                                    <v-progress-linear
                                        rounded
                                        color="primary"
                                        :indeterminate="is_processing && !show_upload_chunk_progress"
                                        :value="show_upload_chunk_progress ? upload_chunk_percent : 0"
                                        height="8"
                                    ></v-progress-linear>
                                    <div v-if="show_upload_chunk_progress" class="page-card-sub mt-1">
                                        {{ Math.ceil(upload_chunk_percent) }}%<span v-if="current_upload_filename"> · {{ current_upload_filename }}</span>
                                    </div>
                                </div>
                            </div>

                            <v-alert v-if="import_dialog_phase === 'success'" type="success" dense text class="mb-3">
                                {{ $t('import_completed') }}
                            </v-alert>

                            <v-alert v-if="import_dialog_phase === 'partial'" type="warning" dense text class="mb-3">
                                {{ $t('import_completed') }}
                            </v-alert>

                            <div v-if="upload_report.length > 0" class="mt-2">
                                <div
                                    v-for="(report, ridx) in upload_report"
                                    :key="'r-' + ridx"
                                    class="dfi-report-item mb-2"
                                >
                                    <div class="dfi-report-head">
                                        <span
                                            class="templates-badge text-capitalize"
                                            :class="report.status === 'success' ? 'is-default' : (report.status === 'error' ? 'is-error' : 'is-draft')"
                                        >{{ report.status }}</span>
                                        <span class="font-weight-medium">{{ report.file_name }}</span>
                                    </div>
                                    <template v-if="report.notes && report.notes.length">
                                        <div
                                            v-for="(note, nidx) in report.notes"
                                            :key="'n-' + ridx + '-' + nidx"
                                            class="dfi-report-note"
                                        >
                                            <v-icon small :color="note.type === 'warning' ? 'warning' : 'info'" class="mr-2">{{ note.type === 'warning' ? 'mdi-alert-outline' : 'mdi-information-outline' }}</v-icon>
                                            <span>{{ note.text }}</span>
                                        </div>
                                    </template>
                                    <div v-if="report.status === 'error' && getReportErrorDetail(report)" class="dfi-report-note admin-meta-json-error mt-0">
                                        {{ getReportErrorDetail(report) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" :disabled="is_processing" @click="dialogClose()">
                            {{$t("close")}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `    
})