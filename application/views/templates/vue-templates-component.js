/**
 * Templates list: one card per project type, with the type's default template in its header.
 *
 * Tabs: all templates, custom templates created by the user, deleted templates.
 * The tab, search, kind and language are in the URL; `TEMPLATES_URL_DEFAULTS` are left out of it.
 * Folded project types are kept in the browser session.
 */
const TEMPLATES_URL_DEFAULTS = {tab: 'active', q: '', kind: 'all', lang: 'all'};
const TEMPLATES_FOLDED_KEY = 'templates_folded';
const TEMPLATES_KIND_ORDER = {custom: 0, generated: 1, core: 2};

Vue.component('vue-templates-component', {
    data() {
        return {
            templates: {core: [], custom: []},
            deleted_templates: [],
            deleted_loaded: false,
            schemas: [],
            is_loading: true,
            load_error: '',
            search: '',
            folded: this.savedFolded(),
            menu: false,
            menu_x: 0,
            menu_y: 0,
            menu_item: null,
            dialog_share: false,
            dialog_acl: false,
            dialog_revisions: false,
            dialog_uuid: false,
            dialog_import: false,
            default_type: null,     // project type whose default is being changed
            default_uid: null,
            default_saving: false,
            default_error: ''
        };
    },
    created: function() {
        // old links: templates?tab=deleted
        const old_tab = new URLSearchParams(window.location.search).get('tab');
        if (old_tab === 'deleted' && !this.$route.query.tab) {
            window.history.replaceState({}, '', window.location.pathname + window.location.hash);
            this.updateUrl({tab: 'deleted'});
        }
        this.search = this.query.q;
        this.load();
        if (this.query.tab === 'deleted') {
            this.loadDeleted();
        }
        this.reloadOnReturn();
    },
    watch: {
        search: function(value) {
            clearTimeout(this.search_timer);
            this.search_timer = setTimeout(() => this.updateUrl({q: value.trim()}), 200);
        },
        'query.tab': function(tab) {
            if (tab === 'deleted') {
                this.loadDeleted();
            }
        },
        folded: function(value) {
            try {
                sessionStorage.setItem(TEMPLATES_FOLDED_KEY, JSON.stringify(value));
            } catch (e) {
                // private mode
            }
        }
    },
    computed: {
        query() {
            const query = Object.assign({}, TEMPLATES_URL_DEFAULTS);
            Object.keys(TEMPLATES_URL_DEFAULTS).forEach(key => {
                if (typeof this.$route.query[key] === 'string') {
                    query[key] = this.$route.query[key];
                }
            });
            if (['active', 'mine', 'deleted'].indexOf(query.tab) === -1) {
                query.tab = 'active';
            }
            return query;
        },
        user() {
            return CI.user_info || {};
        },
        canSetDefault() {
            return !!(this.user.is_admin || this.user.can_template_admin);
        },
        canImport() {
            return !!(this.user.is_admin || this.user.can_import_template);
        },
        canDuplicate() {
            return !!(this.user.is_admin || this.user.can_duplicate_template);
        },
        allTemplates() {
            return this.templates.core.concat(this.templates.custom);
        },
        mineTemplates() {
            const user_id = parseInt(this.user.user_id, 10);
            return this.templates.custom.filter(item => user_id && parseInt(item.owner_id, 10) === user_id);
        },
        tabs() {
            return [
                {value: 'active', text: this.$t('templates_all'), count: this.allTemplates.length},
                {value: 'mine', text: this.$t('templates_mine'), count: this.mineTemplates.length},
                {value: 'deleted', text: this.$t('deleted'), count: this.deleted_loaded ? this.deleted_templates.length : null}
            ];
        },
        kinds() {
            return [
                {value: 'all', text: this.$t('All')},
                {value: 'custom', text: this.$t('template_kind_custom'), help: this.$t('template_kind_custom_help')},
                {value: 'core', text: this.$t('template_kind_core'), help: this.$t('template_kind_core_help')},
                {value: 'generated', text: this.$t('template_kind_generated'), help: this.$t('template_kind_generated_help')}
            ];
        },
        languages() {
            const codes = {};
            this.allTemplates.forEach(item => {
                if (item.lang) {
                    codes[item.lang] = true;
                }
            });
            return Object.keys(codes).map(code => ({value: code, text: this.languageName(code)}))
                .sort((a, b) => a.text.localeCompare(b.text));
        },
        languageLabel() {
            return this.query.lang === 'all' ? this.$t('all_languages') : this.languageName(this.query.lang);
        },
        searchText() {
            return this.query.q.toLowerCase();
        },
        hasFilters() {
            return !!(this.query.q || this.query.kind !== 'all' || this.query.lang !== 'all');
        },
        filtered() {
            const list = this.query.tab === 'mine' ? this.mineTemplates : this.allTemplates;
            return list.filter(item => this.matches(item, this.query.kind !== 'all'));
        },
        // project types in the order of the schemas, then types that have templates but no schema
        types() {
            const types = [];
            const seen = {};
            this.schemas.forEach(schema => {
                const keys = [schema.uid, schema.alias].filter(Boolean);
                const type = {
                    uid: schema.uid || schema.alias,
                    label: this.schemaLabel(schema.uid, schema.display_name || schema.title),
                    icon: schema.icon_full_url || schema.icon_url || null,
                    keys: keys
                };
                keys.forEach(key => seen[key] = true);
                types.push(type);
            });
            const extra = {};
            this.allTemplates.forEach(item => {
                if (item.data_type && !seen[item.data_type]) {
                    extra[item.data_type] = true;
                }
            });
            Object.keys(extra).sort().forEach(key => {
                types.push({uid: key, label: this.schemaLabel(key, key), icon: null, keys: [key]});
            });
            return types;
        },
        groups() {
            return this.types.map(type => {
                const items = this.filtered.filter(item => type.keys.indexOf(item.data_type) !== -1)
                    .sort((a, b) => (!!b.default - !!a.default)
                        || (TEMPLATES_KIND_ORDER[this.kindOf(a)] - TEMPLATES_KIND_ORDER[this.kindOf(b)])
                        || String(a.name).localeCompare(String(b.name)));
                const defaults = this.allTemplates.filter(item => item.default && type.keys.indexOf(item.data_type) !== -1);
                return Object.assign({}, type, {items: items, default_template: defaults[0] || null});
            }).filter(group => group.items.length);
        },
        allFolded() {
            return this.groups.length > 0 && this.groups.every(group => this.folded.indexOf(group.uid) !== -1);
        },
        deletedRows() {
            return this.deleted_templates.filter(item => this.matches(item, false))
                .map(item => Object.assign({}, item, {type: this.typeOf(item)}));
        },
        defaultType() {
            return this.types.find(type => type.uid === this.default_type) || null;
        },
        defaultChoices() {
            if (!this.defaultType) {
                return [];
            }
            return this.allTemplates.filter(item => this.defaultType.keys.indexOf(item.data_type) !== -1)
                .sort((a, b) => (TEMPLATES_KIND_ORDER[this.kindOf(a)] - TEMPLATES_KIND_ORDER[this.kindOf(b)])
                    || String(a.name).localeCompare(String(b.name)));
        },
        emptyText() {
            if (this.hasFilters) {
                return this.$t('no_templates_match');
            }
            return this.query.tab === 'mine' ? this.$t('no_templates_created_by_you') : this.$t('no_templates_found');
        },
        menuEditable() {
            return !!this.menu_item && this.kindOf(this.menu_item) === 'custom';
        }
    },
    methods: {
        updateUrl: function(changes) {
            const query = Object.assign({}, this.query, changes);
            Object.keys(TEMPLATES_URL_DEFAULTS).forEach(key => {
                if (query[key] === TEMPLATES_URL_DEFAULTS[key]) {
                    delete query[key];
                }
            });
            if (JSON.stringify(query) !== JSON.stringify(this.$route.query)) {
                this.$router.replace({query: query});
            }
        },
        clearSearch: function() {
            this.search = '';
            this.updateUrl({q: ''});
        },
        clearFilters: function() {
            this.search = '';
            this.updateUrl({q: '', kind: 'all', lang: 'all'});
        },
        savedFolded: function() {
            try {
                const value = JSON.parse(sessionStorage.getItem(TEMPLATES_FOLDED_KEY));
                return Array.isArray(value) ? value : [];
            } catch (e) {
                return [];
            }
        },
        load: async function() {
            this.load_error = '';
            try {
                const responses = await Promise.all([
                    this.schemas.length ? null : axios.get(CI.site_url + '/api/schemas', {params: {include_core: true}}).catch(() => null),
                    axios.get(CI.site_url + '/api/templates/')
                ]);
                if (responses[0]) {
                    const schemas = responses[0].data && responses[0].data.schemas;
                    this.schemas = Array.isArray(schemas) ? schemas.filter(Boolean) : [];
                }
                const templates = (responses[1].data && responses[1].data.templates) || {};
                this.templates = {
                    core: Array.isArray(templates.core) ? templates.core : [],
                    custom: Array.isArray(templates.custom) ? templates.custom : []
                };
            } catch (error) {
                this.load_error = this.errorText(error);
            } finally {
                this.is_loading = false;
            }
        },
        loadDeleted: async function() {
            try {
                const response = await axios.get(CI.site_url + '/api/templates/deleted');
                const templates = (response.data && response.data.templates) || {};
                this.deleted_templates = Array.isArray(templates.custom) ? templates.custom : [];
                this.deleted_loaded = true;
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        reload: function() {
            this.load();
            if (this.deleted_loaded) {
                this.loadDeleted();
            }
        },
        // templates are edited in another tab: show the changes when the user comes back
        reloadOnReturn: function() {
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && !this.is_loading) {
                    this.reload();
                }
            });
        },
        errorText: function(error) {
            const data = error && error.response && error.response.data;
            if (typeof data === 'string' && data.trim()) {
                return data;
            }
            if (data && (data.message || data.error)) {
                return data.message || data.error;
            }
            return (error && error.message) || this.$t('failed');
        },
        // delete: admins, template admins and the owner
        canManage: function(item) {
            if (this.user.is_admin || this.user.can_template_admin) {
                return true;
            }
            return !!this.user.user_id && parseInt(this.user.user_id, 10) === parseInt(item.owner_id, 10);
        },
        kindOf: function(item) {
            if (item.template_type === 'core') {
                return 'core';
            }
            return item.is_generated ? 'generated' : 'custom';
        },
        matches: function(item, by_kind) {
            if (by_kind && this.kindOf(item) !== this.query.kind) {
                return false;
            }
            if (this.query.lang !== 'all' && item.lang !== this.query.lang) {
                return false;
            }
            if (this.searchText) {
                return [item.name, item.uid].some(value => String(value || '').toLowerCase().indexOf(this.searchText) !== -1);
            }
            return true;
        },
        typeOf: function(item) {
            return this.types.find(type => type.keys.indexOf(item.data_type) !== -1) || {uid: item.data_type, label: item.data_type, icon: null};
        },
        schemaLabel: function(uid, fallback) {
            if (uid && this.$te(uid)) {
                return this.$t(uid);
            }
            return fallback || uid || this.$t('unknown');
        },
        languageName: function(code) {
            try {
                const name = new Intl.DisplayNames([document.documentElement.lang || 'en'], {type: 'language'}).of(code);
                if (name && name !== code) {
                    return name;
                }
            } catch (e) {
                // not a language code
            }
            return String(code).toUpperCase();
        },
        // the search term marked in a text
        parts: function(text) {
            text = String(text || '');
            const index = this.searchText ? text.toLowerCase().indexOf(this.searchText) : -1;
            if (index === -1) {
                return [{text: text, match: false}];
            }
            const end = index + this.searchText.length;
            return [
                {text: text.substring(0, index), match: false},
                {text: text.substring(index, end), match: true},
                {text: text.substring(end), match: false}
            ].filter(part => part.text);
        },
        isFolded: function(group) {
            return this.folded.indexOf(group.uid) !== -1;
        },
        toggleGroup: function(group) {
            this.folded = this.isFolded(group)
                ? this.folded.filter(uid => uid !== group.uid)
                : this.folded.concat([group.uid]);
        },
        toggleAll: function() {
            const uids = this.groups.map(group => group.uid);
            this.folded = this.allFolded
                ? this.folded.filter(uid => uids.indexOf(uid) === -1)
                : Array.from(new Set(this.folded.concat(uids)));
        },
        jumpTo: function(group) {
            this.folded = this.folded.filter(uid => uid !== group.uid);
            this.$nextTick(() => {
                const el = document.getElementById('templates-group-' + group.uid);
                if (el) {
                    el.scrollIntoView({behavior: 'smooth', block: 'start'});
                }
            });
        },
        editUrl: function(item) {
            return CI.site_url + '/templates/edit/' + item.uid;
        },
        changedLabel: function(timestamp) {
            return shortDate(moment.unix(timestamp), this.$t.bind(this));
        },
        changedTitle: function(timestamp) {
            return moment.unix(timestamp).format('LLL');
        },
        showMenu: function(event, item) {
            const rect = event.currentTarget.getBoundingClientRect();
            this.menu = false;
            this.menu_x = rect.right;
            this.menu_y = rect.bottom;
            this.menu_item = item;
            this.$nextTick(() => this.menu = true);
        },
        open: function(path) {
            window.open(CI.site_url + path + this.menu_item.uid);
        },
        openDialog: function(name) {
            if (name === 'share' && this.menu_item.data_type === 'admin_meta') {
                name = 'acl';
            }
            this['dialog_' + name] = true;
        },
        // default template of a project type
        openDefault: function(type) {
            const current = this.allTemplates.find(item => item.default && type.keys.indexOf(item.data_type) !== -1);
            this.default_type = type.uid;
            this.default_uid = current ? current.uid : null;
            this.default_error = '';
        },
        saveDefault: async function() {
            const item = this.allTemplates.find(template => template.uid === this.default_uid);
            if (!item) {
                return;
            }
            this.default_saving = true;
            this.default_error = '';
            try {
                await this.setDefault(item);
                this.default_type = null;
            } catch (error) {
                this.default_error = this.errorText(error);
            } finally {
                this.default_saving = false;
            }
        },
        setDefault: async function(item) {
            await axios.post(CI.site_url + '/api/templates/default/' + item.data_type + '/' + item.uid, {});
            await this.load();
            EventBus.$emit('onSuccess', this.$t('template_default_set', {type: this.typeOf(item).label, name: item.name}));
        },
        makeDefault: function(item) {
            this.setDefault(item).catch(error => this.$alert(this.errorText(error), {color: 'error'}));
        },
        duplicate: async function(item) {
            try {
                const response = await axios.post(CI.site_url + '/api/templates/duplicate/' + item.uid, {});
                const copy = response.data && response.data.template;
                await this.load();
                if (copy && copy.uid) {
                    window.open(this.editUrl(copy));
                }
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        usageTotal: function(item) {
            return (item.project_count || 0) + (item.version_count || 0);
        },
        usageLabel: function(item) {
            const count = item.project_count || 0;
            return count === 1 ? this.$t('template_projects_one') : this.$t('template_projects', {count: count.toLocaleString()});
        },
        usageTitle: function(item) {
            const versions = item.version_count || 0;
            if (!versions) {
                return this.$t('template_used_by_help');
            }
            return this.$t('template_used_by_versions_help', {count: versions.toLocaleString()});
        },
        // the server refuses to delete a template that projects or their versions use
        inUseText: function(item) {
            if (!this.usageTotal(item)) {
                return '';
            }
            const versions = item.version_count || 0;
            return versions
                ? this.$t('template_in_use_versions', {name: item.name, projects: this.usageLabel(item), count: versions.toLocaleString()})
                : this.$t('template_in_use', {name: item.name, projects: this.usageLabel(item)});
        },
        remove: async function(item) {
            if (this.inUseText(item)) {
                this.$alert(this.inUseText(item), {title: this.$t('template_cannot_delete'), color: 'info'});
                return;
            }
            const ok = await PageConfirm.ask({
                title: this.$t('delete_template_title'),
                message: this.$t('delete_template_message', {name: item.name}),
                confirmLabel: this.$t('delete'),
                danger: true
            });
            if (!ok) {
                return;
            }
            try {
                await axios.post(CI.site_url + '/api/templates/delete/' + item.uid, {});
                EventBus.$emit('onSuccess', this.$t('template_deleted', {name: item.name}));
                this.reload();
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        restore: async function(item) {
            try {
                await axios.post(CI.site_url + '/api/templates/restore/' + item.uid, {});
                EventBus.$emit('onSuccess', this.$t('template_restored', {name: item.name}));
                this.reload();
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        purge: async function(item) {
            if (this.inUseText(item)) {
                this.$alert(this.inUseText(item), {title: this.$t('template_cannot_delete'), color: 'info'});
                return;
            }
            const ok = await PageConfirm.ask({
                title: this.$t('delete_permanently'),
                message: this.$t('purge_template_message', {name: item.name}),
                confirmLabel: this.$t('delete_permanently'),
                danger: true
            });
            if (!ok) {
                return;
            }
            try {
                await axios.post(CI.site_url + '/api/templates/purge/' + item.uid, {});
                EventBus.$emit('onSuccess', this.$t('template_purged', {name: item.name}));
                this.loadDeleted();
            } catch (error) {
                this.$alert(this.errorText(error), {color: 'error'});
            }
        },
        onImported: function(template) {
            this.load();
            if (template && template.uid) {
                window.open(this.editUrl(template));
            }
        }
    },
    template: `
    <div class="vue-templates-component">
        <div class="container-fluid projects-page templates-page">

            <div class="projects-head">
                <h1 class="projects-title">{{$t('templates')}}</h1>
                <v-btn v-if="canImport && query.tab !== 'deleted'" class="page-btn" small outlined @click="dialog_import = true">
                    <v-icon small left>mdi-upload</v-icon>{{$t('import_template')}}
                </v-btn>
            </div>

            <div class="projects-tabs" role="group" :aria-label="$t('templates')">
                <button v-for="item in tabs" :key="item.value" type="button" class="projects-tab"
                    :class="{'is-on': query.tab === item.value}" :aria-pressed="String(query.tab === item.value)" @click="updateUrl({tab: item.value})">
                    <v-icon v-if="item.value === 'deleted'" small class="mr-1">mdi-delete-outline</v-icon>{{ item.text }}<span v-if="!is_loading && item.count !== null" class="projects-count ml-2">{{ item.count.toLocaleString() }}</span>
                </button>
            </div>

            <div class="projects-toolbar">
                <div class="projects-search">
                    <v-icon small>mdi-magnify</v-icon>
                    <input type="text" dir="auto" v-model="search" :placeholder="$t('search_templates_placeholder')" :aria-label="$t('search_templates_placeholder')">
                    <button v-if="search" type="button" class="projects-search-clear" :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                        <v-icon small>mdi-close</v-icon>
                    </button>
                </div>

                <div v-if="query.tab !== 'deleted'" class="projects-segment templates-kinds" role="group" :aria-label="$t('template_kind')">
                    <button v-for="kind in kinds" :key="kind.value" type="button" :class="{'is-on': query.kind === kind.value}" :aria-pressed="String(query.kind === kind.value)"
                        :title="kind.help" @click="updateUrl({kind: kind.value})">{{ kind.text }}</button>
                </div>

                <v-menu offset-y nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{'is-on': query.lang !== 'all'}" :aria-label="$t('language') + ': ' + languageLabel" v-bind="attrs" v-on="on">
                            <v-icon small>mdi-translate</v-icon>
                            <span>{{ languageLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="updateUrl({lang: 'all'})">
                            <v-list-item-title>{{ $t('all_languages') }}</v-list-item-title>
                            <v-icon v-if="query.lang === 'all'" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                        <v-list-item v-for="language in languages" :key="language.value" @click="updateUrl({lang: language.value})">
                            <v-list-item-title>{{ language.text }} <span class="templates-lang-code">{{ language.value }}</span></v-list-item-title>
                            <v-icon v-if="query.lang === language.value" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <button v-if="hasFilters" type="button" class="projects-link" @click="clearFilters">{{ $t('clear_filters') }}</button>
                <span class="flex-grow-1"></span>
                <button v-if="query.tab !== 'deleted' && groups.length > 1" type="button" class="projects-link" @click="toggleAll">
                    {{ allFolded ? $t('expand_all') : $t('collapse_all') }}
                </button>
            </div>

            <div v-if="is_loading" class="page-card templates-state page-empty-state">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
                <div>{{$t('loading_templates')}}</div>
            </div>

            <div v-else-if="load_error" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-alert-circle-outline</v-icon>
                <div>{{ load_error }}</div>
                <v-btn class="page-btn" small outlined @click="load">{{$t('retry')}}</v-btn>
            </div>

            <!-- deleted templates -->
            <v-card v-else-if="query.tab === 'deleted'" class="page-card projects-card">
                <div v-if="!deleted_loaded" class="page-empty-state">
                    <v-progress-circular indeterminate color="primary"></v-progress-circular>
                </div>
                <div v-else-if="!deletedRows.length" class="page-empty-state">
                    <v-icon size="40">mdi-delete-empty-outline</v-icon>
                    <div>{{ hasFilters ? $t('no_templates_match') : $t('no_deleted_templates_found') }}</div>
                    <v-btn v-if="hasFilters" class="page-btn" small outlined @click="clearFilters">{{$t('clear_filters')}}</v-btn>
                </div>
                <div v-else class="projects-table-wrap">
                    <table class="table page-table projects-table templates-table">
                        <thead>
                            <tr>
                                <th>{{$t('template')}}</th>
                                <th class="templates-col-type">{{$t('project_type')}}</th>
                                <th class="templates-col-lang">{{$t('language')}}</th>
                                <th class="templates-col-used">{{$t('template_used_by')}}</th>
                                <th class="projects-col-owner">{{$t('owner')}}</th>
                                <th class="projects-col-changed">{{$t('deleted')}}</th>
                                <th class="templates-col-restore"></th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in deletedRows" :key="item.uid">
                                <td>
                                    <div class="projects-item">
                                            <div class="projects-thumb templates-thumb" aria-hidden="true"><v-icon size="22">mdi-alpha-t-box-outline</v-icon></div>
                                            <div class="projects-item-text">
                                            <div class="projects-item-title" dir="auto"><template v-for="part in parts(item.name)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></div>
                                            <div class="templates-uid"><template v-for="part in parts(item.uid)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="templates-col-type">
                                    <span class="templates-type">
                                        <img v-if="item.type.icon" :src="item.type.icon" alt="">
                                        {{ item.type.label }}
                                    </span>
                                </td>
                                <td class="templates-col-lang"><span class="templates-lang" :title="languageName(item.lang)">{{ item.lang }}</span></td>
                                <td class="templates-col-used">
                                    <span v-if="usageTotal(item)" :title="usageTitle(item)">{{ usageLabel(item) }}</span>
                                    <span v-else class="projects-not-shared">{{ $t('template_not_used') }}</span>
                                </td>
                                <td class="projects-col-owner"><div class="projects-ellipsis" :title="item.owner_name">{{ item.owner_name || '–' }}</div></td>
                                <td class="projects-col-changed">
                                    <template v-if="item.deleted_at">
                                        <div :title="changedTitle(item.deleted_at)">{{ changedLabel(item.deleted_at) }}</div>
                                        <div v-if="item.deleted_by_name" class="projects-changed-by projects-ellipsis" :title="$t('deleted_by') + ': ' + item.deleted_by_name">{{ item.deleted_by_name }}</div>
                                    </template>
                                </td>
                                <td class="templates-col-restore">
                                    <v-btn class="page-btn" small outlined @click="restore(item)"><v-icon small left>mdi-restore</v-icon>{{$t('restore')}}</v-btn>
                                </td>
                                <td class="projects-col-actions">
                                    <v-btn small icon :title="$t('more_options')" :aria-label="$t('more_options') + ': ' + item.name" aria-haspopup="menu" @click.stop="showMenu($event, item)">
                                        <v-icon>mdi-dots-vertical</v-icon>
                                    </v-btn>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </v-card>

            <v-card v-else-if="!groups.length" class="page-card projects-card">
                <div class="page-empty-state">
                    <v-icon size="40">mdi-file-search-outline</v-icon>
                    <div>{{ emptyText }}</div>
                    <v-btn v-if="hasFilters" class="page-btn" small outlined @click="clearFilters">{{$t('clear_filters')}}</v-btn>
                </div>
            </v-card>

            <template v-else>
                <nav v-if="groups.length > 1" class="templates-jump" :aria-label="$t('project_type')">
                    <button v-for="group in groups" :key="group.uid" type="button" class="projects-chip templates-jump-chip" @click="jumpTo(group)">
                        <img v-if="group.icon" :src="group.icon" alt="">
                        {{ group.label }}<span class="projects-count">{{ group.items.length }}</span>
                    </button>
                </nav>

                <v-card v-for="group in groups" :key="group.uid" :id="'templates-group-' + group.uid" class="page-card projects-card templates-group">
                    <div class="templates-group-head">
                        <button type="button" class="collections-toggle" :aria-expanded="String(!isFolded(group))"
                            :aria-label="(isFolded(group) ? $t('expand') : $t('collapse')) + ': ' + group.label" @click="toggleGroup(group)">
                            <v-icon small>{{ isFolded(group) ? 'mdi-chevron-right' : 'mdi-chevron-down' }}</v-icon>
                        </button>
                        <span class="templates-type-icon">
                            <img v-if="group.icon" :src="group.icon" alt="">
                            <span v-else>{{ group.label.charAt(0) }}</span>
                        </span>
                        <h2 class="templates-group-title" @click="toggleGroup(group)">{{ group.label }}</h2>
                        <span class="projects-count">{{ group.items.length === 1 ? $t('templates_count_one') : $t('templates_count', {count: group.items.length}) }}</span>
                        <span class="templates-group-default">
                            <template v-if="group.default_template">
                                {{ $t('new_projects_use') }}
                                <a :href="editUrl(group.default_template)" target="_blank" dir="auto">{{ group.default_template.name }}</a>
                            </template>
                            <span v-else class="projects-not-shared">{{ $t('no_default_template') }}</span>
                            <v-btn v-if="canSetDefault" class="page-btn" x-small text color="primary" @click="openDefault(group)">{{ $t('change') }}</v-btn>
                        </span>
                    </div>

                    <div v-if="!isFolded(group)" class="projects-table-wrap">
                        <table class="table page-table projects-table templates-table">
                            <thead>
                                <tr>
                                    <th>{{$t('template')}}</th>
                                    <th class="templates-col-kind">{{$t('template_kind')}}</th>
                                    <th class="templates-col-lang">{{$t('language')}}</th>
                                    <th class="templates-col-version">{{$t('version')}}</th>
                                    <th class="templates-col-used">{{$t('template_used_by')}}</th>
                                    <th class="projects-col-owner">{{$t('owner')}}</th>
                                    <th class="projects-col-changed">{{$t('modified')}}</th>
                                    <th class="projects-col-actions"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in group.items" :key="item.uid">
                                    <td>
                                        <div class="projects-item">
                                          <div class="projects-thumb templates-thumb" aria-hidden="true"><v-icon size="22">mdi-alpha-t-box-outline</v-icon></div>
                                          <div class="projects-item-text">
                                        <div class="templates-name-row">
                                            <a class="projects-item-title" :href="editUrl(item)" target="_blank" dir="auto"><template v-for="part in parts(item.name)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></a>
                                            <span v-if="item.default" class="templates-badge is-default" :title="$t('template_default_help', {type: group.label})"><v-icon x-small>mdi-check</v-icon>{{ $t('default') }}</span>
                                            <span v-if="item.is_private == 1" class="templates-badge" :title="$t('template_private_help')"><v-icon x-small>mdi-lock-outline</v-icon>{{ $t('private') }}</span>
                                        </div>
                                        <div v-if="item.description" class="templates-description" dir="auto" :title="item.description">{{ item.description }}</div>
                                        <div class="templates-uid"><template v-for="part in parts(item.uid)"><mark v-if="part.match">{{ part.text }}</mark><template v-else>{{ part.text }}</template></template></div>
                                          </div>
                                        </div>
                                    </td>
                                    <td class="templates-col-kind">
                                        <span class="templates-kind" :class="'is-' + kindOf(item)" :title="$t('template_kind_' + kindOf(item) + '_help')">
                                            <v-icon v-if="kindOf(item) !== 'custom'" x-small>mdi-lock-outline</v-icon>{{ $t('template_kind_' + kindOf(item)) }}
                                        </span>
                                    </td>
                                    <td class="templates-col-lang"><span class="templates-lang" :title="languageName(item.lang)">{{ item.lang }}</span></td>
                                    <td class="templates-col-version">{{ item.version || '–' }}</td>
                                    <td class="templates-col-used">
                                        <span v-if="usageTotal(item)" :title="usageTitle(item)">{{ usageLabel(item) }}</span>
                                        <span v-else class="projects-not-shared">{{ $t('template_not_used') }}</span>
                                    </td>
                                    <td class="projects-col-owner">
                                        <div v-if="item.owner_name" class="projects-ellipsis" :title="$t('owner') + ': ' + item.owner_name">{{ item.owner_name }}</div>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="projects-col-changed">
                                        <template v-if="item.changed">
                                            <div :title="changedTitle(item.changed)">{{ changedLabel(item.changed) }}</div>
                                            <div v-if="item.changed_by_name" class="projects-changed-by projects-ellipsis" :title="$t('changed_by') + ': ' + item.changed_by_name">{{ item.changed_by_name }}</div>
                                        </template>
                                        <span v-else class="projects-not-shared">–</span>
                                    </td>
                                    <td class="projects-col-actions">
                                        <v-btn small icon :title="$t('more_options')" :aria-label="$t('more_options') + ': ' + item.name" aria-haspopup="menu" @click.stop="showMenu($event, item)">
                                            <v-icon>mdi-dots-vertical</v-icon>
                                        </v-btn>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </v-card>
            </template>
        </div>

        <v-menu v-model="menu" :position-x="menu_x" :position-y="menu_y" absolute left offset-y>
            <v-list v-if="menu_item && query.tab === 'deleted'" dense class="datafiles-menu">
                <v-list-item @click="open('/api/templates/')">
                    <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('export_json')}}</v-list-item-title>
                </v-list-item>
                <v-divider class="my-1"></v-divider>
                <v-list-item class="datafiles-menu-danger" @click="purge(menu_item)">
                    <v-list-item-icon><v-icon small>mdi-delete-forever-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('delete_permanently')}}</v-list-item-title>
                </v-list-item>
            </v-list>
            <v-list v-else-if="menu_item" dense class="datafiles-menu">
                <v-list-item :href="editUrl(menu_item)" target="_blank">
                    <v-list-item-icon><v-icon small>{{ menuEditable ? 'mdi-pencil-outline' : 'mdi-eye-outline' }}</v-icon></v-list-item-icon>
                    <v-list-item-title>{{ menuEditable ? $t('edit') : $t('view') }}</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="canDuplicate" @click="duplicate(menu_item)">
                    <v-list-item-icon><v-icon small>mdi-content-copy</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('duplicate')}}</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="canSetDefault && !menu_item.default" @click="makeDefault(menu_item)">
                    <v-list-item-icon><v-icon small>mdi-check-circle-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{ $t('make_default_for', {type: typeOf(menu_item).label}) }}</v-list-item-title>
                </v-list-item>

                <v-divider class="my-1"></v-divider>
                <v-list-item @click="open('/templates/preview/')">
                    <v-list-item-icon><v-icon small>mdi-eye-outline</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('preview')}}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="open('/templates/table/')">
                    <v-list-item-icon><v-icon small>mdi-table</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('template_as_table')}}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="open('/templates/pdf/')">
                    <v-list-item-icon><v-icon small>mdi-file-pdf-box</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('pdf')}}</v-list-item-title>
                </v-list-item>
                <v-list-item @click="open('/api/templates/')">
                    <v-list-item-icon><v-icon small>mdi-code-json</v-icon></v-list-item-icon>
                    <v-list-item-title>{{$t('export_json')}}</v-list-item-title>
                </v-list-item>

                <template v-if="menuEditable">
                    <v-divider class="my-1"></v-divider>
                    <v-list-item @click="openDialog('share')">
                        <v-list-item-icon><v-icon small>mdi-account-multiple-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('share')}}</v-list-item-title>
                    </v-list-item>
                    <v-list-item @click="openDialog('revisions')">
                        <v-list-item-icon><v-icon small>mdi-history</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('revisions')}}</v-list-item-title>
                    </v-list-item>
                    <v-list-item @click="openDialog('uuid')">
                        <v-list-item-icon><v-icon small>mdi-key-outline</v-icon></v-list-item-icon>
                        <v-list-item-title>{{$t('UUID')}}</v-list-item-title>
                    </v-list-item>
                    <template v-if="canManage(menu_item)">
                        <v-divider class="my-1"></v-divider>
                        <v-list-item class="datafiles-menu-danger" @click="remove(menu_item)">
                            <v-list-item-icon><v-icon small>mdi-delete-outline</v-icon></v-list-item-icon>
                            <v-list-item-title>{{$t('delete')}}</v-list-item-title>
                        </v-list-item>
                    </template>
                </template>
                <div v-else class="templates-menu-note">{{ $t('template_kind_' + kindOf(menu_item) + '_help') }}</div>
            </v-list>
        </v-menu>

        <!-- default template of a project type -->
        <v-dialog :value="!!default_type" max-width="560" scrollable :persistent="default_saving" content-class="page-dialog" @input="default_type = null">
            <v-card v-if="defaultType" class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('default_template_title', {type: defaultType.label}) }}</div>
                    <v-btn icon small :disabled="default_saving" @click="default_type = null" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <p class="page-dialog-help mt-0">{{ $t('default_template_help', {type: defaultType.label}) }}</p>
                    <div class="templates-pick-list" role="radiogroup" :aria-label="$t('default_template_title', {type: defaultType.label})">
                        <label v-for="item in defaultChoices" :key="item.uid" class="templates-pick" :class="{'is-on': default_uid === item.uid}">
                            <input type="radio" name="templates-default" :value="item.uid" v-model="default_uid">
                            <span class="templates-pick-text">
                                <span class="templates-name-row">
                                    <b dir="auto">{{ item.name }}</b>
                                    <span class="templates-kind" :class="'is-' + kindOf(item)">{{ $t('template_kind_' + kindOf(item)) }}</span>
                                    <span class="templates-lang" :title="languageName(item.lang)">{{ item.lang }}</span>
                                </span>
                                <span class="templates-uid">{{ item.uid }}</span>
                            </span>
                        </label>
                    </div>
                    <div v-if="default_error" class="page-dialog-note is-error" role="alert">{{ default_error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small :disabled="default_saving" @click="default_type = null">{{ $t('cancel') }}</v-btn>
                    <v-btn class="page-btn" color="primary" depressed small :loading="default_saving" :disabled="!default_uid" @click="saveDefault">{{ $t('set_as_default') }}</v-btn>
                </div>
            </v-card>
        </v-dialog>

        <vue-template-import v-model="dialog_import" @imported="onImported"></vue-template-import>

        <template v-if="menuEditable">
            <vue-template-share :key="'s' + menu_item.uid" v-model="dialog_share" :template_id="menu_item.uid"></vue-template-share>
            <vue-template-acl :key="'a' + menu_item.uid" v-model="dialog_acl" :template_id="menu_item.uid"></vue-template-acl>
            <vue-template-revision-history :key="'r' + menu_item.uid" v-model="dialog_revisions" :template_id="menu_item.uid"></vue-template-revision-history>
            <vue-template-uuid :key="'u' + menu_item.uid" v-model="dialog_uuid" :template_id="menu_item.uid" @update-uuid="load"></vue-template-uuid>
        </template>
    </div>
    `
});
