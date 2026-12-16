/**
 * Unified variables validation page: sync with CSV + invalid variable names.
 * Route: #/variables-validation/:file_id
 */

Vue.component('variables-validation', {
    props: ['file_id'],
    data: function() {
        var fileId = this.file_id || (this.$route && this.$route.params && this.$route.params.file_id);
        return {
            fid: fileId,
            columns_diff: null,
            invalid_names: [],
            loading: false,
            error: '',
            actionLoading: false,
            actionError: '',
            confirmRemove: false,
            removePreview: null,
            removePreviewLoading: false,
            batchPrefix: 'V',
            renameLoading: false,
            activeTab: 0,
            proposedNewNames: {},
            selectedInvalidNames: [],
            applyError: '',
            applyConfirmDialog: false,
            pendingRenamesCount: 0,
            suggestConfirmDialog: false,
            suggestConfirmActionType: null,
            suggestConfirmActionLabel: '',
            suggestConfirmCount: 0,
            suggestConfirmScopeAll: false,
            batchFixExpanded: undefined
        };
    },
    computed: {
        projectId: function() {
            return this.$store.state.project_id;
        },
        fileLabel: function() {
            var files = this.$store.state.data_files || [];
            var f = files.find(function(x) { return x.file_id === this.fid; }.bind(this));
            return (f && f.file_name) ? f.file_name : this.fid;
        },
        columnsInDbNotInCsv: function() {
            return (this.columns_diff && this.columns_diff.columns_in_db_not_in_csv) ? this.columns_diff.columns_in_db_not_in_csv : [];
        },
        columnsInDbNotInCsvCount: function() {
            return this.columnsInDbNotInCsv.length;
        },
        removableCount: function() {
            var p = this.removePreview;
            return (p && p.status === 'ok' && p.removed) ? p.removed.length : 0;
        },
        hasSyncMismatch: function() {
            return this.columns_diff && !this.columns_diff.in_sync;
        },
        invalidNamesCount: function() {
            return this.invalid_names.length;
        },
        hasInvalidNames: function() {
            return this.invalidNamesCount > 0;
        },
        leadingUnderscoreItems: function() {
            return this.invalid_names.filter(function(i) { return i.reason === 'leading_underscore'; });
        },
        invalidCharsItems: function() {
            return this.invalid_names.filter(function(i) { return i.reason === 'invalid_chars'; });
        },
        invalidCharsOrTooLongItems: function() {
            return this.invalid_names.filter(function(i) { return i.reason === 'invalid_chars' || i.reason === 'too_long'; });
        },
        startsWithNumberItems: function() {
            return this.invalid_names.filter(function(i) { return i.reason === 'starts_with_number'; });
        },
        otherInvalidItems: function() {
            return this.invalid_names.filter(function(i) {
                return ['leading_underscore', 'invalid_chars', 'starts_with_number'].indexOf(i.reason) === -1;
            });
        },
        pageTitle: function() {
            var label = this.fileLabel || this.fid || '';
            return label;
        },
        renamesToApply: function() {
            var vm = this;
            var out = [];
            if (!Array.isArray(this.invalid_names)) return out;
            var selected = vm.selectedInvalidNames || [];
            this.invalid_names.forEach(function(item) {
                if (selected.indexOf(item.name) === -1) return;
                var newName = (vm.proposedNewNames[item.name] && String(vm.proposedNewNames[item.name]).trim()) || '';
                if (newName !== '' && newName !== item.name) {
                    out.push({ old_name: item.name, new_name: newName });
                }
            });
            return out;
        },
        hasPendingRenames: function() {
            return this.renamesToApply.length > 0;
        },
        allInvalidSelected: function() {
            if (!this.invalid_names.length) return false;
            return this.selectedInvalidNames.length >= this.invalid_names.length;
        },
        suggestOptions: function() {
            var opts = [];
            if (this.leadingUnderscoreItems.length > 0) {
                opts.push({ value: 'add_prefix_leading_underscore', text: (this.$t('add_prefix_leading_underscore')) + ' (' + this.leadingUnderscoreItems.length + ')' });
                opts.push({ value: 'remove_leading_underscore', text: (this.$t('remove_leading_underscore')) + ' (' + this.leadingUnderscoreItems.length + ')' });
            }
            if (this.startsWithNumberItems.length > 0) {
                opts.push({ value: 'add_prefix_starts_with_number', text: (this.$t('add_prefix_starts_with_number')) + ' (' + this.startsWithNumberItems.length + ')' });
            }
            if (this.invalidCharsItems.length > 0) {
                opts.push({ value: 'replace_invalid_chars', text: (this.$t('replace_invalid_chars')) + ' (' + this.invalidCharsItems.length + ')' });
            }
            return opts;
        },
        hasBatchFixSections: function() {
            return this.leadingUnderscoreItems.length > 0 || this.invalidCharsOrTooLongItems.length > 0 || this.startsWithNumberItems.length > 0;
        }
    },
    watch: {
        invalid_names: {
            handler: function(val) {
                if (val && val.length) {
                    this.initProposedNames();
                } else {
                    this.proposedNewNames = {};
                }
                this.selectedInvalidNames = [];
            },
            deep: false
        },
        file_id: function(newVal) {
            if (newVal) {
                this.fid = newVal;
                this.resetAndFetch();
            }
        },
        '$route.params.file_id': function(newVal) {
            if (newVal && newVal !== this.fid) {
                this.fid = newVal;
                this.resetAndFetch();
            }
        }
    },
    mounted: function() {
        this.fid = this.file_id || (this.$route && this.$route.params && this.$route.params.file_id) || this.fid;
        this.fetchValidation();
    },
    methods: {
        resetAndFetch: function() {
            this.columns_diff = null;
            this.invalid_names = [];
            this.proposedNewNames = {};
            this.selectedInvalidNames = [];
            this.applyError = '';
            this.error = '';
            this.fetchValidation();
        },
        getDefaultSuggestion: function(item) {
            var actionType = 'replace_invalid_chars';
            if (item.reason === 'leading_underscore') actionType = 'add_prefix_leading_underscore';
            else if (item.reason === 'starts_with_number') actionType = 'add_prefix_starts_with_number';
            else if (item.reason === 'invalid_chars' || item.reason === 'too_long') actionType = 'replace_invalid_chars';
            else if (item.reason === 'empty') return '';
            return this.suggestNewName(item, actionType, this.batchPrefix);
        },
        initProposedNames: function() {
            var vm = this;
            vm.proposedNewNames = {};
            vm.invalid_names.forEach(function(item) {
                vm.$set(vm.proposedNewNames, item.name, vm.getDefaultSuggestion(item));
            });
        },
        validateNewNames: function(renames) {
            var vm = this;
            var currentNames = (this.invalid_names || []).map(function(i) { return i.name; });
            var oldNamesInRenames = renames.map(function(r) { return r.old_name; });
            var namesNotBeingRenamed = currentNames.filter(function(n) { return oldNamesInRenames.indexOf(n) === -1; });
            var newNamesSeen = {};
            for (var r = 0; r < renames.length; r++) {
                var n = String(renames[r].new_name).trim();
                if (n.length > 32) return { valid: false, message: n + ': ' + vm.$t('var_rule_max_length') };
                if (!/^[a-zA-Z]/.test(n)) return { valid: false, message: n + ': ' + vm.$t('var_rule_start_letter') };
                if (!/^[a-zA-Z0-9_]+$/.test(n)) return { valid: false, message: n + ': ' + vm.$t('var_rule_chars') };
                if (newNamesSeen[n] && newNamesSeen[n] !== renames[r].old_name) return { valid: false, message: (vm.$t('duplicate_new_name')) + n };
                newNamesSeen[n] = renames[r].old_name;
                if (namesNotBeingRenamed.indexOf(n) !== -1) return { valid: false, message: (vm.$t('name_already_used')) + n };
            }
            return { valid: true, message: '' };
        },
        setSelectAll: function(checked) {
            this.selectedInvalidNames = checked ? this.invalid_names.map(function(i) { return i.name; }) : [];
        },
        toggleSelectAll: function() {
            this.setSelectAll(!this.allInvalidSelected);
        },
        isSelected: function(name) {
            return this.selectedInvalidNames.indexOf(name) !== -1;
        },
        setSelected: function(name, checked) {
            var i = this.selectedInvalidNames.indexOf(name);
            if (checked && i === -1) this.selectedInvalidNames.push(name);
            else if (!checked && i !== -1) this.selectedInvalidNames.splice(i, 1);
        },
        toggleSelect: function(name) {
            var i = this.selectedInvalidNames.indexOf(name);
            if (i === -1) this.selectedInvalidNames.push(name);
            else this.selectedInvalidNames.splice(i, 1);
        },
        getSuggestAffectedItems: function(actionType, scopeAll) {
            var vm = this;
            if (!actionType) return [];
            return vm.invalid_names.filter(function(i) {
                if (scopeAll || vm.selectedInvalidNames.length === 0) {
                    if (actionType === 'add_prefix_leading_underscore' || actionType === 'remove_leading_underscore') return i.reason === 'leading_underscore';
                    if (actionType === 'add_prefix_starts_with_number') return i.reason === 'starts_with_number';
                    if (actionType === 'replace_invalid_chars') return i.reason === 'invalid_chars' || i.reason === 'too_long';
                }
                return vm.selectedInvalidNames.indexOf(i.name) !== -1;
            });
        },
        openSuggestConfirm: async function(opt, scopeAll) {
            var count = this.getSuggestAffectedItems(opt.value, scopeAll).length;
            var confirmed = await PageConfirm.ask({
                title: this.$t('apply_suggestion'),
                message: this.$t('confirm_bulk_fix', { count: count }),
                confirmLabel: this.$t('apply')
            });
            if (!confirmed) return;
            this.suggestConfirmActionType = opt.value;
            this.suggestConfirmActionLabel = opt.text;
            this.suggestConfirmScopeAll = !!scopeAll;
            this.suggestConfirmCount = count;
            this.confirmApplySuggestion();
        },
        batchRemoveLeadingUnderscore: function() {
            var n = this.leadingUnderscoreItems.length;
            this.openSuggestConfirm({ value: 'remove_leading_underscore', text: (this.$t('remove_leading_underscore')) + ' (' + n + ')' }, true);
        },
        batchAddPrefixLeadingUnderscore: function() {
            var n = this.leadingUnderscoreItems.length;
            this.openSuggestConfirm({ value: 'add_prefix_leading_underscore', text: (this.$t('add_prefix_leading_underscore')) + ' (' + n + ')' }, true);
        },
        batchReplaceInvalidChars: function() {
            var n = this.invalidCharsOrTooLongItems.length;
            this.openSuggestConfirm({ value: 'replace_invalid_chars', text: (this.$t('replace_invalid_chars')) + ' (' + n + ')' }, true);
        },
        batchAddPrefixStartsWithNumber: function() {
            var n = this.startsWithNumberItems.length;
            this.openSuggestConfirm({ value: 'add_prefix_starts_with_number', text: (this.$t('add_prefix_starts_with_number')) + ' (' + n + ')' }, true);
        },
        closeSuggestConfirm: function() {
            this.suggestConfirmDialog = false;
            this.suggestConfirmActionType = null;
            this.suggestConfirmActionLabel = '';
            this.suggestConfirmCount = 0;
            this.suggestConfirmScopeAll = false;
        },
        confirmApplySuggestion: function() {
            var vm = this;
            var actionType = vm.suggestConfirmActionType;
            var scopeAll = vm.suggestConfirmScopeAll;
            vm.closeSuggestConfirm();
            if (!actionType) return;
            var items = vm.getSuggestAffectedItems(actionType, scopeAll);
            var renames = [];
            items.forEach(function(item) {
                var newName = vm.suggestNewName(item, actionType, vm.batchPrefix);
                if (newName && newName !== item.name) {
                    renames.push({ old_name: item.name, new_name: newName });
                }
            });
            if (renames.length > 0) {
                vm.submitRenames(renames);
            } else {
                vm.applySuggestionToSelection(actionType, scopeAll);
            }
        },
        applySuggestionToSelection: function(actionType, scopeAll) {
            var vm = this;
            if (!actionType) return;
            var items = vm.getSuggestAffectedItems(actionType, scopeAll);
            items.forEach(function(item) {
                var newName = vm.suggestNewName(item, actionType, vm.batchPrefix);
                vm.$set(vm.proposedNewNames, item.name, newName);
            });
        },
        updateProposedName: function(name, value) {
            this.$set(this.proposedNewNames, name, value);
        },
        resetRowSuggestion: function(item) {
            this.$set(this.proposedNewNames, item.name, this.getDefaultSuggestion(item));
        },
        openApplyConfirm: async function() {
            this.pendingRenamesCount = this.renamesToApply.length;
            this.applyError = '';
            var confirmed = await PageConfirm.ask({
                title: this.$t('apply_renames'),
                message: this.$t('confirm_apply_renames', { count: this.pendingRenamesCount }),
                confirmLabel: this.$t('apply')
            });
            if (confirmed) {
                this.applyRenames();
            }
        },
        closeApplyConfirm: function() {
            this.applyConfirmDialog = false;
            this.applyError = '';
        },
        submitRenames: function(renames) {
            var vm = this;
            if (!renames || renames.length === 0) {
                vm.closeApplyConfirm();
                return;
            }
            var valid = vm.validateNewNames(renames);
            if (!valid.valid) {
                vm.applyError = valid.message;
                return;
            }
            vm.renameLoading = true;
            vm.applyError = '';
            var url = CI.base_url + '/api/variables/rename/' + vm.projectId + '/' + encodeURIComponent(vm.fid);
            axios.post(url, { renames: renames })
                .then(function(response) {
                    vm.renameLoading = false;
                    var data = response.data || {};
                    if (data.errors && data.errors.length > 0) {
                        vm.applyError = data.errors[0].message || vm.$t('failed');
                        return;
                    }
                    vm.closeApplyConfirm();
                    vm.fetchValidation();
                    if (vm.$store && vm.$store.dispatch) {
                        vm.$store.dispatch('loadVariables', { dataset_id: vm.projectId, fid: vm.fid });
                    }
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', (vm.$t('variables_renamed')));
                    }
                })
                .catch(function(err) {
                    vm.renameLoading = false;
                    vm.applyError = (err.response && err.response.data && err.response.data.message) ? err.response.data.message : (vm.$t('failed'));
                });
        },
        applyRenames: function() {
            var vm = this;
            var renames = vm.renamesToApply;
            if (renames.length === 0) {
                vm.closeApplyConfirm();
                return;
            }
            vm.submitRenames(renames);
        },
        goToVariables: function() {
            this.$router.push('/variables/' + this.fid);
        },
        fetchValidation: function() {
            var vm = this;
            if (!vm.projectId || !vm.fid) return;
            vm.loading = true;
            vm.error = '';
            var base = CI.base_url + '/api/datafiles/';
            var sid = vm.projectId;
            var fid = encodeURIComponent(vm.fid);
            Promise.all([
                axios.get(base + 'columns_diff/' + sid + '/' + fid),
                axios.get(base + 'invalid_variable_names/' + sid + '/' + fid)
            ])
                .then(function(responses) {
                    vm.loading = false;
                    var cols = responses[0].data;
                    var names = responses[1].data;
                    if (cols && cols.status === 'success') {
                        vm.columns_diff = cols.columns_diff || null;
                    } else {
                        vm.columns_diff = null;
                    }
                    if (names && names.status === 'success') {
                        vm.invalid_names = names.invalid_names || [];
                    } else {
                        vm.invalid_names = [];
                    }
                    if ((cols && cols.status !== 'success') || (names && names.status !== 'success')) {
                        vm.error = vm.$t('failed');
                    }
                })
                .catch(function(err) {
                    vm.loading = false;
                    vm.error = (err.response && err.response.data && err.response.data.message) ? err.response.data.message : (vm.$t('failed'));
                });
        },
        suggestNewName: function(item, actionType, prefix) {
            var name = (item.name && String(item.name).trim()) || '';
            if (!name) return name;
            prefix = prefix || 'V_';
            if (actionType === 'add_prefix_leading_underscore') {
                return prefix + name;
            }
            if (actionType === 'remove_leading_underscore') {
                return name.replace(/^_+/, '') || name;
            }
            if (actionType === 'replace_invalid_chars') {
                var out = name.replace(/[^a-zA-Z0-9_]/g, '_');
                if (!/^[a-zA-Z]/.test(out)) {
                    out = prefix + out;
                }
                return out.substring(0, 32);
            }
            if (actionType === 'add_prefix_starts_with_number') {
                return prefix + name;
            }
            return name;
        },
        removeUnmatchedRequest: function(dryRun) {
            var url = CI.base_url + '/api/datafiles/remove_unmatched_variables/' + this.projectId;
            return axios.post(url, { file_ids: [this.fid], dry_run: dryRun }).then(function(response) {
                var results = (response.data && response.data.results) || [];
                var r = results[0];
                if (!r) throw new Error('');
                if (r.status === 'failed') throw new Error(r.message || '');
                return r;
            });
        },
        errorMessage: function(err) {
            if (err && err.response && err.response.data && err.response.data.message) return err.response.data.message;
            if (err && err.message) return err.message;
            return this.$t('failed');
        },
        removeFromMetadata: function() {
            var vm = this;
            if (vm.columnsInDbNotInCsvCount === 0) return;
            vm.confirmRemove = true;
            vm.actionError = '';
            vm.removePreview = null;
            vm.removePreviewLoading = true;
            vm.removeUnmatchedRequest(true)
                .then(function(r) {
                    vm.removePreview = r;
                })
                .catch(function(err) {
                    vm.actionError = vm.errorMessage(err);
                })
                .then(function() {
                    vm.removePreviewLoading = false;
                });
        },
        confirmRemoveSubmit: function() {
            var vm = this;
            vm.actionLoading = true;
            vm.actionError = '';
            vm.removeUnmatchedRequest(false)
                .then(function(r) {
                    vm.actionLoading = false;
                    vm.confirmRemove = false;
                    vm.removePreview = null;
                    vm.$store.dispatch('loadVariables', { dataset_id: vm.projectId, fid: vm.fid }).then(function() {
                        vm.fetchValidation();
                    });
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', vm.$t('remove_unmatched_variables_done', { count: r.removed.length }));
                    }
                })
                .catch(function(err) {
                    vm.actionLoading = false;
                    vm.actionError = vm.errorMessage(err);
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', vm.actionError);
                    }
                });
        },
        cancelRemove: function() {
            this.confirmRemove = false;
            this.actionError = '';
            this.removePreview = null;
        },
        reasonLabel: function(reason) {
            var labels = {
                leading_underscore: this.$t('leading_underscore'),
                starts_with_number: this.$t('starts_with_number'),
                invalid_chars: this.$t('invalid_chars'),
                too_long: this.$t('too_long'),
                empty: this.$t('empty')
            };
            return labels[reason] || reason;
        }
    },
    template: `
        <div class="variables-validation-page container-fluid pt-5 mt-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div class="d-flex align-center vv-head-title">
                        <v-btn icon small class="mr-2" @click="goToVariables" :title="$t('variables')" :aria-label="$t('variables')">
                            <v-icon small>mdi-arrow-left</v-icon>
                        </v-btn>
                        <div>
                            <div class="page-card-title">{{ $t('variables_validation') }}</div>
                            <div class="page-card-sub" v-if="pageTitle">{{ pageTitle }}</div>
                        </div>
                    </div>
                </div>

                <div v-if="loading" class="page-empty-state">
                    <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
                    <div>{{ $t('loading') }}</div>
                </div>
                <div v-else-if="error" class="page-card-body">
                    <div class="vv-note is-error">{{ error }}</div>
                </div>
                <template v-else>
                    <v-tabs v-model="activeTab" class="vv-tabs">
                        <v-tab>
                            {{ $t('metadata_columns_diff') }}
                            <span v-if="columnsInDbNotInCsvCount > 0" class="vv-tab-count">{{ columnsInDbNotInCsvCount }}</span>
                        </v-tab>
                        <v-tab>
                            {{ $t('invalid_variable_names') }}
                            <span v-if="invalidNamesCount > 0" class="vv-tab-count">{{ invalidNamesCount }}</span>
                        </v-tab>
                    </v-tabs>

                    <v-tabs-items v-model="activeTab">
                        <v-tab-item>
                            <div v-if="!hasSyncMismatch" class="page-empty-state">
                                <v-icon size="40" class="vv-ok-icon">mdi-check-circle-outline</v-icon>
                                <div class="page-empty-title">{{ $t('variables_match_csv') }}</div>
                            </div>
                            <div v-else class="page-card-body">
                                <p class="vv-help">{{ $t('columns_in_db_not_in_csv_help') }}</p>
                                <table v-if="columnsInDbNotInCsvCount > 0" class="table table-sm page-table vv-table vv-sync-table">
                                    <thead>
                                        <tr>
                                            <th class="vv-num">#</th>
                                            <th>{{ $t('variable') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(name, index) in columnsInDbNotInCsv" :key="'sync-' + name">
                                            <td class="vv-num">{{ index + 1 }}</td>
                                            <td class="vv-name">{{ name }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="vv-actions" v-if="columnsInDbNotInCsvCount > 0">
                                    <v-btn class="page-btn page-btn-danger" outlined small @click="removeFromMetadata">
                                        <v-icon small>mdi-trash-can-outline</v-icon>{{ $t('remove_n_variables', { count: columnsInDbNotInCsvCount }) }}
                                    </v-btn>
                                </div>
                            </div>
                        </v-tab-item>

                        <v-tab-item>
                            <div v-if="!hasInvalidNames" class="page-empty-state">
                                <v-icon size="40" class="vv-ok-icon">mdi-check-circle-outline</v-icon>
                                <div class="page-empty-title">{{ $t('all_variable_names_valid') }}</div>
                            </div>
                            <div v-else class="page-card-body">
                                <div class="vv-note is-info vv-rules">
                                    <v-icon small>mdi-information-outline</v-icon>
                                    <div>
                                        <span class="vv-rules-title">{{ $t('invalid_variable_names_rules_title') }}</span>
                                        {{ $t('var_rule_start_letter') }} · {{ $t('var_rule_chars') }} · {{ $t('var_rule_max_length') }}
                                    </div>
                                </div>

                                <div v-if="hasBatchFixSections" class="vv-fix">
                                    <div class="vv-fix-head">
                                        <div>
                                            <div class="vv-fix-title">{{ $t('batch_fix') }}</div>
                                            <div class="vv-fix-note">{{ $t('batch_fix_note') }}</div>
                                        </div>
                                        <label class="vv-prefix">
                                            <span>{{ $t('prefix') }}</span>
                                            <input type="text" v-model="batchPrefix" class="vv-input vv-prefix-input">
                                        </label>
                                    </div>
                                    <div v-if="leadingUnderscoreItems.length > 0" class="vv-fix-row">
                                        <span class="page-group-count">{{ leadingUnderscoreItems.length }}</span>
                                        <span class="vv-fix-label">{{ $t('variables_with_leading_underscores') }}</span>
                                        <div class="vv-fix-actions">
                                            <v-btn class="page-btn" outlined small @click="batchRemoveLeadingUnderscore">{{ $t('remove_leading_underscore') }}</v-btn>
                                            <v-btn class="page-btn" outlined small @click="batchAddPrefixLeadingUnderscore">{{ $t('add_prefix_leading_underscore') }}</v-btn>
                                        </div>
                                    </div>
                                    <div v-if="invalidCharsOrTooLongItems.length > 0" class="vv-fix-row">
                                        <span class="page-group-count">{{ invalidCharsOrTooLongItems.length }}</span>
                                        <span class="vv-fix-label">{{ $t('variables_with_invalid_characters') }}</span>
                                        <div class="vv-fix-actions">
                                            <v-btn class="page-btn" outlined small @click="batchReplaceInvalidChars">{{ $t('replace_invalid_chars') }}</v-btn>
                                        </div>
                                    </div>
                                    <div v-if="startsWithNumberItems.length > 0" class="vv-fix-row">
                                        <span class="page-group-count">{{ startsWithNumberItems.length }}</span>
                                        <span class="vv-fix-label">{{ $t('variables_starting_with_number') }}</span>
                                        <div class="vv-fix-actions">
                                            <v-btn class="page-btn" outlined small @click="batchAddPrefixStartsWithNumber">{{ $t('add_prefix_starts_with_number') }}</v-btn>
                                        </div>
                                    </div>
                                </div>

                                <p class="vv-help">{{ $t('edit_new_name_help') }}</p>
                                <div v-if="applyError" class="vv-note is-error">{{ applyError }}</div>
                                <table class="table table-sm page-table vv-table vv-rename-table">
                                    <thead>
                                        <tr>
                                            <th class="vv-check-col">
                                                <input type="checkbox" class="vv-check" :checked="allInvalidSelected" @change="setSelectAll($event.target.checked)" :aria-label="$t('select_all')">
                                            </th>
                                            <th class="vv-num">#</th>
                                            <th>{{ $t('variable') }}</th>
                                            <th>{{ $t('issue') }}</th>
                                            <th>{{ $t('new_name') }}</th>
                                            <th class="vv-row-actions"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(item, index) in invalid_names" :key="'inv-' + item.name" :class="{ 'is-selected': isSelected(item.name) }">
                                            <td class="vv-check-col">
                                                <input type="checkbox" class="vv-check" :checked="isSelected(item.name)" @change="toggleSelect(item.name)" :aria-label="item.name">
                                            </td>
                                            <td class="vv-num">{{ index + 1 }}</td>
                                            <td class="vv-name">{{ item.name }}</td>
                                            <td><span class="vv-issue" :class="'is-' + item.reason">{{ reasonLabel(item.reason) }}</span></td>
                                            <td>
                                                <input type="text" class="vv-input vv-name-input" :value="proposedNewNames[item.name]" @input="updateProposedName(item.name, $event.target.value)" :placeholder="getDefaultSuggestion(item)">
                                            </td>
                                            <td class="vv-row-actions">
                                                <v-btn icon x-small @click="resetRowSuggestion(item)" :title="$t('reset')" :aria-label="$t('reset')">
                                                    <v-icon small>mdi-restore</v-icon>
                                                </v-btn>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div class="vv-actions">
                                    <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!hasPendingRenames" :loading="renameLoading" @click="openApplyConfirm">
                                        {{ $t('apply_rename') }} ({{ renamesToApply.length }})
                                    </v-btn>
                                </div>
                            </div>
                        </v-tab-item>
                    </v-tabs-items>
                </template>
            </v-card>

            <v-dialog v-model="confirmRemove" max-width="560" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{ $t('remove_unmatched_variables') }}</div>
                        <v-btn icon small @click="cancelRemove" :disabled="actionLoading" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div v-if="removePreviewLoading" class="d-flex align-center py-3">
                            <v-progress-circular indeterminate color="primary" size="20" width="2"></v-progress-circular>
                            <span class="ml-3">{{ $t('loading') }}</span>
                        </div>
                        <template v-else-if="removePreview">
                            <p class="page-dialog-help">{{ $t('remove_unmatched_variables_help') }}</p>
                            <div v-if="removePreview.status === 'skipped'" class="page-dialog-note">
                                {{ removePreview.message === 'no_csv' ? $t('unmatched_no_csv') : $t('unmatched_csv_unreadable') }}
                            </div>
                            <template v-else>
                                <div v-if="removePreview.removed.length" class="page-dialog-section">
                                    <div class="page-dialog-label">{{ $t('variables_to_remove') }} ({{ removePreview.removed.length }})</div>
                                    <div class="vv-chips">
                                        <span v-for="v in removePreview.removed" :key="'rm-' + v.uid" class="vv-chip">{{ v.name }}</span>
                                    </div>
                                </div>
                                <div v-else class="page-dialog-note">{{ $t('remove_unmatched_variables_none') }}</div>
                                <div v-if="removePreview.skipped_case.length" class="page-dialog-note is-warning">
                                    {{ $t('unmatched_skipped_case') }}:
                                    <span v-for="v in removePreview.skipped_case" :key="'sc-' + v.name" class="vv-pair"><code>{{ v.name }}</code> ≈ <code>{{ v.csv_column }}</code></span>
                                </div>
                                <div v-if="removePreview.skipped_weight.length" class="page-dialog-note is-warning">
                                    {{ $t('unmatched_skipped_weight') }}:
                                    <code v-for="v in removePreview.skipped_weight" :key="'sw-' + v.uid" class="mr-1">{{ v.name }}</code>
                                </div>
                            </template>
                        </template>
                        <div v-if="actionError" class="page-dialog-note is-error">{{ actionError }}</div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="cancelRemove" :disabled="actionLoading">{{ removableCount > 0 ? $t('cancel') : $t('close') }}</v-btn>
                        <v-btn v-if="!removePreviewLoading && removableCount > 0" class="page-btn" color="error" depressed small
                            :loading="actionLoading" @click="confirmRemoveSubmit">{{ $t('remove_n_variables', { count: removableCount }) }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
