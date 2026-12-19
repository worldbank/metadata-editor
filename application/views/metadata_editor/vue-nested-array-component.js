///// nested-array-component.js
Vue.component('nested-array', {
    props:['value','columns','path','title','field'],
    data: function () {    
        return {
            //local_data: [],
            key_path: this.path,
            active_sections:[],
            open_panels: [0]
        }
    },
    computed: {
        local_data(){
            let value= numberedObjectToList(this.value);

            if (!Array.isArray(value) || value.length<1){
                value= [{}];
            }
            return value;
        },
        localColumns(){
            return this.columns;
        },
        isFieldReadOnly() {
            if (!this.$store.getters.getUserHasEditAccess) {
              return true;
            }

            if (!this.field){
                return false;
            }
      
            return this.field.is_readonly;
          }
        
    },
    methods:{
        localValueToString(item)
        {
            return this.nestedArrayToStringValue(item);
        },
        countRows: function(){
            return this.local_data.length;
        },
        addRow: function (){    
            this.local_data.push({});
            this.open_panels.push(this.local_data.length - 1);
            this.$emit('input', JSON.parse(JSON.stringify(this.local_data)));
        },
        hasContent: function (value){
            if (value === null || value === undefined) {
                return false;
            }
            if (typeof value === 'object') {
                return Object.values(value).some(this.hasContent);
            }
            return String(value).trim() !== '';
        },
        confirmRemove: function (index){
            const vm = this;
            const clearing = this.local_data.length <= 1;
            if (!this.hasContent(this.local_data[index])) {
                this.remove(index);
                return;
            }
            PageConfirm.ask({
                title: clearing ? vm.$t('clear_entry') : vm.$t('remove_entry'),
                message: clearing
                    ? vm.$t('confirm_clear_entry', { title: vm.title })
                    : vm.$t('confirm_remove_entry', { number: index + 1, title: vm.title }),
                confirmLabel: clearing ? vm.$t('clear') : vm.$t('remove'),
                danger: true
            }).then(function (ok) {
                if (ok) {
                    vm.remove(index);
                }
            });
        },
        remove: function (index){
            if (this.local_data.length > 1) {
                this.open_panels = this.open_panels
                    .filter(function (i) { return i !== index; })
                    .map(function (i) { return i > index ? i - 1 : i; });
            }
            this.local_data.splice(index,1);
            this.$emit('input', JSON.parse(JSON.stringify(this.local_data)));
        },
        onDragEnd: function (event){
            const from = event.oldIndex;
            const to = event.newIndex;
            if (from === to) {
                return;
            }
            this.open_panels = this.open_panels.map(function (i) {
                if (i === from) {
                    return to;
                }
                if (from < to && i > from && i <= to) {
                    return i - 1;
                }
                if (from > to && i >= to && i < from) {
                    return i + 1;
                }
                return i;
            });
        },
        localValue: function(index,key)
        {
            return _.get(this.local_data[index],key);
        },
        update: function (index, key, value)
        {
            if (Array.isArray(this.local_data[index])){
                this.local_data[index] = {};
            }

            if (key.indexOf(".") !== -1 && this.local_data[index][key]){
                delete this.local_data[index][key];
            }

            _.set(this.local_data[index],key,value);
            this.$emit('input', JSON.parse(JSON.stringify(this.local_data)));
        },
        updateSection: function (index, key, value)
        {
            // Merge the section value with the existing item
            _.merge(this.local_data[index], value);
            this.$emit('input', JSON.parse(JSON.stringify(this.local_data)));
        },

        fieldDisplayType(field)
        {
            if (field.display_type){
                return field.display_type;
            }

            if (_.includes(['text','string','integer','boolean','number'],field.display_type)){
                return 'text';
            }            
            
            return field.type;
        }
    },
    template: `
            <div class="nested-array" >

                <template>                
                    <v-expansion-panels v-model="open_panels" :multiple="true" :disabled="isFieldReadOnly">
                        <draggable tag="v-expansion-panel" :list="local_data" handle=".handle" @end="onDragEnd">
                        <v-expansion-panel v-for="(item,index) in local_data">
                        <v-expansion-panel-header>

                        <v-row class="handle">
                            <v-col sm="6" md="8" align="start">
                                <div class="float-left mr-2"><v-icon>mdi-file-tree-outline</v-icon> {{index + 1}} - {{title}}</div>
                                <div class="float-left text-wrap text-truncate text-muted text-normal" style="max-width: 300px;">{{localValueToString(item)}}</div>
                            </v-col>
                            <v-col sm="6" md="4" class="text-right">
                                <button type="button" class="btn btn-xs btn-outline-danger" @click.stop="confirmRemove(index)">
                                    <span v-if="local_data.length>1">{{$t("remove")}}</span>
                                    <span v-else>{{$t("clear")}}</span>
                                    </button>
                            </v-col>
                        </v-row>

                        </v-expansion-panel-header>
                        <v-expansion-panel-content>
                            <template>
                                <div v-for="(column,idx_col) in localColumns" scope="row" :key="column.key" >

                                    <div>
                                    
                                    <template v-if="!_.includes(['nested_array','section'],column.type)">                                    
                                        <form-input
                                            :value="localValue(index,column.key)"
                                            :field="column"                            
                                            @input="update(index,column.key, $event)"
                                        ></form-input>
                                    </template>
                                    <template v-else-if="column.type=='section' && column.display_type=='bounding_box'">
                                        <!-- bounding box section -->                                        
                                        <editor-bounding-box-field
                                            :key="column.key"
                                            :value="localValue(index,column.key)"
                                            @input="updateSection(index,column.key, $event)"
                                            :field="column">
                                        </editor-bounding-box-field>
                                        <!-- end bounding box section -->
                                    </template>
                                    <template v-else-if="column.type=='section'">
                                        <!-- section -->                                        
                                        <nested-section-subsection
                                            :key="column.key"
                                            :parentElement="local_data[index]"
                                            :value="local_data[index][column.key+'section']"
                                            @input="updateSection(index,column.key+'section', $event)"
                                            :value="localValue(index,column.key)"
                                            @input="updateSection(index,column.key, $event)"
                                            :columns="column.props"
                                            :title="column.title"
                                            :path="column.key">
                                        </nested-section-subsection>
                                        <!-- end section -->
                                    </template>

                                    <template v-else-if="column.type=='nested_array'">
                                        <nested-array
                                            :key="column.key" 
                                            :value="localValue(index,column.key)"
                                            @input="update(index,column.key, $event)"
                                            :columns="column.props"
                                            :title="column.title"
                                            :path="column.key"
                                            :field="column">
                                        </nested-array> 
                                    </template>

                                    </div>
                                    
                                </div>
                            
                            </template>

                        </v-expansion-panel-content>
                        </v-expansion-panel>
                        </draggable>
                    </v-expansion-panels>
                    <div class="d-flex justify-content-center m-3">
                        <button type="button" class="btn btn-light btn-sm btn-outline-primary" @click="addRow" >{{$t("add_section")}} - {{title}}</button>
                    </div>
                
                </template>


            </div>  `    
})