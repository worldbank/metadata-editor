//vue variable weights edit component
Vue.component('variable-weights-component', {
    props: {
        value: {},
        sid: { type: [Number, String], default: null },
        fid: { type: String, default: '' },
        excludeUid: { type: [Number, String], default: null }
    },
    data: function () {
        return {
            show_weights_dialog: false,
            weightCandidates: [],
            weightCandidatesLoading: false,
            assignedRow: null,
            assignedRowLoading: false
        };
    },
    watch: {
        value: function() {
            this.loadAssignedRow();
        },
        fid: function() {
            this.weightCandidates = [];
            this.loadAssignedRow();
        }
    },
    mounted: function () {
        this.loadAssignedRow();
    },
    computed: {
        /** Only treat positive UIDs as an assigned weight (not 0 / "0"). */
        hasAssignedWeight: function() {
            var v = this.value;
            if (v === null || v === undefined || v === '') {
                return false;
            }
            var n = Number(v);
            return !isNaN(n) && n > 0;
        },
        var_wgt_id: {
            get: function() {
                if (!this.hasAssignedWeight) {
                    return '';
                }
                return this.value;
            },
            set: function(val) {
                this.$emit('input', val);
            }
        },
        VariablesForWeight: function() {
            if (!this.hasAssignedWeight) {
                return [];
            }
            var uid = Number(this.value);
            var list = this.weightCandidates || [];
            for (var i = 0; i < list.length; i++) {
                if (Number(list[i].uid) === uid) {
                    return [list[i]];
                }
            }
            if (this.assignedRow && Number(this.assignedRow.uid) === uid) {
                return [this.assignedRow];
            }
            return [];
        }
    },
    methods: {
        onDialogOpen: function() {
            this.fetchWeightCandidates();
        },
        fetchWeightCandidates: function() {
            var vm = this;
            if (!vm.sid || !vm.fid) {
                vm.weightCandidates = [];
                return Promise.resolve([]);
            }
            vm.weightCandidatesLoading = true;
            var url = CI.base_url + '/api/variables/' + vm.sid + '/' + encodeURIComponent(vm.fid);
            // Page through every weight variable (do not silently stop at 500 — P1-17).
            var all = [];
            var offset = 0;
            var batch = 500;
            var fetchNext = function() {
                return axios.get(url, { params: { is_weight: 1, limit: batch, offset: offset } })
                    .then(function(res) {
                        var rows = (res.data && res.data.variables) ? res.data.variables : [];
                        all = all.concat(rows);
                        var total = (res.data && res.data.total !== undefined) ? Number(res.data.total) : all.length;
                        offset += rows.length;
                        if (rows.length > 0 && offset < total) {
                            return fetchNext();
                        }
                        vm.weightCandidates = all;
                        return all;
                    });
            };
            return fetchNext()
                .catch(function(err) {
                    console.log('load weight variables', err);
                    vm.weightCandidates = [];
                    var msg = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : (vm.$t('failed') || 'Failed to load weight variables');
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                    return [];
                })
                .then(function() {
                    vm.weightCandidatesLoading = false;
                });
        },
        loadAssignedRow: function() {
            var vm = this;
            if (!vm.hasAssignedWeight || !vm.sid) {
                vm.assignedRow = null;
                return;
            }
            var uid = Number(vm.value);
            var list = vm.weightCandidates || [];
            for (var i = 0; i < list.length; i++) {
                if (Number(list[i].uid) === uid) {
                    vm.assignedRow = list[i];
                    return;
                }
            }
            vm.assignedRowLoading = true;
            axios.get(CI.base_url + '/api/variables/single/' + vm.sid, { params: { uid: uid } })
                .then(function(res) {
                    var data = res.data || {};
                    var row = data.variable || data;
                    if (row && row.uid) {
                        vm.assignedRow = {
                            uid: row.uid,
                            name: row.name,
                            labl: row.labl
                        };
                    } else {
                        vm.assignedRow = null;
                    }
                })
                .catch(function() {
                    vm.assignedRow = null;
                })
                .then(function() {
                    vm.assignedRowLoading = false;
                });
        },
        OnWeightVariableSelection: function(e) {
            var n = (e === null || e === undefined || e === '') ? 0 : Number(e);
            if (n > 0 && !isNaN(n)) {
                this.var_wgt_id = e;
            }
        },
        RemoveWeightVariable: function() {
            this.var_wgt_id = '';
        }
    },
    template: `
            <div class="variable-weights-component">

                <dialog-weight-variable-selection
                    :key="var_wgt_id"
                    :sid="sid"
                    :fid="fid"
                    :candidates="weightCandidates"
                    :loading="weightCandidatesLoading"
                    :selected-uid="value"
                    :exclude-uid="excludeUid"
                    v-model="show_weights_dialog"
                    @open="onDialogOpen"
                    @selected="OnWeightVariableSelection"
                ></dialog-weight-variable-selection>

                <div>
                    <div class="variable-weight-card" v-if="hasAssignedWeight" :key="var_wgt_id || 'none'">
                        <template v-if="VariablesForWeight.length>0">
                            <div class="variable-weight-info" v-for="var_ in VariablesForWeight" :key="var_.uid">
                                <span class="variable-weight-name">{{var_.name}}</span>
                                <span class="variable-weight-label">{{var_.labl}}</span>
                            </div>
                        </template>
                        <div class="variable-weight-info" v-else>
                            <span class="variable-weight-name">{{value}}</span>
                            <span class="variable-weight-label">{{ assignedRowLoading ? ($t('loading') + '...') : $t('na') }}</span>
                        </div>
                        <div class="variable-weight-actions">
                            <v-btn text small color="primary" @click="show_weights_dialog=true">{{$t('change')}}</v-btn>
                            <v-btn text small color="error" @click="RemoveWeightVariable">{{$t('remove')}}</v-btn>
                        </div>
                    </div>
                    <div v-else class="variable-panel-empty">
                        <v-btn class="page-btn" outlined small @click="show_weights_dialog=true">
                            <v-icon small>mdi-scale-balance</v-icon>{{$t('select_weight_variable')}}
                        </v-btn>
                    </div>
                </div>

            </div>  `
});
