/// Links between data files (microdata): list, add, edit, delete.
/// API: /api/data_relationships/{sid}. The dialog can also make the link's target
/// columns on the "one" side that file's key (set_parent_key).

// One variable from one data file, searched through the variables API (never loads the whole file).
Vue.component('data-relationship-variable-picker', {
    props: {
        value: { type: Object, default: null },   // {vid, name, labl} or null
        fileId: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
        error: { type: Boolean, default: false }
    },
    data: function () {
        return {
            search: null,
            items: [],
            is_loading: false,
            request_seq: 0
        };
    },
    created: function () {
        this.searchDebounced = _.debounce(this.fetch, 300);
        this.resetItems();
    },
    beforeDestroy: function () {
        this.searchDebounced.cancel();
    },
    watch: {
        fileId: function () {
            this.items = [];
            this.resetItems();
            if (this.value) {
                this.$emit('input', null);
            }
        },
        value: function () {
            this.resetItems();
        },
        search: function (q) {
            // After a pick the field shows the item text; that is not a new search.
            if (this.isSelectionText(q)) {
                return;
            }
            this.searchDebounced();
        }
    },
    computed: {
        ProjectID: function () {
            return this.$store.state.project_id;
        }
    },
    methods: {
        resetItems: function () {
            if (this.value && !_.find(this.items, { vid: this.value.vid })) {
                this.items = [this.value].concat(this.items);
            }
        },
        fetch: function () {
            var vm = this;
            if (!vm.fileId) {
                return;
            }
            var seq = ++vm.request_seq;
            var params = { limit: 50 };
            var q = (vm.search || '').trim();
            if (q !== '' && !vm.isSelectionText(vm.search)) {
                params.q = q;
            }
            vm.is_loading = true;
            axios.get(CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fileId), { params: params })
                .then(function (response) {
                    if (seq !== vm.request_seq) {
                        return;
                    }
                    var rows = (response.data && response.data.variables) || [];
                    vm.items = rows.map(function (row) {
                        return { vid: row.vid, name: row.name, labl: row.labl };
                    });
                    vm.resetItems();
                })
                .catch(function () {
                    if (seq === vm.request_seq) {
                        vm.items = vm.value ? [vm.value] : [];
                    }
                })
                .then(function () {
                    if (seq === vm.request_seq) {
                        vm.is_loading = false;
                    }
                });
        },
        onFocus: function () {
            if (this.items.length <= 1) {
                this.fetch();
            }
        },
        onChange: function (vid) {
            var item = _.find(this.items, { vid: vid }) || null;
            this.$emit('input', item);
        },
        itemText: function (item) {
            return item.name + (item.labl ? ' — ' + item.labl : '');
        },
        isSelectionText: function (q) {
            return !!this.value && (q === this.value.name || q === this.itemText(this.value));
        }
    },
    template: `
        <v-autocomplete
            class="page-field drel-var-picker"
            :class="{ 'drel-field-error': error }"
            :value="value ? value.vid : null"
            :items="items"
            item-value="vid"
            :item-text="itemText"
            :search-input.sync="search"
            :loading="is_loading"
            :disabled="disabled || !fileId"
            :placeholder="$t('search_variable')"
            :no-filter="true"
            :menu-props="{ maxWidth: 420, contentClass: 'page-field-menu' }"
            hide-details
            outlined dense
            @focus="onFocus"
            @change="onChange">
            <template v-slot:selection="{ item }">
                <span class="drel-var-selection" :title="itemText(item)">
                    <span class="drel-var-name">{{ item.name }}</span>
                    <span v-if="item.labl" class="drel-var-labl">{{ item.labl }}</span>
                </span>
            </template>
            <template v-slot:item="{ item }">
                <v-list-item-content>
                    <v-list-item-title>{{ item.name }} <span class="drel-var-vid">{{ item.vid }}</span></v-list-item-title>
                    <v-list-item-subtitle v-if="item.labl">{{ item.labl }}</v-list-item-subtitle>
                </v-list-item-content>
            </template>
        </v-autocomplete>
    `
});


// Data file shown as an ID badge plus its name, cut with an ellipsis when long.
Vue.component('data-relationship-file', {
    props: {
        fileId: { type: String, default: '' },
        name: { type: String, default: '' }
    },
    template: `
        <span class="drel-file" :title="name ? name + ' (' + fileId + ')' : fileId">
            <span class="drel-file-id">{{ fileId }}</span><span v-if="name && name !== fileId" class="drel-file-name">{{ name }}</span>
        </span>
    `
});


