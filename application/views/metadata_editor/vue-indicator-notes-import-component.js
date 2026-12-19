// Indicator notes: import dialog and result report.
//
// <indicator-notes-report>: summary of the notes read from the data CSV during a data import
// (data_notes in the import result), or of a notes CSV import, plus reference checks.
// <indicator-notes-import>: dialog to upload a notes CSV (POST /api/indicator_notes/import/{sid}).

Vue.component('indicator-notes-report', {
    props: {
        /** { added[], updated[{id,before,after}], unchanged[], removed[], conflicts[], skipped_* } */
        summary: { type: Object, default: null },
        /** { errors[], warnings[], unknown[], unused[], wrong_column[] } */
        checks: { type: Object, default: null },
        notesCount: { type: Number, default: null },
        dryRun: { type: Boolean, default: false },
        /** 'notes_csv' | 'data_csv' */
        source: { type: String, default: 'notes_csv' },
        warning: { type: String, default: '' },
        /** Data import only: { generated: [{id, note, column}], reused, added_columns[], warning? } */
        generated: { type: Object, default: null },
        dismissible: { type: Boolean, default: false }
    },
    computed: {
        counts: function() {
            var s = this.summary || {};
            var len = function(v) { return Array.isArray(v) ? v.length : (typeof v === 'number' ? v : 0); };
            return {
                added: len(s.added),
                updated: len(s.updated),
                unchanged: len(s.unchanged),
                removed: len(s.removed),
                conflicts: len(s.conflicts),
                skippedScope: len(s.skipped_scope),
                skippedOther: s.skipped_other_indicator || 0,
                skippedMulti: s.skipped_multi_id || 0
            };
        },
        updatedIds: function() {
            var u = this.summary && this.summary.updated;
            return Array.isArray(u) ? u.map(function(x) { return x.id; }) : [];
        },
        generatedList: function() {
            return (this.generated && Array.isArray(this.generated.generated)) ? this.generated.generated : [];
        },
        generatedIds: function() {
            return this.generatedList.map(function(g) { return g.id; });
        },
        unknownIds: function() {
            var out = [];
            ((this.checks && this.checks.unknown) || []).forEach(function(u) {
                if (out.indexOf(u.id) === -1) {
                    out.push(u.id);
                }
            });
            return out;
        },
        errors: function() {
            return (this.checks && this.checks.errors) || [];
        },
        warnings: function() {
            return (this.checks && this.checks.warnings) || [];
        },
        title: function() {
            if (this.source === 'data_csv') {
                return 'Data notes';
            }
            return this.dryRun ? 'Notes import preview (nothing saved)' : 'Notes imported';
        },
        textColumnsLabel: function() {
            var tc = this.summary && this.summary.text_columns;
            if (!tc || typeof tc !== 'object') {
                return '';
            }
            return Object.keys(tc).map(function(k) { return tc[k] + ' → ' + k; }).join(', ');
        }
    },
    template: `
        <div class="indicator-notes-report">
            <div v-if="warning" class="schemas-note is-warning mb-2">
                <v-icon small>mdi-alert-outline</v-icon>
                <div class="flex-grow-1">{{ warning }}</div>
                <v-btn v-if="dismissible" icon x-small class="idsd-note-dismiss" @click="$emit('dismiss')" title="Close">
                    <v-icon x-small>mdi-close</v-icon>
                </v-btn>
            </div>
            <div v-else class="schemas-note mb-2" :class="errors.length ? 'is-warning' : 'is-success'">
                <v-icon small>{{ errors.length ? 'mdi-alert-outline' : 'mdi-check-circle-outline' }}</v-icon>
                <div class="flex-grow-1" style="min-width:0;">
                    <div class="schemas-note-title">{{ title }}</div>
                    <div v-if="summary">
                        <span v-if="source === 'data_csv' && textColumnsLabel">From text column {{ textColumnsLabel }}: </span>
                        {{ counts.added }} added, {{ counts.updated }} updated, {{ counts.unchanged }} unchanged<span v-if="counts.removed">, {{ counts.removed }} removed</span>.
                        <span v-if="notesCount !== null">The project has {{ notesCount }} note(s).</span>
                    </div>
                    <div v-else-if="notesCount !== null">The project has {{ notesCount }} note(s).</div>
                    <div v-if="counts.skippedOther" class="text-caption">{{ counts.skippedOther }} row(s) for other indicators skipped.</div>
                    <div v-if="counts.skippedScope" class="text-caption">Not imported (unknown scope): {{ summary.skipped_scope.join(', ') }}.</div>
                    <div v-if="counts.skippedMulti" class="text-caption">{{ counts.skippedMulti }} cell(s) with several note IDs were not used for note text.</div>
                    <div v-if="updatedIds.length" class="text-caption">Updated: {{ updatedIds.join(', ') }}.</div>
                    <div v-if="generated && generated.warning" class="text-caption">{{ generated.warning }}</div>
                    <div v-if="generatedList.length" class="text-caption">
                        Note IDs generated from note text: {{ generatedIds.join(', ') }}<span v-if="generated.added_columns && generated.added_columns.length"> (column {{ generated.added_columns.join(', ') }} added to the data)</span>.
                    </div>
                    <div v-if="generated && generated.reused" class="text-caption">{{ generated.reused }} cell(s) reused the ID of a note with the same text.</div>
                    <div v-if="summary && Array.isArray(summary.removed) && summary.removed.length" class="text-caption">Removed (no longer used by the data): {{ summary.removed.join(', ') }}.</div>
                    <div v-for="c in (summary && summary.conflicts) || []" :key="'c-' + c.id + c.used" class="text-caption">
                        {{ c.id }} has different texts in the file; the last one was used.
                    </div>

                    <template v-if="errors.length || warnings.length">
                        <v-divider class="my-2"></v-divider>
                        <div v-for="(m, i) in errors" :key="'e-' + i" class="text-caption error--text">{{ m }}</div>
                        <div v-for="(m, i) in warnings" :key="'w-' + i" class="text-caption">{{ m }}</div>
                        <div v-if="unknownIds.length" class="text-caption font-weight-medium mt-1">
                            {{ unknownIds.length }} note ID(s) used in the data have no text ({{ unknownIds.join(', ') }}).
                            Add them on the Notes page or import a notes file.
                        </div>
                    </template>
                </div>
                <v-btn v-if="dismissible" icon x-small class="idsd-note-dismiss" @click="$emit('dismiss')" title="Close">
                    <v-icon x-small>mdi-close</v-icon>
                </v-btn>
            </div>
        </div>
    `
});

