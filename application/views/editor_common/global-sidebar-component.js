/**
 * Global sidebar: the main menu on the left of the page.
 *
 * Usage, next to <vue-global-site-header>:
 *   <global-sidebar active="projects"></global-sidebar>
 *
 * The choice between labels and icons only is remembered. A page can keep its own:
 * <body data-global-sidebar="editor"> starts with icons only, to leave room for the field tree.
 *
 * The top bar shows a button to open and close it on pages that load this file.
 * Colours and sizes: "global sidebar" in vue-app/assets/styles.css
 */
var GlobalSidebar = Vue.observable({
    collapsed: false,  // icons only (wide screens)
    open: false        // slid over the page (small screens)
});

GlobalSidebar.inEditor = document.body.dataset.globalSidebar === 'editor';
GlobalSidebar.storageKey = 'me_sidebar_collapsed' + (GlobalSidebar.inEditor ? '_editor' : '');

GlobalSidebar.isSmallScreen = function () {
    return window.matchMedia('(max-width: 959px)').matches;
};

GlobalSidebar.applyClasses = function () {
    document.body.classList.add('has-global-sidebar');
    document.body.classList.toggle('global-sidebar-collapsed', GlobalSidebar.collapsed);
};

GlobalSidebar.toggle = function () {
    if (GlobalSidebar.isSmallScreen()) {
        GlobalSidebar.open = !GlobalSidebar.open;
        return;
    }
    GlobalSidebar.collapsed = !GlobalSidebar.collapsed;
    GlobalSidebar.applyClasses();
    try {
        localStorage.setItem(GlobalSidebar.storageKey, GlobalSidebar.collapsed ? '1' : '0');
    } catch (e) {
        // storage is blocked: the choice lasts until the page is closed
    }
};

// before the page is drawn, so that the content does not jump
GlobalSidebar.collapsed = GlobalSidebar.inEditor;
try {
    const saved = localStorage.getItem(GlobalSidebar.storageKey);
    if (saved !== null) {
        GlobalSidebar.collapsed = saved === '1';
    }
} catch (e) {}
GlobalSidebar.applyClasses();

