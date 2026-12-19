Vue.component('admin-metadata-history', {
    props: [],
    data() {
        return {
            is_loading: false,
            history: [],
            deep: 0,
            pagination: {
                page: 1,
                limit: 15,
                total: 0,
            },
        }
    },
    mounted:function(){
        this.$nextTick(() => {
            this.loadEditHistory();
        });
    },
    watch: {
        '$route'(to, from) {
            this.pagination.page = 1;
            this.loadEditHistory();
        }
    },
    methods: {
        loadEditHistory: async function()
        {
            const vm = this;
            vm.is_loading = true;

            const projectId = this.ProjectID;
            const templateUid = this.MetadataTemplateUID;

            if (projectId === null || projectId === undefined || projectId === '' ||
                templateUid === null || templateUid === undefined || templateUid === '') {
                vm.is_loading = false;
                vm.history = [];
                vm.pagination.total = 0;
                return;
            }

            const offset = (vm.pagination.page - 1) * vm.pagination.limit;
            const url = CI.base_url + '/api/admin-metadata/edit_history/' + projectId + '/' + templateUid;

            try {
                const resp = await axios.get(url, {
                    params: {
                        limit: vm.pagination.limit,
                        offset: offset,
                    },
                });

                if (resp.data && resp.data.status === 'success') {
                    if (Array.isArray(resp.data.data)) {
                        vm.history = resp.data.data;
                        vm.pagination.total = resp.data.total || 0;
                        if (resp.data.limit) {
                            vm.pagination.limit = resp.data.limit;
                        }
                    } else {
                        vm.history = [];
                        vm.pagination.total = 0;
                    }
                } else {
                    vm.history = [];
                    vm.pagination.total = 0;
                }
            } catch (error) {
                console.error('Error loading admin metadata history:', error);
                vm.history = [];
                vm.pagination.total = 0;
            } finally {
                vm.is_loading = false;
            }
        },
        onPageChange: function(page) {
            this.pagination.page = page;
            this.loadEditHistory();
        },
        momentDate(date) {
            return moment(date).format("YYYY/MM/DD hh:mm A");
        },
    },
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        MetadataTemplateUID(){
            return this.$route.params.type_id;
        },
        totalPages() {
            if (!this.pagination.limit) {
                return 0;
            }
            return Math.ceil(this.pagination.total / this.pagination.limit);
        },
    },
    template: `
        <div class="vue-admin-metadata-history-component container-fluid pt-5 mt-5 mb-5 pb-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                        <v-btn
                            v-if="MetadataTemplateUID"
                            outlined
                            small
                            class="page-btn page-btn-icon"
                            :to="'/metadata-types/' + MetadataTemplateUID"
                            :title="$t('Back')"
                        >
                            <v-icon small>mdi-arrow-left</v-icon>
                        </v-btn>
                        <div style="min-width: 0;">
                            <h1 class="page-card-title">{{$t('Change log')}} — Admin Metadata</h1>
                            <div v-if="MetadataTemplateUID" class="page-card-sub">
                                Template UID: <code class="schemas-code">{{MetadataTemplateUID}}</code>
                            </div>
                        </div>
                    </div>
                    <span v-if="!is_loading && pagination.total > 0" class="data-explorer-range">
                        {{ pagination.total }} {{$t('entries') || 'entries'}}
                    </span>
                </div>

                <div v-if="is_loading" class="pa-5">
                    <div class="idsd-loading">
                        <v-progress-circular indeterminate size="20" width="2" color="primary"></v-progress-circular>
                        <span>Loading history...</span>
                    </div>
                </div>

                <div v-else-if="history && history.length > 0" class="pa-5">
                    <v-simple-table class="idsd-data-table phistory-table">
                        <template v-slot:default>
                            <thead>
                                <tr>
                                    <th class="text-left" style="width:200px">Date</th>
                                    <th class="text-left" style="width:140px">User</th>
                                    <th class="text-left"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="revision in history" :key="revision.id">
                                    <td class="text-no-wrap">{{momentDate(revision.created)}}</td>
                                    <td class="text-no-wrap">{{revision.username}}</td>
                                    <td>
                                        <div class="phistory-json">
                                            <vue-json-pretty :data="revision.metadata" :deep="deep" />
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                    </v-simple-table>

                    <div v-if="totalPages > 1" class="data-explorer-footer">
                        <span class="data-explorer-range">
                            {{ pagination.page }} / {{ totalPages }}
                        </span>
                        <v-pagination
                            v-model="pagination.page"
                            :length="totalPages"
                            :total-visible="7"
                            @input="onPageChange"
                        ></v-pagination>
                    </div>
                </div>

                <div v-else class="pa-5">
                    <div class="page-empty-state">
                        {{$t("no_revisions_found")}}. History will appear here after you make changes to this admin metadata.
                    </div>
                </div>
            </v-card>
        </div>
    `
});
