///variable info edit form
Vue.component('variable-info', {
    props:['value'],
    data: function () {    
        return {   
            //variable:this.value,            
            variable_formats:{
                "numeric": this.$t("numeric"),
                "character": this.$t("string"),
                "fixed": this.$t("fixed_string")
            },
            variable_intervals:{
                "contin": this.$t("contin"),
                "discrete": this.$t("discrete")
            },
        }
    },
    methods: {
        notifyDocumentationChanged: function() {
            this.$emit('documentation-changed');
        },
        OnValueUpdate: function () {
          this.variable.update_required = true;
          this.$emit('input', this.variable);
          this.notifyDocumentationChanged();
        },
        OnIntervalTypeChange: function (value) {
          // Keep metadata (var_intrvl) and core column (interval_type) in sync
          this.variable.var_intrvl = value;
          this.variable.interval_type = value;
          this.$emit('input', this.variable);
          this.notifyDocumentationChanged();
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
    created: function(){
        
    },
    computed: {       
        variable:{
            get(){
                if (this.value){
                    if (!this.value.var_format){
                        this.value.var_format={
                            "type": ""
                        }                
                    }
                    if (!this.value.var_format.type){
                        this.value.var_format.type="";
                    }
                }
                return this.value;
            },
            set(newValue){
                this.$emit('input', newValue);                
            }
        },
        VariableTemplate: function()
        {
            let items=this.$store.state.formTemplate.template.items;
            let item=this.FindTemplateByItemKey(items,'variable');
            return item;        
        }
    },
    template: `
        <div class="variable-info-edit-component var-section-card" v-if="variable">
            <div class="section-title var-pane-header var-section-card-head">
                <v-icon small class="var-section-card-icon" aria-hidden="true">mdi-information-outline</v-icon>
                <strong class="mb-0">{{$t("variable_information")}}</strong>
            </div>
            <div class="var-section-card-body">

                <div class="form-group form-field switch-field">
                    <v-switch class="ma-0 pa-0"
                    hide-details="true"
                    v-model="variable.is_key"
                    :label="GetFieldTitle('variable.is_key',$t('is_key_variable'))"
                    true-value="1"
                    false-value="0"
                    @change="notifyDocumentationChanged"
                    ></v-switch>
                </div>

                <div class="form-group form-field switch-field">
                    <v-switch
                    class="ma-0 pa-0"
                    v-model="variable.var_wgt"
                    :label="GetFieldTitle('variable.var_wgt',$t('is_weight_variable'))"
                    :true-value="1"
                    :false-value="0"
                    @change="notifyDocumentationChanged"
                    ></v-switch>
                </div>


                <div class="form-group form-field">
                    <label>{{GetFieldTitle('variable.var_intrvl',$t("interval_type"))}}</label>                     
                    <select 
                        v-model="variable.var_intrvl"
                        @change="OnIntervalTypeChange(variable.var_intrvl)"
                        class="form-control  form-control-sm form-field-dropdown"
                        id="variable_intervals"
                    >
                        <option value="">-</option>
                        <option v-for="(option_key,option_value) in variable_intervals" v-bind:value="option_value">
                            {{ $t(option_value) }}
                        </option>
                    </select>
                </div>
                
                <div class="form-group form-field">
                    <label>{{GetFieldTitle('variable.var_format.type',$t("format"))}}</label>
                    <select 
                        v-model="variable.var_format.type" 
                        class="form-control  form-control-sm form-field-dropdown"
                        id="var_format_type"
                        @change="notifyDocumentationChanged"
                    >
                        <option value="">-</option>
                        <option v-for="(option_key,option_value) in variable_formats" v-bind:value="option_value">
                        {{$t(option_value)}}
                        </option>
                    </select>
                </div>

                <div class="form-group form-field">                                        
                    <div class="row no-gutters">
                        <div class="col">
                            <label>{{GetFieldTitle('variable.var_valrng.range.min',$t("min"))}}</label>
                            <!-- Min / max come from the data (statistics); they are not stored from
                                 here and every recompute replaces them, so read-only (review P1-11). -->
                            <input type="number" class="form-control form-control-sm form-control-xs var-valrng-min" :value="variable.var_valrng.range.min" readonly :title="$t('valrng_from_data')" />
                        </div>
                        <div class="col mr-1 ml-1">
                            <label>{{GetFieldTitle('variable.var_valrng.range.max',$t("max"))}}</label>
                            <input type="number" class="form-control form-control-sm form-control-xs var-valrng-max" :value="variable.var_valrng.range.max" readonly :title="$t('valrng_from_data')" />
                        </div>
                        <div class="col">
                            <label>{{GetFieldTitle('variable.var_dcml',$t("decimals"))}}</label>
                            <input type="number" class="form-control form-control-sm form-control-xs var-dcml" v-model="variable.var_dcml" @change="notifyDocumentationChanged" />
                        </div>
                    </div>    
                </div>

            </div>
        </div>
        `
});


