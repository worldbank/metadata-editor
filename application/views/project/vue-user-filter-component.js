Vue.component('vue-user-filter', {
    props: ['value'],
    data() {
        return {
            selected_users: [],
            search: null,
            users: [],
            is_loading: false
        }
    },
    watch: {
        search(val) {
            if (!val) return
            this.searchUsers(val);
        }
    },
    methods: {
        userLabel: userLabel,
        userMatches: userMatches,
        searchUsers: _.debounce(function(val) {
            let vm = this;
            vm.is_loading = true;
            axios.get(CI.site_url + '/api/users/search?keywords=' + encodeURIComponent(val))
            .then(response => {
                vm.users = response.data.users || [];
            })
            .catch(function (error) {
                console.log(error);
            })
            .finally(() => (this.is_loading = false));
        }, 300),
        removeSelectionItem: function(item) {
            let index = this.selected_users.indexOf(item);
            if (index > -1) {
                this.selected_users.splice(index, 1);
            }
        },
        applyFilter: function() {
            this.$emit('apply', this.selected_users);
            this.selected_users = [];
            this.search = null;
            this.dialog = false;
        },
        cancel: function() {
            this.selected_users = [];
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
                    <div class="page-dialog-title">{{ $t('filter_by_user') }}</div>
                    <v-btn icon small @click="cancel" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <v-autocomplete
                        v-model="selected_users"
                        class="page-field"
                        :menu-props="{ offsetY: true, closeOnContentClick: true, contentClass: 'page-field-menu' }"
                        :loading="is_loading"
                        :search-input.sync="search"
                        @change="search=''"
                        :items="users"
                        outlined
                        dense
                        hide-details
                        small-chips
                        :placeholder="$t('search_user')"
                        persistent-placeholder
                        prepend-inner-icon="mdi-magnify"
                        :item-text="userLabel"
                        :filter="userMatches"
                        item-value="id"
                        multiple
                        return-object
                        :no-data-text="$t('type_user_name_or_email')"
                    >
                        <template v-slot:selection="data">
                            <v-chip
                                v-bind="data.attrs"
                                :input-value="data.selected"
                                small
                                close
                                @click="data.select"
                                @click:close="removeSelectionItem(data.item)"
                            >{{ userLabel(data.item) }}</v-chip>
                        </template>
                        <template v-slot:item="data">
                            <v-list-item-content>
                                <v-list-item-title>{{ userLabel(data.item) }}</v-list-item-title>
                                <v-list-item-subtitle v-if="data.item.username && data.item.display_name">{{ data.item.username }}</v-list-item-subtitle>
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
