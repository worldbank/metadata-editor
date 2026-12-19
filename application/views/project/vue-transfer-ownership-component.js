Vue.component('vue-transfer-ownership', {
    props: ['value','projects'],
    data() {
        return {
            users:[],
            selected_user:'',
            is_loading: false,
            is_transferring: false,
            search: null,
        }
    },
    mounted: async function(){        
    },
    watch:{
        search (val) {
            if (!val) return
            this.searchUsers(val);
        }          
    },
    methods: {
        userLabel: userLabel,
        userMatches: userMatches,        
        transferOwnership: async function() {
            let vm=this;
            if (!vm.selected_user || !vm.selected_user.id || vm.is_transferring) {
                return;
            }

            let url=CI.site_url + '/api/editor/transfer_ownership/';
            let options={
                "projects":vm.projects,
                "owner_id":vm.selected_user.id
            }

            vm.is_transferring=true;
            try {
                let response = await axios.post(url, options);
                let transferred = (response.data && response.data.transferred) ? response.data.transferred.length : 0;
                let skipped = (response.data && response.data.skipped) ? response.data.skipped.length : 0;

                vm.selected_user='';
                vm.dialog=false;
                vm.$emit('transfer-ownership','updated');

                if (vm.projects.length > 1 || skipped > 0) {
                    let message = vm.$t('transfer_ownership_done').replace('{count}', transferred);
                    if (skipped > 0) {
                        message += ' ' + vm.$t('transfer_ownership_skipped').replace('{count}', skipped);
                    }
                    await vm.$alert(message, { color: 'success' });
                }
            } catch (error) {
                console.log("transfer ownership error", error);
                await vm.$alert(vm.$extractErrorMessage(error), { 
                    title: "Transfer Failed",
                    color: 'error' 
                });
            } finally {
                vm.is_transferring=false;
            }
        },    
        searchUsers: _.debounce(function(val) {
            let vm=this;
            vm.is_loading = true;
            axios.get(CI.site_url + '/api/users/search?keywords='+encodeURIComponent(val))
            .then(response => {
                vm.users = response.data.users || [];
            })
            .catch(function (error) {
                console.log(error);
            })
            .finally(() => (this.is_loading = false));
        },300),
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
        <div class="vue-project-transfer-ownership">
            <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('transfer_ownership') }}</div>
                        <v-btn icon small @click="dialog=false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <p v-if="projects && projects.length > 1" class="page-dialog-help">{{ $t('transfer_ownership_selected_count').replace('{count}', projects.length) }}</p>
                        <label class="page-dialog-label">{{ $t('select_user_to_transfer_ownership') }}</label>
                        <v-autocomplete
                            v-model="selected_user"
                            class="page-field"
                            :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                            :loading="is_loading"
                            :search-input.sync="search"
                            :items="users"
                            outlined
                            dense
                            hide-details
                            clearable
                            :placeholder="$t('search_user')"
                            persistent-placeholder
                            prepend-inner-icon="mdi-account-search-outline"
                            :item-text="userLabel"
                            :filter="userMatches"
                            item-value="id"
                            cache-items
                            return-object
                            :no-data-text="$t('type_user_name_or_email')"
                        >
                            <template v-slot:item="data">
                                <v-list-item-content>
                                    <v-list-item-title>{{ userLabel(data.item) }}</v-list-item-title>
                                    <v-list-item-subtitle v-if="data.item.username && data.item.display_name">{{ data.item.username }}</v-list-item-subtitle>
                                </v-list-item-content>
                            </template>
                        </v-autocomplete>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small :disabled="is_transferring" @click="dialog=false">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="is_transferring" :disabled="!selected_user || !selected_user.id || is_transferring" @click="transferOwnership">
                            {{ $t('transfer_ownership') }}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
