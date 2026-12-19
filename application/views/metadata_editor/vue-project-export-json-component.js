/// Project export json component
Vue.component('project-export-json-component', {
    props:['value'],
    data () {
        return {
            options: {
                export_fields: 'public',
                include_external_resources: false,
                include_admin_metadata: false,
                include_indicator_notes: false
            },//'public',
            base_url: CI.base_url
        }
      },
    mounted: function(){
    },
    watch:{
    },
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectIDNo(){
            return this.$store.state.idno;
        },
        isIndicator(){
            return ['indicator', 'timeseries'].indexOf(this.$store.getters.getProjectType) !== -1;
        },
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        }
    },
    methods:{        
        exportJson: async function(){

            let url_params=[];
            if (this.options.include_external_resources){
                url_params.push('external_resources=1');
            }

            if (this.options.include_admin_metadata){
                url_params.push('admin_metadata=1');
            }

            if (this.isIndicator && this.options.include_indicator_notes){
                url_params.push('indicator_notes=1');
            }

            if (this.options.export_fields=='public'){
                url_params.push('exc_private=1');
            }

            if (url_params.length>0){
                window.open(this.base_url + '/api/editor/json/'+this.ProjectID+'?'+url_params.join('&'), '_blank');
            }else{
                window.open(this.base_url + '/api/editor/json/'+this.ProjectID, '_blank');
            }

            this.dialog=false;
        }        
    },     
    template: `
        <div class="project-export-json-component">
            <v-dialog v-model="dialog" max-width="520" scrollable persistent content-class="page-dialog" style="z-index:5000">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t('export_project_json')}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="dialog=false">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <v-radio-group
                            v-model="options.export_fields"
                            mandatory
                            dense
                            hide-details
                            class="mt-0 pt-0 mb-4 er-gen-check"
                        >
                            <v-radio
                                :label="$t('export_all_fields')"
                                value="all"
                                color="primary"
                                class="mb-2"
                            ></v-radio>
                            <v-radio
                                :label="$t('exclude_private_fields')"
                                value="public"
                                color="primary"
                            ></v-radio>
                        </v-radio-group>

                        <div class="pt-3" style="border-top: 1px solid #eef0f5;">
                            <v-checkbox
                                v-model="options.include_external_resources"
                                label="Include external resources"
                                color="primary"
                                dense
                                hide-details
                                class="mt-0 mb-2 er-gen-check"
                            ></v-checkbox>

                            <v-checkbox
                                v-model="options.include_admin_metadata"
                                label="Include administrative metadata"
                                color="primary"
                                dense
                                hide-details
                                class="mt-0 mb-2 er-gen-check"
                            ></v-checkbox>

                            <v-checkbox
                                v-if="isIndicator"
                                v-model="options.include_indicator_notes"
                                label="Include data notes"
                                color="primary"
                                dense
                                hide-details
                                class="mt-0 mb-0 er-gen-check"
                            ></v-checkbox>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="dialog=false">
                            {{$t('close')}}
                        </v-btn>
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="exportJson">
                            <v-icon left small>mdi-download</v-icon>
                            {{$t('export')}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `    
});

