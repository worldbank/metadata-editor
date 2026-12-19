Vue.component('vue-project-share', {
    props: ['value','users','project_id'],
    data() {
        return {            
            selected: [],
            user_access: 'view',            
            is_loading: false,
            selected_users: [],
            search: null,
            shared_users: [],//users with access to the project
            search_results: Array.isArray(this.users) ? this.users : [],
            project_owner: null,
            user_roles: [
                { 'value':'view', 'text': this.$t('role_viewer') },
                { 'value':'edit', 'text': this.$t('role_editor') },
                { 'value':'admin', 'text': this.$t('role_admin') }
            ],
        }
    },
    mounted:function(){
        this.loadProjectUsers();
        this.loadProjectOwner();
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
        getSelectedUsersList: function(){
            let selected_users = [];
            for (let i = 0; i < this.selected_users.length; i++) {
                selected_users.push(this.selected_users[i].id);
            }
            return selected_users;
        },
        removeSelectionItem: function(item) {
            let index = this.selected_users.indexOf(item);
            if (index > -1) {
                this.selected_users.splice(index, 1);
            }
        },
        loadProjectUsers: function(){
            if (!this.project_id){
                return;
            }

            let vm = this;
            let url = CI.site_url + '/api/share/list/' + this.project_id;
            axios.get(url)
            .then(response => {
                vm.shared_users = response.data.users;
            })
            .catch(function (error) {
                console.log(error);
            })
            .finally(() => (this.is_loading = false));
        },
        loadProjectOwner: function(){
            if (!this.project_id){
                return;
            }
            let vm = this;
            axios.get(CI.site_url + '/api/share/project_owner/' + this.project_id)
            .then(response => {
                vm.project_owner = response.data.result || null;
            })
            .catch(function (error) {
                console.log(error);
            });
        },
        addAccess: async function() {
            let vm = this;
            vm = this;
            let form_data = {
                'permissions': this.user_access,
                'users': this.getSelectedUsersList()
            };
            let url = CI.site_url + '/api/share/' + this.project_id;

            axios.post(url,
                form_data
            )
            .then(response => {
                vm.selected_users = [];
                vm.user_access = 'view';
                vm.loadProjectUsers();
                vm.$emit('access-changed');
            })
            .catch(function (error) {
                console.log(error);
                let message = vm.$extractErrorMessage(error);
                vm.$alert(message, { color: 'error'});
            })
            .finally(() => (this.is_loading = false));
        },        
        updateAccess: function(index){
            let vm = this;
            let form_data={
                'users': Array(this.shared_users[index]['user_id']),
                'permissions':this.shared_users[index]['permissions']
            }

            let url = CI.site_url + '/api/share/' + this.project_id;
            axios.post(url,
                form_data
            )
            .then(response => {
                vm.loadProjectUsers();
                vm.$emit('access-changed');
            })
            .catch(function (error) {
                console.log(error);
                let message = vm.$extractErrorMessage(error);
                vm.$alert(message, { color: 'error'});
            });
            
        },
        confirmAction: function(message) {
            if (typeof PageConfirm !== 'undefined') {
                return PageConfirm.ask({ title: this.$t('remove'), message: message, confirmLabel: this.$t('remove'), danger: true });
            }
            return this.$confirm(message);
        },
        removeAccess: async function(index) {
            let user = this.shared_users[index];
            if (!user) {
                return;
            }
            const confirmed = await this.confirmAction(this.$t('confirm_remove_user_access'));
            if (!confirmed) {
                return;
            }

            let vm = this;
            let url = CI.site_url + '/api/share/delete/' + this.project_id + '/' + user.user_id;

            axios.post(url)
            .then(response => {
                let i = vm.shared_users.indexOf(user);
                if (i > -1) {
                    vm.shared_users.splice(i, 1);
                }
                vm.$emit('access-changed');
            })
            .catch(function (error) {
                console.log(error);
                vm.$alert(vm.$extractErrorMessage(error) || vm.$t('failed'), { color: 'error'});
            });
        },
        initials: function(user) {
            return userInitials(user);
        },
        
        searchUsers: _.debounce(function(val) {
            let vm=this;
            vm.is_loading = true;
            axios.get(CI.site_url + '/api/users/search?keywords='+encodeURIComponent(val))
            .then(response => {
                vm.search_results = response.data.users || [];
            })
            .catch(function (error) {
                console.log(error);
                let message = vm.$extractErrorMessage(error);
                vm.$alert(message, { color: 'error'});
            })
            .finally(() => (this.is_loading = false));
        },300)
    },
    computed:{
        // the owner already has full access and the server skips them, so they can't be picked
        userItems: function(){
            let excluded = this.shared_users.map(function(u){ return String(u.user_id); });
            if (this.project_owner && this.project_owner.id){
                excluded.push(String(this.project_owner.id));
            }
            return this.search_results.filter(function(u){
                return excluded.indexOf(String(u.id)) === -1;
            });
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
        <div class="vue-project-share">
            <v-dialog v-model="dialog" max-width="560" scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{$t('share_project')}}</div>
                        <v-btn icon small @click="selected=[];dialog = false" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div class="share-add-row">
                            <v-autocomplete
                                v-model="selected_users"
                                class="share-user-search page-field"
                                :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                                :loading="is_loading"
                                :search-input.sync="search"
                                @change="search=''"
                                :items="userItems"
                                outlined
                                dense
                                hide-details
                                small-chips
                                :placeholder="$t('search_user')"
                                :item-text="userLabel"
                                :filter="userMatches"
                                item-value="id"
                                multiple
                                cache-items
                                return-object
                                prepend-inner-icon="mdi-account-search-outline"
                                persistent-placeholder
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
                                    <template v-if="typeof data.item !== 'object'">
                                        <v-list-item-content v-text="data.item"></v-list-item-content>
                                    </template>
                                    <template v-else>
                                        <v-list-item-content>
                                            <v-list-item-title>{{userLabel(data.item)}}</v-list-item-title>
                                            <v-list-item-subtitle v-if="data.item.username && data.item.display_name">{{data.item.username}}</v-list-item-subtitle>
                                        </v-list-item-content>
                                    </template>
                                </template>
                            </v-autocomplete>
                            <v-select
                                :items="user_roles"
                                v-model="user_access"
                                class="share-role-select page-field"
                                :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                                outlined
                                dense
                                hide-details
                                item-text="text"
                                item-value="value"
                            ></v-select>
                            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="selected_users.length==0" @click="addAccess">
                                {{$t('share')}}
                            </v-btn>
                        </div>

                        <div class="page-dialog-section">
                            <div class="page-dialog-label">{{$t('people_with_access')}}</div>
                            <div class="share-people">
                                <div v-if="project_owner" class="share-person">
                                    <span class="share-avatar">{{initials(project_owner)}}</span>
                                    <div class="share-person-main">
                                        <div class="share-person-name">{{project_owner.display_name || project_owner.username}}</div>
                                        <div v-if="project_owner.username && project_owner.display_name" class="share-person-email">{{project_owner.username}}</div>
                                    </div>
                                    <span class="share-owner">{{$t('owner')}}</span>
                                </div>
                                <div v-for="(user,index) in shared_users" :key="user.user_id" class="share-person">
                                    <span class="share-avatar">{{initials(user)}}</span>
                                    <div class="share-person-main">
                                        <div class="share-person-name">{{user.display_name || user.username}}</div>
                                        <div v-if="user.username && user.display_name" class="share-person-email">{{user.username}}</div>
                                    </div>
                                    <v-select
                                        v-model="user.permissions"
                                        :items="user_roles"
                                        class="share-person-role page-field"
                                        :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                                        item-text="text"
                                        item-value="value"
                                        outlined
                                        dense
                                        hide-details
                                        @change="updateAccess(index)"
                                    ></v-select>
                                    <v-btn icon x-small class="share-remove" @click="removeAccess(index)" :title="$t('remove')" :aria-label="$t('remove')">
                                        <v-icon small>mdi-trash-can-outline</v-icon>
                                    </v-btn>
                                </div>
                                <div v-if="shared_users.length==0" class="share-empty">{{$t('no_collaborators')}}</div>
                            </div>
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="selected=[];dialog = false">{{ $t('done') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
