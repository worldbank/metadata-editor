Vue.component('dialog-weight-variable-selection', {
    props: {
        value: {},
        sid: { type: [Number, String], default: null },
        fid: { type: String, default: '' },
        candidates: { type: Array, default: function() { return []; } },
        loading: { type: Boolean, default: false },
        selectedUid: { type: [Number, String], default: null },
        excludeUid: { type: [Number, String], default: null }
    },
    data: function() {
        return {
            selection: ''
        };
    },
    watch: {
        dialog: function(open) {
            if (open) {
                this.selection = this.initialSelection();
                this.$emit('open');
            } else {
                this.selection = '';
            }
        },
        candidates: function() {
            if (this.dialog && (this.selection === '' || this.selection === null)) {
                this.selection = this.initialSelection();
            }
        }
    },
    methods: {
        initialSelection: function() {
            var uid = Number(this.selectedUid);
            if (!(uid > 0)) {
                return '';
            }
            var list = this.Variables;
            for (var i = 0; i < list.length; i++) {
                if (Number(list[i].uid) === uid) {
                    return list[i].uid;
                }
            }
            return '';
        },
        selectRow: function(uid) {
            this.selection = uid;
        },
        cancelDialog: function() {
            this.dialog = false;
        },
        applySelection: function() {
            if (!this.canApply) {
                return;
            }
            this.$emit('selected', this.selection);
            this.dialog = false;
        },
        onEscape: function() {
            this.cancelDialog();
        }
    },
    computed: {
        dialog: {
            get: function() {
                return this.value;
            },
            set: function(val) {
                this.$emit('input', val);
            }
        },
        Variables: function() {
            var source = this.candidates;
            var variables = [];
            var exclude = Number(this.excludeUid);
            if (!Array.isArray(source)) {
                return variables;
            }
            for (var i = 0; i < source.length; i++) {
                var row = source[i];
                if (!(Number(row.is_weight) === 1 || Number(row.var_wgt) === 1)) {
                    continue;
                }
                if (exclude > 0 && Number(row.uid) === exclude) {
                    continue;
                }
                variables.push(row);
            }
            return variables;
        },
        canApply: function() {
            return Number(this.selection) > 0;
        },
        emptyHelp: function() {
            if (this.$te && this.$te('no_weight_variable_found_help')) {
                return this.$t('no_weight_variable_found_help');
            }
            return 'No weight variables in this data file. Open a variable and turn on Is weight variable, then choose it here.';
        }
    },
    template: `
        <div class="vue-dialog-component">

            <v-dialog v-model="dialog" max-width="580" persistent scrollable content-class="page-dialog">
                <v-card class="page-card" @keydown.esc.prevent="onEscape">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{$t("select_weight_variable")}}</h2>
                        <v-btn icon small class="page-dialog-close" @click="cancelDialog" :aria-label="$t('close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div v-if="loading" class="page-empty-state">
                            <v-progress-circular indeterminate color="primary" size="32"></v-progress-circular>
                            <div>{{$t('loading')}}...</div>
                        </div>
                        <div v-else-if="Variables.length > 0" class="dfi-report-item" style="max-height:360px; overflow-y:auto;">
                            <table class="page-dialog-table" style="table-layout:fixed; width:100%;">
                                <thead>
                                    <tr>
                                        <th style="width:40px;"></th>
                                        <th style="width:140px;">{{$t('name')}}</th>
                                        <th>{{$t('label')}}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="item in Variables"
                                        :key="item.uid"
                                        style="cursor:pointer;"
                                        @click="selectRow(item.uid)"
                                    >
                                        <td>
                                            <input
                                                type="radio"
                                                name="weight-variable-selected"
                                                :value="item.uid"
                                                v-model="selection"
                                                :id="'wgt-'+item.uid"
                                                @click.stop
                                            />
                                        </td>
                                        <td class="text-truncate">
                                            <label :for="'wgt-'+item.uid" class="mb-0 text-truncate d-block font-weight-medium" style="cursor:pointer;">{{ item.name }}</label>
                                        </td>
                                        <td class="text-truncate">{{ item.labl }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="page-empty-state">{{ emptyHelp }}</div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="cancelDialog">{{$t("cancel")}}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!canApply || loading" @click="applySelection">{{$t("apply")}}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
            <!-- end dialog -->

        </div>
    `
});
