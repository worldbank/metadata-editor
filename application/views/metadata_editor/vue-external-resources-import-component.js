//external resources import from RDF/JSON
Vue.component('external-resources-import', {
    props: ['index'],
    data() {
        return {
            file:'',
            errors:[]
        }
    }, 
    created () {
        //this.loadDataFiles();
    },   
    methods: {        
        uploadResources: async function(){
            this.errors=[];
            let formData = new FormData();
            formData.append('file', this.file);

            vm=this;
            let url=CI.base_url + '/api/resources/import/'+ this.ProjectID;

            await axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.$store.dispatch('loadExternalResources',{dataset_id:vm.ProjectID});
                router.push('/external-resources');
            })
            .catch(function(err){
                if (err.response.data && err.response.data.message){
                    vm.errors.push(err.response.data.message);
                }
                else{
                    vm.errors.push('An error occurred');
                }
                console.log("error",err);
            });
        },
        handleFileUpload( event ){
            this.file = event;            
            this.errors=[];            
        },
    },
    computed: {
        ExternalResources()
        {
          return this.$store.state.external_resources;
        },
        ProjectID(){
            return this.$store.state.project_id;
        }
    },
    template: `
        <div class="external-resources-import-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                        <v-btn outlined small class="page-btn page-btn-icon" to="/external-resources" :title="$t('Back')">
                            <v-icon small>mdi-arrow-left</v-icon>
                        </v-btn>
                        <div style="min-width: 0;">
                            <h1 class="page-card-title">Import external resources</h1>
                            <div class="page-card-sub">Allowed file types: RDF, JSON</div>
                        </div>
                    </div>
                </div>

                <div class="pa-5">
                    <div class="pissues-field-group mb-0" style="max-width: 520px;">
                        <label class="pissues-field-label">Resource file</label>
                        <v-file-input
                            label=""
                            outlined
                            truncate-length="50"
                            dense
                            hide-details
                            prepend-icon=""
                            prepend-inner-icon="mdi-paperclip"
                            class="page-field"
                            @change="handleFileUpload($event)"
                            ref="fileUpload"
                        ></v-file-input>
                    </div>

                    <v-alert v-if="errors && errors.length > 0" type="error" dense text class="mt-4 mb-0">
                        <div class="font-weight-medium mb-1">Errors:</div>
                        <div v-for="(error, idx) in errors" :key="idx">{{error}}</div>
                    </v-alert>
                </div>

                <div class="pissues-form-actions">
                    <v-btn outlined small class="page-btn" to="/external-resources">{{$t("cancel") || "Cancel"}}</v-btn>
                    <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="uploadResources">
                        <v-icon left small>mdi-upload</v-icon>
                        Import file
                    </v-btn>
                </div>
            </v-card>
        </div>
    `
})


