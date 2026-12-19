/// thumbnail
Vue.component('project-thumbnail', {
    data: function () {    
        return {
            show_dialog:false,
            file:'',
            thumbnail:'',
            image_error:false,
            errors:[],
            base_asset_url: CI.base_asset_url,
            placeholder_thumbnail: CI.base_asset_url + '/files/placeholder.png'
        }
    },
    created: function(){
        this.thumbnail=CI.base_url + '/api/editor/thumbnail/'+ this.ProjectID;
    },
    methods:{
        handleFileUpload( event ){
            this.file = event.target.files[0];
        },
        imageLoadError: function()
        {
            this.image_error=true;
        },
        RemoveThumbnail: function(){
            let url=CI.base_url + '/api/files/delete_thumbnail/'+ this.ProjectID;
            vm=this;
            axios.post(url)
            .then(function(response){
                vm.thumbnail=vm.placeholder_thumbnail
                vm.show_dialog=false;
            })
            .catch(function(response){
                vm.errors=response;
                alert("Failed to remove thumbnail", response.data.message);
            });
        },
        UploadThumbnail: function(){
            let formData = new FormData();
            formData.append('file', this.file);

            vm=this;
            this.errors='';
            let url=CI.base_url + '/api/files/'+ this.ProjectID + '/thumbnail';

            axios.post( url,
                formData,
                {
                    headers: {
                        'Content-Type': 'multipart/form-data'
                    }
                }
            ).then(function(response){
                vm.image_error=false;
                vm.thumbnail=CI.base_url + '/api/editor/thumbnail/'+ vm.ProjectID + '/?_r=' + Date.now();
                vm.show_dialog=false;
            })
            .catch(function(response){
                vm.errors=response;
                alert("Failed to upload thumbnail", response.data.message);
            });
        }   
    },
    
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        }
    },  
    template: `
        <div class="thumbnail-component">
            <div class="thumb-preview" @click="show_dialog=true">
                <v-img
                    :lazy-src="base_asset_url + '/files/placeholder.png'"
                    max-height="200"
                    aspect-ratio="1"
                    contain
                    :src="thumbnail"
                    class="thumb-preview-img"
                >
                    <v-btn
                        fab
                        x-small
                        depressed
                        class="thumb-preview-btn"
                        @click.stop="show_dialog=true"
                        :title="$t('upload_thumbnail')"
                    >
                        <v-icon small>mdi-pencil</v-icon>
                    </v-btn>
                </v-img>
            </div>

            <v-dialog v-model="show_dialog" max-width="480" content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t("upload_thumbnail")}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="show_dialog=false">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div class="pissues-field-group mb-0">
                            <label class="pissues-field-label">{{$t("upload_thumbnail")}}</label>
                            <v-file-input
                                id="xcustomFile"
                                label=""
                                accept="image/jpeg,image/png,image/gif"
                                outlined
                                dense
                                hide-details
                                prepend-icon=""
                                prepend-inner-icon="mdi-image-outline"
                                truncate-length="40"
                                class="page-field"
                                @change="file = $event || ''"
                            ></v-file-input>
                            <div class="page-card-sub mt-1">{{$t("allowed_file_types")}}: jpg, jpeg, gif, png</div>
                        </div>

                        <v-alert v-if="errors && errors.length > 0" type="error" dense text class="mt-3 mb-0">
                            {{errors}}
                        </v-alert>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn page-btn-danger" @click="RemoveThumbnail">
                            {{$t("remove")}}
                        </v-btn>
                        <v-spacer></v-spacer>
                        <v-btn outlined small class="page-btn" @click="show_dialog=false">
                            {{$t("cancel")}}
                        </v-btn>
                        <v-btn
                            color="primary"
                            small
                            depressed
                            class="page-btn page-btn-primary"
                            :disabled="!file"
                            @click="UploadThumbnail()"
                        >
                            {{$t("upload")}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `    
});

