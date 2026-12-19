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
                "var_respunit": "",
                "var_notes": "",
                "var_derivation": "",
                "var_security": "",
                "var_forward": "",
                "var_backward": "",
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
            variableMultipleSaved:{}, //last saved (or initial) values of variableMultiple, used to find edited fields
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
                "var_qstn_ivulnstr",
                "var_respunit",
                "var_notes",
                "var_derivation",
                "var_security",
                "var_forward",
                "var_backward",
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
            renameErrorMessage: ''
        }
    }, 
    created: async function(){
        this.fid=this.$route.params.file_id;
    },
    mounted: function () {
        var vm=this;
        this.$nextTick(function(){
            if (typeof resize_variable_list === 'function') {
                resize_variable_list();
            }
        });
        this.ensureVariablesLoaded().then(function(){
            setTimeout(function() {
                if (vm.variableSelectedCount() === 0) {
                    vm.editVariable(0);
                }
            }, 2000);
        });
    },
    watch: {
        '$route.params.file_id': function(newFileId) {
            if (newFileId && newFileId !== this.fid) {
                this.flushPendingSave();
                this.fid = newFileId;
                this.ensureVariablesLoaded();
            }
        },
        activeVariable: {            
            deep: true,
            handler(val,oldVal){
                if (this.page_action!="edit"){
                    return;
                }

                if (this.has_clicked_edit){
                    this.has_clicked_edit=false;
                    return;
                }

                //don't save initializing multi-variable selection
                if (this.is_initializing_multi){
                    return;
                }

                //don't save if navigating to a variable
                if (this.is_navigating){
                    return;
                }

                //don't save if val is null/undefined
                if (!val){
                    return;
                }

                if (this.variableSelectedCount()>1){
                    // For multi-variable, check if any actual changes were made
                    if (this.multiVariableChangedFields(val).length>0) {
                        //console.log("multi-variable CHANGE DETECTED");
                        this.saveVariableDebounce(val);
                    } else {
                        //console.log("multi-variable no change detected");
                    }
                    return;
                }

              // For single variable, compare with the original copy
              if (JSON.stringify(val)==JSON.stringify(this.variable_copy)){
                  //console.log("no change detected for single variable");
              }
              else{                
                this.saveVariableDebounce(val);                
              }
            }
          }
    },
    beforeDestroy: function() {
        this.flushPendingSave();
    },
    methods: {
        ensureVariablesLoaded: function() {
            var vm = this;
            if (!this.fid || !this.ProjectID) {
                return Promise.resolve();
            }
            var vars = this.$store.getters.getVariablesByFid(this.fid);
            if (vars !== undefined && Array.isArray(vars)) {
                vm.fetchColumnsDiff();
                return Promise.resolve();
            }
            this.variables_loading = true;
            return this.$store.dispatch('loadVariables', { dataset_id: this.ProjectID, fid: this.fid })
                .then(function() {
                    vm.variables_loading = false;
                    vm.fetchColumnsDiff();
                })
                .catch(function(err) {
                    vm.variables_loading = false;
                    console.log('error loading variables', err);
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
                    console.log('columns_diff / invalid_variable_names error', err);
                });
        },
        clearVariableSearch: function(){
            this.variable_search='';
        },
        reloadVariablesAfterBatchSumStats: function(){
            var vm = this;
            if (!vm.fid || !vm.ProjectID) return;
            vm.$store.dispatch('loadVariables', { dataset_id: vm.ProjectID, fid: vm.fid });
        },
        scrollToVariableBottom: function(){            
            document.getElementById('variables-table').scrollTop= document.getElementById('variables-table').scrollHeight;
        },
        scrollToVariable: function(idx=0){
            var id=this.edit_items[0];

            if (idx>0){
                id=idx;    
            }

            this.editVariable(id);
            
            var myElement = document.getElementById('v-'+id);
            var topPos = myElement.offsetTop - 100;

            document.getElementById('variables-rows').scrollTop = topPos;
            console.log("scroll to variable",id, myElement, topPos);
        },
        varNavigate: function(direction)
        {
            total_vars=this.variables.length-1;
            this.is_navigating = true;

            switch(direction) {
                case 'first':
                    this.edit_items=[0];
                  break;
                case 'prev':
                  if (this.edit_items[0]>0){
                    this.edit_items[0]=this.edit_items[0]-1;
                  }
                  break;
                case 'next':
                    if (this.edit_items[0]<total_vars){
                        this.edit_items[0]=this.edit_items[0]+1;
                    }
                    break;  
                case 'last':
                    this.edit_items[0]=total_vars;
                    break;  
              }
            
            this.scrollToVariable();
            
            // Reset the navigation flag after a short delay
            setTimeout(() => {
                this.is_navigating=false;
            }, 100);
        },
        spreadMetadata: async function ()
        {
            var vm = this;
            var dataFiles = vm.$store.state.data_files || [];
            var variables = vm.$store.state.variables || {};
            var allLoaded = dataFiles.length > 0 && dataFiles.every(function (file) {
                var vars = variables[file.file_id];
                return Array.isArray(vars);
            });
            if (allLoaded) {
                vm.showSpreadMetadataDialog = true;
                return;
            }
            vm.spread_metadata_loading = true;
            try {
                await vm.$store.dispatch('loadAllVariables', { dataset_id: vm.ProjectID });
                vm.showSpreadMetadataDialog = true;
            } catch (e) {
                console.error('Failed to load variables for spread metadata', e);
            } finally {
                vm.spread_metadata_loading = false;
            }
        },        
        onVariableNameFocus: function(index) {
            this.editingNameIndex = index;
            this.editingNameOld = this.variables[index] && this.variables[index].name ? String(this.variables[index].name) : '';
        },
        validateVariableNameForRename: function(name) {
            var n = (name && String(name).trim()) || '';
            if (n === '') return { valid: false, message: this.$t('variable_name_required') };
            if (n.length > 32) return { valid: false, message: this.$t('variable_name_too_long') };
            if (!/^[a-zA-Z]/.test(n)) return { valid: false, message: this.$t('variable_name_start_letter') };
            if (!/^[a-zA-Z0-9_]+$/.test(n)) return { valid: false, message: this.$t('variable_name_invalid_chars') };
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
            // Save variable via update endpoint (validates name change and rewrites CSV when name changed)
            var url = CI.base_url + '/api/variables/' + vm.dataset_id;
            axios.post(url, variable)
                .then(function (response) {
                    EventBus.$emit('onSuccess', vm.$t('variable_renamed'));
                    if (vm.edit_items.length === 1 && vm.edit_items[0] === index) {
                        vm.variable_copy = _.cloneDeep(vm.variables[index]);
                    }
                })
                .catch(function (error) {
                    var msg = (error.response && error.response.data && error.response.data.message) ? error.response.data.message : vm.$t('rename_failed');
                    variable.name = vm.editingNameOld;
                    vm.renameErrorMessage = msg;
                    vm.renameErrorDialog = true;
                });
        },
        changeCase: function()
        {
            var vm = this;
            vm.changeCaseUpdateStatus = vm.$t('applying');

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
                            EventBus.$emit("onSuccess", updated ? vm.$tc('variables_updated_count', updated, {count: updated}) : vm.$t('change_case_applied'));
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
                    var msg = (error.response && error.response.data && error.response.data.message) ? error.response.data.message : vm.$t('change_case_failed');
                    EventBus.$emit("onFail", msg);
                    vm.changeCaseUpdateStatus = "";
                });
        },
        editVariableMultiple: function(index,isShift=0)
        {
            this.flushPendingSave();
            if (isShift==1){
                start=this.getSelectionLastVariableIndex;
                end=index;

                if (start>end){
                    start=index;
                    end=this.getSelectionLastVariableIndex;
                }

                for(i=start;i<=end;i++){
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
            if (this.edit_items.includes(index)){
                return true;
            }
            return false;
        },
        editVariable:function(index)
        {
            this.flushPendingSave();
            this.exitEditMode();
            this.is_navigating = true;
            this.$nextTick().then(() => {
                this.page_action="edit";
                this.has_clicked_edit=true;
                this.edit_items=[index];
                this.variable_copy=_.cloneDeep(this.variables[index]);
                
                // Reset the flags after a short delay to ensure the watch doesn't trigger
                setTimeout(() => {
                    this.has_clicked_edit=false;
                    this.is_navigating=false;
                }, 100);
            });
        },
        addVariable:function()
        {
            this.variable_search="";
            this.page_action="edit";

            let url=CI.base_url + '/api/variables/create/'+vm.dataset_id;
            let new_var={
                    "vid": "V" + (this.MaxVariableID+1),
                    "sid": this.dataset_id,
                    "file_id": this.fid,
                    "fid":this.fid,
                    "name": this.$t("untitled"),
                    "labl": this.$t("untitled"),
                    "var_format":{
                        "type":''
                    },
                    "var_catgry": []
              }

            axios.post(url, 
                {
                    "variable": new_var
                }
            )
            .then(function (response) {
                variable=response.data.variable;
                new_var.uid=variable.uid;
                
                vm.scrollToVariableBottom();
                vm.$store.commit('variable_add',{fid:vm.fid, variable:new_var});
                newIdx=vm.variables.length -1;
                vm.editVariable(newIdx);
            })
            .catch(function (error) {
                console.log("error deleting variables",error);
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
        saveMultiSelectedVariables: function()
        {
            if(this.edit_items.length<=1){
                return;
            }

            //only fields edited by the user, a cleared field is saved as empty
            let changed_fields=this.multiVariableChangedFields(this.variableMultiple);

            if (changed_fields.length==0){
                return;
            }

            for(let i=0;i<this.edit_items.length;i++){
                let variable_=this.variables[this.edit_items[i]];
                let variable_copy=_.cloneDeep(variable_);
                //update key/values
                for(let k=0;k<changed_fields.length;k++){
                    let field_name=changed_fields[k];

                    if (this.isEmptyFieldValue(this.variableMultiple[field_name]) && field_name!=='var_wgt_id'){
                        Vue.set(variable_,field_name,Array.isArray(this.variableMultipleTemplate[field_name]) ? [] : '');
                        continue;
                    }

                    //key exists and is not null
                    if(this.variableMultiple[field_name]!=null || field_name==='var_wgt_id'){

                        if (field_name=='sum_stats_options'){
                            // Skip if the entire sum_stats_options is null (means all variables have different values)
                            if (this.variableMultiple[field_name] === null) {
                                continue;
                            }
                            let sum_stats_options_={}
                            sum_stats_keys=Object.keys(this.variableMultiple[field_name]);
                            
                            // Initialize with existing values from the variable
                            if (variable_.sum_stats_options) {
                                sum_stats_options_ = JSON.parse(JSON.stringify(variable_.sum_stats_options));
                            } else {
                                // If variable doesn't have sum_stats_options, initialize with template
                                sum_stats_options_ = JSON.parse(JSON.stringify(this.variableMultipleTemplate.sum_stats_options));
                            }
                            
                            for(s=0;s<sum_stats_keys.length;s++){
                                sum_stats_key=sum_stats_keys[s];
                                // Only update values that are not null (null means the values differ across variables)
                                if (this.variableMultiple[field_name][sum_stats_key] !== null){
                                    sum_stats_options_[sum_stats_key]=this.variableMultiple[field_name][sum_stats_key];
                                }
                            }
                            Vue.set(variable_,'sum_stats_options',sum_stats_options_);
                        }
                        else{

                            //don't apply weights to string variables
                            if (variable_.var_format && variable_.var_format.type=='character'){
                                if (field_name=='var_wgt' || field_name=='var_wgt_id'){
                                    continue;
                                }
                            }

                            if (field_name === 'var_wgt_id') {
                                var rawWgt = this.variableMultiple[field_name];
                                if (this.variableHasValidWeightId(rawWgt)) {
                                    Vue.set(variable_, 'var_wgt_id', JSON.parse(JSON.stringify(rawWgt)));
                                } else if (Object.prototype.hasOwnProperty.call(variable_, 'var_wgt_id')) {
                                    Vue.delete(variable_, 'var_wgt_id');
                                }
                                continue;
                            }

                            //variable_[field_name]=JSON.parse(JSON.stringify(this.variableMultiple[field_name]));
                            Vue.set(variable_,field_name,JSON.parse(JSON.stringify(this.variableMultiple[field_name])));
                        }
                    }
                }

                this.sanitizeVariableWeightFields(variable_);

                //skip if no changes
                if (JSON.stringify(variable_copy)==JSON.stringify(variable_)){                    
                    console.log("No changes detected for variable", variable_.name);
                    continue;
                }
                
                this.saveVariable(variable_);
            }

            this.variableMultipleSaved=_.cloneDeep(this.variableMultiple);
        },
        /** Run a pending debounced save now, before the selection it belongs to changes. */
        flushPendingSave: function() {
            // Vue binds methods, which drops lodash's flush(); use the original function
            return this.$options.methods.saveVariableDebounce.flush();
        },
        saveVariableDebounce: _.debounce(function(data) {
            
            //multiple variables selected
            if(this.edit_items.length>1){
                return this.saveMultiSelectedVariables();
            }

            //single variable
            return this.saveVariable(data);
        }, 500),
        saveVariable: function(data){///_.debounce(function(data) {
            vm=this;
            if (data && typeof data === 'object') {
                vm.sanitizeVariableWeightFields(data);
            }
            let url=CI.base_url + '/api/variables/'+vm.dataset_id;
            return axios.post(url, 
                data
            )
            .then(function (response) {
                EventBus.$emit('onSuccess', vm.$t('variable_saved'));
                // Update variable_copy only after successful save
                if (vm.edit_items.length === 1) {
                    vm.variable_copy = _.cloneDeep(vm.variables[vm.edit_items[0]]);
                }
            })
            .catch(function (error) {
                console.log(error);
                EventBus.$emit('onFail', vm.$t('failed_to_save_variable'));
            });
        }
        //}, 100)
        ,
        exitEditMode: function()
        {
            if (!this.edit_items[0]){
                return;
            }

            this.page_action="list";
            this.edit_items=[];
        },
        hasDataChanged: function(){
            if (this.edit_items.length === 0) return false;
            return JSON.stringify(this.variables[this.edit_items[0]])!==JSON.stringify(this.variable_copy);
        },
        /** True for null, '', [], {} and lists with only empty rows. */
        isEmptyFieldValue: function(value) {
            if (value === null || value === undefined || value === '') {
                return true;
            }
            if (Array.isArray(value)) {
                return value.every(item => this.isEmptyFieldValue(item));
            }
            if (typeof value === 'object') {
                return Object.values(value).every(item => this.isEmptyFieldValue(item));
            }
            return false;
        },
        /** Fields edited since the selection was made or last saved. Null/empty count as the same value. */
        multiVariableChangedFields: function(val) {
            return this.variableMultipleUpdateFields.filter(field => {
                let saved = this.variableMultipleSaved[field];
                if (this.isEmptyFieldValue(val[field]) && this.isEmptyFieldValue(saved)) {
                    return false;
                }
                return JSON.stringify(val[field]) !== JSON.stringify(saved);
            });
        },
        titleCase: function(str) {
            return str.replace(
              /\w\S*/g,
              function(txt) {
                return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
              }
            );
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
                //need to sort in descending order to delete from the end of the array
                let edit_items_descending=vm.edit_items.sort(function(a, b){return b-a});

                edit_items_descending.forEach((item) => {
                    vm.$store.commit('variable_remove',{fid:vm.fid, idx:item});
                });
                vm.edit_items=[];

                //select item before the deleted item or after the deleted item
                let newIdx=edit_items_descending[0]-1;
                if (newIdx<0){
                    newIdx=edit_items_descending[0]+1;
                }
                vm.editVariable(newIdx);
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
        },
        variableSelectedNames: function()
        {
            let var_names=[];
            this.edit_items.forEach((item) => {
                var_names.push(this.variables[item].name);
            });

            return var_names;
        },
        //on selection of multiple variables
        initializeMultiVariable: function(){
            console.log("Initializing multi-variable selection");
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
                    console.log("field",field);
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

            this.variableMultipleSaved=_.cloneDeep(this.variableMultiple);

            // Clear the flag after initialization is complete
            this.$nextTick(() => {
                console.log("Multi-variable initialization complete");
                this.is_initializing_multi = false;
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
                await this.flushPendingSave();
            } catch (e) {
                console.log("flushPendingSave before refresh stats failed", e);
            }

            this.summaryStatsDialog={
                show:true,
                title:this.$t("summary_stats"),
                loading_message:this.$t("processing_please_wait"),
                message_success:'',
                message_error:'',
                is_loading:true
            }

            try{
                let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueue',{file_id:this.fid});
                console.log("sumstats queued",result);
                this.importSummaryStatisticsQueueStatusCheck(this.fid,result.data.job_id);
            }catch(e){
                console.log("failed",e);
                this.summaryStatsDialog.is_loading=false;
                this.summaryStatsDialog.message_error=this.$t("failed_to_import_stats") + ": " + e.response.data.message;
            }
        },
        importSummaryStatisticsQueueStatusCheck: async function(file_id,job_id){
            this.summaryStatsDialog.is_loading=true;
            this.summaryStatsDialog.loading_message=this.$t("processing_please_wait");
            try{
                await this.sleep(5000);
                let result=await this.$store.dispatch('importDataFileSummaryStatisticsQueueStatusCheck',{file_id:file_id, job_id:job_id});
                console.log("job updated",result);

                if (result.data.job_status === 'failed' || result.data.job_status === 'error') {
                    const msg = result.data.message || (typeof result.data.detail === 'string' ? result.data.detail : '') || this.$t('failed');
                    this.summaryStatsDialog.is_loading = false;
                    this.summaryStatsDialog.message_error = msg;
                    return;
                }
                if (result.data.job_status!=='done'){
                    this.importSummaryStatisticsQueueStatusCheck(file_id,job_id);
                }else if (result.data.job_status==='done'){
                    await this.reloadDataFileVariables();
                    this.summaryStatsDialog.is_loading=false;
                    this.summaryStatsDialog.message_success=this.$t("sum_stats_imported_success");
                }
                
            }catch(e){
                console.log("failed",e);
                this.summaryStatsDialog.is_loading=false;
                this.summaryStatsDialog.message_error=this.$t("failed") + ": " + (e.response && e.response.data && e.response.data.message ? e.response.data.message : e.message);
            }
        },
        reloadDataFileVariables: async function(){
            var result = await this.$store.dispatch('loadVariables',{dataset_id:this.ProjectID, fid:this.fid});
            this.fetchColumnsDiff();
            return result;
        },
        sleep: function(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },
        getVariableNameByUID: function(uid)
        {
            let variable=this.getVariableByUID(uid);
            if (variable){
                return variable.name;
            }
        },
        getVariableByUID: function(uid)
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
        },
        OnVariableUpdate: function(variable)
        {
            if (this.edit_items.length<1){
                return;
            }

            for (let i=0;i<this.edit_items.length;i++){
                Vue.set (this.variables, this.edit_items[i], variable);
            }
        },
        onVariableKeydown: function(event,idx,field_name){
            let UP = 38;
            let DOWN = 40;

            if (idx<0 || idx>=this.variables.length){
                return;
            }

            let mv_idx=idx;

            if (event.keyCode==UP){
                mv_idx=idx-1;
            }else if (event.keyCode==DOWN){
                mv_idx=idx+1;
            }
            
            let el =this.$refs[field_name][mv_idx];
            if (el){
                this.editVariable(mv_idx);
                el.focus();
            }
        },
        onVariableDrag: function(event)
        {
            console.log("onVariableDrag",event);

            this.editVariable(event.newIndex);
            
            let sorted_variables=[];
            let vm=this;
                        
            this.variables.forEach((item, index) => {
                sorted_variables.push(item.uid);                
            });

            console.log("sorted_variables",JSON.stringify(sorted_variables));
            this.updateVariablesOrder(sorted_variables);
        },
        updateVariablesOrder: function(sorted_variables)
        {
            let vm=this;
            let formData = {
                "sorted_uid":sorted_variables
            }

            let url=CI.base_url + '/api/variables/order/'+this.ProjectID + '/' + this.fid;
            axios.post(url, formData,{
                headers: {
                    'Content-Type': 'application/json'
                    }
            }).then(function(response) {
                console.log("variables order updated",response);                
            })
            .catch(function(response) {
                EventBus.$emit('onFail', vm.$t('variables_order_failed'));
                console.log("updateVariablesOrder error",response);
            });
        }

    },
    computed: {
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
                let variable_= this.variables[this.edit_items[0]];
                if (variable_ && !variable_.var_invalrng){
                    Vue.set(variable_, 'var_invalrng', {
                        "values":[]
                    });
                }
                return variable_;
            }
        },        
        selectedVariables: function(){
            let variables=[];
            this.edit_items.forEach((variable_idx)=>{
                variables.push(this.variables[variable_idx]);
            });
            return variables;
        },
        MaxVariableID(){
            return this.$store.getters["getMaxVariableId"];
        },
        variables(){    
            vars=this.$store.getters.getVariablesByFid(this.fid);
            
            if (vars==undefined){
                return [];
            }

            if (this.variable_search!==''){
                let tmpVars = vars;
        
                tmpVars = tmpVars.filter((item) => {
                    return (item.name + item.labl)
                        .toUpperCase()
                        .includes(this.variable_search.toUpperCase())
                })
                
                return tmpVars;
            }

            if (!Array.isArray(vars)){
                return [];
            }

            return vars;
        },
        variablesAllForFile(){
            var vars = this.$store.getters.getVariablesByFid(this.fid);
            return Array.isArray(vars) ? vars : [];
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
        },
        columnsDiffTooltip(){
            if (!this.columns_diff || this.columns_diff.in_sync) return '';

            var count = 0;
            if (this.columns_diff.columns_in_db_not_in_csv && this.columns_diff.columns_in_db_not_in_csv.length) {
                count += this.columns_diff.columns_in_db_not_in_csv.length;
            }

            if (count == 0) return '';
            var msg = this.$t('variables_vs_csv_mismatch_tooltip');
            return msg + " (" + count + ")";
        },
        validationTooltip(){
            var parts = [];
            if (this.columnsDiffCount > 0) {
                parts.push(this.$t('variables_vs_csv_mismatch_tooltip') + ' (' + this.columnsDiffCount + ')');
            }
            if (Array.isArray(this.invalid_names) && this.invalid_names.length > 0) {
                parts.push(this.$t('invalid_variable_names') + ' (' + this.invalid_names.length + ')');
            }
            return parts.length ? parts.join('; ') : '';
        },
        duplicateVariableNamesCount(){
            return Object.keys(this.duplicateVariableNames).length;
        },
        duplicateVariableNames(){
            let names={};
            
            if (Array.isArray(this.variables)==false){
                return names;
            }

            this.variables.forEach((variable)=>{
                let name=variable.name;

                if (!name){
                    return;
                }

                //lowercase variable names and trim
                name=name.toLowerCase().trim();

                if (names[name]){
                    names[name]++;
                }else{
                names[name]=1;
                }
            });

            //only return names that are duplicated
            for (let name in names){
                if (names[name]==1){
                    delete names[name];
                }
            }
            return names;
        }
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
                            <div class="row no-gutters section-title p-1 bg-variable align-items-center" style="font-size:small;position:relative;">
                                <div class="col-2">
                                    <div class="p-1">
                                    <strong>{{$t("variables")}}</strong>
                                    <span v-if="variables" class="variables-count">{{variables.length}}</span>
                                    </div>
                                </div>

                                <div class="col-3">
                                    <v-text-field
                                        :value="variable_search"
                                        @input="variable_search = $event || ''"
                                        class="variables-search"
                                        :placeholder="$t('search')"
                                        prepend-inner-icon="mdi-magnify"
                                        outlined
                                        dense
                                        hide-details
                                        clearable
                                    ></v-text-field>
                                </div>


                                <div class="col">
                                
                                    <div class="float-right" >
                                    
                                        
                                        <span v-if="duplicateVariableNamesCount>0">
                                            <v-icon :title="$t('duplicate_variables_count', {count: duplicateVariableNamesCount})" aria-hidden="false" class="var-icon" style="color:red">mdi-alert-box</v-icon>                                            
                                        </span>

                                        <span v-show="edit_items.length>0">

                                            <span v-if="columns_diff_loading" class="mr-1">
                                                <v-icon class="var-icon" style="opacity:0.6">mdi-sync</v-icon>
                                            </span>
                                            <span v-else-if="validationIssueCount>0" @click="$router.push('/variables-validation/' + fid)" style="cursor:pointer;">
                                            <v-tooltip bottom color="red">
                                                <template v-slot:activator="{ on, attrs }">
                                                    <v-icon aria-hidden="false" class="var-icon" style="color:red" v-bind="attrs" v-on="on">mdi-alert-box</v-icon>
                                                </template>
                                                <span>{{ validationTooltip }}</span>
                                            </v-tooltip>
                                            </span>

                                        </span>

                                        <v-menu v-if="variablesAllForFile.length > 0" offset-y left>
                                            <template v-slot:activator="{ on, attrs }">
                                                <v-btn class="variables-menu-btn" icon small v-bind="attrs" v-on="on" :aria-label="$t('more_options')" :loading="spread_metadata_loading">
                                                    <v-icon>mdi-dots-vertical</v-icon>
                                                </v-btn>
                                            </template>
                                            <v-list dense class="datafiles-menu">
                                                <template v-if="edit_items.length>0">
                                                    <v-list-item @click="spreadMetadata">
                                                        <v-list-item-icon><v-icon small>mdi-content-copy</v-icon></v-list-item-icon>
                                                        <v-list-item-title>{{$t("spread_metadata")}}</v-list-item-title>
                                                    </v-list-item>
                                                    <v-list-item class="datafiles-menu-danger" @click="deleteVariable">
                                                        <v-list-item-icon><v-icon small>mdi-trash-can-outline</v-icon></v-list-item-icon>
                                                        <v-list-item-title>{{$t("delete_selection")}}</v-list-item-title>
                                                    </v-list-item>
                                                    <v-divider class="my-1"></v-divider>
                                                </template>
                                                <v-list-item @click="refreshSummaryStats">
                                                    <v-list-item-icon><v-icon small>mdi-database-sync</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("refresh_stats")}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item @click="batchSumStatsOptionsDialog = true">
                                                    <v-list-item-icon><v-icon small>mdi-tune-variant</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("batch_sum_stats_options")}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item @click="changeCaseDialog=true">
                                                    <v-list-item-icon><v-icon small>mdi-format-letter-case</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("change_case")}}</v-list-item-title>
                                                </v-list-item>
                                                <v-divider class="my-1"></v-divider>
                                                <v-list-item @click="exportDictionaryCsv">
                                                    <v-list-item-icon><v-icon small>mdi-book-open-variant</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("export_data_dictionary")}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item @click="exportVariableDocumentationCsv">
                                                    <v-list-item-icon><v-icon small>mdi-file-document-outline</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("export_variable_documentation")}}</v-list-item-title>
                                                </v-list-item>
                                                <v-list-item @click="openImportVariableDocumentationDialog">
                                                    <v-list-item-icon><v-icon small>mdi-file-upload-outline</v-icon></v-list-item-icon>
                                                    <v-list-item-title>{{$t("import_variable_documentation")}}</v-list-item-title>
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
                                <div v-else id="variables-rows" class="section-rows variable-rows">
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
                                        @click.alt.exact="editVariableMultiple(index)" 
                                        @click.ctrl.exact="editVariableMultiple(index)" 
                                        @click.shift.exact="editVariableMultiple(index,1)" 
                                        @click.exact="editVariable(index)"                                         
                                        
                                        :class="variableActiveClass(index,variable.name)"                                         
                                        :id="'v-'+index"
                                    >
                                        <td class="var-vid-td handle">V{{index+1}}</td>

                                        <td class="var-name-edit">
                                            <input
                                                class="var-labl-edit"
                                                type="text"
                                                v-model="variable.name"
                                                @focus="onVariableNameFocus(index)"
                                                @blur="onVariableNameBlur(index)"
                                                @keydown.enter="$event.target.blur()"
                                            />
                                        </td>
                                        <td>
                                            <div><input vonkeydown="onVariableKeydown($event,index,'var_labl')"  class="var-labl-edit" type="text" v-model="variable.labl" ref="var_labl"/></div>
                                        </td>
                                        <td>
                                            <span v-if="variable.var_format && variable.var_format.type">
                                                <span v-if="variable.var_format.type=='character' || variable.var_format.type=='fixed'" :title="$t(variable.var_format.type)">
                                                    <v-icon aria-hidden="false" class="vdar-icon">mdi-alpha-a-box-outline</v-icon>
                                                </span>
                                                <span v-if="variable.var_format.type=='numeric'" :title="$t(variable.var_format.type)">
                                                    <v-icon aria-hidden="false" class="vdar-icon">mdi-numeric-1-box-outline</v-icon>
                                                </span>                                                

                                            </span>
                                            <span v-if="variable.var_catgry && variable.var_catgry.length>0" :title="$t('frequencies') + ' (' + variable.var_catgry.length + ')'">
                                                <v-icon aria-hidden="false" class="vdar-icon">mdi-chart-bar</v-icon>
                                            </span>
                                            <span v-if="variable.var_catgry_labels && variable.var_catgry_labels.length>0" :title="$t('categories') + ' (' + variable.var_catgry_labels.length + ')'">
                                                <v-icon aria-hidden="false" class="vdar-icon">mdi-format-list-numbered</v-icon>
                                            </span>
                                            <v-icon :title="$t('weight_variable')" v-if="Number(variable.var_wgt)===1" aria-hidden="false" class="vdar-icon">mdi-alpha-w</v-icon>
                                            <v-icon :title="$t('weighted')" v-if="variable.var_wgt_id != null && variable.var_wgt_id !== '' && Number(variable.var_wgt_id) > 0" aria-hidden="false" class="vdar-icon">mdi-scale-balance</v-icon>
                                            <v-icon :title="$t('require_stats_update')" v-if="variable.update_required" aria-hidden="false" class="vdar-icon text-danger">mdi-sync-alert</v-icon>
                                            <v-icon :title="$t('variable_is_a_key')" class="vdar-cion" v-if="variable.is_key && variable.is_key==1">mdi-key-outline</v-icon>
                                        </td>                                        
                                    </tr>
                                    </tbody>
                                </table>
                                

                                <spread-metadata v-if="showSpreadMetadataDialog" v-model="showSpreadMetadataDialog" :variables="selectedVariables"></spread-metadata>
                                </div>

                            </div>
                        </div>
                    <!--variables-end-->
                    </pane>
                    <pane size="30">
                    <!--documentation-->
                    <div class="section-list-container variable-documentation-container" >

                        <div class="section-title p-1 bg-variable">
                            <div class="row no-gutters">
                                <div class="col">
                                    <div class="pt-1" v-if="activeVariable">{{activeVariable.name}} - <span v-if="activeVariable.labl">{{activeVariable.labl.substring(0,50)}}</span> </div>
                                </div>
                                <div class="col-3 pr-3">
                                    <div class="float-right">
                                        <span @click="varNavigate('first')"><v-icon aria-hidden="false" class="var-icon">mdi-chevron-double-left</v-icon></span>
                                        <span @click="varNavigate('prev')"><v-icon aria-hidden="false" class="var-icon">mdi-chevron-left</v-icon></span>
                                        <span @click="varNavigate('next')"><v-icon aria-hidden="false" class="var-icon">mdi-chevron-right</v-icon></span>
                                        <span @click="varNavigate('last')"><v-icon aria-hidden="false" class="var-icon">mdi-chevron-double-right</v-icon></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                            <div class="p-1 border" style="height:inherit;overflow:auto;background:white;">
                                <div v-show="page_action=='edit' " >
                                    <div v-if="activeVariable">
                                        <variable-edit  :variable="activeVariable" @input="OnVariableUpdate" :multi_key="edit_items"  :index_key="SingleVariableIndex" ></variable-edit>
                                    </div>
                                </div>                                
                            </div>

                        </div>
                    <!--documentatino-end-->
                    </pane>
                </splitpanes>
            </pane>
            <pane max-size="60" size="30">
                <splitpanes horizontal>
                <pane size="60" min-size="10">
                    <!--categories-->
                    <div style="height:100%;" class="border">
                    <variable-categories v-if="isSingleVariableSelected" :edit_index="SingleVariableIndex"  :value="activeVariable" ></variable-categories>
                    </div>
                    <!--categories-end-->
                </pane>
                <pane size="40" min-size="10">
                    <div style="height:100%;overflow:auto;" >
                        <variable-info v-if="isSingleVariableSelected" :edit_index="SingleVariableIndex"  :value="activeVariable" />
                    </div>
                </pane>
                </splitpanes>
            </pane>
            </splitpanes>

            <?php echo $this->load->view("metadata_editor/modal-dialog-changecase",null,true); ?>
            
            <vue-dialog-component v-model="summaryStatsDialog"></vue-dialog-component>

            <dialog-batch-sum-stats-options
                v-model="batchSumStatsOptionsDialog"
                :file_id="fid"
                :project_id="ProjectID"
                :variables="variablesAllForFile"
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
                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="renameErrorDialog = false">{{ $t('ok') }}</v-btn>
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