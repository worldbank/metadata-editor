Vue.component('dialog-variable-selection', {
    // Picker for variable groups. Searches and pages through the API (name / label, one
    // data file or all), so the project's variables are never all loaded in the browser.
    props:['value',"selected_items"],
    data() {
        return {
            selection:[],
            search:'',
            file_filter:'__all__',
            lastClickedIndex:null,
            rows:[],
            total:0,
            is_loading:false,
            load_error:'',
            request_seq:0
        }
    },
    created: function () {
        this.searchDebounced = _.debounce(this.reload, 300);
    },
    beforeDestroy: function () {
        this.searchDebounced.cancel();
    },
    watch: {
        value: function (val) {
            if (val){
                this.selection = [];
                this.search = '';
                this.file_filter = '__all__';
                this.lastClickedIndex = null;
                this.reload();
            }
        },
        search: function () {
            this.lastClickedIndex = null;
            this.searchDebounced();
        },
        file_filter: function () {
            this.lastClickedIndex = null;
            this.searchDebounced.cancel();
            this.reload();
        }
    },
    methods: {
        PAGE_SIZE: function(){
            return 100;
        },
        reload: function(){
            this.rows = [];
            this.total = 0;
            return this.fetchPage(0);
        },
        loadMore: function(){
            if (this.is_loading || !this.hasMore){
                return;
            }
            return this.fetchPage(this.rows.length);
        },
        fetchPage: function(offset){
            var vm = this;
            if (!vm.ProjectID){
                return Promise.resolve();
            }
            // Only the latest request may fill the list (typing fires several).
            var seq = ++vm.request_seq;
            var url = CI.base_url + '/api/variables/' + vm.ProjectID;
            if (vm.file_filter && vm.file_filter !== '__all__'){
                url += '/' + encodeURIComponent(vm.file_filter);
            }
            var params = { offset: offset, limit: vm.PAGE_SIZE() };
            var q = (vm.search || '').trim();
            if (q){
                params.q = q;
            }
            vm.is_loading = true;
            vm.load_error = '';
            return axios.get(url, { params: params })
                .then(function (res) {
                    if (seq !== vm.request_seq){
                        return;
                    }
                    var chunk = (res.data && res.data.variables) ? res.data.variables : [];
                    vm.rows = offset === 0 ? chunk : vm.rows.concat(chunk);
                    vm.total = (res.data && res.data.total !== undefined) ? Number(res.data.total) : vm.rows.length;
                })
                .catch(function (err) {
                    if (seq !== vm.request_seq){
                        return;
                    }
                    vm.load_error = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : vm.$t('failed');
                })
                .then(function () {
                    if (seq === vm.request_seq){
                        vm.is_loading = false;
                    }
                });
        },
        applySelection: function(){
            this.dialog = false;
            this.$emit('selected', this.selection.slice());
            this.selection = [];
        },
        cancelDialog: function(){
            this.dialog = false;
            this.selection = [];
        },
        isItemIncluded(uid){
            if (!this.selected_items){
                return false;
            }
            for(var i=0; i<this.selected_items.length; i++){
                if (this.selected_items[i]==uid){
                    return true;
                }
            }
            return false;
        },
        isSelected: function(uid){
            for (var i = 0; i < this.selection.length; i++){
                if (this.selection[i] == uid){
                    return true;
                }
            }
            return false;
        },
        addUid: function(uid){
            if (this.isItemIncluded(uid) || this.isSelected(uid)){
                return;
            }
            this.selection.push(uid);
        },
        removeUid: function(uid){
            for (var i = this.selection.length - 1; i >= 0; i--){
                if (this.selection[i] == uid){
                    this.selection.splice(i, 1);
                }
            }
        },
        toggleUid: function(uid){
            if (this.isItemIncluded(uid)){
                return;
            }
            if (this.isSelected(uid)){
                this.removeUid(uid);
            } else {
                this.addUid(uid);
            }
        },
        toggleRow: function(item, index, event){
            if (!item || this.isItemIncluded(item.uid)){
                return;
            }
            if (event && event.shiftKey && this.lastClickedIndex !== null){
                var start = Math.min(this.lastClickedIndex, index);
                var end = Math.max(this.lastClickedIndex, index);
                for (var i = start; i <= end; i++){
                    var row = this.rows[i];
                    if (row){
                        this.addUid(row.uid);
                    }
                }
            } else {
                this.toggleUid(item.uid);
            }
            this.lastClickedIndex = index;
        },
        // Selects the rows loaded so far (use search / file to narrow, Load more to extend).
        selectAllVisible: function(){
            for (var i = 0; i < this.rows.length; i++){
                this.addUid(this.rows[i].uid);
            }
        },
        onListScroll: function(event){
            var el = event && event.target;
            if (el && el.scrollTop + el.clientHeight >= el.scrollHeight - 40){
                this.loadMore();
            }
        }
    },
    computed: {
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        },
        DataFiles(){
            return this.$store.state.data_files || [];
        },
        FileFilterItems(){
            return [{ file_id: '__all__', file_name: this.$t('all_data_files') }].concat(this.DataFiles);
        },
        hasMore(){
            return this.rows.length < this.total;
        },
        ProjectID(){
            return this.$store.state.project_id;
        }
    },
    template: `
        <div class="vue-dialog-component">

            <v-dialog v-model="dialog" width="700" persistent>
                <v-card>
                    <v-card-title class="text-h5 grey lighten-2 py-2">
                        {{$t("variable_selection")}}
                    </v-card-title>

                    <v-card-text class="pt-3 pb-0">
                    <div>
                        <div class="d-flex align-center mb-2" style="gap:12px;">
                            <v-text-field
                                v-model="search"
                                :label="$t('search')"
                                dense
                                hide-details
                                clearable
                                prepend-inner-icon="mdi-magnify"
                            ></v-text-field>
                            <v-select
                                v-model="file_filter"
                                :items="FileFilterItems"
                                item-text="file_name"
                                item-value="file_id"
                                :label="$t('data_files')"
                                dense
                                hide-details
                                style="max-width:240px;"
                            ></v-select>
                            <v-btn text small class="flex-shrink-0" :disabled="rows.length==0" @click="selectAllVisible">
                                {{$t("select_all")}}
                            </v-btn>
                        </div>
                        <div class="d-flex text-caption text-muted mb-1">
                            <span class="flex-grow-1">{{$t("variable_selection_hint")}}</span>
                            <span v-if="total>0">{{$t("showing")}} {{rows.length}} {{$t("of")}} {{total}}</span>
                        </div>

                        <div class="border" style="height:400px; overflow-y:auto;" @scroll="onListScroll">
                            <div v-if="load_error" class="text-center text-danger pa-4">{{load_error}}</div>
                            <div v-else-if="!is_loading && rows.length==0" class="text-center text-muted pa-4">
                                {{$t("no_matching_variables")}}
                            </div>
                            <div
                                v-for="(item,index) in rows"
                                :key="item.uid"
                                class="d-flex align-center px-2"
                                style="border-bottom:1px solid #e0e0e0; height:28px;"
                                :style="{
                                    cursor: isItemIncluded(item.uid) ? 'default' : 'pointer',
                                    background: (isSelected(item.uid) || isItemIncluded(item.uid)) ? '#f5f5f5' : 'transparent',
                                    opacity: isItemIncluded(item.uid) ? 0.6 : 1
                                }"
                                @click="toggleRow(item, index, $event)"
                            >
                                <input
                                    type="checkbox"
                                    class="mr-2"
                                    :checked="isSelected(item.uid) || isItemIncluded(item.uid)"
                                    :disabled="isItemIncluded(item.uid)"
                                    :id="'vg-var-'+item.uid"
                                    @click.stop="toggleRow(item, index, $event)"
                                />
                                <label :for="'vg-var-'+item.uid" class="text-normal mb-0 flex-grow-1 text-truncate" style="cursor:inherit;" @click.prevent>
                                    {{item.name}} — {{item.labl}}
                                </label>
                                <span class="text-muted ml-2">{{item.fid}}</span>
                            </div>
                            <div v-if="is_loading" class="d-flex align-center justify-center pa-3">
                                <v-progress-circular indeterminate color="primary" size="20" class="mr-2"></v-progress-circular>
                                <span>{{$t("loading")}}...</span>
                            </div>
                            <div v-else-if="hasMore && !load_error" class="text-center pa-2">
                                <v-btn text small @click="loadMore">{{$t("load_more")}}</v-btn>
                            </div>
                        </div>

                    </div>
                    </v-card-text>

                    <v-card-actions>
                    <span v-if="selection.length" class="text-caption text-muted ml-2">{{selection.length}} {{$t("selected")}}</span>
                    <v-spacer></v-spacer>
                    <v-btn text @click="cancelDialog">
                        {{$t("cancel")}}
                    </v-btn>
                    <v-btn color="primary" text @click="applySelection">
                        {{$t("select")}}
                    </v-btn>
                    </v-card-actions>
                </v-card>
                </v-dialog>

        </div>
    `
});
