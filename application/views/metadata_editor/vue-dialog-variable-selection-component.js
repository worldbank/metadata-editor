Vue.component('dialog-variable-selection', {
    props:['value',"selected_items","loading"],
    data() {
        return {
            selection:[],
            search:'',
            file_filter:'__all__',
            lastClickedIndex:null
        }
    },
    watch: {
        value: function (val) {
            if (val){
                this.selection = [];
                this.search = '';
                this.file_filter = '__all__';
                this.lastClickedIndex = null;
            }
        },
        search: function () {
            this.lastClickedIndex = null;
        },
        file_filter: function () {
            this.lastClickedIndex = null;
        }
    },
    methods: {   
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
                    var row = this.FilteredVariables[i];
                    if (row){
                        this.addUid(row.uid);
                    }
                }
            } else {
                this.toggleUid(item.uid);
            }
            this.lastClickedIndex = index;
        },
        selectAllVisible: function(){
            for (var i = 0; i < this.FilteredVariables.length; i++){
                this.addUid(this.FilteredVariables[i].uid);
            }
        },
        variableUid: function(item){
            if (!item){
                return null;
            }
            if (item.uid !== undefined && item.uid !== null && item.uid !== ''){
                return item.uid;
            }
            if (item.metadata && item.metadata.uid !== undefined){
                return item.metadata.uid;
            }
            return null;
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
        Variables(){
            var variablesByFile = this.$store.getters.getVariablesAll;
            if (!variablesByFile || typeof variablesByFile !== 'object'){
                return [];
            }

            var variables = [];
            for (var file in variablesByFile){
                var fileVars = variablesByFile[file];
                if (Array.isArray(fileVars)){
                    variables = variables.concat(fileVars);
                }
            }
            return variables;
        },
        FilteredVariables(){
            var search = (this.search || '').toLowerCase().trim();
            var fileFilter = this.file_filter;
            var out = [];

            for (var i = 0; i < this.Variables.length; i++){
                var item = this.Variables[i];
                var uid = this.variableUid(item);
                if (!item || uid === null){
                    continue;
                }
                if (fileFilter && fileFilter !== '__all__' && item.fid != fileFilter){
                    continue;
                }
                if (search){
                    var haystack = [
                        item.name,
                        item.labl,
                        item.fid,
                        item.vid
                    ].join(' ').toLowerCase();
                    if (haystack.indexOf(search) === -1){
                        continue;
                    }
                }
                out.push(item);
            }
            return out;
        },
        ProjectID(){
            return this.$store.state.project_id;
        }        
    },
    template: `
        <div class="vue-dialog-component">

            <v-dialog v-model="dialog" max-width="720" persistent content-class="page-dialog variable-selection-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div class="page-dialog-title">{{$t("variable_selection")}}</div>
                        <v-btn icon small @click="cancelDialog" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div class="vsel-toolbar">
                            <v-text-field
                                v-model="search"
                                class="vsel-search"
                                :placeholder="$t('search')"
                                outlined
                                dense
                                hide-details
                                clearable
                                prepend-inner-icon="mdi-magnify"
                            ></v-text-field>
                            <v-select
                                v-model="file_filter"
                                class="vsel-file"
                                :items="FileFilterItems"
                                item-text="file_name"
                                item-value="file_id"
                                outlined
                                dense
                                hide-details
                            ></v-select>
                            <v-btn class="page-btn" outlined small @click="selectAllVisible">{{$t("select_all")}}</v-btn>
                        </div>
                        <p class="page-dialog-help vsel-hint">{{$t("variable_selection_hint")}}</p>

                        <div class="vsel-list">
                            <div v-if="loading" class="vsel-empty">
                                <v-progress-circular indeterminate color="primary" size="20" width="2" class="mr-2"></v-progress-circular>
                                {{$t("loading")}}
                            </div>
                            <div v-else-if="FilteredVariables.length==0" class="vsel-empty">{{$t("no_variables_selected")}}</div>
                            <div
                                v-for="(item,index) in FilteredVariables"
                                :key="variableUid(item)"
                                class="vsel-row"
                                :class="{ 'is-selected': isSelected(variableUid(item)), 'is-included': isItemIncluded(variableUid(item)) }"
                                @click="toggleRow(item, index, $event)"
                            >
                                <input
                                    type="checkbox"
                                    :checked="isSelected(variableUid(item)) || isItemIncluded(variableUid(item))"
                                    :disabled="isItemIncluded(variableUid(item))"
                                    :id="'vg-var-'+variableUid(item)"
                                    @click.stop="toggleRow(item, index, $event)"
                                />
                                <label :for="'vg-var-'+variableUid(item)" class="vsel-text" @click.prevent>
                                    <span class="vsel-name">{{item.name}}</span>
                                    <span class="vsel-label">{{item.labl}}</span>
                                </label>
                                <span class="vsel-fid">{{item.fid}}</span>
                            </div>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <span class="page-dialog-actions-start vsel-count" v-if="selection.length">{{$tc('variables_selected_count', selection.length, {count: selection.length})}}</span>
                        <v-btn class="page-btn" outlined small @click="cancelDialog">{{$t("cancel")}}</v-btn>
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!selection.length" @click="applySelection">{{$t("select")}}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        
        </div>
    `
});
