/**
 * Server-paged read-only frequency table for migrated variables.
 */
Vue.component('paged-frequencies-grid', {
    props: {
        sid: {type: [Number, String], required: true},
        uid: {type: [Number, String], required: true},
        pageLimit: {type: Number, default: 50},
        isWeighted: {type: Boolean, default: false},
        showWeighted: {type: Boolean, default: false},
        invalrngValues: {type: Array, default: function() { return []; }}
    },
    data: function() {
        return {
            rows: [],
            total: 0,
            loading: false,
            pagingBusy: false,
            pageIndex: 0,
            pageCursors: [null],
            nextCursor: null,
            listSort: 'freq',
            listDir: 'desc',
            pageFreqSum: 0,
            pageFreqWgtdSum: 0,
            // Valid cases of the whole variable from the server (all pages); the percent
            // denominator. Page sums are only a fallback for older responses (P1-6).
            validFreqTotal: null,
            validFreqWgtdTotal: null
        };
    },
    created: function() {
        this.loadToken = 0;
    },
    mounted: function() {
        this.bootstrap();
    },
    beforeDestroy: function() {
        this.loadToken++;
    },
    watch: {
        uid: function(newUid, oldUid) {
            if (newUid && String(newUid) !== String(oldUid)) {
                this.loadToken++;
                this.resetPaging();
                this.bootstrap();
            }
        }
    },
    methods: {
        apiBase: function() {
            return CI.base_url + '/api/variables/' + this.sid + '/' + this.uid + '/frequencies';
        },
        resetPaging: function() {
            this.pageIndex = 0;
            this.pageCursors = [null];
            this.nextCursor = null;
            this.listSort = 'freq';
            this.listDir = 'desc';
        },
        bootstrap: function() {
            var block = this.$store.state.variable_values;
            var uid = Number(this.uid);
            if (block && Number(block.uid) === uid && block.frequencies
                && this.pageIndex === 0) {
                var storeSort = block.frequencies.sort || 'freq';
                var storeDir = block.frequencies.dir || (storeSort === 'value' ? 'asc' : 'desc');
                var storeItems = block.frequencies.items || [];
                if (this.listSort === storeSort && this.listDir === storeDir
                    && storeItems.length <= this.pageLimit) {
                    this.applyPage(block.frequencies);
                    return;
                }
            }
            this.loadPage();
        },
        reload: function() {
            this.resetPaging();
            return this.loadPage();
        },
        applyPage: function(page) {
            this.rows = (page.items || []).map(function(row) {
                return {
                    value: row.value,
                    labl: row.labl || null,
                    freq: row.freq,
                    freq_wgtd: row.freq_wgtd,
                    is_missing: row.is_missing ? 1 : 0
                };
            });
            this.total = page.total || this.rows.length;
            this.validFreqTotal = (page.valid_freq_total !== undefined && page.valid_freq_total !== null) ? Number(page.valid_freq_total) : null;
            this.validFreqWgtdTotal = (page.valid_freq_wgtd_total !== undefined && page.valid_freq_wgtd_total !== null) ? Number(page.valid_freq_wgtd_total) : null;
            this.nextCursor = page.next_cursor || null;
            if (page.sort) {
                this.listSort = page.sort;
            }
            if (page.dir) {
                this.listDir = page.dir;
            }
            this.recalcPageTotals();
            this.loading = false;
            this.$emit('total', this.total);
        },
        recalcPageTotals: function() {
            var freqSum = 0;
            var wgtdSum = 0;
            var rows = this.rows || [];
            for (var i = 0; i < rows.length; i++) {
                var row = rows[i];
                if (row.is_missing || this.isMissingValue(row.value)) {
                    continue;
                }
                freqSum += Number(row.freq) || 0;
                if (row.freq_wgtd !== undefined && row.freq_wgtd !== null) {
                    wgtdSum += Number(row.freq_wgtd) || 0;
                }
            }
            this.pageFreqSum = freqSum;
            this.pageFreqWgtdSum = wgtdSum;
        },
        loadPage: function() {
            var vm = this;
            if (!vm.sid || !vm.uid) {
                return Promise.resolve();
            }
            vm.loading = true;
            var params = {
                with_labels: 1,
                limit: vm.pageLimit,
                sort: vm.listSort,
                dir: vm.listDir
            };
            var cursor = vm.pageCursors[vm.pageIndex];
            if (cursor) {
                params.cursor = cursor;
            }
            var token = ++vm.loadToken;
            var requestUid = String(vm.uid);
            return axios.get(vm.apiBase(), {params: params})
                .then(function(response) {
                    if (token !== vm.loadToken || String(vm.uid) !== requestUid) {
                        return;
                    }
                    vm.applyPage(response.data || {});
                })
                .catch(function(err) {
                    if (token !== vm.loadToken) {
                        return;
                    }
                    vm.loading = false;
                    // Keep the previous page visible; emptying looked like "no frequencies" (P1-9).
                    var msg = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : (vm.$t('failed') || 'Could not load frequencies');
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
                });
        },
        loadPageByIndex: function(targetIndex) {
            var vm = this;
            if (vm.pagingBusy) {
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
                        : (vm.$t('failed') || 'Could not load frequencies');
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
            if (!this.nextCursor || this.pagingBusy) {
                return;
            }
            this.pageCursors = this.pageCursors.slice(0, this.pageIndex + 1);
            this.pageCursors.push(this.nextCursor);
            this.pageIndex++;
            this.loadPage();
        },
        goPrevPage: function() {
            if (this.pageIndex < 1 || this.pagingBusy) {
                return;
            }
            this.pageIndex--;
            this.loadPage();
        },
        setListSort: function(sort, dir) {
            this.listSort = sort;
            this.listDir = dir;
            this.pageIndex = 0;
            this.pageCursors = [null];
            this.nextCursor = null;
            this.loadPage();
        },
        sortByValueHeader: function() {
            if (this.listSort === 'value') {
                this.setListSort('value', this.listDir === 'asc' ? 'desc' : 'asc');
                return;
            }
            this.setListSort('value', 'asc');
        },
        sortByFreqHeader: function() {
            if (this.listSort === 'freq') {
                this.setListSort('freq', this.listDir === 'asc' ? 'desc' : 'asc');
                return;
            }
            this.setListSort('freq', 'desc');
        },
        isMissingValue: function(value) {
            var vals = this.invalrngValues || [];
            for (var i = 0; i < vals.length; i++) {
                if (vals[i] == value) {
                    return true;
                }
            }
            return false;
        },
        rowIsMissing: function(row) {
            return row.is_missing == 1 || this.isMissingValue(row.value);
        },
        rowPercent: function(row) {
            var denominator = this.validFreqTotal !== null ? this.validFreqTotal : this.pageFreqSum;
            if (this.rowIsMissing(row) || !denominator) {
                return 0;
            }
            var percent = (Number(row.freq) / denominator) * 100;
            return Number.isInteger(percent) ? percent : percent.toFixed(1);
        },
        rowPercentWeighted: function(row) {
            var denominator = this.validFreqWgtdTotal !== null ? this.validFreqWgtdTotal : this.pageFreqWgtdSum;
            if (this.rowIsMissing(row) || !denominator) {
                return 0;
            }
            var percent = (Number(row.freq_wgtd) / denominator) * 100;
            return Number.isInteger(percent) ? percent : percent.toFixed(1);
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
            return this.pageIndex > 0 && !this.pagingBusy;
        },
        hasNextPage: function() {
            return !!this.nextCursor && !this.pagingBusy;
        },
        hasFirstPage: function() {
            return this.hasPrevPage;
        },
        hasLastPage: function() {
            return this.pageIndex < this.lastPageIndex && !this.pagingBusy;
        },
        /** Hide the range and page buttons when every frequency fits on one page. */
        footerVisible: function() {
            if (!(this.total > 0)) {
                return false;
            }
            return this.total > this.pageLimit || this.pageIndex > 0 || !!this.nextCursor;
        },
        valueSortIcon: function() {
            if (this.listSort !== 'value') {
                return '';
            }
            return this.listDir === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down';
        },
        freqSortIcon: function() {
            if (this.listSort !== 'freq') {
                return '';
            }
            return this.listDir === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down';
        }
    },
    template: `
        <div class="paged-frequencies-grid mb-3">
            <div class="categories-grid-shell border">
                <div v-if="loading && !rows.length" class="p-3 text-center text-secondary">{{$t('loading')}}...</div>
                <table v-else class="table table-sm variable-frequencies variable-freq-table mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th role="button" style="cursor:pointer;user-select:none" @click="sortByValueHeader">{{$t('value')}}<v-icon v-if="valueSortIcon" x-small class="ml-1">{{valueSortIcon}}</v-icon></th>
                            <th>{{$t('label')}}</th>
                            <th role="button" style="cursor:pointer;user-select:none" @click="sortByFreqHeader">{{$t('cases')}}<v-icon v-if="freqSortIcon" x-small class="ml-1">{{freqSortIcon}}</v-icon></th>
                            <th v-if="isWeighted">{{$t('weighted')}}</th>
                            <th>&nbsp;</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="'freq-'+row.value">
                            <td>{{row.value}}</td>
                            <td>{{row.labl}}</td>
                            <td>{{row.freq}}</td>
                            <td v-if="isWeighted">{{row.freq_wgtd}}</td>
                            <td style="min-width:80px;">
                                <div v-if="rowIsMissing(row)">{{$t('missing')}}</div>
                                <div v-else>
                                    <div class="variable-freq-bar" v-if="!isWeighted || !showWeighted">
                                        <span class="variable-freq-track" role="progressbar" :aria-valuenow="rowPercent(row)" aria-valuemin="0" aria-valuemax="100"><span class="variable-freq-fill" :style="'width: ' + rowPercent(row) + '%'"></span></span>
                                        <span class="variable-freq-pct">{{rowPercent(row)}}%</span>
                                    </div>
                                    <div class="variable-freq-bar" v-if="isWeighted && showWeighted">
                                        <span class="variable-freq-track" role="progressbar" :aria-valuenow="rowPercentWeighted(row)" aria-valuemin="0" aria-valuemax="100"><span class="variable-freq-fill" :style="'width: ' + rowPercentWeighted(row) + '%'"></span></span>
                                        <span class="variable-freq-pct">{{rowPercentWeighted(row)}}%</span>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="footerVisible" class="categories-grid-footer thead-light d-flex align-items-center px-2">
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
        </div>
    `
});
