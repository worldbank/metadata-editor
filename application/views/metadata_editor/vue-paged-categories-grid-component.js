/**
 * Server-paged category editor for migrated variables.
 *
 * Owns fetch (cursor pagination), column filters, codebook drag-reorder, cell edit,
 * add/delete — all via the categories API. Does not mutate variable.var_catgry_labels
 * (that would trip the variable documentation autosave).
 *
 * Value labels only. Missing values are declared in the Missing values section
 * (variable-missing-values).
 */
Vue.component('paged-categories-grid', {
    props: {
        sid: {type: [Number, String], required: true},
        uid: {type: [Number, String], required: true},
        pageLimit: {type: Number, default: 100}
    },
    data: function() {
        return {
            rows: [],
            total: 0,
            loading: false,
            pagingBusy: false,
            savingOrder: false,
            save_status: '',
            pageIndex: 0,
            pageCursors: [null],
            nextCursor: null,
            listSort: 'sort_order',
            listDir: 'asc',
            viewSorted: false,
            // Search box: contains-match on value or label (API `q`)
            searchQuery: '',
            // Snapshot of values on the page before an edit batch (for deletes)
            pageValueKeys: {},
            // Stable row identity so editing value does not remount inputs
            nextRowCid: 1
        };
    },
    created: function() {
        // Per instance, so flush / cancel work (a debounced Vue method is bound by Vue and
        // loses them; review P1-4 / P1-10 / P1-15).
        this.cellInputDebounced = _.debounce(this.saveCellEdits, 500);
        this.onFilterInputDebounced = _.debounce(this.runFilterReload, 300);
        this.pendingCellsUid = null;
        this.loadToken = 0;
    },
    mounted: function() {
        this.bootstrap();
    },
    beforeDestroy: function() {
        this.loadToken++;
        if (this.cellInputDebounced) {
            this.cellInputDebounced.flush();
        }
        if (this.onFilterInputDebounced && this.onFilterInputDebounced.cancel) {
            this.onFilterInputDebounced.cancel();
        }
    },
    watch: {
        uid: function(newUid, oldUid) {
            if (newUid && String(newUid) !== String(oldUid)) {
                // Save a pending cell edit for the variable being left while its rows are
                // still here, then show nothing of it under the new one (review P1-4).
                if (this.cellInputDebounced) {
                    this.cellInputDebounced.flush();
                }
                this.rows = [];
                this.pageValueKeys = {};
                this.searchQuery = '';
                this.resetPaging();
                this.bootstrap();
            }
        }
    },
    methods: {
        apiBase: function(uid) {
            return CI.base_url + '/api/variables/' + this.sid + '/' + (uid || this.uid) + '/categories';
        },
        resetPaging: function() {
            this.pageIndex = 0;
            this.pageCursors = [null];
            this.nextCursor = null;
            this.listSort = 'sort_order';
            this.listDir = 'asc';
            this.viewSorted = false;
        },
        /**
         * Prefer the include= page from the variable click when it is a complete
         * codebook-order first page that fits one screen; otherwise fetch.
         */
        bootstrap: function() {
            var block = this.$store.state.variable_values;
            var uid = Number(this.uid);
            if (block && Number(block.uid) === uid && block.categories
                && this.pageIndex === 0
                && this.listSort === 'sort_order'
                && (!block.categories.sort || block.categories.sort === 'sort_order')
                && !block.categories.truncated
                && (block.categories.total || 0) <= this.pageLimit
                && !this.hasFilters) {
                this.applyPage(block.categories);
                return;
            }
            this.loadPage();
        },
        reload: function() {
            this.resetPaging();
            return this.loadPage();
        },
        allocRowCid: function() {
            return this.nextRowCid++;
        },
        emptyRow: function(sortOrder) {
            return {
                _cid: this.allocRowCid(),
                value: '',
                labl: '',
                sort_order: typeof sortOrder === 'number' ? sortOrder : 0
            };
        },
        /**
         * Keep one blank input row when there are no categories so the grid
         * is ready to type into without requiring Add row first.
         */
        ensureEditableRow: function() {
            if (this.rows.length === 0 && this.total === 0 && !this.hasFilters) {
                this.rows = [this.emptyRow(0)];
            }
        },
        applyPage: function(page) {
            var rows = page.items || [];
            this.rows = rows.map(function(row) {
                return {
                    _cid: this.allocRowCid(),
                    value: row.value,
                    labl: row.labl || '',
                    sort_order: typeof row.sort_order === 'number' ? row.sort_order : (parseInt(row.sort_order, 10) || 0)
                };
            }.bind(this));

            this.pageValueKeys = {};
            this.rows.forEach(function(row) {
                if (row.value !== undefined && row.value !== null && String(row.value) !== '') {
                    this.pageValueKeys[String(row.value)] = true;
                }
            }.bind(this));
            this.total = page.total || rows.length;
            this.nextCursor = page.next_cursor || null;
            if (page.sort) {
                this.listSort = page.sort;
            }
            if (page.dir) {
                this.listDir = page.dir;
            }
            this.viewSorted = false;
            this.loading = false;
            this.ensureEditableRow();
            // A new page starts at its first row, not where the last one was scrolled to.
            if (this.$refs.scroll) {
                this.$refs.scroll.scrollTop = 0;
            }
            this.$emit('total', this.total);
        },
        loadPage: function() {
            var vm = this;
            if (!vm.sid || !vm.uid) {
                return Promise.resolve();
            }
            vm.loading = true;
            var params = {
                limit: vm.pageLimit,
                sort: vm.listSort,
                dir: vm.listDir
            };
            var cursor = vm.pageCursors[vm.pageIndex];
            if (cursor) {
                params.cursor = cursor;
            }
            var q = (vm.searchQuery || '').trim();
            if (q) {
                params.q = q;
            }
            var requestUid = String(vm.uid);
            var token = ++vm.loadToken;
            return axios.get(vm.apiBase(), {params: params})
                .then(function(response) {
                    if (token !== vm.loadToken || String(vm.uid) !== requestUid) {
                        return; // destroyed or moved to another variable
                    }
                    vm.applyPage(response.data || {});
                })
                .catch(function(err) {
                    if (token !== vm.loadToken) {
                        return;
                    }
                    vm.loading = false;
                    var msg = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : (vm.$t('failed') || 'Could not load categories');
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                });
        },
        onFilterInput: function() {
            if (this.onFilterInputDebounced) {
                this.onFilterInputDebounced();
            }
        },
        clearSearch: function() {
            if (this.onFilterInputDebounced && this.onFilterInputDebounced.cancel) {
                this.onFilterInputDebounced.cancel();
            }
            this.searchQuery = '';
            this.runFilterReload();
        },
        runFilterReload: function() {
            this.pageIndex = 0;
            this.pageCursors = [null];
            this.nextCursor = null;
            this.viewSorted = false;
            this.loadPage();
        },
        loadPageByIndex: function(targetIndex) {
            var vm = this;
            if (vm.pagingBusy || vm.viewSorted) {
                return Promise.resolve();
            }
            targetIndex = Math.max(0, targetIndex);
            vm.pagingBusy = true;
            vm.pageIndex = 0;
            vm.pageCursors = [null];
            vm.nextCursor = null;

            var step = function() {
                return vm.loadPage().then(function() {
                    if (vm.pageIndex >= targetIndex || !vm.nextCursor) {
                        vm.pagingBusy = false;
                        return;
                    }
                    vm.pageCursors = vm.pageCursors.slice(0, vm.pageIndex + 1);
                    vm.pageCursors.push(vm.nextCursor);
                    vm.pageIndex++;
                    return step();
                }).catch(function(err) {
                    vm.pagingBusy = false;
                    var msg = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : (vm.$t('failed') || 'Could not load categories');
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                });
            };
            return step();
        },
        goFirstPage: function() {
            this.loadPageByIndex(0);
        },
        goLastPage: function() {
            this.loadPageByIndex(this.lastPageIndex);
        },
        goNextPage: function() {
            if (!this.nextCursor || this.viewSorted || this.pagingBusy) {
                return;
            }
            this.pageCursors = this.pageCursors.slice(0, this.pageIndex + 1);
            this.pageCursors.push(this.nextCursor);
            this.pageIndex++;
            this.loadPage();
        },
        goPrevPage: function() {
            if (this.pageIndex < 1 || this.viewSorted || this.pagingBusy) {
                return;
            }
            this.pageIndex--;
            this.loadPage();
        },
        setListSort: function(sort, dir) {
            this.listSort = sort;
            this.listDir = dir || 'asc';
            this.viewSorted = false;
            this.pageIndex = 0;
            this.pageCursors = [null];
            this.nextCursor = null;
            this.loadPage();
        },
        resetCodebookOrder: function() {
            this.setListSort('sort_order', 'asc');
        },
        sortByValueHeader: function() {
            if (this.viewSorted) {
                this.setListSort('value', 'asc');
                return;
            }
            if (this.listSort === 'value') {
                this.setListSort('value', this.listDir === 'asc' ? 'desc' : 'asc');
                return;
            }
            this.setListSort('value', 'asc');
        },
        sortByLabelHeader: function() {
            // View-only sort of the current page; drag disabled until codebook order.
            var asc = !(this.viewSorted && this._labelSortAsc === false);
            this._labelSortAsc = asc;
            this.rows = this.rows.slice().sort(function(a, b) {
                var cmp = ('' + (a.labl || '')).localeCompare('' + (b.labl || ''), undefined, {
                    numeric: true,
                    sensitivity: 'base'
                });
                return asc ? cmp : -cmp;
            });
            this.viewSorted = true;
        },
        /**
         * Keep frequency-row labels in the store in sync so the frequencies
         * panel reflects category edits without a full refetch.
         */
        syncStoreLabels: function(body) {
            var block = this.$store.state.variable_values;
            if (!block || Number(block.uid) !== Number(this.uid) || !block.frequencies) {
                return;
            }
            if (body.delete_all) {
                this.$store.commit('variable_values_clear');
                return;
            }
            var labels = {};
            (body.upsert || []).forEach(function(row) {
                labels[String(row.value)] = row.labl || '';
            });
            var removed = {};
            (body.delete || []).forEach(function(value) {
                removed[String(value)] = true;
            });

            var frequencies = Object.assign({}, block.frequencies);
            frequencies.items = (frequencies.items || []).map(function(row) {
                var key = String(row.value);
                if (Object.prototype.hasOwnProperty.call(labels, key)) {
                    return Object.assign({}, row, {labl: labels[key]});
                }
                if (removed[key]) {
                    return Object.assign({}, row, {labl: null});
                }
                return row;
            });

            this.$store.commit('variable_values_set', {
                uid: block.uid,
                categories: block.categories,
                frequencies: frequencies
            });
        },
        patch: function(body, options) {
            var vm = this;
            options = options || {};
            // options.uid: save for that variable (an edit flushed after the grid moved on).
            var uid = options.uid || vm.uid;
            var other = String(uid) !== String(vm.uid);
            vm.save_status = 'saving';
            return axios.post(vm.apiBase(uid), body)
                .then(function(response) {
                    vm.save_status = 'saved';
                    if (other) {
                        return response; // nothing on screen belongs to that variable now
                    }
                    if (body.delete_all) {
                        vm.resetPaging();
                        vm.rows = [];
                        vm.total = 0;
                        vm.pageValueKeys = {};
                        vm.ensureEditableRow();
                        vm.$emit('total', 0);
                    } else if (!options.skipReload) {
                        vm.loadPage();
                    } else if (response.data && typeof response.data.total === 'number') {
                        vm.total = response.data.total;
                        vm.$emit('total', vm.total);
                    }
                    vm.syncStoreLabels(body);
                    if (!options.silent) {
                        EventBus.$emit('onSuccess', vm.$t('categories_saved') || 'Categories saved');
                    }
                    vm.$emit('saved', response.data);
                    return response;
                })
                .catch(function(err) {
                    vm.save_status = 'error';
                    console.log('paged categories patch failed', err);
                    EventBus.$emit('onFail', vm.$t('failed_to_save_categories') || 'Failed to save categories');
                    return Promise.reject(err);
                });
        },
        clearAll: function(options) {
            return this.patch({delete_all: true}, options || {});
        },
        addRow: function() {
            this.rows.push(this.emptyRow(this.total));
        },
        removeRow: function(index) {
            var row = this.rows[index];
            if (!row) {
                return;
            }
            var value = row.value;
            var hasValue = value !== undefined && value !== null && String(value) !== '';
            if (hasValue && !confirm(this.$t('confirm_delete') || 'Are you sure you want to delete this row?')) {
                return;
            }
            this.rows.splice(index, 1);
            this.ensureEditableRow();
            if (hasValue) {
                var vm = this;
                this.patch({delete: [value]}, {silent: true}).then(function() {
                    vm.pageValueKeys = {};
                    vm.rows.forEach(function(r) {
                        if (r.value !== undefined && r.value !== null && String(r.value) !== '') {
                            vm.pageValueKeys[String(r.value)] = true;
                        }
                    });
                    vm.ensureEditableRow();
                });
            }
        },
        onCellInput: function() {
            this.pendingCellsUid = this.uid;
            this.cellInputDebounced();
        },
        saveCellEdits: function() {
            if (this.savingOrder) {
                return;
            }
            var uid = this.pendingCellsUid || this.uid;
            this.pendingCellsUid = null;
            var previous = this.pageValueKeys || {};
            var upsert = [];
            var seen = {};
            var viewSorted = this.viewSorted;
            var pageStart = this.pageStartIndex;
            this.rows.forEach(function(row, index) {
                if (row.value === undefined || row.value === null || String(row.value) === '') {
                    return;
                }
                seen[String(row.value)] = true;
                var item = {value: row.value, labl: row.labl || ''};
                if (!viewSorted) {
                    item.sort_order = typeof row.sort_order === 'number'
                        ? row.sort_order
                        : (pageStart + index);
                }
                upsert.push(item);
            });
            var deleted = [];
            Object.keys(previous).forEach(function(value) {
                if (!seen[value]) {
                    deleted.push(value);
                }
            });
            var body = {};
            if (upsert.length) {
                body.upsert = upsert;
            }
            if (deleted.length) {
                body.delete = deleted;
            }
            if (!body.upsert && !body.delete) {
                return;
            }
            var vm = this;
            this.patch(body, {skipReload: true, silent: true, uid: uid}).then(function() {
                if (String(uid) === String(vm.uid)) {
                    vm.pageValueKeys = seen;
                }
            });
        },
        onDragEnd: function() {
            if (!this.allowDrag || this.savingOrder) {
                return;
            }
            var rows = this.rows || [];
            var orders = rows.map(function(row) {
                return typeof row.sort_order === 'number' ? row.sort_order : (parseInt(row.sort_order, 10) || 0);
            }).sort(function(a, b) { return a - b; });

            var upsert = [];
            for (var i = 0; i < rows.length; i++) {
                if (rows[i].value === undefined || rows[i].value === null || String(rows[i].value) === '') {
                    continue;
                }
                rows[i].sort_order = orders[i];
                upsert.push({
                    value: rows[i].value,
                    labl: rows[i].labl || '',
                    sort_order: orders[i]
                });
            }
            if (!upsert.length) {
                return;
            }
            this.savingOrder = true;
            var vm = this;
            this.patch({upsert: upsert}, {skipReload: true, silent: true})
                .then(function() { vm.savingOrder = false; })
                .catch(function() { vm.savingOrder = false; });
        }
    },
    computed: {
        pageStartIndex: function() {
            return this.pageIndex * this.pageLimit;
        },
        pageStartDisplay: function() {
            if (!(this.total > 0) || !this.rows.length) {
                return 0;
            }
            return this.pageStartIndex + 1;
        },
        pageEndDisplay: function() {
            if (!(this.total > 0)) {
                return 0;
            }
            return this.pageStartIndex + this.rows.length;
        },
        lastPageIndex: function() {
            return Math.max(0, Math.ceil(this.total / this.pageLimit) - 1);
        },
        hasPrevPage: function() {
            return this.pageIndex > 0 && !this.viewSorted && !this.pagingBusy;
        },
        hasNextPage: function() {
            return !!this.nextCursor && !this.viewSorted && !this.pagingBusy;
        },
        hasFirstPage: function() {
            return this.hasPrevPage;
        },
        hasLastPage: function() {
            return this.pageIndex < this.lastPageIndex && !this.viewSorted && !this.pagingBusy;
        },
        hasFilters: function() {
            return !!(this.searchQuery || '').trim();
        },
        // Reordering a filtered subset would scramble the codebook order.
        allowDrag: function() {
            return this.listSort === 'sort_order' && !this.viewSorted && !this.hasFilters;
        },
        valueSortIcon: function() {
            if (this.listSort !== 'value' || this.viewSorted) {
                return '';
            }
            return this.listDir === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down';
        }
    },
    template: `
        <div class="paged-categories-grid">
            <div class="categories-grid-shell border">
                <div class="categories-grid-toolbar thead-light d-flex align-items-center px-2">
                    <div class="categories-grid-search-wrap">
                        <div class="variables-header-search categories-grid-search" :title="$t('search_value_or_label')">
                            <v-icon small class="variables-header-search-icon" aria-hidden="true">mdi-magnify</v-icon>
                            <input type="search" class="variables-header-search-input"
                                v-model="searchQuery"
                                autocomplete="off"
                                :aria-label="$t('search_value_or_label')"
                                @input="onFilterInput"
                                @keydown.esc="clearSearch"
                            />
                            <button v-show="searchQuery" type="button" class="variables-header-search-clear"
                                :title="$t('clear')" :aria-label="$t('clear')" @click="clearSearch">
                                <v-icon x-small>mdi-close-circle</v-icon>
                            </button>
                        </div>
                    </div>
                    <span v-if="viewSorted" class="text-secondary ml-2 text-nowrap" style="font-size:11px;">{{$t('view_sorted_hint') || 'View sorted — drag disabled'}}</span>
                    <v-btn v-if="listSort!=='sort_order' || viewSorted" x-small text color="primary" class="ml-1" @click="resetCodebookOrder">{{$t('codebook_order') || 'Codebook order'}}</v-btn>
                    <div class="ml-auto d-flex align-items-center categories-grid-nav">
                        <v-btn icon x-small :disabled="!hasFirstPage" :title="$t('first') || 'First'" @click="goFirstPage"><v-icon small>mdi-page-first</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasPrevPage" :title="$t('previous') || 'Previous'" @click="goPrevPage"><v-icon small>mdi-chevron-left</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasNextPage" :title="$t('next') || 'Next'" @click="goNextPage"><v-icon small>mdi-chevron-right</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasLastPage" :title="$t('last') || 'Last'" @click="goLastPage"><v-icon small>mdi-page-last</v-icon></v-btn>
                    </div>
                </div>

                <div v-if="loading && !rows.length && !hasFilters" class="p-3 text-center text-secondary">{{$t('loading')}}...</div>
                <div v-else ref="scroll" class="categories-grid-scroll">
                <table class="table table-striped table-sm mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th style="width:24px"></th>
                            <th role="button" style="cursor:pointer;user-select:none" @click="sortByValueHeader">{{$t('value')}}<v-icon v-if="valueSortIcon" x-small class="ml-1">{{valueSortIcon}}</v-icon></th>
                            <th role="button" style="cursor:pointer;user-select:none" @click="sortByLabelHeader">{{$t('label')}}</th>
                            <th style="width:32px"></th>
                        </tr>
                    </thead>
                    <tbody is="draggable" :list="rows" tag="tbody" handle=".handle" :disabled="!allowDrag" @end="onDragEnd">
                        <tr v-for="(row, index) in rows" :key="'cat-'+row._cid">
                            <td>
                                <span v-if="allowDrag" class="move-row handle"><i class="fas fa-grip-vertical"></i></span>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    v-model="row.value"
                                    @input="onCellInput"
                                />
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    v-model="row.labl"
                                    @input="onCellInput"
                                />
                            </td>
                            <td>
                                <v-icon class="v-delete-icon" @click="removeRow(index)">mdi-trash-can-outline</v-icon>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
                <div v-if="hasFilters && !loading && !rows.length" class="p-3 text-center text-secondary categories-grid-no-match">
                    {{$t('no_categories_match', { q: searchQuery.trim() })}}
                    <v-btn x-small text color="primary" @click="clearSearch">{{$t('clear_search')}}</v-btn>
                </div>

                <div class="categories-grid-footer thead-light d-flex align-items-center px-2">
                    <span class="text-secondary text-nowrap" style="font-size:11px;">
                        {{$t('showing_n_of_m', { from: pageStartDisplay, to: pageEndDisplay, total: total })}}
                    </span>
                    <div class="ml-auto d-flex align-items-center categories-grid-nav">
                        <v-btn icon x-small :disabled="!hasFirstPage" :title="$t('first') || 'First'" @click="goFirstPage"><v-icon small>mdi-page-first</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasPrevPage" :title="$t('previous') || 'Previous'" @click="goPrevPage"><v-icon small>mdi-chevron-left</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasNextPage" :title="$t('next') || 'Next'" @click="goNextPage"><v-icon small>mdi-chevron-right</v-icon></v-btn>
                        <v-btn icon x-small :disabled="!hasLastPage" :title="$t('last') || 'Last'" @click="goLastPage"><v-icon small>mdi-page-last</v-icon></v-btn>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-center">
                <v-btn @click="addRow" class="m-2" text small><v-icon>mdi-plus</v-icon>{{$t('add_row')}}</v-btn>
            </div>
        </div>
    `
});
