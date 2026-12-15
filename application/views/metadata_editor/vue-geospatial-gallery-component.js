/// Geospatial gallery component
/// Pictures from External resources (type contains "pic"), shown as a
/// thumbnail grid; a click opens a larger view with previous / next.
Vue.component('geospatial-gallery', {
    props:['value'],
    data: function () {
        return {
            viewer: false,
            current: 0
        }
    },
    computed: {
        ExternalResources()
        {
          return this.$store.state.external_resources || [];
        },
        ExternalResourcesImages()
        {
            let images=[];
            let base_url=CI.base_url;
            for (let i=0;i<this.ExternalResources.length;i++){
                let resource=this.ExternalResources[i];

                //if dctype contains [pic]; resources without a type are skipped
                if (resource && typeof resource.dctype === 'string' && resource.dctype.indexOf("pic")>=0){
                    images.push({
                        id: resource.id,
                        title: resource.title || resource.filename || '',
                        filename: resource.filename || '',
                        src: base_url + '/api/resources/download/'+resource.sid + '/'+resource.id
                    });
                }
            }
            return images;
        },
        currentImage(){
            return this.ExternalResourcesImages[this.current] || null;
        },
        ProjectType(){
            return this.$store.state.project_type;
        }
    },
    watch: {
        ExternalResourcesImages(images){
            if (this.current >= images.length) {
                this.current = Math.max(0, images.length - 1);
            }
            if (!images.length) {
                this.viewer = false;
            }
        }
    },
    methods:{
        open(index){
            this.current = index;
            this.viewer = true;
        },
        prev(){
            const n = this.ExternalResourcesImages.length;
            if (n) { this.current = (this.current - 1 + n) % n; }
        },
        next(){
            const n = this.ExternalResourcesImages.length;
            if (n) { this.current = (this.current + 1) % n; }
        },
        onKey(e){
            if (e.key === 'ArrowLeft') { this.prev(); }
            if (e.key === 'ArrowRight') { this.next(); }
        },
        editResource(id){
            this.viewer = false;
            this.$router.push('/external-resources/' + id);
        },
        goToResources(){
            this.$router.push('/external-resources');
        },
        addPicture(){
            this.$router.push('/external-resources/create');
        }
    },
    template: `
            <div class="geospatial-gallery-component m-3">
                <v-card class="page-card">
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">{{$t('image_gallery')}}</h5>
                            <div class="page-card-sub" v-if="ExternalResourcesImages.length">
                                {{ExternalResourcesImages.length}} {{ExternalResourcesImages.length === 1 ? 'image' : 'images'}}
                            </div>
                        </div>
                        <div class="page-card-actions">
                            <v-btn class="page-btn" outlined small @click="goToResources">
                                <v-icon small left>mdi-folder-multiple-outline</v-icon>{{$t('external_resources')}}
                            </v-btn>
                        </div>
                    </div>

                    <div v-if="ProjectType!='geospatial'" class="page-empty-state">
                        <v-icon size="40">mdi-image-off-outline</v-icon>
                        <div>The image gallery is available for geospatial projects.</div>
                    </div>

                    <div v-else-if="!ExternalResourcesImages.length" class="page-empty-state">
                        <v-icon size="40">mdi-image-multiple-outline</v-icon>
                        <div class="page-empty-title">No images yet</div>
                        <div>Pictures added under External resources, with the type Photo, appear here.</div>
                        <v-btn v-if="$store.getters.getUserHasEditAccess" class="page-btn mt-2" outlined small @click="addPicture">
                            <v-icon small left>mdi-plus</v-icon>Add a picture
                        </v-btn>
                    </div>

                    <div v-else class="gallery-grid">
                        <button v-for="(item,i) in ExternalResourcesImages" :key="item.id"
                            type="button" class="gallery-tile" @click="open(i)"
                            :aria-label="item.title">
                            <span class="gallery-thumb">
                                <img :src="item.src" :alt="item.title" loading="lazy">
                            </span>
                            <span class="gallery-caption">
                                <span class="gallery-title">{{item.title}}</span>
                                <span class="gallery-file" v-if="item.filename && item.filename !== item.title">{{item.filename}}</span>
                            </span>
                        </button>
                    </div>
                </v-card>

                <v-dialog v-model="viewer" max-width="1100" content-class="gallery-viewer">
                    <v-card v-if="currentImage" @keydown="onKey" tabindex="0">
                        <div class="page-card-head">
                            <div class="gallery-viewer-head">
                                <h5 class="page-card-title">{{currentImage.title}}</h5>
                                <div class="page-card-sub">
                                    {{current + 1}} of {{ExternalResourcesImages.length}}
                                    <span v-if="currentImage.filename"> · {{currentImage.filename}}</span>
                                </div>
                            </div>
                            <div class="page-card-actions">
                                <v-btn class="page-btn" outlined small @click="editResource(currentImage.id)">
                                    <v-icon small left>mdi-pencil-outline</v-icon>Edit resource
                                </v-btn>
                                <v-btn icon small @click="viewer=false" aria-label="Close">
                                    <v-icon>mdi-close</v-icon>
                                </v-btn>
                            </div>
                        </div>
                        <div class="gallery-stage">
                            <v-btn v-if="ExternalResourcesImages.length > 1" class="gallery-nav gallery-nav-prev" fab small depressed @click="prev" aria-label="Previous image">
                                <v-icon>mdi-chevron-left</v-icon>
                            </v-btn>
                            <img :src="currentImage.src" :alt="currentImage.title">
                            <v-btn v-if="ExternalResourcesImages.length > 1" class="gallery-nav gallery-nav-next" fab small depressed @click="next" aria-label="Next image">
                                <v-icon>mdi-chevron-right</v-icon>
                            </v-btn>
                        </div>
                    </v-card>
                </v-dialog>
            </div>
            `
});
