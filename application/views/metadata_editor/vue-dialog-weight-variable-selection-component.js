Vue.component('dialog-weight-variable-selection', {
    props:['value',"selected_items","variables"],
    data() {
        return {
            selection:''
        }
    }, 
    mounted: function () {
    },      
    methods: {   
        closeDialog: function(){
            this.dialog = false;
            this.$emit('selected', this.selection);
            this.selection = '';
        },
        /*isItemIncluded(uid){
            if (!this.selected_items){
                return false;
            }
            
            for(var i=0; i<this.selected_items.length; i++){
                if (this.selected_items[i]==uid){
                    return true;
                }
            }
            return false;
        },*/
        selectedVariable: function(){
            if (!this.selection){
                return null;
            }
            for (var i=0; i<this.Variables.length; i++){
                if (this.Variables[i].uid==this.selection){
                    return this.Variables[i];
                }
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
        Variables(){
            //return only variables with var_wgt==1
            variables = [];
            if (Array.isArray(this.variables)){
                for (var i=0; i<this.variables.length; i++){
                    if (Number(this.variables[i].var_wgt)===1){
                        variables.push(this.variables[i]);
                    }
                }
            }
            return variables;
        },
        ProjectID(){
            return this.$store.state.project_id;
        }        
    },
    template: `
        <div class="vue-dialog-component">

            <!-- dialog -->
            <v-dialog v-model="dialog" max-width="580" persistent scrollable content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">
                            {{$t("select_weight_variable")}}
                            <span v-if="selection" class="schemas-code ml-2">{{selection}}</span>
                        </h2>
                        <v-btn icon small class="page-dialog-close" @click="closeDialog">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <div v-if="Variables && Variables.length>0" class="dfi-report-item">
                            <v-virtual-scroll
                                :items="Variables"
                                height="360"
                                item-height="42"
                            >
                                <template v-slot:default="{ item,index }">
                                    <v-list-item :key="index" v-if="item.uid" dense :style="index > 0 ? 'border-top: 1px solid #eef0f5;' : ''">
                                        <v-list-item-action class="mr-3 my-0">
                                            <input type="radio" name="variable-selected" v-model="selection" :value="item.uid" :id="item.uid"/>
                                        </v-list-item-action>
                                        <v-list-item-content class="py-0">
                                            <v-list-item-title class="text-body-2">
                                                <label :for="item.uid" class="mb-0" style="cursor: pointer; font-weight: 400;">
                                                    <span class="font-weight-medium">{{item.name}}</span>
                                                    <span v-if="item.labl" class="text--secondary"> — {{item.labl}}</span>
                                                </label>
                                            </v-list-item-title>
                                        </v-list-item-content>
                                    </v-list-item>
                                </template>
                            </v-virtual-scroll>
                        </div>
                        <div v-else class="page-empty-state">
                            {{$t("no_weight_variable_found")}}
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="closeDialog">
                            {{$t("close")}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
            <!-- end dialog -->

        </div>
    `
});

