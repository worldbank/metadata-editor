Vue.component('vue-tag-filter', {
    props: ['value'],
    data() {
        return {
            selected_tags: [],
            search: null,
            tags: [],
            is_loading: false
        }
    },
    watch: {
        search(val) {
            if (val === null || val === undefined) return
            this.searchTags();
        }
    },
    methods: {
        searchTags: _.debounce(function() {
            let vm = this;
            let keywords = (vm.search && vm.search.trim()) || '';
            if (!keywords) {
                vm.is_loading = false;
                return;
            }
            vm.is_loading = true;
            axios.get(CI.site_url + '/api/tags?search=' + encodeURIComponent(keywords) + '&limit=50&offset=0')
            .then(response => {
                vm.tags = response.data.tags || [];
            })
            .catch(function (error) {
                console.log(error);
            })
            .finally(() => (vm.is_loading = false));
        }, 300),
        removeSelectionItem: function(item) {
            let index = this.selected_tags.findIndex(t => t.id === item.id);
            if (index > -1) {
                this.selected_tags.splice(index, 1);
            }
        },
        applyFilter: function() {
            this.$emit('apply', this.selected_tags);
            this.selected_tags = [];
            this.search = null;
            this.dialog = false;
        },
        cancel: function() {
            this.selected_tags = [];
            this.search = null;
            this.dialog = false;
        }
    },
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(newValue) {
                this.$emit('input', newValue);
            }
        }
    },
    template: `
        <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('filter_by_tag') }}</div>
                    <v-btn icon small @click="cancel" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <v-autocomplete
                        v-model="selected_tags"
                        class="page-field"
                        :menu-props="{ offsetY: true, closeOnContentClick: true, contentClass: 'page-field-menu' }"
                        :loading="is_loading"
                        :search-input.sync="search"
                        @change="search=''"
                        :items="tags"
                        outlined
                        dense
                        hide-details
                        small-chips
                        :placeholder="$t('search_tag')"
                        persistent-placeholder
                        prepend-inner-icon="mdi-magnify"
                        item-text="tag"
                        item-value="id"
                        multiple
                        return-object
                        :no-data-text="$t('type_to_search_tags')"
                    >
                        <template v-slot:selection="data">
                            <v-chip
                                v-bind="data.attrs"
                                :input-value="data.selected"
                                small
                                close
                                @click="data.select"
                                @click:close="removeSelectionItem(data.item)"
                            >{{ data.item.tag }}</v-chip>
                        </template>
                        <template v-slot:item="data">
                            <v-list-item-content>
                                <v-list-item-title>{{ data.item.tag }}</v-list-item-title>
                            </v-list-item-content>
                        </template>
                    </v-autocomplete>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="cancel">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="applyFilter">{{ $t('apply') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
