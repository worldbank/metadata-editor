/**
 * Add people to one of the two access lists of a collection (kind), all with the same role.
 * People who are on the list already can be picked too: their role is changed.
 * Created when it opens (v-if).
 */
Vue.component('vue-add-members', {
    mixins: [collectionRolesMixin],
    props: {
        collectionId: {type: Number, required: true},
        kind: {type: String, required: true},
        // people who have a role in this list, by user id: {role, locked: why it can't be changed, or ''}
        current: {type: Object, default: () => ({})}
    },
    data() {
        return {
            people: [],
            results: [],
            search: null,
            searching: false,
            search_error: '',
            role: 'view',
            saving: false,
            failures: []
        };
    },
    created: function() {
        this.last_search = 0;
    },
    mounted: function() {
        document.addEventListener('keydown', this.closeOnEscape, true);
    },
    beforeDestroy: function() {
        document.removeEventListener('keydown', this.closeOnEscape, true);
    },
    watch: {
        search: function(text) {
            if (text && text.trim()) {
                this.searchUsers(text.trim());
            }
        }
    },
    computed: {
        // the picked ones stay in the items, or the field can't show them
        items() {
            const picked = new Set(this.people.map(user => user.id));
            return this.people.concat(this.results.filter(user => !picked.has(user.id)));
        }
    },
    methods: {
        userLabel: userLabel,
        userMatches: userMatches,
        searchUsers: _.debounce(function(text) {
            const request = ++this.last_search;
            this.searching = true;
            this.search_error = '';
            axios.get(CI.site_url + '/api/users/search?keywords=' + encodeURIComponent(text))
                .then(response => {
                    // an older answer can arrive after a newer one
                    if (request === this.last_search) {
                        this.results = response.data.users || [];
                    }
                })
                .catch(error => {
                    if (request === this.last_search) {
                        this.search_error = this.errorText(error);
                    }
                })
                .finally(() => {
                    if (request === this.last_search) {
                        this.searching = false;
                    }
                });
        }, 250),
        isLocked: function(user) {
            const current = this.current[user.id];
            return !!current && !!current.locked;
        },
        // under the name: username when a display name is set, plus their current role
        userDetails: function(user) {
            const current = this.current[user.id];
            const subtitle = (user.display_name && user.username) ? user.username : '';
            return [subtitle, current && (current.locked || this.$t('role_now', {role: this.roleName(this.kind, current.role)}))]
                .filter(Boolean).join(' · ');
        },
        savedText: function(users) {
            const role = this.roleName(this.kind, this.role);
            if (users.length > 1) {
                return this.$t('people_role_set', {count: users.length, role: role});
            }
            return this.$t(users[0].had_role ? 'member_role_updated' : 'people_added_one', {name: users[0].name, role: role});
        },
        removePerson: function(user) {
            this.people = this.people.filter(item => item.id !== user.id);
        },
        // people that could not be added stay picked, to try again
        save: async function() {
            const failed = [];
            const added = [];
            this.saving = true;
            this.failures = [];
            for (const user of this.people) {
                const had_role = !!this.current[user.id];
                try {
                    await this.saveRole(this.kind, this.collectionId, Number(user.id), this.role);
                    added.push({name: userLabel(user), had_role: had_role});
                } catch (error) {
                    failed.push(user);
                    this.failures.push(userLabel(user) + ': ' + this.errorText(error));
                }
            }
            this.people = failed;
            this.saving = false;
            if (added.length) {
                this.$emit('saved', this.savedText(added));
            }
            if (!failed.length) {
                this.$emit('close');
            }
        },
        close: function() {
            if (!this.saving) {
                this.$emit('close');
            }
        },
        closeOnEscape: function(event) {
            // Escape in the open list of people only closes that list
            if (event.key === 'Escape' && !document.querySelector('.page-field-menu.menuable__content__active')) {
                this.close();
            }
        }
    },
    template: `
        <v-dialog :value="true" max-width="560" scrollable persistent content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t(kind + '_access_add') }}</div>
                    <v-btn icon small :disabled="saving" @click="close" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <div class="page-dialog-section">
                        <label class="page-dialog-label" for="members-people">{{ $t('people') }}</label>
                        <v-autocomplete
                            id="members-people"
                            v-model="people"
                            class="page-field"
                            :menu-props="{ offsetY: true, contentClass: 'page-field-menu' }"
                            :loading="searching"
                            :search-input.sync="search"
                            :items="items"
                            :item-text="userLabel"
                            :filter="userMatches"
                            item-value="id"
                            :item-disabled="isLocked"
                            return-object
                            multiple
                            small-chips
                            outlined
                            dense
                            hide-details
                            autofocus
                            hide-selected
                            prepend-inner-icon="mdi-account-search-outline"
                            :placeholder="$t('search_user')"
                            persistent-placeholder
                            :no-data-text="$t('type_user_name_or_email')"
                            @change="search = ''"
                        >
                            <template v-slot:selection="data">
                                <v-chip v-bind="data.attrs" small close @click:close="removePerson(data.item)">{{ userLabel(data.item) }}</v-chip>
                            </template>
                            <template v-slot:item="data">
                                <v-list-item-content>
                                    <v-list-item-title>{{ userLabel(data.item) }}</v-list-item-title>
                                    <v-list-item-subtitle>{{ userDetails(data.item) }}</v-list-item-subtitle>
                                </v-list-item-content>
                            </template>
                        </v-autocomplete>
                        <div v-if="search_error" class="page-dialog-note is-error" role="alert">{{ search_error }}</div>
                    </div>

                    <div class="page-dialog-section">
                        <div class="page-dialog-label" id="members-roles-label">{{ $t('role') }}</div>
                        <div class="members-levels" role="radiogroup" aria-labelledby="members-roles-label">
                            <label v-for="item in roles" :key="item" class="members-level" :class="{'is-on': role === item}">
                                <input type="radio" name="members-role" :value="item" v-model="role">
                                <span>
                                    <span class="members-level-name">{{ roleName(kind, item) }}</span>
                                    <span class="members-level-help">{{ $t(kind + '_role_help_' + item) }}</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div v-if="failures.length" class="page-dialog-note is-error" role="alert">
                        <div>{{ $t('add_people_failed') }}</div>
                        <div v-for="(failure, index) in failures" :key="index">{{ failure }}</div>
                    </div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="saving" @click="close">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="saving" :disabled="!people.length" @click="save">{{ $t('add') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
