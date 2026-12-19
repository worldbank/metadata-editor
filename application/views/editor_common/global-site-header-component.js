Vue.component('vue-global-site-header', {
    data() {
        return {
            languages: [],
            current_language: {
                title:'Language',
            },
            unreadCount: 0,
            recentNotifications: [],
            notificationsLoading: false,
            notificationPollTimer: null,
            searchQuery: '',
            searchFocused: false,
            accountMenuOpen: false,
            langMenuExpanded: false,
            // only on pages with the main menu (global-sidebar-component.js)
            sidebar: typeof GlobalSidebar !== 'undefined' ? GlobalSidebar : null
        }  
    },
    mounted() {
        this.loadLanguages();
        this.startNotificationPolling();
        this.syncSearchFromUrl();
        document.addEventListener('keydown', this.onGlobalKeydown);
    },
    beforeDestroy() {
        this.stopNotificationPolling();
        document.removeEventListener('keydown', this.onGlobalKeydown);
    },
    methods: {
        label: function(key, fallback) {
            var text = this.$t(key);
            return text && text !== key ? text : fallback;
        },
        syncSearchFromUrl: function() {
            try {
                var params = new URLSearchParams(window.location.search);
                var kw = params.get('keywords');
                if (kw) {
                    this.searchQuery = kw;
                }
            } catch (e) {}
        },
        onGlobalKeydown: function(e) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
                var input = this.$refs.headerSearchInput;
                if (input) {
                    e.preventDefault();
                    input.focus();
                    input.select();
                }
            }
        },
        submitSearch: function() {
            var q = (this.searchQuery || '').trim();
            var base = (CI.site_url || '').replace(/\/$/, '') + '/editor';
            window.location.href = q ? (base + '?keywords=' + encodeURIComponent(q)) : base;
        },
        clearSearch: function() {
            this.searchQuery = '';
            if (this.$refs.headerSearchInput) {
                this.$refs.headerSearchInput.focus();
            }
        },
        pageLink: function(page) {
            this.accountMenuOpen = false;
            window.location.href = CI.site_url + '/' + page;
        },
        notificationsApi: function() {
            return (CI.site_url || '').replace(/\/?$/, '/') + 'api/notifications';
        },
        startNotificationPolling: function() {
            if (!this.isLoggedIn) {
                return;
            }
            this.refreshNotifications();
            var vm = this;
            this.stopNotificationPolling();
            this.notificationPollTimer = setInterval(function () {
                vm.refreshUnreadCount();
            }, 90000);
        },
        stopNotificationPolling: function() {
            if (this.notificationPollTimer) {
                clearInterval(this.notificationPollTimer);
                this.notificationPollTimer = null;
            }
        },
        refreshUnreadCount: function() {
            var vm = this;
            if (!vm.isLoggedIn) {
                return;
            }
            axios.get(vm.notificationsApi() + '/unread_count')
                .then(function (response) {
                    if (response.data && typeof response.data.unread_count === 'number') {
                        vm.unreadCount = response.data.unread_count;
                    }
                })
                .catch(function () {
                    // keep last known count
                });
        },
        refreshNotifications: function() {
            var vm = this;
            if (!vm.isLoggedIn) {
                return;
            }
            vm.notificationsLoading = true;
            axios.get(vm.notificationsApi(), { params: { unread: 1, limit: 5, offset: 0 } })
                .then(function (response) {
                    var data = response.data || {};
                    vm.recentNotifications = data.notifications || [];
                    if (typeof data.unread_count === 'number') {
                        vm.unreadCount = data.unread_count;
                    }
                })
                .catch(function () {
                    // keep last known list
                })
                .finally(function () {
                    vm.notificationsLoading = false;
                });
        },
        onNotificationsMenu: function(isOpen) {
            if (isOpen) {
                this.refreshNotifications();
            }
        },
        openHeaderNotification: function(item) {
            var page = 'notifications';
            if (item && item.id) {
                page += '?id=' + item.id;
            }
            this.pageLink(page);
        },
        formatNotificationTime: function(value) {
            if (!value) {
                return '';
            }
            if (typeof moment !== 'undefined') {
                return moment.unix(value).fromNow();
            }
            return '';
        },
        switchLanguage: function(lang) {
            const params = new URLSearchParams();
            params.append('language', lang);
            
            axios.post(CI.site_url + '/api/languages/switch', params, {
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                }
            })
            .then(response => {
                if (response.data && response.data.status === 'success') {
                    // Update current language display
                    if (response.data.language_display) {
                        this.current_language.title = response.data.language_display;
                    }
                    // Reload the page to apply the new language
                    window.location.reload();
                } else {
                    console.error('Language switch failed:', response.data);
                    alert('Failed to switch language. Please try again.');
                }
            })
            .catch(error => {
                console.error('Error switching language:', error);
                alert('Error switching language. Please try again.');
            });
        },
        loadLanguages: function() {
            axios.get(CI.site_url + '/api/languages')
                .then(response => {
                    console.log('Languages loaded:', response.data);
                    if (response.data && response.data.languages) {
                    this.languages = response.data.languages;

                        if (response.data.current_language_title) {
                            this.current_language.title = response.data.current_language_title;
                        }

                    } else {
                        console.error('Unexpected response format:', response.data);
                    }
                })
                .catch(error => {
                    console.error('Error loading languages:', error);
                }
            );
        }
    },
    computed:{
        sidebarToggleLabel(){
            const hidden = this.sidebar.isSmallScreen() ? !this.sidebar.open : this.sidebar.collapsed;
            const key = hidden ? 'show_menu' : 'hide_menu';
            const text = this.$t(key);
            return text && text !== key ? text : (hidden ? 'Show menu' : 'Hide menu');
        },

        BaseUrl(){
            //remove index.php
            let base_url = CI.base_url;
            if (base_url.endsWith('/index.php')) {
                base_url = base_url.slice(0, -10);
            }
            return base_url;
        },
        canAccessSiteAdmin(){
            if (!CI || !CI.user_info) {
                return false;
            }
            return CI.user_info.can_access_admin_dashboard === true;
        },
        isLoggedIn(){
            if (!CI || !CI.user_info) {
                return false;
            }
            return CI.user_info.is_logged_in === true || !!CI.user_info.username;
        },
        userDisplayName(){
            if (!CI || !CI.user_info) {
                return '';
            }
            return CI.user_info.username || '';
        },
        userInitials(){
            var name = (this.userDisplayName || '').trim();
            if (!name) {
                return '?';
            }
            var parts = name.split(/[\s._-]+/).filter(Boolean);
            if (parts.length >= 2) {
                return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
            }
            return name.slice(0, 2).toUpperCase();
        },
        userRoleLabel(){
            if (!CI || !CI.user_info) {
                return '';
            }
            if (CI.user_info.is_admin === true) {
                return this.label('administrator', 'Administrator');
            }
            if (CI.user_info.can_access_admin_dashboard === true) {
                return this.label('site_administration', 'Site administration');
            }
            return '';
        },
        searchShortcutLabel(){
            var isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad|iPod/i.test(navigator.platform || navigator.userAgent || '');
            return isMac ? '⌘K' : 'Ctrl K';
        }

    },
    template: `
        <div class="vue-global-site-header">
            <v-app-bar color="primary-dark" dark height="52">
                <v-btn
                    v-if="sidebar"
                    icon
                    class="global-sidebar-toggle"
                    :title="sidebarToggleLabel"
                    :aria-label="sidebarToggleLabel"
                    aria-controls="global-sidebar"
                    @click="sidebar.toggle()"
                >
                    <v-icon>mdi-menu</v-icon>
                </v-btn>
                <v-toolbar-title class="site-brand">
                    <a :href="BaseUrl">
                        <img :src="BaseUrl + '/vue-app/assets/images/logo-white.svg'" alt="">
                        <span>Metadata Editor</span>
                    </a>
                </v-toolbar-title>

                <form v-if="isLoggedIn" class="header-search" :class="{ 'is-focused': searchFocused }" @submit.prevent="submitSearch" role="search">
                    <v-icon small class="header-search-icon">mdi-magnify</v-icon>
                    <input
                        ref="headerSearchInput"
                        v-model="searchQuery"
                        type="text"
                        dir="auto"
                        class="header-search-input"
                        :placeholder="label('search_projects', 'Search projects…')"
                        :aria-label="label('search_projects', 'Search projects')"
                        @focus="searchFocused = true"
                        @blur="searchFocused = false"
                        @keydown.esc="$event.target.blur()"
                    >
                    <button v-if="searchQuery" type="button" class="header-search-clear" :aria-label="label('clear', 'Clear')" @click="clearSearch">
                        <v-icon x-small>mdi-close</v-icon>
                    </button>
                    <kbd v-else-if="!searchFocused" class="header-search-kbd">{{ searchShortcutLabel }}</kbd>
                </form>
                <v-spacer v-else></v-spacer>

                <div class="header-actions">
                    <v-btn
                        icon
                        dark
                        class="header-icon-btn"
                        :title="label('help', 'Help & About')"
                        :aria-label="label('help', 'Help & About')"
                        @click="pageLink('about')"
                    >
                        <v-icon size="20">mdi-help-circle-outline</v-icon>
                    </v-btn>

                    <v-menu v-if="!isLoggedIn && languages.length" offset-y style="z-index: 2000;">
                        <template v-slot:activator="{ on, attrs }">
                            <v-btn text small dark v-bind="attrs" v-on="on">
                                <v-icon small left>mdi-translate</v-icon>{{current_language.title}}
                            </v-btn>
                        </template>
                        <v-list dense>
                            <v-list-item v-for="lang in languages" :key="lang.code" @click="switchLanguage(lang.name)">
                                <v-list-item-title>{{lang.display}}</v-list-item-title>
                            </v-list-item>
                        </v-list>
                    </v-menu>

                    <v-menu
                        v-if="isLoggedIn"
                        offset-y
                        left
                        :close-on-content-click="true"
                        style="z-index: 2000;"
                        min-width="360"
                        max-width="420"
                        @input="onNotificationsMenu"
                    >
                        <template v-slot:activator="{ on, attrs }">
                            <v-btn
                                icon
                                dark
                                class="header-icon-btn"
                                v-bind="attrs"
                                v-on="on"
                                :title="label('notifications', 'Notifications')"
                                :aria-label="label('notifications', 'Notifications')"
                            >
                                <v-badge
                                    :value="unreadCount > 0"
                                    :content="unreadCount > 99 ? '99+' : unreadCount"
                                    color="error"
                                    overlap
                                    class="header-notification-badge"
                                >
                                    <v-icon size="20">mdi-bell-outline</v-icon>
                                </v-badge>
                            </v-btn>
                        </template>
                        <v-list two-line dense>
                            <v-subheader>{{ label('notifications', 'Notifications') }}</v-subheader>
                            <v-list-item v-if="notificationsLoading && recentNotifications.length === 0">
                                <v-list-item-title class="grey--text">{{ label('loading', 'Loading...') }}</v-list-item-title>
                            </v-list-item>
                            <div v-else-if="recentNotifications.length === 0" class="header-notification-empty">
                                {{ label('notifications_empty_unread', 'No unread notifications.') }}
                            </div>
                            <v-list-item
                                v-for="item in recentNotifications"
                                :key="item.id"
                                @click="openHeaderNotification(item)"
                            >
                                <v-list-item-icon class="header-notification-item-icon">
                                    <v-icon>mdi-bell-outline</v-icon>
                                </v-list-item-icon>
                                <v-list-item-content>
                                    <v-list-item-title>{{ item.subject || item.title }}</v-list-item-title>
                                    <v-list-item-subtitle>{{ item.title }}</v-list-item-subtitle>
                                </v-list-item-content>
                                <v-list-item-action v-if="item.created">
                                    <v-list-item-action-text>{{ formatNotificationTime(item.created) }}</v-list-item-action-text>
                                </v-list-item-action>
                            </v-list-item>
                            <v-list-item class="header-notification-view-all">
                                <v-btn small text color="primary" @click.stop="pageLink('notifications')">
                                    {{ label('view_all_notifications', 'View all') }}
                                </v-btn>
                            </v-list-item>
                        </v-list>
                    </v-menu>

                    <v-menu
                        v-if="isLoggedIn"
                        v-model="accountMenuOpen"
                        offset-y
                        left
                        :close-on-content-click="false"
                        min-width="260"
                        max-width="290"
                        content-class="header-account-menu"
                        style="z-index: 2000;"
                        @input="function(open){ if (!open) langMenuExpanded = false; }"
                    >
                        <template v-slot:activator="{ on, attrs }">
                            <button
                                type="button"
                                class="header-account-btn"
                                v-bind="attrs"
                                v-on="on"
                                :title="userDisplayName"
                                :aria-label="label('account', 'Account') + (userDisplayName ? ': ' + userDisplayName : '')"
                            >
                                <span class="header-avatar">{{ userInitials }}</span>
                            </button>
                        </template>
                        <v-card class="page-card">
                            <div class="header-account-head">
                                <span class="header-avatar is-lg">{{ userInitials }}</span>
                                <div class="header-account-info">
                                    <div class="header-account-name">{{ userDisplayName }}</div>
                                    <div v-if="userRoleLabel" class="header-account-role">{{ userRoleLabel }}</div>
                                </div>
                            </div>
                            <v-divider></v-divider>
                            <v-list dense class="header-menu-list py-1">
                                <v-list-item @click="pageLink('auth/profile')">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-account-outline</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('profile', 'Profile')}}</v-list-item-title>
                                </v-list-item>
                                <v-list-item @click="pageLink('auth/change_password')">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-lock-outline</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('password', 'Password')}}</v-list-item-title>
                                </v-list-item>
                                <v-list-item v-if="languages.length" @click="langMenuExpanded = !langMenuExpanded">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-translate</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('language', 'Language')}}</v-list-item-title>
                                    <v-list-item-action-text class="header-menu-hint">
                                        {{ current_language.title }}
                                        <v-icon x-small class="ml-1">{{ langMenuExpanded ? 'mdi-chevron-up' : 'mdi-chevron-down' }}</v-icon>
                                    </v-list-item-action-text>
                                </v-list-item>
                                <div v-if="langMenuExpanded && languages.length" class="header-lang-sublist">
                                    <button
                                        v-for="lang in languages"
                                        :key="lang.code"
                                        type="button"
                                        class="header-lang-option"
                                        :class="{ 'is-active': lang.display === current_language.title }"
                                        @click="switchLanguage(lang.name)"
                                    >
                                        <span>{{ lang.display }}</span>
                                        <v-icon v-if="lang.display === current_language.title" x-small color="primary">mdi-check</v-icon>
                                    </button>
                                </div>
                                <v-list-item @click="pageLink('notifications')">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-bell-outline</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('notifications', 'Notifications')}}</v-list-item-title>
                                    <v-list-item-action-text v-if="unreadCount > 0">
                                        <span class="templates-badge is-info">{{ unreadCount }}</span>
                                    </v-list-item-action-text>
                                </v-list-item>
                                <v-list-item v-if="canAccessSiteAdmin" @click="pageLink('admin')">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-cog-outline</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('site_administration', 'Site administration')}}</v-list-item-title>
                                </v-list-item>
                            </v-list>
                            <v-divider></v-divider>
                            <v-list dense class="header-menu-list py-1">
                                <v-list-item @click="pageLink('auth/logout')">
                                    <v-list-item-icon class="mr-3"><v-icon small>mdi-logout</v-icon></v-list-item-icon>
                                    <v-list-item-title>{{label('logout', 'Sign out')}}</v-list-item-title>
                                </v-list-item>
                            </v-list>
                        </v-card>
                    </v-menu>
                </div>

            </v-app-bar>
        </div>
    `
});

