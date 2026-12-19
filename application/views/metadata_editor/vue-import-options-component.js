/// import options
Vue.component('import-options', {
    props:['value'],
    data: function () {    
        return {
            field_data: this.value,
            form_local:{},
            file:'',
            update_status:'',
            errors:'',
            is_processing:false,
            import_options:{
                "microdata":{
                    'project_metadata': {
                        'title': 'project_level_metadata',
                        'options': {
                            'document_description':'document_description',
                            'study_description':'study_description'
                        }
                    },
                    'data_files': {
                        'title': 'data_files',
                        'options': {
                            'data_files':'file_description'
                        }
                    },
                    'variable_info': {
                        'title': 'variable_information',
                        'options': {
                            'variable_info':'variable_information',
                            'variable_documentation':'variable_documentation',
                            'variable_categories':'variable_categories',
                            'variable_questions':'variable_questions',
                            'variable_weights':'variable_weights',
                            'variable_groups':'variable_groups'
                        }
                    }
                }
            },
            import_options_selected:[]
        }
    },
    created: async function(){
        this.defaultOptionsSelection();
    },
    methods:{
        defaultOptionsSelection: function(){
            this.import_options_selected=[];

            let projectTypeKey = this.ProjectType === 'microdata' ? 'microdata' : null;
            if (projectTypeKey && this.import_options[projectTypeKey]){
                // Iterate through each group
                for (let groupKey in this.import_options[projectTypeKey]){
                    let group = this.import_options[projectTypeKey][groupKey];
                    if (group.options) {
                        // Add all options from each group by default
                        for (let opt in group.options){
                            this.import_options_selected.push(opt);
                        }
                    }
                }
            }
        },
        importDDI: function(){            
            let formData = new FormData();
            formData.append('file', this.file);
            formData.append('options', this.import_options_selected.join(','));

            vm=this;
            this.errors='';
            let url=CI.base_url + '/api/import_metadata/'+ this.ProjectID;
            this.is_processing=true;

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.is_processing=false;
                vm.$store.dispatch('loadProject',{dataset_id:vm.ProjectID});
                vm.$store.dispatch('initData',{dataset_id:vm.ProjectID});
                router.push('/study/study_desc');
            })
            .catch(function(response){
                vm.is_processing=false;
                vm.errors=response;
                console.log("failed, response:",response)
            }); 
        },
        onCancel: function(){
            router.push('/study/study_desc');
        },
        handleFileUpload( file ){
            this.file = file;
        }
    },
    
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectType()
        {
          let project_type=this.$store.state.project_type;          
          if (project_type === 'microdata' || project_type === 'survey'){
            return 'microdata';
          }            
          return project_type;
        },
        currentImportOptions() {
            if (this.ProjectType === 'microdata' && this.import_options.microdata) {
                return this.import_options.microdata;
            }
            return {};
        }
    },  
    template: `
        <div class="import-options-component import-project-metadata container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <h1 class="page-card-title">
                        <v-icon class="page-card-title-icon">mdi-file-import-outline</v-icon>
                        {{$t("import_project_metadata")}}
                    </h1>
                </div>

                <div class="pa-5">
                    <div class="pissues-field-group" style="max-width: 560px;">
                        <label class="pissues-field-label">
                            <span v-if="ProjectType=='microdata'">{{$t("choose_ddi_xml_or_json_file")}}</span>
                            <span v-if="ProjectType!='microdata'">{{$t("choose_json_file")}}</span>
                        </label>
                        <v-file-input
                            v-model="file"
                            label=""
                            accept=".xml,.json"
                            prepend-icon=""
                            prepend-inner-icon="mdi-file-upload-outline"
                            truncate-length="50"
                            @change="handleFileUpload"
                            outlined
                            dense
                            hide-details
                            class="page-field"
                        ></v-file-input>
                    </div>

                    <div v-if="ProjectType=='microdata'" class="pt-3" style="border-top: 1px solid #eef0f5;">
                        <div class="pissues-body-title mb-3" style="font-size: 14px;">{{$t("import_options")}}</div>

                        <div class="ir-meta-grid">
                            <div v-for="(group, groupKey) in currentImportOptions" :key="groupKey">
                                <div class="pissues-field-label mb-2">{{$t(group.title)}}</div>
                                <div v-if="group.description" class="page-card-sub mb-2">{{$t(group.description)}}</div>
                                <v-checkbox
                                    v-for="(opt, opt_key) in group.options"
                                    :key="opt_key"
                                    :id="opt_key"
                                    :value="opt_key"
                                    v-model="import_options_selected"
                                    :label="$t(opt)"
                                    color="primary"
                                    dense
                                    hide-details
                                    class="mt-0 mb-2 er-gen-check"
                                ></v-checkbox>
                            </div>
                        </div>
                    </div>

                    <v-alert v-if="errors" type="error" dense text class="mt-4 mb-0">
                        <div class="font-weight-medium mb-1">{{$t("errors")}}</div>
                        <div>{{ errors.response && errors.response.data && errors.response.data.message ? errors.response.data.message : errors }}</div>
                    </v-alert>

                    <v-alert v-if="update_status=='completed' && errors==''" type="success" dense text class="mt-4 mb-0">
                        {{$t("update_completed")}},
                        <router-link :to="'/study/study_description/'" class="page-table-link">{{$t("view_documentation")}}</router-link>
                    </v-alert>

                    <div v-if="is_processing" class="idsd-loading pb-0 pt-4">
                        <v-progress-circular indeterminate width="2" :size="20" color="primary"></v-progress-circular>
                        <span>{{$t("processing_please_wait")}}</span>
                    </div>
                </div>

                <div v-if="!is_processing" class="pissues-form-actions">
                    <v-btn outlined small class="page-btn" @click="onCancel">
                        {{$t("cancel")}}
                    </v-btn>
                    <v-btn
                        color="primary"
                        small
                        depressed
                        class="page-btn page-btn-primary"
                        :disabled="!file"
                        @click="importDDI"
                    >
                        <v-icon left small>mdi-upload</v-icon>
                        {{$t("import_file")}}
                    </v-btn>
                </div>
            </v-card>
        </div>
    `    
});