Vue.component('indicator-notes-import', {
    props: {
        value: { type: Boolean, default: false }
    },
    data: function() {
        return {
            file: null,
            replace: false,
            loading: false,
            error: '',
            errors: [],
            result: null
        };
    },
    computed: {
        sid: function() {
            return this.$store.state.project_id;
        },
        /** The notes export: the header row (with this indicator's dimension columns) plus any existing notes. */
        templateUrl: function() {
            return CI.base_url + '/api/indicator_notes/export/' + this.sid;
        },
        columnHelp: function() {
            return [
                { name: 'NOTE', text: 'Required. The note text.' },
                { name: 'NOTE_TYPE', text: 'Category code, e.g. ANOMALY or BREAK_IN_SERIES. Empty = General.' },
                { name: 'REF_AREA, …', text: 'One column per dimension, named as in the data structure. Codes separated by ; (empty = all values).' },
                { name: 'TIME_FROM, TIME_TO', text: 'Periods such as 2015 or 2015-Q1. Either can be empty.' },
                { name: 'NOTE_IDNO', text: 'Note ID used in the footnote column of the data (cell notes). Leave the dimension and period columns empty.' },
                { name: 'ID', text: 'Only to update an existing note (from a downloaded file). Empty for new notes.' }
            ];
        }
    },
    watch: {
        value: function(open) {
            if (open) {
                this.file = null;
                this.replace = false;
                this.error = '';
                this.errors = [];
                this.result = null;
            }
        }
    },
    methods: {
        close: function() {
            this.$emit('input', false);
        },
        submit: function(dryRun) {
            var vm = this;
            if (!vm.file) {
                vm.error = 'Choose a notes CSV file.';
                return;
            }
            var form = new FormData();
            form.append('file', vm.file);
            form.append('dry_run', dryRun ? '1' : '0');
            form.append('replace', vm.replace ? '1' : '0');
            vm.loading = true;
            vm.error = '';
            vm.errors = [];
            axios.post(CI.base_url + '/api/indicator_notes/import/' + vm.sid, form)
                .then(function(res) {
                    var d = res.data || {};
                    if (d.status !== 'success') {
                        throw { response: { data: d } };
                    }
                    vm.result = d;
                    if (!dryRun) {
                        vm.$emit('imported', d);
                        if (typeof EventBus !== 'undefined') {
                            EventBus.$emit('onSuccess', 'Notes imported');
                        }
                    }
                })
                .catch(function(err) {
                    var d = err && err.response && err.response.data ? err.response.data : {};
                    vm.error = d.message || (err && err.message) || 'Notes import failed';
                    vm.errors = Array.isArray(d.errors) ? d.errors : [];
                    vm.result = null;
                })
                .then(function() {
                    vm.loading = false;
                });
        }
    },
    template: `
        <v-dialog :value="value" @input="$emit('input', $event)" max-width="720" persistent scrollable content-class="page-dialog">
            <v-card class="page-card">
                <div class="page-dialog-head flex-shrink-0">
                    <h3 class="page-dialog-title">Import notes</h3>
                    <v-btn icon small class="page-dialog-close" :disabled="loading" @click="close">
                        <v-icon small>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="page-dialog-body">
                    <p class="page-dialog-help">
                        Upload a CSV file with one note per row. New notes are added and existing notes are updated;
                        if any row has an error, nothing is imported.
                        <a :href="templateUrl" class="page-table-link text-no-wrap">Download template</a>
                    </p>

                    <label class="page-dialog-label">Notes CSV file</label>
                    <v-file-input
                        v-model="file"
                        accept=".csv,text/csv"
                        outlined dense show-size
                        prepend-icon=""
                        prepend-inner-icon="mdi-file-delimited-outline"
                        placeholder="Choose a .csv file"
                        hide-details
                        class="page-field"
                        :disabled="loading"
                    ></v-file-input>

                    <div class="page-dialog-section page-dialog-checks">
                        <label class="page-dialog-label">Options</label>
                        <v-checkbox
                            v-model="replace"
                            dense hide-details class="mt-0"
                            :disabled="loading"
                            label="Replace all notes: delete notes that are not in the file"
                        ></v-checkbox>
                    </div>

                    <details class="idsd-csv-help">
                        <summary>CSV columns</summary>
                        <div class="idsd-csv-help-body">
                            <table class="page-dialog-table">
                                <tbody>
                                    <tr v-for="c in columnHelp" :key="c.name">
                                        <td class="text-no-wrap" style="width:1%; vertical-align:top;"><code class="schemas-code">{{ c.name }}</code></td>
                                        <td>{{ c.text }}</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="page-dialog-help mt-2 mb-0">
                                A row with no dimension codes, no period and no NOTE_IDNO applies to all data.
                            </p>
                        </div>
                    </details>

                    <div v-if="error" class="page-dialog-note is-error">
                        <div class="font-weight-medium">{{ error }}</div>
                        <div v-for="(e, i) in errors.slice(0, 50)" :key="'e' + i" class="text-caption">{{ e }}</div>
                        <div v-if="errors.length > 50" class="text-caption">… {{ errors.length - 50 }} more.</div>
                    </div>
                    <div v-if="result" class="page-dialog-note is-success">
                        <div class="font-weight-medium">{{ result.dry_run ? 'Preview (nothing saved)' : 'Notes imported' }}</div>
                        <div>
                            {{ result.summary.added }} added, {{ result.summary.updated }} updated, {{ result.summary.unchanged }} unchanged<span v-if="result.summary.removed">, {{ result.summary.removed }} {{ result.dry_run ? 'to be removed' : 'removed' }}</span>.
                            <span v-if="!result.dry_run">The indicator has {{ result.notes_count }} note(s).</span>
                        </div>
                        <div v-for="(w, i) in (result.warnings || []).slice(0, 50)" :key="'w' + i" class="text-caption">{{ w }}</div>
                    </div>
                </div>
                <div class="page-dialog-actions flex-shrink-0">
                    <v-btn class="page-btn" outlined small @click="close" :disabled="loading">Close</v-btn>
                    <v-btn class="page-btn" outlined small :loading="loading" :disabled="!file" @click="submit(true)">Preview</v-btn>
                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :loading="loading" :disabled="!file" @click="submit(false)">Import</v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
