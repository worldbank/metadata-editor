//vue variable weights edit component
Vue.component('variable-weights-component', {
    props:['value','variables'],
    data: function () {    
        return {
            show_weights_dialog:false
        }
    },
    watch: {
    },
    
    mounted: function () {

    },
    computed: {
        Variables(){
            return Array.isArray(this.variables) ? this.variables : [];
        },
        /** Only treat positive UIDs as an assigned weight (not 0 / "0"). */
        hasAssignedWeight(){
            var v = this.value;
            if (v === null || v === undefined || v === '') {
                return false;
            }
            var n = Number(v);
            return !isNaN(n) && n > 0;
        },
        var_wgt_id:
        {
            get(){
                if (!this.hasAssignedWeight){
                    return '';
                }
                return this.value;
            },
            set(val){
                this.$emit('input', val);
            }
        },
        VariablesForWeight(){
            let list = this.Variables;
            let out = [];
            if (!this.hasAssignedWeight) {
                return out;
            }
            for (var i = 0; i < list.length; i++) {
                if (list[i].uid == this.value) {
                    out.push(list[i]);
                }
            }
            return out;
         }
    },
    methods:{
        OnWeightVariableSelection: function(e)
        {
            var n = (e === null || e === undefined || e === '') ? 0 : Number(e);
            if (n > 0 && !isNaN(n)) {
                this.var_wgt_id = e;
            }
        },
        RemoveWeightVariable: function(){
            this.var_wgt_id='';            
        }        
    },  
    template: `
            <div class="variable-weights-component">

                <dialog-weight-variable-selection 
                    :key="var_wgt_id"
                    :variables="Variables" 
                    v-model="show_weights_dialog"
                    @selected="OnWeightVariableSelection"
                ></dialog-weight-variable-selection>

                        
                <div>
                    <div class="variable-weight-card" v-if="hasAssignedWeight" :key="var_wgt_id || 'none'">
                        <template v-if="VariablesForWeight.length>0">
                            <div class="variable-weight-info" v-for="var_ in VariablesForWeight" :key="var_.uid">
                                <span class="variable-weight-name">{{var_.name}}</span>
                                <span class="variable-weight-label">{{var_.labl}}</span>
                            </div>
                        </template>
                        <div class="variable-weight-info" v-else>
                            <span class="variable-weight-name">{{value}}</span>
                            <span class="variable-weight-label">{{$t('na')}}</span>
                        </div>
                        <div class="variable-weight-actions">
                            <v-btn text small color="primary" @click="show_weights_dialog=true">{{$t('change')}}</v-btn>
                            <v-btn text small color="error" @click="RemoveWeightVariable">{{$t('remove')}}</v-btn>
                        </div>
                    </div>
                    <div v-else class="variable-panel-empty">
                        <v-btn class="page-btn" outlined small @click="show_weights_dialog=true">
                            <v-icon small>mdi-scale-balance</v-icon>{{$t('select_weight_variable')}}
                        </v-btn>
                    </div>
                </div>

            </div>  `    
});

