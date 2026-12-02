// Indicator data notes page (/indicator-notes): list, add/edit/delete, import and download.
//
// A note applies to:
//  - all data (dataset note),
//  - selected data: codes per dimension and/or a time range (series, time, dimension, combination and
//    single-cell notes), matched against the rows of each chart and table view,
//  - cells with its note ID in a footnote column of the data (notes that come with the data).
// API: /api/indicator_notes (see application/controllers/api/Indicator_notes.php).

Vue.component('indicator-notes', {
    data: function() {
        return {
            loading: false,
            error: '',
            notes: [],
            /** Cells per note ID counted at the last data import: { columns: { col: { id: cells } }, incomplete }, or null. */
            usage: null,
            options: { dimensions: [], types: [], footnote_columns: [], time_column: null, time_range: null, type_codelist: false, table_ready: true },
            filterType: '',
            filterLevel: '',
            search: '',
            dialog: false,
            saving: false,
            formError: '',
            formWarnings: [],
            form: null,
            preview: null,
            previewLoading: false,
            showImport: false,
            /** Rows ticked in the grid (for batch delete). */
            selected: [],
            deletingSelected: false,
            /** Notes waiting for delete confirmation (one row, or the ticked rows), or null. */
            deleteTargets: null
        };
    },
    computed: {
        sid: function() {
            return this.$store.state.project_id;
        },
        canEdit: function() {
            if (typeof this.$store === 'undefined' || !this.$store.getters.getUserHasEditAccess) {
                return false;
            }
            return this.$store.getters.getUserHasEditAccess && !this.$store.state.project_is_locked;
        },
        typeFilterItems: function() {
            var items = [{ text: 'All categories', value: '' }];
            this.options.types.forEach(function(t) {
                items.push({ text: t.label + (t.label !== t.code ? ' (' + t.code + ')' : ''), value: t.code });
            });
            return items;
        },
        typeItems: function() {
            return this.options.types.map(function(t) {
                return { text: t.label + (t.label !== t.code ? ' (' + t.code + ')' : ''), value: t.code };
            });
        },
        /** "Data covers 2000 – 2023 (annual)" under the period fields, or '' when the range is not known. */
        timeRangeText: function() {
            var r = this.options.time_range;
            if (!r || !r.from) {
                return '';
            }
            var span = r.from === r.to ? r.from : r.from + ' – ' + r.to;
            var freq = (r.frequencies || []).length ? ' (' + r.frequencies.join(', ') + ')' : '';
            return 'Data covers ' + span + freq;
        },
        /** Attachment levels (worked out by noteLevel()), used by the column, filter and legend. */
        attachmentLevels: function() {
            return [
                { value: 'indicator', text: 'Indicator', description: 'all data', color: 'blue lighten-4' },
                { value: 'series', text: 'Series', description: 'complete series (a code for every dimension)', color: 'purple lighten-4' },
                { value: 'subset', text: 'Subset', description: 'part of the data (some dimensions and/or a period)', color: 'green lighten-4' },
                { value: 'cell', text: 'Cell', description: 'individual values, linked by a note ID in the data', color: 'amber lighten-4' }
            ];
        },
        levelFilterItems: function() {
            var vm = this;
            return [{ text: 'All levels', value: '' }].concat(vm.attachmentLevels.map(function(l) {
                var count = vm.notes.filter(function(n) { return vm.noteLevel(n) === l.value; }).length;
                return { text: l.text + ' (' + count + ')', value: l.value };
            }));
        },
        /** Dimensions by upper-cased name: { name, label, order, codes: code => label }. */
        dimensionInfo: function() {
            var out = {};
            this.options.dimensions.forEach(function(d, i) {
                var codes = {};
                (d.codes || []).forEach(function(c) {
                    codes[c.code] = c.label;
                });
                out[d.name.toUpperCase()] = { name: d.name, label: d.label || d.name, order: i, codes: codes };
            });
            return out;
        },
        /** IDs of ticked notes that the current filters show (hidden rows are never deleted). */
        selectedVisibleIds: function() {
            var visible = {};
            this.rows.forEach(function(r) {
                visible[r.id] = true;
            });
            return this.selected.filter(function(r) {
                return visible[r.id];
            }).map(function(r) {
                return r.id;
            });
        },
        /** Notes as grid rows, with the attachment level and an "Applies to" summary (applies_parts, applies_sort). */
        rows: function() {
            var vm = this;
            var levelLabels = {};
            var levelColors = {};
            vm.attachmentLevels.forEach(function(l) {
                levelLabels[l.value] = l.text;
                levelColors[l.value] = l.color;
            });
            return vm.filteredNotes.map(function(n) {
                var row = Object.assign({}, n);
                var level = vm.noteLevel(n);
                row.level_label = levelLabels[level] || level;
                row.level_color = levelColors[level] || '';
                row.applies_parts = vm.appliesParts(n);
                row.applies_sort = row.applies_parts.map(function(p) { return p.text; }).join(' ');
                return row;
            });
        },
        filteredNotes: function() {
            var vm = this;
            var q = vm.search.trim().toLowerCase();
            return vm.notes.filter(function(n) {
                if (vm.filterLevel && vm.noteLevel(n) !== vm.filterLevel) {
                    return false;
                }
                if (vm.filterType && (n.type || 'GENERAL') !== vm.filterType) {
                    return false;
                }
                if (q && (n.note + ' ' + n.scope + ' ' + (n.note_idno || '')).toLowerCase().indexOf(q) === -1) {
                    return false;
                }
                return true;
            });
        },
        headers: function() {
            var h = [
                { text: 'Level', value: 'level_label', width: '110px' },
                { text: 'Note', value: 'note' },
                { text: 'Category', value: 'type_label', width: '150px' }
            ];
            h.push({ text: 'Applies to', value: 'applies_sort', width: '28%' });
            if (this.canEdit) {
                h.push({ text: '', value: 'actions', sortable: false, align: 'end', width: '96px' });
            }
            return h;
        },
        exportUrl: function() {
            return CI.base_url + '/api/indicator_notes/export/' + this.sid;
        }
    },
    watch: {
        // A row count is only valid for the selection it was made for.
        form: {
            deep: true,
            handler: function() {
                this.preview = null;
            }
        }
    },
    created: function() {
        this.loadOptions();
        this.loadNotes();
        if (!document.getElementById('indicator-notes-style')) {
            var style = document.createElement('style');
            style.id = 'indicator-notes-style';
            style.textContent = '.indicator-notes-clickable tbody tr { cursor: pointer; }';
            document.head.appendChild(style);
        }
    },
    methods: {
        /** Clicking a row opens the note for editing. */
        onRowClick: function(item) {
            // The row checkbox stops its own click, so ticking a note does not open the editor.
            if (this.canEdit) {
                this.openEdit(item);
            }
        },
        loadNotes: function() {
            var vm = this;
            vm.loading = true;
            vm.error = '';
            axios.get(CI.base_url + '/api/indicator_notes/' + vm.sid)
                .then(function(res) {
                    var d = res.data || {};
                    vm.notes = d.notes || [];
                    vm.usage = d.usage || null;
                })
                .catch(function(err) {
                    vm.error = vm.errorMessage(err, 'Notes could not be loaded');
                    vm.notes = [];
                })
                .then(function() {
                    vm.loading = false;
                });
        },
        loadOptions: function() {
            var vm = this;
            axios.get(CI.base_url + '/api/indicator_notes/options/' + vm.sid)
                .then(function(res) {
                    vm.options = Object.assign({}, vm.options, res.data || {});
                })
                .catch(function() {});
        },
        errorMessage: function(err, fallback) {
            var d = err && err.response && err.response.data ? err.response.data : {};
            return d.message || (err && err.message) || fallback;
        },
        dimensionCodes: function(dim) {
            return (dim.codes || []).map(function(c) {
                return { text: c.label && c.label !== c.code ? c.label + ' (' + c.code + ')' : c.code, value: c.code };
            });
        },
        emptyForm: function() {
            var dims = {};
            this.options.dimensions.forEach(function(d) {
                dims[d.name] = [];
            });
            return { id: null, attach: 'scoped', type: null, note: '', note_idno: '', dims: dims, time_from: '', time_to: '' };
        },
        openAdd: function() {
            this.form = this.emptyForm();
            this.formError = '';
            this.formWarnings = [];
            this.preview = null;
            this.dialog = true;
        },
        openEdit: function(n) {
            var form = this.emptyForm();
            form.id = n.id;
            form.type = n.type || null;
            form.note = n.note;
            form.note_idno = n.note_idno || '';
            form.time_from = n.time_from || '';
            form.time_to = n.time_to || '';
            if (n.kind === 'data') {
                form.attach = 'data';
            } else if (n.kind === 'dataset') {
                form.attach = 'dataset';
            } else {
                form.attach = 'scoped';
                var dims = n.dims || {};
                Object.keys(dims).forEach(function(col) {
                    var key = Object.keys(form.dims).find(function(k) { return k.toUpperCase() === col.toUpperCase(); }) || col;
                    form.dims[key] = (dims[col] || []).slice();
                });
            }
            this.form = form;
            this.formError = '';
            this.formWarnings = [];
            this.preview = null;
            this.dialog = true;
        },
        typeCode: function(value) {
            if (value && typeof value === 'object') {
                return value.value || '';
            }
            return value ? String(value) : '';
        },
        payload: function() {
            var f = this.form;
            var body = { note: f.note, type: this.typeCode(f.type) };
            if (f.attach === 'data') {
                body.dims = null;
                body.note_idno = f.note_idno;
            } else if (f.attach === 'dataset') {
                body.dims = {};
            } else {
                var dims = {};
                Object.keys(f.dims).forEach(function(col) {
                    var codes = (f.dims[col] || []).map(function(c) {
                        return typeof c === 'object' && c !== null ? c.value : String(c).trim();
                    }).filter(function(c) { return c !== ''; });
                    if (codes.length) {
                        dims[col] = codes;
                    }
                });
                body.dims = dims;
                body.time_from = f.time_from;
                body.time_to = f.time_to;
            }
            return body;
        },
        save: function() {
            var vm = this;
            vm.saving = true;
            vm.formError = '';
            vm.formWarnings = [];
            var url = CI.base_url + '/api/indicator_notes/' + (vm.form.id ? 'update/' + vm.sid + '/' + vm.form.id : vm.sid);
            axios.post(url, vm.payload())
                .then(function(res) {
                    var d = res.data || {};
                    vm.dialog = false;
                    vm.loadNotes();
                    vm.loadOptions();
                    var msg = 'Note saved';
                    if (d.warnings && d.warnings.length) {
                        msg += '. ' + d.warnings.join(' ');
                    }
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', msg);
                    }
                })
                .catch(function(err) {
                    var d = err && err.response && err.response.data ? err.response.data : {};
                    vm.formError = vm.errorMessage(err, 'The note could not be saved');
                    vm.formWarnings = d.warnings || [];
                })
                .then(function() {
                    vm.saving = false;
                });
        },
        runPreview: function() {
            var vm = this;
            vm.previewLoading = true;
            vm.preview = null;
            axios.post(CI.base_url + '/api/indicator_notes/preview/' + vm.sid, vm.payload())
                .then(function(res) {
                    vm.preview = res.data || {};
                })
                .catch(function(err) {
                    vm.preview = { errors: [vm.errorMessage(err, 'Could not count rows')] };
                })
                .then(function() {
                    vm.previewLoading = false;
                });
        },
        /** Ask to delete the ticked notes that the current filters show. */
        removeSelected: function() {
            var visible = {};
            this.selectedVisibleIds.forEach(function(id) {
                visible[id] = true;
            });
            var notes = this.rows.filter(function(r) {
                return visible[r.id];
            });
            if (notes.length) {
                this.deleteTargets = notes;
            }
        },
        /** Ask to delete one note (row delete icon). */
        remove: function(n) {
            this.deleteTargets = [n];
        },
        clearSelection: function() {
            this.selected = [];
        },
        /** Delete the notes in deleteTargets (one request), after the user confirmed. */
        confirmDelete: function() {
            var vm = this;
            var notes = vm.deleteTargets || [];
            var ids = notes.map(function(n) { return n.id; });
            if (!ids.length) {
                vm.deleteTargets = null;
                return;
            }
            vm.deletingSelected = true;
            axios.post(CI.base_url + '/api/indicator_notes/delete_batch/' + vm.sid, { ids: ids })
                .then(function(res) {
                    var d = res.data || {};
                    var count = d.deleted !== undefined ? d.deleted : ids.length;
                    var gone = {};
                    ids.forEach(function(id) { gone[id] = true; });
                    vm.selected = vm.selected.filter(function(r) { return !gone[r.id]; });
                    vm.deleteTargets = null;
                    vm.loadNotes();
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', count === 1 ? 'Note deleted' : count + ' notes deleted');
                    }
                })
                .catch(function(err) {
                    vm.deleteTargets = null;
                    vm.error = vm.errorMessage(err, ids.length === 1 ? 'The note could not be deleted' : 'The notes could not be deleted');
                })
                .then(function() {
                    vm.deletingSelected = false;
                });
        },
        onImported: function() {
            this.loadNotes();
            this.loadOptions();
        },
        isGeneralType: function(n) {
            return !n.type || n.type === 'GENERAL';
        },
        /**
         * Attachment level of a note, worked out from what it covers:
         * - indicator: nothing selected (stored kind 'dataset');
         * - cell: a note ID in the data (kind 'data'); only notes attached through the data are cell notes;
         * - series: a code for every dimension, not limited to a single period;
         * - subset: any other selection (some dimensions, a period, or every dimension and one period).
         */
        noteLevel: function(n) {
            if (n.kind === 'dataset') {
                return 'indicator';
            }
            if (n.kind === 'data') {
                return 'cell';
            }
            var selected = {};
            var dims = n.dims || {};
            Object.keys(dims).forEach(function(col) {
                if ((dims[col] || []).length) {
                    selected[col.toUpperCase()] = true;
                }
            });
            var all = this.options.dimensions;
            var everyDimension = all.length > 0 && all.every(function(d) {
                return selected[d.name.toUpperCase()];
            });
            if (!everyDimension) {
                return 'subset';
            }
            var from = (n.time_from || '').trim();
            var to = (n.time_to || '').trim();
            return from !== '' && from === to ? 'subset' : 'series';
        },
        /**
         * "Applies to" part for a note ID, from the cells counted at the last data import:
         * "OBS_NOTE · 14 cells", "Not used in the data" (warning), or muted text when not counted.
         */
        usagePart: function(id) {
            var usage = this.usage;
            if (!usage || !usage.columns) {
                return { text: '—', title: 'Not counted yet: import the data again to see how many cells use this ID', muted: true };
            }
            var total = 0;
            var columns = [];
            Object.keys(usage.columns).forEach(function(col) {
                var n = usage.columns[col] && usage.columns[col][id] ? Number(usage.columns[col][id]) : 0;
                if (n > 0) {
                    total += n;
                    columns.push(col);
                }
            });
            if (total > 0) {
                var cells = total.toLocaleString() + (total === 1 ? ' cell' : ' cells');
                return { text: columns.join(', ') + ' · ' + cells, title: 'Used in ' + cells + ' of ' + columns.join(', ') };
            }
            if (usage.incomplete) {
                return { text: 'Usage not known', title: 'The footnote column has too many different values to count', muted: true };
            }
            return { text: 'Not used in the data', title: 'No cell in the data has this note ID', warning: true };
        },
        /**
         * "Applies to" summary of a note: [{ text, title, muted?, warning? }].
         * Dataset: "All data"; footnote: the note ID; subset: one part per dimension ("Country: KEN, UGA",
         * code labels in the title) in data structure order, then the period.
         */
        appliesParts: function(n) {
            if (n.kind === 'dataset') {
                return [{ text: 'All data', title: '' }];
            }
            if (n.kind === 'data') {
                if (!n.note_idno) {
                    return [];
                }
                var parts = [{ text: n.note_idno, title: 'Note ID: the value used in the footnote column of the data', id: true }];
                parts.push(this.usagePart(n.note_idno));
                if (n.source === 'data_import') {
                    parts.push({ text: 'from data', title: "Created from the data file; importing the data again replaces this note's text", source: true });
                }
                return parts;
            }
            var info = this.dimensionInfo;
            var dims = n.dims || {};
            var parts = Object.keys(dims).filter(function(col) {
                return (dims[col] || []).length;
            }).map(function(col) {
                var d = info[col.toUpperCase()] || { label: col, order: 9999, codes: {} };
                var codes = dims[col];
                return {
                    order: d.order,
                    text: d.label + ': ' + codes.join(', '),
                    title: d.label + ': ' + codes.map(function(code) {
                        var label = d.codes[code];
                        return label && label !== code ? label + ' (' + code + ')' : code;
                    }).join(', ')
                };
            }).sort(function(a, b) {
                return a.order - b.order;
            });
            var from = (n.time_from || '').trim();
            var to = (n.time_to || '').trim();
            var period = '';
            if (from && to) {
                period = from === to ? from : from + '–' + to;
            } else if (from) {
                period = 'from ' + from;
            } else if (to) {
                period = 'up to ' + to;
            }
            if (period) {
                parts.push({ text: period, title: 'Period' });
            }
            return parts;
        }
    },
    template: `
        <div class="pa-4 mt-5 indicator-notes-page" style="max-width: 100%; background:#fff; margin:10px; border-radius:4px;">
            <div class="d-flex flex-wrap align-start justify-space-between mb-2" style="gap:12px;">
                <div style="flex:1 1 300px; min-width:0;">
                    <h4 class="text-h6 font-weight-medium mb-1">{{ $t('indicator_notes') || 'Notes' }}</h4>
                    <p class="caption grey--text mb-0">Notes are shown with the chart and table.</p>
                </div>
                <div class="d-flex flex-wrap justify-end align-center flex-shrink-0" style="gap:8px;">
                    <v-btn v-if="canEdit" color="primary" small @click="openAdd" :disabled="!options.table_ready">
                        <v-icon left small>mdi-plus</v-icon>Add note
                    </v-btn>
                    <v-btn v-if="canEdit" color="primary" outlined small @click="showImport = true" :disabled="!options.table_ready">
                        <v-icon left small>mdi-upload</v-icon>{{ $t('import_data_notes') || 'Import notes' }}
                    </v-btn>
                    <v-btn color="primary" outlined small :href="exportUrl" :disabled="!notes.length">
                        <v-icon left small>mdi-download</v-icon>Download CSV
                    </v-btn>
                </div>
            </div>

            <v-alert v-if="!options.table_ready" type="warning" dense outlined class="mb-3">
                Notes are not available yet: run the database migration (indicator_notes).
            </v-alert>
            <v-alert v-if="error" type="error" dense outlined class="mb-3">{{ error }}</v-alert>

            <div class="d-flex flex-wrap align-center mb-2" style="gap:12px;">
                <v-select v-model="filterLevel" :items="levelFilterItems" dense outlined hide-details style="flex:0 1 200px;"></v-select>
                <v-select v-model="filterType" :items="typeFilterItems" dense outlined hide-details style="flex:0 1 220px;"></v-select>
                <v-text-field v-model="search" dense outlined hide-details clearable prepend-inner-icon="mdi-magnify" label="Search" style="flex:0 1 280px;"></v-text-field>
            </div>

            <div v-if="canEdit && selectedVisibleIds.length" class="d-flex align-center flex-wrap px-3 py-1 mb-2 blue lighten-5" style="gap:12px; border-radius:4px;">
                <span class="text-body-2 font-weight-medium">{{ selectedVisibleIds.length }} selected</span>
                <v-btn small text color="error" :loading="deletingSelected" @click="removeSelected">
                    <v-icon left small>mdi-delete</v-icon>Delete
                </v-btn>
                <v-btn small text @click="clearSelection">Clear selection</v-btn>
            </div>

            <v-data-table
                :headers="headers"
                :items="rows"
                v-model="selected"
                :show-select="canEdit"
                :loading="loading"
                item-key="id"
                dense
                :items-per-page="50"
                :footer-props="{ 'items-per-page-options': [25, 50, 100, -1] }"
                no-data-text="No notes yet."
                :class="{ 'indicator-notes-clickable': canEdit }"
                @click:row="onRowClick"
            >
                <template v-slot:item.type_label="{ item }">
                    <span v-if="isGeneralType(item)" class="grey--text">—</span>
                    <v-chip v-else x-small label class="text-no-wrap">{{ item.type_label }}</v-chip>
                    <v-tooltip v-if="!item.type_in_codelist" bottom>
                        <template v-slot:activator="{ on, attrs }">
                            <v-icon v-bind="attrs" v-on="on" x-small color="warning" class="ml-1">mdi-alert-outline</v-icon>
                        </template>
                        <span>{{ item.type }} is not in the note category codelist (CL_NOTE_TYPE).</span>
                    </v-tooltip>
                </template>
                <template v-slot:item.level_label="{ item }">
                    <v-chip x-small label :color="item.level_color" class="text-no-wrap">{{ item.level_label }}</v-chip>
                </template>
                <template v-slot:item.note="{ item }">
                    <div :title="item.note" style="white-space: pre-line; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">{{ item.note }}</div>
                </template>
                <template v-slot:item.applies_sort="{ item }">
                    <div class="d-flex flex-wrap py-1" style="gap:4px;">
                        <span v-if="item.kind === 'dataset'" class="caption grey--text">All data</span>
                        <template v-else v-for="(p, i) in item.applies_parts">
                            <span v-if="p.muted" :key="i" class="caption grey--text" :title="p.title">{{ p.text }}</span>
                            <v-chip v-else-if="p.id" :key="i" x-small label :title="p.title">{{ p.text }}</v-chip>
                            <v-icon v-else-if="p.warning" :key="i" small color="warning" :title="p.text + ': ' + p.title">mdi-alert-outline</v-icon>
                            <v-chip v-else-if="p.source" :key="i" x-small label :title="p.title">{{ p.text }}</v-chip>
                            <v-chip v-else :key="i" x-small outlined :title="p.title">{{ p.text }}</v-chip>
                        </template>
                    </div>
                </template>
                <template v-slot:item.actions="{ item }">
                    <v-btn icon x-small @click.stop="openEdit(item)" title="Edit"><v-icon small>mdi-pencil</v-icon></v-btn>
                    <v-btn icon x-small @click.stop="remove(item)" title="Delete"><v-icon small>mdi-delete</v-icon></v-btn>
                </template>
            </v-data-table>

            <div class="caption grey--text mt-3">
                <div class="font-weight-medium mb-1">Level</div>
                <div v-for="l in attachmentLevels" :key="l.value" class="d-flex align-center mb-1" style="gap:8px;">
                    <v-chip x-small label :color="l.color" class="text-no-wrap justify-center" style="min-width:72px;">{{ l.text }}</v-chip>
                    <span>{{ l.description }}</span>
                </div>
            </div>

            <v-dialog :value="!!deleteTargets" max-width="440" persistent>
                <v-card v-if="deleteTargets">
                    <v-card-title>{{ deleteTargets.length === 1 ? 'Delete note?' : 'Delete selected notes?' }}</v-card-title>
                    <v-card-text>
                        {{ deleteTargets.length === 1 ? 'This will permanently delete the note.' : 'This will permanently delete the ' + deleteTargets.length + ' selected notes.' }}
                    </v-card-text>
                    <v-card-actions>
                        <v-spacer></v-spacer>
                        <v-btn text :disabled="deletingSelected" @click="deleteTargets = null">Cancel</v-btn>
                        <v-btn color="error" dark depressed :loading="deletingSelected" @click="confirmDelete">Delete</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <v-dialog v-model="dialog" max-width="760" persistent scrollable>
                <v-card v-if="form">
                    <v-card-title class="text-h6">{{ form.id ? 'Edit note' : 'Add note' }}</v-card-title>
                    <v-card-text>
                        <div class="text-subtitle-2 mb-1">Applies to</div>
                        <v-radio-group v-model="form.attach" class="mt-0" dense hide-details>
                            <v-radio value="dataset" label="All data"></v-radio>
                            <v-radio value="scoped" label="Selected data: dimension codes and/or a period"></v-radio>
                            <v-radio value="data" label="Note ID: cells in the data that carry the note ID"></v-radio>
                        </v-radio-group>

                        <div v-if="form.attach === 'scoped'" class="mt-3">
                            <p class="caption grey--text mb-2">
                                Leave a dimension empty to apply the note to all its values; leave both periods empty for all periods.
                            </p>
                            <div v-for="dim in options.dimensions" :key="dim.name" class="mb-3">
                                <div class="text-subtitle-2 mb-1">{{ dim.label }} <span class="caption grey--text">({{ dim.name }})</span></div>
                                <v-autocomplete
                                    v-if="dim.codes && dim.codes.length"
                                    v-model="form.dims[dim.name]"
                                    :items="dimensionCodes(dim)"
                                    multiple chips small-chips deletable-chips dense outlined hide-details
                                    placeholder="All values"
                                ></v-autocomplete>
                                <v-combobox
                                    v-else
                                    v-model="form.dims[dim.name]"
                                    multiple chips small-chips deletable-chips dense outlined hide-details
                                    placeholder="All values (type a code and press Enter)"
                                ></v-combobox>
                            </div>
                            <div class="d-flex flex-wrap" style="gap:12px;">
                                <div style="flex:0 1 240px;">
                                    <div class="text-subtitle-2 mb-1">From period</div>
                                    <v-text-field v-model="form.time_from" dense outlined hint="e.g. 2015, 2015-Q1, 2015-03; empty = no start" persistent-hint></v-text-field>
                                </div>
                                <div style="flex:0 1 240px;">
                                    <div class="text-subtitle-2 mb-1">To period</div>
                                    <v-text-field v-model="form.time_to" dense outlined hint="Same as From for a single period; empty = no end" persistent-hint></v-text-field>
                                </div>
                            </div>
                            <div v-if="timeRangeText" class="caption grey--text mt-2">{{ timeRangeText }}</div>
                        </div>

                        <div v-if="form.attach === 'data'" class="mt-3">
                            <div class="text-subtitle-2 mb-1">Note ID</div>
                            <v-text-field v-model="form.note_idno" dense outlined
                                :hint="options.footnote_columns.length ? 'The value used in ' + options.footnote_columns.join(', ') + ' (several IDs in a cell are separated by ;)' : 'The data structure has no footnote column yet (set Display as: Footnote on the note column).'"
                                persistent-hint></v-text-field>
                        </div>

                        <div class="text-subtitle-2 mb-1 mt-4">Category</div>
                        <v-combobox
                            v-model="form.type"
                            :items="typeItems"
                            :return-object="false"
                            dense outlined clearable
                            hint="Choose a category or type a new code; empty = General"
                            persistent-hint
                        ></v-combobox>

                        <div class="text-subtitle-2 mb-1 mt-3">Note</div>
                        <v-textarea v-model="form.note" outlined dense rows="3" auto-grow></v-textarea>

                        <div v-if="form.attach !== 'dataset'" class="d-flex align-center flex-wrap" style="gap:8px;">
                            <v-btn small outlined :loading="previewLoading" @click="runPreview">
                                <v-icon left small>mdi-counter</v-icon>Count matching rows
                            </v-btn>
                            <span v-if="preview && preview.errors && preview.errors.length" class="caption error--text">{{ preview.errors.join(' ') }}</span>
                            <span v-else-if="preview && preview.rows !== null && preview.rows !== undefined" class="caption">
                                {{ preview.exact ? '' : 'At most ' }}{{ preview.rows }} row(s) of the data match.
                                <span v-if="preview.message" class="grey--text">{{ preview.message }}</span>
                            </span>
                            <span v-else-if="preview && preview.message" class="caption grey--text">{{ preview.message }}</span>
                        </div>

                        <v-alert v-if="formError" type="error" dense outlined class="mt-3 mb-0">{{ formError }}</v-alert>
                        <div v-for="(w, i) in formWarnings" :key="'w' + i" class="caption warning--text mt-1">{{ w }}</div>
                    </v-card-text>
                    <v-card-actions>
                        <v-spacer></v-spacer>
                        <v-btn text @click="dialog = false" :disabled="saving">Cancel</v-btn>
                        <v-btn color="primary" depressed :loading="saving" :disabled="!form.note || !form.note.trim()" @click="save">Save</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>

            <indicator-notes-import v-model="showImport" @imported="onImported"></indicator-notes-import>
        </div>
    `
});
