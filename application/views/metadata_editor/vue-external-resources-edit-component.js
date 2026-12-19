//external resources
const VueExternalResourcesEdit= Vue.component('external-resources-edit', {
    props: ['index'],
    data() {
        return {
            errors:[],
            is_dirty:false,
            is_saving:false,
            is_deleting:false,
            attachment_pending:false,
            resource_template:'',
            selected_datafile_ids:[],
            dc_types:{                
                "doc/adm":"Document, Administrative [doc/adm]",
                "doc/anl":"Document, Analytical [doc/anl]",
                "doc/oth":"Document, Other [doc/oth]",
                "doc/qst":"Document, Questionnaire [doc/qst]",
                "doc/ref":"Document, Reference [doc/ref]",
                "doc/rep":"Document, Report [doc/rep]",
                "doc/tec":"Document, Technical [doc/tec]",
                "aud":"Audio [aud]",
                "dat":"Database [dat]",
                "map":"Map [map]",
                "dat/micro":"Microdata File [dat/micro]",
                "pic":"Photo [pic]",
                "prg":"Program [prg]",
                "tbl":"Table [tbl]",
                "vid":"Video [vid]",
                "web":"Web Site [web]"
            }
        }
    },
    mounted: function(){
        this.loadResourceTemplate();
        this.loadDatafileLinks();
    }, 
    watch: {
        Resource: {
            handler: function (val, oldVal) {
                if (!oldVal){
                    this.loadDatafileLinks();
                    return;
                }
                this.is_dirty=true;
                this.errors='';
            },
            deep: true,
            immediate: true
        }
    },
    beforeRouteLeave(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    beforeRouteUpdate(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    methods: {
        localValue: function(key)
        {
            console.log("searching for local value path",key,this.Resource, _.get(this.Resource,key));
            //remove 'variable_groups.' from key
            //key=key.replace('variable_groups.','');
            return _.get(this.Resource,key);
        },
        // resolves true when the user may leave the page
        showUnsavedMessage: function(){
            if (this.is_dirty){
                return PageConfirm.leaveUnsaved(this, this.attachment_pending ? this.$t("confirm_unsaved_changes_file_not_uploaded") : '');
            }
            if (this.attachment_pending){
                return PageConfirm.leaveUnsaved(this, this.$t("confirm_file_not_uploaded"));
            }
            return Promise.resolve(true);
        },
        getResourceByID: function(){
            this.ExternalResources.forEach((resource, index) => {                
                if (resource.id==this.ActiveResourceIndex){
                    console.log(":resource",resource, this.ActiveResourceIndex);
                    return this.ExternalResources[index];
                }
            });
        },
        loadResourceTemplate: function(){
            vm=this;
            let url=CI.base_url + '/api/templates/default/resource';

            axios.get( url
            ).then(function(response){
                vm.resource_template=response.data.result;
            })
            .catch(function(response){
                console.log("loadResourceTemplate",response);
                alert(vm.$t("failed_to_load_template"));
            });
        },
        validateFormThen: function(callback) {
            const vm = this;
            const form = vm.$root.$refs.form;
            if (!form || typeof form.validate !== 'function') {
                callback();
                return;
            }
            form.validate().then(function(isValid) {
                if (!isValid) {
                    vm.is_saving = false;
                    alert(vm.$t('validation_errors') || 'Validation errors');
                    return;
                }
                callback();
            });
        },
        saveResource: function()
        {
            const vm = this;
            if (vm.attachment_pending) {
                return;
            }
            vm.errors = '';
            vm.is_saving = true;

            vm.validateFormThen(function() {
                const url = CI.base_url + '/api/resources/' + vm.ProjectID + '/' + vm.Resource['id'];

                axios.post(url, vm.Resource, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }).then(function(response) {
                    const resourceId = vm.Resource['id'];
                    const done = function() {
                        vm.$store.dispatch('loadExternalResources', { dataset_id: vm.ProjectID });
                        vm.is_dirty = false;
                        vm.is_saving = false;
                        router.push('/external-resources');
                    };
                    if (vm.isMicrodataResource && !vm.isGeneratedResource) {
                        vm.saveDatafileLinks(resourceId).then(done).catch(function(err) {
                            vm.is_saving = false;
                            alert(vm.$t('microdata_links_save_failed') || 'Resource saved but data file links failed: ' + (err.message || err));
                            done();
                        });
                    } else {
                        done();
                    }
                }).catch(function(response) {
                    vm.errors = response;
                    vm.is_saving = false;
                });
            });
        },
        cancelSave: function(){
            this.$store.dispatch('loadExternalResources',{dataset_id:this.ProjectID});
            router.push('/external-resources');
        },
        deleteResource: function() {
            if (!this.Resource || !this.Resource.id) {
                return;
            }
            const vm = this;
            PageConfirm.ask({
                title: vm.$t('delete_resource'),
                message: vm.$t('confirm_delete_resource', { title: vm.Resource.title || vm.$t('untitled') }),
                confirmLabel: vm.$t('delete'),
                danger: true
            }).then(function(ok) {
                if (!ok) {
                    return;
                }
                vm.is_deleting = true;
                const url = CI.base_url + '/api/resources/delete/' + vm.ProjectID + '/' + vm.Resource.id;
                axios.post(url)
                    .then(function() {
                        vm.is_dirty = false;
                        vm.$store.dispatch('loadExternalResources', { dataset_id: vm.ProjectID });
                        router.push('/external-resources');
                    })
                    .catch(function(response) {
                        vm.is_deleting = false;
                        alert(vm.$t('failed_operation') + ': ' + vm.errorMessageToText(response));
                    });
            });
        },
        errorMessageToText: function(error) {
            if (!error || !error.response || !error.response.data) {
                return error && error.message ? error.message : '';
            }
            if (error.response.data.errors) {
                let error_text = '';
                for (let key in error.response.data.errors) {
                    error_text += error.response.data.errors[key] + '\n';
                }
                return error_text;
            }
            return error.response.data.message || '';
        },
        setFilename: function(filename){
            Vue.set(this.Resource, 'filename', filename);
        },
        findTemplateByItemKey: function (items,key){
            let item=null;
            let found=false;
            let i=0;

            while(!found && i<items.length){
                console.log("searching", items[i].key, key);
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
        updateSection: function (obj)
        {            
            if (obj.key.indexOf(".") !== -1 && this.Resource[obj.key]){
                delete this.Resource[obj.key];
            }
            Vue.set(this.Resource,obj.key,obj.value);
        },
        isMicrodataDctype: function(dctype) {
            return dctype && String(dctype).indexOf('dat/micro') !== -1;
        },
        loadDatafileLinks: function() {
            if (!this.Resource || !this.isMicrodataDctype(this.Resource.dctype)) {
                this.selected_datafile_ids = [];
                return;
            }
            const vm = this;
            const url = CI.base_url + '/api/resources/datafile_links/' + this.ProjectID + '/' + this.Resource.id;
            axios.get(url)
                .then(function(response) {
                    if (response.data && response.data.links) {
                        vm.selected_datafile_ids = response.data.links.map(function(link) {
                            return link.file_id;
                        });
                    }
                })
                .catch(function() {
                    vm.selected_datafile_ids = [];
                });
        },
        saveDatafileLinks: function(resourceId) {
            const links = this.selected_datafile_ids.map(function(fileId) {
                return { file_id: fileId, link_type: 'associated' };
            });
            const url = CI.base_url + '/api/resources/datafile_links/' + this.ProjectID + '/' + resourceId;
            return axios.post(url, { links: links });
        },
        excludeRecursiveResourceTemplateFields: function (items, keys_remove){
            let new_items=[];
            let vm=this;
            items.forEach(function(item){
                if (!keys_remove.includes(item.key)){
                    if (item.items){
                        item.items=vm.excludeRecursiveResourceTemplateFields(item.items,keys_remove);
                    }
                    new_items.push(item);
                }
            });
            return new_items;
        },
    },
    computed: {
        isProjectEditable(){
            return this.$store.getters.getUserHasEditAccess;
        },
        ExternalResources(){
          return this.$store.state.external_resources;
        },
        ActiveResourceIndex(){
            return this.$route.params.index;
        },
        Resource(){
            return this.$store.state.external_resources.find(resource => {
                return resource.id == this.ActiveResourceIndex
            });
        },        
        ProjectID(){
            return this.$store.state.project_id;
        },
        isMicrodataResource(){
            return this.Resource && this.isMicrodataDctype(this.Resource.dctype);
        },
        isGeneratedResource(){
            return this.Resource && this.Resource.source_type === 'generated';
        },
        ResourceTemplate(){
            let vm=this;
            let key='resource_container';
            let excluded_field_keys=['filename'];
            let items=[]
            if (this.resource_template && this.resource_template.template && this.resource_template.template.items){
                items= this.resource_template.template.items;
            }
            
            let item=this.findTemplateByItemKey(items,key);

            // the attachment card below sets filename
            if (item && item.items){
                item.items=vm.excludeRecursiveResourceTemplateFields(item.items,excluded_field_keys);
            }

            return item;        
        },
        microdataEditSubtitle(){
            if (!this.isMicrodataResource){
                return null;
            }
            if (this.isGeneratedResource){
                return this.$t('generated_microdata_resource') || 'Generated microdata resource';
            }
            return this.$t('manual_microdata_resource') || 'Manual microdata resource';
        },

    },
    template: `
        <div class="container-fluid edit-resource-container metadata-form">

            <section style="display: flex; flex-flow: column;height: calc(100vh - 140px);" v-if="Resource">

            <v-card class="page-card resource-head">
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">{{ Resource.title || $t("edit_resource") }}</h5>
                            <div class="page-card-sub">{{$t("edit_resource")}}<span v-if="microdataEditSubtitle"> · {{ microdataEditSubtitle }}</span></div>
                        </div>
                        <div class="page-card-actions">
                            <field-help-toggle></field-help-toggle>
                            <v-btn class="page-btn" outlined small @click="cancelSave" :disabled="is_saving || is_deleting">{{$t("cancel")}}</v-btn>
                            <v-btn 
                                color="primary" 
                                class="page-btn page-btn-primary"
                                depressed
                                small 
                                @click="saveResource" 
                                :disabled="!isProjectEditable || is_saving || is_deleting || attachment_pending"
                                :loading="is_saving">
                                {{$t("save_resource")}} <span v-if="is_dirty">*</span>
                            </v-btn>
                            <v-menu v-if="isProjectEditable" offset-y left>
                                <template v-slot:activator="{ on, attrs }">
                                    <v-btn class="page-btn page-btn-icon" outlined small v-bind="attrs" v-on="on" :aria-label="$t('more_options')" :disabled="is_saving || is_deleting" :loading="is_deleting">
                                        <v-icon small>mdi-dots-horizontal</v-icon>
                                    </v-btn>
                                </template>
                                <v-list dense>
                                    <v-list-item @click="deleteResource">
                                        <v-list-item-icon><v-icon small color="red">mdi-delete-outline</v-icon></v-list-item-icon>
                                        <v-list-item-title class="red--text">{{ $t('delete') }}</v-list-item-title>
                                    </v-list-item>
                                </v-list>
                            </v-menu>
                        </div>
                    </div>

                    <v-card-text v-if="errors && errors.response">
                        <v-alert type="error" v-if="errors.response.data && errors.response.data.errors">
                            <div v-if="typeof errors.response.data.errors === 'object'">
                                <div v-for="(error, key) in errors.response.data.errors" :key="key">
                                    {{ error }}
                                </div>
                            </div>
                            <div v-else>{{errors.response.data.errors}}</div>
                        </v-alert>
                        <v-alert type="error" v-else-if="errors.response.data && errors.response.data.message">
                            {{errors.response.data.message}}
                        </v-alert>
                        <v-alert type="error" v-else>{{errors.response}}</v-alert>
                    </v-card-text>
                </v-card>


            <v-card class="page-card section-form resource-form" style="flex: 1;overflow:auto;">
            <v-card-text class="mb-5" v-if="ResourceTemplate && ResourceTemplate.items">

            <div  v-for="(column,idx_col) in ResourceTemplate.items" scope="row" :key="column.key"  >
            
                <template v-if="column.type=='section'">
                
                    <form-section
                        :parentElement="Resource"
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
            
            

            <microdata-resource-details
                v-if="isMicrodataResource"
                :resource-id="Resource.id"
                :source-type="Resource.source_type"
                :bundle-type="Resource.bundle_type"
                :filename="Resource.filename"
                :editable-links="!isGeneratedResource"
                :selected-file-ids.sync="selected_datafile_ids"
                :can-edit="isProjectEditable"
            ></microdata-resource-details>

            <resource-attachment
                v-if="!isMicrodataResource || !isGeneratedResource"
                :value="Resource.filename || ''"
                :project-id="ProjectID"
                :resource-id="Resource.id"
                :disabled="!isProjectEditable || is_saving"
                @input="setFilename"
                @pending="attachment_pending = $event"
            ></resource-attachment>

            </v-card-text>

            </v-card>

        </section>
        </div>
    `
});


