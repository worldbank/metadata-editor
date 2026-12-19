//vue-main-form-component ///////////////////////////////////////////////////
Vue.component('form-main', {
    props: ['title', 'items', 'depth', 'css_class','path'],
    data() {
        return {
        }
    },
    methods:{
        activeFormFieldDisplayType()
        {
            const field = this.activeSection;
            if (!field) {
                return '';
            }
            if (field.display_type){
                return field.display_type;
            }

            if (_.includes(['text','string','integer','boolean','number'],field.display_type)){
                return 'text';
            }            
            
            return field.type;
        },
        localValue: function(key)
        {
            return _.get(this.formData,key);
        },
        update: function (key, value)
        {
            if (key.indexOf(".") !== -1 && this.formData[key]){
                delete this.formData[key];
            }

            _.set(this.formData,key,value);
        },
        updateSection: function (obj)
        {
            this.update(obj.key,obj.value);
        }
    },
    computed: {
        formData () {
            return this.$deepModel('formData')
        },
        activeSection()
        {
            return this.$store.state.treeActiveNode;
        },
        formField()
        {
            return this.activeSection;
        },
        // title of the top-level group (e.g. "Study description") that holds the open section
        parentGroupTitle(){
            const key = this.activeSection && this.activeSection.key;
            const groups = this.$store.state.treeItems || [];
            if (!key) {
                return '';
            }
            const contains = function(items) {
                return (items || []).some(function(item) {
                    return item.key === key || contains(item.items);
                });
            };
            for (const group of groups) {
                if (group.key !== key && contains(group.items)) {
                    return group.title;
                }
            }
            return '';
        },
        localColumns(){
            const field = this.activeSection;
            return field && field.items ? field.items : [];
        },
        
        formTextFieldStyle(){            
            return this.$store.state.formTextFieldStyle;
        },
        
        
    },
    template: `
        <div class="metadata-form section-form p-3 pt-5 mb-3" >

            <div v-if="!activeSection" class="text-muted font-small py-3">
                {{ $t('select_form_section') || 'Select a section from the tree.' }}
            </div>

            <template v-else>
            <!-- form-section -->
            <div v-if="activeFormFieldDisplayType()=='section_container'"  class="form-section m-3" >
                <v-form-preview                         
                        :items="formField.items" 
                        :title="formField.title"
                        :path="formField.key"
                        :field="formField"
                    >
                </v-form-preview>
            </div>
            <!-- end-form-section -->

            <!-- form-section -->
            <div v-if="activeFormFieldDisplayType()=='section'"  class="form-section" >        
                <div class="section-form-head">
                    <div class="section-form-heading">
                        <div class="section-form-group" v-if="parentGroupTitle">{{parentGroupTitle}}</div>
                        <h5 class="section-form-title">{{formField.title}}</h5>
                    </div>
                    <field-help-toggle></field-help-toggle>
                </div>
                <div v-for="(column,idx_col) in localColumns" scope="row" :key="column.key" >
                    <template v-if="column.type=='section'">
                        <form-section
                            :parentElement="formData"
                            :value="localValue(column.key)"
                            :columns="column.items"
                            :title="column.title"
                            :path="column.key"
                            :field="column"                            
                            @sectionUpdate="updateSection($event)"
                        ></form-section>                        
                    </template>
                    <template v-if="!_.includes(['section'],column.type)">
                        <form-input
                            :value="localValue(column.key)"
                            :field="column"                            
                            @input="update(column.key, $event)"
                        ></form-input>                    
                    </template>
                </div>
            </div>
            <!-- end-form-section -->


            <div v-if="activeFormFieldDisplayType()!='section'" class="mt-2 mb-3">
                <form-input
                    :value="localValue(formField.key)"
                    :field="formField"
                    @input="update(formField.key, $event)"
                ></form-input>   
            </div>

            </template>

        </div>
    `
});



