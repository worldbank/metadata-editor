Vue.component('vue-collection-remove-dialog', {
    props: ['value', 'collections', 'project_id'],
    data() {
        return {        
            is_processing: false
        }
    },
    methods: {            
        removeCollectionFromList: function(collection_id){
            let index = this.collections.findIndex(x => x.id === collection_id);
            if (index > -1) {
                Vue.delete(this.collections, index);
            }
        },
        removeFromCollection: async function(project_id, collection_id) {
            const confirmed = await PageConfirm.ask({
                title: this.$t('remove_from_collection'),
                message: this.$t('confirm_remove_project_from_collection'),
                confirmLabel: this.$t('remove'),
                danger: true
            });
            if (!confirmed) {
                return false;
            }

            this.is_processing = true;
            try {
                await axios.post(CI.site_url + '/api/collections/remove_projects/', {
                    'projects': project_id,
                    'collections': collection_id
                });
                this.$emit('collection-removed', 1);
                this.removeCollectionFromList(collection_id);
            } catch (e) {
                console.log("removeCollection error", e);
                this.$alert(this.$extractErrorMessage(e), { color: 'error' });
            } finally {
                this.is_processing = false;
            }
        }
    },
    computed:{
        dialog: {
            get: function () {
                return this.value;
            },
            set: function (newValue) {
                this.$emit('input', newValue);               
            }
       },
    },
    template: `
        <div class="vue-collection-remove-dialog">
            <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('collections') }}</div>
                        <v-btn icon small @click="dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div class="share-people">
                            <div v-for="collection in collections" :key="collection.id" class="share-person">
                                <v-icon small>mdi-folder-outline</v-icon>
                                <div class="share-person-main" :title="collection.path || collection.title">
                                    <div class="share-person-name">{{ collection.title }}</div>
                                </div>
                                <v-btn icon x-small class="share-remove" :disabled="is_processing" @click="removeFromCollection(collection.sid, collection.id)" :title="$t('remove')" :aria-label="$t('remove') + ' ' + collection.title">
                                    <v-icon small>mdi-trash-can-outline</v-icon>
                                </v-btn>
                            </div>
                            <div v-if="!collections || !collections.length" class="share-empty">{{ $t('no_collections') }}</div>
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="dialog = false">{{ $t('done') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
