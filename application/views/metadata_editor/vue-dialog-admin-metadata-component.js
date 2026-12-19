//admin metadata selection dialog
Vue.component('vue-dialog-admin-metadata-component', {
    props:['value'],
    data() {
        return {            
            errors: '',
        }
    }, 
    methods: {
        enableAdminMetadata: function(template_uid){
            vm=this;            
            let url=CI.base_url + '/api/admin-metadata/attach/';
            let json_data={
                'project_id': this.ProjectID,
                'template_uid': template_uid
            };
            
            axios.post( url, json_data
            ).then(function(response){
                // Reload metadata types list to update the store
                vm.$store.dispatch('loadMetadataTypesList', {});
            })
            .catch(function(response){
                vm.errors=response;
            });            
        },
        disableAdminMetadata: function(template_uid){
            vm=this;
            let url=CI.base_url + '/api/admin-metadata/detach/';
            let json_data={
                'project_id': this.ProjectID,
                'template_uid': template_uid
            };
            axios.post( url, json_data
            ).then(function(response){
                // Reload metadata types list to update the store
                vm.$store.dispatch('loadMetadataTypesList', {});
            })
            .catch(function(response){
                vm.errors=response;
            });
        },
        toggleMetadata: function(template){
            vm=this;
            if (template.is_active){
                vm.enableAdminMetadata(template.uid);
            }else{
                vm.disableAdminMetadata(template.uid);
            }
        },
        dialogClose: function(){
            this.$emit('dialog-close', true);
            this.dialog=false;
        },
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
        },
        ProjectIDNO(){
            return this.$store.state.idno;
        },
        AdminMetadataTemplates(){
            return this.$store.getters.getAdminMetadataTemplates;
        }        
    },
    template: `
        <div class="vue-dialog-component">
            <v-dialog v-model="dialog" max-width="520" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t("administrative_metadata_templates")}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="dialogClose">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div v-if="AdminMetadataTemplates.length==0" class="page-empty-state">
                            {{$t("No metadata templates available")}}
                        </div>

                        <v-simple-table v-else class="idsd-data-table admin-meta-dialog-table">
                            <template v-slot:default>
                                <tbody>
                                    <tr v-for="template in AdminMetadataTemplates" :key="template.uid">
                                        <td style="width:44px">
                                            <v-checkbox
                                                @click="toggleMetadata(template)"
                                                color="primary"
                                                v-model="template.is_active"
                                                :disabled="template.has_data"
                                                dense
                                                hide-details
                                                class="ma-0 pa-0"
                                            ></v-checkbox>
                                        </td>
                                        <td>
                                            <div class="font-weight-medium">{{template.name}}</div>
                                            <div v-if="template.description" class="text-caption text--secondary">{{template.description}}</div>
                                        </td>
                                    </tr>
                                </tbody>
                            </template>
                        </v-simple-table>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="dialogClose">Close</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});

