///variable categories edit form
Vue.component('variable-categories', {
    props:['value'],
    data: function () {    
        return {   
            //variable:this.value,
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
            variable_formats:{
                "numeric": this.$t("numeric"),
                "fixed": this.$t("fixed_string")
            }
        }
    },
    created: function(){        
        //this.variable=this.value;
    },
    mounted: function () {
        //this.variable=this.value;
        /*if (!this.variable.var_catgry){
            this.variable.var_catgry=[{}];
            //this.field_data.push({});
        }*/
    },
    methods:{
        clearCategories: async function(){
            const confirmed = await PageConfirm.ask({
                title: this.$t('clear_all'),
                message: this.$t("confirm_clear_categories"),
                confirmLabel: this.$t('clear_all'),
                danger: true
            });
            if (confirmed){
                this.variable.var_catgry_labels=[];
            }
        },
        deleteAllCategories: async function() {
            const confirmed = await PageConfirm.ask({
                title: this.$t('delete'),
                message: this.deleteConfirmMessage,
                confirmLabel: this.$t('delete'),
                danger: true
            });
            if (!confirmed) {
                return;
            }
            
            // Clear categories arrays
            Vue.set(this.variable, 'var_catgry', []);
            Vue.set(this.variable, 'var_catgry_labels', []);
            
            if (!this.variable.sum_stats_options) {
                Vue.set(this.variable, 'sum_stats_options', {});
            }
            Vue.set(this.variable.sum_stats_options, 'freq', false);
            
            // Emit update event
            this.$emit('update:value', this.variable);
            
            // Show success message
            EventBus.$emit('onSuccess', this.deleteSuccessMessage);
        },
        refreshCategories: async function(){
            const confirmed = await PageConfirm.ask({
                title: this.$t('create_categories'),
                message: this.$t("confirm_reload_categories"),
                confirmLabel: this.$t('create_categories')
            });
            if (!confirmed){
                return;
            }

            labels=[];

            for (let i=0;i<this.variable.var_catgry.length;i++){
                labels.push(
                    {
                        "value":this.variable.var_catgry[i].value,
                        "labl":this.variable.var_catgry[i].labl
                    }
                )
            }

            Vue.set(this.variable, 'var_catgry_labels', labels);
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
        variable:
        {
            get(){
                /*if (!this.value.var_catgry){
                    this.value.var_catgry=[{}];
                }*/
                return this.value;
            },
            set(val){
                this.$emit('update:value', val);
            }
        },
        variableCategories: function()
        {
            if (!this.variable.var_catgry){
                this.variable.var_catgry=[];
            }
            return this.variable
        },
        VariableTemplate: function()
        {
            let items=this.$store.state.formTemplate.template.items;
            let item=this.FindTemplateByItemKey(items,'variable');
            return item;        
        },
        // Check if variable has more than 5000 categories
        hasTooManyCategories: function() {
            const categoriesCount = this.categoriesCount;
            return categoriesCount > 5000;
        },
        // Get categories count (check both var_catgry and var_catgry_labels)
        categoriesCount: function() {
            if (!this.variable) return 0;
            // Use var_catgry_labels if available, otherwise var_catgry
            if (this.variable.var_catgry_labels && this.variable.var_catgry_labels.length > 0) {
                return this.variable.var_catgry_labels.length;
            }
            if (this.variable.var_catgry && this.variable.var_catgry.length > 0) {
                return this.variable.var_catgry.length;
            }
            return 0;
        },        
        deleteConfirmMessage: function() {
            return this.$t('confirm_delete_all_categories', { count: this.categoriesCount });
        },
        deleteSuccessMessage: function() {
            return this.$t('all_categories_deleted', { count: this.categoriesCount });
        }
    },
    /*methods: {
        updateValue: function () {
            console.log("emitting variable change",this.value);
          this.$emit('updateVariable', this.value);
        }
    },*/   
    template: `
        <div class="variable-categories-edit-component section-list-container bg-white" >
            <!--categories--> 
            <div style="font-size:small;height:100%;" class=" pb-5" v-if="variable">
                <div class="section-title section-list-header p-1 bg-variable">
                    <div class="row">
                        <div class="col">
                        <strong>{{GetFieldTitle('variable.var_catgry',$t("categories"))}}</strong> <span v-if="variable.var_catgry && variable.var_catgry.length>0"><span class="badge badge-light">{{variable.var_catgry.length}}</span></span>

                        <div class="float-right">                           
                            <span :title="$t('create_categories')" @click="refreshCategories"><v-icon aria-hidden="false" class="var-icon">mdi-update</v-icon></span>
                            <span :title="$t('clear_all')" @click="clearCategories"><v-icon aria-hidden="false" class="var-icon var-icon-danger">mdi-table-remove</v-icon></span>                                                                                
                        </div>
                        </div>
                    </div>
                </div>
                <div class="section-list-body">
                    <div v-if="variable.var_intrvl=='discrete'" class="section-rows">
                        
                        <!-- too many categories -->
                        <div v-if="hasTooManyCategories" class="alert alert-warning m-3">
                            <h6><strong>
                            <v-icon aria-hidden="false" x-large class="var-icon">mdi-alert-box</v-icon> {{$t('large_number_of_categories')}}</strong></h6>
                            <p>
                                {{$t('too_many_categories_message')}}
                            </p>
                            <v-btn
                                color="red"
                                small
                                outlined
                                @click="deleteAllCategories"
                                type="button">
                                <v-icon small class="mr-1">mdi-delete</v-icon>
                                {{$t('delete')}} ({{categoriesCount}})
                            </v-btn>
                        </div>
                        
                        <!-- if categories count is <= 1000 -->
                        <table-grid-component 
                            v-else
                            v-model="variable.var_catgry_labels" 
                            :columns="catgry_columns" 
                            class="variable-categories-grid"
                            >
                        </table-grid-component>
                    </div>
                    <div v-else class="variable-panel-empty">{{$t("only_for_discrete_variables")}}</div>
                </div>
            </div>
            
            <!--categories-end-->            
        </div>          
        `
});


