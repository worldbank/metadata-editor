///variable categories edit form
Vue.component('variable-categories', {
    props:['value'],
    data: function () {    
        return {
            categories_total: 0,
            unlabelled_total: 0,
            source_missing: 0,
            fillDialog: false,
            create_from_freq_status: ''
        }
    },
    created: function () {
        this.fillCountsToken = 0;
    },
    mounted: function () {
        this.categories_total = this.variable.category_count || 0;
        this.loadUnlabelledCount();
    },
    beforeDestroy: function () {
        this.fillCountsToken++;
    },
    watch: {
        'value.uid': function(newUid, oldUid) {
            if (newUid && newUid !== oldUid) {
                this.fillCountsToken++;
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
        clearCategories: async function(){
            const confirmed = await PageConfirm.ask({
                title: this.$t('clear_all'),
                message: this.$t("confirm_clear_categories"),
                confirmLabel: this.$t('clear_all'),
                danger: true
            });
            if (!confirmed){
                return;
            }
            var grid = this.$refs.catGrid;
            if (grid && grid.clearAll) {
                grid.clearAll().then(function(){});
            }
        },
        refreshCategories: function(){
            this.fillDialog = true;
            this.loadUnlabelledCount();
        },
        /**
         * Claim every observed value that is not yet a category. Labels stay empty for
         * the user to fill in. Import never does this automatically.
         */
        createCategoriesFromFrequencies: function() {
            var vm = this;
            if (!vm.variable || !vm.variable.uid || !vm.ProjectID) {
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
                    EventBus.$emit('onFail', vm.$t('failed_to_create_categories') || 'Failed to create categories');
                });
        },
        restoreOriginalLabels: function() {
            var vm = this;
            if (!vm.variable || !vm.variable.uid || !vm.ProjectID) {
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
            if (!vm.variable || !vm.variable.uid || !vm.ProjectID) {
                return;
            }
            var token = ++vm.fillCountsToken;
            var url = CI.base_url + '/api/variables/' + vm.ProjectID + '/' + vm.variable.uid + '/categories/fill-counts';
            axios.get(url)
                .then(function(response) {
                    if (token !== vm.fillCountsToken) {
                        return;
                    }
                    var data = response.data || {};
                    vm.source_missing = data.source_missing || 0;
                    vm.unlabelled_total = data.frequency_missing || 0;
                    if (closeIfEmpty && !(vm.source_missing > 0) && !(vm.unlabelled_total > 0)) {
                        vm.fillDialog = false;
                    }
                })
                .catch(function(err) {
                    if (token !== vm.fillCountsToken) {
                        return;
                    }
                    var msg = (err && err.response && err.response.data && err.response.data.message)
                        ? String(err.response.data.message)
                        : (vm.$t('failed') || 'Could not load category fill counts');
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', msg);
                    }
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
        VariableTemplate: function()
        {
            let items=this.$store.state.formTemplate.template.items;
            let item=this.FindTemplateByItemKey(items,'variable');
            return item;        
        },
        categoriesCount: function() {
            return this.categories_total || 0;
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
                            <span :title="$t('clear_all')" @click="clearCategories"><v-icon aria-hidden="false" class="var-icon var-icon-danger">mdi-table-remove</v-icon></span>
                        </div>
                    </div>
                </div>
                <div class="section-list-body">
                    <div class="section-rows">
                        <div class="m-2">
                            <paged-categories-grid
                                ref="catGrid"
                                :sid="ProjectID"
                                :uid="variable.uid"
                                @total="onGridTotal"
                                @saved="onGridSaved"
                            />
                        </div>
                    </div>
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
