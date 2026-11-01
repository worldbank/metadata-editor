///variable categories edit form
Vue.component('variable-categories', {
    props:['value'],
    data: function () {    
        return {
            catgry_columns:[
                {
                    "key": "value",
                    "title": this.$t("value"),
                    "type": "text",
                    "is_unique": true
                },
                {
                    "key": "labl",
                    "title": this.$t("label"),
                    "type": "text"
                }
            ],
            categories_total: 0,
            unlabelled_total: 0,
            source_missing: 0,
            fillDialog: false,
            create_from_freq_status: ''
        }
    },
    mounted: function () {
        if (this.isMigrated) {
            this.categories_total = this.variable.category_count || 0;
            this.loadUnlabelledCount();
        }
    },
    watch: {
        'value.uid': function(newUid, oldUid) {
            if (this.isMigrated && newUid && newUid !== oldUid) {
                this.categories_total = (this.variable && this.variable.category_count) || 0;
                this.loadUnlabelledCount();
            }
        }
    },
    methods:{
        syncCategoryCount: function(total) {
            if (!this.variable || typeof total !== 'number') {
                return;
            }
            this.categories_total = total;
            if ((this.variable.category_count || 0) === total) {
                return;
            }
            Vue.set(this.variable, 'category_count', total);
        },
        onGridTotal: function(total) {
            this.syncCategoryCount(total);
            this.loadUnlabelledCount();
        },
        onGridSaved: function() {
            this.loadUnlabelledCount();
        },
        clearCategories: function(){
            if (!confirm(this.$t("confirm_clear_categories"))){
                return;
            }
            if (this.isMigrated) {
                var grid = this.$refs.catGrid;
                if (grid && grid.clearAll) {
                    grid.clearAll().then(function(){});
                }
                return;
            }
            this.variable.var_catgry_labels=[];
        },
        refreshCategories: function(){
            if (this.isMigrated) {
                this.fillDialog = true;
                this.loadUnlabelledCount();
                return;
            }
            if (!confirm(this.$t("confirm_reload_categories"))){
                return;
            }

            var labels=[];

            for (var i=0;i<this.variable.var_catgry.length;i++){
                labels.push(
                    {
                        "value":this.variable.var_catgry[i].value,
                        "labl":this.variable.var_catgry[i].labl
                    }
                )
            }

            Vue.set(this.variable, 'var_catgry_labels', labels);
        },
        /**
         * Claim every observed value that is not yet a category. Labels stay empty for
         * the user to fill in. Import never does this automatically.
         */
        createCategoriesFromFrequencies: function() {
            var vm = this;
            if (!vm.isMigrated || !vm.variable || !vm.variable.uid || !vm.ProjectID) {
                return;
            }
            if (!(vm.unlabelled_total > 0) || vm.create_from_freq_status === 'saving') {
                return;
            }
            vm.create_from_freq_status = 'saving';
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + vm.variable.uid + '/categories/from-frequencies';
            axios.post(url)
                .then(function(response) {
                    vm.create_from_freq_status = 'saved';
                    vm.unlabelled_total = (response.data && response.data.unlabelled_remaining) || 0;
                    vm.syncCategoryCount((response.data && response.data.total) || vm.categories_total);
                    vm.afterFill();
                    EventBus.$emit('onSuccess', vm.$t('create_categories') || 'Categories created');
                })
                .catch(function(err) {
                    vm.create_from_freq_status = 'error';
                    console.log('create categories from frequencies failed', err);
                    EventBus.$emit('onFail', 'Failed to create categories');
                });
        },
        restoreOriginalLabels: function() {
            var vm = this;
            if (!vm.isMigrated || !vm.variable || !vm.variable.uid || !vm.ProjectID) {
                return;
            }
            if (!(vm.source_missing > 0) || vm.create_from_freq_status === 'saving') {
                return;
            }
            vm.create_from_freq_status = 'saving';
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + vm.variable.uid + '/categories/restore-source';
            axios.post(url)
                .then(function(response) {
                    vm.create_from_freq_status = 'saved';
                    vm.source_missing = (response.data && response.data.source_missing) || 0;
                    vm.syncCategoryCount((response.data && response.data.total) || vm.categories_total);
                    vm.afterFill();
                    EventBus.$emit('onSuccess', vm.$t('restore_original_labels') || 'Original labels restored');
                })
                .catch(function(err) {
                    vm.create_from_freq_status = 'error';
                    console.log('restore original labels failed', err);
                    var message = (err.response && err.response.data && err.response.data.message) ? err.response.data.message : 'Failed to restore labels';
                    EventBus.$emit('onFail', message);
                });
        },
        afterFill: function() {
            var grid = this.$refs.catGrid;
            if (grid && grid.reload) {
                grid.reload();
            }
            this.$store.commit('variable_values_clear');
            this.loadUnlabelledCount(true);
        },
        loadUnlabelledCount: function(closeIfEmpty) {
            var vm = this;
            if (!vm.isMigrated || !vm.variable || !vm.variable.uid || !vm.ProjectID) {
                return;
            }
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + vm.variable.uid + '/categories/fill-counts';
            axios.get(url)
                .then(function(response) {
                    var data = response.data || {};
                    vm.source_missing = data.source_missing || 0;
                    vm.unlabelled_total = data.frequency_missing || 0;
                    if (closeIfEmpty && !(vm.source_missing > 0) && !(vm.unlabelled_total > 0)) {
                        vm.fillDialog = false;
                    }
                })
                .catch(function(err) {
                    console.log('load category fill counts failed', err);
                });
        },
        GetFieldTitle: function (code, default_title='') {
            let template_field=this.FindTemplateByItemKey(this.VariableTemplate.items,code);
            if (template_field){
                return template_field.title;
            }
            return default_title;
        },
        FindTemplateByItemKey: function (items,key){            
            let item=null;
            let found=false;
            let i=0;

            while(!found && i<items.length){
                if (items[i].key==key){
                    item=items[i];
                    found=true;
                }else{
                    if (items[i].items){
                        item=this.FindTemplateByItemKey(items[i].items,key);
                        if (item){
                            found=true;
                        }
                    }
                }
                i++;                        
            }
            return item;        
        }
    },
    computed: {
        isMigrated: function() {
            return true;
        },
        ProjectID: function() {
            return this.$store.state.project_id;
        },
        variable:
        {
            get(){
                return this.value;
            },
            set(val){
                this.$emit('update:value', val);
            }
        },
        labelRows: {
            get() {
                if (!this.variable.var_catgry_labels) {
                    Vue.set(this.variable, 'var_catgry_labels', []);
                }
                return this.variable.var_catgry_labels;
            },
            set(val) {
                Vue.set(this.variable, 'var_catgry_labels', val);
            }
        },
        VariableTemplate: function()
        {
            let items=this.$store.state.formTemplate.template.items;
            let item=this.FindTemplateByItemKey(items,'variable');
            return item;        
        },
        categoriesCount: function() {
            if (this.isMigrated) {
                return this.categories_total || 0;
            }
            if (!this.variable) return 0;
            if (this.variable.var_catgry_labels && this.variable.var_catgry_labels.length > 0) {
                return this.variable.var_catgry_labels.length;
            }
            if (this.variable.var_catgry && this.variable.var_catgry.length > 0) {
                return this.variable.var_catgry.length;
            }
            return 0;
        },
        fillAvailable: function() {
            return this.source_missing > 0 || this.unlabelled_total > 0;
        },
        valuesToAddLabel: function() {
            return function(count) {
                var msg = this.$t('values_to_add', { count: count });
                if (msg === 'values_to_add') {
                    return count + ' values';
                }
                return msg;
            }.bind(this);
        }
    },
    template: `
        <div class="variable-categories-edit-component section-list-container bg-white" >
            <div style="font-size:small;" class="pb-2" v-if="variable">
                <div class="section-title section-list-header var-pane-header">
                    <div class="row no-gutters align-items-center">
                        <div class="col d-flex align-items-center min-width-0">
                            <strong>{{GetFieldTitle('variable.var_catgry',$t("categories"))}}</strong>
                            <span v-if="categoriesCount>0" class="ml-1"><span class="badge badge-light">{{categoriesCount}}</span></span>
                        </div>
                        <div class="col-auto var-pane-header-actions">
                            <span v-if="fillAvailable" :title="$t('add_categories')" @click="refreshCategories"><v-icon aria-hidden="false" class="var-icon" :class="{'text-secondary': create_from_freq_status==='saving'}">mdi-update</v-icon></span>
                            <span :title="$t('clear_all')" @click="clearCategories"><v-icon aria-hidden="false" class="var-icon">mdi-table-remove</v-icon></span>
                        </div>
                    </div>
                </div>
                <div class="section-list-body">
                    <div v-if="variable.var_intrvl=='discrete' || isMigrated" class="section-rows">
                        <div v-if="isMigrated" class="m-2">
                            <paged-categories-grid
                                ref="catGrid"
                                :sid="ProjectID"
                                :uid="variable.uid"
                                @total="onGridTotal"
                                @saved="onGridSaved"
                            />
                        </div>
                        <div v-else class="m-2">
                            <table-grid-component 
                                v-model="labelRows" 
                                :columns="catgry_columns"
                                >
                            </table-grid-component>
                        </div>
                    </div>
                    <v-alert outlined v-else class="m-3 border text-center p-3 text-secondary">{{$t("only_for_discrete_variables")}}</v-alert>
                </div>
                <variable-missing-values
                    :value="variable"
                    @documentation-changed="$emit('documentation-changed')"
                />
            </div>
            <v-dialog v-model="fillDialog" max-width="520" scrollable>
                <v-card>
                    <v-card-title>{{$t('add_categories')}}</v-card-title>
                    <v-card-text>
                        <p class="mb-4">{{$t('add_categories_keep_existing')}}</p>
                        <div class="mb-4">
                            <div class="font-weight-medium">{{$t('restore_original_labels')}}</div>
                            <div class="text--secondary mb-2">{{$t('restore_original_labels_help')}}</div>
                            <div class="d-flex align-center">
                                <span class="mr-3">{{ valuesToAddLabel(source_missing) }}</span>
                                <v-btn small outlined color="primary" :disabled="!(source_missing>0) || create_from_freq_status==='saving'" @click="restoreOriginalLabels">{{$t('restore_original_labels')}}</v-btn>
                            </div>
                        </div>
                        <div>
                            <div class="font-weight-medium">{{$t('add_frequency_values')}}</div>
                            <div class="text--secondary mb-2">{{$t('add_frequency_values_help')}}</div>
                            <div class="d-flex align-center">
                                <span class="mr-3">{{ valuesToAddLabel(unlabelled_total) }}</span>
                                <v-btn small outlined color="primary" :disabled="!(unlabelled_total>0) || create_from_freq_status==='saving'" @click="createCategoriesFromFrequencies">{{$t('add_frequency_values')}}</v-btn>
                            </div>
                        </div>
                    </v-card-text>
                    <v-card-actions>
                        <v-spacer></v-spacer>
                        <v-btn text @click="fillDialog=false">{{$t('cancel')}}</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
            </div>
        `
});
