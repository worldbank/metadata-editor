/**
 * Access to a collection, as two separate lists in tabs: who can see and manage the
 * collection, and what people can do with the projects in it. Roles from parent collections
 * are listed too, but are changed there. The open tab is in the URL.
 */
Vue.component('vue-collection-access-manager', {
    mixins: [collectionRolesMixin],
    data() {
        return {
            collection_id: Number(this.$route.params.id),
            collection: {},
            members: [],
            user_id: null,
            is_site_admin: false,
            manageable_parents: [],
            is_loading: true,
            load_error: '',
            is_saving: false,
            filter: '',
            is_adding: false,
            list_query: collections_list_query // tab, search, page... of the list, to go back to
        };
    },
    created: function() {
        this.load();
    },
    computed: {
        lists() {
            return Object.keys(COLLECTION_ACCESS).map(kind => {
                const all = this.members.filter(member => this.ownRole(kind, member) || member['inherited_' + kind]);
                const shown = all.filter(member => !this.filter.trim() || userMatches(member, this.filter));
                const added = member => !!this.ownRole(kind, member);
                return {
                    kind: kind,
                    count: all.length,
                    // the ones that can be changed here come first
                    members: shown.filter(added).concat(shown.filter(member => !added(member)))
                };
            });
        },
        tab() {
            return this.$route.query.tab === 'projects' ? 'projects' : 'collection';
        },
        list() {
            return this.lists.find(list => list.kind === this.tab);
        },
        // for the add dialog: the roles people have in the open list
        currentRoles() {
            const current = {};
            this.members.filter(member => this.ownRole(this.tab, member)).forEach(member => {
                current[member.user_id] = {
                    role: this.ownRole(this.tab, member),
                    locked: this.isCreator(this.tab, member) ? this.$t('creator_role_help')
                        : this.isOwnAdminRole(this.tab, member) ? this.$t('own_admin_role_help') : ''
                };
            });
            return current;
        }
    },
    methods: {
        userInitials: userInitials,
        accessUrl: function(collectionId, kind) {
            return {path: '/manage-users/' + collectionId, query: kind === 'projects' ? {tab: kind} : {}};
        },
        openTab: function(kind) {
            if (kind !== this.tab) {
                this.$router.replace(this.accessUrl(this.collection_id, kind));
            }
        },
        load: function() {
            this.is_loading = !this.members.length;
            this.load_error = '';
            return axios.get(CI.site_url + '/api/collections/members/' + this.collection_id)
                .then(response => {
                    this.collection = response.data.collection;
                    this.user_id = response.data.user_id;
                    this.is_site_admin = response.data.is_site_admin;
                    this.manageable_parents = response.data.manageable_parents;
                    this.members = response.data.members;
                })
                .catch(error => {
                    this.members = [];
                    this.load_error = this.errorText(error);
                })
                .finally(() => {
                    this.is_loading = false;
                });
        },
        isCreator: function(kind, member) {
            return kind === 'collection' && member.is_owner;
        },
        // role given on this collection; whoever created it is always an admin of it
        ownRole: function(kind, member) {
            return this.isCreator(kind, member) ? 'admin' : member[kind];
        },
        // role from a parent collection, when it is stronger than the one given here
        inheritedRole: function(kind, member) {
            const inherited = member['inherited_' + kind];
            return inherited && collectionRoleRank(inherited.role) > collectionRoleRank(this.ownRole(kind, member)) ? inherited : null;
        },
        isManageable: function(collectionId) {
            return this.manageable_parents.indexOf(collectionId) !== -1;
        },
        // the server refuses to lower your own admin role on the collection
        isOwnAdminRole: function(kind, member) {
            return kind === 'collection' && member.user_id === this.user_id && member.collection === 'admin' && !this.is_site_admin;
        },
        // and to remove your own role on the collection, whatever it is
        canRemove: function(kind, member) {
            return !!member[kind] && !this.isCreator(kind, member)
                && !(kind === 'collection' && member.user_id === this.user_id && !this.is_site_admin);
        },
        onAdded: function(message) {
            EventBus.$emit('onSuccess', message);
            this.load();
        },
        changeRole: async function(kind, member, event) {
            const select = event.target;
            // read it now: the list is drawn again with the old role while saving
            const role = select.value;
            this.is_saving = true;
            try {
                await this.saveRole(kind, this.collection_id, member.user_id, role);
                EventBus.$emit('onSuccess', this.$t('member_role_updated', {name: member.display_name, role: this.roleName(kind, role)}));
                await this.load();
            } catch (error) {
                select.value = member[kind];
                this.$alert(this.errorText(error), {color: 'error'});
            }
            this.is_saving = false;
        },
        removeAccess: async function(kind, member) {
            const inherited = member['inherited_' + kind];
            let message = this.$t(kind + '_access_confirm_remove', {name: member.display_name});
            if (inherited) {
                message += ' ' + this.$t('access_kept_from_parent', {role: this.roleName(kind, inherited.role), title: inherited.title});
            }
            const confirmed = await PageConfirm.ask({
                title: this.$t('remove_access'),
                message: message,
                confirmLabel: this.$t('remove'),
                danger: true
            });
            if (!confirmed) {
                return;
            }

            this.is_saving = true;
            try {
                await this.saveRole(kind, this.collection_id, member.user_id, null);
                EventBus.$emit('onSuccess', this.$t(kind + '_access_removed', {name: member.display_name}));
                await this.load();
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
            this.is_saving = false;
        }
    },
    template: `
    <div class="vue-collection-component">
        <div class="container-fluid projects-page members-page">
            <router-link class="members-back" :to="{path: '/', query: list_query}"><v-icon small>mdi-arrow-left</v-icon>{{ $t('back_to_collections') }}</router-link>

            <div class="projects-head">
                <h1 class="projects-title">
                    {{ $t('Manage access') }}
                    <span v-if="collection.title" class="members-collection" dir="auto">{{ collection.title }}</span>
                </h1>
            </div>

            <v-card v-if="is_loading || load_error" class="page-card projects-card">
                <div v-if="is_loading" class="page-empty-state">
                    <v-progress-circular indeterminate color="primary"></v-progress-circular>
                    <div>{{ $t('loading') }}</div>
                </div>
                <div v-else class="page-empty-state">
                    <v-icon size="40">mdi-alert-circle-outline</v-icon>
                    <div>{{ load_error }}</div>
                    <v-btn class="page-btn" small outlined @click="load">{{ $t('retry') }}</v-btn>
                </div>
            </v-card>

            <template v-else>
                <div class="projects-tabs" role="group" :aria-label="$t('Manage access')">
                    <button v-for="item in lists" :key="item.kind" type="button" class="projects-tab"
                        :class="{'is-on': tab === item.kind}" :aria-pressed="String(tab === item.kind)" @click="openTab(item.kind)">
                        {{ $t(item.kind + '_access') }}<span class="members-count">{{ item.count.toLocaleString() }}</span>
                    </button>
                </div>

                <div v-if="members.length > 10" class="projects-toolbar">
                    <div class="projects-search">
                        <v-icon small>mdi-magnify</v-icon>
                        <input type="text" dir="auto" v-model="filter" :placeholder="$t('filter_people')" :aria-label="$t('filter_people')">
                        <button v-if="filter" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="filter = ''">
                            <v-icon small>mdi-close</v-icon>
                        </button>
                    </div>
                </div>

                <v-card :key="list.kind" class="page-card projects-card members-list" :class="'members-list-' + list.kind">
                    <div class="members-list-head">
                        <div>
                            <h2 class="members-list-title">{{ $t(list.kind + '_access_text') }}</h2>
                            <div class="members-list-text">{{ list.kind === 'projects' ? $t('manage_project_access_description') : $t('manage_collection_access_control_description') }}</div>
                        </div>
                        <v-btn class="page-btn page-btn-primary" small depressed color="primary" :aria-label="$t(list.kind + '_access_add')" @click="is_adding = true">
                            <v-icon small left>mdi-account-plus-outline</v-icon>{{ $t('add_people') }}
                        </v-btn>
                    </div>

                    <div v-if="!list.members.length" class="members-empty">
                        {{ list.count ? $t('no_people_match', {text: filter.trim()}) : $t(list.kind + '_access_empty') }}
                    </div>
                    <table v-else class="table page-table projects-table members-table">
                        <thead>
                            <tr>
                                <th>{{ $t('people') }}</th>
                                <th class="members-col-access">{{ $t('role') }}</th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in list.members" :key="member.user_id">
                                <td>
                                    <div class="members-person">
                                        <span class="members-avatar">{{ userInitials(member) }}</span>
                                        <div class="projects-item-text">
                                            <div class="members-name">{{ member.display_name }}<span v-if="member.user_id === user_id" class="members-you">{{ $t('you') }}</span></div>
                                            <div v-if="member.username && member.display_name" class="members-email">{{ member.username }}</div>
                                        </div>
                                    </div>
                                </td>

                                <td class="members-col-access">
                                    <template v-if="isCreator(list.kind, member)">
                                        <span class="members-text">{{ roleName('collection', 'admin') }}</span>
                                        <div class="members-detail">{{ $t('creator_role_help') }}</div>
                                    </template>
                                    <template v-else-if="member[list.kind]">
                                        <select class="members-select" :value="member[list.kind]" :disabled="is_saving || isOwnAdminRole(list.kind, member)"
                                            :aria-label="$t(list.kind + '_access') + ': ' + member.display_name" @change="changeRole(list.kind, member, $event)">
                                            <option v-for="role in roles" :key="role" :value="role">{{ roleName(list.kind, role) }}</option>
                                        </select>
                                        <div v-if="isOwnAdminRole(list.kind, member)" class="members-detail">{{ $t('own_admin_role_help') }}</div>
                                    </template>
                                    <div v-if="inheritedRole(list.kind, member)" :class="{'members-detail': member[list.kind]}">
                                        <span :class="{'members-text': !member[list.kind]}">{{ roleName(list.kind, inheritedRole(list.kind, member).role) }}</span>
                                        {{ $t('role_from') }}
                                        <router-link v-if="isManageable(inheritedRole(list.kind, member).collection_id)" dir="auto" :to="accessUrl(inheritedRole(list.kind, member).collection_id, list.kind)">{{ inheritedRole(list.kind, member).title }}</router-link>
                                        <span v-else dir="auto">{{ inheritedRole(list.kind, member).title }}</span>
                                    </div>
                                </td>

                                <td class="projects-col-actions">
                                    <v-btn v-if="canRemove(list.kind, member)" small icon :disabled="is_saving" :title="$t('remove_access')" :aria-label="$t('remove_access') + ': ' + member.display_name" @click="removeAccess(list.kind, member)">
                                        <v-icon small>mdi-trash-can-outline</v-icon>
                                    </v-btn>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </v-card>
            </template>
        </div>

        <vue-add-members v-if="is_adding" :collection-id="collection_id" :kind="list.kind" :current="currentRoles" @saved="onAdded" @close="is_adding = false"></vue-add-members>
    </div>
    `
});
