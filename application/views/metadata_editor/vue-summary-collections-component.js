///Collections for the project
Vue.component('vue-summary-collections', {
    props:[],
    data: function () {    
        return {
            project_collections: [],
            dialog_share_collection: false,
            dialog_share_collection_options: {},
        }
    },
    created: function(){    
        this.loadProjectCollections();
    },

    watch:{
        dialog_share_collection: function(){
            if(this.dialog_share_collection == false){
                this.loadProjectCollections();
            }
        }
    },
    
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        canEdit(){
            return this.$store.getters.getUserHasEditAccess;
        },
    },
    methods:{        
        loadProjectCollections: function(){
            let vm = this;
            let url = CI.base_url + '/api/editor/collections/' + this.ProjectID;

            axios.get(url)
            .then(response => {
                vm.project_collections = response.data.collections;
            })
            .catch(function (e) {
                console.log(e);

                let message = vm.$extractErrorMessage(e);
                vm.$alert(message, { color: 'error'});
            });            
        },
        getCollectionsList: async function() {
            let url = CI.base_url + '/api/collections/tree';
            let response = await axios.get(url);
  
            if (response.status == 200) {
              return response.data.collections;
            }
  
            return response.data;
        },
        addProjectToCollection: async function() {
            let vm = this;
            try {
                let collections = await this.getCollectionsList();

                this.dialog_share_collection_options = {
                    'collections': collections,
                    'projects': [this.ProjectID]
                };
                this.dialog_share_collection = true;
            } catch (e) {
                console.log("shareProject error", e);
                let message = vm.$extractErrorMessage(e);
                vm.$alert(message, { color: 'error'});
            }
        },  
        onAddProjectsToCollection: async function(obj) {
            let vm = this;
            try {
              let form_data = obj;
              let url = CI.base_url + '/api/collections/add_projects';
  
              let response = await axios.post(url,
                form_data
              );
  
              this.dialog_share_collection = false;              
              this.loadProjectCollections();
            } catch (e) {
                console.log("addProjectsToCollection error", e);
                let message = vm.$extractErrorMessage(e);
                vm.$alert(message, { color: 'error'});
            }
          },
          removeFromCollection: async function(collection) {
            let vm = this;
            const confirmed = await PageConfirm.ask({
              title: this.$t('remove'),
              message: this.$t('remove_from_collection_confirm', { title: collection.title }),
              confirmLabel: this.$t('remove'),
              danger: true
            });
            if (!confirmed) {
              return false;
            }

            try {
              let form_data = {
                'projects': this.ProjectID,
                'collections': collection.id
              };
              let url = CI.base_url + '/api/collections/remove_projects/';
  
              let response = await axios.post(url,
                form_data
              );
  
              this.loadProjectCollections();
            } catch (e) {
              console.log("removeCollection error", e);
              let message = vm.$extractErrorMessage(e) || vm.$t('failed');
              await vm.$alert(message, { color: 'error'});
            }
          },
    },    
    template: `
    <div class="project-collections-component">
        <v-card class="page-card">
            <div class="page-card-head">
                <h6 class="page-card-title">
                    {{$t("Collections")}}
                    <span v-if="project_collections.length" class="page-group-count">{{project_collections.length}}</span>
                </h6>
                <div class="page-card-actions">
                    <v-btn v-if="canEdit" class="page-btn" outlined small @click="addProjectToCollection">
                        <v-icon small>mdi-folder-plus-outline</v-icon>{{$t("add_to_collection")}}
                    </v-btn>
                </div>
            </div>
            <div class="ov-card-body">
                <div v-if="project_collections.length==0" class="ov-empty">{{$t("no_collections")}}</div>
                <div v-else class="ov-tags ov-collections">
                    <span v-for="collection in project_collections" :key="collection.id" class="ov-tag">
                        <v-icon x-small class="ov-tag-icon">mdi-folder-outline</v-icon>
                        {{collection.title}}
                        <button v-if="canEdit" type="button" class="ov-tag-remove" @click="removeFromCollection(collection)" :title="$t('remove')" :aria-label="$t('remove')">
                            <v-icon x-small>mdi-close</v-icon>
                        </button>
                    </span>
                </div>
            </div>
        </v-card>

        <vue-collection-share v-model="dialog_share_collection" v-bind="dialog_share_collection_options" :existing="project_collections.map(function(c){ return c.id; })" v-on:share-with-collection="onAddProjectsToCollection"></vue-collection-share>
    </div>
    `
});
