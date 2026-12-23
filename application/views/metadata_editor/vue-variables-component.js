//variables
Vue.component('variables', {
    props:['file_id'],
    data() {
        return {
            dataset_id:project_sid,
            dataset_idno:project_idno,
            dataset_type:project_type,
            form_errors:[],
            schema_errors:[],
            data_files:[],
            //variables:[],
            page_action:'list',            
            variable_copy:{},//copy of the variable before any editing
            fid:this.file_id,
            variable_search:'',
            changeCaseDialog: false,
            dialogm1: '',
            changeCaseFields:["name"],
            changeCaseType:"title",
            changeCaseUpdateStatus:'',
            edit_item:0,
            edit_items:[],    
            variableMultipleTemplate:{
                "name": "NaN",
                "fid":"",
                "labl": this.$t("multiple_selected"),
                "var_valrng": {
                  "range": {                    
                  }
                },
                "var_sumstat": [
                  {}
                ],
                "var_catgry": [                  
                  {}
                ],
                "var_format": {                  
                },
                "var_wgt_id":"",
                "var_wgt":false,
                "is_key":false,
                "update_required":false,
                "var_type": "",
                "var_concept": [],
                "var_txt": "",
                "var_universe": "",
                "var_imputation": "",
                "var_derivation": "",
                "var_security": "",
                "var_respunit": "",
                "var_forward": "",
                "var_backward": "",
                "var_notes": "",
                "var_codinstr": "",
                "var_qstn_preqtxt": "",
                "var_qstn_qstnlit": "",
                "var_qstn_postqtxt": "",
                "var_qstn_ivulnstr": "",
                "var_std_catgry": [],
                "sum_stats_options":{
                    "wgt": true,
                    "freq": true,
                    "missing": true,
                    "vald": true,
                    "invd": true,
                    "min": true,
                    "max": true,
                    "mean": true,
                    "mean_wgt": true,
                    "stdev": true,
                    "stdev_wgt": true
                },
                "time_stamp":0
              },
            variableMultiple:{},
            // Multi-edit state right after initializeMultiVariable: a save sends only what
            // differs from it (review P1-2).
            variableMultipleInitial: null,
            // Opening a variable (review P1-10): a token per open, so a late reply for an
            // earlier click is ignored, and the row being opened (click + focusin both ask).
            navigation_token: 0,
            opening_index: null,
            variableMultipleUpdateFields: //fields to be updated for multiple selection
            [
                "var_txt",
                "var_universe",
                "var_concept",
                "var_qstn_postqtxt",
                "var_qstn_preqtxt",
                "var_qstn_qstnlit",
                "var_codinstr",
                "var_imputation",
                "var_derivation",
                "var_security",
                "var_forward",
                "var_backward",
                "var_notes",
                "var_qstn_ivulnstr",
                "var_respunit",
                "sum_stats_options",
                "var_wgt_id",
                "var_wgt",
                "var_std_catgry",
                "update_required"
            ],
            showSpreadMetadataDialog: false,
            summaryStatsDialog:{
                show:false                
            },
            has_clicked_edit:true, //to ignore watch from triggering on editVariable click
            is_initializing_multi:false, //to ignore watch from triggering during multi-variable initialization
            is_navigating:false, //to ignore watch from triggering during navigation
            variables_loading:false, // true while loading variables for this file (on-demand load)
            spread_metadata_loading:false, // true while loading all variables for spread-metadata dialog
            columns_diff: null,
            invalid_names: [],
            columns_diff_loading: false,
            batchSumStatsOptionsDialog: false,
            dialog_import_variable_documentation: {
                show: false,
                selected_file: null,
                uploading: false,
                message_success: '',
                message_error: ''
            },
            editingNameIndex: -1,
            editingNameOld: '',
            renameErrorDialog: false,
            renameErrorMessage: '',
            // Migrated projects: server-paged list (not stored in Vuex).
            listRows: [],
            listTotal: 0,
            listOffset: 0,
            listLimit: 100,
            listShowAll: false,
            // Grid filters (server-side). null = any; flags 1/0; type 'numeric'|'character'.
            list_filters: {
                type: null,
                has_frequencies: null,
                has_categories: null,
                weighted: null,
                is_weight: null,
                is_key: null,
                stale: null,
                frequency_issue: null,
                has_warnings: null,
                empty_label: null
            },
            filter_menu: false,
            list_load_error: '',
            duplicateNamesApi: { count: 0, names: {} },
            issueCounts: { empty_label: 0, stale: 0, frequency_issue: 0 }
        }
    }, 
    created: async function(){
        // Not in data(): no reactivity needed, and it must keep lodash's flush / cancel.
        this.saveVariableDebounced = _.debounce(this.saveVariableNow, 500);
        // Same pattern for search (a debounced Vue method loses cancel — P1-15 / P1-10).
        this.onVariableSearchDebounced = _.debounce(this.runVariableSearch, 300);
        this.statsPollToken = 0;
        this.editOpenTimer = null;
        this.multiInitTimer = null;
        this.fid=this.$route.params.file_id;
        try {
            var saved = parseInt(localStorage.getItem('variables_list_page_size'), 10);
            if (saved === 0) {
                this.listShowAll = true;
            } else if (!isNaN(saved) && saved > 0) {
                // The list API returns at most 500 rows (review P1-15).
                this.listLimit = Math.min(saved, 500);
            }
        } catch (e) { /* ignore */ }
    },
    mounted: function () {
        this.$nextTick(function(){
            if (typeof resize_variable_list === 'function') {
                resize_variable_list();
            }
        });
        this.ensureVariablesLoaded();
    },
    beforeDestroy: function () {
        // Leaving the page: save pending edits, stop polls / timers (P1-15).
        this.statsPollToken++;
        if (this.saveVariableDebounced) {
            this.saveVariableDebounced.flush();
        }
        if (this.onVariableSearchDebounced && this.onVariableSearchDebounced.cancel) {
            this.onVariableSearchDebounced.cancel();
        }
        if (this.editOpenTimer) {
            clearTimeout(this.editOpenTimer);
            this.editOpenTimer = null;
        }
        if (this.multiInitTimer) {
            clearTimeout(this.multiInitTimer);
            this.multiInitTimer = null;
        }
    },
    watch: {
        '$route.params.file_id': function(newFileId) {
            if (newFileId && newFileId !== this.fid) {
                this.flushPendingVariableSave();
                this.statsPollToken++; // abandon an in-flight summary-stats poll
                this.fid = newFileId;
                this.edit_items = [];
                this.page_action = 'list';
                // Filters belong to one file; ensureVariablesLoaded below loads unfiltered.
                this.list_filters = this.emptyListFilters();
                this.issueCounts = { empty_label: 0, stale: 0, frequency_issue: 0 };
                this.ensureVariablesLoaded();
            }
        },
        variable_search: function() {
            if (this.onVariableSearchDebounced) {
                this.onVariableSearchDebounced();
            }
        },
    },
    methods: {
        apiErrorMessage: function(error, fallback) {
            if (error && error.response && error.response.data) {
                var d = error.response.data;
                if (d.message) {
                    return String(d.message);
                }
                if (d.errors && typeof d.errors === 'object') {
                    return Object.keys(d.errors).map(function(k) {
                        return k + ': ' + d.errors[k];
                    }).join('; ');
                }
            }
            return fallback || 'Request failed';
        },
        /**
         * Stata-safe unique name within the file (untitled, untitled2, …).
         */
        proposeNewVariableName: function(nameSet) {
            var base = String(this.$t('untitled') || 'untitled').trim();
            if (!/^[_a-zA-Z][_a-zA-Z0-9]*$/.test(base) || base.length > 28) {
                base = 'untitled';
            }
            var used = nameSet || {};
            var candidate = base;
            var n = 0;
            while (used[candidate.toLowerCase()]) {
                n += 1;
                candidate = base + n;
                if (candidate.length > 32) {
                    candidate = 'var' + n;
                }
            }
            used[candidate.toLowerCase()] = true;
            return candidate;
        },
        openBatchSumStatsOptionsDialog: function() {
            // The dialog counts per interval type on the server (no row download).
            this.batchSumStatsOptionsDialog = true;
        },        patchListRow: function(uid, variable) {
            if (!uid || !variable) {
                return;
            }
            for (var i = 0; i < this.listRows.length; i++) {
                if (Number(this.listRows[i].uid) === Number(uid)) {
                    Vue.set(this.listRows, i, Object.assign({}, this.listRows[i], variable));
                    return;
                }
            }
        },
        fetchDuplicateNames: function() {
            var vm = this;
            if (!vm.fid || !vm.ProjectID) {
                return Promise.resolve();
            }
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid) + '/duplicate-names';
            return axios.get(url)
                .then(function(res) {
                    vm.duplicateNamesApi = {
                        count: res.data && res.data.count ? res.data.count : 0,
                        names: (res.data && res.data.names) ? res.data.names : {}
                    };
                })
                .catch(function(err) {
                    // Do not pretend there are zero duplicates when the check failed (P1-9).
                    vm.duplicateNamesApi = { count: 0, names: {}, error: true };
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', vm.apiErrorMessage(err, vm.$t('failed') || 'Could not check duplicate names'));
                    }
                });
        },
        /** Search and grid filters added to a list request's params (mutates and returns it). */
        listQueryParams: function(params) {
            if (this.variable_search) {
                params.q = this.variable_search;
            }
            var filters = this.list_filters;
            Object.keys(filters).forEach(function(key) {
                if (filters[key] !== null && filters[key] !== undefined) {
                    params[key] = filters[key];
                }
            });
            return params;
        },
        loadAllListRows: function() {
            var vm = this;
            var batch = 500;
            var offset = 0;
            var all = [];
            var total = null;
            var params = vm.listQueryParams({ limit: batch });
            var base = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid);
            var fetchNext = function() {
                params.offset = offset;
                return axios.get(base, { params: params }).then(function(res) {
                    var chunk = res.data.variables || [];
                    if (total === null && res.data.total !== undefined) {
                        total = res.data.total;
                    }
                    all = all.concat(chunk);
                    offset += chunk.length;
                    if (!chunk.length || chunk.length < batch || (total !== null && offset >= total)) {
                        vm.listRows = all;
                        vm.listTotal = total !== null ? total : all.length;
                        vm.listOffset = 0;
                        return;
                    }
                    return fetchNext();
                });
            };
            return fetchNext();
        },
        loadListPage: function(targetOffset) {
            var vm = this;
            if (!vm.fid || !vm.ProjectID) {
                return Promise.resolve();
            }
            if (targetOffset !== undefined && targetOffset !== null) {
                vm.listOffset = Math.max(0, parseInt(targetOffset, 10) || 0);
            }
            vm.variables_loading = true;
            vm.list_load_error = '';
            // The selection is row positions: remember it by uid across the reload and map it
            // back afterwards, so it never points at another variable (review P1-3).
            vm.flushPendingVariableSave();
            var keepUids = vm.selectedUids();
            if (vm.listShowAll) {
                return vm.loadAllListRows()
                    .then(function() {
                        vm.variables_loading = false;
                        vm.restoreSelectionByUid(keepUids);
                    })
                    .catch(function(err) {
                        vm.variables_loading = false;
                        vm.reportListLoadError(err);
                    });
            }
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid);
            var params = vm.listQueryParams({ offset: vm.listOffset, limit: vm.listLimit });
            return axios.get(url, { params: params })
                .then(function(res) {
                    vm.listRows = res.data.variables || [];
                    vm.listTotal = res.data.total !== undefined ? res.data.total : vm.listRows.length;
                    vm.variables_loading = false;
                    // The page is past the end (its rows were deleted): show the last page
                    // that exists (review P1-13).
                    if (!vm.listRows.length && vm.listTotal > 0 && vm.listOffset > 0) {
                        var lastOffset = Math.floor((vm.listTotal - 1) / vm.listLimit) * vm.listLimit;
                        return vm.loadListPage(lastOffset);
                    }
                    vm.restoreSelectionByUid(keepUids);
                })
                .catch(function(err) {
                    vm.variables_loading = false;
                    vm.listRows = [];
                    vm.listTotal = 0;
                    vm.restoreSelectionByUid([]);
                    vm.reportListLoadError(err);
                });
        },
        selectedUids: function() {
            var vm = this;
            return (vm.edit_items || []).map(function(i) {
                return vm.variables[i] && vm.variables[i].uid ? Number(vm.variables[i].uid) : null;
            }).filter(function(uid) { return uid !== null; });
        },
        /**
         * After the list rows were replaced: select the same variables again by uid. Those
         * no longer listed drop out; with none left the editor closes (review P1-3).
         */
        restoreSelectionByUid: function(uids) {
            var vm = this;
            if (!vm.edit_items.length && !uids.length) {
                return;
            }
            var at = {};
            vm.variables.forEach(function(row, index) {
                if (row && row.uid) {
                    at[Number(row.uid)] = index;
                }
            });
            var items = [];
            uids.forEach(function(uid) {
                if (at[uid] !== undefined) {
                    items.push(at[uid]);
                }
            });
            if (!items.length) {
                vm.edit_items = [];
                vm.page_action = 'list';
                return;
            }
            if (JSON.stringify(items) !== JSON.stringify(vm.edit_items)) {
                vm.edit_items = items;
            }
        },
        reportListLoadError: function(err) {
            var msg = this.apiErrorMessage(err, this.$t('failed') || 'Could not load variables');
            this.list_load_error = msg;
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('onFail', msg);
            }
        },
        setListPageSize: function(size) {
            if (size === 0) {
                this.listShowAll = true;
                localStorage.setItem('variables_list_page_size', '0');
            } else {
                this.listShowAll = false;
                this.listLimit = size;
                localStorage.setItem('variables_list_page_size', String(size));
            }
            this.listOffset = 0;
            this.loadListPage(0);
        },
        listGoFirstPage: function() {
            if (this.listOffset <= 0) {
                return;
            }
            this.loadListPage(0);
        },
        listGoPrevPage: function() {
            if (this.listOffset <= 0) {
                return;
            }
            this.loadListPage(Math.max(0, this.listOffset - this.listLimit));
        },
        listGoNextPage: function() {
            if (this.listOffset + this.listRows.length >= this.listTotal) {
                return;
            }
            this.loadListPage(this.listOffset + this.listLimit);
        },
        listGoLastPage: function() {
            if (this.listTotal <= 0) {
                return;
            }
            var lastOffset = Math.floor((this.listTotal - 1) / this.listLimit) * this.listLimit;
            this.loadListPage(lastOffset);
        },
        variableRankDisplay: function(index) {
            return this.listOffset + index + 1;
        },
        ensureVariablesLoaded: function() {
            var vm = this;
            if (!this.fid || !this.ProjectID) {
                return Promise.resolve();
            }
            return vm.loadListPage(0)
                .then(function() {
                    if (vm.variableSelectedCount() === 0 && vm.variables.length) {
                        vm.editVariable(0);
                    }
                    return vm.fetchDuplicateNames();
                })
                .then(function() {
                    vm.fetchColumnsDiff();
                    vm.fetchIssueCounts();
                });
        },
        fetchIssueCounts: function() {
            var vm = this;
            if (!vm.fid || !vm.ProjectID) {
                return Promise.resolve();
            }
            var token = (vm.issueCountsToken || 0) + 1;
            vm.issueCountsToken = token;
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid);
            return Promise.all([
                axios.get(url, { params: { empty_label: 1, limit: 1, offset: 0 } }),
                axios.get(url, { params: { stale: 1, limit: 1, offset: 0 } }),
                axios.get(url, { params: { frequency_issue: 1, limit: 1, offset: 0 } })
            ]).then(function(responses) {
                if (token !== vm.issueCountsToken) {
                    return;
                }
                vm.issueCounts = {
                    empty_label: responses[0].data && responses[0].data.total ? Number(responses[0].data.total) : 0,
                    stale: responses[1].data && responses[1].data.total ? Number(responses[1].data.total) : 0,
                    frequency_issue: responses[2].data && responses[2].data.total ? Number(responses[2].data.total) : 0
                };
            }).catch(function() {
                if (token !== vm.issueCountsToken) {
                    return;
                }
                vm.issueCounts = { empty_label: 0, stale: 0, frequency_issue: 0 };
            });
        },
        fetchColumnsDiff: function() {
            var vm = this;
            if (!this.fid || !this.ProjectID) {
                return;
            }
            vm.columns_diff_loading = true;
            vm.columns_diff = null;
            vm.invalid_names = [];
            var base = CI.base_url + '/api/datafiles/';
            var sid = vm.ProjectID;
            var fid = encodeURIComponent(vm.fid);
            Promise.all([
                axios.get(base + 'columns_diff/' + sid + '/' + fid),
                axios.get(base + 'invalid_variable_names/' + sid + '/' + fid)
            ])
                .then(function(responses) {
                    vm.columns_diff_loading = false;
                    if (responses[0].data && responses[0].data.status === 'success') {
                        vm.columns_diff = responses[0].data.columns_diff || null;
                    }
                    if (responses[1].data && responses[1].data.status === 'success') {
                        vm.invalid_names = responses[1].data.invalid_names || [];
                    }
                })
                .catch(function(err) {
                    vm.columns_diff_loading = false;
                    vm.columns_diff = null;
                    vm.invalid_names = [];
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', vm.apiErrorMessage(err, vm.$t('failed') || 'Could not check data-file columns'));
                    }
                });
        },
        clearVariableSearch: function(){
            this.variable_search='';
        },
        isListFilterOn: function(key, value) {
            var current = this.list_filters[key];
            if (current === null || current === undefined) {
                return false;
            }
            return String(current) === String(value);
        },
        toggleListFilter: function(key, value) {
            var next = this.isListFilterOn(key, value) ? null : value;
            this.setListFilters(Object.assign({}, this.list_filters, { [key]: next }));
        },
        clearListFilters: function() {
            this.setListFilters(this.emptyListFilters());
        },
        emptyListFilters: function() {
            var out = {};
            Object.keys(this.list_filters).forEach(function(key) { out[key] = null; });
            return out;
        },
        /**
         * Replace the filters and reload from the first page (debounced with search, so
         * several quick clicks make one request). loadListPage saves pending edits first and
         * keeps selected variables that still match.
         */
        setListFilters: function(filters) {
            if (JSON.stringify(filters) === JSON.stringify(this.list_filters)) {
                return;
            }
            this.list_filters = filters;
            if (this.onVariableSearchDebounced) {
                this.onVariableSearchDebounced();
            }
        },
        goToVariablesValidation: function() {
            if (!this.fid) {
                return;
            }
            this.$router.push('/variables-validation/' + this.fid);
        },
        onHeaderIssueClick: function(issue) {
            if (!issue) {
                return;
            }
            if (issue.filterKey) {
                this.toggleListFilter(issue.filterKey, 1);
                return;
            }
            if (issue.action === 'validation') {
                this.goToVariablesValidation();
            }
        },
        onSpreadMetadataFromMenu: function() {
            if (!this.edit_items.length) {
                return;
            }
            this.showSpreadMetadataDialog = true;
        },
        reloadVariablesAfterBatchSumStats: function(){
            var vm = this;
            if (!vm.fid || !vm.ProjectID) return;
            vm.loadListPage(vm.listOffset);
        },
        scrollToVariableBottom: function(){            
            document.getElementById('variables-table').scrollTop= document.getElementById('variables-table').scrollHeight;
        },
        /**
         * Scroll the grid only when the row is not already visible (avoids jump on every click).
         */
        scrollToVariableRow: function(idx) {
            var id = (idx !== undefined && idx !== null) ? idx : this.edit_items[0];
            if (id === undefined || id === null) {
                return;
            }
            var rowsEl = document.getElementById('variables-rows');
            var rowEl = document.getElementById('v-' + id);
            if (!rowsEl || !rowEl) {
                return;
            }
            var padding = 8;
            var containerRect = rowsEl.getBoundingClientRect();
            var rowRect = rowEl.getBoundingClientRect();
            if (rowRect.top >= containerRect.top + padding
                && rowRect.bottom <= containerRect.bottom - padding) {
                return;
            }
            if (rowRect.top < containerRect.top) {
                rowsEl.scrollTop += rowRect.top - containerRect.top - padding;
            } else if (rowRect.bottom > containerRect.bottom) {
                rowsEl.scrollTop += rowRect.bottom - containerRect.bottom + padding;
            }
        },
        varNavigatePrev: function() {
            if (!this.varNavigatePrevEnabled) {
                return;
            }
            this.varNavigateStep('prev');
        },
        varNavigateNext: function() {
            if (!this.varNavigateNextEnabled) {
                return;
            }
            this.varNavigateStep('next');
        },
        /** Previous/next within the currently loaded grid page only. */
        varNavigateStep: function(direction) {
            if (this.edit_items.length !== 1) {
                return;
            }
            var vm = this;
            var lastIdx = this.variables.length - 1;
            var idx = this.edit_items[0];
            var newIdx = null;
            if (direction === 'prev' && idx > 0) {
                newIdx = idx - 1;
            } else if (direction === 'next' && idx < lastIdx) {
                newIdx = idx + 1;
            }
            if (newIdx === null) {
                // Past the page edge: load the neighbouring page and open its last / first
                // variable (review P1-13).
                if (direction === 'prev' && this.listHasPrevPage) {
                    this.loadListPage(Math.max(0, this.listOffset - this.listLimit)).then(function() {
                        if (vm.variables.length) {
                            vm.editVariable(vm.variables.length - 1);
                            vm.scrollToVariableBottom();
                        }
                    });
                } else if (direction === 'next' && this.listHasNextPage) {
                    this.loadListPage(this.listOffset + this.listLimit).then(function() {
                        if (vm.variables.length) {
                            vm.editVariable(0);
                        }
                    });
                }
                return;
            }
            this.is_navigating = true;
            this.editVariable(newIdx);
        },
        onVariableNameFocus: function(index) {
            this.editingNameIndex = index;
            this.editingNameOld = this.variables[index] && this.variables[index].name ? String(this.variables[index].name) : '';
        },
        validateVariableNameForRename: function(name) {
            var n = (name && String(name).trim()) || '';
            if (n === '') return { valid: false, message: this.$t('var_name_required') };
            if (n.length > 32) return { valid: false, message: this.$t('var_name_too_long') };
            if (!/^[a-zA-Z]/.test(n)) return { valid: false, message: this.$t('var_name_start_letter') };
            if (!/^[a-zA-Z0-9_]+$/.test(n)) return { valid: false, message: this.$t('var_name_chars') };
            return { valid: true, message: '' };
        },
        onVariableNameBlur: function(index) {
            var vm = this;
            var variable = vm.variables[index];
            if (!variable) return;
            var newName = (variable.name && String(variable.name).trim()) || '';
            if (vm.editingNameIndex !== index) return;
            vm.editingNameIndex = -1;
            if (newName === vm.editingNameOld) return;
            if (!vm.editingNameOld) return;
            var validation = vm.validateVariableNameForRename(newName);
            if (!validation.valid) {
                variable.name = vm.editingNameOld;
                vm.renameErrorMessage = validation.message;
                vm.renameErrorDialog = true;
                return;
            }
            variable.name = newName;
            var renameUrl = CI.base_url + '/api/variables/rename/' + vm.dataset_id + '/' + encodeURIComponent(vm.fid);
            axios.post(renameUrl, { renames: [{ old_name: vm.editingNameOld, new_name: newName }] })
                .then(function (response) {
                    var data = response.data || {};
                    var errors = Array.isArray(data.errors) ? data.errors : [];
                    if (errors.length) {
                        var errMsg = errors[0].message || (vm.$t('rename_failed') || 'Failed to rename variable.');
                        variable.name = vm.editingNameOld;
                        vm.renameErrorMessage = errMsg;
                        vm.renameErrorDialog = true;
                        return;
                    }
                    var applied = Array.isArray(data.applied) ? data.applied : [];
                    if (!applied.length) {
                        variable.name = vm.editingNameOld;
                        vm.renameErrorMessage = vm.$t('rename_failed') || 'Failed to rename variable.';
                        vm.renameErrorDialog = true;
                        return;
                    }
                    EventBus.$emit('onSuccess', vm.$t('variable_renamed') || 'Variable renamed.');
                    if (vm.edit_items.length === 1 && vm.edit_items[0] === index) {
                        vm.variable_copy = _.cloneDeep(vm.variables[index]);
                    }
                    if (variable.uid) {
                        vm.patchListRow(variable.uid, { name: newName });
                    }
                    vm.fetchDuplicateNames();
                    vm.fetchIssueCounts();
                })
                .catch(function (error) {
                    var msg = (error.response && error.response.data && error.response.data.message)
                        ? error.response.data.message
                        : (vm.$t('rename_failed') || 'Failed to rename variable.');
                    variable.name = vm.editingNameOld;
                    vm.renameErrorMessage = msg;
                    vm.renameErrorDialog = true;
                });
        },
        changeCase: function()
        {
            var vm = this;
            vm.changeCaseUpdateStatus = vm.$t('change_case_applying');

            var url = CI.base_url + "/api/variables/change_case/" + vm.ProjectID + "/" + vm.fid;
            var body = {
                case_type: vm.changeCaseType,
                fields: vm.changeCaseFields
            };

            axios.post(url, body)
                .then(function (response) {
                    var updated = response.data && response.data.updated !== undefined ? response.data.updated : 0;
                    return vm.reloadDataFileVariables()
                        .then(function () {
                            var msg = updated
                                ? vm.$t('change_case_applied_count', { count: updated })
                                : vm.$t('change_case_applied');
                            EventBus.$emit("onSuccess", msg);
                            vm.changeCaseUpdateStatus = "";
                            vm.changeCaseDialog = false;
                        })
                        .catch(function () {
                            EventBus.$emit("onFail", vm.$t('change_case_refresh_failed'));
                            vm.changeCaseUpdateStatus = "";
                            vm.changeCaseDialog = false;
                        });
                })
                .catch(function (error) {
                    var msg = (error.response && error.response.data && error.response.data.message)
                        ? error.response.data.message
                        : vm.$t('change_case_failed');
                    EventBus.$emit("onFail", msg);
                    vm.changeCaseUpdateStatus = "";
                });
        },
        /**
         * Tab / keyboard focus into grid cells should open the variable like a row click.
         */
        onVariableRowFocusIn: function(event, index) {
            if (!event || !event.target) {
                return;
            }
            if (event.target.closest && event.target.closest('.var-row-select-toggle')) {
                return;
            }
            if (event.target.closest && event.target.closest('.handle')) {
                return;
            }
            var tag = event.target.tagName ? event.target.tagName.toLowerCase() : '';
            if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
                return;
            }
            this.editVariable(index);
        },
        onVariableRowClick: function(event, index) {
            if (event && event.target && event.target.closest && event.target.closest('.var-row-select-toggle')) {
                return;
            }
            if (event && event.shiftKey) {
                this.editVariableMultiple(index, 1);
                return;
            }
            if (event && (event.ctrlKey || event.metaKey || event.altKey)) {
                this.editVariableMultiple(index, 0);
                return;
            }
            this.editVariable(index);
        },
        editVariableMultiple: function(index,isShift=0)
        {
            this.flushPendingVariableSave();
            if (isShift==1){
                var start=this.getSelectionLastVariableIndex;
                var end=index;
                if (start === undefined || start === null || this.edit_items.length < 1) {
                    start = index;
                }

                if (start>end){
                    start=index;
                    end=this.getSelectionLastVariableIndex;
                }

                for(var i=start;i<=end;i++){
                    this.edit_items.push(i);
                }

                //remove duplicates
                this.edit_items = [...new Set(this.edit_items)];
            }else{
                if (!this.isVariableSelected(index)){
                    this.edit_items.push(index);                
                }else{
                    if (this.edit_items.length>1){
                        this.removeVariableFromSelection(index);
                    }
                }
            }
            if(this.edit_items.length>1){
                this.page_action="edit";
                this.has_clicked_edit=true;
                this.initializeMultiVariable();
            }
        },
        removeVariableFromSelection: function(item_idx)
        {
            const item = this.edit_items.indexOf(item_idx);
            if (item > -1) {
                this.edit_items.splice(item, 1);
            }
        },
        isVariableSelected: function(index)
        {
            // O(1) via selectedIndexSet (edit_items.includes per row was O(n·m) — P1-15).
            return !!this.selectedIndexSet[index];
        },
        /** Tiny control in the V column — add/remove from selection without modifier keys. */
        toggleVariableSelection: function(index) {
            var vm = this;
            if (vm.isVariableSelected(index)) {
                vm.removeVariableFromSelection(index);
                if (vm.edit_items.length === 0) {
                    vm.exitEditMode();
                } else if (vm.edit_items.length === 1) {
                    vm.editVariable(vm.edit_items[0]);
                } else {
                    vm.page_action = 'edit';
                    vm.has_clicked_edit = true;
                    vm.initializeMultiVariable();
                }
                return;
            }
            if (vm.edit_items.length === 0) {
                vm.editVariable(index);
                return;
            }
            vm.edit_items.push(index);
            vm.edit_items = [...new Set(vm.edit_items)];
            vm.page_action = 'edit';
            vm.has_clicked_edit = true;
            vm.initializeMultiVariable();
        },
        editVariable:function(index)
        {
            var vm = this;
            var row = this.variables[index];
            if (!row) {
                return;
            }
            if (vm.page_action === 'edit'
                && vm.edit_items.length === 1
                && vm.edit_items[0] === index) {
                return;
            }
            // A click on a cell with an input also fires focusin: open each row once.
            if (vm.opening_index === index) {
                return;
            }
            // Save what is pending for the variable being left; do not drop it (P1-10).
            vm.flushPendingVariableSave();
            this.exitEditMode();
            this.is_navigating = true;
            var token = ++vm.navigation_token;
            vm.opening_index = index;

            var openEditor = function() {
                if (token !== vm.navigation_token) {
                    return; // a later click won
                }
                vm.$nextTick().then(function() {
                    vm.page_action="edit";
                    vm.has_clicked_edit=true;
                    vm.edit_items=[index];
                    vm.normalizeVariableForEdit(vm.variables[index]);
                    return vm.$nextTick();
                }).then(function() {
                    return vm.$nextTick();
                }).then(function() {
                    vm.setVariableEditBaseline(index);
                    vm.scrollToVariableRow(index);
                    if (vm.editOpenTimer) {
                        clearTimeout(vm.editOpenTimer);
                    }
                    vm.editOpenTimer = setTimeout(function() {
                        vm.editOpenTimer = null;
                        if (token !== vm.navigation_token) {
                            return;
                        }
                        vm.has_clicked_edit=false;
                        vm.is_navigating=false;
                        vm.opening_index = null;
                        // Changes made while the editor was opening were ignored by
                        // onVariableDocumentationChanged; save them now (P1-10).
                        if (vm.edit_items.length === 1 && vm.edit_items[0] === index
                            && vm.variableHasDocumentationChanges(index)) {
                            vm.onVariableDocumentationChanged();
                        }
                    }, 150);
                });
            };

            // Refetch on click so the open variable matches the server (multi-editor projects).
            if (row.uid) {
                this.$store.commit('variable_values_clear');
                axios.get(CI.base_url + '/api/variables/single/' + vm.ProjectID, {
                    params: {uid: row.uid, include: 'categories,frequencies', limit: 500, freq_limit: 50}
                })
                    .then(function (response) {
                        if (token !== vm.navigation_token) {
                            return; // reply for an earlier click; a later one is in flight
                        }
                        var data = response.data || {};
                        if (data.variable) {
                            var detail = data.variable;
                            // Older single payloads nested docs under metadata; flatten if needed.
                            if (detail.metadata && typeof detail.metadata === 'object') {
                                var meta = detail.metadata;
                                delete detail.metadata;
                                detail = Object.assign({}, detail, meta, {
                                    name: detail.name || meta.name,
                                    labl: detail.labl != null ? detail.labl : meta.labl,
                                    uid: detail.uid,
                                    fid: detail.fid
                                });
                            }
                            detail._detail_loaded = true;
                            vm.patchListRow(row.uid, detail);
                            vm.$store.commit('variable_values_set', {
                                uid: row.uid,
                                categories: data.categories || null,
                                frequencies: data.frequencies || null
                            });
                        }
                        openEditor();
                    })
                    .catch(function (error) {
                        if (token !== vm.navigation_token) {
                            return;
                        }
                        vm.is_navigating = false;
                        vm.has_clicked_edit = false;
                        vm.opening_index = null;
                        if (typeof EventBus !== 'undefined') {
                            EventBus.$emit('onFail', vm.apiErrorMessage(error, vm.$t('failed') || 'Could not load variable'));
                        }
                    });
                return;
            }

            openEditor();
        },
        addVariable:function()
        {
            var vm = this;
            this.variable_search="";
            // The new variable must be in the list it is opened from.
            this.list_filters = this.emptyListFilters();
            this.page_action="edit";

            var url = CI.base_url + '/api/variables/' + vm.dataset_id;

            var runCreate = function() {
                // The server picks a free name (name_auto) and the vid (review P1-13).
                var base = vm.proposeNewVariableName({});
                var new_var = {
                    sid: vm.dataset_id,
                    file_id: vm.fid,
                    fid: vm.fid,
                    name: base,
                    name_auto: 1,
                    labl_auto: 1,
                    var_format: { type: '' },
                    var_catgry: []
                };

                return axios.post(url, new_var).then(function (response) {
                    if (response.status !== 200 && response.status !== 201) {
                        throw new Error('Unexpected HTTP ' + response.status);
                    }
                    var variable = response.data && response.data.variable;
                    if (!variable || !variable.uid) {
                        throw new Error('Create succeeded but response had no variable.uid');
                    }
                    var targetOffset = vm.listShowAll ? 0 : Math.max(0, Math.floor(vm.listTotal / vm.listLimit) * vm.listLimit);
                    return vm.loadListPage(targetOffset).then(function() {
                        var newIdx = vm.getVariableIndexByUID(variable.uid);
                        if (newIdx < 0 && vm.variables.length) {
                            newIdx = vm.variables.length - 1;
                        }
                        if (newIdx >= 0) {
                            vm.editVariable(newIdx);
                            vm.scrollToVariableBottom();
                        }
                        return vm.fetchDuplicateNames();
                    }).then(function() {
                        vm.fetchIssueCounts();
                    });
                });
            };

            runCreate()
                .catch(function (error) {
                    console.log('error creating variable', error);
                    EventBus.$emit('onFail', vm.apiErrorMessage(error, vm.$t('failed') || 'Failed to create variable'));
                });
        },
        /** True when var_wgt_id refers to a real variable UID (not 0 / "0" / empty). */
        variableHasValidWeightId: function(v) {
            if (v === undefined || v === null || v === '') {
                return false;
            }
            var n = Number(v);
            return !isNaN(n) && n > 0;
        },
        /**
         * Run a debounced save now instead of dropping it (review P1-10): called before the
         * selection changes, so the save still targets the variable(s) being left. Returns
         * the save's promise so a caller can wait for it (refresh statistics does).
         */
        flushPendingVariableSave: function() {
            if (this.saveVariableDebounced) {
                return this.saveVariableDebounced.flush();
            }
        },
        defaultSumStatsOptions: function() {
            return {
                wgt: true,
                freq: true,
                missing: true,
                vald: true,
                invd: true,
                min: true,
                max: true,
                mean: true,
                mean_wgt: true,
                stdev: true,
                stdev_wgt: true
            };
        },
        /**
         * Client-side defaults for the variable editor (matches variable-edit / variable-info).
         * Call before snapshotting variable_copy so navigation does not look like user edits.
         */
        normalizeVariableForEdit: function(variable_) {
            if (!variable_ || typeof variable_ !== 'object') {
                return;
            }
            if (variable_.var_concept === undefined) {
                Vue.set(variable_, 'var_concept', [{}]);
            }
            if (!variable_.var_valrng) {
                Vue.set(variable_, 'var_valrng', {
                    range: { min: null, max: null }
                });
            }
            if (!variable_.var_invalrng) {
                Vue.set(variable_, 'var_invalrng', { values: [] });
            }
            if (!variable_.var_format) {
                Vue.set(variable_, 'var_format', { type: '' });
            } else if (!variable_.var_format.type) {
                Vue.set(variable_.var_format, 'type', '');
            }
            var _wid = variable_.var_wgt_id;
            if (_wid === 0 || _wid === '0' || _wid === null || _wid === undefined || _wid === '' || !(Number(_wid) > 0)) {
                Vue.set(variable_, 'var_wgt_id', '');
            }
            if (variable_.var_wgt && Array.isArray(variable_.var_wgt_id)) {
                Vue.set(variable_, 'var_wgt_id', variable_.var_wgt_id[0]);
            }
            var defaultOptions = this.defaultSumStatsOptions();
            if (!variable_.sum_stats_options) {
                Vue.set(variable_, 'sum_stats_options', JSON.parse(JSON.stringify(defaultOptions)));
            } else {
                for (var key in defaultOptions) {
                    if (!Object.prototype.hasOwnProperty.call(variable_.sum_stats_options, key)) {
                        Vue.set(variable_.sum_stats_options, key, defaultOptions[key]);
                    }
                }
            }
            this.sanitizeVariableWeightFields(variable_);
        },
        setVariableEditBaseline: function(index) {
            var variable_ = this.variables[index];
            if (!variable_) {
                return;
            }
            this.normalizeVariableForEdit(variable_);
            this.variable_copy = _.cloneDeep(variable_);
        },
        variableHasDocumentationChanges: function(index) {
            if (index === undefined || index === null) {
                if (this.edit_items.length !== 1) {
                    return false;
                }
                index = this.edit_items[0];
            }
            var variable_ = this.variables[index];
            if (!variable_ || this.isCompactListRow(variable_)) {
                return false;
            }
            if (!this.variable_copy || !this.variable_copy.uid
                || Number(this.variable_copy.uid) !== Number(variable_.uid)) {
                return false;
            }
            var working = _.cloneDeep(variable_);
            this.sanitizeVariableWeightFields(working);
            var patch = this.buildDocumentationPatch(working, this.variable_copy);
            return this.documentationPatchHasChanges(patch, this.variable_copy);
        },
        /** Remove invalid weight refs; character variables may never reference a weight. */
        sanitizeVariableWeightFields: function(variable_) {
            var vf = variable_.var_format;
            if (vf && vf.type === 'character') {
                if (Object.prototype.hasOwnProperty.call(variable_, 'var_wgt_id')) {
                    Vue.delete(variable_, 'var_wgt_id');
                }
                return;
            }
            if (!this.variableHasValidWeightId(variable_.var_wgt_id)) {
                if (Object.prototype.hasOwnProperty.call(variable_, 'var_wgt_id')) {
                    Vue.delete(variable_, 'var_wgt_id');
                }
            }
        },
        /**
         * Apply multi-select field edits onto one variable object (mutates in place).
         * Returns true when something changed.
         */
        /**
         * Fields the user changed in the multi-edit form since initializeMultiVariable, with
         * the value to send. For sum_stats_options only the changed option keys (the
         * server merges them), so options the user did not touch keep each variable's own
         * value (review P1-2). Null that was already null at init means "mixed / unknown"
         * and is not sent. A field the user cleared (deleted the text, or the clear icon,
         * which sets null) is sent as empty so the value is removed from every selected
         * variable.
         */
        multiChangedFields: function()
        {
            var changes = {};
            var initial = this.variableMultipleInitial || {};
            for (var k = 0; k < this.variableMultipleUpdateFields.length; k++) {
                var field = this.variableMultipleUpdateFields[k];
                var cur = this.variableMultiple[field];
                if (cur === undefined) {
                    continue;
                }
                if (cur === null) {
                    var was = initial[field];
                    if (was === null || was === undefined || field === 'sum_stats_options') {
                        continue;
                    }
                    var empty = Array.isArray(was) ? [] : '';
                    if (JSON.stringify(was) !== JSON.stringify(empty)) {
                        changes[field] = empty;
                    }
                    continue;
                }
                if (field === 'sum_stats_options') {
                    var before = initial.sum_stats_options || {};
                    var opts = {};
                    Object.keys(cur).forEach(function (key) {
                        if (cur[key] !== null && cur[key] !== undefined && cur[key] !== before[key]) {
                            opts[key] = cur[key];
                        }
                    });
                    if (Object.keys(opts).length) {
                        changes.sum_stats_options = opts;
                    }
                    continue;
                }
                if (JSON.stringify(cur) !== JSON.stringify(initial[field])) {
                    changes[field] = cur;
                }
            }
            return changes;
        },
        saveMultiSelectedVariables: function()
        {
            if (this.edit_items.length <= 1) {
                return;
            }

            var vm = this;
            var changes = vm.multiChangedFields();
            var fields = Object.keys(changes);
            if (!fields.length) {
                return;
            }
            var items = [];
            var names = {};
            for (var i = 0; i < vm.edit_items.length; i++) {
                var variable_ = vm.variables[vm.edit_items[i]];
                if (!variable_ || !variable_.uid) {
                    continue;
                }
                var is_character = (variable_.var_format && variable_.var_format.type === 'character')
                    || variable_.field_dtype === 'character';
                var patch = { uid: variable_.uid, name: variable_.name, fid: variable_.fid || variable_.file_id };
                var sent = 0;
                fields.forEach(function (field_name) {
                    if ((field_name === 'var_wgt' || field_name === 'var_wgt_id') && is_character) {
                        return;
                    }
                    var value = changes[field_name];
                    if (field_name === 'var_wgt_id' && !vm.variableHasValidWeightId(value)) {
                        value = 0;
                    }
                    patch[field_name] = JSON.parse(JSON.stringify(value));
                    sent++;
                    // Keep the loaded row in step for the UI (options merge into its own).
                    if (field_name === 'sum_stats_options') {
                        Vue.set(variable_, 'sum_stats_options', Object.assign({}, variable_.sum_stats_options || {}, value));
                    } else {
                        Vue.set(variable_, field_name, JSON.parse(JSON.stringify(value)));
                    }
                });
                if (sent) {
                    items.push(patch);
                    names[variable_.uid] = variable_.name;
                }
            }
            if (!items.length) {
                return;
            }
            // What was sent is the new baseline: later debounced saves send only new edits.
            // A cleared field is recorded as the empty value sent (not the form's null), so
            // typing and clearing it again is still seen as a change.
            var baseline = JSON.parse(JSON.stringify(vm.variableMultiple));
            fields.forEach(function (field_name) {
                if (field_name !== 'sum_stats_options') {
                    baseline[field_name] = JSON.parse(JSON.stringify(changes[field_name]));
                }
            });
            vm.variableMultipleInitial = baseline;
            return axios.post(CI.base_url + '/api/variables/' + vm.dataset_id + '/batch', { items: items })
                .then(function (response) {
                    // 200 with per-row errors: report them, not success (review P1-5).
                    var errors = (response.data && response.data.errors) ? response.data.errors : [];
                    if (errors.length) {
                        var detail = errors.slice(0, 3).map(function (e) {
                            return (names[e.uid] || e.uid) + ': ' + e.message;
                        }).join('; ');
                        EventBus.$emit('onFail', vm.$t('variables_saved_with_errors', {
                            saved: (response.data && response.data.count) || 0,
                            failed: errors.length,
                            details: detail
                        }));
                        return;
                    }
                    EventBus.$emit('onSuccess', vm.$t('variables_saved'));
                    vm.fetchIssueCounts();
                })
                .catch(function (error) {
                    console.log(error);
                    EventBus.$emit('onFail', vm.apiErrorMessage(error, vm.$t('failed') || 'Failed to save variables'));
                });
        },
        /**
         * Explicit documentation save (§10). Called from variable-edit, variable-info, grid labl blur.
         */
        onVariableDocumentationChanged: function() {
            if (this.page_action !== 'edit') {
                return;
            }
            if (this.has_clicked_edit) {
                return;
            }
            if (this.is_initializing_multi) {
                return;
            }
            if (this.is_navigating) {
                return;
            }
            if (this.variableSelectedCount() > 1) {
                if (this.hasMultiVariableDataChanged(this.variableMultiple)) {
                    this.saveVariableDebounce();
                }
                return;
            }
            var data = this.activeVariable;
            if (!data || this.isCompactListRow(data)) {
                return;
            }
            if (!this.variableHasDocumentationChanges(this.edit_items[0])) {
                return;
            }
            this.saveVariableDebounce(data);
        },
        onVariableLablBlur: function(index) {
            if (this.page_action !== 'edit') {
                return;
            }
            if (this.is_navigating) {
                return;
            }
            if (this.edit_items.length === 1 && this.edit_items[0] === index) {
                if (!this.variableHasDocumentationChanges(index)) {
                    return;
                }
                this.onVariableDocumentationChanged();
            }
        },
        // Debounced per instance (created()): a debounced function declared as a Vue method
        // is bound by Vue and loses lodash's flush / cancel, so a pending save could not be
        // flushed before the selection changed and was then dropped (review P1-10).
        saveVariableDebounce: function(data) {
            this.saveVariableDebounced(data);
        },
        saveVariableNow: function(data) {
            if (this.edit_items.length > 1) {
                return this.saveMultiSelectedVariables();
            }
            var payload = data;
            if (!payload && this.edit_items.length === 1) {
                payload = this.variables[this.edit_items[0]];
            }
            return this.saveVariable(payload);
        },
        saveVariable: function(data){///_.debounce(function(data) {
            vm=this;
            if (this.isCompactListRow(data)) {
                return;
            }
            if (this.edit_items.length === 1) {
                var current = this.variables[this.edit_items[0]];
                if (current && data && data.uid && current.uid
                    && Number(data.uid) !== Number(current.uid)) {
                    return;
                }
            }
            if (data && typeof data === 'object') {
                vm.sanitizeVariableWeightFields(data);
            }
            var payload = vm.buildDocumentationPatch(data, vm.variable_copy);
            // Category paging/edits mutate client-only fields that are skipped in the
            // patch. Do not POST (or toast) when nothing documentation-related changed.
            if (!vm.documentationPatchHasChanges(payload, vm.variable_copy)) {
                return;
            }
            if (!payload.uid) {
                return;
            }
            let url=CI.base_url + '/api/variables/'+vm.dataset_id+'/'+payload.uid;
            // Baseline after the save = what was sent, not what is on screen when the reply
            // comes: edits made meanwhile must still count as changes (review P1-10).
            var sent_snapshot = (vm.edit_items.length === 1) ? _.cloneDeep(vm.variables[vm.edit_items[0]]) : null;
            return axios.patch(url, payload)
            .then(function (response) {
                EventBus.$emit('onSuccess', vm.$t('variable_saved'));
                // Update variable_copy only after successful save
                if (vm.edit_items.length === 1 && sent_snapshot
                    && Number(sent_snapshot.uid) === Number(vm.variables[vm.edit_items[0]] && vm.variables[vm.edit_items[0]].uid)) {
                    vm.variable_copy = sent_snapshot;
                    if (data && data.uid) {
                        vm.patchListRow(data.uid, data);
                    }
                }
                vm.fetchIssueCounts();
            })
            .catch(function (error) {
                console.log(error);
                EventBus.$emit('onFail', vm.apiErrorMessage(error, vm.$t('failed') || 'Failed to save variable'));
            });
        }
        //}, 100)
        ,
        /**
         * Migrated projects: send identity + changed documentation keys only.
         * Never send var_catgry / var_sumstat (server ignores them; keep the request small).
         */
        buildDocumentationPatch: function(current, original) {
            var skip = {
                var_catgry: true,
                var_catgry_labels: true,
                var_sumstat: true,
                var_valrng: true,
                categories_source: true,
                metadata: true,
                update_required: true,
                is_stale: true,
                category_count: true,
                frequency_count: true,
                frequencies_skipped_reason: true,
                distinct_value_count: true,
                labelled_value_count: true,
                _detail_loaded: true,
                sort_order: true
            };
            var patch = {
                uid: current.uid,
                fid: current.fid || current.file_id,
                file_id: current.fid || current.file_id,
                vid: current.vid,
                name: current.name
            };
            if (!current || !original) {
                return patch;
            }
            Object.keys(current).forEach(function(key) {
                if (skip[key] || Object.prototype.hasOwnProperty.call(patch, key)) {
                    return;
                }
                if (JSON.stringify(current[key]) !== JSON.stringify(original[key])) {
                    patch[key] = current[key];
                }
            });
            // Explicit clears for weight when removed
            if (Object.prototype.hasOwnProperty.call(original, 'var_wgt_id') && !Object.prototype.hasOwnProperty.call(current, 'var_wgt_id')) {
                patch.var_wgt_id = 0;
            }
            return patch;
        },
        /**
         * True when the migrated documentation patch carries something beyond identity.
         * Category list fields are skipped on purpose — they save through PATCH categories.
         */
        documentationPatchHasChanges: function(patch, original) {
            if (!patch || typeof patch !== 'object') {
                return false;
            }
            var skip = {uid: true, fid: true, file_id: true, vid: true};
            return Object.keys(patch).some(function(key) {
                if (skip[key]) {
                    return false;
                }
                if (key === 'name') {
                    return !!(original && patch.name !== original.name);
                }
                return true;
            });
        },
        exitEditMode: function()
        {
            // edit_items[0] can be 0 (first row): test the length (review P1-4).
            if (!this.edit_items.length){
                return;
            }

            this.flushPendingVariableSave();
            this.page_action="list";
            this.edit_items=[];
        },
        hasMultiVariableDataChanged: function(val) {
            // Changed since the form was initialised (not since the template: template
            // defaults are not the selected variables' values, review P1-2).
            return Object.keys(this.multiChangedFields()).length > 0;
        },        
        deleteVariable: async function()
        {
            const confirmed = await PageConfirm.ask({
                title: this.$t('delete_selection'),
                message: this.$t('confirm_delete_variables'),
                confirmLabel: this.$t('delete'),
                danger: true
            });
            if (!confirmed){
                return;
            }

            let vm=this;
            let url=CI.base_url + '/api/variables/delete/'+vm.ProjectID;
            let var_uid_list=[];

            this.edit_items.forEach((item) => {
                var_uid_list.push(this.variables[item].uid);
            });

            //delete variables
            axios.post(url, 
                {
                    "uid": var_uid_list
                }
            )
            .then(function (response) {
                var prevIdx = vm.edit_items.length ? Math.min.apply(null, vm.edit_items) : 0;
                vm.edit_items = [];
                vm.loadListPage(vm.listOffset).then(function() {
                    vm.fetchDuplicateNames();
                    vm.fetchIssueCounts();
                    vm.fetchColumnsDiff();
                    if (!vm.variables.length) {
                        return;
                    }
                    var newIdx = Math.min(prevIdx, vm.variables.length - 1);
                    vm.editVariable(newIdx);
                });
            })
            .catch(function (error) {
                if (error.response && error.response.data && error.response.data.message){
                    EventBus.$emit('onFail', vm.$t("error_deleting_variables") + ": " + error.response.data.message);
                }else{
                    EventBus.$emit('onFail', vm.$t("error_deleting_variables"));
                }
                console.log("error deleting variables",error);
            });
        },
        
        variableSelectedCount: function()
        {
            return this.edit_items.length;
        },        //on selection of multiple variables
        initializeMultiVariable: function(){
            this.is_initializing_multi = true;
            
            this.variableMultiple=JSON.parse(JSON.stringify(this.variableMultipleTemplate));

            //initialize variableMultiple using the first variable from the selection
            let fields=Object.keys(this.variableMultipleTemplate);
            let first_variable=this.selectedVariables[0];            

            //loop through editable properties
            // fill values from the first variable
            for(i=0;i<fields.length;i++){

                let field=fields[i];
                if (field === 'var_wgt_id') {
                    let wid = first_variable.var_wgt_id;
                    if (wid !== undefined && wid !== null && wid !== '' && Number(wid) > 0) {
                        this.variableMultiple.var_wgt_id = wid;
                    }
                    continue;
                }
                if (field === 'var_wgt') {
                    let vw = first_variable.var_wgt;
                    this.variableMultiple.var_wgt = (vw === 1 || vw === true || vw === '1');
                    continue;
                }
                //check if property is set for the first variable
                if (first_variable[field]){
                    if (field === "sum_stats_options") {
                        // Deep copy sum_stats_options to avoid reference issues
                        if (first_variable[field]) {
                            this.variableMultiple[field] = JSON.parse(JSON.stringify(first_variable[field]));
                        } else {
                            // If first variable doesn't have sum_stats_options, use template
                            this.variableMultiple[field] = JSON.parse(JSON.stringify(this.variableMultipleTemplate[field]));
                        }
                    } else {
                        // Copy lists so edits don't change the first variable directly
                        this.variableMultiple[field] = _.cloneDeep(first_variable[field]);
                    }
                }        
            }

            let sum_stats_props=Object.keys(this.variableMultipleTemplate.sum_stats_options);

            //loop all variables
            //compare with first_variable
            //if different, set to null
            for(i=1;i<this.selectedVariables.length;i++){
                let variable=this.selectedVariables[i];
                for(k=0;k<fields.length;k++){
                    let field=fields[k];
                    if (field=="sum_stats_options"){
                        // Check if both variables have sum_stats_options
                        if (variable[field] && this.variableMultiple[field]) {
                            for(p=0;p<sum_stats_props.length;p++){
                                let prop_name = sum_stats_props[p];
                                // Compare values, handling undefined/null cases
                                let current_val = this.variableMultiple[field][prop_name];
                                let compare_val = variable[field][prop_name];
                                
                                if (current_val !== compare_val){
                                    this.variableMultiple[field][prop_name] = null;
                                }
                            }
                        } else if (!variable[field] && this.variableMultiple[field]) {
                            // If current variable doesn't have sum_stats_options but template does, 
                            // compare with template values
                            for(p=0;p<sum_stats_props.length;p++){
                                let prop_name = sum_stats_props[p];
                                let template_val = this.variableMultipleTemplate[field][prop_name];
                                let current_val = this.variableMultiple[field][prop_name];
                                
                                if (current_val !== template_val){
                                    this.variableMultiple[field][prop_name] = null;
                                }
                            }
                        } else {
                            // If one doesn't have sum_stats_options, set to null
                            this.variableMultiple[field] = null;
                        }
                    }
                    else {
                        if (JSON.stringify(variable[field])!==JSON.stringify(this.variableMultiple[field])){
                            this.variableMultiple[field]=null;
                        }
                    }
                }
            }

            // Compact list rows carry no sum_stats_options: then nothing is known about the
            // selected variables' options, so show them as mixed (null) instead of the
            // template defaults (review P1-2).
            var any_options = this.selectedVariables.some(function (v) { return v && v.sum_stats_options; });
            if (!any_options && this.variableMultiple.sum_stats_options) {
                var unknown = {};
                Object.keys(this.variableMultiple.sum_stats_options).forEach(function (key) { unknown[key] = null; });
                this.variableMultiple.sum_stats_options = unknown;
            }
            this.variableMultipleInitial = JSON.parse(JSON.stringify(this.variableMultiple));

            // Ignore documentation-changed from the init render, then accept user edits
            // (including weight). has_clicked_edit must be cleared or multi saves never run.
            var vm = this;
            this.$nextTick(function() {
                if (vm.multiInitTimer) {
                    clearTimeout(vm.multiInitTimer);
                }
                vm.multiInitTimer = setTimeout(function() {
                    vm.multiInitTimer = null;
                    vm.is_initializing_multi = false;
                    vm.has_clicked_edit = false;
                }, 150);
            });

        },        
        variableActiveClass: function(idx,variable_name)
        {
            if (!variable_name){
                return;
            }

            let classes=[];
            variable_name=variable_name.toLowerCase().trim();

            //check for duplicate variable names
            if (this.duplicateVariableNames[variable_name]){
                classes.push('variable-name-duplicate');
            }

            if (variable_name.trim()==''){
                classes.push('variable-name-empty');
            }

            var row = this.listRows[idx];
            if (this.variableMissingLabel(row)) {
                classes.push('variable-missing-label');
            }

            if (this.isVariableSelected(idx)){
                classes.push('activeRow');
                if (this.edit_items.length==1){
                    classes.push('currentRow');
                }
            }

            return classes.join(' ');
        },        
        exportDictionaryCsv: function() {
            if (!this.fid || !this.ProjectID) {
                return;
            }
            var url = CI.base_url + '/api/variables/export_csv/' + this.ProjectID + '/' + encodeURIComponent(this.fid) + '?download=1';
            window.location.href = url;
        },
        exportVariableDocumentationCsv: function() {
            if (!this.fid || !this.ProjectID) {
                return;
            }
            var url = CI.base_url + '/api/variables/export_documentation_csv/' + this.ProjectID + '/' + encodeURIComponent(this.fid) + '?download=1&profile=full';
            window.location.href = url;
        },
        openImportVariableDocumentationDialog: function() {
            this.dialog_import_variable_documentation.show = true;
            this.dialog_import_variable_documentation.selected_file = null;
            this.dialog_import_variable_documentation.uploading = false;
            this.dialog_import_variable_documentation.message_success = '';
            this.dialog_import_variable_documentation.message_error = '';
        },
        submitImportVariableDocumentation: async function() {
            var raw = this.dialog_import_variable_documentation.selected_file;
            var file = Array.isArray(raw) ? (raw.length ? raw[0] : null) : raw;
            if (!file || !(file instanceof File)) {
                this.dialog_import_variable_documentation.message_error = this.$t("please_select_file");
                return;
            }
            let vm = this;
            let url = CI.base_url + '/api/variables/import_documentation_csv/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid) + '?profile=full';
            let formData = new FormData();
            formData.append('file', file);
            this.dialog_import_variable_documentation.uploading = true;
            this.dialog_import_variable_documentation.message_error = '';
            this.dialog_import_variable_documentation.message_success = '';
            try {
                let response = await axios.post(url, formData, {
                    headers: { 'Content-Type': 'multipart/form-data' }
                });
                if (response.data && response.data.status === 'success') {
                    this.dialog_import_variable_documentation.message_success = this.$t("import_variable_documentation_success") + ' (' + (response.data.updated || 0) + ' ' + this.$t("variables") + ')';
                    await vm.reloadDataFileVariables();
                } else {
                    this.dialog_import_variable_documentation.message_error = (response.data && response.data.message) ? response.data.message : vm.$t("failed");
                }
            } catch (error) {
                let msg = (error.response && error.response.data && error.response.data.message) ? error.response.data.message : error.message;
                if (error.response && error.response.data && error.response.data.errors && error.response.data.errors.length) {
                    let first = error.response.data.errors[0];
                    if (first && first.message) {
                        msg = first.message;
                    }
                }
                this.dialog_import_variable_documentation.message_error = vm.$t("failed") + ": " + msg;
            } finally {
                this.dialog_import_variable_documentation.uploading = false;
            }
        },
        refreshSummaryStats: async function(){

            const confirmed = await PageConfirm.ask({
                title: this.$t('refresh_stats'),
                message: this.$t('confirm_import_summary_statistics'),
                confirmLabel: this.$t('refresh_stats')
            });
            if (!confirmed){
                return;
            }

            // Persist pending edits (e.g. interval type) before stats overwrite from the server
            try {
                await this.flushPendingVariableSave();
            } catch (e) {
                console.log("saving pending edits before refresh stats failed", e);
            }

            this.summaryStatsDialog={
                show:true,
                title:this.$t("summary_stats"),
                loading_message:this.$t("processing_please_wait"),
                message_success:'',
                message_error:'',
                is_loading:true
            }

            // New poll generation; beforeDestroy / file change bumps this (P1-15).
            var pollToken = ++this.statsPollToken;
            try{
                let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueue',{file_id:this.fid});
                if (pollToken !== this.statsPollToken) {
                    return;
                }
                this.importSummaryStatisticsQueueStatusCheck(this.fid,result.data.job_id, pollToken);
            }catch(e){
                console.log("failed",e);
                if (pollToken !== this.statsPollToken) {
                    return;
                }
                this.summaryStatsDialog.is_loading=false;
                this.summaryStatsDialog.message_error=this.$t("failed_to_import_stats") + ": " + this.apiErrorMessage(e, e && e.message ? e.message : 'Request failed');
            }
        },
        importSummaryStatisticsQueueStatusCheck: async function(file_id,job_id, pollToken){
            if (pollToken === undefined || pollToken === null) {
                pollToken = this.statsPollToken;
            }
            if (pollToken !== this.statsPollToken) {
                return;
            }
            this.summaryStatsDialog.is_loading=true;
            this.summaryStatsDialog.loading_message=this.$t("processing_please_wait");
            try{
                await this.sleep(5000);
                if (pollToken !== this.statsPollToken) {
                    return;
                }
                let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueueStatusCheck',{file_id:file_id, job_id:job_id});
                if (pollToken !== this.statsPollToken) {
                    return;
                }

                if (result.data.job_status === 'failed' || result.data.job_status === 'error') {
                    const msg = result.data.message || (typeof result.data.detail === 'string' ? result.data.detail : '') || this.$t('failed');
                    this.summaryStatsDialog.is_loading = false;
                    this.summaryStatsDialog.message_error = msg;
                    return;
                }
                if (result.data.job_status!=='done'){
                    this.importSummaryStatisticsQueueStatusCheck(file_id,job_id, pollToken);
                }else if (result.data.job_status==='done'){
                    await this.reloadDataFileVariables();
                    if (pollToken !== this.statsPollToken) {
                        return;
                    }
                    this.summaryStatsDialog.is_loading=false;
                    this.summaryStatsDialog.message_success=this.$t("sum_stats_imported_success");
                }
                
            }catch(e){
                console.log("failed",e);
                if (pollToken !== this.statsPollToken) {
                    return;
                }
                this.summaryStatsDialog.is_loading=false;
                this.summaryStatsDialog.message_error=this.$t("failed") + ": " + this.apiErrorMessage(e, e && e.message ? e.message : 'Request failed');
            }
        },
        reloadDataFileVariables: async function(){
            await this.loadListPage(this.listOffset);
            await this.fetchDuplicateNames();
            this.fetchColumnsDiff();
            this.fetchIssueCounts();
            return this.listRows;
        },
        sleep: function(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },        getVariableByUID: function(uid)
        {
            let variable=null;
            this.variables.forEach((item) => {
                if (item.uid==uid){
                    variable=item;
                }
            });

            return variable;
        },
        getVariableIndexByUID: function(uid)
        {
            let idx=-1;
            this.variables.forEach((item, index) => {
                if (item.uid==uid){
                    idx=index;
                }
            });

            return idx;
        },        onVariableKeydown: function(event, idx, field_name) {
            var UP = 38;
            var DOWN = 40;

            if (idx < 0 || idx >= this.variables.length) {
                return;
            }

            if (event.keyCode !== UP && event.keyCode !== DOWN) {
                return;
            }
            event.preventDefault();

            var mv_idx = idx;
            if (event.keyCode === UP) {
                mv_idx = idx - 1;
            } else if (event.keyCode === DOWN) {
                mv_idx = idx + 1;
            }
            if (mv_idx < 0 || mv_idx >= this.variables.length) {
                return;
            }

            var refList = this.$refs[field_name];
            var el = Array.isArray(refList) ? refList[mv_idx] : refList;
            if (el) {
                this.editVariable(mv_idx);
                el.focus();
            }
        },
        onVariableDrag: function(event)
        {
            var vm = this;
            var newIndex = event.newIndex;
            var oldIndex = event.oldIndex;
            if (newIndex === oldIndex) {
                return;
            }

            // A searched or filtered list is partial: positions in it are not file positions.
            if (vm.variable_search || vm.activeFilterCount > 0) {
                vm.loadListPage(vm.listOffset);
                return;
            }
            var moved_uid = vm.listRows[newIndex] && vm.listRows[newIndex].uid;
            if (!moved_uid) {
                vm.loadListPage(vm.listOffset);
                return;
            }
            var body = { uid: moved_uid };
            if (newIndex < vm.listRows.length - 1 && vm.listRows[newIndex + 1]) {
                body.before_uid = vm.listRows[newIndex + 1].uid;
            } else if (newIndex > 0 && vm.listRows[newIndex - 1]
                && vm.listOffset + vm.listRows.length < vm.listTotal) {
                // Last slot of a page that is not the last one: right after the row above,
                // not the end of the file (review P1-7).
                body.after_uid = vm.listRows[newIndex - 1].uid;
            } else {
                body.before_uid = null; // last slot of the last page: end of the file
            }
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + encodeURIComponent(vm.fid) + '/move';
            axios.post(url, body)
                .then(function() {
                    vm.loadListPage(vm.listOffset).then(function() {
                        vm.editVariable(newIndex);
                    });
                })
                .catch(function(err) {
                    console.log('move variable error', err);
                    vm.loadListPage(vm.listOffset);
                    EventBus.$emit('onFail', vm.$t('reorder_failed'));
                });
        },
        /**
         * A list row that has not been hydrated yet. Migrated detail payloads carry no categories,
         * so hydration is tracked with an explicit flag rather than the presence of var_catgry.
         */
        isCompactListRow: function(variable) {
            if (!variable || !Object.prototype.hasOwnProperty.call(variable, 'category_count')) {
                return false;
            }
            return !variable._detail_loaded && !variable.var_catgry;
        },
        frequencyCount: function(variable) {
            if (!variable) {
                return 0;
            }
            if (variable.frequency_count > 0) {
                return Number(variable.frequency_count);
            }
            if (variable.var_catgry && variable.var_catgry.length) {
                return variable.var_catgry.length;
            }
            return 0;
        },
        categoryCount: function(variable) {
            if (!variable) {
                return 0;
            }
            if (variable.category_count > 0) {
                return Number(variable.category_count);
            }
            if (variable.var_catgry_labels && variable.var_catgry_labels.length) {
                return variable.var_catgry_labels.length;
            }
            return 0;
        },
        /** More than one default page of the categories/frequencies API. */
        isLargeValueList: function(count) {
            return Number(count) > 200;
        },
        showCompactValueCount: function(count) {
            return Number(count) > 1000;
        },
        formatCompactValueCount: function(count) {
            var n = Number(count) || 0;
            var unit = n >= 1000000 ? 1000000 : 1000;
            var suffix = n >= 1000000 ? 'M' : 'K';
            var value = Math.round((n / unit) * 10) / 10;
            return String(value).replace(/\.0$/, '') + suffix;
        },
        variableMissingLabel: function(variable) {
            if (!variable) {
                return false;
            }
            return variable.labl == null || String(variable.labl).trim() === '';
        },
        /**
         * Actionable frequency skips only. not_labelled (no value labels) and
         * labels_did_not_cover (a few labelled codes, e.g. missing values, on an otherwise
         * continuous variable) are ordinary and need nothing from the user.
         */
        hasFrequencyIssue: function(variable) {
            var reason = variable && variable.frequencies_skipped_reason;
            var labelled = variable && variable.labelled_value_count;
            if (!(labelled > 0)) {
                return false;
            }
            return reason === 'over_auto_limit'
                || reason === 'over_max_limit';
        },
        frequencyIssueTitle: function(variable) {
            if (!this.hasFrequencyIssue(variable)) {
                return '';
            }
            var limits = (typeof CI !== 'undefined' && CI.variable_frequency_limits) || {};
            var freqOn = !!(variable.sum_stats_options && variable.sum_stats_options.freq);
            var known = {
                over_auto_limit: freqOn
                    ? 'frequencies_over_auto_limit_regenerate_message'
                    : 'frequencies_over_auto_limit_message',
                over_max_limit: 'frequencies_over_max_limit_message'
            };
            return this.$t(known[variable.frequencies_skipped_reason], {
                auto_limit: limits.frequency_auto_limit || 0,
                max_limit: limits.frequency_max_limit || 0
            });
        },
        runVariableSearch: function() {
            if (!this.fid || !this.ProjectID) {
                return;
            }
            this.listOffset = 0;
            this.loadListPage(0);
        }

    },
    computed: {
        /** Index → true for O(1) selection checks while rendering rows (P1-15). */
        selectedIndexSet: function() {
            var set = Object.create(null);
            var items = this.edit_items || [];
            for (var i = 0; i < items.length; i++) {
                set[items[i]] = true;
            }
            return set;
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        isSingleVariableSelected: function()
        {
            if (this.edit_items.length==1){
                return true;
            }
            return false;
        },
        getSelectionLastVariableIndex: function(){
            return this.edit_items[this.edit_items.length -1];
        },
        SingleVariableIndex: function()
        {
            if (this.edit_items.length==1){
                return this.edit_items[0];
            }
        },
        activeVariable: function()
        {

            if (this.edit_items.length>1){
                return this.variableMultiple;
            }

            //for single variable selected
            if (this.edit_items.length==1){
                return this.variables[this.edit_items[0]];
            }
        },        
        selectedVariables: function(){
            let variables=[];
            this.edit_items.forEach((variable_idx)=>{
                variables.push(this.variables[variable_idx]);
            });
            return variables;
        },        variables(){
            return this.listRows;
        },
        columnsDiffCount(){
            if (!this.columns_diff || this.columns_diff.in_sync) return 0;
            var count = 0;
            if (this.columns_diff.columns_in_db_not_in_csv && this.columns_diff.columns_in_db_not_in_csv.length) {
                count += this.columns_diff.columns_in_db_not_in_csv.length;
            }
            return count;
        },
        validationIssueCount(){
            var c = this.columnsDiffCount || 0;
            var n = Array.isArray(this.invalid_names) ? this.invalid_names.length : 0;
            return c + n;
        },        validationTooltip(){
            var parts = [];
            if (this.columnsDiffCount > 0) {
                parts.push(this.$t('variables_vs_csv_mismatch_tooltip') + ' (' + this.columnsDiffCount + ')');
            }
            if (Array.isArray(this.invalid_names) && this.invalid_names.length > 0) {
                parts.push(this.$t('invalid_variable_names') + ' (' + this.invalid_names.length + ')');
            }
            return parts.length ? parts.join('; ') : '';
        },
        variablesListTotal: function() {
            return this.listTotal;
        },
        /**
         * Filter menu chips grouped by data type, issues, and properties.
         * A chip is on only when selected; clicking it again clears that filter.
         */
        listFilterGroups: function() {
            return [
                {
                    title: this.$t('data_type'),
                    chips: [
                        { key: 'type', value: 'numeric', icon: 'mdi-numeric-1-box-outline', label: this.$t('numeric') },
                        { key: 'type', value: 'character', icon: 'mdi-alpha-a-box-outline', label: this.$t('character') }
                    ]
                },
                {
                    title: this.$t('issues') || 'Issues',
                    chips: [
                        { key: 'empty_label', value: 1, icon: 'mdi-label-off-outline', iconClass: 'text-danger', label: this.$t('filter_missing_label') },
                        { key: 'has_warnings', value: 1, icon: 'mdi-alert-outline', iconClass: 'text-warning', label: this.$t('filter_warnings'), title: this.$t('filter_has_warnings_help') },
                        { key: 'stale', value: 1, icon: 'mdi-sync-alert', iconClass: 'text-danger', label: this.$t('filter_stats_need_update') }
                    ]
                },
                {
                    title: this.$t('filter_properties'),
                    chips: [
                        { key: 'is_key', value: 1, icon: 'mdi-key-outline', label: this.$t('filter_key_variable') },
                        { key: 'is_weight', value: 1, icon: 'mdi-alpha-w', label: this.$t('filter_weight_variable') },
                        { key: 'weighted', value: 1, icon: 'mdi-scale-balance', label: this.$t('filter_weighted_variable') },
                        { key: 'has_categories', value: 1, icon: 'mdi-format-list-numbered', label: this.$t('filter_with_categories') },
                        { key: 'has_categories', value: 0, icon: 'mdi-format-list-numbered', label: this.$t('filter_without_categories') },
                        { key: 'has_frequencies', value: 1, icon: 'mdi-chart-bar', label: this.$t('filter_with_frequencies') },
                        { key: 'has_frequencies', value: 0, icon: 'mdi-chart-bar', label: this.$t('filter_without_frequencies') }
                    ]
                }
            ];
        },
        activeFilterCount: function() {
            var filters = this.list_filters;
            return Object.keys(filters).filter(function(key) {
                return filters[key] !== null && filters[key] !== undefined;
            }).length;
        },
        listPageStartDisplay: function() {
            if (!(this.listTotal > 0) || !this.listRows.length) {
                return 0;
            }
            return this.listOffset + 1;
        },
        listPageEndDisplay: function() {
            if (!(this.listTotal > 0)) {
                return 0;
            }
            return this.listOffset + this.listRows.length;
        },
        listHasPrevPage: function() {
            return !this.listShowAll && this.listOffset > 0 && !this.variables_loading;
        },
        listHasNextPage: function() {
            return !this.listShowAll && (this.listOffset + this.listRows.length < this.listTotal) && !this.variables_loading;
        },
        /** Footer only when there is more than one page at the current per-page limit. */
        listFooterVisible: function() {
            if (!(this.listTotal > 0) || this.variables_loading) {
                return false;
            }
            var limit = this.listLimit > 0 ? this.listLimit : 50;
            return this.listTotal > limit;
        },
        listPageSizeOptions: function() {
            var allLabel = this.$t('all') || 'All';
            return [
                { text: '50', value: 50 },
                { text: '100', value: 100 },
                { text: '200', value: 200 },
                { text: '500', value: 500 },
                { text: allLabel, value: 0 }
            ];
        },
        listPageSizeMenuLabel: function() {
            if (this.listShowAll) {
                return this.$t('all') || 'All';
            }
            return String(this.listLimit);
        },
        varNavigatePrevEnabled: function() {
            return this.isSingleVariableSelected && (this.edit_items[0] > 0 || this.listHasPrevPage);
        },
        varNavigateNextEnabled: function() {
            return this.isSingleVariableSelected
                && this.variables.length > 0
                && (this.edit_items[0] < this.variables.length - 1 || this.listHasNextPage);
        },
        selectionToggleTitle: function() {
            if (this.$te && this.$te('toggle_selection')) {
                return this.$t('toggle_selection');
            }
            return 'Toggle selection';
        },
        headerIssueIcons: function() {
            var icons = [];
            var missingLabelOn = this.isListFilterOn('empty_label', 1);
            var staleOn = this.isListFilterOn('stale', 1);
            var frequencyOn = this.isListFilterOn('frequency_issue', 1);
            var warningsOn = this.isListFilterOn('has_warnings', 1);
            if (this.issueCounts.empty_label > 0 || missingLabelOn) {
                icons.push({
                    key: 'empty_label',
                    icon: 'mdi-label-off-outline',
                    count: this.issueCounts.empty_label,
                    title: this.$t('filter_missing_label') + ' (' + this.issueCounts.empty_label + ')',
                    tone: 'danger',
                    filterKey: 'empty_label',
                    active: missingLabelOn
                });
            }
            if (this.issueCounts.stale > 0 || staleOn) {
                icons.push({
                    key: 'stale',
                    icon: 'mdi-sync-alert',
                    count: this.issueCounts.stale,
                    title: this.$t('filter_stats_need_update') + ' (' + this.issueCounts.stale + ')',
                    tone: 'danger',
                    filterKey: 'stale',
                    active: staleOn
                });
            }
            if (this.issueCounts.frequency_issue > 0 || frequencyOn) {
                icons.push({
                    key: 'frequency_issue',
                    icon: 'mdi-alert-outline',
                    count: this.issueCounts.frequency_issue,
                    title: this.$t('frequency_issues') + ' (' + this.issueCounts.frequency_issue + ')',
                    tone: 'warning',
                    filterKey: 'frequency_issue',
                    active: frequencyOn
                });
            }
            if (this.duplicateVariableNamesCount > 0) {
                icons.push({
                    key: 'duplicates',
                    icon: 'mdi-alert-box-outline',
                    count: this.duplicateVariableNamesCount,
                    title: this.$t('duplicate_variables_count', { count: this.duplicateVariableNamesCount }),
                    tone: 'danger',
                    filterKey: 'has_warnings',
                    active: warningsOn
                });
            }
            if (this.validationIssueCount > 0) {
                var canFilterNames = Array.isArray(this.invalid_names) && this.invalid_names.length > 0;
                icons.push({
                    key: 'validation',
                    icon: 'mdi-alert-box',
                    count: this.validationIssueCount,
                    title: this.validationTooltip,
                    tone: 'danger',
                    filterKey: canFilterNames ? 'has_warnings' : null,
                    action: canFilterNames ? null : 'validation',
                    active: canFilterNames && warningsOn
                });
            }
            return icons;
        },
        duplicateVariableNamesCount(){
            return this.duplicateNamesApi.count || 0;
        },
        duplicateVariableNames(){
            var names = {};
            var src = this.duplicateNamesApi.names || {};
            Object.keys(src).forEach(function(k) {
                names[k.toLowerCase().trim()] = src[k];
            });
            return names;
        },
    },
    template: `
        <div style="margin-top:20px;" class="variable-list-component" >
            <splitpanes class="default-theme" >
            <pane max-size="90" size="70">
                <splitpanes horizontal>
                    <pane min-size="5" >
                    <!--variables-start-->
                    <div  class="border section-list-container ">
                        <!--variables-header-->
                        <div class="section-list-header">
                            <div class="row no-gutters section-title section-list-header var-pane-header bg-variable align-items-center" style="position:relative;">
                                <div class="col-2">
                                    <div class="p-1">
                                    <strong>{{$t("variables")}}</strong>
                                    <span v-if="variablesListTotal" class="variables-count">{{variablesListTotal}}</span>
                                    </div>
                                </div>

                                <div class="col variables-header-middle">
                                    <div class="d-flex align-items-center variables-header-search-row">
                                        <div class="variables-header-search-wrap">
                                            <div class="variables-header-search">
                                                <v-icon small class="variables-header-search-icon" aria-hidden="true">mdi-magnify</v-icon>
                                                <input
                                                    type="search"
                                                    class="variables-header-search-input"
                                                    :placeholder="$t('search')"
                                                    v-model="variable_search"
                                                    autocomplete="off"
                                                />
                                                <button
                                                    v-show="variable_search.length > 0"
                                                    type="button"
                                                    class="variables-header-search-clear"
                                                    :title="$t('clear')"
                                                    :aria-label="$t('clear')"
                                                    @click="clearVariableSearch"
                                                >
                                                    <v-icon x-small>mdi-close-circle</v-icon>
                                                </button>
                                            </div>
                                        </div>
                                        <v-menu v-model="filter_menu" offset-y left nudge-bottom="2" :close-on-content-click="false" max-height="80vh">
                                            <template v-slot:activator="{ on, attrs }">
                                                <button
                                                    type="button"
                                                    class="variables-header-filter-btn"
                                                    :class="{'variables-header-filter-btn--active': activeFilterCount > 0}"
                                                    v-bind="attrs"
                                                    v-on="on"
                                                    :title="$t('filter_variables')"
                                                    :aria-label="$t('filter_variables')"
                                                >
                                                    <v-icon small>{{ activeFilterCount > 0 ? 'mdi-filter' : 'mdi-filter-outline' }}</v-icon>
                                                    <span v-if="activeFilterCount > 0" class="variables-header-filter-count">{{ activeFilterCount }}</span>
                                                </button>
                                            </template>
                                            <div class="variables-filter-menu">
                                                <div class="variables-filter-menu-title">{{ $t('filter_variables') }}</div>
                                                <div v-for="group in listFilterGroups" :key="'vg-' + group.title" class="variables-filter-group">
                                                    <div class="variables-filter-group-title">{{ group.title }}</div>
                                                    <div class="variables-filter-chips">
                                                        <button
                                                            v-for="chip in group.chips"
                                                            :key="chip.key + '-' + chip.value"
                                                            type="button"
                                                            class="variables-filter-chip"
                                                            :class="{'variables-filter-chip--on': isListFilterOn(chip.key, chip.value)}"
                                                            :title="chip.title || chip.label"
                                                            :aria-pressed="isListFilterOn(chip.key, chip.value) ? 'true' : 'false'"
                                                            @click="toggleListFilter(chip.key, chip.value)"
                                                        >
                                                            <v-icon small :class="chip.iconClass">{{ chip.icon }}</v-icon>
                                                            <span>{{ chip.label }}</span>
                                                        </button>
                                                    </div>
                                                </div>
                                                <div class="variables-filter-menu-footer">
                                                    <v-btn x-small text :disabled="activeFilterCount === 0" @click="clearListFilters">{{ $t('clear_all') }}</v-btn>
                                                    <v-btn x-small text color="primary" @click="filter_menu = false">{{ $t('close') }}</v-btn>
                                                </div>
                                            </div>
                                        </v-menu>
                                        <div
                                            v-if="headerIssueIcons.length"
                                            class="variables-header-issue-icons"
                                            :aria-label="$t('issues') || 'Issues'"
                                        >
                                            <button
                                                v-for="issue in headerIssueIcons"
                                                :key="issue.key"
                                                type="button"
                                                class="variables-header-issue variables-header-issue--clickable"
                                                :class="['variables-header-issue--' + issue.tone, {'variables-header-issue--on': issue.active}]"
                                                :title="issue.title"
                                                :aria-label="issue.title"
                                                :aria-pressed="issue.active ? 'true' : 'false'"
                                                @click="onHeaderIssueClick(issue)"
                                            >
                                                <v-icon small>{{ issue.icon }}</v-icon>
                                                <span>{{ issue.count }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-auto">
                                    <div class="variables-header-actions">
                                        <v-menu offset-y left :close-on-content-click="true">
                                            <template v-slot:activator="{ on, attrs }">
                                                    <v-btn
                                                        icon
                                                        small
                                                        class="variables-header-menu-btn"
                                                        v-bind="attrs"
                                                        v-on="on"
                                                        :title="$t('actions') || 'Actions'"
                                                    >
                                                        <v-icon small>mdi-dots-vertical</v-icon>
                                                    </v-btn>
                                            </template>
                                            <v-list dense class="variables-header-menu py-0">
                                                <v-list-item v-if="columns_diff_loading" disabled>
                                                    <v-list-item-icon><v-icon small class="fa-spin">mdi-sync</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('loading')}}...</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item
                                                    v-if="!columns_diff_loading && validationIssueCount > 0"
                                                    @click="goToVariablesValidation"
                                                >
                                                    <v-list-item-icon><v-icon small color="error">mdi-alert-box</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{ validationTooltip }}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item v-if="duplicateVariableNamesCount > 0" disabled>
                                                    <v-list-item-icon><v-icon small color="error">mdi-alert-box</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('duplicate_variables_count', {count: duplicateVariableNamesCount})}}</v-list-item-title>
                                                </v-list-item>
                                                <v-divider v-if="(columns_diff_loading || validationIssueCount > 0 || duplicateVariableNamesCount > 0) && (edit_items.length > 0 || variablesListTotal > 0)"></v-divider>

                                                <v-list-item :disabled="edit_items.length < 1" @click="refreshSummaryStats">
                                                    <v-list-item-icon><v-icon small>mdi-sync-alert</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('refresh_stats')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item :disabled="edit_items.length < 1" @click="changeCaseDialog = true">
                                                    <v-list-item-icon><v-icon small>mdi-format-letter-case</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('change_case')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item :disabled="edit_items.length < 1" @click="onSpreadMetadataFromMenu">
                                                    <v-list-item-icon>
                                                        <v-icon small>mdi-content-copy</v-icon>
                                                    </v-list-item-icon>
                                                    <v-list-item-title>{{$t('spread_metadata')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item class="datafiles-menu-danger" :disabled="edit_items.length < 1" @click="deleteVariable">
                                                    <v-list-item-icon><v-icon small>mdi-trash-can-outline</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('delete_selection')}}</v-list-item-title>
                                                </v-list-item>

                                                <v-divider v-if="variablesListTotal > 0"></v-divider>
                                                <v-list-item v-if="variablesListTotal > 0" @click="exportDictionaryCsv">
                                                    <v-list-item-icon><v-icon small>mdi-book-open-variant</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('export_data_dictionary')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item v-if="variablesListTotal > 0" @click="exportVariableDocumentationCsv">
                                                    <v-list-item-icon><v-icon small>mdi-file-document-outline</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('export_variable_documentation')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item v-if="variablesListTotal > 0" @click="openImportVariableDocumentationDialog">
                                                    <v-list-item-icon><v-icon small>mdi-file-upload-outline</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('import_variable_documentation')}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item v-if="variablesListTotal > 0" @click="openBatchSumStatsOptionsDialog">
                                                    <v-list-item-icon><v-icon small>mdi-tune-variant</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t('batch_sum_stats_options')}}</v-list-item-title>
                                                </v-list-item>
                                            </v-list>
                                        </v-menu>
                                    </div>
                                </div>

                            </div>
                        </div>
                        <!--variables-header-->


                            
                            <div class="section-list-body" id="variables-container" >
                                <div v-if="variables_loading" class="d-flex align-center justify-center p-5" style="min-height:120px;">
                                    <v-progress-circular indeterminate color="primary" size="48"></v-progress-circular>
                                    <span class="ml-3">{{$t("loading")}} {{$t("variables")}}...</span>
                                </div>
                                <div v-else class="variables-list-shell">
                                <div v-if="list_load_error" class="alert alert-danger m-2 mb-0">{{ list_load_error }}</div>
                                <div id="variables-rows" class="section-rows variable-rows">
                                <table id="variables-table" class="table table-sm table-variables">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>{{$t("name")}}</th>
                                            <th>{{$t("label")}}</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody is="draggable" :list="variables" tag="tbody" handle=".handle" @end="onVariableDrag">
                                    <tr v-for="(variable, index) in variables"
                                        :key="variable.uid != null ? ('uid-' + variable.uid) : ('idx-' + index)"
                                        @click="onVariableRowClick($event, index)"
                                        @focusin="onVariableRowFocusIn($event, index)"
                                        :class="variableActiveClass(index,variable.name)"                                         
                                        :id="'v-'+index"
                                    >
                                        <td class="var-vid-td">
                                            <div class="var-vid-cell-inner">
                                                <span
                                                    class="var-row-select-toggle"
                                                    :class="{'var-row-select-toggle-on': isVariableSelected(index)}"
                                                    role="button"
                                                    tabindex="0"
                                                    :aria-label="selectionToggleTitle"
                                                    :aria-pressed="isVariableSelected(index) ? 'true' : 'false'"
                                                    :title="selectionToggleTitle"
                                                    @click.stop="toggleVariableSelection(index)"
                                                    @keydown.enter.stop.prevent="toggleVariableSelection(index)"
                                                    @keydown.space.stop.prevent="toggleVariableSelection(index)"
                                                >
                                                    <v-icon x-small class="var-row-select-icon">{{ isVariableSelected(index) ? 'mdi-check-circle' : 'mdi-circle-outline' }}</v-icon>
                                                </span>
                                                <span class="var-vid-drag handle">V{{variableRankDisplay(index, variable)}}</span>
                                            </div>
                                        </td>

                                        <td class="var-name-edit">
                                            <input
                                                class="var-labl-edit"
                                                type="text"
                                                v-model="variable.name"
                                                :ref="'var_name'"
                                                @focus="onVariableNameFocus(index)"
                                                @blur="onVariableNameBlur(index)"
                                                @keydown.enter="$event.target.blur()"
                                                @keydown="onVariableKeydown($event, index, 'var_name')"
                                            />
                                        </td>
                                        <td class="var-labl-cell">
                                            <div>
                                                <input
                                                    class="var-labl-edit"
                                                    type="text"
                                                    v-model="variable.labl"
                                                    ref="var_labl"
                                                    :placeholder="$t('no_label')"
                                                    @keydown="onVariableKeydown($event,index,'var_labl')"
                                                    @blur="onVariableLablBlur(index)"
                                                />
                                            </div>
                                        </td>
                                        <td>
                                            <span v-if="(variable.var_format && variable.var_format.type) || variable.field_dtype">
                                                <span v-if="(variable.var_format && (variable.var_format.type=='character' || variable.var_format.type=='fixed')) || variable.field_dtype=='character' || variable.field_dtype=='fixed'" :title="$t(variable.var_format && variable.var_format.type ? variable.var_format.type : variable.field_dtype)">
                                                    <v-icon aria-hidden="false" class="vdar-icon">mdi-alpha-a-box-outline</v-icon>
                                                </span>
                                                <span v-if="(variable.var_format && variable.var_format.type=='numeric') || variable.field_dtype=='numeric'" :title="$t('numeric')">
                                                    <v-icon aria-hidden="false" class="vdar-icon">mdi-numeric-1-box-outline</v-icon>
                                                </span>
                                                <span v-if="variable.var_format && variable.var_format.category" class="var-date-category" :title="$t('date_category_' + variable.var_format.category)">
                                                    <v-icon aria-hidden="false" class="vdar-icon">{{ variable.var_format.category === 'time' ? 'mdi-clock-outline' : (variable.var_format.category === 'datetime' ? 'mdi-calendar-clock' : 'mdi-calendar') }}</v-icon>
                                                </span>

                                            </span>
                                            <span v-if="frequencyCount(variable) > 0" class="var-value-count" :title="$t('frequencies') + ' (' + frequencyCount(variable) + ')'">
                                                <v-icon aria-hidden="false" class="vdar-icon" :class="{'deep-orange--text': isLargeValueList(frequencyCount(variable))}">mdi-chart-bar</v-icon>
                                                <span v-if="showCompactValueCount(frequencyCount(variable))" class="var-value-count-num">{{ formatCompactValueCount(frequencyCount(variable)) }}</span>
                                            </span>
                                            <span v-if="categoryCount(variable) > 0" class="var-value-count" :title="$t('categories') + ' (' + categoryCount(variable) + ')'">
                                                <v-icon aria-hidden="false" class="vdar-icon" :class="{'text-info': isLargeValueList(categoryCount(variable))}">mdi-format-list-numbered</v-icon>
                                                <span v-if="showCompactValueCount(categoryCount(variable))" class="var-value-count-num">{{ formatCompactValueCount(categoryCount(variable)) }}</span>
                                            </span>
                                            <v-icon :title="$t('weight_variable')" v-if="Number(variable.var_wgt)===1 || Number(variable.is_weight)===1" aria-hidden="false" class="vdar-icon">mdi-alpha-w</v-icon>
                                            <v-icon :title="$t('weighted')" v-if="variable.var_wgt_id != null && variable.var_wgt_id !== '' && Number(variable.var_wgt_id) > 0" aria-hidden="false" class="vdar-icon">mdi-scale-balance</v-icon>
                                            <v-icon :title="$t('require_stats_update')" v-if="variable.update_required || variable.is_stale" aria-hidden="false" class="vdar-icon text-danger">mdi-sync-alert</v-icon>
                                            <v-icon :title="frequencyIssueTitle(variable)" v-if="hasFrequencyIssue(variable)" aria-hidden="false" class="vdar-icon text-warning">mdi-alert-outline</v-icon>
                                            <v-icon :title="$t('variable_is_a_key')" class="vdar-cion" v-if="variable.is_key && variable.is_key==1">mdi-key-outline</v-icon>
                                        </td>                                        
                                    </tr>
                                    </tbody>
                                </table>

                                <div v-if="listFooterVisible" class="variables-grid-footer categories-grid-footer thead-light d-flex align-items-center px-1 flex-nowrap">
                                    <span class="text-secondary text-nowrap variables-grid-footer-range">
                                        {{$t('showing_n_of_m', { from: listPageStartDisplay, to: listPageEndDisplay, total: listTotal })}}
                                    </span>
                                    <v-menu offset-y left nudge-bottom="2" :close-on-content-click="true">
                                        <template v-slot:activator="{ on, attrs }">
                                            <v-btn
                                                x-small
                                                text
                                                class="variables-grid-footer-pagesize-btn"
                                                v-bind="attrs"
                                                v-on="on"
                                                :title="$t('rows_per_page') || 'Rows per page'"
                                            >
                                                {{ listPageSizeMenuLabel }}
                                                <v-icon x-small class="ml-0">mdi-menu-down</v-icon>
                                            </v-btn>
                                        </template>
                                        <v-list dense class="variables-page-size-menu py-0">
                                            <v-list-item
                                                v-for="opt in listPageSizeOptions"
                                                :key="'vps-'+opt.value"
                                                @click="setListPageSize(opt.value)"
                                                :class="{'variables-page-size-menu-active': (opt.value === 0 && listShowAll) || (opt.value !== 0 && !listShowAll && opt.value === listLimit)}"
                                            >
                                                <v-list-item-title>{{ opt.text }}</v-list-item-title>
                                            </v-list-item>
                                        </v-list>
                                    </v-menu>
                                    <div v-if="!listShowAll" class="ml-auto d-flex align-items-center categories-grid-nav">
                                        <v-btn icon x-small :disabled="!listHasPrevPage" @click="listGoFirstPage" :aria-label="$t('first_page')" :title="$t('first_page')"><v-icon x-small>mdi-page-first</v-icon></v-btn>
                                        <v-btn icon x-small :disabled="!listHasPrevPage" @click="listGoPrevPage" :aria-label="$t('previous_page')" :title="$t('previous_page')"><v-icon x-small>mdi-chevron-left</v-icon></v-btn>
                                        <v-btn icon x-small :disabled="!listHasNextPage" @click="listGoNextPage" :aria-label="$t('next_page')" :title="$t('next_page')"><v-icon x-small>mdi-chevron-right</v-icon></v-btn>
                                        <v-btn icon x-small :disabled="!listHasNextPage" @click="listGoLastPage" :aria-label="$t('last_page')" :title="$t('last_page')"><v-icon x-small>mdi-page-last</v-icon></v-btn>
                                    </div>
                                </div>

                                </div>

                                <spread-metadata v-if="showSpreadMetadataDialog" v-model="showSpreadMetadataDialog" :variables="selectedVariables"></spread-metadata>
                                </div>

                            </div>
                        </div>
                    <!--variables-end-->
                    </pane>
                    <pane size="30">
                    <!--documentation-->
                    <div class="section-list-container variable-documentation-container" >

                        <div class="section-title var-pane-header">
                            <div class="row no-gutters align-items-center flex-grow-1 w-100">
                                <div class="col min-width-0">
                                    <div class="text-truncate mb-0" v-if="activeVariable">{{activeVariable.name}} - <span v-if="activeVariable.labl">{{activeVariable.labl.substring(0,50)}}</span> </div>
                                </div>
                                <div class="col-auto pr-2" v-if="isSingleVariableSelected">
                                    <span
                                        role="button"
                                        tabindex="0"
                                        @click="varNavigatePrev"
                                        @keydown.enter.prevent="varNavigatePrev"
                                        @keydown.space.prevent="varNavigatePrev"
                                        :title="$t('previous')"
                                        :aria-label="$t('previous')"
                                        :aria-disabled="!varNavigatePrevEnabled ? 'true' : 'false'"
                                        :class="{'var-nav-disabled': !varNavigatePrevEnabled}"
                                    >
                                        <v-icon aria-hidden="true" class="var-icon">mdi-chevron-left</v-icon>
                                    </span>
                                    <span
                                        role="button"
                                        tabindex="0"
                                        @click="varNavigateNext"
                                        @keydown.enter.prevent="varNavigateNext"
                                        @keydown.space.prevent="varNavigateNext"
                                        :title="$t('next')"
                                        :aria-label="$t('next')"
                                        :aria-disabled="!varNavigateNextEnabled ? 'true' : 'false'"
                                        :class="{'var-nav-disabled': !varNavigateNextEnabled}"
                                    >
                                        <v-icon aria-hidden="true" class="var-icon">mdi-chevron-right</v-icon>
                                    </span>
                                </div>
                            </div>
                        </div>
                            <div class="p-1 border" style="height:inherit;overflow:auto;background:white;">
                                <div v-show="page_action=='edit' " >
                                    <div v-if="activeVariable">
                                        <variable-edit  :variable="activeVariable" @documentation-changed="onVariableDocumentationChanged" :multi_key="edit_items"  :index_key="SingleVariableIndex" ></variable-edit>
                                    </div>
                                </div>                                
                            </div>

                        </div>
                    <!--documentatino-end-->
                    </pane>
                </splitpanes>
            </pane>
            <pane max-size="60" size="30">
                <!-- Variable panel: one scrolling column of collapsible sections: value labels,
                     variable information, date, missing values (the name and label are in the
                     documentation pane header) -->
                <div class="variable-right-column variable-panel border">
                    <template v-if="isSingleVariableSelected && activeVariable">
                        <variable-categories :edit_index="SingleVariableIndex" :value="activeVariable" @documentation-changed="onVariableDocumentationChanged"></variable-categories>
                        <variable-info :value="activeVariable" @documentation-changed="onVariableDocumentationChanged" />
                        <variable-missing-values :value="activeVariable" @documentation-changed="onVariableDocumentationChanged" />
                    </template>
                </div>
            </pane>
            </splitpanes>

            <?php echo $this->load->view("metadata_editor/modal-dialog-changecase",null,true); ?>
            
            <vue-dialog-component v-model="summaryStatsDialog"></vue-dialog-component>

            <dialog-batch-sum-stats-options
                v-model="batchSumStatsOptionsDialog"
                :file_id="fid"
                :project_id="ProjectID"
                @applied="reloadVariablesAfterBatchSumStats">
            </dialog-batch-sum-stats-options>

            <v-dialog v-model="renameErrorDialog" max-width="420" persistent content-class="page-dialog rename-error-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('rename_failed') }}</div>
                    </div>
                    <div class="page-dialog-body">
                        <div class="page-dialog-note is-error">{{ renameErrorMessage }}</div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="renameErrorDialog = false">{{ $te('ok') ? $t('ok') : 'OK' }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>

            <v-dialog v-model="dialog_import_variable_documentation.show" max-width="500" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{$t("import_variable_documentation")}}</div>
                        <v-btn icon small @click="dialog_import_variable_documentation.show = false" :disabled="dialog_import_variable_documentation.uploading" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <p class="page-dialog-help">{{$t("import_variable_documentation_help")}}</p>
                        <v-file-input
                            v-model="dialog_import_variable_documentation.selected_file"
                            accept=".csv,text/csv"
                            label=""
                            outlined
                            truncate-length="50"
                            dense
                            hide-details
                            clearable
                            prepend-icon=""
                            prepend-inner-icon="mdi-paperclip"
                            show-size
                        ></v-file-input>
                        <div class="page-dialog-note is-success" v-if="dialog_import_variable_documentation.message_success">
                            {{dialog_import_variable_documentation.message_success}}
                        </div>
                        <div class="page-dialog-note is-error" v-if="dialog_import_variable_documentation.message_error">
                            {{dialog_import_variable_documentation.message_error}}
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="dialog_import_variable_documentation.show = false" :disabled="dialog_import_variable_documentation.uploading">
                            {{$t("close")}}
                        </v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="submitImportVariableDocumentation" :loading="dialog_import_variable_documentation.uploading">
                            {{$t("import")}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
})