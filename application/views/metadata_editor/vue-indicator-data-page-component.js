/**
 * Indicator project data hub: browse published rows; import via button (no tabs).
 */
Vue.component('indicator-data-page', {
    props: {
        file_id: { type: String, default: 'INDICATOR_DATA' }
    },
    data: function() {
        return {
            showImport: false,
            binding: null,
            bindingLoading: true,
            hasPublishedData: false,
            /** data_notes report from the last data import (notes read from the data CSV + checks) */
            dataImportNotes: null
        };
    },
    watch: {
        '$route.query.tab': function() {
            this.syncViewFromRoute();
        }
    },
    created: function() {
        this.loadBinding();
    },
    methods: {
        loadBinding: function() {
            var vm = this;
            var sid = vm.$store.state.project_id;
            vm.bindingLoading = true;
            axios.get(CI.base_url + '/api/indicator_dsd/binding/' + sid)
                .then(function(res) {
                    vm.binding = res.data || {};
                })
                .catch(function() {
                    vm.binding = { bound: false, column_count: 0 };
                })
                .then(function() {
                    vm.bindingLoading = false;
                    vm.syncViewFromRoute();
                });
        },
        syncViewFromRoute: function() {
            this.showImport = this.$route.query.tab === 'import';
        },
        showImportView: function() {
            this.showImport = true;
            if (this.$route.query.tab !== 'import') {
                this.$router.replace({
                    path: this.$route.path,
                    query: Object.assign({}, this.$route.query, { tab: 'import' })
                }).catch(function() {});
            }
        },
        showBrowseView: function() {
            this.showImport = false;
            var q = Object.assign({}, this.$route.query);
            delete q.tab;
            this.$router.replace({ path: this.$route.path, query: q }).catch(function() {});
        },
        onImported: function(result) {
            var vm = this;
            vm.dataImportNotes = result && result.data_notes ? result.data_notes : null;
            vm.loadBinding();
            vm.showBrowseView();
            vm.$nextTick(function() {
                var explorer = vm.$refs.explorer;
                if (explorer && typeof explorer.loadPage === 'function') {
                    explorer.loadPage(0);
                }
            });
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onSuccess', 'Indicator data imported');
            }
        },
        onExplorerDataState: function(state) {
            this.hasPublishedData = !!(state && state.hasData);
        },
        exportData: function() {
            var explorer = this.$refs.explorer;
            if (explorer && typeof explorer.exportCsv === 'function') {
                explorer.exportCsv();
            }
        },
        deleteData: function() {
            var explorer = this.$refs.explorer;
            if (explorer && typeof explorer.confirmDeleteAllData === 'function') {
                explorer.confirmDeleteAllData();
            }
        }
    },
    template: `
        <div class="container-fluid pt-5 mt-5 mb-5 pb-5 indicator-data-page">
            <v-card class="page-card">
                <template v-if="showImport">
                    <div class="page-card-head">
                        <div>
                            <button type="button" class="idsd-back-link" @click="showBrowseView">
                                <v-icon x-small>mdi-arrow-left</v-icon>
                                {{ $t('back') || 'Back' }}
                            </button>
                            <h5 class="page-card-title">{{ $t('import_indicator_data') || 'Import indicator data' }}</h5>
                            <div class="page-card-sub">
                                Upload a CSV whose headers match the bound data structure, then choose which indicator ID to import.
                            </div>
                        </div>
                    </div>
                    <v-card-text class="page-card-body">
                        <indicator-dsd-import
                            embedded
                            @imported="onImported"
                        ></indicator-dsd-import>
                    </v-card-text>
                </template>

                <template v-else>
                    <div class="page-card-head">
                        <div>
                            <h5 class="page-card-title">
                                <v-icon class="page-card-title-icon">mdi-table-large</v-icon>
                                {{ $t('indicator_data') || 'Data' }}
                            </h5>
                        </div>
                        <div class="page-card-actions">
                            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="bindingLoading" @click="showImportView">
                                <v-icon left small>mdi-upload</v-icon>{{ $t('import_indicator_data') || 'Import data' }}
                            </v-btn>
                            <v-btn class="page-btn" small outlined :disabled="bindingLoading" to="/indicator-notes">
                                <v-icon left small>mdi-note-text-outline</v-icon>{{ $t('indicator_notes') || 'Notes' }}
                            </v-btn>
                            <v-btn
                                v-if="hasPublishedData && $store.state.user_has_edit_permission"
                                class="page-btn"
                                small
                                outlined
                                :disabled="bindingLoading"
                                @click="exportData"
                            >
                                <v-icon left small>mdi-download</v-icon>{{ $t('export_csv') || 'Download data' }}
                            </v-btn>
                            <v-btn
                                v-if="hasPublishedData"
                                class="page-btn page-btn-danger"
                                small
                                outlined
                                :disabled="bindingLoading"
                                @click="deleteData"
                            >
                                <v-icon left small>mdi-delete-outline</v-icon>{{ $t('delete_data') || 'Delete data' }}
                            </v-btn>
                        </div>
                    </div>
                    <v-card-text class="page-card-body">
                        <div v-if="dataImportNotes" class="mb-3" style="position:relative;">
                            <indicator-notes-report
                                :summary="dataImportNotes.from_data_csv"
                                :checks="dataImportNotes.checks"
                                :notes-count="typeof dataImportNotes.notes_count === 'number' ? dataImportNotes.notes_count : null"
                                :warning="dataImportNotes.warning || ''"
                                :generated="dataImportNotes.generated_ids || null"
                                source="data_csv"
                                dismissible
                                @dismiss="dataImportNotes = null"
                            ></indicator-notes-report>
                        </div>

                        <v-progress-linear v-if="bindingLoading" indeterminate color="primary" class="mb-3"></v-progress-linear>
                        <indicator-timeseries-data-explorer
                            v-if="!bindingLoading"
                            ref="explorer"
                            :file_id="file_id"
                            embedded
                            hide-toolbar
                            @data-state="onExplorerDataState"
                            @go-import="showImportView"
                        ></indicator-timeseries-data-explorer>
                    </v-card-text>
                </template>
            </v-card>
        </div>
    `
});
