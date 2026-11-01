///variable edit form
Vue.component('variable-edit', {
    props:['variable','index_key','multi_key'],
    data: function () {    
        return {
            drawer: true,       
            drawer_mini: true,
            form_local:{},
            maxCategories: 500, // Legacy blob projects: cap in-memory frequency rows
            sum_stats_options:
            {
                'wgt':true,
                'freq':true,
                'missing':true,
                'vald':true,
                'invd':true,
                'min':true,
                'max':true,
                'mean':true,
                'mean_wgt':true,
                'stdev':true,
                'stdev_wgt':true
            }            
        }        
    },
    watch: {          
        'variable.sum_stats_options': {
            handler(newVal, oldVal) {
                // Ensure reactivity when sum_stats_options changes
                if (newVal && typeof newVal === 'object') {
                    this.$forceUpdate();
                }
            },
            deep: true
        },
    },    
    created: function () {
       if (this.variable.var_concept==undefined){
           this.variable.var_concept=[{}];
       }

       if (!this.variable.var_valrng){
            this.variable.var_valrng={
                "range":{
                    "min":null,
                    "max":null
                }
            };
        }

        if (!this.variable.var_invalrng){
            this.variable.var_invalrng={
                "values":[]
            };            
        }

        var _wid = this.variable.var_wgt_id;
        if (_wid === 0 || _wid === '0' || _wid === null || _wid === undefined || _wid === '' || !(Number(_wid) > 0)) {
            Vue.set(this.variable, 'var_wgt_id', '');
        }

        if (this.variable.var_wgt && Array.isArray(this.variable.var_wgt_id)){
            this.variable.var_wgt_id=this.variable.var_wgt_id[0];
        }

        // Initialize sum_stats_options properly with Vue.set for reactivity
        if (!this.variable.sum_stats_options){
            Vue.set(this.variable, 'sum_stats_options', JSON.parse(JSON.stringify(this.sum_stats_options)));
        } else {
            // Ensure all required properties exist
            const defaultOptions = JSON.parse(JSON.stringify(this.sum_stats_options));
            for (const key in defaultOptions) {
                if (!(key in this.variable.sum_stats_options)) {
                    Vue.set(this.variable.sum_stats_options, key, defaultOptions[key]);
                }
            }
        }
    },
    mounted: function() {
        // Ensure sum_stats_options are properly initialized after component is mounted
        this.ensureSumStatsOptions();
    },
    computed: {
        hasDeclaredMissing: function() {
            var inval = this.variable && this.variable.var_invalrng;
            return !!(inval && ((inval.values && inval.values.length) || (inval.ranges && inval.ranges.length)));
        },
        // invd counts every missing case. Until the stats report system missing on its own
        // (missing-values-model.md slice 3), say so when codes or ranges are declared.
        invalidCountLabel: function() {
            return this.hasDeclaredMissing ? this.$t('missing_system_and_declared') : this.$t('system_missing');
        },
        /**
         * Rows under the frequencies: system missing and declared missing separately when
         * the stats report sysmiss_count; otherwise one row with every missing case.
         */
        missingSummaryRows: function() {
            var invd = Number(this.variableStatsInValidCount(this.variable)) || 0;
            var sys = this.variable ? this.variable.sysmiss_count : null;
            if (sys === null || sys === undefined || sys === '' || isNaN(Number(sys))) {
                return [{key: 'all', label: this.invalidCountLabel, title: this.invalidCountTitle, count: invd}];
            }
            sys = Number(sys);
            var rows = [];
            if (sys > 0) {
                rows.push({key: 'sys', label: this.$t('system_missing'), title: '', count: sys});
            }
            var declared = invd - sys;
            if (declared > 0) {
                rows.push({key: 'declared', label: this.$t('declared_missing'), title: this.$t('declared_missing_help'), count: declared});
            }
            return rows;
        },
        invalidCountTitle: function() {
            return this.hasDeclaredMissing ? this.$t('missing_system_and_declared_help') : '';
        },
        isMigrated: function() {
            return true;
        },
        /**
         * Rows the legacy frequency table works from (unmigrated blob payload only).
         */
        categorySource: function() {
            return this.Variable.var_catgry || [];
        },
        hasFrequencies: function() {
            if (this.isMigrated) {
                var count = this.variable.frequency_count;
                if (count > 0) {
                    return true;
                }
                var block = this.$store.state.variable_values;
                if (block && Number(block.uid) === Number(this.variable.uid)
                    && block.frequencies && (block.frequencies.total > 0 || (block.frequencies.items && block.frequencies.items.length))) {
                    return true;
                }
                return false;
            }
            return this.categorySource.length > 0;
        },
        invalrngValues: function() {
            if (this.variable.var_invalrng && this.variable.var_invalrng.values) {
                return this.variable.var_invalrng.values;
            }
            return [];
        },
        distinctValueCount: function() {
            var count = this.variable.distinct_value_count;
            return (count === undefined || count === null || count === '') ? null : parseInt(count, 10);
        },
        labelledValueCount: function() {
            var count = this.variable.labelled_value_count;
            return (count === undefined || count === null || count === '') ? null : parseInt(count, 10);
        },
        /**
         * A variable whose frequencies were not computed. Say what is known — how many
         * distinct values exist and how many are labelled — so the choice to compute them
         * is the user's rather than a guess. A variable that poses no such question gets
         * no notice.
         */
        showValueCoverage: function() {
            if (this.hasFrequencies || !(this.distinctValueCount > 0)) {
                return false;
            }
            // Unlabelled variables are ordinary; only surface notices when value labels exist.
            if (!(this.labelledValueCount > 0)) {
                return false;
            }
            return !!this.frequenciesSkippedMessageKey;
        },
        frequenciesSkippedReason: function() {
            return this.variable.frequencies_skipped_reason || null;
        },
        /**
         * `not_labelled` is the ordinary case of a variable that carries no value labels
         * at all, which is unremarkable and would otherwise put a notice on most of the
         * file. The reasons named here each describe a decision the user can overturn.
         */
        frequenciesSkippedMessageKey: function() {
            var freqOn = !!(this.Variable.sum_stats_options && this.Variable.sum_stats_options.freq);
            var known = {
                over_auto_limit: freqOn
                    ? 'frequencies_over_auto_limit_regenerate_message'
                    : 'frequencies_over_auto_limit_message',
                over_max_limit: 'frequencies_over_max_limit_message',
                labels_did_not_cover: freqOn
                    ? 'frequencies_not_computed_regenerate_message'
                    : 'frequencies_not_computed_message'
            };
            return known[this.frequenciesSkippedReason] || null;
        },
        frequencyLimits: function() {
            var limits = (typeof CI !== 'undefined' && CI.variable_frequency_limits) || {};
            return {
                auto: limits.frequency_auto_limit || 0,
                max: limits.frequency_max_limit || 0
            };
        },
        /**
         * Each reason needs a different next step: ask for them, raise a limit, or nothing.
         * The limit that was exceeded is named, so the number is not a mystery.
         */
        frequenciesSkippedMessage: function() {
            var key = this.frequenciesSkippedMessageKey || 'frequencies_not_computed_message';
            return this.$t(key, {
                auto_limit: this.frequencyLimits.auto,
                max_limit: this.frequencyLimits.max
            });
        },
        localVariable: {
            get(){
                let variable_= { 
                    'variable':this.variable
                }
    
                return variable_;
            }
        },
        Variable:{
            get(){
                if (!this.variable.sum_stats_options) {
                    Vue.set(this.variable, 'sum_stats_options', JSON.parse(JSON.stringify(this.sum_stats_options)));
                }
                return this.variable;
            },
            set(newValue){
                this.variable=newValue;                
            }
        },
        active_tab: {
            get() {
              return this.$store.getters["getVariablesActiveTab"];
            },
            set(newValue) {
              return this.$store.commit("variables_active_tab", newValue);
            },
          },        
                
        Variables(){
            variablesByFile= this.$store.getters.getVariablesAll;
            if (!variablesByFile){
                return [];
            }

            variables = variablesByFile[this.VariableFileID];
            return variables;
        },
        VariableFileID()
        {
            return this.Variable.fid;
        },
        
        //combine categories and frequencies values
        variableCategoriesAndFrequencies()
        {
            const allCategories = this.categorySource;
            const maxCategories = this.maxCategories;
            
            // Early exit if no categories
            if (allCategories.length === 0) {
                return [];
            }

            // Limit to first 500 categories (legacy blob projects)
            const limitedCount = Math.min(allCategories.length, maxCategories);
            const categoryValueSet = new Set();
            const categories = [];
            
            // Process first 500 categories and build value set
            for (var i = 0; i < limitedCount; i++) {
                const cat = allCategories[i];
                const value = cat.value;
                categoryValueSet.add(String(value));

                const row = {
                    value: value,
                    labl: cat.labl || null,
                    stats: cat.stats || null
                };
                if (cat.is_missing !== undefined && cat.is_missing !== null && cat.is_missing !== '') {
                    row.is_missing = cat.is_missing;
                }
                categories.push(row);
            }

            // If no labels, return early
            const allLabels = this.Variable.var_catgry_labels;
            if (!allLabels || allLabels.length === 0) {
                return categories;
            }

            // Build label map
            const labelMap = {};
            const labelCount = allLabels.length;
            
            // Single pass through labels - only store labels that match our first 500 categories            
            for (var i = 0; i < labelCount; i++) {
                const label = allLabels[i];
                const labelValueStr = String(label.value);

                if (categoryValueSet.has(labelValueStr) && label.labl) {
                    labelMap[label.value] = label.labl;
                }
            }

            // Update labels in categories using the lookup map
            for (var i = 0; i < categories.length; i++) {
                const catValue = categories[i].value;
                if (labelMap[catValue]) {
                    categories[i].labl = labelMap[catValue];
                }
            }

            // Add categories from labels that are not in the frequencies (only until we reach 500 total)
            if (categories.length < maxCategories) {
                for (var i = 0; i < allLabels.length && categories.length < maxCategories; i++) {
                    const label = allLabels[i];
                    const labelValueStr = String(label.value);
                    if (!categoryValueSet.has(labelValueStr)) {
                        categories.push({
                            value: label.value,
                            labl: label.labl || null
                        });
                        categoryValueSet.add(labelValueStr);
                    }
                }
            }

            return categories;
        },
        // Check if variable exceeds max categories (hide frequencies table)
        exceedsMaxCategories: function() {
            return this.categoriesCount > this.maxCategories;
        },
        categoriesCount: function() {
            const categoriesCount = this.variable.var_catgry ? this.variable.var_catgry.length : 0;
            const labelsCount = this.variable.var_catgry_labels ? this.variable.var_catgry_labels.length : 0;
            return categoriesCount + labelsCount;
        },
        isWeighted(){
            var w = this.Variable['var_wgt_id'];
            return w !== undefined && w !== null && w !== '' && Number(w) > 0;
        },
        hasAssignedWeightVariable(){
            var w = this.variable.var_wgt_id;
            return w !== undefined && w !== null && w !== '' && Number(w) > 0;
        },
        WeightedValidRangeCount(){
            let count=0;
            const source=this.categorySource;
            if (!source.length){
                return 0;
            }

            for(i=0;i<source.length;i++){                
                let catgry=source[i]; 
                
                if (!catgry.stats){
                    continue;
                }

                //skip missing values
                /*if (catgry.value && this.VariableIsMissing(catgry.value)){
                    continue;
                }*/

                if (catgry.is_missing && catgry.is_missing=='1'){
                    continue;
                }

                for(j=0;j<catgry.stats.length;j++){
                    if (catgry.stats[j]['type'] && catgry.stats[j].type=='freq' && (catgry.stats[j]['wgtd'] && catgry.stats[j].wgtd=='wgtd') ){
                        if (catgry.stats[j]['value']){
                            count=count+ Number(catgry.stats[j].value);
                        }
                    }
                }
            }
            return count;
        },
        ValidRangeCount(){
            let count=0;
            const source=this.categorySource;
            if (!source.length){
                return 0;
            }

            for(i=0;i<source.length;i++){                
                let catgry=source[i]; 
                
                if (!catgry.stats){
                    continue;
                }

                if (catgry.is_missing && catgry.is_missing=='1'){
                    continue;
                }

                for(j=0;j<catgry.stats.length;j++){
                    if (catgry.stats[j]['wgtd'] && catgry.stats[j].wgtd=='wgtd'){
                        continue;
                    }
                    if (catgry.stats[j]['type'] && catgry.stats[j].type=='freq'  ){
                        if (catgry.stats[j]['value']){
                            count=count + Number(catgry.stats[j].value);
                        }
                    }
                }
            }            
            return count;
        },
    },
    methods: {
        update: function (key, value)
        {
            key=key.replace('variable.','');
            if (key.indexOf(".") !== -1 && this.variable[key]){
                delete this.variable[key];
            }
            _.set(this.variable,key,value);
        },
        updateSection: function (obj)
        {
            this.update(obj.key,obj.value);
        },

        localValue: function(key)
        {
            //remove 'variable.' from key
            key=key.replace('variable.','');
            return _.get(this.variable,key);
        },
        RoundNumbers(value, decimals){
            if (!value){
                return value;
            }

            value=Number(value);
            return value.toFixed(decimals);
        },
        OnVariableWeightChange(e){
            var idNum = (e === null || e === undefined || e === '') ? 0 : Number(e);
            if (idNum > 0 && !isNaN(idNum)) {
                if (this.variable.var_format && this.variable.var_format.type){
                    if (this.variable.var_format.type=='character'){
                        Vue.delete(this.variable, 'var_wgt_id');
                        alert(this.$t('character_variable_cannot_be_weighted', {variable_name: this.variable.name}));
                        return;
                    }
                }
                Vue.set(this.variable, 'var_wgt_id', e);
                Vue.set(this.variable, 'update_required', true);
            } else {
                // Keep the key so multi-select can tell "cleared" from "not edited".
                Vue.set(this.variable, 'var_wgt_id', 0);
            }
            this.$emit('documentation-changed');
        },
        sectionEnabled: function(section){
            
            if (section.items==undefined){
                return false;
            }

            for(i=0;i<section.items.length;i++){
                if (section.items[i].enabled){
                    return true;
                }
            }
            return false;
        },
        sumStatCodeToLabel: function(code)
        {
            if (code=='vald'){
                return this.$t('valid');
            }
            
            if (code=='invd'){
                return this.$t('invalid');
            }

            return this.$t(code);
        },
        VariablePercent(variable, catgry){
           if (variable && variable.var_valrng && variable.var_valrng.range){
                let catgry_freq=this.VariableCategoryFrequency(catgry);
                let percent=(catgry_freq/this.ValidRangeCount)*100;

                if (!Number.isInteger(percent)){
                    return percent.toFixed(1);
                }
                return percent;
           }
           return 0;           
        },
        VariablePercentWeighted(variable, catgry){
            if (variable && variable.var_valrng && variable.var_valrng.range){
                 let catgry_freq=this.VariableCategoryFrequencyWeighted(catgry);
                 let percent= (catgry_freq/this.WeightedValidRangeCount)*100;                

                if (!Number.isInteger(percent)){
                    return percent.toFixed(1);
                }
                return percent;
            }
            return 0;           
         },        
        VariableCategoryFrequency(catgry){
            if (catgry && catgry.stats){
                for(i=0;i<catgry.stats.length;i++){
                    if (catgry.stats[i]['wgtd'] && catgry.stats[i].wgtd=='wgtd'){
                        continue;
                    }
                    if (catgry.stats[i].type=='freq'){
                        return catgry.stats[i].value;
                    }
                }
            }
            return 0;
        },
        VariableCategoryFrequencyWeighted(catgry){
            if (catgry && catgry.stats){
                for(i=0;i<catgry.stats.length;i++){
                    if (catgry.stats[i].type=='freq' && (catgry.stats[i]['wgtd'] && catgry.stats[i].wgtd=='wgtd') ){
                        return catgry.stats[i].value;
                    }
                }
            }
            return 0;
        },
        variableStatsInValidCount: function(variable){
            if (variable.var_sumstat){
                for(i=0;i<variable.var_sumstat.length;i++){
                    if (variable.var_sumstat[i].type=='invd'){
                        return variable.var_sumstat[i].value;
                    }
                }
            }
            return 0;
        },
        variableSumStatEnabled: function (stat){
            if (this.Variable.sum_stats_options && this.Variable.sum_stats_options[stat]){
                return this.Variable.sum_stats_options[stat];
            }
            return false;
        },
                
        VariableLabelByValue: function(value){
            if (this.variable.var_catgry_labels){
                for(i=0;i<this.variable.var_catgry_labels.length;i++){
                    if (this.variable.var_catgry_labels[i].value==value && this.variable.var_catgry_labels[i].labl){
                        return this.variable.var_catgry_labels[i].labl;
                    }
                }
            }
        },
        VariableIsMissing: function(value){
            if (this.variable.var_invalrng && this.variable.var_invalrng.values){
                for(i=0;i<this.variable.var_invalrng.values.length;i++){
                    if (this.variable.var_invalrng.values[i]==value){
                        return true;
                    }
                }
            }
            return false;
        },
        getWgtFieldValue: function(field,value)
        {
            if (!this.Variable.sum_stats_options || !this.Variable.sum_stats_options.wgt){
                return false;
            }

            return value;
        },

        
        ensureSumStatsOptions: function() {
            // Ensure sum_stats_options exists and has all required properties
            if (!this.variable.sum_stats_options) {
                Vue.set(this.variable, 'sum_stats_options', JSON.parse(JSON.stringify(this.sum_stats_options)));
            } else {
                const defaultOptions = JSON.parse(JSON.stringify(this.sum_stats_options));
                for (const key in defaultOptions) {
                    if (!(key in this.variable.sum_stats_options)) {
                        Vue.set(this.variable.sum_stats_options, key, defaultOptions[key]);
                    }
                }
            }
        },
        
        onSumStatsOptionChange: function(option, value) {
            // Handle changes to sum_stats_options with proper reactivity
            Vue.set(this.Variable.sum_stats_options, option, value);
            
            // Special handling for weighted statistics
            if (option === 'wgt' && !value) {
                Vue.set(this.Variable.sum_stats_options, 'mean_wgt', false);
                Vue.set(this.Variable.sum_stats_options, 'stdev_wgt', false);
                if (Object.prototype.hasOwnProperty.call(this.variable, 'var_wgt_id')) {
                    Vue.delete(this.variable, 'var_wgt_id');
                }
            }
            
            // Flag refresh stats only when a change requires re-running the data API:
            // - freq turned from false to true (to get var_catgry again)
            // Display/export-only options (min, max, mean, stdev, vald, invd, missing, mean_wgt, stdev_wgt, wgt)
            // and freq turned to false do not require refresh.
            if (option === 'freq' && value === true) {
                Vue.set(this.variable, 'update_required', true);
            }
            this.$emit('documentation-changed');
        }

    },
    template: `
        <div class="variable-edit-component pb-5">
        <template>
            <v-tabs v-model="active_tab">
                <v-tab key="statistics" href="#statistics">{{$t('statistics')}}</v-tab>
                <v-tab key="weights" href="#weights">
                    {{$t('weights')}} <span v-if="hasAssignedWeightVariable"><v-icon style="color:green;">mdi-circle-medium</v-icon></span></v-tab>
                <v-tab key="documentation" href="#documentation">{{$t('documentation')}}</v-tab>
                <v-tab key="json" href="#json">{{$t('json')}}</v-tab>

                <v-tab-item key="statistics" value="statistics">
                
                    <!-- statistics tab -->
                    <div style="overflow:auto;padding:10px;font-size:smaller;">

                    <div class="row no-gutters" v-if="Variable.sum_stats_options">
                        <div class="col-md-3 v-checkbox-rm-styles v-checkbox-summary-stats">
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('wgt', value)" v-model="Variable.sum_stats_options.wgt" :indeterminate="Variable.sum_stats_options.wgt==null" :label="$t('weighted_statistics')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('freq', value)" v-model="Variable.sum_stats_options.freq" :indeterminate="Variable.sum_stats_options.freq==null" :label="$t('frequencies')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('missing', value)" v-model="Variable.sum_stats_options.missing" :indeterminate="Variable.sum_stats_options.missing==null" :label="$t('list_missings')"></v-checkbox></div>
                            <div class="mt-3 mb-2 border-bottom w-50 ">{{$t('summary_stats')}}:</div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('vald', value)" v-model="Variable.sum_stats_options.vald" :indeterminate="Variable.sum_stats_options.vald==null"  :label="$t('valid')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('invd', value)" v-model="Variable.sum_stats_options.invd" :indeterminate="Variable.sum_stats_options.invd==null"  :label="$t('invalid')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('min', value)" v-model="Variable.sum_stats_options.min" :indeterminate="Variable.sum_stats_options.min==null"  :label="$t('min')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('max', value)" v-model="Variable.sum_stats_options.max" :indeterminate="Variable.sum_stats_options.max==null" :label="$t('max')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('mean', value)" v-model="Variable.sum_stats_options.mean" :indeterminate="Variable.sum_stats_options.mean==null" :label="$t('mean')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('mean_wgt', value)" v-model="Variable.sum_stats_options.mean_wgt" :indeterminate="Variable.sum_stats_options.mean_wgt==null" :label="$t('weighted_mean')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('stdev', value)" v-model="Variable.sum_stats_options.stdev" :indeterminate="Variable.sum_stats_options.stdev==null" :label="$t('stddev')"></v-checkbox></div>
                            <div><v-checkbox @change="(value) => onSumStatsOptionChange('stdev_wgt', value)" v-model="Variable.sum_stats_options.stdev_wgt" :indeterminate="Variable.sum_stats_options.stdev_wgt==null" :label="$t('weighted_stddev')"></v-checkbox></div>                            
                        </div>
                        <div class="col-md-9">

                            <div v-if="showValueCoverage" class="alert alert-info mt-3 mb-3">
                                <div class="row no-gutters align-items-center">
                                    <div class="col-auto pr-3">
                                        <v-icon x-large aria-hidden="false" class="var-icon" style="color:#2196f3">mdi-information-outline</v-icon>
                                    </div>
                                    <div class="col">
                                        <div>{{$t('distinct_values')}}: <strong>{{distinctValueCount}}</strong>
                                            <span v-if="labelledValueCount!==null">&nbsp;&middot;&nbsp;{{$t('labelled_values')}}: <strong>{{labelledValueCount}}</strong></span>
                                        </div>
                                        <div>{{frequenciesSkippedMessage}}</div>
                                    </div>
                                </div>
                            </div>

                            <div v-if="hasFrequencies && Variable.sum_stats_options && Variable.sum_stats_options.freq==true">
                            <h5>{{$t('frequencies')}}</h5>

                            <paged-frequencies-grid
                                v-if="isMigrated"
                                :sid="$store.getters['getProjectID']"
                                :uid="variable.uid"
                                :is-weighted="isWeighted"
                                :show-weighted="Variable.sum_stats_options && Variable.sum_stats_options.wgt"
                                :invalrng-values="invalrngValues"
                            />

                            <template v-else>
                            <div v-if="exceedsMaxCategories" class="alert alert-warning mt-3 mb-3">
                                <div class="row no-gutters align-items-center">
                                    <div class="col-auto pr-3">
                                        <v-icon x-large aria-hidden="false" class="var-icon" style="color:orange">mdi-alert</v-icon>
                                    </div>
                                    <div class="col">
                                        <span style="font-size:1.2em;">{{$t('too_many_categories_frequencies_message')}}</span>
                                    </div>
                                </div>
                            </div>

                            <table v-else class="table table-sm variable-frequencies">
                                <tr>
                                    <th>{{$t('value')}}</th>
                                    <th>{{$t('label')}}</th>
                                    <th>{{$t('cases')}}</th>
                                    <th v-if="isWeighted">{{$t('weighted')}}</th>
                                    <th>&nbsp;</th>
                                </tr>
                                <tr v-for="catgry in variableCategoriesAndFrequencies">
                                    <td>{{catgry.value}}</td>
                                    <td>{{catgry.labl}}</td>
                                    <td>
                                    <template v-for="stat in catgry.stats">
                                        <template v-if="stat.wgtd!='wgtd'">{{stat.value}}</template>
                                    </template>
                                    </td>
                                    <td v-if="isWeighted">
                                    <template v-for="stat in catgry.stats">
                                        <template v-if="stat.wgtd=='wgtd'">{{stat.value}}</template>
                                    </template>
                                    </td>
                                    <td style="min-width:80px;">
                                        <div v-if="catgry.is_missing==1 || VariableIsMissing(catgry.value)">{{$t('missing')}}</div>
                                        <div v-else>
                                        <div class="progress" v-if="isWeighted==false">
                                            <div class="progress-bar progress-bar bg-warning" role="progressbar" :style="'width: ' + VariablePercent(variable, catgry) + '%'" :aria-valuenow="VariablePercent(variable, catgry)"  aria-valuemin="0" aria-valuemax="100"></div>
                                            <span class="progress-text">{{VariablePercent(variable, catgry)}}%</span>
                                        </div>
                                        <div class="progress" v-if="isWeighted==true && Variable.sum_stats_options && Variable.sum_stats_options.wgt">
                                            <div class="progress-bar progress-bar bg-warning" role="progressbar" :style="'width: ' + VariablePercentWeighted(variable, catgry) + '%'" :aria-valuenow="VariablePercentWeighted(variable, catgry)"  aria-valuemin="0" aria-valuemax="100"></div>
                                            <span class="progress-text">{{VariablePercentWeighted(variable, catgry)}}%</span>
                                        </div>
                                        </div>
                                    </td>
                                </tr>
                                <template v-if="variableStatsInValidCount(variable)>0 && (Variable.sum_stats_options.missing || Variable.sum_stats_options.invd)">
                                <tr v-for="row in missingSummaryRows" :key="'msum-' + row.key">
                                    <td :title="row.title">{{row.label}}</td>
                                    <td></td>
                                    <td>{{row.count}}</td>
                                    <td v-if="isWeighted"></td>
                                    <td>{{$t('missing')}}</td>
                                </tr>
                                </template>
                            </table>
                            </template>

                            <table v-if="isMigrated && variableStatsInValidCount(variable)>0 && (Variable.sum_stats_options.missing || Variable.sum_stats_options.invd)" class="table table-sm variable-frequencies mt-2">
                                <tr v-for="row in missingSummaryRows" :key="'msum2-' + row.key">
                                    <td :title="row.title">{{row.label}}</td>
                                    <td></td>
                                    <td>{{row.count}}</td>
                                    <td v-if="isWeighted"></td>
                                    <td>{{$t('missing')}}</td>
                                </tr>
                            </table>
                            </div>

                            <div v-if="variable.var_sumstat || distinctValueCount !== null || labelledValueCount !== null" class="pb-4">
                            <h5 class="border-bottom">{{$t('summary_stats')}}</h5>                            
                            <table>
                                <template v-if="variable.var_sumstat">
                                <template v-for="sumstat in variable.var_sumstat">                            
                                
                                    <tr v-if="variableSumStatEnabled(sumstat.type) && !sumstat.wgtd">
                                        <td style="width:150px;">
                                            <strong> {{sumStatCodeToLabel(sumstat.type)}}</strong>
                                        </td>
                                        <td>{{RoundNumbers(sumstat.value,2)}}</td>
                                    </tr>
                                    <tr v-else-if="variableSumStatEnabled(sumstat.type + '_wgt') && (sumstat.wgtd && sumstat.wgtd=='wgtd') ">
                                        <td style="width:150px;">
                                            <strong> {{sumStatCodeToLabel(sumstat.type)}} (weighted)</strong>
                                        </td>
                                        <td>{{RoundNumbers(sumstat.value,2)}}</td>
                                    </tr>
                                                               
                                </template>
                                </template>
                                <tr v-if="distinctValueCount !== null">
                                    <td style="width:150px;"><strong>{{$t('distinct_values')}}</strong></td>
                                    <td>{{distinctValueCount}}</td>
                                </tr>
                                <tr v-if="labelledValueCount !== null">
                                    <td style="width:150px;"><strong>{{$t('labelled_values')}}</strong></td>
                                    <td>{{labelledValueCount}}</td>
                                </tr>
                                <!-- range -->
                                <!--
                                <template v-for="(range_value, range_key) in variable.var_valrng.range">                            
                                    <tr>
                                        <td style="width:150px;"><strong>{{sumStatCodeToLabel(range_key)}}</strong></td>
                                        <td>{{range_value}}</td>
                                    </tr>                            
                                </template>
                                -->
                            </table>
                            </div>

                            </div>
                            </div>
                    
                    </div>
                    <!-- end statistics tab -->
                
                </v-tab-item>
                <v-tab-item key="weights" value="weights">
                    <div class="p-3">
                        <variable-weights-component
                            :key="'vw-' + (variable.uid != null ? variable.uid : index_key)"
                            v-model="variable.var_wgt_id"
                            @input="OnVariableWeightChange"
                            :sid="$store.getters['getProjectID']"
                            :fid="VariableFileID"
                            :exclude-uid="variable.uid">
                        </variable-weights-component>
                    </div>
                </v-tab-item>
                <v-tab-item key="json" value="json">
                    <pre>{{variable}}</pre>
                </v-tab-item>
                <v-tab-item key="documentation" value="documentation">
                    
                    <variable-edit-documentation
                        :variable="variable"
                        @documentation-changed="$emit('documentation-changed')"
                    ></variable-edit-documentation>    

                </v-tab-item>
            </v-tabs>
        </template>

        </div>          
        `
});