Vue.component('data-relationships', {
    data: function () {
        return {
            links: [],
            cardinalities: ['one_to_one', 'many_to_one', 'one_to_many'],
            is_loading: false,
            load_error: '',
            file_filter: '__all__',
            keys_by_file: {},       // file_id => [{vid, name, labl}]
            keys_loaded: false,
            dialog: false,
            editing_id: null,
            form: null,
            form_error: '',
            show_notes: false,
            is_saving: false,
            is_filling_key: false,
            pair_seq: 0
        };
    },
    mounted: function () {
        this.reload();
    },
    watch: {
        ProjectID: function () {
            this.reload();
        },
        '$store.state.data_files': function () {
            this.loadKeys();
        }
    },
    computed: {
        ProjectID: function () {
            return this.$store.state.project_id;
        },
        canEdit: function () {
            return !!this.$store.getters.getUserHasEditAccess && !this.$store.getters.getProjectIsLocked;
        },
        dataFiles: function () {
            return this.$store.state.data_files || [];
        },
        fileItems: function () {
            var vm = this;
            return vm.dataFiles.map(function (f) {
                return { value: f.file_id, text: vm.fileName(f.file_id) };
            });
        },
        filterItems: function () {
            return [{ value: '__all__', text: this.$t('all_data_files') }].concat(this.fileItems);
        },
        filteredLinks: function () {
            var f = this.file_filter;
            if (f === '__all__') {
                return this.links;
            }
            return this.links.filter(function (l) {
                return l.from_file_id === f || l.to_file_id === f;
            });
        },
        cardinalityItems: function () {
            var vm = this;
            return vm.cardinalities.map(function (c) {
                return { value: c, text: vm.cardinalityLabel(c) };
            });
        },

        // ---- dialog state
        isSelfLink: function () {
            return !!(this.form && this.form.from_file_id && this.form.from_file_id === this.form.to_file_id);
        },
        formToFileKeys: function () {
            if (!this.form || !this.form.to_file_id) {
                return [];
            }
            return this.keys_by_file[this.form.to_file_id] || [];
        },
        formFromFileKeys: function () {
            if (!this.form || !this.form.from_file_id) {
                return [];
            }
            return this.keys_by_file[this.form.from_file_id] || [];
        },
        // The "one" side, nested over the other in DDI: the to file, or the from file for one_to_many.
        formParentFile: function () {
            if (!this.form) {
                return '';
            }
            return this.form.cardinality === 'one_to_many' ? this.form.from_file_id : this.form.to_file_id;
        },
        // Offer to make the link's columns the key of the "one" side only when that file has none.
        canSetParentKey: function () {
            return !!(this.form && this.formParentFile && !this.isSelfLink && this.keys_loaded
                && !(this.keys_by_file[this.formParentFile] || []).length);
        },
        canUseToFileKey: function () {
            return !!(this.form && this.form.from_file_id && this.formToFileKeys.length);
        },
        completePairs: function () {
            if (!this.form) {
                return [];
            }
            return this.form.pairs.filter(function (p) { return p.from && p.to; });
        },
        // Problem with each pair row, by index ('' when none). Mirrors the server rules.
        pairErrors: function () {
            var vm = this;
            if (!vm.form) {
                return [];
            }
            var seen = {};
            return vm.form.pairs.map(function (p) {
                if (!p.from && !p.to) {
                    return '';
                }
                if (!p.from || !p.to) {
                    return vm.$t('relationship_pair_incomplete');
                }
                var key = String(p.from.vid).toUpperCase();
                if (seen[key]) {
                    return vm.$t('relationship_pair_duplicate_from');
                }
                seen[key] = true;
                return '';
            });
        },
        onlySelfPairs: function () {
            var vm = this;
            return vm.isSelfLink && vm.completePairs.length > 0 && vm.completePairs.every(function (p) {
                return String(p.from.vid).toUpperCase() === String(p.to.vid).toUpperCase();
            });
        },
        canSave: function () {
            return !!(this.form && this.form.from_file_id && this.form.to_file_id
                && this.completePairs.length
                && !this.pairErrors.some(function (e) { return e; })
                && !this.onlySelfPairs
                && !this.is_saving && !this.is_filling_key);
        },
        // Soft warning about DDI export while editing (the no-key case has its own box).
        formHints: function () {
            if (!this.form || !this.form.from_file_id || !this.form.to_file_id || this.isSelfLink || !this.completePairs.length) {
                return [];
            }
            var problem = this.ddiProblem(this.form.from_file_id, this.form.to_file_id, this.form.cardinality,
                this.completePairs.map(function (p) { return { from_vid: p.from.vid, to_vid: p.to.vid }; }));
            if (problem && problem.type === 'not_key') {
                return [this.tHtml('relationship_hint_not_key', { file: this.fileName(problem.file) })];
            }
            return [];
        },
        cardinalitySentence: function () {
            if (!this.form || !this.form.cardinality) {
                return '';
            }
            return this.tHtml('cardinality_help_' + this.form.cardinality, {
                from: this.form.from_file_id ? this.fileName(this.form.from_file_id) : this.$t('relationship_from_file'),
                to: this.form.to_file_id ? this.fileName(this.form.to_file_id) : this.$t('relationship_to_file')
            });
        }
    },
    methods: {
        reload: function () {
            this.loadLinks();
            this.loadKeys();
        },
        loadLinks: function () {
            var vm = this;
            if (!vm.ProjectID) {
                return;
            }
            vm.is_loading = true;
            vm.load_error = '';
            return axios.get(CI.base_url + '/api/data_relationships/' + vm.ProjectID)
                .then(function (response) {
                    vm.links = (response.data && response.data.relationships) || [];
                    if (response.data && Array.isArray(response.data.cardinalities)) {
                        vm.cardinalities = response.data.cardinalities;
                    }
                })
                .catch(function (error) {
                    vm.load_error = vm.errorMessage(error);
                })
                .then(function () {
                    vm.is_loading = false;
                });
        },
        // Key variables of every data file (one small request per file).
        loadKeys: function () {
            var vm = this;
            if (!vm.ProjectID || !vm.dataFiles.length) {
                return;
            }
            var requests = vm.dataFiles.map(function (f) {
                return axios.get(CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(f.file_id), {
                    params: { is_key: 1, limit: 50 }
                }).then(function (response) {
                    var rows = (response.data && response.data.variables) || [];
                    return [f.file_id, rows.map(function (r) { return { vid: r.vid, name: r.name, labl: r.labl }; })];
                }).catch(function () {
                    return [f.file_id, []];
                });
            });
            return Promise.all(requests).then(function (pairs) {
                var out = {};
                pairs.forEach(function (p) { out[p[0]] = p[1]; });
                vm.keys_by_file = out;
                vm.keys_loaded = true;
            });
        },
        fileName: function (file_id) {
            var f = _.find(this.dataFiles, { file_id: file_id });
            return f && f.file_name ? f.file_name : file_id;
        },
        cardinalityLabel: function (c) {
            return this.$t('cardinality_' + c);
        },
        // Translate with HTML-escaped text; each parameter becomes a bold name that is
        // cut with an ellipsis when long (full value in the tooltip).
        tHtml: function (key, params) {
            var marks = {};
            var tokens = {};
            Object.keys(params || {}).forEach(function (name, i) {
                tokens[name] = '\u0001' + i + '\u0001';
                marks[tokens[name]] = params[name];
            });
            var text = _.escape(this.$t(key, tokens));
            Object.keys(marks).forEach(function (token) {
                var value = _.escape(String(marks[token]));
                text = text.split(token).join('<strong class="drel-name-inline" title="' + value + '">' + value + '</strong>');
            });
            return text;
        },
        errorMessage: function (error) {
            if (error && error.response && error.response.data) {
                if (error.response.data.message) {
                    return error.response.data.message;
                }
                if (typeof error.response.data === 'string') {
                    return error.response.data;
                }
            }
            return (error && error.message) || this.$t('failed');
        },

        // Other links that are this link read the other way (files swapped, pairs flipped).
        reverseOf: function (link) {
            var flip = function (l) {
                return l.columns.map(function (p) { return p.to_vid + '>' + p.from_vid; }).sort().join(',');
            };
            var same = function (l) {
                return l.columns.map(function (p) { return p.from_vid + '>' + p.to_vid; }).sort().join(',');
            };
            var mine = flip(link);
            return this.links.filter(function (other) {
                return other.relationship_id !== link.relationship_id
                    && other.from_file_id === link.to_file_id && other.to_file_id === link.from_file_id
                    && same(other) === mine;
            }).map(function (other) { return other.relationship_id; });
        },

        // Notes on what DDI export keeps. Warnings only; the link is valid either way.
        linkHints: function (link) {
            var hints = [];
            var reverse = this.reverseOf(link);
            if (reverse.length) {
                hints.push(this.$t('relationship_hint_reverse', { id: reverse.join(', ') }));
            }
            if (link.from_file_id === link.to_file_id) {
                hints.push(this.$t('relationship_hint_self'));
                return hints;
            }
            var problem = this.ddiProblem(link.from_file_id, link.to_file_id, link.cardinality, link.columns);
            if (problem) {
                hints.push(this.$t(problem.type === 'no_key' ? 'relationship_hint_no_key' : 'relationship_hint_not_key',
                    { file: this.fileName(problem.file) }));
            }
            return hints;
        },
        // What DDI export can keep of a link between two files. DDI nests the "many" side
        // under the "one" side and can only record a join to the key of the "one" side
        // (the to file, or the from file for one_to_many). Null when the link is kept.
        ddiProblem: function (from_file_id, to_file_id, cardinality, columns) {
            if (!this.keys_loaded || from_file_id === to_file_id) {
                return null;
            }
            var one_to_many = cardinality === 'one_to_many';
            var parent = one_to_many ? from_file_id : to_file_id;
            var keys = this.keys_by_file[parent] || [];
            if (!keys.length) {
                return { type: 'no_key', file: parent };
            }
            var key_vids = keys.map(function (k) { return String(k.vid).toUpperCase(); }).sort();
            var cols = columns.map(function (p) { return String(one_to_many ? p.from_vid : p.to_vid).toUpperCase(); }).sort();
            if (key_vids.join(' ') !== cols.join(' ')) {
                return { type: 'not_key', file: parent };
            }
            return null;
        },

        // ---- dialog
        // Each pair row has its own key: replacing the list (swap, use key) re-creates the
        // pickers instead of letting them clear their value on a file change.
        makePair: function (from, to) {
            this.pair_seq += 1;
            return { key: this.pair_seq, from: from || null, to: to || null };
        },
        openCreate: function () {
            this.editing_id = null;
            this.form = {
                from_file_id: this.file_filter !== '__all__' ? this.file_filter : '',
                to_file_id: '',
                cardinality: 'many_to_one',
                notes: '',
                set_parent_key: false,
                pairs: [this.makePair()]
            };
            this.show_notes = false;
            this.form_error = '';
            this.dialog = true;
        },
        openEdit: function (link) {
            var vm = this;
            vm.editing_id = link.relationship_id;
            vm.form = {
                from_file_id: link.from_file_id,
                to_file_id: link.to_file_id,
                cardinality: link.cardinality,
                notes: link.notes || '',
                set_parent_key: false,
                pairs: link.columns.map(function (p) {
                    return vm.makePair(
                        { vid: p.from_vid, name: p.from_name || p.from_vid, labl: '' },
                        { vid: p.to_vid, name: p.to_name || p.to_vid, labl: '' }
                    );
                })
            };
            vm.show_notes = !!vm.form.notes;
            vm.form_error = '';
            vm.dialog = true;
        },
        closeDialog: function () {
            if (this.is_saving) {
                return;
            }
            this.dialog = false;
        },
        addPair: function () {
            this.form.pairs.push(this.makePair());
        },
        removePair: function (idx) {
            this.form.pairs.splice(idx, 1);
            if (!this.form.pairs.length) {
                this.form.pairs.push(this.makePair());
            }
        },
        movePair: function (idx, delta) {
            var to = idx + delta;
            if (to < 0 || to >= this.form.pairs.length) {
                return;
            }
            var item = this.form.pairs.splice(idx, 1)[0];
            this.form.pairs.splice(to, 0, item);
        },
        // Reverse the link: swap the files and both sides of every pair; one_to_many and
        // many_to_one swap too, so the link means the same.
        swapDirection: function () {
            var vm = this;
            var f = vm.form;
            var flip = { one_to_many: 'many_to_one', many_to_one: 'one_to_many' };
            var pairs = f.pairs.map(function (p) { return vm.makePair(p.to, p.from); });
            var from = f.from_file_id;
            f.from_file_id = f.to_file_id;
            f.to_file_id = from;
            f.cardinality = flip[f.cardinality] || f.cardinality;
            f.pairs = pairs;
            f.set_parent_key = false;
        },
        // Fill the pairs from the to file's key, matching from-file variables by name.
        useToFileKey: function () {
            var vm = this;
            var keys = vm.formToFileKeys;
            if (!keys.length || !vm.form.from_file_id) {
                return;
            }
            vm.is_filling_key = true;
            vm.form_error = '';
            var missing = [];
            var lookups = keys.map(function (key) {
                return axios.get(CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.form.from_file_id), {
                    params: { q: key.name, limit: 50 }
                }).then(function (response) {
                    var rows = (response.data && response.data.variables) || [];
                    var hit = _.find(rows, function (r) { return (r.name || '').toLowerCase() === key.name.toLowerCase(); });
                    if (!hit) {
                        missing.push(key.name);
                    }
                    return { from: hit ? { vid: hit.vid, name: hit.name, labl: hit.labl } : null, to: key };
                }).catch(function () {
                    missing.push(key.name);
                    return { from: null, to: key };
                });
            });
            Promise.all(lookups).then(function (found) {
                vm.form.pairs = found.map(function (p) { return vm.makePair(p.from, p.to); });
                if (missing.length) {
                    vm.form_error = vm.$t('relationship_key_not_matched', {
                        names: missing.join(', '),
                        file: vm.fileName(vm.form.from_file_id)
                    });
                }
            }).then(function () {
                vm.is_filling_key = false;
            });
        },
        save: function () {
            var vm = this;
            vm.form_error = '';
            if (!vm.form.from_file_id || !vm.form.to_file_id) {
                vm.form_error = vm.$t('relationship_needs_files');
                return;
            }
            if (!vm.canSave) {
                vm.form_error = vm.$t('relationship_needs_pair');
                return;
            }
            var body = {
                from_file_id: vm.form.from_file_id,
                to_file_id: vm.form.to_file_id,
                cardinality: vm.form.cardinality,
                notes: vm.form.notes,
                columns: vm.completePairs.map(function (p) {
                    return { from_vid: p.from.vid, to_vid: p.to.vid };
                })
            };
            var setting_key = vm.canSetParentKey && vm.form.set_parent_key;
            if (setting_key) {
                body.set_parent_key = true;
            }
            var url = CI.base_url + '/api/data_relationships/' + vm.ProjectID;
            if (vm.editing_id) {
                url = CI.base_url + '/api/data_relationships/update/' + vm.ProjectID + '/' + encodeURIComponent(vm.editing_id);
            }
            vm.is_saving = true;
            axios.post(url, body)
                .then(function (response) {
                    vm.dialog = false;
                    // Saved; server warnings (e.g. reverse of another link) go with the toast.
                    var warnings = (response.data && response.data.warnings) || [];
                    EventBus.$emit('onSuccess', [vm.$t('relationship_saved')].concat(warnings).join(' '));
                    if (setting_key) {
                        vm.loadKeys();
                    }
                    return vm.loadLinks();
                })
                .catch(function (error) {
                    vm.form_error = vm.errorMessage(error);
                })
                .then(function () {
                    vm.is_saving = false;
                });
        },
        remove: async function (link) {
            var vm = this;
            var confirmed = await PageConfirm.ask({
                title: vm.$t('delete_relationship'),
                message: vm.$t('confirm_delete_relationship', {
                    id: link.relationship_id,
                    from: vm.fileName(link.from_file_id),
                    to: vm.fileName(link.to_file_id)
                }),
                confirmLabel: vm.$t('delete'),
                danger: true
            });
            if (!confirmed) {
                return;
            }
            try {
                await axios.post(CI.base_url + '/api/data_relationships/delete/' + vm.ProjectID + '/' + encodeURIComponent(link.relationship_id), {});
                EventBus.$emit('onSuccess', vm.$t('relationship_deleted'));
                vm.loadLinks();
            } catch (error) {
                EventBus.$emit('onFail', vm.errorMessage(error));
            }
        },
    },
    template: `
        <div class="data-relationships-component container-fluid pt-5 mt-5">
            <v-card class="page-card drel-card">
                <div class="page-card-head">
                    <div>
                        <div class="page-card-title">
                            <v-icon class="page-card-title-icon">mdi-relation-many-to-one</v-icon>
                            {{ $t('data_relationships_title') }}
                        </div>
                        <div class="page-card-sub">
                            {{ $tc('relationships_count', links.length, { count: links.length }) }}
                            · {{ $t('data_relationships_sub') }}
                        </div>
                    </div>
                    <div class="page-card-actions">
                        <v-select
                            v-if="links.length"
                            v-model="file_filter"
                            :items="filterItems"
                            class="page-field drel-filter drel-file-select"
                            :menu-props="{ maxWidth: 360, contentClass: 'page-field-menu' }"
                            outlined dense hide-details>
                            <template v-slot:selection="{ item }">
                                <span v-if="item.value === '__all__'" class="drel-file-name">{{ item.text }}</span>
                                <data-relationship-file v-else :file-id="item.value" :name="item.text"></data-relationship-file>
                            </template>
                            <template v-slot:item="{ item }">
                                <span v-if="item.value === '__all__'">{{ item.text }}</span>
                                <data-relationship-file v-else :file-id="item.value" :name="item.text"></data-relationship-file>
                            </template>
                        </v-select>
                        <v-btn v-if="canEdit" class="page-btn page-btn-primary" color="primary" depressed small
                            :disabled="dataFiles.length < 1" @click="openCreate">
                            <v-icon left small>mdi-plus</v-icon>{{ $t('add_relationship') }}
                        </v-btn>
                    </div>
                </div>

                <div class="page-card-body">
                    <div v-if="!dataFiles.length" class="drel-muted pa-4">{{ $t('no_data_files_for_relationships') }}</div>

                    <v-alert v-if="load_error" type="error" dense outlined class="ma-4">{{ load_error }}</v-alert>
                    <div v-if="is_loading && !links.length" class="pa-6 text-center">
                        <v-progress-circular indeterminate size="24" color="primary"></v-progress-circular>
                    </div>

                    <div v-else-if="!links.length && !load_error" class="page-empty-state">
                        <v-icon large>mdi-relation-many-to-one</v-icon>
                        <div class="page-empty-title">{{ $t('no_relationships') }}</div>
                        <div>{{ $t('no_relationships_help') }}</div>
                        <v-btn v-if="canEdit && dataFiles.length" class="page-btn" outlined small @click="openCreate">
                            <v-icon left small>mdi-plus</v-icon>{{ $t('add_relationship') }}
                        </v-btn>
                    </div>

                    <v-simple-table v-else-if="links.length" dense class="drel-table">
                        <thead>
                            <tr>
                                <th class="drel-col-id">ID</th>
                                <th class="drel-col-file">{{ $t('relationship_from_file') }}</th>
                                <th></th>
                                <th class="drel-col-file">{{ $t('relationship_to_file') }}</th>
                                <th>{{ $t('relationship_columns') }}</th>
                                <th>{{ $t('relationship_cardinality') }}</th>
                                <th>{{ $t('relationship_notes') }}</th>
                                <th v-if="canEdit" class="drel-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="link in filteredLinks" :key="link.relationship_id">
                                <td class="drel-col-id">{{ link.relationship_id }}</td>
                                <td class="drel-col-file"><data-relationship-file :file-id="link.from_file_id" :name="fileName(link.from_file_id)"></data-relationship-file></td>
                                <td class="drel-arrow"><v-icon small>mdi-arrow-right</v-icon></td>
                                <td class="drel-col-file"><data-relationship-file :file-id="link.to_file_id" :name="fileName(link.to_file_id)"></data-relationship-file></td>
                                <td>
                                    <div class="drel-columns-cell">
                                        <div class="drel-columns-list">
                                            <div v-for="(p, i) in link.columns" :key="i" class="drel-pair">
                                                <span :title="p.from_vid">{{ p.from_name || p.from_vid }}</span>
                                                <v-icon x-small>mdi-arrow-right</v-icon>
                                                <span :title="p.to_vid">{{ p.to_name || p.to_vid }}</span>
                                            </div>
                                        </div>
                                        <v-tooltip v-if="linkHints(link).length" bottom max-width="360">
                                            <template v-slot:activator="{ on, attrs }">
                                                <v-icon small color="warning" class="drel-hint-icon" v-bind="attrs" v-on="on"
                                                    tabindex="0" :aria-label="linkHints(link).join(' ')">mdi-alert-outline</v-icon>
                                            </template>
                                            <div v-for="(h, i) in linkHints(link)" :key="'h' + i" class="drel-hint-line">{{ h }}</div>
                                        </v-tooltip>
                                    </div>
                                </td>
                                <td class="drel-nowrap">{{ cardinalityLabel(link.cardinality) }}</td>
                                <td class="drel-notes" :title="link.notes">{{ link.notes }}</td>
                                <td v-if="canEdit" class="drel-col-actions">
                                    <v-btn icon small @click="openEdit(link)" :title="$t('edit')" :aria-label="$t('edit')"><v-icon small>mdi-pencil-outline</v-icon></v-btn>
                                    <v-btn icon small @click="remove(link)" :title="$t('delete')" :aria-label="$t('delete')"><v-icon small>mdi-trash-can-outline</v-icon></v-btn>
                                </td>
                            </tr>
                            <tr v-if="!filteredLinks.length">
                                <td :colspan="canEdit ? 8 : 7" class="drel-muted text-center">{{ $t('no_relationships_for_file') }}</td>
                            </tr>
                        </tbody>
                    </v-simple-table>
                </div>
            </v-card>

            <v-dialog v-model="dialog" max-width="760" persistent scrollable content-class="page-dialog drel-dialog"
                @keydown.esc="closeDialog">
                <v-card v-if="form" class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">
                            {{ editing_id ? $t('edit_relationship') : $t('add_relationship') }}
                            <span v-if="editing_id" class="drel-id-badge">{{ editing_id }}</span>
                        </div>
                        <v-btn icon small @click="closeDialog" :disabled="is_saving" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <p class="page-dialog-help">{{ $t('relationship_direction_help') }}</p>

                        <!-- Files and cardinality -->
                        <div class="page-dialog-section">
                            <div class="drel-files">
                                <div class="drel-files-col">
                                    <label class="page-dialog-label">{{ $t('relationship_from_file') }}</label>
                                    <v-select v-model="form.from_file_id" :items="fileItems" class="page-field drel-file-select"
                                        :placeholder="$t('relationship_choose_file')" :menu-props="{ maxWidth: 420, contentClass: 'page-field-menu' }"
                                        outlined dense hide-details>
                                        <template v-slot:selection="{ item }"><data-relationship-file :file-id="item.value" :name="item.text"></data-relationship-file></template>
                                        <template v-slot:item="{ item }"><data-relationship-file :file-id="item.value" :name="item.text"></data-relationship-file></template>
                                    </v-select>
                                    <div v-if="form.from_file_id && keys_loaded" class="drel-key-status">
                                        <template v-if="formFromFileKeys.length">
                                            <span class="drel-key-status-label">{{ $t('relationship_key') }}</span>
                                            <span v-for="k in formFromFileKeys" :key="k.vid" class="drel-key-chip" :title="k.labl || k.vid">
                                                <v-icon x-small>mdi-key-outline</v-icon>{{ k.name }}
                                            </span>
                                        </template>
                                        <span v-else class="drel-key-chip is-empty">{{ $t('relationship_no_key') }}</span>
                                    </div>
                                </div>
                                <v-btn icon small class="drel-swap" @click="swapDirection"
                                    :disabled="!form.from_file_id && !form.to_file_id"
                                    :title="$t('relationship_swap')" :aria-label="$t('relationship_swap')">
                                    <v-icon small>mdi-swap-horizontal</v-icon>
                                </v-btn>
                                <div class="drel-files-col">
                                    <label class="page-dialog-label">{{ $t('relationship_to_file') }}</label>
                                    <v-select v-model="form.to_file_id" :items="fileItems" class="page-field drel-file-select"
                                        :placeholder="$t('relationship_choose_file')" :menu-props="{ maxWidth: 420, contentClass: 'page-field-menu' }"
                                        outlined dense hide-details>
                                        <template v-slot:selection="{ item }"><data-relationship-file :file-id="item.value" :name="item.text"></data-relationship-file></template>
                                        <template v-slot:item="{ item }"><data-relationship-file :file-id="item.value" :name="item.text"></data-relationship-file></template>
                                    </v-select>
                                    <div v-if="form.to_file_id && keys_loaded" class="drel-key-status">
                                        <template v-if="formToFileKeys.length">
                                            <span class="drel-key-status-label">{{ $t('relationship_key') }}</span>
                                            <span v-for="k in formToFileKeys" :key="k.vid" class="drel-key-chip" :title="k.labl || k.vid">
                                                <v-icon x-small>mdi-key-outline</v-icon>{{ k.name }}
                                            </span>
                                        </template>
                                        <span v-else class="drel-key-chip is-empty">{{ $t('relationship_no_key') }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="page-dialog-section">
                            <label class="page-dialog-label">{{ $t('relationship_cardinality') }}</label>
                            <div class="drel-cardinality">
                                <v-select v-model="form.cardinality" :items="cardinalityItems" class="page-field drel-cardinality-select"
                                    outlined dense hide-details></v-select>
                                <div class="drel-cardinality-sentence" v-html="cardinalitySentence"></div>
                            </div>
                        </div>

                        <div v-if="isSelfLink" class="page-dialog-note is-info">
                            <v-icon x-small>mdi-information-outline</v-icon> {{ $t('relationship_within_file') }}
                        </div>

                        <!-- Join columns -->
                        <div class="page-dialog-section">
                            <div class="drel-pairs-head">
                                <label class="page-dialog-label mb-0">{{ $t('relationship_column_pairs') }}</label>
                                <v-btn v-if="canUseToFileKey" class="page-btn" outlined x-small :loading="is_filling_key" @click="useToFileKey"
                                    :title="$t('use_key_of_file', { file: fileName(form.to_file_id) })">
                                    <v-icon left x-small>mdi-key-outline</v-icon>{{ $t('relationship_use_key') }}
                                </v-btn>
                            </div>

                            <div class="drel-pairs">
                                <div class="drel-pairs-cols">
                                    <span></span>
                                    <span class="drel-pairs-col-title">
                                        <data-relationship-file v-if="form.from_file_id" :file-id="form.from_file_id" :name="fileName(form.from_file_id)"></data-relationship-file>
                                        <template v-else>{{ $t('relationship_from_file') }}</template>
                                    </span>
                                    <span></span>
                                    <span class="drel-pairs-col-title">
                                        <data-relationship-file v-if="form.to_file_id" :file-id="form.to_file_id" :name="fileName(form.to_file_id)"></data-relationship-file>
                                        <template v-else>{{ $t('relationship_to_file') }}</template>
                                    </span>
                                    <span></span>
                                </div>

                                <template v-for="(pair, idx) in form.pairs">
                                    <div :key="pair.key" class="drel-pair-row" :class="{ 'has-error': pairErrors[idx] }">
                                        <span class="drel-pair-num">{{ idx + 1 }}</span>
                                        <data-relationship-variable-picker v-model="pair.from" :file-id="form.from_file_id"
                                            :error="!!pairErrors[idx] && !pair.from || pairErrors[idx] === $t('relationship_pair_duplicate_from')"></data-relationship-variable-picker>
                                        <v-icon small class="drel-pair-arrow">mdi-arrow-right</v-icon>
                                        <data-relationship-variable-picker v-model="pair.to" :file-id="form.to_file_id"
                                            :error="!!pairErrors[idx] && !pair.to"></data-relationship-variable-picker>
                                        <div class="drel-pair-actions">
                                            <template v-if="form.pairs.length > 1">
                                                <v-btn icon x-small :disabled="idx === 0" @click="movePair(idx, -1)" :title="$t('move_up')" :aria-label="$t('move_up')"><v-icon small>mdi-chevron-up</v-icon></v-btn>
                                                <v-btn icon x-small :disabled="idx === form.pairs.length - 1" @click="movePair(idx, 1)" :title="$t('move_down')" :aria-label="$t('move_down')"><v-icon small>mdi-chevron-down</v-icon></v-btn>
                                            </template>
                                            <v-btn icon x-small @click="removePair(idx)" :title="$t('remove')" :aria-label="$t('remove')"><v-icon small>mdi-close</v-icon></v-btn>
                                        </div>
                                    </div>
                                    <div v-if="pairErrors[idx]" :key="pair.key + '-err'" class="drel-pair-error">{{ pairErrors[idx] }}</div>
                                </template>

                                <button type="button" class="drel-add-pair" @click="addPair" :disabled="form.pairs.length >= 20">
                                    <v-icon small>mdi-plus</v-icon> {{ $t('add_column_pair') }}
                                </button>
                            </div>

                            <div v-if="onlySelfPairs" class="page-dialog-note is-error">{{ $t('relationship_only_self_pairs') }}</div>

                            <div v-if="canSetParentKey" class="page-dialog-note is-warning drel-key-note">
                                <div v-html="tHtml('relationship_no_key_warning', { file: fileName(formParentFile) })"></div>
                                <v-checkbox v-model="form.set_parent_key" dense hide-details class="drel-key-check">
                                    <template v-slot:label>
                                        <span v-html="tHtml('relationship_set_parent_key', { file: fileName(formParentFile) })"></span>
                                    </template>
                                </v-checkbox>
                            </div>

                            <div v-for="(h, i) in formHints" :key="'fh' + i" class="page-dialog-note is-info drel-hint-note">
                                <v-icon x-small>mdi-alert-outline</v-icon> <span v-html="h"></span>
                            </div>
                        </div>

                        <!-- Notes -->
                        <div class="page-dialog-section">
                            <template v-if="show_notes">
                                <label class="page-dialog-label">{{ $t('relationship_notes') }}</label>
                                <v-textarea v-model="form.notes" class="page-field" rows="2" auto-grow outlined dense hide-details></v-textarea>
                            </template>
                            <a v-else href="#" class="drel-link" @click.prevent="show_notes = true">
                                <v-icon x-small color="primary">mdi-plus</v-icon> {{ $t('relationship_add_notes') }}
                            </a>
                        </div>

                        <div v-if="form_error" class="page-dialog-note is-error">{{ form_error }}</div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="closeDialog" :disabled="is_saving">{{ $t('cancel') }}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small
                            :disabled="!canSave" :loading="is_saving" @click="save">{{ $t('save') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
