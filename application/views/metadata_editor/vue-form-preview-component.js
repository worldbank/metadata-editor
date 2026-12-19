//v-form
Vue.component('v-form-preview', {
    props: ['title', 'items', 'depth', 'css_class','path', 'value'],
    data() {
        return {
            mathjax_loaded: false
        }
    },
    mounted() {
        this.field= this.$store.state.treeActiveNode;

        //mathjax
        setTimeout(() => {
            if (document.querySelector('.content-format-latex') && !this.mathjax_loaded) {
                this.loadMathJax();
                this.mathjax_loaded = true;                
            }
        }
        , 2000);  
        
    },    
    methods:{
        isFieldEmpty: function(itemKey) {
            const value = this.formData[itemKey];
            if (value === "" || value === null || value === undefined) {
                return true;
            }
            if (Array.isArray(value) && value.length === 0) {
                return true;
            }
            if (JSON.stringify(value) === '[{}]' || JSON.stringify(value) === '[[]]') {
                return true;
            }
            if (typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length === 0) {
                return true;
            }
            return false;
        },
        hasDisplayableContent: function(items) {
            if (!items || items.length === 0) return false;
            
            for (let item of items) {
                if (!this.isFieldEmpty(item.key)) {
                    return true;
                }
                if ((item.type === 'section' || item.type === 'section_container') && item.items) {
                    if (this.hasDisplayableContent(item.items)) {
                        return true;
                    }
                }
            }
            return false;
        },
        isEmpty: function(data){
            let tmp=JSON.parse(JSON.stringify(data));
            this.removeEmpty(tmp);

            return tmp;
        },
        removeEmpty: function (obj) {
            const vm=this;
            if (obj === null || typeof obj !== 'object') { return; }
            try {
            Object.keys(obj).forEach(function(key){
                const value=obj[key];
                if (value === "" || value === null || (Array.isArray(value) && value.length === 0) ){
                    delete obj[key];
                } else if (JSON.stringify(value) == '[{}]' || JSON.stringify(value) == '[[]]'){
                    delete obj[key];
                } else if (Object.prototype.toString.call(value) === '[object Object]') {
                    vm.removeEmpty(value);
                } else if (Array.isArray(value)) {
                    value.forEach(function (v) { vm.removeEmpty(v); });
                }
            });
            }catch (error) {
                console.error(error);
            }
        },
        isScriptLoaded: function(src) {
            return document.querySelectorAll(`script[src="${src}"]`).length > 0;
          },        
        loadMathJax: function () {
            if (this.isScriptLoaded(this.MathJaxJSLibPath)) {
                if (typeof MathJax !== 'undefined' && MathJax.startup && MathJax.startup.typeset) {
                    MathJax.typeset();
                } else {
                    if (typeof MathJax !== 'undefined' && MathJax.typeset) {
                        MathJax.typeset();
                    }                    
                }
                return;
            }

            //MathJax configuration
            window.MathJax = {
                tex: { inlineMath: [['$', '$'], ['\\(', '\\)']] },
                svg: { scale: 1 }, // Optional: Adjust scaling for SVG output
                startup: {
                    ready: function () {
                        MathJax.startup.defaultReady();
                        console.log('MathJax is ready with SVG output.');
                    }
                }
            };

            // Dynamically load the MathJax script
            let script = document.createElement('script');
            script.type = 'text/javascript';
            script.async = true;
            //script.src = 'https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-svg.js'; // Use the SVG output processor
            script.src = this.MathJaxJSLibPath; // Use the SVG output processor
            document.head.appendChild(script);
        }      
    },
    computed: {       
        formData () {
            return this.$deepModel('formData')
        },
        
        ProjectType(){
            return this.$store.state.project_type;
        },
        MathJaxJSLibPath(){
            return this.BaseUrl + '/vue-app/assets/mathjax-tex-svg-full.min.js';
        },
        BaseUrl(){
            //remove index.php
            return CI.base_url.replace('/index.php', '');
        }
        
    },
    template: `
        <div :class="'v-form ' + css_class"   style="background:white;padding:5px;">

            <template v-for="item in items">

            <!-- form-section-container -->
                <div v-if="item.type=='section_container' && hasDisplayableContent(item.items)"  class="form-section-container" >
                    
                    <template>
                        <div  class="section-container-title">{{item.title}}</div>                        
                                <v-form-preview
                                        :items="item.items" 
                                        :title="item.title"
                                        :depth="depth + 1"
                                        :path="item.key"
                                        :field="item"
                                        :css_class="'lvl-' + depth"
                                    >
                                </v-form-preview>
                    </template>                    
                </div>
                <!-- end-form-section-container -->

                <!-- form-section -->
                <div v-if="item.type=='section' && hasDisplayableContent(item.items)"  class="form-section mb-3" >
                    <div>
                    <template>
                        <div class="card-x">
                            
                            <div class="card-header-x border-bottom ml-3">
                                <h5>{{item.title}}</h5>
                            </div>
                            <div class="card-body">
                                <v-form-preview
                                        :items="item.items" 
                                        :title="item.title"
                                        :depth="depth + 1"
                                        :path="item.key"
                                        :field="item"
                                        :css_class="'lvl-' + depth"
                                    >
                                </v-form-preview>
                            </div>
                            
                        </div>
                    </template>
                    </div>
                </div>
                <!-- end-form-section -->

                <!--text-field-->
                <div v-if="(item.type=='text' || item.type=='string' || item.type=='textarea' || item.type=='dropdown') && !isFieldEmpty(item.key)">
                    <div class="form-group form-field" :class="['field-' + item.key, item.class] ">
                        <label class="field-label" :for="'field-' + normalizeClassID(item.key)">
                            {{item.title}}
                        </label>
                        <div :class="(item.content_format) ? 'content-format-' + item.content_format : 'content-format-text'">
                            <ul v-if="Array.isArray(formData[item.key])">
                                <li v-for="(val, idx) in formData[item.key]" :key="idx">
                                    {{val}}
                                </li>
                            </ul>
                            <div v-else class="text-block" style="white-space: pre-wrap;">{{formData[item.key]}}</div>
                        </div>
                   
                    </div>

                </div>
                <!--end-text-field-->


            <div v-if="item.type=='array' && !isFieldEmpty(item.key)">
                <div class="form-group form-field form-field-table">
                    <grid-preview-component                    
                        :id="'field-' + normalizeClassID(item.key)" 
                        :value="formData[item.key]"
                        :columns="item.props"
                        :path="item.key"
                        :field="item"
                        >
                    </grid-preview-component>  
                </div>    
            </div>

        <div v-if="item.type=='simple_array' && !isFieldEmpty(item.key)">
            <div class="form-group form-field form-field-table">
                <label :for="'field-' + normalizeClassID(item.key)">{{item.title}}</label>
                <ul>
                    <li v-for="(value, idx) in formData[item.key]" :key="idx">
                        {{value}}
                    </li>
                </ul>
            </div>    
        </div>

        <div v-if="item.type=='nested_array' && !isFieldEmpty(item.key)" class="form-field-nested-array mb-3">
            <h4 class="field-title mt-3">{{item.title}}</h4>
            <nested-section-preview 
                :value="formData[item.key]"                                         
                :columns="item.props"
                :title="item.title"
                :path="item.key">
            </nested-section-preview>  
        </div>

        <div v-if="item.type=='identification_section' && !isFieldEmpty(item.key)">
            <label :for="'field-' + normalizeClassID(field.key)">{{item.title}}</label>
            <identification-section 
                :value="formData[item.key]"                                         
                :columns="item.props"
                :path="item.key">
            </identification-section>  
        </div>
 




        </template> 

            
        </div>
    `
});


