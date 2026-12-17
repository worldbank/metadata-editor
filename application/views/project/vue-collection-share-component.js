Vue.component('vue-collection-share', {
    props: ['value','projects','collections','existing'],
    data() {
        return {
            selected: [],
            filter: '',
            search: '',     // filter, applied after a short pause in typing
            open: []        // ids of the open branches
        }
    },
    watch: {
        filter: function() {
            this.applyFilter();
        }
    },
    mounted: async function(){        
    },
    methods: {
        applyFilter: _.debounce(function() {
            this.search = (this.filter || '').trim();
            this.open = collectionBranchesWithMatches(this.collections, this.search);
        }, 250),
        shareWithCollection: function() {
            this.$emit('share-with-collection', 
                {
                    'collections':this.selected,
                    'projects':this.projects
                }
            );
            this.selected=[];
            this.filter='';
            this.dialog=false;
        },
        close: function() {
            this.selected=[];
            this.filter='';
            this.dialog=false;
        },        
        errorResponseMessage: function(error) {
        if (error.response.data.error) {
            return error.response.data.error;
        }

        if (error.response){
            return JSON.stringify(error.response.data);
        }

        return JSON.stringify(error);
    },
    },
    computed:{
        existingIds: function() {
            return (this.existing || []).map(function(id){ return String(id); });
        },
        // collections the project is already in are shown but can't be picked again
        treeItems: function() {
            var existing = this.existingIds;
            var mark = function(items) {
                return (items || []).map(function(item) {
                    var copy = Object.assign({}, item);
                    copy.disabled = existing.indexOf(String(item.id)) !== -1;
                    if (item.items) {
                        copy.items = mark(item.items);
                    }
                    return copy;
                });
            };
            return mark(this.collections);
        },
        projectCount: function() {
            return (this.projects || []).length;
        },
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
        <div class="vue-collection-share">
            <v-dialog v-if="projects" v-model="dialog" scrollable max-width="560" content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">
                            {{ $t('add_to_collection') }}
                            <span v-if="projectCount > 1" class="page-dialog-count">{{ projectCount }}</span>
                        </div>
                        <v-btn icon small @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body collection-share-body">
                        <p class="page-dialog-help">{{ projectCount > 1 ? $t('add_to_collection_help_many', { count: projectCount }) : $t('add_to_collection_help') }}</p>
                        <template v-if="collections && collections.length">
                            <v-text-field
                                v-model="filter"
                                class="collection-share-filter page-field"
                                :placeholder="$t('filter_collections')"
                                prepend-inner-icon="mdi-magnify"
                                outlined
                                dense
                                hide-details
                                clearable
                            ></v-text-field>
                            <div class="collection-share-tree">
                                <v-treeview
                                    :items="treeItems"
                                    item-children="items"
                                    item-key="id"
                                    item-text="title"
                                    v-model="selected"
                                    :search="search"
                                    :open.sync="open"
                                    selectable
                                    selection-type="independent"
                                    selected-color="primary"
                                    dense
                                >
                                    <template v-slot:prepend="{ open, item }">
                                        <v-icon small>{{ open && item.items && item.items.length ? 'mdi-folder-open-outline' : 'mdi-folder-outline' }}</v-icon>
                                    </template>
                                    <template v-slot:append="{ item }">
                                        <span v-if="item.disabled" class="collection-share-added">{{ $t('already_added') }}</span>
                                    </template>
                                </v-treeview>
                            </div>
                        </template>
                        <div v-else class="collection-share-empty">{{ $t('no_collections_available') }}</div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="close">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="selected.length==0" @click="shareWithCollection">
                            {{ selected.length ? $t('add_count', { count: selected.length }) : $t('add') }}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
