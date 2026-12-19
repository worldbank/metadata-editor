//metadata types
const VueMetadataTypes = Vue.component('metadata-types', {
    props: [],
    data() {
        return {
            metadata_types:[],            
        }
    }, 
    mounted () {
        this.loadMetadataTypes();
    },
    watch: {
    },
    methods: {
        momentDateUnix(date) {
            if (!date){
                return '';
            }

            return moment.unix(date).format("YYYY-MM-DD H:mm:ss");
        },

       loadMetadataTypes: function(){
            vm=this;
            //let url=CI.base_url + '/api/admin-metadata/templates/';
            let url=CI.base_url + '/api/admin-metadata/templates_by_project/' + this.ProjectID;
            axios.get( url
            ).then(function(response){
                console.log("MetadataType",response.data);
                vm.metadata_types=response.data;
            })
            .catch(function(response){
                vm.errors=response;
                //alert("Failed: " + vm.erorrMessageToText(response));
                console.log("failed", response);
            });            
        },
        deleteMetadata: function(){
            vm=this;
            if (!confirm("Are you sure you want to delete this metadata?")){
                return;
            }

            let json_data={
                'project_id': this.ProjectIDNO,
                'metadata_type_name': this.MetadataType.name
            };

            let url=CI.base_url + '/api/metadata/data_remove/';
            axios.post( url, json_data
            ).then(function(response){
                vm.metadata_model={};
                alert("Metadata deleted");
                vm.$router.push({name: 'metadata-types'});
            })
            .catch(function(response){
                vm.errors=response;
                alert("Failed: " + vm.erorrMessageToText(response));
            });
        },

        erorrMessageToText: function(error){
            let error_text = '';
            if (error.response.data.errors) {
                for (let key in error.response.data.errors) {
                    error_text += error.response.data.errors[key] + '\n';
                }
            } else {
                error_text = error.response.data.message;
            }
            return error_text;
        },
    },
    computed: {        
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectIDNO(){
            return this.$store.state.idno;
        },
        MetadataTypes(){
            if (this.metadata_types && this.metadata_types.result){
                return this.metadata_types.result;
            }

            return [];
        },
        activeMetadataTypes(){
            return this.MetadataTypes.filter(function(item){
                return item && item.is_active;
            });
        },
    },
    template: `
        <div class="metadata-types-container container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card" v-if="MetadataTypes">
                <div class="page-card-head">
                    <h1 class="page-card-title">{{$t("Administrative metadata")}}</h1>
                    <span v-if="activeMetadataTypes.length > 0" class="data-explorer-range">
                        {{ activeMetadataTypes.length }}
                    </span>
                </div>

                <div class="pa-5">
                    <v-simple-table v-if="activeMetadataTypes.length > 0" class="idsd-data-table">
                        <template v-slot:default>
                            <thead>
                                <tr>
                                    <th class="text-left">{{$t("UID")}}</th>
                                    <th class="text-left">{{$t("Name")}}</th>
                                    <th class="text-left">{{$t("Description")}}</th>
                                    <th class="text-right" style="width:110px">{{$t("Actions")}}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="metadata_type in activeMetadataTypes" :key="metadata_type.uid">
                                    <td>
                                        <router-link :to="'/metadata-types/' + metadata_type.uid" class="page-table-link">
                                            <code class="schemas-code">{{metadata_type.uid}}</code>
                                        </router-link>
                                    </td>
                                    <td>
                                        <router-link :to="'/metadata-types/' + metadata_type.uid" class="page-table-link">
                                            {{metadata_type.name}}
                                        </router-link>
                                    </td>
                                    <td class="text--secondary">{{metadata_type.description}}</td>
                                    <td class="text-right">
                                        <v-btn outlined small class="page-btn" :to="'/metadata-types/' + metadata_type.uid">
                                            {{$t("Edit")}}
                                        </v-btn>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </v-simple-table>

                    <div v-else class="page-empty-state">
                        {{$t("No metadata templates available")}}
                    </div>
                </div>
            </v-card>
        </div>
    `
});