Vue.component('global-sidebar', {
    props: {
        active: { type: String, default: '' }
    },
    data: function () {
        return {
            state: GlobalSidebar,
            smallScreen: GlobalSidebar.isSmallScreen(),
            version: <?php echo json_encode(defined('APP_VERSION') ? 'v' . APP_VERSION : '', JSON_HEX_TAG); ?>
        };
    },
    computed: {
        // labels are hidden only when collapsed on wide screens; small screens slide the full menu over the page
        showTooltips: function () {
            return this.state.collapsed && !this.smallScreen;
        },
        groups: function () {
            const info = (typeof CI !== 'undefined' && CI.user_info) || {};
            const enabled = name => info[name + '_enabled'] !== false;
            // pages that do not set a permission: administrators only
            const can = name => (info[name] !== undefined ? info[name] === true : info.is_admin === true);

            return [
                {
                    title: this.label('nav_workspace', 'Workspace'),
                    items: [
                        { id: 'projects', page: 'editor', icon: 'mdi-text-box-outline', title: this.label('projects', 'Projects') },
                        { id: 'collections', page: 'collections', icon: 'mdi-folder-text-outline', title: this.label('collections', 'Collections') }
                    ]
                },
                {
                    title: this.label('nav_library', 'Library'),
                    items: [
                        { id: 'templates', page: 'templates', icon: 'mdi-alpha-t-box-outline', title: this.label('templates', 'Templates') },
                        { id: 'schemas', page: 'schemas', icon: 'mdi-file-tree-outline', title: this.label('schemas', 'Schemas'), show: can('has_schema_permission') && enabled('schemas') },
                        { id: 'codelists', page: 'codelists', icon: 'mdi-format-list-bulleted-type', title: this.label('codelists', 'Codelists'), show: can('has_codelist_permission') },
                        { id: 'tags', page: 'tags', icon: 'mdi-tag-multiple-outline', title: this.label('tags', 'Tags'), show: can('has_schema_permission') && enabled('tags') },
                        { id: 'data_structures', page: 'data_structures', icon: 'mdi-sitemap-outline', title: this.label('data_structures', 'Data structures'), show: can('has_data_structure_permission') && enabled('data_structures') }
                    ]
                },
                {
                    title: this.label('nav_activity', 'Activity'),
                    items: [
                        { id: 'issues', page: 'issues', icon: 'mdi-alert-circle-outline', title: this.label('issues', 'Issues'), show: enabled('issues') },
                        { id: 'publish_queue', page: 'publish-queue', icon: 'mdi-cloud-upload-outline', title: this.label('publishing_queue', 'Publishing queue'), show: can('can_view_publish_queue') || info.is_admin === true },
                        { id: 'notifications', page: 'notifications', icon: 'mdi-bell-outline', title: this.label('notifications', 'Notifications') },
                        { id: 'jobs', page: 'jobs', icon: 'mdi-clock-outline', title: this.label('my_jobs', 'My jobs') }
                    ]
                },
                {
                    title: this.label('nav_settings', 'Settings'),
                    items: [
                        { id: 'catalogs', page: 'settings/catalogs', icon: 'mdi-lan-connect', title: this.label('catalog_connections', 'Catalog connections') },
                        { id: 'admin', page: 'admin', icon: 'mdi-cog-outline', title: this.label('site_administration', 'Site administration'), show: info.can_access_admin_dashboard === true }
                    ]
                }
            ].map(group => ({ title: group.title, items: group.items.filter(item => item.show !== false) }))
             .filter(group => group.items.length > 0);
        }
    },
    created: function () {
        document.addEventListener('keydown', this.onKeydown);
        window.addEventListener('resize', this.onResize);
    },
    beforeDestroy: function () {
        document.removeEventListener('keydown', this.onKeydown);
        window.removeEventListener('resize', this.onResize);
    },
    methods: {
        // not every page loads every language file: use the English label if the key has no text
        label: function (key, fallback) {
            const text = this.$t(key);
            return text && text !== key ? text : fallback;
        },
        pageUrl: function (page) {
            return CI.site_url.replace(/\/$/, '') + '/' + page;
        },
        onResize: function () {
            this.smallScreen = GlobalSidebar.isSmallScreen();
        },
        toggleCollapsed: function () {
            GlobalSidebar.toggle();
        },
        onKeydown: function (event) {
            if (event.key === 'Escape' && this.state.open) {
                this.state.open = false;
            }
        }
    },
    template: `
        <div class="global-sidebar-wrap">
            <div v-if="state.open" class="global-sidebar-scrim" @click="state.open = false"></div>
            <nav id="global-sidebar" class="global-sidebar" :class="{ 'is-open': state.open }" :aria-label="label('main_menu', 'Main menu')">
                <div v-for="group in groups" :key="group.title" class="gs-group">
                    <div class="gs-group-title"><span>{{group.title}}</span></div>
                    <v-tooltip
                        v-for="item in group.items"
                        :key="item.id"
                        right
                        :disabled="!showTooltips"
                        open-delay="150"
                    >
                        <template v-slot:activator="{ on, attrs }">
                            <a
                                v-bind="attrs"
                                v-on="on"
                                class="gs-item"
                                :class="{ 'is-active': item.id === active }"
                                :href="pageUrl(item.page)"
                                :aria-label="item.title"
                                :aria-current="item.id === active ? 'page' : null"
                            >
                                <v-icon>{{item.icon}}</v-icon>
                                <span class="gs-label">{{item.title}}</span>
                            </a>
                        </template>
                        <span>{{item.title}}</span>
                    </v-tooltip>
                </div>
                <div class="gs-footer">
                    <v-tooltip v-if="!smallScreen" right :disabled="!showTooltips" open-delay="150">
                        <template v-slot:activator="{ on, attrs }">
                            <button
                                v-bind="attrs"
                                v-on="on"
                                type="button"
                                class="gs-item gs-collapse"
                                :aria-label="state.collapsed ? label('expand_menu', 'Expand menu') : label('collapse_menu', 'Collapse menu')"
                                :aria-expanded="state.collapsed ? 'false' : 'true'"
                                aria-controls="global-sidebar"
                                @click="toggleCollapsed"
                            >
                                <v-icon>{{ state.collapsed ? 'mdi-chevron-double-right' : 'mdi-chevron-double-left' }}</v-icon>
                                <span class="gs-label">{{ label('collapse_menu', 'Collapse menu') }}</span>
                            </button>
                        </template>
                        <span>{{ label('expand_menu', 'Expand menu') }}</span>
                    </v-tooltip>
                    <div v-if="version" class="gs-version" :title="'Metadata Editor ' + version">{{version}}</div>
                </div>
            </nav>
        </div>
    `
});
