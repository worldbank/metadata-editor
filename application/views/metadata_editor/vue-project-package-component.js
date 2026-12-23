/// project export package component
Vue.component('project-package', {
    props:['value'],
    data: function () {    
        return {
            field_data: this.value,
            catalog_connections:[],
            catalog:'',
            publish_options:{
                "overwrite": {
                    "title":"Overwrite if already exists?",
                    "value":"no",
                    "type":"text",
                    "enum": {
                        "yes":"Yes",
                        "no":"No"
                    }                    
                },
                "published":
                {
                    "title":"Publish",
                    "value":0,
                    "type":"text",
                    "enum":{
                        "0": "Draft",
                        "1": "Publish"
                    }
                },
                "data_access":{
                    "title":"Data access",
                    "value":6,
                    "type":"text",
                    "enum":{
                        "1": "Direct access",
                        "2": "Publich use files",
                        "3": "Licensed data files",
                        "4": "Data accessible only in data enclave",
                        "5": "Data available from external repository",
                        "6": "Data not available",
                        "7": "Open access"
                    }
                },
                "da_link":{
                    "custom":true,
                    "title":"Data access link",
                    "value":'',
                    "type":"text"
                },
                "repositoryid":{
                    "custom":true,
                    "title":"Collection",
                    "value":'',
                    "type":"text"
                },
            },            
            publish_processing_status:false,
            publish_processing:'',
            publish_errors:[],
            publish_messages:[],
            publish_response:{},
            file:'',
            update_status:'',
            errors:'',
            is_processing:false,
            project_export_status:'',
            project_export_error:'',
            project_export_warnings:[],
            project_export_ready:false,
            collections:[]
        }
    },
    created: async function(){
    },
    methods:{
        downloadZip: function()
        {
            this.exportProjectMetadata();            
        },
        async exportProjectMetadata()
        {
            this.project_export_error = '';
            this.project_export_warnings = [];
            this.project_export_ready = false;
            this.project_export_status = this.$t('processing_please_wait');

            const url = CI.base_url + '/api/packager/generate/' + this.ProjectID;

            try {
                const response = await axios.post(url);

                if (!response.data || response.data.status !== 'success') {
                    const message = response.data && response.data.message
                        ? response.data.message
                        : this.$t('package_export_failed');
                    throw new Error(message);
                }

                this.project_export_warnings = Array.isArray(response.data.warnings) ? response.data.warnings : [];
                this.project_export_ready = true;
                this.startDownload();
            } catch (error) {
                this.project_export_error = this.packageExportErrorMessage(error);
            } finally {
                this.project_export_status = '';
            }
        },
        /**
         * Download in this page: a new tab opened after the long build is often stopped by
         * popup blockers without a message. The server sends the zip as an attachment, so
         * the page stays; the "Download" link stays as a fallback.
         */
        startDownload: function()
        {
            const link = document.createElement('a');
            link.href = this.DownloadUrl;
            link.setAttribute('download', '');
            link.style.display = 'none';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        },
        packageExportErrorMessage: function(error)
        {
            const status = error.response && error.response.status;
            if (status === 504 || status === 502 || status === 503) {
                return this.$t('package_export_server_timeout');
            }

            if (error.response && error.response.data) {
                const data = error.response.data;
                if (typeof data === 'string' && data.trim() !== '') {
                    return data;
                }
                if (data.message) {
                    return data.message;
                }
            }

            if (error.message) {
                return error.message;
            }

            return this.$t('package_export_failed');
        },
        
    },
    
    computed: {        
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectMetadata(){
            return this.$store.state.formData;
        },
        Datafiles(){
            return this.$store.state.data_files;
        },
        ProjectType(){
            return this.$store.state.project_type;
        },
        DownloadUrl(){
            return CI.base_url + '/api/packager/download_zip/' + this.ProjectID;
        }
    },  
    template: `
        <div class="project-package-component import-options-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <h1 class="page-card-title">
                        <v-icon class="page-card-title-icon">mdi-package-variant-closed</v-icon>
                        {{$t("project_package")}}
                    </h1>
                </div>

                <div class="pa-5">
                    <div class="pissues-body-text mb-4">{{$t("project_package_note")}}</div>

                    <div class="d-flex align-center flex-wrap" style="gap: 12px;">
                        <v-btn
                            color="primary"
                            small
                            depressed
                            class="page-btn page-btn-primary"
                            :disabled="project_export_status!=''"
                            :loading="project_export_status!=''"
                            @click="downloadZip()"
                        >
                            <v-icon left small>mdi-download</v-icon>
                            {{$t("download_zip_package")}}
                        </v-btn>
                        <span v-if="project_export_status!=''" class="data-explorer-range">{{project_export_status}}</span>
                    </div>

                    <v-alert v-if="project_export_error" type="error" dense text class="mt-4 mb-0">
                        {{project_export_error}}
                    </v-alert>

                    <v-alert v-if="project_export_ready" :type="project_export_warnings.length ? 'warning' : 'success'" dense text class="mt-4 mb-0 project-package-ready">
                        <div>
                            {{$t("package_ready")}}
                            <a :href="DownloadUrl" download class="ml-1">{{$t("package_download_again")}}</a>
                        </div>
                        <div v-if="project_export_warnings.length" class="mt-2">
                            <div>{{$t("package_warnings")}}</div>
                            <ul class="mb-0 mt-1 project-package-warnings">
                                <li v-for="(w, i) in project_export_warnings" :key="'pw-' + i">{{w}}</li>
                            </ul>
                        </div>
                    </v-alert>
                </div>
            </v-card>
        </div>
    `    
});

