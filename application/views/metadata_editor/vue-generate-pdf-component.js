/// project generate pdf documentation
Vue.component('generate-pdf', {
    props:['value'],
    data: function () {    
        return {            
            is_processing:false,
            pdf_generated:false,
            pdf_info:{},
            available_templates:[],
            selected_template:'',
            include_private_fields:false,
            include_external_resources:false,
            include_variable_list:true,
            include_variable_details:true
        }
    },
    created: async function(){
        await this.getPdfInfo();
        await this.loadTemplates();
    },
    methods:{                       
        generatePDF: function()
        {
            this.is_processing=true;
            this.pdf_generated=false;
            let url=CI.base_url + '/api/editor/generate_pdf/'+this.ProjectID;
            
            // Build query parameters
            let params = new URLSearchParams();
            if (this.selected_template) {
                params.append('template_uid', this.selected_template);
            }
            if (this.include_private_fields) {
                params.append('include_private_fields', '1');
            }
            if (this.include_external_resources) {
                params.append('include_external_resources', '1');
            }
            if (this.isMicrodataProject) {
                params.append('include_variable_list', this.include_variable_list ? '1' : '0');
                params.append('include_variable_details', this.include_variable_details ? '1' : '0');
            }
            
            if (params.toString()) {
                url += '?' + params.toString();
            }
            
            let vm=this;
            return axios
                .get(url)
                .then(function (response) {
                    console.log(response);
                    vm.is_processing=false;
                    vm.pdf_generated=true;
                    vm.getPdfInfo();
                })
                .catch(function (error) {
                    alert(JSON.stringify(error.response));
                    console.log(error);
                    vm.is_processing=false;
                });                
        },
        downloadPDF: function()
        {
            let url=CI.base_url + '/api/editor/pdf/'+this.ProjectID;
            window.open(url, '_blank');
        },
        getPdfInfo: function()
        {
            let url=CI.base_url + '/api/editor/pdf_info/'+this.ProjectID;
            let vm=this;
            return axios
                .get(url)
                .then(function (response) {
                    console.log(response);
                    vm.pdf_info=response.data.info;
                })
                .catch(function (error) {
                    console.log(error);
                    vm.pdf_info={};
                });                
        },
        momentAgo(date) {
            let utc_date = moment(date, "YYYY-MM-DD HH:mm:ss").toDate();
            return moment.utc(date).fromNow();
        },
        loadTemplates: function() {
            let url = CI.base_url + '/api/templates/list/' + this.ProjectType;
            let vm = this;
            return axios
                .get(url)
                .then(function (response) {
                    vm.available_templates = response.data.result || [];
                    // Load project's current template
                    vm.loadProjectTemplate();
                })
                .catch(function (error) {
                    console.log('Error loading templates:', error);
                    vm.available_templates = [];
                });
        },
        loadProjectTemplate: function() {
            let url = CI.base_url + '/api/editor/basic_info/' + this.ProjectID;
            let vm = this;
            return axios
                .get(url)
                .then(function (response) {
                    if (response.data.project && response.data.project.template_uid) {
                        vm.selected_template = response.data.project.template_uid;
                    }
                })
                .catch(function (error) {
                    console.log('Error loading project template:', error);
                });
        },
        
    },    
    computed: {        
        ProjectID(){
            return this.$store.state.project_id;
        },        
        ProjectType(){
            return this.$store.state.project_type;
        },
        isMicrodataProject(){
            return this.ProjectType === 'survey' || this.ProjectType === 'microdata';
        },
        PdfLink()
        {
            return CI.base_url + '/api/editor/pdf/'+this.ProjectID;
        },
        templateOptions() {
            const options = [
                { text: this.$t("use_default_template"), value: '' }
            ];
            
            this.available_templates.forEach(template => {
                options.push({
                    text: `${template.name} (${template.template_type}${template.lang ? ', ' + template.lang : ''})`,
                    value: template.uid
                });
            });
            
            return options;
        }
    },  
    template: `
        <div class="pdf-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div>
                        <h1 class="page-card-title">
                            <v-icon class="page-card-title-icon">mdi-file-pdf-box</v-icon>
                            {{$t("pdf_documentation")}}
                        </h1>
                        <div class="page-card-sub">{{$t("pdf_documentation_note")}}</div>
                    </div>
                </div>

                <div class="pa-5">
                    <div class="pissues-field-group" style="max-width: 480px;">
                        <label class="pissues-field-label">{{$t("select_template")}}</label>
                        <v-select
                            v-model="selected_template"
                            :items="templateOptions"
                            label=""
                            outlined
                            dense
                            hide-details
                            class="page-field"
                        ></v-select>
                    </div>

                    <div class="pdf-options-list">
                        <v-checkbox
                            v-model="include_private_fields"
                            :label="$t('include_private_fields')"
                            :hint="$t('include_private_fields_desc')"
                            persistent-hint
                            color="primary"
                            dense
                            class="er-gen-check mt-0 mb-3"
                        ></v-checkbox>

                        <v-checkbox
                            v-model="include_external_resources"
                            :label="$t('include_external_resources')"
                            :hint="$t('include_external_resources_desc')"
                            persistent-hint
                            color="primary"
                            dense
                            class="er-gen-check mt-0 mb-3"
                        ></v-checkbox>

                        <template v-if="isMicrodataProject">
                            <v-checkbox
                                v-model="include_variable_list"
                                :label="$t('include_variable_list')"
                                :hint="$t('include_variable_list_desc')"
                                persistent-hint
                                color="primary"
                                dense
                                class="er-gen-check mt-0 mb-3"
                            ></v-checkbox>

                            <v-checkbox
                                v-model="include_variable_details"
                                :label="$t('include_variable_details')"
                                :hint="$t('include_variable_details_desc')"
                                persistent-hint
                                color="primary"
                                dense
                                class="er-gen-check mt-0 mb-0"
                            ></v-checkbox>
                        </template>
                    </div>

                    <div v-if="is_processing" class="idsd-loading pb-0 pt-4">
                        <v-progress-circular indeterminate size="20" width="2" color="primary"></v-progress-circular>
                        <span>{{$t("processing_please_wait")}}</span>
                    </div>
                </div>

                <div class="pissues-form-actions">
                    <v-btn
                        v-if="pdf_info && pdf_info.created"
                        outlined
                        small
                        class="page-btn pissues-btn-success"
                        @click="downloadPDF()"
                    >
                        <v-icon left small>mdi-download</v-icon>
                        {{$t("download_pdf")}} ({{$t("created")}} {{momentAgo(pdf_info.created)}})
                    </v-btn>
                    <v-btn
                        color="primary"
                        small
                        depressed
                        class="page-btn page-btn-primary"
                        :disabled="is_processing"
                        :loading="is_processing"
                        @click="generatePDF()"
                    >
                        <v-icon left small>mdi-file-pdf-box</v-icon>
                        {{$t("generate_pdf")}}
                    </v-btn>
                </div>
            </v-card>
        </div>
    `
});

