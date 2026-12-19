Vue.component('variable-groups', {    
    data() {
        return {            
            project_id:project_sid,
            project_idno:project_idno,
            project_type:project_type,
            showDialog:false,            
            activeItem: null,
            treeActiveItem:[],
            treeItemOpen:[-1],
            tree:[],
            conceptColumns:{
                "key": "variable_groups.concepts",
                "title": this.$t("concepts"),
                "type": "array",
                "props": [
                    {
                    "key": "concept",
                    "title": this.$t("concept"),
                    "type": "string",
                    "prop_key": "study_desc.study_info.keywords.keyword",
                    "help_text": this.$t("concept_help"),
                    "display_type": "text"
                    },
                    {
                    "key": "vocab",
                    "title": this.$t("vocabulary"),
                    "type": "string",
                    "prop_key": "study_desc.study_info.keywords.vocab",
                    "help_text": this.$t("vocabulary_help"),
                    "display_type": "text"
                    },
                    {
                    "key": "uri",
                    "title": this.$t("url"),
                    "type": "string",
                    "prop_key": "study_desc.study_info.keywords.uri",
                    "help_text": this.$t("vocabulary_uri_help"),
                    "rules": {
                    "is_uri": true
                    },
                    "display_type": "text"
                    }
                ]                        
            },
            custom_fields:[ "variable_groups.variables", "variable_groups.variable_groups"],
            is_saving:false,
            is_dirty:false,
            savedSnapshot:null,
            snapshotSource:null,
            rootOpened:false,
            variables_loading:false,
            variables_load_attempted:false
        }
    }, 
    mounted: function () {
        this.$nextTick(function(){
            if (typeof resize_variable_list === 'function') {
                resize_variable_list();
            }
        });
        this.markSaved();
        this.openRoot();
        this.ensureAllVariablesLoaded();
        window.addEventListener('beforeunload', this.handleBeforeUnload);
    },
    beforeDestroy: function () {
        window.removeEventListener('beforeunload', this.handleBeforeUnload);
    },
    beforeRouteLeave: function (to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    beforeRouteUpdate: function (to, from, next) {
        this.showUnsavedMessage().then(next);
    },
    watch: {       
        'VariableGroups': {
            deep: true,
            handler: function () {
                this.syncDirty();
            }
        },
        'VariableGroups.length': function () {
            this.openRoot();
        },
        treeActiveItem: function (val) {
            if (!val || !val.length){
                return;
            }
            this.setActiveByVgid(val[0]);
        },
        ProjectDataFiles: function () {
            this.ensureAllVariablesLoaded();
        }
    }, 
    methods: {
        /** The treeview ignores open keys for nodes without children, so the root is opened once the groups have loaded. */
        openRoot: function () {
            if (this.rootOpened || !this.VariableGroups.length){
                return;
            }
            this.rootOpened = true;
            this.$nextTick(function () {
                if (this.treeItemOpen.indexOf(-1) === -1){
                    this.treeItemOpen = this.treeItemOpen.concat([-1]);
                }
            });
        },
        showUnsavedMessage: function () {
            if (this.is_dirty){
                return PageConfirm.leaveUnsaved(this);
            }
            return Promise.resolve(true);
        },
        handleBeforeUnload: function (event) {
            if (!this.is_dirty){
                return;
            }
            event.preventDefault();
            event.returnValue = this.$t("confirm_unsaved_changes");
            return event.returnValue;
        },
        /** JSON of the groups without empty values, so fields the form fills in empty don't count as edits. */
        groupsSnapshot: function () {
            var prune = function (value) {
                if (Array.isArray(value)){
                    var list = value.map(prune).filter(function (v) { return v !== undefined; });
                    return list.length ? list : undefined;
                }
                if (value && typeof value === 'object'){
                    var out = {};
                    Object.keys(value).sort().forEach(function (key) {
                        var v = prune(value[key]);
                        if (v !== undefined){
                            out[key] = v;
                        }
                    });
                    return Object.keys(out).length ? out : undefined;
                }
                if (value === null || value === undefined || value === ''){
                    return undefined;
                }
                return value;
            };
            return JSON.stringify(prune(this.VariableGroups || []) || []);
        },
        syncDirty: function () {
            // the store replaces the list when the groups load from the server: that is the saved state
            if (this.savedSnapshot === null || this.snapshotSource !== this.VariableGroups){
                this.markSaved();
                return;
            }
            this.is_dirty = this.groupsSnapshot() !== this.savedSnapshot;
        },
        markSaved: function () {
            this.snapshotSource = this.VariableGroups;
            this.savedSnapshot = this.groupsSnapshot();
            this.is_dirty = false;
        },
        uidInList: function (list, uid) {
            if (!list){
                return false;
            }
            for (var i = 0; i < list.length; i++){
                if (list[i] == uid){
                    return true;
                }
            }
            return false;
        },
        ensureAllVariablesLoaded: async function () {
            var vm = this;
            var dataFiles = vm.$store.state.data_files || [];
            if (dataFiles.length === 0) {
                return;
            }
            var variables = vm.$store.state.variables || {};
            var needsLoad = dataFiles.some(function (file) {
                return !Array.isArray(variables[file.file_id]);
            });
            if (!needsLoad || vm.variables_load_attempted || vm.variables_loading) {
                return;
            }
            vm.variables_loading = true;
            vm.variables_load_attempted = true;
            try {
                await vm.$store.dispatch('loadAllVariables', { dataset_id: vm.$store.state.project_id });
            } catch (e) {
                console.error('Failed to load variables for variable groups', e);
                vm.variables_load_attempted = false;
            } finally {
                vm.variables_loading = false;
            }
        },
        openVariableDialog: async function () {
            var dataFiles = this.$store.state.data_files || [];
            var variables = this.$store.state.variables || {};
            var hasAny = dataFiles.some(function (file) {
                return Array.isArray(variables[file.file_id]) && variables[file.file_id].length > 0;
            });
            if (!hasAny) {
                this.variables_load_attempted = false;
            }
            await this.ensureAllVariablesLoaded();
            this.showDialog = true;
        },
        treeClick: function(item){
            this.activeItem = item;
        },
        setActiveByVgid: function (vgid) {
            if (vgid == -1){
                this.activeItem = this.treeItems[0];
                return;
            }
            var found = this.findGroupByVgid(vgid);
            if (found){
                this.activeItem = found;
            }
        },
        findGroupByVgid: function (vgid) {
            var found = null;
            var walk = function (items) {
                if (!items || found){
                    return;
                }
                for (var i = 0; i < items.length; i++){
                    if (items[i].vgid == vgid){
                        found = items[i];
                        return;
                    }
                    walk(items[i].variable_groups);
                }
            };
            walk(this.VariableGroups);
            return found;
        },
        findParentListAndIndex: function (vgid) {
            var found = null;
            var search = function (list) {
                if (!list || found){
                    return;
                }
                for (var i = 0; i < list.length; i++){
                    if (list[i].vgid == vgid){
                        found = { list: list, index: i };
                        return;
                    }
                    search(list[i].variable_groups);
                }
            };
            search(this.VariableGroups);
            return found;
        },
        newGroupPayload: function () {
            return {
                "vgid": 'VG' + (this.getMaxVgId() + 1),
                "group_type": "pragmatic",
                "label": this.$t("new_variable_group"),
                "variables": [],
                "variable_groups": []
            };
        },
        addGroup: function(){
            var newGroup = this.newGroupPayload();
            var addToRoot = !this.activeItem || this.activeItem.vgid == -1;

            if (addToRoot){
                this.VariableGroups.push(newGroup);
            } else {
                if (!this.activeItem.variable_groups){
                    this.$set(this.activeItem, 'variable_groups', []);
                }
                this.activeItem.variable_groups.push(newGroup);
                if (this.treeItemOpen.indexOf(this.activeItem.vgid) === -1){
                    this.treeItemOpen.push(this.activeItem.vgid);
                }
            }

            this.activeItem = newGroup;
            this.treeActiveItem = [newGroup.vgid];
        },
        removeGroup: async function(){
            if (!this.canRemoveGroup){
                return;
            }
            const confirmed = await PageConfirm.ask({
                title: this.$t('delete'),
                message: this.$t("delete_variable_group_confirm"),
                confirmLabel: this.$t('delete'),
                danger: true
            });
            if (!confirmed){
                return;
            }
            this.removeGroupByVGID(this.activeItem.vgid);
            this.activeItem = null;
            this.treeActiveItem = [-1];
        },
        removeGroupByVGID: function(vgid){
            var loc = this.findParentListAndIndex(vgid);
            if (loc){
                loc.list.splice(loc.index, 1);
            }
        },
        moveGroup: function (delta) {
            if (!this.activeItem || this.activeItem.vgid == -1){
                return;
            }
            var loc = this.findParentListAndIndex(this.activeItem.vgid);
            if (!loc){
                return;
            }
            var newIndex = loc.index + delta;
            if (newIndex < 0 || newIndex >= loc.list.length){
                return;
            }
            var item = loc.list.splice(loc.index, 1)[0];
            loc.list.splice(newIndex, 0, item);
            this.activeItem = item;
            this.treeActiveItem = [item.vgid];
        },
        removeVariable: function(uid){
            if (!this.activeItem || !this.activeItem.variables){
                return;
            }
            var vars = this.activeItem.variables;
            for (var i = vars.length - 1; i >= 0; i--){
                if (vars[i] == uid){
                    vars.splice(i, 1);
                }
            }
        },
        removeMissingVariables: function () {
            var missing = this.MissingVariableUids;
            if (!this.activeItem || !this.activeItem.variables || !missing.length){
                return;
            }
            var vars = this.activeItem.variables;
            for (var i = vars.length - 1; i >= 0; i--){
                if (this.uidInList(missing, vars[i])){
                    vars.splice(i, 1);
                }
            }
        },
        fileName: function (fid) {
            var files = this.ProjectDataFiles;
            for (var i = 0; i < files.length; i++){
                if (files[i].file_id == fid){
                    return files[i].file_name || fid;
                }
            }
            return fid;
        },

        getMaxVgId: function(){
            var max = 0;
            var findMax = function(items){
                if (!items){
                    return;
                }
                for (var i = 0; i < items.length; i++){
                    var item = items[i];
                    if (item && item.vgid){
                        var match = String(item.vgid).match(/^VG(\d+)$/i);
                        if (match){
                            var n = parseInt(match[1], 10);
                            if (n > max){
                                max = n;
                            }
                        }
                    }
                    if (item && item.variable_groups){
                        findMax(item.variable_groups);
                    }
                }
            };
            findMax(this.VariableGroups);
            return max;
        },
        saveVariableGroups: function()
        {
            if (this.is_saving){
                return;
            }
            var vm = this;
            vm.is_saving = true;
            var url = CI.base_url + '/api/variable_groups/' + vm.project_id;
            var form_data = {
                'variable_groups': this.VariableGroups
            };

            axios.post(url, form_data)
            .then(function () {
                vm.markSaved();
                EventBus.$emit('onSuccess', vm.$t("saved"));
            })
            .catch(function (error) {
                var message = '';
                if (error.response && error.response.data && error.response.data.message){
                    message = error.response.data.message;
                }else{
                    message = error.message;
                }
                EventBus.$emit('onFail', vm.$t("failed_to_save_changes") + (message ? ': ' + message : ''));
            })
            .then(function () {
                vm.is_saving = false;
            });
        },
        OnVariableSelection: function(selected){
            this.showDialog = false;
            if (!this.activeItem || !selected || !selected.length){
                return;
            }
            if (!this.activeItem.variables){
                this.$set(this.activeItem, 'variables', []);
            }
            var existing = this.activeItem.variables;
            for (var i = 0; i < selected.length; i++){
                if (!this.uidInList(existing, selected[i])){
                    existing.push(selected[i]);
                }
            }
        },
        findTemplateByItemKey: function (items,key){
            let item=null;
            let found=false;
            let i=0;

            if (!items){
                return null;
            }

            while(!found && i<items.length){
                
                if (items[i].key==key){
                    item=items[i];
                    found=true;
                }else{
                    if (items[i].items){
                        item=this.findTemplateByItemKey(items[i].items,key);
                        if (item){
                            found=true;
                        }
                    }
                }
                i++;                        
            }
            return item;
        },
        update: function (key, value)
        {
            key=key.replace('variable_groups.','');
            if (key.indexOf(".") !== -1 && this.activeItem[key]){
                delete this.activeItem[key];
            }
            Vue.set(this.activeItem,key,value);
        },
        updateSection: function (obj)
        {
            this.update(obj.key,obj.value);
        },

        localValue: function(key)
        {
            key=key.replace('variable_groups.','');
            return _.get(this.activeItem,key);
        },
    },
    computed: {
        ProjectDataFiles(){
            return this.$store.state.data_files || [];
        },
        treeItems(){
            return [
                {
                    'vgid': -1,
                    'label': this.$t("variable_groups"),
                    'variable_groups': this.VariableGroups
                }
            ];
        },
        VariableGroups(){
            if (!Array.isArray(this.$store.state.variable_groups)){
                this.$store.state.variable_groups = [];
            }
            return this.$store.state.variable_groups;
        },
        groupCount(){
            var count = 0;
            var walk = function (items) {
                if (!items){
                    return;
                }
                for (var i = 0; i < items.length; i++){
                    count++;
                    walk(items[i].variable_groups);
                }
            };
            walk(this.VariableGroups);
            return count;
        },
        canRemoveGroup(){
            return this.activeItem && this.activeItem.vgid != -1;
        },
        canMoveUp(){
            if (!this.canRemoveGroup){
                return false;
            }
            var loc = this.findParentListAndIndex(this.activeItem.vgid);
            return loc && loc.index > 0;
        },
        canMoveDown(){
            if (!this.canRemoveGroup){
                return false;
            }
            var loc = this.findParentListAndIndex(this.activeItem.vgid);
            return loc && loc.index < loc.list.length - 1;
        },
        ActiveItemVariables(){
            if (this.activeItem && this.activeItem.variables){
                return this.activeItem.variables;
            }
            return [];
        },
        Variables(){
            var $variablesByFile = this.$store.getters.getVariablesAll;
            if (!$variablesByFile || typeof $variablesByFile !== 'object'){
                return [];
            }

            var ActiveItemVariables = this.ActiveItemVariables;
            var $variables = [];

            for (var $file in $variablesByFile){
                if (!Array.isArray($variablesByFile[$file])){
                    continue;
                }
                for (var $i = 0; $i < $variablesByFile[$file].length; $i++){
                    var $variable = $variablesByFile[$file][$i];
                    if ($variable && this.uidInList(ActiveItemVariables, $variable.uid)){
                        $variables.push($variable);
                    }
                }
            }
            
            return $variables;
        },
        AllVariablesLoaded(){
            var variables = this.$store.state.variables || {};
            return !this.variables_loading && this.ProjectDataFiles.every(function (file) {
                return Array.isArray(variables[file.file_id]);
            });
        },
        /** uids listed on the group that match no variable in the project's data files */
        MissingVariableUids(){
            if (!this.AllVariablesLoaded){
                return [];
            }
            var found = this.Variables.map(function (v) { return v.uid; });
            var vm = this;
            return this.ActiveItemVariables.filter(function (uid) {
                return !vm.uidInList(found, uid);
            });
        },
        
        VariableGroupTemplate(){
                let key='variable_groups';
                if (!this.$store.state.formTemplate || !this.$store.state.formTemplate.template){
                    return null;
                }
                let items=this.$store.state.formTemplate.template.items;
                let item=this.findTemplateByItemKey(items,key);
                if (!item){
                    return item;
                }

                item=_.cloneDeep(item);
                let vgid=this.findTemplateByItemKey(item.items,'variable_groups.vgid');
                if (vgid){
                    // the tree and other groups refer to a group by its id
                    vgid.is_readonly=true;
                }
                let group_type=this.findTemplateByItemKey(item.items,'variable_groups.group_type');
                if (group_type){
                    // the schema only accepts the listed codes: store the code, not "Label [code]"
                    group_type.enum_store_column='code';
                    if (Array.isArray(group_type.enum) && group_type.enum.length>0){
                        group_type.display_type='dropdown';
                    }
                }
                return item;        
        },

        VariableGroupTypeField(){

            let key='variable_groups.group_type';
            if (!this.$store.state.formTemplate || !this.$store.state.formTemplate.template){
                return {
                    "key": "group_type",
                    "title": this.$t("variable_group_type"),
                    "type": "string",
                    "prop_key": "variable_groups.group_type",
                    "help_text": this.$t("variable_group_type_help"),
                    "display_type": "text"
                };
            }
            let items=this.$store.state.formTemplate.template.items;
            let group_type_field=this.findTemplateByItemKey(items,key);
            
            if (group_type_field){
                return group_type_field;
            }

            return {
                "key": "group_type",
                "title": this.$t("variable_group_type"),
                "type": "string",
                "prop_key": "variable_groups.group_type",
                "help_text": this.$t("variable_group_type_help"),
                "display_type": "text"
            }
        },

    },
    template: `
        <div class="variable-groups-component container-fluid pt-5 mt-5">
            <dialog-variable-selection v-model="showDialog" :selected_items="ActiveItemVariables" :loading="variables_loading" @selected="OnVariableSelection"></dialog-variable-selection>

            <v-card class="page-card vg-card page-fill-height">
                <div class="page-card-head">
                    <div>
                        <div class="page-card-title">{{$t("variable_groups")}}</div>
                        <div class="page-card-sub">
                            {{$tc('variable_groups_count', groupCount, {count: groupCount})}}
                            <span v-if="is_dirty" class="vg-unsaved">· {{$t("unsaved_changes")}}</span>
                        </div>
                    </div>
                    <div class="page-card-actions">
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!is_dirty || is_saving" :loading="is_saving" @click="saveVariableGroups">
                            {{$t("save_variable_groups")}}
                        </v-btn>
                    </div>
                </div>

                <div class="vg-layout">
                    <aside class="vg-tree-panel">
                        <div class="vg-panel-head">
                            <span class="vg-panel-title">{{$t("groups")}}</span>
                            <div class="vg-panel-actions">
                                <v-btn icon small @click="addGroup" :title="$t('add_group')" :aria-label="$t('add_group')"><v-icon small>mdi-plus</v-icon></v-btn>
                                <v-btn icon small class="vg-btn-danger" :disabled="!canRemoveGroup" @click="removeGroup" :title="$t('delete')" :aria-label="$t('delete')"><v-icon small>mdi-trash-can-outline</v-icon></v-btn>
                                <v-btn icon small :disabled="!canMoveUp" @click="moveGroup(-1)" :title="$t('move_up')" :aria-label="$t('move_up')"><v-icon small>mdi-arrow-up</v-icon></v-btn>
                                <v-btn icon small :disabled="!canMoveDown" @click="moveGroup(1)" :title="$t('move_down')" :aria-label="$t('move_down')"><v-icon small>mdi-arrow-down</v-icon></v-btn>
                            </div>
                        </div>
                        <div class="vg-tree">
                            <v-treeview
                                :items="treeItems"
                                activatable dense
                                :active.sync="treeActiveItem"
                                :open.sync="treeItemOpen"
                                item-key="vgid"
                                item-text="label"
                                expand-icon="mdi-chevron-down"
                                item-children="variable_groups">

                                <template #label="{ item }">
                                    <span @click="treeClick(item)" :title="item.label" class="tree-item-label">{{item.label}}</span>
                                </template>

                                <template v-slot:prepend="{ item, open }">
                                    <v-icon small v-if="item.vgid==-1">mdi-file-tree-outline</v-icon>
                                    <v-icon small v-else>{{ open ? 'mdi-folder-open-outline' : 'mdi-folder-outline' }}</v-icon>
                                </template>
                            </v-treeview>
                        </div>
                    </aside>

                    <section class="vg-detail">
                        <div v-if="VariableGroups.length==0" class="page-empty-state">
                            <v-icon size="40">mdi-folder-outline</v-icon>
                            <div class="page-empty-title">{{$t("no_variable_groups")}}</div>
                            <v-btn class="page-btn mt-2" outlined small @click="addGroup"><v-icon small>mdi-plus</v-icon>{{$t("add_group")}}</v-btn>
                        </div>

                        <div v-else-if="!activeItem || activeItem.vgid==-1" class="page-empty-state">
                            <v-icon size="40">mdi-folder-outline</v-icon>
                            <div>{{$t("select_group_hint")}}</div>
                        </div>

                        <div v-else class="section-form vg-form">
                            <div v-if="VariableGroupTemplate && VariableGroupTemplate.items">
                            <div v-for="(column,idx_col) in VariableGroupTemplate.items" :key="column.key"  v-if="custom_fields.indexOf(column.key)<0">
                                <template v-if="column.type=='section'">
                                    <form-section
                                        :parentElement="activeItem"
                                        :value="localValue(column.key)"
                                        :columns="column.items"
                                        :title="column.title"
                                        :path="column.key"
                                        :field="column"
                                        @sectionUpdate="updateSection($event)"
                                    ></form-section>
                                </template>
                                <template v-else>
                                    <form-input
                                        :value="localValue(column.key)"
                                        :field="column"
                                        @input="update(column.key, $event)"
                                    ></form-input>
                                </template>
                            </div>
                            </div>

                            <div class="vg-section">
                                <div class="vg-section-head">
                                    <span class="vg-section-title">{{$t("variables")}}</span>
                                    <span class="vg-count">{{Variables.length}}</span>
                                    <v-spacer></v-spacer>
                                    <v-btn class="page-btn" outlined small :loading="variables_loading" @click="openVariableDialog">
                                        <v-icon small>mdi-plus</v-icon>{{$t("add_variables")}}
                                    </v-btn>
                                </div>
                                <table class="table page-table vg-variables-table" v-if="Variables.length>0">
                                    <thead>
                                        <tr>
                                            <th>{{$t("file")}}</th>
                                            <th>{{$t("name")}}</th>
                                            <th>{{$t("label")}}</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="variable in Variables" :key="variable.uid">
                                            <td class="vg-file" :title="variable.fid">{{fileName(variable.fid)}}</td>
                                            <td class="vg-name">{{variable.name}}</td>
                                            <td>{{variable.labl}}</td>
                                            <td class="vg-row-actions">
                                                <v-btn icon x-small class="vg-btn-danger" @click="removeVariable(variable.uid)" :title="$t('remove')" :aria-label="$t('remove')">
                                                    <v-icon small>mdi-trash-can-outline</v-icon>
                                                </v-btn>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <div v-else-if="MissingVariableUids.length==0" class="vg-empty-note">{{$t("no_variables_selected")}}</div>
                                <div v-if="MissingVariableUids.length>0" class="vg-missing-note">
                                    <v-icon small>mdi-alert-outline</v-icon>
                                    <span>{{$tc('variables_not_found_count', MissingVariableUids.length, {count: MissingVariableUids.length})}}</span>
                                    <v-btn text x-small color="error" @click="removeMissingVariables">{{$t("remove")}}</v-btn>
                                </div>
                            </div>

                            <div class="vg-section">
                                <div class="vg-section-head">
                                    <span class="vg-section-title">{{$t("concepts")}}</span>
                                </div>
                                <table-grid-component
                                    v-model="activeItem.concepts"
                                    :columns="conceptColumns.props"
                                    >
                                </table-grid-component>
                            </div>
                        </div>
                    </section>
                </div>
            </v-card>
        </div>
    `
});
