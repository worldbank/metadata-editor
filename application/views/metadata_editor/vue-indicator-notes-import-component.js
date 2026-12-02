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
        generated: { type: Object, default: null }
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
            <v-alert v-if="warning" type="warning" dense outlined class="mb-2">{{ warning }}</v-alert>
            <v-alert
                v-else
                :type="errors.length ? 'warning' : 'success'"
                dense outlined class="mb-2"
            >
                <div class="font-weight-medium">{{ title }}</div>
                <div v-if="summary" class="text-body-2">
                    <span v-if="source === 'data_csv' && textColumnsLabel">From text column {{ textColumnsLabel }}: </span>
                    {{ counts.added }} added, {{ counts.updated }} updated, {{ counts.unchanged }} unchanged<span v-if="counts.removed">, {{ counts.removed }} removed</span>.
                    <span v-if="notesCount !== null">The project has {{ notesCount }} note(s).</span>
                </div>
                <div v-else-if="notesCount !== null" class="text-body-2">The project has {{ notesCount }} note(s).</div>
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
            </v-alert>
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
        <v-dialog :value="value" @input="$emit('input', $event)" max-width="720" persistent scrollable>
            <v-card>
                <v-card-title class="text-h6">Import notes</v-card-title>
                <v-card-text>
                    <p class="text-body-2 mb-4">
                        Upload a CSV file with one note per row. New notes are added and existing notes are updated;
                        if any row has an error, nothing is imported.
                        <a :href="templateUrl" class="text-no-wrap">Download template</a>
                    </p>

                    <div class="text-subtitle-2 mb-1">Notes CSV file</div>
                    <v-file-input
                        v-model="file"
                        accept=".csv,text/csv"
                        outlined dense show-size
                        prepend-icon=""
                        prepend-inner-icon="mdi-file-delimited-outline"
                        placeholder="Choose a .csv file"
                        hide-details
                        :disabled="loading"
                    ></v-file-input>

                    <div class="text-subtitle-2 mb-1 mt-4">Options</div>
                    <v-checkbox
                        v-model="replace"
                        dense hide-details class="mt-0"
                        :disabled="loading"
                        label="Replace all notes: delete notes that are not in the file"
                    ></v-checkbox>

                    <v-expansion-panels flat class="mt-4">
                        <v-expansion-panel>
                            <v-expansion-panel-header class="px-0 py-0 text-subtitle-2" style="min-height:36px;">CSV columns</v-expansion-panel-header>
                            <v-expansion-panel-content>
                                <v-simple-table dense>
                                    <tbody>
                                        <tr v-for="c in columnHelp" :key="c.name">
                                            <td class="text-no-wrap" style="width:1%; vertical-align:top;"><code>{{ c.name }}</code></td>
                                            <td class="text-body-2 py-1">{{ c.text }}</td>
                                        </tr>
                                    </tbody>
                                </v-simple-table>
                                <p class="caption grey--text mt-2 mb-0">
                                    A row with no dimension codes, no period and no NOTE_IDNO applies to all data.
                                </p>
                            </v-expansion-panel-content>
                        </v-expansion-panel>
                    </v-expansion-panels>

                    <v-alert v-if="error" type="error" dense outlined class="mt-4 mb-0">
                        <div>{{ error }}</div>
                        <div v-for="(e, i) in errors.slice(0, 50)" :key="'e' + i" class="text-caption">{{ e }}</div>
                        <div v-if="errors.length > 50" class="text-caption">… {{ errors.length - 50 }} more.</div>
                    </v-alert>
                    <v-alert v-if="result" type="success" dense outlined class="mt-4 mb-0">
                        <div class="font-weight-medium">{{ result.dry_run ? 'Preview (nothing saved)' : 'Notes imported' }}</div>
                        <div class="text-body-2">
                            {{ result.summary.added }} added, {{ result.summary.updated }} updated, {{ result.summary.unchanged }} unchanged<span v-if="result.summary.removed">, {{ result.summary.removed }} {{ result.dry_run ? 'to be removed' : 'removed' }}</span>.
                            <span v-if="!result.dry_run">The indicator has {{ result.notes_count }} note(s).</span>
                        </div>
                        <div v-for="(w, i) in (result.warnings || []).slice(0, 50)" :key="'w' + i" class="text-caption">{{ w }}</div>
                    </v-alert>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn text @click="close" :disabled="loading">Close</v-btn>
                    <v-btn outlined color="primary" :loading="loading" :disabled="!file" @click="submit(true)">Preview</v-btn>
                    <v-btn depressed color="primary" class="ml-3" :loading="loading" :disabled="!file" @click="submit(false)">Import</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    `
});
