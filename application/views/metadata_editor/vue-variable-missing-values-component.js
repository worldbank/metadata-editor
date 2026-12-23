/**
 * Missing values for one variable: declared codes and missing ranges
 * (docs/variable-subsystem/missing-values-model.md).
 *
 * Separate from the categories grid on purpose: the grid holds value labels, this
 * section holds what is missing. Labels for missing codes, if wanted, are added in
 * the categories grid.
 *
 * Edits var_invalrng {values, ranges} on the variable and saves through the explicit
 * documentation-changed event, like the other variable fields. Blank rows are not
 * saved (the server ignores empty codes and ranges with both bounds empty).
 */
Vue.component('variable-missing-values', {
    props: ['value'],
    computed: {
        variable: function() {
            return this.value;
        },
        invalrng: function() {
            return this.variable && this.variable.var_invalrng ? this.variable.var_invalrng : null;
        },
        codes: function() {
            return this.invalrng && Array.isArray(this.invalrng.values) ? this.invalrng.values : [];
        },
        // Empty declared list still shows one blank row so a code can be typed in place.
        codeRows: function() {
            return this.codes.length ? this.codes : [''];
        },
        isPlaceholderCodeRow: function() {
            return this.codes.length === 0;
        },
        ranges: function() {
            return this.invalrng && Array.isArray(this.invalrng.ranges) ? this.invalrng.ranges : [];
        },
        isStringVariable: function() {
            return !!(this.variable && this.variable.var_format && this.variable.var_format.type === 'character');
        },
        // Header summary: "2 codes · 1 range", or "None"
        missingSummary: function() {
            var filled = this.codes.filter(function(c) { return String(c === null || c === undefined ? '' : c).trim() !== ''; }).length;
            var parts = [];
            if (filled > 0) {
                parts.push(this.$t(filled === 1 ? 'var_missing_code_one' : 'var_missing_codes_n', {count: filled}));
            }
            if (this.ranges.length > 0) {
                parts.push(this.$t(this.ranges.length === 1 ? 'var_missing_range_one' : 'var_missing_ranges_n', {count: this.ranges.length}));
            }
            return parts.length ? parts.join(' · ') : this.$t('var_none');
        },
        declaredCount: function() {
            var filled = this.codes.filter(function(c) { return String(c === null || c === undefined ? '' : c).trim() !== ''; });
            return filled.length + this.ranges.length;
        }
    },
    methods: {
        ensureInvalrng: function() {
            if (!this.variable.var_invalrng) {
                Vue.set(this.variable, 'var_invalrng', {values: []});
            }
            if (!Array.isArray(this.variable.var_invalrng.values)) {
                Vue.set(this.variable.var_invalrng, 'values', []);
            }
        },
        changed: function() {
            this.variable.update_required = true;
            this.$emit('documentation-changed');
        },
        addCodeRow: function() {
            this.ensureInvalrng();
            this.variable.var_invalrng.values.push('');
        },
        onCodeInput: function(idx, event) {
            var code = String(event && event.target ? event.target.value : '').trim();
            this.ensureInvalrng();
            if (idx >= this.variable.var_invalrng.values.length) {
                this.variable.var_invalrng.values.push(code);
            } else {
                Vue.set(this.variable.var_invalrng.values, idx, code);
            }
            this.changed();
        },
        removeCode: function(idx) {
            if (!this.invalrng || !Array.isArray(this.variable.var_invalrng.values)) {
                return;
            }
            var was = String(this.variable.var_invalrng.values[idx] || '').trim();
            this.variable.var_invalrng.values.splice(idx, 1);
            if (was !== '') {
                this.changed();
            }
        },
        /**
         * Ranges are {min, max}; an empty bound is open (SPSS LO / HI).
         */
        addRangeRow: function() {
            this.ensureInvalrng();
            if (!Array.isArray(this.variable.var_invalrng.ranges)) {
                Vue.set(this.variable.var_invalrng, 'ranges', []);
            }
            this.variable.var_invalrng.ranges.push({min: null, max: null});
        },
        removeRange: function(idx) {
            var r = this.variable.var_invalrng.ranges[idx] || {};
            this.variable.var_invalrng.ranges.splice(idx, 1);
            if (r.min !== null || r.max !== null) {
                this.changed();
            }
        },
        onRangeInput: function(idx, bound, event) {
            var raw = event && event.target ? event.target.value : '';
            var num = raw === '' || raw === null ? null : Number(raw);
            Vue.set(this.variable.var_invalrng.ranges[idx], bound, (num === null || isNaN(num)) ? null : num);
            this.changed();
        }
    },
    template: `
        <var-panel-section v-if="variable" id="missing_values" class="variable-missing-values"
            :title="$t('missing_values')" :summary="missingSummary" :default-open="false">
            <div>
                <table class="table table-sm mb-0 missing-values-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{$t('missing_codes')}}</th>
                            <th style="width:32px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(code, idx) in codeRows" :key="'mc-' + idx">
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    :value="code" :placeholder="$t('missing_code_placeholder')" :aria-label="$t('missing_codes')"
                                    @change="onCodeInput(idx, $event)" />
                            </td>
                            <td class="align-middle">
                                <v-icon v-if="!isPlaceholderCodeRow" class="v-delete-icon" :title="$t('remove')" @click="removeCode(idx)">mdi-trash-can-outline</v-icon>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="d-flex justify-content-center">
                    <v-btn @click="addCodeRow" class="m-1" text small><v-icon>mdi-plus</v-icon>{{$t('add_row')}}</v-btn>
                </div>

                <table class="table table-sm mb-0 missing-values-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{$t('missing_ranges')}}: {{$t('min')}}</th>
                            <th>{{$t('max')}}</th>
                            <th style="width:32px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(range, idx) in ranges" :key="'mr-' + idx">
                            <td>
                                <input type="number" step="any" class="form-control form-control-sm"
                                    :value="range.min" :placeholder="$t('range_low')" :aria-label="$t('min')"
                                    :disabled="isStringVariable" @change="onRangeInput(idx, 'min', $event)" />
                            </td>
                            <td>
                                <input type="number" step="any" class="form-control form-control-sm"
                                    :value="range.max" :placeholder="$t('range_high')" :aria-label="$t('max')"
                                    :disabled="isStringVariable" @change="onRangeInput(idx, 'max', $event)" />
                            </td>
                            <td class="align-middle">
                                <v-icon class="v-delete-icon" :title="$t('remove')" @click="removeRange(idx)">mdi-trash-can-outline</v-icon>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="d-flex justify-content-center">
                    <v-btn @click="addRangeRow" class="m-1" text small :disabled="isStringVariable"><v-icon>mdi-plus</v-icon>{{$t('add_missing_range')}}</v-btn>
                </div>

                <div class="var-prop-muted var-missing-help">
                    {{ isStringVariable ? $t('missing_ranges_numeric_only') : $t('missing_values_help') }}
                </div>
            </div>
        </var-panel-section>
    `
});
