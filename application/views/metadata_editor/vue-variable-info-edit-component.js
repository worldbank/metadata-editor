///variable info edit form
// Two sections of the variable panel, between Value labels and Missing values:
// Variable information (flags, type, decimals, range, display format) and Date (the
// "Date variable" switch, then the date options when it is on).
Vue.component('variable-info', {
    props: {
        value: { type: Object, default: null }
    },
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
            // Date patterns (Date_formats::ui_options): the format a date variable has; it
            // also says what the dates record (full date, month, year, date and time, time).
            date_options: <?php require_once APPPATH . 'libraries/Date_formats.php'; echo json_encode(Date_formats::ui_options()); ?>,
            // Result of the check of the stored values (api/data/date_values_check).
            date_check: null,
            date_check_key: null,
            date_details_open: false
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
        // Values stored as text: text types, and CSV columns read as text (type "unknown").
        HasTextValues: function () {
          var t = this.variable && this.variable.var_format ? this.variable.var_format.type : '';
          return t !== 'numeric';
        },
        OnFormatTypeChange: function () {
          // Text can hold dates too (a CSV date column): keep the date settings, check the values.
          this.RunDateCheck();
          this.notifyDocumentationChanged();
        },
        // The "Date variable" switch: on picks the pattern the file's format stands for
        // (else YYYY-MM-DD); off removes the date settings (null tells the server to).
        OnDateSwitch: function (on) {
          let pattern = null;
          if (on) {
            let sp = this.variable.var_format.source_pattern;
            pattern = sp && this.date_options.patterns[sp] ? sp : 'YYYY-MM-DD';
          }
          Vue.set(this.variable.var_format, 'pattern', pattern);
          Vue.set(this.variable.var_format, 'category', pattern ? this.date_options.patterns[pattern].category : null);
          this.RunDateCheck();
          this.notifyDocumentationChanged();
        },
        OnPatternChange: function (pattern) {
          Vue.set(this.variable.var_format, 'pattern', pattern);
          Vue.set(this.variable.var_format, 'category', this.date_options.patterns[pattern].category);
          this.RunDateCheck();
          this.notifyDocumentationChanged();
        },
        // Stata month, quarter, week, half-year and year dates are stored as counts, not text.
        StataCountUnit: function () {
          let vf = this.variable && this.variable.var_format;
          if (!vf || vf.type !== 'numeric' || !vf.source_name) {
            return null;
          }
          let m = String(vf.source_name).trim().match(/^%-?t([mqhwyb])/);
          return m ? { m: 'month', q: 'quarter', h: 'halfyear', w: 'week', y: 'year', b: 'bday' }[m[1]] : null;
        },
        // Check the stored values: readable as dates, the first value, what they record.
        RunDateCheck: function () {
          let vm = this;
          let v = this.variable;
          let category = v && v.var_format ? v.var_format.category : null;
          if (!v || !category || this.StataCountUnit() || !v.fid || !v.name) {
            this.date_check = null;
            this.date_check_key = null;
            return;
          }
          let key = [v.uid, v.name, category].join('|');
          if (key === this.date_check_key) {
            return;
          }
          this.date_check_key = key;
          this.date_check = { loading: true };
          let url = CI.base_url + '/api/data/date_values_check/' + this.$store.getters['getProjectID'] + '/' + encodeURIComponent(v.fid);
          axios.get(url, { params: { variable: v.name, category: category } })
            .then(function (response) {
              if (vm.date_check_key === key) {
                vm.date_check = response.data;
              }
            })
            .catch(function () {
              if (vm.date_check_key === key) {
                vm.date_check = null;
              }
            });
        },
        // An ISO value (2020-01-15, 2020-01-15 13:30:05, 13:30:05) written in a pattern; null
        // when the value cannot be written in it (a time for a date pattern).
        FormatDateExample: function (value, pattern) {
          let s = String(value || '').trim();
          let d = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
          let t = d ? null : s.match(/^(\d{2}):(\d{2})(?::(\d{2}))?/);
          if (!d && !t) {
            return null;
          }
          let info = this.date_options.patterns[pattern];
          if (!info || (!d && info.category !== 'time')) {
            return null;
          }
          let y = d ? +d[1] : 0, mo = d ? +d[2] : 1, day = d ? +d[3] : 1;
          let hh = d ? (d[4] || '00') : t[1], mi = d ? (d[5] || '00') : t[2], ss = d ? (d[6] || '00') : (t[3] || '00');
          let pad = function (n) { return (n < 10 ? '0' : '') + n; };
          let months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
          // Stata weeks: week 1 starts on 1 January, week 52 runs to the end of the year.
          let doy = d ? Math.round((Date.UTC(y, mo - 1, day) - Date.UTC(y, 0, 1)) / 86400000) + 1 : 1;
          let week = Math.min(Math.floor((doy - 1) / 7) + 1, 52);
          let parts = {
            YYYY: String(y), MM: pad(mo), DD: pad(day), Mon: months[mo - 1], hh: hh, mm: mi, ss: ss,
            Qn: 'Q' + Math.ceil(mo / 3), Www: 'W' + pad(week), Hn: 'H' + (mo <= 6 ? 1 : 2)
          };
          return pattern.replace(/YYYY|Mon|MM|DD|hh|mm|ss|Qn|Www|Hn/g, function (tok) { return parts[tok]; });
        },
        OnFormatNameInput: function (value) {
          Vue.set(this.variable.var_format, 'name', value);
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
        this.RunDateCheck();
    },
    watch: {
        'value.uid': function () {
            this.RunDateCheck();
        }
    },
    computed: {
        // Header summary of Variable information: the data type, then the flags that are on.
        PropertiesSummary: function () {
            let v = this.variable;
            if (!v) {
                return '';
            }
            let parts = [];
            let type = v.var_format ? v.var_format.type : '';
            if (type && this.variable_formats[type]) {
                parts.push(this.variable_formats[type]);
            }
            if (String(v.is_key) === '1') {
                parts.push(this.$t('var_flag_key'));
            }
            if (Number(v.var_wgt) === 1) {
                parts.push(this.$t('var_flag_weight'));
            }
            return parts.join(' · ');
        },
        // Min and max from the data (statistics), shown as text: they are not edited here.
        RangeText: function () {
            let r = this.variable && this.variable.var_valrng && this.variable.var_valrng.range;
            let has = function (x) { return x !== null && x !== undefined && x !== ''; };
            if (!r || (!has(r.min) && !has(r.max))) {
                return '';
            }
            return (has(r.min) ? r.min : '…') + ' – ' + (has(r.max) ? r.max : '…');
        },
        IsRenamed: function () {
            let v = this.variable;
            return !!(v && v.name_in_file && v.name_in_file !== v.name);
        },
        IsDate: function () {
            let vf = this.variable && this.variable.var_format;
            return !!(vf && this.date_options.category_patterns[vf.category]);
        },
        DatePattern: function () {
            if (!this.IsDate) {
                return null;
            }
            let vf = this.variable.var_format;
            let info = this.date_options.patterns[vf.pattern];
            return info && info.category === vf.category ? vf.pattern : this.date_options.category_patterns[vf.category];
        },
        DateUnit: function () {
            return this.DatePattern ? this.date_options.patterns[this.DatePattern].unit : null;
        },
        // Format list grouped by what the dates record, in Date_formats::PATTERNS order.
        PatternGroups: function () {
            let vm = this;
            let groups = [];
            ['date', 'datetime', 'time'].forEach(function (category) {
                let items = [];
                Object.keys(vm.date_options.patterns).forEach(function (pattern) {
                    let info = vm.date_options.patterns[pattern];
                    if (info.category === category) {
                        items.push({ value: pattern, text: pattern + '  ·  ' + vm.$t('date_detail_' + info.unit) });
                    }
                });
                groups.push({ label: vm.$t('date_group_' + category), items: items });
            });
            return groups;
        },
        // What the stored values record: from the check of the values, else the file.
        ValuesDetail: function () {
            let counts = this.StataCountUnit();
            if (counts) {
                return counts;
            }
            if (this.date_check && !this.date_check.loading && this.date_check.detail) {
                return this.date_check.detail;
            }
            return null;
        },
        // Example under the format: the first stored value written in the pattern.
        DateExample: function () {
            if (!this.DatePattern) {
                return null;
            }
            let first = this.date_check && this.date_check.first_value;
            let to = first ? this.FormatDateExample(first, this.DatePattern) : null;
            if (to !== null) {
                return { from: first, to: to };
            }
            return { from: null, to: this.date_options.patterns[this.DatePattern].example };
        },
        // Detail the pattern drops from the stored values, and in which exports
        // (date_export.py: Stata month/quarter/year dates hold counts; SPSS keeps the full
        // value except for years; SAS keeps days; CSV/JSON write what the pattern shows).
        DetailLoss: function () {
            let p = this.DateUnit;
            let v = this.ValuesDetail;
            if (!p || !v || v === 'bday') {
                return null;
            }
            if (p === 'time') {
                return v === 'time' ? null : { message: this.$t('date_time_dropped') };
            }
            if (v === 'time') {
                return { message: this.$t('date_values_are_times') };
            }
            let rank = { second: 0, day: 1, week: 2, month: 3, quarter: 4, halfyear: 5, year: 6 };
            if (rank[p] <= rank[v]) {
                return null;
            }
            let lost = ['Stata'];
            if (p === 'year') {
                lost.push('SPSS');
            }
            if (v === 'second') {
                lost.push('SAS');
            }
            if (['month', 'quarter', 'year'].indexOf(p) >= 0 || (v === 'second' && p !== 'second')) {
                lost.push(this.$t('date_csv_json'));
            }
            return { message: this.$t('date_detail_lost', { detail: this.$t('date_detail_' + p), exports: lost.join(', ') }) };
        },
        // Format each export writes (Date_formats::export_formats): the pattern's, except that
        // the file's own format stays for its application while the pattern is the one it
        // stands for. shows: what the application displays when it has no exact equivalent.
        ExportFormats: function () {
            if (!this.DatePattern) {
                return null;
            }
            let vf = this.variable.var_format;
            let info = this.date_options.patterns[this.DatePattern];
            let out = [
                { app: 'Stata', code: info.stata, shows: info.shows.stata || null },
                { app: 'SPSS', code: info.spss, shows: info.shows.spss || null },
                { app: 'SAS', code: info.sas, shows: info.shows.sas || null }
            ];
            if (vf.source_name && vf.source_pattern === this.DatePattern && vf.source_category === vf.category) {
                let src = String(vf.source_name).trim();
                let i = src.charAt(0) === '%' ? 0 : 1;
                out[i] = { app: out[i].app, code: i === 0 ? src.replace(/^(%-?t)C/, '$1c') : src, shows: null };
            }
            out.push({ app: this.$t('date_csv_json'), code: this.date_options.text_examples[this.DateUnit], shows: null });
            return out;
        },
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
        <div class="variable-info-edit-component var-panel-group" v-if="variable">
            <var-panel-section id="variable_information" :title="$t('variable_information')" :summary="PropertiesSummary">
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_is_key">{{GetFieldTitle('variable.is_key',$t('var_key_variable'))}}</label>
                    <div class="var-prop-value">
                        <v-switch id="var_is_key" class="ma-0 pa-0 var-prop-switch" hide-details dense
                            v-model="variable.is_key" true-value="1" false-value="0"
                            @change="notifyDocumentationChanged"></v-switch>
                    </div>
                </div>
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_is_weight">{{GetFieldTitle('variable.var_wgt',$t('weight_variable'))}}</label>
                    <div class="var-prop-value">
                        <v-switch id="var_is_weight" class="ma-0 pa-0 var-prop-switch" hide-details dense
                            v-model="variable.var_wgt" :true-value="1" :false-value="0"
                            @change="notifyDocumentationChanged"></v-switch>
                    </div>
                </div>
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_format_type">{{GetFieldTitle('variable.var_format.type',$t("data_type"))}}</label>
                    <div class="var-prop-value">
                        <select v-model="variable.var_format.type" class="form-control form-control-sm var-prop-select"
                            id="var_format_type" @change="OnFormatTypeChange">
                            <option value="">-</option>
                            <option v-for="(option_key,option_value) in variable_formats" v-bind:value="option_value">{{$t(option_value)}}</option>
                        </select>
                    </div>
                </div>
                <div class="var-prop-row">
                    <label class="var-prop-label" for="variable_intervals">{{GetFieldTitle('variable.var_intrvl',$t("interval_type"))}}</label>
                    <div class="var-prop-value">
                        <select v-model="variable.var_intrvl" @change="OnIntervalTypeChange(variable.var_intrvl)"
                            class="form-control form-control-sm var-prop-select" id="variable_intervals">
                            <option value="">-</option>
                            <option v-for="(option_key,option_value) in variable_intervals" v-bind:value="option_value">{{ $t(option_value) }}</option>
                        </select>
                    </div>
                </div>
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_dcml">{{GetFieldTitle('variable.var_dcml',$t("decimals"))}}</label>
                    <div class="var-prop-value">
                        <input type="number" min="0" class="form-control form-control-sm var-prop-number var-dcml" id="var_dcml"
                            v-model="variable.var_dcml" @change="notifyDocumentationChanged" />
                    </div>
                </div>
                <!-- Min / max come from the data (statistics); every recompute replaces them (review P1-11). -->
                <div class="var-prop-row">
                    <span class="var-prop-label">{{$t("var_range")}}</span>
                    <div class="var-prop-value var-prop-text var-valrng" :title="$t('valrng_from_data')">
                        <template v-if="RangeText">{{RangeText}} <span class="var-prop-muted">({{$t("var_from_data")}})</span></template>
                        <span v-else class="var-prop-muted">&mdash;</span>
                    </div>
                </div>
                <!-- Stata/SPSS display format: date variables use the date Format instead -->
                <div class="var-prop-row" v-if="!IsDate">
                    <label class="var-prop-label" for="var_format_name" :title="$t('display_format_program')">{{GetFieldTitle('variable.var_format.name',$t("var_display_format"))}}</label>
                    <div class="var-prop-value">
                        <input type="text" class="form-control form-control-sm var-prop-select" id="var_format_name" maxlength="50"
                            :value="variable.var_format.name || ''" :placeholder="variable.var_format.source_name || ''"
                            :title="variable.var_format.source_name ? $t('format_in_data_file') + ': ' + variable.var_format.source_name : ''"
                            @input="OnFormatNameInput($event.target.value)" />
                    </div>
                </div>
                <div class="var-prop-row" v-if="IsRenamed">
                    <span class="var-prop-label" :title="$t('name_in_data_file')">{{$t("var_name_in_file")}}</span>
                    <div class="var-prop-value var-prop-text"><code>{{variable.name_in_file}}</code></div>
                </div>
            </var-panel-section>

            <!-- Date: the switch, then the date options when it is on -->
            <var-panel-section id="date" :title="$t('var_flag_date')" :summary="IsDate ? DatePattern : $t('var_date_off')" class="var-date-group">
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_is_date">{{$t('date_variable')}}</label>
                    <div class="var-prop-value">
                        <v-switch id="var_is_date" class="ma-0 pa-0 var-prop-switch" hide-details dense
                            :input-value="IsDate" @change="OnDateSwitch"></v-switch>
                    </div>
                </div>
                <template v-if="IsDate">
                <div class="var-prop-row">
                    <label class="var-prop-label" for="var_format_pattern">{{GetFieldTitle('variable.var_format.pattern',$t("date_format"))}}</label>
                    <div class="var-prop-value">
                        <select :value="DatePattern" class="form-control form-control-sm var-prop-select" id="var_format_pattern"
                            @change="OnPatternChange($event.target.value)">
                            <optgroup v-for="g in PatternGroups" :label="g.label">
                                <option v-for="o in g.items" :value="o.value">{{o.text}}</option>
                            </optgroup>
                        </select>
                    </div>
                </div>

                <div class="var-date-status">
                    <div class="var-date-example" v-if="DateExample">
                        <template v-if="DateExample.from"><code>{{DateExample.from}}</code> &rarr; </template><code>{{DateExample.to}}</code>
                        <span class="var-prop-muted">{{DateExample.from ? $t("date_example_from_data") : $t("date_example")}}</span>
                    </div>
                    <div class="text-warning var-date-loss" v-if="DetailLoss">
                        <v-icon x-small color="warning" aria-hidden="true">mdi-alert-outline</v-icon>
                        {{DetailLoss.message}}
                    </div>
                    <div class="var-prop-muted var-date-values" v-if="StataCountUnit() && StataCountUnit() !== 'bday'">
                        {{$t("date_values_counts", {detail: $t('date_detail_' + StataCountUnit())})}}
                    </div>
                    <template v-else-if="date_check && !date_check.loading && date_check.column_found">
                        <div class="text-success var-date-check" v-if="date_check.checked > 0 && date_check.unreadable === 0">
                            <v-icon x-small color="success" aria-hidden="true">mdi-check</v-icon>
                            {{$t("date_values_ok", {count: date_check.checked})}}
                        </div>
                        <div class="text-warning var-date-check" v-else-if="date_check.unreadable > 0">
                            <v-icon x-small color="warning" aria-hidden="true">mdi-alert-outline</v-icon>
                            {{$t("date_text_not_iso", {count: date_check.unreadable, checked: date_check.checked})}}
                            <code v-for="ex in date_check.examples" class="mr-1">{{ex}}</code>
                        </div>
                    </template>
                </div>

                <div class="var-date-details" v-if="ExportFormats">
                    <a href="#" class="var-info-toggle" @click.prevent="date_details_open = !date_details_open">
                        <v-icon x-small aria-hidden="true">{{date_details_open ? 'mdi-chevron-down' : 'mdi-chevron-right'}}</v-icon>{{$t("date_in_exported_files")}}
                    </a>
                    <div class="var-info-export-list" v-if="date_details_open">
                        <div v-for="f in ExportFormats">
                            <span class="var-info-export-app">{{f.app}}</span> <code>{{f.code}}</code>
                            <span class="var-prop-muted" v-if="f.shows">&mdash; {{$t("date_shows", {example: f.shows})}}</span>
                        </div>
                        <div v-if="variable.var_format.source_name">
                            <span class="var-info-export-app">{{$t("format_in_data_file")}}</span> <code>{{variable.var_format.source_name}}</code>
                        </div>
                    </div>
                </div>
                </template>
            </var-panel-section>
        </div>
        `
});
