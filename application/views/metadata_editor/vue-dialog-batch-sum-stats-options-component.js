/**
 * Batch set summary stats options by interval type (discrete or continuous).
 * Applies to all variables in the current file that match the selected type.
 */
Vue.component('dialog-batch-sum-stats-options', {
    props: {
        value: { type: Boolean, default: false },
        file_id: { type: [String, Number], default: null },
        project_id: { type: [String, Number], default: null },
        variables: { type: Array, default: function () { return []; } }
    },
    data() {
        return {
            interval_type: 'discrete',
            sum_stats_options: {
                wgt: false,
                freq: true,
                missing: true,
                vald: true,
                invd: true,
                min: true,
                max: true,
                mean: false,
                mean_wgt: false,
                stdev: false,
                stdev_wgt: false
            },
            applying: false,
            message_success: '',
            message_error: ''
        };
    },
    computed: {
        dialogVisible: {
            get() { return this.value; },
            set(val) { this.$emit('input', val); }
        },
        discreteCount() {
            return this.variables.filter(v => this._varIntervalType(v) === 'discrete').length;
        },
        continCount() {
            return this.variables.filter(v => this._varIntervalType(v) === 'contin').length;
        },
        matchCount() {
            return this.interval_type === 'discrete' ? this.discreteCount : this.continCount;
        },
        canApply() {
            return this.matchCount > 0 && !this.applying;
        },
        optionKeys() {
            return ['wgt', 'freq', 'missing', 'vald', 'invd', 'min', 'max', 'mean', 'mean_wgt', 'stdev', 'stdev_wgt'];
        },
        optionLabels() {
            return {
                wgt: this.$t('weighted_statistics'),
                freq: this.$t('frequencies'),
                missing: this.$t('list_missings'),
                vald: this.$t('valid'),
                invd: this.$t('invalid'),
                min: this.$t('min'),
                max: this.$t('max'),
                mean: this.$t('mean'),
                mean_wgt: this.$t('weighted_mean'),
                stdev: this.$t('stddev'),
                stdev_wgt: this.$t('weighted_stddev')
            };
        }
    },
    watch: {
        value(val) {
            if (val) {
                this.message_success = '';
                this.message_error = '';
                this.applyDefaultsForIntervalType();
            }
        },
        interval_type() {
            this.applyDefaultsForIntervalType();
        }
    },
    methods: {
        _defaultOptionsForIntervalType(intervalType) {
            const keys = ['wgt', 'freq', 'missing', 'vald', 'invd', 'min', 'max', 'mean', 'mean_wgt', 'stdev', 'stdev_wgt'];
            if (intervalType === 'discrete') {
                const opts = {};
                keys.forEach(k => { opts[k] = ['freq', 'missing', 'vald', 'invd', 'min', 'max'].indexOf(k) >= 0; });
                return opts;
            }
            // contin: only min, max selected
            const opts = {};
            keys.forEach(k => { opts[k] = k === 'min' || k === 'max'; });
            return opts;
        },
        applyDefaultsForIntervalType() {
            const defaults = this._defaultOptionsForIntervalType(this.interval_type);
            Object.keys(defaults).forEach(k => {
                this.$set(this.sum_stats_options, k, defaults[k]);
            });
        },
        _varIntervalType(v) {
            return (v && (v.var_intrvl || v.interval_type)) || null;
        },
        apply() {
            if (!this.canApply) return;
            const vm = this;
            vm.applying = true;
            vm.message_success = '';
            vm.message_error = '';

            const url = (typeof CI !== 'undefined' ? CI.base_url : '') + '/api/variables/batch_sum_stats_options/' + vm.project_id + '/' + vm.file_id;
            axios.post(url, {
                interval_type: vm.interval_type,
                sum_stats_options: vm.sum_stats_options
            })
                .then(function (response) {
                    const data = response.data || {};
                    const n = data.updated != null ? data.updated : 0;
                    vm.message_success = vm.$t('batch_sum_stats_applied', { count: n });
                    EventBus.$emit('onSuccess', vm.message_success);
                    vm.$emit('applied');
                })
                .catch(function (error) {
                    const msg = (error.response && error.response.data && error.response.data.message) ? error.response.data.message : (error.message || vm.$t('failed'));
                    vm.message_error = msg;
                    EventBus.$emit('onFail', msg);
                })
                .then(function () {
                    vm.applying = false;
                });
        },
        closeDialog() {
            this.$emit('input', false);
        }
    },
    template: `
        <v-dialog v-model="dialogVisible" max-width="480" persistent content-class="page-dialog batch-sum-stats-options-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head">
                    <div class="page-dialog-title">{{ $t('batch_sum_stats_options') }}</div>
                    <v-btn icon small @click="closeDialog" :disabled="applying" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                </div>
                <div class="page-dialog-body">
                    <p class="page-dialog-help">{{ $t('batch_sum_stats_options_help') }}</p>

                    <div class="page-dialog-section">
                        <label class="page-dialog-label">{{ $t('apply_to_interval_type') }}</label>
                        <v-radio-group v-model="interval_type" hide-details dense>
                            <v-radio :label="$t('discrete') + ' (' + discreteCount + ')'" value="discrete"></v-radio>
                            <v-radio :label="$t('contin') + ' (' + continCount + ')'" value="contin"></v-radio>
                        </v-radio-group>
                    </div>

                    <div class="page-dialog-section page-dialog-checks">
                        <label class="page-dialog-label">{{ $t('summary_stats') }}</label>
                        <v-checkbox v-for="key in optionKeys" :key="key" v-model="sum_stats_options[key]" :label="optionLabels[key]" hide-details dense></v-checkbox>
                    </div>

                    <div v-if="matchCount === 0" class="page-dialog-note is-warning">{{ $t('batch_sum_stats_no_match') }}</div>
                    <div v-else class="page-dialog-note is-info">{{ $t('batch_sum_stats_will_apply', { count: matchCount }) }}</div>

                    <div v-if="message_success" class="page-dialog-note is-success">{{ message_success }}</div>
                    <div v-if="message_error" class="page-dialog-note is-error">{{ message_error }}</div>
                </div>
                <div class="page-dialog-actions">
                    <v-btn class="page-btn" outlined small @click="closeDialog" :disabled="applying">{{ $t('close') }}</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!canApply" :loading="applying" @click="apply">
                        {{ $t('apply') }}
                    </v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
