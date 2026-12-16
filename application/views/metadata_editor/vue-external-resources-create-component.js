//external resources
const VueExternalResourcesCreate= Vue.component('external-resources-create', {
    props: ['index'],
    provide: {
        validateImmediately: false
    },
    data() {
        return {
            errors:[],
            is_dirty:false,
            is_saving:false,
            resource:{},
            selected_datafile_ids:[],
            resource_template:'',
            attachment_pending:false,
            has_invalid_fields:false,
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
    }, 
    watch: {
        Resource: {
            handler: function (val, oldVal) {
                if (!oldVal){return;}
                this.is_dirty=true;
                this.errors='';
                this.has_invalid_fields=false;
            },
            deep: true
        }
    },
    beforeRouteLeave(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    beforeRouteUpdate(to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    methods: {
        localValue: function(key){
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
        loadResourceTemplate: function(){
            vm=this;
            let url=CI.base_url + '/api/templates/default/resource';

            axios.get( url
            ).then(function(response){
                vm.resource_template=response.data.result;
            })
            .catch(function(response){
                alert(vm.$t("failed_to_load_template"));
            });
        },
        addResource:function(){

            vm=this;
            let url=CI.base_url + '/api/resources/'+ this.ProjectID;

            formData={
                "title": vm.$t("untitled"),
                "dctype" :"doc/oth"
            }

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.$store.dispatch('loadExternalResources',{dataset_id:vm.ProjectID});
                router.push('/external-resources/'+response.data.resource.id);
            })
            .catch(function(response){
                vm.errors=response;
                alert(vm.$t("failed") + ": " + vm.erorrMessageToText(response));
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
                vm.has_invalid_fields = !isValid;
                if (!isValid) {
                    vm.is_saving = false;
                    vm.scrollToFirstError();
                    return;
                }
                callback();
            });
        },
        scrollToFirstError: function() {
            const vm = this;
            vm.$nextTick(function() {
                const error = vm.$el.querySelector('.resource-form .field-error');
                if (!error) {
                    return;
                }
                const field = error.closest('.form-field') || error;
                field.scrollIntoView({ behavior: 'smooth', block: 'center' });
                const input = field.querySelector('input, textarea');
                if (input) {
                    input.focus({ preventScroll: true });
                }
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
                const url = CI.base_url + '/api/resources/' + vm.ProjectID;

                axios.post(url, vm.Resource, {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }).then(function(response) {
                    const resourceId = response.data && response.data.resource ? response.data.resource.id : null;
                    const done = function() {
                        vm.$store.dispatch('loadExternalResources', { dataset_id: vm.ProjectID });
                        vm.is_dirty = false;
                        vm.is_saving = false;
                        router.push('/external-resources');
                    };
                    if (resourceId && vm.isMicrodataResource && vm.selected_datafile_ids.length > 0) {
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
        setFilename: function(filename){
            Vue.set(this.Resource, 'filename', filename);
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
        saveDatafileLinks: function(resourceId) {
            const links = this.selected_datafile_ids.map(function(fileId) {
                return { file_id: fileId, link_type: 'associated' };
            });
            const url = CI.base_url + '/api/resources/datafile_links/' + this.ProjectID + '/' + resourceId;
            return axios.post(url, { links: links });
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
            return this.resource;
        },        
        ProjectID(){
            return this.$store.state.project_id;
        },
        isMicrodataResource(){
            return this.isMicrodataDctype(this.Resource && this.Resource.dctype);
        },
        ResourceTemplate(){
            let vm=this;
            let key='resource_container';
            let excluded_field_keys=[
                "filename"
            ];
            
            let items=[]
            if (this.resource_template && this.resource_template.template && this.resource_template.template.items){
                items= this.resource_template.template.items;
            }
            
            let item=this.findTemplateByItemKey(items,key);

            if (item && item.items){
                //remove excluded fields
                item.items=vm.excludeRecursiveResourceTemplateFields(item.items,excluded_field_keys);
            }

            return item;        
        },    

    },
    template: `
        <div class="container-fluid edit-resource-container metadata-form">

            <section style="display: flex; flex-flow: column;height: calc(100vh - 140px);" v-if="Resource">

            <v-card class="page-card resource-head">
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">{{$t("Create new resource")}}</h5>
                        </div>
                        <div class="page-card-actions">
                            <field-help-toggle></field-help-toggle>
                            <v-btn class="page-btn" outlined small @click="cancelSave" :disabled="is_saving">{{$t("cancel")}}</v-btn>
                            <v-btn 
                                color="primary" 
                                class="page-btn page-btn-primary"
                                depressed
                                small 
                                @click="saveResource" 
                                :disabled="!isProjectEditable || is_saving || attachment_pending"
                                :loading="is_saving">
                                {{$t("save_resource")}} <span v-if="is_dirty">*</span>
                            </v-btn>
                        </div>
                    </div>

                    <v-card-text v-if="has_invalid_fields">
                        <v-alert type="error" dense outlined class="mb-0">{{$t("fix_highlighted_fields")}}</v-alert>
                    </v-card-text>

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
                        
            <resource-attachment
                :value="Resource.filename || ''"
                :project-id="ProjectID"
                :disabled="!isProjectEditable || is_saving"
                @input="setFilename"
                @pending="attachment_pending = $event"
            ></resource-attachment>

            <v-card v-if="isMicrodataResource" outlined class="mt-4 sub-card">
                <v-card-text>
                    <microdata-resource-datafile-links
                        v-model="selected_datafile_ids"
                        :disabled="!isProjectEditable || is_saving"
                    ></microdata-resource-datafile-links>
                </v-card-text>
            </v-card>

            </v-card-text>

            </v-card>
            
        </section>
        </div>
    `
});


