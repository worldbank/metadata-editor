Vue.component('dialog-datafile-replace', {
    props:['value','file_id'],
    data() {
        return {
            selection:[],
            file:null,
            import_options:{
                data_update:'replace',
            },
            errors:[],
            success:'',
            is_processing:false
        }
    }, 
    mounted: function () {
        
    },      
    methods: {   
        closeDialog: function(){
            this.dialog = false;
            this.$emit('selected', this.selection);
            this.selection = [];
            //this.$refs.fileUpload.value=null;
            this.errors=[];
            this.success='';
        },
        handleFileUpload(event)
        {
            this.file = event;
            this.errors='';
            //this.checkFileExists();
        },
        replaceFile(){            
            let formData = new FormData();
            formData.append('file', this.file);

            let vm=this;
            let url=CI.base_url + '/api/data/replace_datafile/'+ this.ProjectID + '/' + this.file_id;
            this.errors=[];
            this.is_processing=true;
            this.success='';

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function (response) {
                console.log(response);
                vm.success="File replaced successfully";
                vm.$emit('file-replaced', 
                {
                    'status':'success',
                    'file_id':this.file_id
                });
                console.log("event triggered");
                
                vm.is_processing=false;
            })
            .catch(function (error) {
                console.log(error);
                var msg = (error && error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : ((error && error.message) || 'File replace failed');
                vm.errors.push(msg);
                vm.is_processing=false;
            })            
        }
    },
    computed: {
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        },        
        ProjectID(){
            return this.$store.state.project_id;
        }        
    },
    template: `
        <div class="vue-dialog-datafile-replace-component" style="z-index:7000">

            <!-- dialog -->
            <v-dialog v-model="dialog" max-width="600" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div>
                            <h2 class="page-dialog-title">Replace data file</h2>
                            <div class="page-card-sub">Replace the data file with a new file. The new file must have the same structure as the original file.</div>
                        </div>
                        <v-btn icon small class="page-dialog-close" :disabled="is_processing==true" @click="closeDialog">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div class="pissues-field-group mb-0">
                            <label class="pissues-field-label" for="customFile">Select a file (CSV, DTA, SAV)</label>
                            <v-file-input
                                accept=".csv,.dta,.sav"
                                outlined
                                truncate-length="50"
                                dense
                                hide-details
                                clearable
                                prepend-icon=""
                                prepend-inner-icon="mdi-paperclip"
                                class="page-field"
                                @change="handleFileUpload( $event )"
                                ref="fileUpload"
                            ></v-file-input>
                        </div>

                        <v-alert v-if="errors && errors.length>0" type="error" dense text class="mt-3 mb-0" style="max-height:240px;overflow:auto;">
                            <div v-for="(error, idx) in errors" :key="'rep-err-' + idx">{{error}}</div>
                        </v-alert>

                        <v-alert v-if="success" type="success" dense text class="mt-3 mb-0">
                            {{success}}
                        </v-alert>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" :disabled="is_processing==true" @click="closeDialog">
                            Close
                        </v-btn>
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" :loading="is_processing==true" :disabled="!file || is_processing==true" @click="replaceFile">
                            Replace file
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
            <!-- end dialog -->

        </div>
    `
});

