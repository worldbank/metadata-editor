/**
 * Collections list: a tree, or a flat list with paths (search, list layout and filtered tabs).
 *
 * There can be thousands of collections. The whole tree is loaded at once, but only the
 * rows of open branches are drawn. The list has pages; the tree has a "show more" button,
 * as pages would cut its branches.
 *
 * The tab, search, layout, sorting and page are in the URL; `defaults` below are left out of it.
 * The open branches can be many, so they are kept in the browser session.
 */
const COLLECTIONS_TREE_ROWS = 100;
const COLLECTIONS_PAGE_SIZE = 50;
const COLLECTIONS_OPEN_KEY = 'collections_open';
const COLLECTIONS_URL_DEFAULTS = {tab: 'all', keywords: '', layout: 'tree', sort_by: 'title', page: '1'};

// query of the list as last seen, for the link back from the access page
let collections_list_query = {};

Vue.component('vue-collections-component', {
    data() {
        return {
            nodes: [],              // all collections, parents before their children (frozen, see setCollections)
            permissions: {},        // collection id => view|edit|admin
            user_id: null,
            is_global_admin: false, // admin of all collections
            is_loading: true,
            load_error: '',
            tree_limit: COLLECTIONS_TREE_ROWS,
            search: '',             // text in the search box; search_text is the applied one
            open: this.savedOpenIds(),
            dialog: '',             // create, edit, move, copy or delete
            dialog_node: null,      // the collection it is about; for create, the one it goes in
            menu: false,
            menu_x: 0,
            menu_y: 0,
            menu_node: null
        };
    },
    created: function() {
        this.search = this.search_text;
        this.load();
    },
    watch: {
        search: function() {
            this.applySearch();
        },
        // the search can also change with the back button
        search_text: function(text) {
            if (text !== this.search.trim()) {
                this.search = text;
            }
            this.resetTreeLimit();
        },
        tab: 'resetTreeLimit',
        sort: 'resetTreeLimit',
        layout: 'resetTreeLimit',
        '$route.query': {
            immediate: true,
            handler: function(query) {
                collections_list_query = query;
            }
        },
        open: function(ids) {
            try {
                sessionStorage.setItem(COLLECTIONS_OPEN_KEY, JSON.stringify(ids));
            } catch (e) {
                // private browsing: the tree just starts closed next time
            }
        }
    },
    computed: {
        tab() {
            return this.urlValue('tab', ['all', 'mine', 'shared']);
        },
        layout() {
            return this.urlValue('layout', ['tree', 'list']);
        },
        sort() {
            return this.urlValue('sort_by', ['title', 'projects', 'changed']);
        },
        page() {
            return Math.max(1, parseInt(this.$route.query.page, 10) || 1);
        },
        search_text() {
            return String(this.$route.query.keywords || '').trim();
        },
        tabs() {
            return [
                {value: 'all', text: this.$t('all_collections'), count: this.nodes.length},
                {value: 'mine', text: this.$t('created_by_me'), count: this.nodes.filter(this.isMine).length},
                {value: 'shared', text: this.$t('shared_with_me'), count: this.nodes.filter(this.isSharedWithMe).length}
            ];
        },
        sortOptions() {
            return [
                {value: 'title', text: this.$t('title')},
                {value: 'projects', text: this.$t('sort_most_projects')},
                {value: 'changed', text: this.$t('sort_recently_changed')}
            ];
        },
        sortLabel() {
            return this.sortOptions.find(option => option.value === this.sort).text;
        },
        // search results and filtered tabs have no tree
        treeAvailable() {
            return this.tab === 'all' && !this.search_text;
        },
        isTree() {
            return this.treeAvailable && this.layout === 'tree';
        },
        openIds() {
            return new Set(this.open);
        },
        rows() {
            if (!this.isTree) {
                const text = this.search_text.toLocaleLowerCase();
                return this.sorted(this.nodes.filter(node => this.inTab(node) && (!text || node.search.indexOf(text) !== -1)));
            }

            const rows = [];
            const visit = nodes => {
                this.sorted(nodes).forEach(node => {
                    rows.push(node);
                    if (node.children.length && this.openIds.has(node.id)) {
                        visit(node.children);
                    }
                });
            };
            visit(this.nodes.filter(node => node.path.length === 0));
            return rows;
        },
        visibleRows() {
            if (this.isTree) {
                return this.rows.slice(0, this.tree_limit);
            }
            return this.rows.slice(this.pageStart, this.pageStart + COLLECTIONS_PAGE_SIZE);
        },
        pageCount() {
            return Math.max(1, Math.ceil(this.rows.length / COLLECTIONS_PAGE_SIZE));
        },
        // there can be fewer pages than before, e.g. after a collection is deleted
        currentPage() {
            return Math.min(this.page, this.pageCount);
        },
        pageStart() {
            return (this.currentPage - 1) * COLLECTIONS_PAGE_SIZE;
        },
        footText() {
            if (this.isTree) {
                const top = this.nodes.filter(node => node.path.length === 0).length;
                return this.$t('collections_tree_count', {top: top.toLocaleString(), total: this.nodes.length.toLocaleString()});
            }
            return this.$t('collections_showing_range', {
                from: (this.pageStart + 1).toLocaleString(),
                to: (this.pageStart + this.visibleRows.length).toLocaleString(),
                total: this.rows.length.toLocaleString()
            });
        },
        emptyText() {
            if (this.search_text) {
                return this.$t('no_collections_match', {text: this.search_text});
            }
            return this.$t('No collections found');
        }
    },
    methods: {
        savedOpenIds: function() {
            try {
                return JSON.parse(sessionStorage.getItem(COLLECTIONS_OPEN_KEY)) || [];
            } catch (e) {
                return [];
            }
        },
        urlValue: function(name, allowed) {
            const value = this.$route.query[name];
            return allowed.indexOf(value) !== -1 ? value : COLLECTIONS_URL_DEFAULTS[name];
        },
        // Every change but a page change goes back to page 1.
        // replace: no extra step for the back button, for the search while typing
        updateUrl: function(changes, replace) {
            const query = Object.assign({}, this.$route.query, {page: '1'}, changes);
            Object.keys(COLLECTIONS_URL_DEFAULTS).forEach(name => {
                if (!query[name] || query[name] === COLLECTIONS_URL_DEFAULTS[name]) {
                    delete query[name];
                }
            });
            // the router rejects a change to the same URL
            this.$router[replace ? 'replace' : 'push']({query: query}).catch(() => {});
        },
        load: function() {
            this.is_loading = true;
            this.load_error = '';
            return Promise.all([
                axios.get(CI.site_url + '/api/collections/permissions'),
                axios.get(CI.site_url + '/api/collections/tree')
            ]).then(([permissions, tree]) => {
                this.setPermissions(permissions.data);
                this.setCollections(tree.data.collections);
            }).catch(error => {
                this.load_error = this.$extractErrorMessage(error);
            }).finally(() => {
                this.is_loading = false;
            });
        },
        // after a change: the list stays on the screen while it is updated
        reload: function() {
            return Promise.all([
                axios.get(CI.site_url + '/api/collections/permissions'),
                axios.get(CI.site_url + '/api/collections/tree')
            ]).then(([permissions, tree]) => {
                this.setPermissions(permissions.data);
                this.setCollections(tree.data.collections);
            }).catch(this.showError);
        },
        setPermissions: function(data) {
            const permissions = {};
            (data.collections || []).forEach(collection => {
                permissions[collection.id] = collection.permissions;
            });
            this.permissions = permissions;
            this.user_id = data.user_id;
            this.is_global_admin = data.admin_type === 'global' || data.global_permission === 'admin';
        },
        setCollections: function(tree) {
            const nodes = [];
            const visit = function(items, path) {
                return (items || []).map(function(item) {
                    const node = {
                        id: Number(item.id),
                        pid: item.pid,
                        title: item.title,
                        description: item.description || '',
                        projects: Number(item.projects) || 0,
                        users: Number(item.users) || 0,
                        created_by: item.created_by,
                        changed: Number(item.changed) || Number(item.created) || 0,
                        changed_by_name: item.changed_by_name,
                        path: path,
                        search: [item.title, item.description, item.id].join('\n').toLocaleLowerCase()
                    };
                    nodes.push(node);
                    node.children = visit(item.items, path.concat(item.title));
                    return node;
                });
            };
            visit(tree, []);
            // frozen: Vue does not need to watch thousands of rows that never change in place
            this.nodes = Object.freeze(nodes);
        },
        sorted: function(nodes) {
            if (this.sort === 'projects') {
                return nodes.slice().sort((a, b) => b.projects - a.projects);
            }
            if (this.sort === 'changed') {
                return nodes.slice().sort((a, b) => b.changed - a.changed);
            }
            // the server sorts by title, but a flat list also mixes the branches
            return this.isTree ? nodes : nodes.slice().sort((a, b) => this.collator().compare(a.title, b.title));
        },
        collator: _.once(function() {
            return new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
        }),
        applySearch: _.debounce(function() {
            const text = this.search.trim();
            if (text !== this.search_text && !this._isDestroyed) {
                this.updateUrl({keywords: text}, true);
            }
        }, 200),
        clearSearch: function() {
            this.search = '';
            this.updateUrl({keywords: ''}, true);
        },
        resetTreeLimit: function() {
            this.tree_limit = COLLECTIONS_TREE_ROWS;
        },
        showMore: function() {
            this.tree_limit += COLLECTIONS_TREE_ROWS;
        },
        goToPage: function(page) {
            this.updateUrl({page: String(page)});
            window.scrollTo(0, 0);
        },
        inTab: function(node) {
            if (this.tab === 'mine') {
                return this.isMine(node);
            }
            if (this.tab === 'shared') {
                return this.isSharedWithMe(node);
            }
            return true;
        },
        isMine: function(node) {
            return String(node.created_by) === String(this.user_id);
        },
        isSharedWithMe: function(node) {
            return !!this.permissions[node.id] && !this.isMine(node);
        },
        toggle: function(node) {
            this.open = this.openIds.has(node.id) ? this.open.filter(id => id !== node.id) : this.open.concat(node.id);
        },
        // view|edit|admin; nothing for a parent that is only listed to show where a collection is
        role: function(node) {
            return this.is_global_admin ? 'admin' : (this.permissions[node.id] || '');
        },
        canEdit: function(node) {
            return ['edit', 'admin'].indexOf(this.role(node)) !== -1;
        },
        canAdmin: function(node) {
            return this.role(node) === 'admin';
        },
        projectsUrl: function(node) {
            return CI.site_url + '/editor?collection=' + node.id;
        },
        subCollectionsLabel: function(count) {
            return count === 1 ? this.$t('sub_collections_count_one') : this.$t('sub_collections_count', {count: count});
        },
        changedLabel: function(node) {
            return shortDate(moment.unix(node.changed), this.$t.bind(this));
        },
        changedTitle: function(node) {
            return moment.unix(node.changed).format('MMM D, YYYY, h:mm A');
        },
        // the title in parts, to mark what matches the search
        titleParts: function(title) {
            const text = this.search_text;
            const start = text ? title.toLocaleLowerCase().indexOf(text.toLocaleLowerCase()) : -1;
            if (start === -1) {
                return [{text: title}];
            }
            return [
                {text: title.slice(0, start)},
                {text: title.slice(start, start + text.length), match: true},
                {text: title.slice(start + text.length)}
            ];
        },
        showMenu: function(event, node) {
            const button = event.currentTarget.getBoundingClientRect();
            this.menu = false;
            this.menu_node = node;
            this.menu_x = button.right;
            this.menu_y = button.bottom;
            this.$nextTick(() => {
                this.menu = true;
            });
        },
        openDialog: function(name, node) {
            this.dialog_node = node || null;
            this.dialog = name;
        },
        // result: {message, open: id of the collection to open in the tree}
        onSaved: function(result) {
            this.dialog = '';
            if (result.open && !this.openIds.has(result.open)) {
                this.open = this.open.concat(result.open);
            }
            EventBus.$emit('onSuccess', result.message);
            this.reload();
        },
        manageAccess: function(node) {
            this.$router.push('/manage-users/' + node.id);
        },
        refreshTree: function() {
            axios.get(CI.site_url + '/api/collections/tree_refresh/')
                .then(() => {
                    EventBus.$emit('onSuccess', this.$t('collections_tree_refreshed'));
                    return this.reload();
                })
                .catch(this.showError);
        },
        showError: function(error) {
            this.$alert(this.$extractErrorMessage(error), {color: 'error'});
        }
    },
    template: `
    <div class="vue-collection-component">
        <div class="container-fluid projects-page">

            <div class="projects-head">
                <h1 class="projects-title">{{$t('Collections')}}</h1>
                <template v-if="is_global_admin">
                    <v-btn class="page-btn" small outlined :title="$t('collections_refresh_help')" @click="refreshTree">
                        <v-icon small left>mdi-refresh</v-icon>{{$t('Refresh tree')}}
                    </v-btn>
                    <v-btn class="page-btn page-btn-primary" small depressed color="primary" @click="openDialog('create')">
                        <v-icon small left>mdi-plus</v-icon>{{$t('create_collection')}}
                    </v-btn>
                </template>
            </div>

            <div class="projects-tabs" role="group" :aria-label="$t('ownership')">
                <button v-for="item in tabs" :key="item.value" type="button" class="projects-tab"
                    :class="{'is-on': tab === item.value}" :aria-pressed="String(tab === item.value)" @click="updateUrl({tab: item.value})">
                    {{ item.text }}<span v-if="!is_loading && !load_error" class="projects-count ml-2">{{ item.count.toLocaleString() }}</span>
                </button>
            </div>

            <div class="projects-toolbar">
                <div class="projects-search">
                    <v-icon small>mdi-magnify</v-icon>
                    <input type="text" dir="auto" v-model="search" :placeholder="$t('search_collections_placeholder')" :aria-label="$t('search_collections_placeholder')">
                    <button v-if="search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                        <v-icon small>mdi-close</v-icon>
                    </button>
                </div>

                <div class="projects-segment collections-layout" role="group" :aria-label="$t('layout')">
                    <button type="button" :class="{'is-on': isTree}" :aria-pressed="String(isTree)" :disabled="!treeAvailable"
                        :title="treeAvailable ? null : $t('collections_tree_unavailable')" @click="updateUrl({layout: 'tree'})">{{ $t('layout_tree') }}</button>
                    <button type="button" :class="{'is-on': !isTree}" :aria-pressed="String(!isTree)" @click="updateUrl({layout: 'list'})">{{ $t('layout_list') }}</button>
                </div>

                <button v-if="isTree && open.length" type="button" class="projects-link" @click="open = []">{{ $t('collapse_all') }}</button>

                <v-menu offset-y left nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter projects-sort" :aria-label="$t('sort_by') + ': ' + sortLabel" v-bind="attrs" v-on="on">
                            <v-icon small>mdi-sort</v-icon>
                            <span>{{ sortLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item v-for="option in sortOptions" :key="option.value" @click="updateUrl({sort_by: option.value})">
                            <v-list-item-title>{{ option.text }}</v-list-item-title>
                            <v-icon v-if="sort === option.value" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>
            </div>

            <v-card class="page-card projects-card">
                <div v-if="is_loading" class="page-empty-state">
                    <v-progress-circular indeterminate color="primary"></v-progress-circular>
                    <div>{{$t('loading_collections')}}</div>
                </div>

                <div v-else-if="load_error" class="page-empty-state">
                    <v-icon size="40">mdi-alert-circle-outline</v-icon>
                    <div>{{ load_error }}</div>
                    <v-btn class="page-btn" small outlined @click="load">{{$t('retry')}}</v-btn>
                </div>

                <div v-else-if="!rows.length" class="page-empty-state">
                    <v-icon size="40">mdi-folder-search-outline</v-icon>
                    <div>{{ emptyText }}</div>
                    <v-btn v-if="search_text" class="page-btn" small outlined @click="clearSearch">{{$t('clear')}}</v-btn>
                </div>

                <template v-else>
                    <div class="projects-table-wrap">
                        <table class="table page-table projects-table collections-table">
                            <thead>
                                <tr>
                                    <th class="collections-col-title">{{$t('Collection')}}</th>
                                    <th class="collections-col-id">{{$t('id')}}</th>
                                    <th class="collections-col-role">{{$t('your_role')}}</th>
                                    <th class="collections-col-number" :title="$t('collection_users_help')">{{$t('Users')}}</th>
                                    <th class="collections-col-number">{{$t('Projects')}}</th>
                                    <th class="projects-col-changed">{{$t('modified')}}</th>
                                    <th class="projects-col-actions"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="node in visibleRows" :key="node.id">
                                    <td class="collections-col-title">
                                        <div class="collections-item" :style="isTree ? {'--depth': node.path.length} : null">
                                            <button v-if="isTree && node.children.length" type="button" class="collections-toggle" :aria-expanded="String(openIds.has(node.id))"
                                                :aria-label="node.title + ': ' + subCollectionsLabel(node.children.length)" @click="toggle(node)">
                                                <v-icon small>{{ openIds.has(node.id) ? 'mdi-chevron-down' : 'mdi-chevron-right' }}</v-icon>
                                            </button>
                                            <span v-else-if="isTree" class="collections-toggle"></span>
                                            <v-icon class="collections-icon" size="20">{{ node.children.length ? 'mdi-folder-multiple-outline' : 'mdi-folder-outline' }}</v-icon>
                                            <div class="projects-item-text">
                                                <div v-if="!isTree && node.path.length" class="collections-path" dir="auto">{{ node.path.join(' / ') }}</div>
                                                <div class="collections-title-row">
                                                    <button v-if="canEdit(node)" type="button" class="projects-item-title collections-title-button" dir="auto" :title="$t('Edit collection')" @click="openDialog('edit', node)"><template v-for="part in titleParts(node.title)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></button>
                                                    <span v-else class="projects-item-title" dir="auto"><template v-for="part in titleParts(node.title)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></span>
                                                    <button v-if="isTree && node.children.length" type="button" class="projects-chip" tabindex="-1" @click="toggle(node)">{{ subCollectionsLabel(node.children.length) }}</button>
                                                    <span v-else-if="node.children.length" class="projects-count">{{ subCollectionsLabel(node.children.length) }}</span>
                                                </div>
                                                <div v-if="node.description" class="collections-description" dir="auto" :title="node.description">{{ node.description }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="collections-col-id">{{ node.id }}</td>
                                    <td class="collections-col-role">
                                        <span v-if="role(node)" class="ov-role" :class="'is-' + role(node)">{{ $t(role(node)) }}</span>
                                        <span v-else class="projects-not-shared" :title="$t('collection_no_role')">–</span>
                                    </td>
                                    <td class="collections-col-number">{{ node.users.toLocaleString() }}</td>
                                    <td class="collections-col-number">
                                        <a v-if="node.projects" class="page-table-link" :href="projectsUrl(node)" :title="$t('view_projects')">{{ node.projects.toLocaleString() }}</a>
                                        <template v-else>0</template>
                                    </td>
                                    <td class="projects-col-changed">
                                        <template v-if="node.changed">
                                            <div :title="changedTitle(node)">{{ changedLabel(node) }}</div>
                                            <div v-if="node.changed_by_name" class="projects-changed-by projects-ellipsis" :title="$t('last_modified_by') + ': ' + node.changed_by_name">{{ node.changed_by_name }}</div>
                                        </template>
                                    </td>
                                    <td class="projects-col-actions">
                                        <v-btn small icon :title="$t('More options')" :aria-label="$t('More options') + ': ' + node.title" aria-haspopup="menu" @click.stop="showMenu($event, node)">
                                            <v-icon>mdi-dots-vertical</v-icon>
                                        </v-btn>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="projects-foot">
                        <span>{{ footText }}</span>
                        <v-btn v-if="isTree && rows.length > tree_limit" class="page-btn" small outlined @click="showMore">{{$t('show_more')}}</v-btn>
                        <v-pagination v-if="!isTree && pageCount > 1" class="projects-pagination" :value="currentPage" :length="pageCount" :total-visible="7" @input="goToPage"></v-pagination>
                    </div>
                </template>
            </v-card>
        </div>

        <v-menu v-model="menu" :position-x="menu_x" :position-y="menu_y" absolute left>
            <v-list v-if="menu_node" dense class="datafiles-menu">
                <v-list-item :href="projectsUrl(menu_node)">
                    <v-list-item-icon><v-icon small>mdi-format-list-bulleted</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('view_projects')}}</v-list-item-title>
                </v-list-item>
                <v-divider v-if="canEdit(menu_node)" class="my-1"></v-divider>
                <v-list-item v-if="canEdit(menu_node)" @click="openDialog('edit', menu_node)">
                    <v-list-item-icon><v-icon small>mdi-pencil-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('edit')}}</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="is_global_admin" @click="openDialog('create', menu_node)">
                    <v-list-item-icon><v-icon small>mdi-folder-plus-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('Add sub-collection')}}</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="canAdmin(menu_node)" @click="manageAccess(menu_node)">
                    <v-list-item-icon><v-icon small>mdi-account-key-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('Manage access')}}</v-list-item-title>
                </v-list-item>
                <template v-if="is_global_admin">
                    <v-divider class="my-1"></v-divider>
                    <v-list-item @click="openDialog('move', menu_node)">
                        <v-list-item-icon><v-icon small>mdi-folder-move-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('collection_move_menu')}}</v-list-item-title>
                    </v-list-item>
                    <v-list-item @click="openDialog('copy', menu_node)">
                        <v-list-item-icon><v-icon small>mdi-content-copy</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('collection_copy_menu')}}</v-list-item-title>
                    </v-list-item>
                </template>
                <template v-if="canAdmin(menu_node)">
                    <v-divider class="my-1"></v-divider>
                    <v-list-item class="datafiles-menu-danger" @click="openDialog('delete', menu_node)">
                        <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('delete')}}</v-list-item-title>
                    </v-list-item>
                </template>
            </v-list>
        </v-menu>

        <vue-edit-collection v-if="dialog === 'create'" :parent="dialog_node ? dialog_node.id : 0" :nodes="nodes" @saved="onSaved" @close="dialog = ''"></vue-edit-collection>
        <vue-edit-collection v-if="dialog === 'edit'" key="edit" :node="dialog_node" :nodes="nodes" @saved="onSaved" @close="dialog = ''"></vue-edit-collection>
        <vue-move-collection v-if="dialog === 'move'" :node="dialog_node" :nodes="nodes" @saved="onSaved" @close="dialog = ''"></vue-move-collection>
        <vue-copy-collection v-if="dialog === 'copy'" :node="dialog_node" :nodes="nodes" @saved="onSaved" @close="dialog = ''"></vue-copy-collection>
        <vue-delete-collection v-if="dialog === 'delete'" :node="dialog_node" @saved="onSaved" @close="dialog = ''"></vue-delete-collection>
    </div>
    `
});
