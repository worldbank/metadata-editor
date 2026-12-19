// Projects using a global data structure (editor_project_dsd).
Vue.component('data-structure-projects', {
    props: {
        id: { type: [String, Number], required: true }
    },
    data: function () {
        return {
            loading: false,
            projects: [],
            total: 0,
            page: 1,
            perPage: 15,
            structureLabel: ''
        };
    },
    computed: {
        numericId: function () {
            return parseInt(this.id, 10);
        },
        pageOffset: function () {
            return (this.page - 1) * this.perPage;
        }
    },
    watch: {
        id: function () {
            this.page = 1;
            this.bootstrap();
        }
    },
    mounted: function () {
        this.bootstrap();
    },
    methods: {
        apiBase: function () {
            return ((typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '')
                + '/api/data_structures';
        },
        notifyFail: function (err) {
            var m = 'Request failed';
            if (err && err.response && err.response.data && err.response.data.message) {
                m = err.response.data.message;
            }
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onFail', m);
            }
        },
        bootstrap: function () {
            var vm = this;
            if (!vm.numericId || isNaN(vm.numericId)) {
                return;
            }
            axios.get(vm.apiBase() + '/single/' + vm.numericId)
                .then(function (res) {
                    if (res.data && res.data.status === 'success' && res.data.data_structure) {
                        var ds = res.data.data_structure;
                        vm.structureLabel = (ds.title || ds.name || '') + ' (' + (ds.agency || '') + ' / ' + (ds.version || '') + ')';
                    }
                })
                .catch(function () { /* ignore */ });
            vm.loadProjects();
        },
        loadProjects: function () {
            var vm = this;
            vm.loading = true;
            axios.get(vm.apiBase() + '/projects/' + vm.numericId, {
                params: { page: vm.page, per_page: vm.perPage }
            })
                .then(function (res) {
                    vm.loading = false;
                    if (res.data && res.data.status === 'success') {
                        vm.projects = res.data.projects || [];
                        vm.total = res.data.total != null ? Number(res.data.total) : vm.projects.length;
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.notifyFail(err);
                });
        },
        prevPage: function () {
            if (this.page > 1 && !this.loading) {
                this.page--;
                this.loadProjects();
            }
        },
        nextPage: function () {
            if (this.pageOffset + this.perPage < this.total && !this.loading) {
                this.page++;
                this.loadProjects();
            }
        },
        back: function () {
            this.$router.push('/');
        },
        goViewDsd: function () {
            this.$router.push('/view/' + this.numericId);
        },
        projectUrl: function (item) {
            var base = (typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '';
            return base + '/editor/edit/' + item.id;
        },
        projectStatusLabel: function (status) {
            if (status === null || status === undefined || status === '') {
                return '—';
            }
            var s = String(status).toLowerCase();
            if (s === 'complete') return 'Complete';
            if (s === 'archived') return 'Archived';
            if (s === 'draft') return 'Draft';
            return String(status);
        },
        projectStatusBadgeClass: function (status) {
            var s = String(status || '').toLowerCase();
            if (s === 'complete') return 'is-default';
            if (s === 'archived') return '';
            return '';
        }
    },
    template: `
        <div class="schemas-form-page codelists-view-page">
            <a href="#/" class="members-back" @click.prevent="back">
                <v-icon small>mdi-arrow-left</v-icon>{{ $t('back_to_data_structures') }}
            </a>

            <div class="projects-head">
                <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                    <h1 class="projects-title">
                        {{ $t('projects_using_dsd') }}
                        <span v-if="structureLabel" class="members-collection" dir="auto">{{ structureLabel }}</span>
                    </h1>
                </div>
                <div class="projects-head-actions" v-if="numericId">
                    <v-btn small outlined class="page-btn" @click="goViewDsd">
                        <v-icon left small>mdi-eye-outline</v-icon>{{ $t('view_data_structure') }}
                    </v-btn>
                </div>
            </div>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <div class="d-flex align-center" style="gap: 8px;">
                        <h2 class="page-card-title">{{ $t('dsd_projects') }}</h2>
                        <span class="page-group-count">{{ total }}</span>
                    </div>
                </div>
                <v-progress-linear v-if="loading" indeterminate height="2" color="primary"></v-progress-linear>
                <div v-if="projects.length" class="projects-table-wrap">
                    <table class="page-table codelists-view-table">
                        <thead>
                            <tr>
                                <th style="width: 80px;">ID</th>
                                <th>{{ $t('title') }}</th>
                                <th style="width: 120px;">Type</th>
                                <th style="width: 110px;">{{ $t('status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in projects" :key="item.id">
                                <td class="schemas-mono codelists-muted">{{ item.id }}</td>
                                <td>
                                    <a :href="projectUrl(item)" class="projects-item-title" target="_blank" rel="noopener" dir="auto">
                                        {{ item.title || item.id }}
                                    </a>
                                </td>
                                <td>
                                    <span v-if="item.type" class="codelists-lang-tag">{{ item.type }}</span>
                                    <span v-else class="codelists-muted">—</span>
                                </td>
                                <td>
                                    <span v-if="item.status" class="templates-badge" :class="projectStatusBadgeClass(item.status)">
                                        {{ projectStatusLabel(item.status) }}
                                    </span>
                                    <span v-else class="codelists-muted">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else-if="!loading" class="schemas-section-body schemas-empty">
                    {{ $t('no_projects_using_dsd') }}
                </div>
                <div v-if="total > perPage || page > 1" class="codelists-pager">
                    <span class="projects-count">
                        {{ (pageOffset + 1).toLocaleString() }}–{{ Math.min(pageOffset + perPage, total).toLocaleString() }} of {{ total.toLocaleString() }}
                    </span>
                    <div class="d-flex align-center" style="gap: 4px;">
                        <v-btn icon small class="page-btn" :disabled="page <= 1 || loading" @click="prevPage" aria-label="Previous page">
                            <v-icon small>mdi-chevron-left</v-icon>
                        </v-btn>
                        <v-btn icon small class="page-btn" :disabled="pageOffset + perPage >= total || loading" @click="nextPage" aria-label="Next page">
                            <v-icon small>mdi-chevron-right</v-icon>
                        </v-btn>
                    </div>
                </div>
            </v-card>
        </div>
    `
});
