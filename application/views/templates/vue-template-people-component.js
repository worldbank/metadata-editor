/**
 * People with access to a template: add people with a role, change a role, remove access.
 *
 * list: 'share'      who can view, edit or manage the template itself
 *       'admin_meta' who can fill in administrative metadata with the template (admin metadata templates)
 * owner: {name} of the template owner, shown first; the owner already has full access
 */
const TEMPLATE_PEOPLE_API = {
    share: {
        list: uid => '/api/templates/share/' + uid,
        save: (uid, update) => '/api/templates/share/' + uid + (update ? '?update=1' : ''),
        remove: () => '/api/templates/remove_access'
    },
    admin_meta: {
        list: uid => '/api/admin-metadata/acl/' + uid,
        save: () => '/api/admin-metadata/acl/',
        remove: () => '/api/admin-metadata/acl_remove'
    }
};

Vue.component('vue-template-people', {
    props: {
        template_id: {type: String, required: true},
        list: {type: String, default: 'share'},
        owner: {type: Object, default: null}
    },
    data() {
        return {
            people: [],
            is_loading: true,
            load_error: '',
            search: '',
            search_results: [],
            searching: false,
            selected_users: [],
            role: 'view',
            saving: false
        };
    },
    created: function() {
        this.load();
    },
    watch: {
        search: function(value) {
            if (value) {
                this.searchUsers(value);
            }
        }
    },
    computed: {
        api() {
            return TEMPLATE_PEOPLE_API[this.list];
        },
        roles() {
            return ['view', 'edit', 'admin'].map(value => ({value: value, text: this.$t('template_role_' + this.list + '_' + value)}));
        },
        // people who already have access can't be added again
        userItems() {
            const excluded = this.people.map(user => String(user.user_id));
            return this.search_results.filter(user => excluded.indexOf(String(user.id)) === -1);
        }
    },
    methods: {
        userLabel: userLabel,
        userMatches: userMatches,
        initials: function(user) {
            return userInitials(user);
        },
        errorText: function(error) {
            const data = error && error.response && error.response.data;
            if (data && data.errors && typeof data.errors === 'object') {
                return Object.values(data.errors).join('\n');
            }
            if (typeof data === 'string' && data.trim()) {
                return data;
            }
            if (data && (data.message || data.error)) {
                return data.message || data.error;
            }
            return (error && error.message) || this.$t('failed');
        },
        load: async function() {
            this.load_error = '';
            try {
                const response = await axios.get(CI.site_url + this.api.list(this.template_id));
                this.people = (response.data && response.data.users) || [];
            } catch (error) {
                this.load_error = this.errorText(error);
            } finally {
                this.is_loading = false;
            }
        },
        searchUsers: _.debounce(function(value) {
            this.searching = true;
            axios.get(CI.site_url + '/api/users/search?keywords=' + encodeURIComponent(value))
                .then(response => {
                    this.search_results = response.data.users || [];
                })
                .catch(error => {
                    this.$alert(this.errorText(error), {color: 'error'});
                })
                .finally(() => {
                    this.searching = false;
                });
        }, 300),
        removeSelected: function(item) {
            this.selected_users = this.selected_users.filter(user => user.id !== item.id);
        },
        send: function(users, role, update) {
            const rows = users.map(user_id => ({user_id: user_id, permissions: role, template_uid: this.template_id}));
            return axios.post(CI.site_url + this.api.save(this.template_id, update), rows);
        },
        add: async function() {
            if (!this.selected_users.length || this.saving) {
                return;
            }
            this.saving = true;
            try {
                const count = this.selected_users.length;
                await this.send(this.selected_users.map(user => user.id), this.role, false);
                this.selected_users = [];
                this.role = 'view';
                await this.load();
                EventBus.$emit('onSuccess', count === 1 ? this.$t('template_person_added') : this.$t('template_people_added', {count: count}));
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            } finally {
                this.saving = false;
            }
        },
        changeRole: async function(user, role) {
            const previous = user.permissions;
            user.permissions = role;
            try {
                await this.send([user.user_id], role, true);
                EventBus.$emit('onSuccess', this.$t('template_role_changed', {name: user.display_name || user.username}));
            } catch (error) {
                user.permissions = previous;
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        remove: async function(user) {
            const name = user.display_name || user.username;
            const ok = await PageConfirm.ask({
                title: this.$t('remove_access'),
                message: this.$t('template_remove_access_message', {name: name}),
                confirmLabel: this.$t('remove'),
                danger: true
            });
            if (!ok) {
                return;
            }
            try {
                await axios.post(CI.site_url + this.api.remove(), {template_uid: this.template_id, user_id: user.user_id});
                this.people = this.people.filter(item => item !== user);
                EventBus.$emit('onSuccess', this.$t('template_access_removed', {name: name}));
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        }
    },
    template: `
        <div class="vue-template-people">
            <div class="share-add-row">
                <v-autocomplete
                    v-model="selected_users"
                    class="share-user-search page-field"
                    :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                    :loading="searching"
                    :search-input.sync="search"
                    @change="search = ''"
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
                        <v-chip v-bind="data.attrs" :input-value="data.selected" small close
                            @click="data.select" @click:close="removeSelected(data.item)">{{ userLabel(data.item) }}</v-chip>
                    </template>
                    <template v-slot:item="data">
                        <v-list-item-content>
                            <v-list-item-title>{{ userLabel(data.item) }}</v-list-item-title>
                            <v-list-item-subtitle v-if="data.item.username && data.item.display_name">{{ data.item.username }}</v-list-item-subtitle>
                        </v-list-item-content>
                    </template>
                </v-autocomplete>
                <v-select
                    v-model="role"
                    :items="roles"
                    class="share-role-select page-field"
                    :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                    :aria-label="$t('role')"
                    outlined
                    dense
                    hide-details
                ></v-select>
                <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" :disabled="!selected_users.length" @click="add">
                    {{ $t('add') }}
                </v-btn>
            </div>

            <div class="page-dialog-section">
                <div class="page-dialog-label">{{ $t('people_with_access') }}</div>
                <div v-if="is_loading" class="share-empty"><v-progress-circular indeterminate size="20" width="2" color="primary"></v-progress-circular></div>
                <div v-else-if="load_error" class="page-dialog-note is-error mt-0" role="alert">{{ load_error }}</div>
                <div v-else class="share-people">
                    <div v-if="owner && owner.name" class="share-person">
                        <span class="share-avatar">{{ initials({display_name: owner.name}) }}</span>
                        <div class="share-person-main">
                            <div class="share-person-name">{{ owner.name }}</div>
                        </div>
                        <span class="share-owner">{{ $t('owner') }}</span>
                    </div>
                    <div v-for="user in people" :key="user.user_id" class="share-person">
                        <span class="share-avatar">{{ initials(user) }}</span>
                        <div class="share-person-main">
                            <div class="share-person-name">{{ user.display_name || user.username }}</div>
                            <div v-if="user.username && user.display_name" class="share-person-email">{{ user.username }}</div>
                        </div>
                        <v-select
                            :value="user.permissions"
                            :items="roles"
                            class="share-person-role page-field"
                            :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                            :aria-label="$t('role') + ': ' + (user.display_name || user.username)"
                            outlined
                            dense
                            hide-details
                            @change="changeRole(user, $event)"
                        ></v-select>
                        <v-btn icon x-small class="share-remove" @click="remove(user)" :title="$t('remove_access')" :aria-label="$t('remove_access') + ': ' + (user.display_name || user.username)">
                            <v-icon small>mdi-trash-can-outline</v-icon>
                        </v-btn>
                    </div>
                    <div v-if="!people.length" class="share-empty">{{ list === 'share' ? $t('no_users_have_access_to_template') : $t('template_admin_meta_nobody') }}</div>
                </div>
            </div>
        </div>
    `
});
