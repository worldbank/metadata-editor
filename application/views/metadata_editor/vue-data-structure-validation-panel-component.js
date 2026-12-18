Vue.component('data-structure-validation-panel', {
    props: {
        structureId: { type: [String, Number], default: null },
        validation: { type: Object, default: null }
    },
    data: function () {
        return {
            loading: false,
            localValidation: null,
            error: null
        };
    },
    computed: {
        numericId: function () {
            var n = parseInt(this.structureId, 10);
            return isNaN(n) ? null : n;
        },
        report: function () {
            return this.validation || this.localValidation;
        },
        isValid: function () {
            return this.report ? !!this.report.valid : null;
        },
        errors: function () {
            return (this.report && this.report.errors) ? this.report.errors : [];
        },
        warnings: function () {
            return (this.report && this.report.warnings) ? this.report.warnings : [];
        },
        roles: function () {
            return (this.report && this.report.roles) ? this.report.roles : [];
        }
    },
    watch: {
        structureId: function () { this.loadIfNeeded(); },
        validation: function (v) {
            if (v) {
                this.localValidation = null;
            } else {
                this.loadIfNeeded();
            }
        }
    },
    mounted: function () {
        this.loadIfNeeded();
    },
    methods: {
        apiBase: function () {
            return ((typeof CI !== 'undefined' && CI.site_url) ? CI.site_url.replace(/\/$/, '') : '') + '/api/data_structures';
        },
        loadIfNeeded: function () {
            if (this.validation || !this.numericId) {
                return;
            }
            this.load();
        },
        load: function () {
            var vm = this;
            if (!vm.numericId) {
                return Promise.resolve();
            }
            vm.loading = true;
            vm.error = null;
            return axios.get(vm.apiBase() + '/validate/' + vm.numericId)
                .then(function (res) {
                    vm.loading = false;
                    if (res.data && res.data.status === 'success') {
                        vm.localValidation = res.data.validation || null;
                    }
                })
                .catch(function (err) {
                    vm.loading = false;
                    vm.error = (err.response && err.response.data && err.response.data.message) || 'Validation failed';
                });
        },
        refresh: function () {
            if (this.validation) {
                return Promise.resolve();
            }
            this.localValidation = null;
            return this.load();
        },
        roleColor: function (role) {
            if (role.present) {
                return 'success';
            }
            if (role.tier === 'recommended') {
                return 'warning';
            }
            return 'error';
        },
        roleBadgeClass: function (role) {
            if (role.present) {
                return 'is-default';
            }
            if (role.tier === 'recommended') {
                return 'is-draft';
            }
            return 'is-error';
        },
        roleIcon: function (role) {
            if (role.present) {
                return 'mdi-check-circle-outline';
            }
            if (role.tier === 'recommended') {
                return 'mdi-alert-outline';
            }
            return 'mdi-close-circle-outline';
        }
    },
    template: `
        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <div class="d-flex align-center" style="gap: 8px;">
                    <h2 class="page-card-title">{{ $t('structure_validation') || 'Structure validation' }}</h2>
                    <v-progress-circular v-if="loading" indeterminate size="15" width="2" color="primary"></v-progress-circular>
                </div>
                <span v-if="isValid === true" class="templates-badge is-default">
                    <v-icon x-small>mdi-check-circle-outline</v-icon>Valid
                </span>
                <span v-else-if="isValid === false" class="templates-badge is-error">
                    <v-icon x-small>mdi-alert-circle-outline</v-icon>Has errors
                </span>
            </div>
            <div v-if="error" class="schemas-section-body">
                <div class="schemas-note is-error">
                    <v-icon small>mdi-alert-circle-outline</v-icon>
                    <div>{{ error }}</div>
                </div>
            </div>
            <div v-else-if="report" class="schemas-section-body">
                <div v-if="roles.length" class="mb-3">
                    <div class="schemas-label mb-2">Role checklist</div>
                    <div class="d-flex flex-wrap" style="gap: 8px;">
                        <span
                            v-for="role in roles"
                            :key="role.type"
                            class="templates-badge"
                            :class="roleBadgeClass(role)"
                        >
                            <v-icon x-small>{{ roleIcon(role) }}</v-icon>
                            <span>{{ role.label }}</span>
                            <span v-if="role.tier === 'recommended'" class="ds-role-tier">(recommended)</span>
                        </span>
                    </div>
                </div>
                <div v-if="errors.length" class="schemas-note is-error mb-2">
                    <v-icon small>mdi-alert-circle-outline</v-icon>
                    <div>
                        <div class="font-weight-medium mb-1">Errors (block publish and import)</div>
                        <ul class="ds-validation-list">
                            <li v-for="(e, i) in errors" :key="'e' + i">{{ e }}</li>
                        </ul>
                    </div>
                </div>
                <div v-if="warnings.length" class="schemas-note is-warning">
                    <v-icon small>mdi-alert-outline</v-icon>
                    <div>
                        <div class="font-weight-medium mb-1">Warnings</div>
                        <ul class="ds-validation-list">
                            <li v-for="(w, i) in warnings" :key="'w' + i">{{ w }}</li>
                        </ul>
                    </div>
                </div>
                <div v-if="!errors.length && !warnings.length" class="schemas-empty">
                    All required roles are present. Geography is recommended when mapping or charting by region.
                </div>
            </div>
        </v-card>
    `
});
