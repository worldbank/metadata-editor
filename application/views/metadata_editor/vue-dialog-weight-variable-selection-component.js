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

            <v-dialog v-model="dialog" max-width="520" persistent>
                <v-card style="height:420px; display:flex; flex-direction:column;" @keydown.esc.prevent="onEscape">
                    <v-card-title class="text-h6 grey lighten-2 py-2 flex-shrink-0">
                        {{$t("select_weight_variable")}}
                    </v-card-title>

                    <v-card-text class="pt-3 pb-0 flex-shrink-0">
                    <div v-if="loading" class="border d-flex align-center justify-center" style="height:280px;">
                        <v-progress-circular indeterminate color="primary" size="32"></v-progress-circular>
                        <span class="ml-2">{{$t('loading')}}...</span>
                    </div>
                    <div v-else-if="Variables.length > 0" class="border" style="height:280px; overflow-y:auto;">
                        <table class="table table-sm table-hover mb-0" style="table-layout:fixed; width:100%;">
                            <thead>
                                <tr>
                                    <th style="width:40px; position:sticky; top:0; background:#f8f9fa; z-index:1;"></th>
                                    <th style="width:140px; position:sticky; top:0; background:#f8f9fa; z-index:1;">{{$t('name')}}</th>
                                    <th style="position:sticky; top:0; background:#f8f9fa; z-index:1;">{{$t('label')}}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="item in Variables"
                                    :key="item.uid"
                                    style="cursor:pointer;"
                                    :class="{'table-active': Number(selection) === Number(item.uid)}"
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
                                        <label :for="'wgt-'+item.uid" class="mb-0 text-truncate d-block" style="cursor:pointer;">{{ item.name }}</label>
                                    </td>
                                    <td class="text-truncate">{{ item.labl }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="border d-flex align-center justify-center p-3 text-center" style="height:280px;">
                        <p class="mb-0">{{ emptyHelp }}</p>
                    </div>
                    </v-card-text>

                    <v-card-actions class="flex-shrink-0 mt-auto">
                    <v-spacer></v-spacer>
                    <v-btn text @click="cancelDialog">
                        {{$t("cancel")}}
                    </v-btn>
                    <v-btn color="primary" text :disabled="!canApply || loading" @click="applySelection">
                        {{$t("apply")}}
                    </v-btn>
                    </v-card-actions>
                </v-card>
                </v-dialog>

        </div>
    `
});
