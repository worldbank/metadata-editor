//external resources
const VueExternalResourcesCreate= Vue.component('external-resources-create', {
    props: ['index'],
    data() {
        return {
            file:null,
            uploadedFileName:'',
            errors:[],
            errors_file_upload:[],
            is_dirty:false,
            is_saving:false,
            is_uploading:false,
            attachment_type:'',
            resource:{},
            selected_datafile_ids:[],
            attachment_url:'',
            resource_template:'',
            resource_template_custom_fields:[ "filename" ], //fields not to render
            upload_file_exists:false,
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
            },
            deep: true
        },
        attachment_url: function(val){
            this.is_dirty=true;
            this.errors=''; 
        },
        file: function(val){
            this.is_dirty=true;
            this.errors=''; 
        }
    },
    beforeRouteLeave(to, from, next) {
        if (!this.showUnsavedMessage()){
            return false;
        }
        next();
    },
    beforeRouteUpdate(to, from, next) {
        if (!this.showUnsavedMessage()){
            return false;
        }
        next();
    },
    methods: {
        localValue: function(key){
            return _.get(this.Resource,key);
        },
        showUnsavedMessage: function(){
            if (this.is_dirty){
                // Warn if file is selected but not uploaded
                if (this.attachment_type=='file' && this.file && this.file instanceof File && !this.uploadedFileName){
                    if (!confirm(this.$t("confirm_unsaved_changes_file_not_uploaded") || "You have unsaved changes and a file selected but not uploaded. Are you sure you want to leave?")){
                        return false;
                    }
                } else {
                    if (!confirm(this.$t("confirm_unsaved_changes"))){
                        return false;
                    }
                }
            } else if (this.attachment_type=='file' && this.file && this.file instanceof File && !this.uploadedFileName){
                // File selected but not uploaded, and no other changes
                if (!confirm(this.$t("confirm_file_not_uploaded") || "You have selected a file but not uploaded it. Are you sure you want to leave?")){
                    return false;
                }
            }
            return true;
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
                if (!isValid) {
                    vm.is_saving = false;
                    vm.is_uploading = false;
                    alert(vm.$t('validation_errors') || 'Validation errors');
                    return;
                }
                callback();
            });
        },
        saveResource: function()
        {
            const vm = this;
            vm.errors = '';

            if (vm.attachment_type == 'url') {
                vm.Resource.filename = vm.attachment_url;
            } else if (vm.attachment_type == 'file') {
                if (vm.file && vm.file instanceof File && !vm.uploadedFileName) {
                    vm.errors = vm.$t('file_must_be_uploaded_before_saving');
                    vm.is_saving = false;
                    alert(vm.$t('Please upload the file first') || 'Please upload the file first. Click the Upload button in the file upload component.');
                    return;
                }
                vm.Resource.filename = vm.uploadedFileName || '';
            } else {
                vm.Resource.filename = vm.attachment_type == 'url' ? vm.attachment_url : '';
            }

            if (vm.errors != '') {
                return false;
            }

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
                        vm.is_uploading = false;
                        router.push('/external-resources');
                    };
                    if (resourceId && vm.isMicrodataResource && vm.selected_datafile_ids.length > 0) {
                        vm.saveDatafileLinks(resourceId).then(done).catch(function(err) {
                            vm.is_saving = false;
                            vm.is_uploading = false;
                            alert(vm.$t('microdata_links_save_failed') || 'Resource saved but data file links failed: ' + (err.message || err));
                            done();
                        });
                    } else {
                        done();
                    }
                }).catch(function(response) {
                    vm.errors = response;
                    vm.is_saving = false;
                    vm.is_uploading = false;
                });
            });
        },
        cancelSave: function(){
            this.$store.dispatch('loadExternalResources',{dataset_id:this.ProjectID});
            router.push('/external-resources');
        },
        uploadFile: function ()
        {
            this.is_saving=true;
            this.errors='';
            
            // If file attachment type and file is selected but not uploaded yet, prevent saving
            if (this.attachment_type=='file' && this.file && this.file instanceof File && !this.uploadedFileName){
                this.is_saving=false;
                alert(this.$t("Please upload the file first") || "Please upload the file first. Click the 'Upload' button in the file upload component.");
                return;
            }
            
            this.saveResource();
        },
        handleFileUploadComplete: function(event){
            this.uploadedFileName = event.filename;
            this.Resource.filename = event.filename;
            this.file = null;
            this.is_uploading = false;
            this.is_dirty = true;
            
            this.resourceFileExists();
        },
        handleFileUploadError: function(event){
            this.is_uploading = false;
            this.errors_file_upload = event;
            this.is_saving = false;
            alert(this.$t("failed_to_upload_file") + ": " + (event.message || this.$t("unknown_error")));
        },
        handleFileUploadProgress: function(event){
            this.is_uploading = true;
        },
        handleFileSelect: function(event){
            const selectedFile = event.file || event;
            
            // Only set file if it's actually a File object
            if (selectedFile && selectedFile instanceof File) {
                this.file = selectedFile;
                this.uploadedFileName = '';
                this.errors = '';
                this.attachment_type = 'file';
                this.resourceFileExists();
            } else {
                this.handleFileCleared();
            }
        },
        handleFileCleared: function(){
            this.file = null;
            this.uploadedFileName = '';
            this.errors = '';

            if (this.attachment_type == 'file') {
                this.attachment_type = '';
            }

            if (this.Resource && this.Resource.filename) {
                this.Resource.filename = '';
            }
            this.upload_file_exists = false;
        },
        isValidUrl: function(string) {
            let url;
            
            try {
              url = new URL(string);
            } catch (_) {
              return false;  
            }
          
            return url.protocol === "http:" || url.protocol === "https:";
        },
        resourceFileExists: function()
        {
            const fileName = this.uploadedFileName || (this.file ? this.file.name : '');
            
            if (!fileName){
                this.upload_file_exists = false;
                return false;
            }

            formData= new FormData();
            formData.append('file_name', fileName);
            formData.append('doc_type', 'documentation');

            vm=this;
            let url=CI.base_url + '/api/files/exists/'+ this.ProjectID;

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.upload_file_exists = response.data.exists ? true : false;
            })
            .catch(function(response){
                console.log("resourceFileExists",response);
                vm.upload_file_exists = false;
            });    
        },
        resourceDeleteFile: function()
        {
            if (!confirm(this.$t("confirm_delete_file"))){
                return false;
            }

            vm=this;
            let formData= new FormData();
            let url=CI.base_url + '/api/files/delete_resource_file/'+ this.ProjectID + '/' + this.Resource['id'];

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.Resource.filename='';
                vm.file = null;
                vm.uploadedFileName = '';
                vm.upload_file_exists = false;
                vm.attachment_type = '';
                if (vm.$refs.fileUpload) {
                    vm.$refs.fileUpload.clearFile();
                }
            })
            .catch(function(response){
                vm.errors=response;
                alert(vm.$t("failed_to_delete_file"));
            });    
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
        ResourceAttachmentType()
        {
            if (this.isValidUrl(this.Resource.filename)){
                return 'url';
            }

            return 'file';
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        ResourceFileExists(){
            return this.resourceFileExists();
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
                                @click="uploadFile" 
                                :disabled="!isProjectEditable || is_saving || is_uploading || (attachment_type=='file' && file && file instanceof File && !uploadedFileName)"
                                :loading="is_saving || is_uploading">
                                {{$t("Save")}} <span v-if="is_dirty || (attachment_type=='file' && file && file instanceof File && !uploadedFileName)">*</span>
                            </v-btn>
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
                        
            <v-card outlined class="mt-4 sub-card attachment-card">
                <v-card-title class="sub-card-title">{{ $t('resource_attachment') }}</v-card-title>

            <v-card-text>
            <div>                
                <div class="attachment-current">                    
                    {{Resource.filename}}
                    <span v-if="Resource.filename">
                        <i class="mdi mdi-check-circle text-success" title="File attached"></i>
                        <button type="button" class="attachment-remove" @click="resourceDeleteFile">{{$t("remove")}}</button>
                    </span>
                    <span v-else>{{$t("no_file_attached")}}</span>
                    
                    <div v-if="attachment_type=='file' && file && file instanceof File && !uploadedFileName" class="attachment-pending">
                        <strong>{{file.name}}</strong> {{$t("file_selected_but_not_uploaded") || "File selected but not uploaded. Click 'Upload' button to upload the file."}}
                    </div>
                </div>

                <div class="form-check mt-2" >
                    <input class="form-check-input" type="radio" name="gridRadios" id="gridRadios1" value="file" v-model="attachment_type" >
                    <label class="form-check-label" for="gridRadios1">
                    {{$t("upload_file")}}
                    </label>
                </div>

                <div class="file-group form-field m-1 p-3 border-bottom">
                    <div class="bg-white">                    
                        <resumable-file-upload
                            ref="fileUpload"
                            :project-id="ProjectID"
                            file-type="documentation"
                            :disabled="!isProjectEditable || is_saving"
                            @file-selected="handleFileSelect"
                            @file-cleared="handleFileCleared"
                            @upload-complete="handleFileUploadComplete"
                            @upload-error="handleFileUploadError"
                            @upload-progress="handleFileUploadProgress"
                        ></resumable-file-upload>
                        
                    </div>     
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="radio" name="gridRadios" id="gridRadios2" value="url" v-model="attachment_type">
                    <label class="form-check-label" for="gridRadios2">
                    {{$t("url")}}
                    </label>
                </div>

                <div class="form-group form-field m-1 p-3">
                    <v-text-field
                        v-model="attachment_url"
                        outlined
                        dense
                        hide-details
                        prepend-inner-icon="mdi-link"
                        :label="$t('url')"
                        @focus="attachment_type='url'"
                        @click="attachment_type='url'"
                        :disabled="!isProjectEditable || is_saving"
                    ></v-text-field>
                </div>

            </div>
            </v-card-text>
            </v-card>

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


