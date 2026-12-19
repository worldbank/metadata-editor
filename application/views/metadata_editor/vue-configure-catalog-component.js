// configure-catalog component
Vue.component('configure-catalog', {
    props: {
        value: {},
        showPublishLink: {
            type: Boolean,
            default: true
        }
    },

    data: function () {
        return {
            catalog_connections: [],
            catalog: {
                title: '',
                uid: '',
                url: 'https://',
                type: 'nada',
                is_official: false,
                api_key: '',
                has_credential: false,
                credential_unreadable: false,
                created_by: null
            },
            dialog: false,
            editing: false,
            editingId: null,
            list_loading: false,
            loaded_once: false,
            loading: false,
            saving: false,
            search: '',
            error_message: '',
            notice_message: '',
            dialog_error: '',
            credential_storage: { available: true, message: null },
            copied_id: null,
            copy_timer: null,
            is_admin: Boolean(CI && CI.user_info && CI.user_info.is_admin),
            can_manage_official: Boolean(CI && CI.user_info && (CI.user_info.can_manage_official || CI.user_info.is_admin)),
            current_user_id: CI && CI.user_info && CI.user_info.user_id ? CI.user_info.user_id : null,
            curators_dialog: false,
            curators_catalog: null,
            curators: [],
            curators_loading: false,
            curators_saving: false,
            curators_error: '',
            curator_selected: null,
            curator_search: '',
            curator_user_results: [],
            curator_search_loading: false,
            curator_search_timer: null,
            catalog_was_official: false
        };
    },

    mounted: function () {
        this.loadCatalogConnections();
    },

    beforeDestroy: function () {
        if (this.curator_search_timer) {
            clearTimeout(this.curator_search_timer);
            this.curator_search_timer = null;
        }
        if (this.copy_timer) {
            clearTimeout(this.copy_timer);
            this.copy_timer = null;
        }
    },

    computed: {
        catalogTypeItems: function () {
            return [
                { text: this.tr('catalog_type_nada', 'NADA'), value: 'nada' },
                { text: this.tr('catalog_type_other', 'Other'), value: 'other' }
            ];
        },

        showAvailabilityRadios: function () {
            return Boolean(this.can_manage_official);
        },

        isNadaType: function () {
            return !this.catalog.type || this.catalog.type === 'nada';
        },

        canEditIdentity: function () {
            if (!this.editing) {
                return true;
            }
            return this.canEditCatalogIdentity(this.catalog);
        },

        isKeyOnlyEdit: function () {
            return this.editing && !this.canEditIdentity;
        },

        dashboardUrl: function () {
            return ((typeof CI !== 'undefined' && CI.site_url) || '').replace(/\/?$/, '/') + 'admin';
        },

        dialogTitle: function () {
            if (!this.editing) {
                return this.tr('create_new_catalog', 'Create new catalog');
            }
            if (this.isKeyOnlyEdit) {
                return this.catalog.has_credential
                    ? this.tr('update_your_api_key', 'Update your API key')
                    : this.tr('add_your_api_key', 'Add your API key');
            }
            return this.tr('edit_catalog', 'Edit catalog');
        },

        saveButtonLabel: function () {
            if (this.isKeyOnlyEdit) {
                return this.tr('save_api_key', 'Save API key');
            }
            return this.editing ? this.tr('update', 'Update') : this.tr('submit', 'Submit');
        },

        filteredCatalogs: function () {
            var q = (this.search || '').trim().toLowerCase();
            if (!q) {
                return this.catalog_connections;
            }
            var vm = this;
            return this.catalog_connections.filter(function (item) {
                var kind = vm.catalogOfficialLabel(item);
                return [item.id, item.title, item.uid, item.url, item.type, kind].some(function (val) {
                    return String(val || '').toLowerCase().indexOf(q) !== -1;
                });
            });
        }
    },

    methods: {
        tr: function (key, fallback) {
            if (this.$te && this.$te(key)) {
                return this.$t(key);
            }
            var val = this.$t ? this.$t(key) : key;
            return (val && val !== key) ? val : fallback;
        },

        askConfirm: function (opts) {
            if (typeof PageConfirm !== 'undefined') {
                return PageConfirm.ask(opts);
            }
            return Promise.resolve(window.confirm(opts.message));
        },

        loadCatalogConnections: function () {
            var vm = this;
            vm.list_loading = true;
            vm.error_message = '';
            axios.get((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections')
                .then(function (response) {
                    if (response.data) {
                        vm.catalog_connections = response.data.connections || [];
                        if (typeof response.data.is_admin !== 'undefined') {
                            vm.is_admin = Boolean(response.data.is_admin);
                        }
                        if (typeof response.data.can_manage_official !== 'undefined') {
                            vm.can_manage_official = Boolean(response.data.can_manage_official);
                        }
                        if (response.data.current_user_id) {
                            vm.current_user_id = response.data.current_user_id;
                        }
                        if (response.data.credential_storage) {
                            vm.credential_storage = response.data.credential_storage;
                        }
                    }
                    vm.loaded_once = true;
                })
                .catch(function (error) {
                    vm.error_message = vm.apiErrorMessage(error, vm.tr('failed', 'Failed to load catalog connections.'));
                    vm.loaded_once = true;
                })
                .finally(function () {
                    vm.list_loading = false;
                });
        },

        resetCatalogForm: function () {
            this.catalog = {
                title: '',
                uid: '',
                url: 'https://',
                type: 'nada',
                is_official: Boolean(this.can_manage_official),
                api_key: '',
                has_credential: false,
                credential_unreadable: false,
                created_by: this.current_user_id
            };
            this.dialog_error = '';
        },

        OpenCreateDialog: function () {
            this.resetCatalogForm();
            this.editing = false;
            this.editingId = null;
            this.loading = false;
            this.dialog = true;
        },

        onRowClick: function (item, event) {
            if (event && event.target && event.target.closest('button, a, .projects-col-actions, .catalogs-id-btn')) {
                return;
            }
            this.EditCatalogConnection(item);
        },

        EditCatalogConnection: function (connection) {
            this.editing = true;
            this.editingId = connection.id;
            this.dialog_error = '';
            this.catalog.has_credential = Boolean(connection.has_credential);
            this.catalog.credential_unreadable = Boolean(connection.credential_unreadable);
            this.catalog.is_official = this.isOfficialCatalog(connection);
            this.catalog_was_official = this.isOfficialCatalog(connection);
            this.catalog.created_by = connection.created_by;
            this.dialog = true;
            this.loadCatalogConnectionDetails(connection);
        },

        CreateCatalogConnection: function () {
            this.dialog_error = '';
            if (this.isNadaType) {
                var error = this.validateNadaUrl(this.catalog.url);
                if (error) {
                    this.dialog_error = this.tr('url_validation_failed', 'URL validation failed') + ': ' + this.tr(error, error);
                    return;
                }
                if (this.catalog.url && this.catalog.url.slice(-1) === '/') {
                    this.catalog.url = this.catalog.url.slice(0, -1);
                }
            }

            var formUrl = this.catalog.url;
            if (!this.isNadaType && (formUrl === 'https://' || formUrl === 'http://')) {
                formUrl = '';
            }
            var formData = {
                title: this.catalog.title,
                type: this.catalog.type || 'nada',
                url: formUrl,
                api_key: this.catalog.api_key
            };
            if (this.can_manage_official) {
                formData.is_official = Boolean(this.catalog.is_official);
            }

            var vm = this;
            vm.saving = true;
            axios.post((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections', formData)
                .then(function () {
                    vm.resetCatalogForm();
                    vm.editing = false;
                    vm.editingId = null;
                    vm.dialog = false;
                    vm.notice_message = vm.tr('catalog_created', 'Catalog connection saved.');
                    vm.loadCatalogConnections();
                })
                .catch(function (err) {
                    vm.dialog_error = vm.apiErrorMessage(err, vm.tr('failed_to_create_catalog_connection', 'Failed to create catalog connection.'));
                })
                .finally(function () {
                    vm.saving = false;
                });
        },

        loadCatalogConnectionDetails: function (connection) {
            var vm = this;
            this.loading = true;
            this.resetCatalogForm();
            this.catalog.uid = connection.uid || '';
            this.catalog.has_credential = Boolean(connection.has_credential);
            this.catalog.credential_unreadable = Boolean(connection.credential_unreadable);
            this.catalog.is_official = this.isOfficialCatalog(connection);
            this.catalog.created_by = connection.created_by;

            axios.get((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/single/' + connection.id)
                .then(function (response) {
                    if (response.data && response.data.connection) {
                        var c = response.data.connection;
                        vm.catalog = {
                            title: c.title,
                            uid: c.uid || '',
                            url: c.url || '',
                            type: c.type || 'nada',
                            is_official: vm.isOfficialCatalog(c),
                            api_key: '',
                            has_credential: Boolean(c.has_credential),
                            credential_unreadable: Boolean(c.credential_unreadable),
                            created_by: c.created_by
                        };
                        vm.catalog_was_official = vm.isOfficialCatalog(c);
                    }
                })
                .catch(function () {
                    vm.catalog = {
                        title: connection.title,
                        uid: connection.uid || '',
                        url: connection.url || '',
                        type: connection.type || 'nada',
                        is_official: vm.isOfficialCatalog(connection),
                        api_key: '',
                        has_credential: Boolean(connection.has_credential),
                        credential_unreadable: Boolean(connection.credential_unreadable),
                        created_by: connection.created_by
                    };
                })
                .finally(function () {
                    vm.loading = false;
                });
        },

        OpenCuratorsDialog: function (item) {
            if (!this.can_manage_official || !this.isOfficialCatalog(item)) {
                return;
            }
            this.curators_catalog = item;
            this.curators = [];
            this.curators_error = '';
            this.curator_selected = null;
            this.curator_search = '';
            this.curator_user_results = [];
            this.curators_dialog = true;
            this.loadCatalogCurators();
        },

        CloseCuratorsDialog: function () {
            this.curators_dialog = false;
            this.curators_catalog = null;
            this.curators = [];
            this.curators_error = '';
            this.curator_selected = null;
            this.curator_search = '';
            this.curator_user_results = [];
        },

        loadCatalogCurators: function () {
            if (!this.curators_catalog || !this.curators_catalog.id) {
                return;
            }
            var vm = this;
            vm.curators_loading = true;
            vm.curators_error = '';
            axios.get((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/curators/' + this.curators_catalog.id)
                .then(function (response) {
                    vm.curators = (response.data && response.data.curators) ? response.data.curators : [];
                })
                .catch(function (error) {
                    vm.curators_error = vm.apiErrorMessage(error, vm.tr('failed', 'Failed to load curators.'));
                })
                .finally(function () {
                    vm.curators_loading = false;
                });
        },

        searchCuratorUsers: function (val) {
            var vm = this;
            if (this.curator_search_timer) {
                clearTimeout(this.curator_search_timer);
            }
            var keywords = (val || '').trim();
            if (keywords.length < 2) {
                this.curator_user_results = [];
                this.curator_search_loading = false;
                return;
            }
            this.curator_search_loading = true;
            this.curator_search_timer = setTimeout(function () {
                axios.get((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/search_users', {
                    params: { keywords: keywords }
                })
                    .then(function (response) {
                        var users = (response.data && response.data.users) ? response.data.users : [];
                        vm.curator_user_results = users.map(function (user) {
                            user.label = vm.curatorUserLabel(user);
                            return user;
                        });
                    })
                    .catch(function () {
                        vm.curator_user_results = [];
                    })
                    .finally(function () {
                        vm.curator_search_loading = false;
                    });
            }, 300);
        },

        curatorUserLabel: function (user) {
            if (!user) {
                return '';
            }
            var name = [user.first_name, user.last_name].filter(Boolean).join(' ').trim();
            if (name && user.username) {
                return name + ' (' + user.username + ')';
            }
            return name || user.username || user.email || '';
        },

        AddCatalogCurator: function () {
            if (!this.curators_catalog || !this.curator_selected || !this.curator_selected.id) {
                return;
            }
            var vm = this;
            vm.curators_saving = true;
            vm.curators_error = '';
            axios.post((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/curators/' + this.curators_catalog.id, {
                user_id: this.curator_selected.id
            })
                .then(function () {
                    vm.curator_selected = null;
                    vm.curator_search = '';
                    vm.curator_user_results = [];
                    vm.loadCatalogCurators();
                })
                .catch(function (error) {
                    vm.curators_error = vm.apiErrorMessage(error, vm.tr('failed', 'Failed to add curator.'));
                })
                .finally(function () {
                    vm.curators_saving = false;
                });
        },

        RemoveCatalogCurator: function (user) {
            if (!this.curators_catalog || !user || !user.user_id) {
                return;
            }
            var vm = this;
            vm.askConfirm({
                title: vm.tr('remove_curator', 'Remove curator'),
                message: vm.tr('confirm_remove_catalog_curator', 'Remove this curator from the catalog?'),
                confirmLabel: vm.tr('remove', 'Remove'),
                danger: true
            }).then(function (ok) {
                if (!ok) { return; }
                vm.curators_saving = true;
                vm.curators_error = '';
                axios.post((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/remove_curator', {
                    catalog_id: vm.curators_catalog.id,
                    user_id: user.user_id
                })
                    .then(function () {
                        vm.loadCatalogCurators();
                    })
                    .catch(function (error) {
                        vm.curators_error = vm.apiErrorMessage(error, vm.tr('failed', 'Failed to remove curator.'));
                    })
                    .finally(function () {
                        vm.curators_saving = false;
                    });
            });
        },

        UpdateCatalogConnection: function () {
            this.dialog_error = '';
            if (this.canEditIdentity && this.isNadaType) {
                var error = this.validateNadaUrl(this.catalog.url);
                if (error) {
                    this.dialog_error = this.tr('url_validation_failed', 'URL validation failed') + ': ' + this.tr(error, error);
                    return;
                }
                if (this.catalog.url && this.catalog.url.slice(-1) === '/') {
                    this.catalog.url = this.catalog.url.slice(0, -1);
                }
            }

            var vm = this;
            var proceed = function () {
                var formData = {
                    id: vm.editingId,
                    api_key: vm.catalog.api_key
                };
                if (vm.canEditIdentity) {
                    formData.title = vm.catalog.title;
                    formData.type = vm.catalog.type || 'nada';
                    formData.url = vm.catalog.url;
                }
                if (vm.can_manage_official) {
                    formData.is_official = Boolean(vm.catalog.is_official);
                }

                vm.saving = true;
                axios.post((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/update', formData)
                    .then(function () {
                        vm.resetCatalogForm();
                        vm.editing = false;
                        vm.editingId = null;
                        vm.dialog = false;
                        vm.notice_message = vm.tr('catalog_updated', 'Catalog connection updated.');
                        vm.loadCatalogConnections();
                    })
                    .catch(function (err) {
                        vm.dialog_error = vm.apiErrorMessage(err, vm.tr('failed_to_update_catalog_connection', 'Failed to update catalog connection.'));
                    })
                    .finally(function () {
                        vm.saving = false;
                    });
            };

            if (this.can_manage_official && this.catalog_was_official && !this.catalog.is_official) {
                this.askConfirm({
                    title: this.tr('catalog_personal', 'Make catalog personal'),
                    message: this.tr('catalog_unshare_confirm', 'Make this catalog personal? Other users will no longer see it.'),
                    confirmLabel: this.tr('update', 'Update'),
                    danger: true
                }).then(function (ok) {
                    if (ok) { proceed(); }
                });
                return;
            }
            proceed();
        },

        SaveCatalog: function () {
            if (this.editing) {
                this.UpdateCatalogConnection();
            } else {
                this.CreateCatalogConnection();
            }
        },

        CancelEdit: function () {
            this.resetCatalogForm();
            this.editing = false;
            this.editingId = null;
            this.loading = false;
            this.saving = false;
            this.dialog = false;
        },

        DeleteMyApiKey: function (catalogId) {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('remove_my_api_key', 'Remove API key'),
                message: vm.tr('confirm_remove_api_key', 'Remove your saved API key for this catalog?'),
                confirmLabel: vm.tr('remove', 'Remove'),
                danger: true
            }).then(function (ok) {
                if (ok) { vm.postDelete(catalogId, false); }
            });
        },

        DeleteCatalog: function (catalogId) {
            var vm = this;
            var item = this.catalog_connections.find(function (row) { return row.id === catalogId; });
            var official = this.isOfficialCatalog(item);
            vm.askConfirm({
                title: vm.tr('delete_catalog', 'Delete catalog'),
                message: vm.tr(
                    official ? 'confirm_delete_catalog' : 'confirm_delete_private_catalog',
                    'Delete this catalog connection?'
                ),
                confirmLabel: vm.tr('delete', 'Delete'),
                danger: true
            }).then(function (ok) {
                if (ok) { vm.postDelete(catalogId, true); }
            });
        },

        postDelete: function (catalogId, deleteCatalog) {
            var formData = new FormData();
            formData.append('catalog_id', catalogId);
            if (deleteCatalog) {
                formData.append('delete_catalog', '1');
            }
            var vm = this;
            vm.error_message = '';
            axios.post((CI.site_url || '').replace(/\/?$/, '/') + 'api/catalog_connections/delete', formData)
                .then(function () {
                    if (vm.editingId === catalogId) {
                        vm.CancelEdit();
                    }
                    vm.notice_message = deleteCatalog
                        ? vm.tr('catalog_deleted', 'Catalog connection deleted.')
                        : vm.tr('api_key_removed', 'API key removed.');
                    vm.loadCatalogConnections();
                })
                .catch(function (error) {
                    vm.error_message = vm.apiErrorMessage(error, vm.tr('failed', 'Request failed.'));
                });
        },

        apiErrorMessage: function (error, fallback) {
            if (error && error.response && error.response.data && error.response.data.message) {
                return error.response.data.message;
            }
            return fallback || this.tr('failed', 'Request failed.');
        },

        validateNadaUrl: function (url) {
            if (!url || (url.indexOf('https://') !== 0 && url.indexOf('http://') !== 0)) {
                return 'url_must_start_with_http';
            }
            if (url.indexOf('index.php') !== -1 || url.indexOf('/api') !== -1) {
                return 'url_must_point_to_root';
            }
            try {
                new URL(url);
            } catch (e) {
                return 'url_is_invalid';
            }
            return null;
        },

        copyCatalogId: function (item) {
            if (!item || item.id == null) {
                return;
            }
            var vm = this;
            var value = String(item.id);
            var markCopied = function () {
                vm.copied_id = item.id;
                if (vm.copy_timer) {
                    clearTimeout(vm.copy_timer);
                }
                vm.copy_timer = setTimeout(function () {
                    vm.copied_id = null;
                }, 1200);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(markCopied).catch(function () {});
                return;
            }
            var input = document.createElement('input');
            input.value = value;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            markCopied();
        },

        isOfficialCatalog: function (item) {
            if (!item) {
                return false;
            }
            return item.is_official === true || item.is_official === 1 || item.is_official === '1';
        },

        catalogOfficialLabel: function (item) {
            return this.isOfficialCatalog(item)
                ? this.tr('catalog_shared_chip', 'Shared')
                : this.tr('catalog_personal_chip', 'Personal');
        },

        catalogOfficialHint: function (item) {
            return this.isOfficialCatalog(item)
                ? this.tr('catalog_shared_hint', 'Available to all users')
                : this.tr('catalog_personal_hint', 'Only visible to you');
        },

        canEditCatalogIdentity: function (item) {
            if (!item) {
                return false;
            }
            if (this.isOfficialCatalog(item)) {
                return Boolean(this.can_manage_official);
            }
            return item.created_by != null && Number(item.created_by) === Number(this.current_user_id);
        },

        canDeleteCatalog: function (item) {
            return this.canEditCatalogIdentity(item);
        },

        editRowTitle: function (item) {
            if (this.canEditCatalogIdentity(item)) {
                return this.tr('edit', 'Edit');
            }
            return item && item.has_credential
                ? this.tr('update_your_api_key', 'Update your API key')
                : this.tr('add_your_api_key', 'Add your API key');
        }
    },

    template: `
        <div class="configure-catalog-component">
            <div class="projects-head justify-space-between">
                <h1 class="projects-title">{{ tr('catalog_connections', 'Catalog connections') }}</h1>
                <v-btn class="page-btn" small color="primary" depressed @click="OpenCreateDialog">
                    <v-icon left small>mdi-plus</v-icon>
                    {{ tr('create_new_catalog', 'Create new catalog') }}
                </v-btn>
            </div>

            <div class="projects-toolbar">
                <div class="projects-search">
                    <v-icon small>mdi-magnify</v-icon>
                    <input
                        type="text"
                        dir="auto"
                        v-model="search"
                        :placeholder="tr('search', 'Search')"
                        :aria-label="tr('search', 'Search')"
                    >
                    <button
                        v-if="search"
                        type="button"
                        class="projects-search-clear"
                        :title="tr('clear', 'Clear')"
                        :aria-label="tr('clear', 'Clear')"
                        @click="search = ''"
                    >
                        <v-icon small>mdi-close</v-icon>
                    </button>
                </div>
                <v-spacer></v-spacer>
                <span v-if="loaded_once" class="projects-count">{{ filteredCatalogs.length.toLocaleString() }}</span>
            </div>

            <div v-if="notice_message" class="schemas-note is-info mb-3 d-flex align-center justify-space-between" role="status">
                <span>{{ notice_message }}</span>
                <v-btn icon x-small @click="notice_message = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <div v-if="error_message" class="schemas-note is-error mb-3 d-flex align-center justify-space-between" role="alert">
                <span>{{ error_message }}</span>
                <v-btn icon x-small @click="error_message = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <div v-if="!credential_storage.available" class="schemas-note is-warning mb-3" role="alert">
                <div>{{ credential_storage.message }}</div>
                <div v-if="is_admin" class="mt-1">
                    <a :href="dashboardUrl">{{ tr('see_dashboard_catalog_key_warning', 'See the warning on the admin dashboard.') }}</a>
                </div>
            </div>

            <div v-if="list_loading && !loaded_once" class="page-card templates-state">
                <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
            </div>

            <div v-else-if="!catalog_connections.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-lan-disconnect</v-icon>
                <div>{{ tr('no_catalogs_found', 'No catalog connections found.') }}</div>
                <v-btn class="page-btn mt-2" small outlined color="primary" @click="OpenCreateDialog">
                    {{ tr('create_new_catalog', 'Create new catalog') }}
                </v-btn>
            </div>

            <div v-else-if="!filteredCatalogs.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">mdi-magnify</v-icon>
                <div>{{ tr('no_catalogs_found', 'No matching catalog connections.') }}</div>
                <button type="button" class="projects-link" @click="search = ''">{{ tr('clear', 'Clear') }}</button>
            </div>

            <v-card v-else class="page-card projects-card">
                <v-progress-linear v-if="list_loading" indeterminate height="2" color="primary"></v-progress-linear>
                <div class="projects-table-wrap" :class="{ 'is-updating': list_loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th>{{ tr('catalog_title', 'Catalog') }}</th>
                                <th class="codelists-col-version">{{ tr('id', 'ID') }}</th>
                                <th class="codelists-col-status">{{ tr('type', 'Type') }}</th>
                                <th class="codelists-col-status">{{ tr('your_api_key', 'Your API key') }}</th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in filteredCatalogs"
                                :key="item.id"
                                class="jobs-row-clickable"
                                @click="onRowClick(item, $event)"
                            >
                                <td>
                                    <div class="projects-item">
                                        <div class="projects-thumb codelists-thumb" aria-hidden="true">
                                            <v-icon size="20" color="primary">mdi-web</v-icon>
                                        </div>
                                        <div class="projects-item-body">
                                            <div class="projects-item-title" dir="auto">{{ item.title }}</div>
                                            <div v-if="item.url" class="projects-item-sub" style="word-break: break-all;">{{ item.url }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="codelists-col-version">
                                    <button
                                        type="button"
                                        class="catalogs-id-btn codelists-mono"
                                        :title="copied_id === item.id ? 'Copied' : tr('copy', 'Copy ID')"
                                        @click.stop="copyCatalogId(item)"
                                    >
                                        {{ item.id }}
                                        <v-icon v-if="copied_id === item.id" x-small color="success" class="ml-1">mdi-check</v-icon>
                                    </button>
                                </td>
                                <td class="codelists-col-status">
                                    <span
                                        class="templates-badge"
                                        :class="isOfficialCatalog(item) ? 'is-info' : ''"
                                        :title="catalogOfficialHint(item)"
                                    >{{ catalogOfficialLabel(item) }}</span>
                                </td>
                                <td class="codelists-col-status">
                                    <span v-if="item.has_credential" class="templates-badge is-default" :title="item.key_last4 ? '••••' + item.key_last4 : ''">
                                        <v-icon x-small>mdi-key</v-icon>
                                        {{ tr('api_key_saved', 'Saved') }}
                                    </span>
                                    <span v-else-if="item.credential_unreadable" class="error--text" :title="tr('api_key_unreadable_hint', 'Your saved API key can no longer be read. Enter it again.')">{{ tr('api_key_reenter', 'Re-enter key') }}</span>
                                    <span v-else class="projects-not-shared">{{ tr('not_set', 'Not set') }}</span>
                                </td>
                                <td class="projects-col-actions">
                                    <v-menu left offset-y nudge-bottom="4">
                                        <template v-slot:activator="{ on, attrs }">
                                            <v-btn icon small :aria-label="tr('actions', 'Actions')" v-bind="attrs" v-on="on" @click.stop>
                                                <v-icon small>mdi-dots-vertical</v-icon>
                                            </v-btn>
                                        </template>
                                        <v-list dense class="datafiles-menu">
                                            <v-list-item @click="EditCatalogConnection(item)">
                                                <v-list-item-icon><v-icon small>mdi-pencil-outline</v-icon></v-list-item-icon>
                                                <v-list-item-title>{{ editRowTitle(item) }}</v-list-item-title>
                                            </v-list-item>
                                            <v-list-item v-if="can_manage_official && isOfficialCatalog(item)" @click="OpenCuratorsDialog(item)">
                                                <v-list-item-icon><v-icon small>mdi-account-multiple-outline</v-icon></v-list-item-icon>
                                                <v-list-item-title>{{ tr('manage_catalog_curators', 'Manage curators') }}</v-list-item-title>
                                            </v-list-item>
                                            <v-divider v-if="item.has_credential || canDeleteCatalog(item)"></v-divider>
                                            <v-list-item v-if="item.has_credential" @click="DeleteMyApiKey(item.id)">
                                                <v-list-item-icon><v-icon small color="error">mdi-key-remove</v-icon></v-list-item-icon>
                                                <v-list-item-title class="error--text">{{ tr('remove_my_api_key', 'Remove my API key') }}</v-list-item-title>
                                            </v-list-item>
                                            <v-list-item v-if="canDeleteCatalog(item)" @click="DeleteCatalog(item.id)">
                                                <v-list-item-icon><v-icon small color="error">mdi-trash-can-outline</v-icon></v-list-item-icon>
                                                <v-list-item-title class="error--text">{{ tr('delete_catalog', 'Delete catalog') }}</v-list-item-title>
                                            </v-list-item>
                                        </v-list>
                                    </v-menu>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </v-card>

            <v-dialog v-model="dialog" max-width="600" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ dialogTitle }}</h2>
                        <span v-if="editing && !isKeyOnlyEdit && catalog.uid" class="templates-badge">{{ catalog.uid }}</span>
                        <v-btn icon small :disabled="saving" @click="CancelEdit" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body" style="max-height: 70vh;">
                        <div v-if="loading" class="text-center py-6">
                            <v-progress-circular indeterminate color="primary" size="24" width="2" class="mr-2"></v-progress-circular>
                            <span class="codelists-muted">{{ tr('loading_catalog_details', 'Loading catalog details...') }}</span>
                        </div>
                        <template v-else>
                            <div v-if="dialog_error" class="schemas-note is-error mb-3" role="alert">{{ dialog_error }}</div>

                            <div v-if="isKeyOnlyEdit">
                                <div class="pq-project-box mb-4">
                                    <div class="projects-item-title">{{ catalog.title }}</div>
                                    <div v-if="catalog.url" class="projects-item-sub" style="word-break: break-all;">{{ catalog.url }}</div>
                                </div>

                                <div class="page-dialog-label">{{ tr('your_api_key', 'Your API key') }}</div>
                                <p class="page-dialog-help mb-2">
                                    {{ catalog.has_credential ? tr('leave_blank_to_keep_existing_key', 'Leave blank to keep your existing key.') : (catalog.credential_unreadable ? tr('api_key_unreadable_hint', 'Your saved API key can no longer be read. Enter it again.') : tr('your_api_key_hint', 'Enter your personal API key for this catalog.')) }}
                                </p>
                                <p v-if="!credential_storage.available" class="page-dialog-help error--text mb-2">{{ tr('api_keys_cannot_be_saved', 'API keys cannot be saved right now.') }}</p>
                                <v-text-field
                                    v-model="catalog.api_key"
                                    outlined
                                    dense
                                    hide-details
                                    type="password"
                                    class="page-field"
                                    :disabled="!credential_storage.available"
                                ></v-text-field>
                            </div>

                            <div v-else>
                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('catalog_type', 'Catalog type') }}</div>
                                    <v-select
                                        v-model="catalog.type"
                                        :items="catalogTypeItems"
                                        outlined
                                        dense
                                        hide-details
                                        class="page-field"
                                    ></v-select>
                                </div>

                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('catalog_title', 'Title') }} *</div>
                                    <v-text-field
                                        v-model="catalog.title"
                                        outlined
                                        dense
                                        hide-details
                                        class="page-field"
                                    ></v-text-field>
                                </div>

                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('catalog_url', 'URL') }} <span v-if="isNadaType">*</span></div>
                                    <v-text-field
                                        v-model="catalog.url"
                                        :hint="tr('catalog_url_hint', '')"
                                        :persistent-hint="Boolean(tr('catalog_url_hint', ''))"
                                        hide-details="auto"
                                        outlined
                                        dense
                                        class="page-field"
                                    ></v-text-field>
                                </div>

                                <div class="page-dialog-section">
                                    <div class="page-dialog-label">{{ tr('api_key', 'API key') }}</div>
                                    <p v-if="editing && catalog.has_credential" class="page-dialog-help mb-2">
                                        {{ tr('leave_blank_to_keep_existing_key', 'Leave blank to keep your existing key.') }}
                                    </p>
                                    <p v-if="!credential_storage.available" class="page-dialog-help error--text mb-2">{{ tr('api_keys_cannot_be_saved', 'API keys cannot be saved right now.') }}</p>
                                    <v-text-field
                                        v-model="catalog.api_key"
                                        outlined
                                        dense
                                        hide-details
                                        type="password"
                                        class="page-field"
                                        :disabled="!credential_storage.available"
                                    ></v-text-field>
                                </div>

                                <div v-if="showAvailabilityRadios" class="page-dialog-section">
                                    <v-radio-group v-model="catalog.is_official" hide-details class="mt-0 pt-0">
                                        <v-radio :value="true" style="margin-bottom: 12px;">
                                            <template v-slot:label>
                                                <div>
                                                    <div class="font-weight-medium" style="font-size: 13px; color: #1b2440;">{{ tr('catalog_shared', 'Shared catalog') }}</div>
                                                    <div style="font-size: 12px; color: #6b7188;">{{ tr('catalog_shared_hint', 'Available to all users.') }}</div>
                                                </div>
                                            </template>
                                        </v-radio>
                                        <v-radio :value="false">
                                            <template v-slot:label>
                                                <div>
                                                    <div class="font-weight-medium" style="font-size: 13px; color: #1b2440;">{{ tr('catalog_personal', 'Personal catalog') }}</div>
                                                    <div style="font-size: 12px; color: #6b7188;">{{ tr('catalog_personal_hint', 'Only visible to you.') }}</div>
                                                </div>
                                            </template>
                                        </v-radio>
                                    </v-radio-group>
                                </div>
                            </div>
                        </template>
                    </div>
                    <v-card-actions class="px-5 py-3" style="gap: 8px; border-top: 1px solid #eef0f5;">
                        <v-btn
                            v-if="isKeyOnlyEdit && catalog.has_credential"
                            class="page-btn"
                            small
                            text
                            color="error"
                            :disabled="saving"
                            @click="DeleteMyApiKey(editingId)"
                        >{{ tr('remove_my_api_key', 'Remove my API key') }}</v-btn>
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text :disabled="saving" @click="CancelEdit">{{ tr('cancel', 'Cancel') }}</v-btn>
                        <v-btn class="page-btn" small color="primary" depressed :disabled="loading" :loading="saving" @click="SaveCatalog">
                            {{ saveButtonLabel }}
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <v-dialog v-model="curators_dialog" max-width="600" scrollable persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ tr('manage_catalog_curators', 'Manage curators') }}</h2>
                        <span v-if="curators_catalog" class="templates-badge">{{ curators_catalog.title }}</span>
                        <v-btn icon small :disabled="curators_saving" @click="CloseCuratorsDialog" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body" style="max-height: 70vh;">
                        <p class="page-dialog-help">{{ tr('catalog_curators_note', 'Curators can review and manage publishing queue items for this catalog.') }}</p>

                        <div v-if="curators_error" class="schemas-note is-error mb-3" role="alert">{{ curators_error }}</div>

                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px;">
                            <v-autocomplete
                                v-model="curator_selected"
                                :items="curator_user_results"
                                :loading="curator_search_loading"
                                :search-input.sync="curator_search"
                                :placeholder="tr('catalog_curators_search', 'Search users...')"
                                item-text="label"
                                item-value="id"
                                return-object
                                hide-no-data
                                hide-selected
                                outlined
                                dense
                                hide-details
                                class="page-field"
                                style="flex: 1 1 auto;"
                                @update:search-input="searchCuratorUsers"
                            ></v-autocomplete>
                            <v-btn
                                class="page-btn"
                                small
                                color="primary"
                                depressed
                                :disabled="!curator_selected || curators_saving"
                                :loading="curators_saving"
                                @click="AddCatalogCurator"
                            >{{ tr('add_curator', 'Add curator') }}</v-btn>
                        </div>

                        <div v-if="curators_loading" class="text-center py-4">
                            <v-progress-circular indeterminate color="primary" size="22" width="2" class="mr-2"></v-progress-circular>
                            <span class="codelists-muted">{{ tr('loading', 'Loading...') }}</span>
                        </div>
                        <div v-else-if="!curators.length" class="codelists-muted py-2">
                            {{ tr('no_catalog_curators', 'No curators assigned yet.') }}
                        </div>
                        <div v-else class="notif-detail-list">
                            <div v-for="user in curators" :key="user.user_id" style="display: flex; align-items: center; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #eef0f5;">
                                <div>
                                    <div style="font-size: 13.5px; font-weight: 500; color: #1b2440;">{{ curatorUserLabel(user) }}</div>
                                    <div v-if="user.email" style="font-size: 12px; color: #6b7188;">{{ user.email }}</div>
                                </div>
                                <v-btn
                                    icon
                                    small
                                    color="error"
                                    :disabled="curators_saving"
                                    :title="tr('remove_curator', 'Remove curator')"
                                    :aria-label="tr('remove_curator', 'Remove curator')"
                                    @click="RemoveCatalogCurator(user)"
                                >
                                    <v-icon small>mdi-close</v-icon>
                                </v-btn>
                            </div>
                        </div>
                    </div>
                    <v-card-actions class="px-5 py-3" style="border-top: 1px solid #eef0f5;">
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text @click="CloseCuratorsDialog">{{ tr('close', 'Close') }}</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    `
});
