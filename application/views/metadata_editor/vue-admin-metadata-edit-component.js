//Edit admin metadata
const VueAdminMetadataEdit = Vue.component('admin-metadata-edit', {
    props: ['index', 'id'],
    data() {
        return {
            form_valid:false,
            is_dirty:false,
            is_metadata_loading:false,
            metadata_template:{},

            metadata_model:{},
            metadata_info:{},            
        }
    }, 
    mounted () {
        this.is_metadata_loading=true;
        this.loadMetadataTemplate();
        this.is_metadata_loading=false;
    },
    watch: {
        metadata_model: {
            handler: function (val, oldVal) {                
                if (this.is_metadata_loading){return;}
                if (_.isEmpty(oldVal)){return;}
                this.is_dirty=true;
            },
            deep: true
        }
    },
    methods: {        
        localValue: function(key){
            return _.get(this.metadata_model,key);
        },
        updateModelJson: function(val){
            this.$set(this,'metadata_model',val);
        },
        update: function (key, value){
            if (key.indexOf(".") !== -1 && this.metadata_model[key]){
                delete this.metadata_model[key];
            }

            _.set(this.metadata_model,key,value);
            this.metadata_model= _.cloneDeep(this.metadata_model);//need this to trigger reactivity
        },
        updateSection: function (obj){
            this.update(obj.key,obj.value);
        },
        findTemplateByItemKey: function (items,key){
            let item=null;
            let found=false;
            let i=0;

            while(!found && i<items.length){                
                if (items[i].key==key){
                    item=items[i];
                    found=true;
                }else{
                    if (items[i].items){
                        item=this.findTemplateByItemKey(items[i].items,key);
                        if (item){
                            found=true;
                        }
                    }
                }
                i++;                        
            }
            return item;
        },
        /*onModelInput: function(val){
            console.log("onModelInput", val);
            this.metadata_model=val;
        },*/

        momentDateUnix(date) {
            if (!date){
                return '';
            }

            return moment.unix(date).format("YYYY-MM-DD H:mm:ss");
        },
        removeEmpty: function(obj) {
            for (let key in obj){
                if (_.isEmpty(obj[key])){
                    delete obj[key];
                }
            }
        },
        removeEmptyValues: function (obj) {
            if (typeof obj !== "object" || obj === null) {
              return obj;
            }

            let vm=this;
          
            const newObj = Array.isArray(obj) ? [] : {};
          
            for (const key in obj) {
              if (obj.hasOwnProperty(key)) {
                const value = vm.removeEmptyValues(obj[key]);
                if (value !== null && value !== undefined && !vm.isEmptyObject(value) && value !== "") {
                  newObj[key] = value;
                }
              }
            }
          
            return newObj;
          },
          
          isEmptyObject: function(obj) {
            return typeof obj === "object" && Object.keys(obj).length === 0;
          },

       
        loadMetadataTemplate: function(){
            vm=this;
            let url=CI.base_url + '/api/admin-metadata/templates/'+ this.MetadataTypeNameParam;
            axios.get( url
            ).then(function(response){
                vm.metadata_template=response.data;
                vm.loadMetadata();
            })
            .catch(function(response){
                vm.errors=response;
                //alert("Failed: " + vm.erorrMessageToText(response));
                console.log("failed", response);
            });            
        },
        loadMetadata: function(){
            vm=this;
            this.is_metadata_loading=true;
            let url=CI.base_url + '/api/admin-metadata/data/'+ this.ProjectID + '/'+this.MetadataTemplateRaw.uid;
            axios.get( url
            ).then(function(response){
                if (response.data && response.data.data && !Array.isArray(response.data.data) && response.data.data.metadata){
                    if (vm.isEmptyObject(response.data.data.metadata)){
                        vm.metadata_model={};
                    }else{
                        vm.metadata_info=response.data.data;
                        vm.metadata_model=response.data.data.metadata;
                    }
                } else if (response.data && response.data.data && Array.isArray(response.data.data) && response.data.data.length === 0){
                    // Empty array response - no metadata exists yet
                    vm.metadata_model={};
                    vm.metadata_info={};
                }
                // Set is_dirty=false while is_metadata_loading is still true
                // This ensures the watcher won't fire (it returns early when is_metadata_loading is true)
                vm.is_dirty=false;
                // Use nextTick to set is_metadata_loading=false after Vue processes everything
                vm.$nextTick(function(){
                    vm.is_metadata_loading=false;
                });
            })
            .catch(function(response){
                vm.errors=response;
                vm.is_dirty=false;
                vm.is_metadata_loading=false;
                //alert("Failed: " + vm.erorrMessageToText(response));
                console.log("failed", response);
            });
        },
        deleteMetadata: function(){
            vm=this;
            if (!confirm(this.$t("confirm_delete_metadata"))){
                return;
            }

            let json_data={
                'project_id': this.ProjectID,
                'template_uid': this.MetadataTemplateRaw.uid
            };

            let url=CI.base_url + '/api/admin-metadata/data_remove/';
            axios.post( url, json_data
            ).then(function(response){
                vm.metadata_model={};
                alert(vm.$t("metadata_deleted"));
                vm.$router.push({name: 'metadata-types'});
            })
            .catch(function(response){
                vm.errors=response;
                alert("Failed: " + vm.erorrMessageToText(response));
            });
        },
        saveMetadata:function(){
            vm=this;
            let url=CI.base_url + '/api/admin-metadata/data/';

            let json_data={
                'metadata': this.removeEmptyValues(this.metadata_model),
                'project_id': this.ProjectID,
                'template_uid': this.MetadataTemplateRaw.uid
            };
            axios.post( url, json_data)
            .then(function(response){
                alert(vm.$t("saved"));
                // Load metadata will set is_dirty=false after updating the model
                vm.loadMetadata();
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
        navigateToChangeLog: function(){
            if (this.MetadataTemplateRaw && this.MetadataTemplateRaw.uid) {
                this.$router.push('/metadata-types/' + this.MetadataTemplateRaw.uid + '/change-log');
            }
        },
    },
    computed: {        
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectIDNO(){
            return this.$store.state.idno;
        },
        isProjectEditable(){
            return this.$store.getters.getUserHasEditAccess;
        },
        MetadataTemplateUidParam(){
            return this.$route.params.type_id;
        },
        MetadataTypeNameParam(){
            return this.$route.params.type_id;
        },
        MetadataTemplateRaw(){
            if (this.metadata_template && this.metadata_template.result){
                return this.metadata_template.result;
            }

            return {};
        },
        
        MetadataTemplate(){
            let key='metadata_container';
            let items=[]
            if (this.metadata_template && this.metadata_template.result && this.metadata_template.result.template && this.metadata_template.result.template.items){
                items= this.metadata_template.result.template.items;
            }
            
            let item=this.findTemplateByItemKey(items,key);
            return item;        
        },
        MetadataTemplateACL(){
            console.log("MetadataTemplateRaw", this.MetadataTemplateRaw);
            if (this.MetadataTemplateRaw && this.MetadataTemplateRaw.permissions){
                return this.MetadataTemplateRaw.permissions;
            }
            return [];
        },
        
        HasEditAccess(){            
            if (this.MetadataTemplateRaw && this.MetadataTemplateRaw.permissions){
                let permissions=this.MetadataTemplateRaw.permissions;
                for (let i=0; i<permissions.length; i++){
                    let perm=permissions[i];
                    if (perm.permissions=='edit' || perm.permissions=='admin'){
                        return true;
                    }
                }
            }
            return false;
        }        
    },
    template: `
        <div class="admin-metadata-edit-container container-fluid pt-5 mt-5 mb-5 pb-5">
            <template v-if="MetadataTemplate">
                <v-card class="page-card mb-4">
                    <div class="page-card-head">
                        <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                            <v-btn outlined small class="page-btn page-btn-icon" to="/metadata-types" :title="$t('Back')">
                                <v-icon small>mdi-arrow-left</v-icon>
                            </v-btn>
                            <div style="min-width: 0;">
                                <h1 class="page-card-title">
                                    <span class="text-truncate">{{MetadataTemplateRaw.name || $t("Edit")}}</span>
                                    <span v-if="!HasEditAccess" class="templates-badge is-error">{{$t("read_only")}}</span>
                                </h1>
                                <div v-if="MetadataTemplateRaw.uid" class="page-card-sub">
                                    <code class="schemas-code">{{MetadataTemplateRaw.uid}}</code>
                                </div>
                            </div>
                        </div>

                        <div v-if="HasEditAccess" class="page-card-actions">
                            <v-btn outlined small class="page-btn" @click="navigateToChangeLog">
                                <v-icon left small>mdi-history</v-icon>{{$t("Change log")}}
                            </v-btn>
                            <v-btn outlined small class="page-btn page-btn-danger" @click="deleteMetadata">
                                <v-icon left small>mdi-delete</v-icon>{{$t("delete")}}
                            </v-btn>
                            <v-btn outlined small class="page-btn" to="/metadata-types">{{$t("cancel")}}</v-btn>
                            <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="saveMetadata">
                                {{$t("save")}}<span v-if="is_dirty" class="ml-1">*</span>
                            </v-btn>
                        </div>
                        <div v-else class="page-card-actions">
                            <v-btn outlined small class="page-btn" @click="navigateToChangeLog">
                                <v-icon left small>mdi-history</v-icon>{{$t("Change log")}}
                            </v-btn>
                        </div>
                    </div>
                </v-card>

                <div class="schemas-detail-grid admin-meta-grid">
                    <v-card class="page-card section-form admin-meta-form">
                        <div class="pa-5">
                            <div v-for="(column,idx_col) in MetadataTemplate.items" scope="row" :key="column.key">
                                <template v-if="column.type=='section'">
                                    <form-section
                                        :parentElement="metadata_model"
                                        :value="localValue(column.key)"
                                        :columns="column.items"
                                        :title="column.title"
                                        :path="column.key"
                                        :field="column"
                                        @sectionUpdate="updateSection($event)"
                                    ></form-section>
                                </template>
                                <template v-else>
                                    <form-input
                                        :value="localValue(column.key)"
                                        :field="column"
                                        @input="update(column.key, $event)"
                                    ></form-input>
                                </template>
                            </div>
                        </div>
                    </v-card>

                    <v-card class="page-card schemas-detail-side">
                        <div class="schemas-side-section">
                            <div class="schemas-side-title">Details</div>
                            <dl class="admin-meta-dl">
                                <div><dt>UID</dt><dd><code class="schemas-code">{{MetadataTemplateRaw.uid}}</code></dd></div>
                                <div><dt>Name</dt><dd>{{MetadataTemplateRaw.name}}</dd></div>
                                <div v-if="metadata_info.created"><dt>Created</dt><dd>{{momentDateUnix(metadata_info.created)}}</dd></div>
                                <div v-if="metadata_info.changed"><dt>Updated</dt><dd>{{momentDateUnix(metadata_info.changed)}}</dd></div>
                                <div v-if="metadata_info.cr_username"><dt>Created By</dt><dd>{{metadata_info.cr_username}}</dd></div>
                                <div v-if="metadata_info.ch_username"><dt>Updated By</dt><dd>{{metadata_info.ch_username}}</dd></div>
                            </dl>
                        </div>

                        <div class="schemas-side-section">
                            <div class="schemas-side-title">Metadata</div>
                            <div class="admin-meta-json">
                                <json-edit :value="metadata_model" @input="updateModelJson($event)"></json-edit>
                            </div>
                        </div>
                    </v-card>
                </div>
            </template>
        </div>
    `
})


