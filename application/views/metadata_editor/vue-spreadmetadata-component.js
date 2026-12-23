//spread metadata for variables
Vue.component('spread-metadata', {
    props:['variables','value'],
    data: function () {    
        return {
            //field_data: this.value,
            //dialog:this.value,
            dialogm1: '',
            variable_matches:[],
            matches_loading:false,
            matches_error:'',
            spreading:false,
            filterFid: '',
            chk_select_all:false,
            options:['info','documentation','question','categories'],
            options_fields:{
                'info':[
                    'labl'
                ],
                'documentation':[
                    'var_txt',
                    'var_notes',
                    'var_universe',
                    'var_respunit',
                    'var_concept',
                    'var_imputation',
                    'var_derivation',
                    'var_security',
                    'var_codinstr',
                    'var_forward',
                    'var_backward'
                ],
                'question':[
                    "var_qstn_preqtxt",
                    "var_qstn_qstnlit",
                    "var_qstn_postqtxt",
                    "var_qstn_ivulnstr"
                ],
                'categories':[
                    'var_catgry'
                ]
            }
        }
    },
    created: function(){
        this.requestToken = 0;
        this.loadSpreadMatches();
    },
    beforeDestroy: function(){
        this.requestToken++;
    },
    methods:{
        sourceUids: function() {
            var uids = [];
            (this.variables || []).forEach(function(variable) {
                if (variable && variable.uid) {
                    uids.push(variable.uid);
                }
            });
            return uids;
        },
        loadSpreadMatches: function() {
            var vm = this;
            var uids = vm.sourceUids();
            vm.variable_matches = [];
            vm.matches_error = '';
            if (!uids.length || !vm.ProjectID) {
                return;
            }
            var token = ++vm.requestToken;
            vm.matches_loading = true;
            axios.post(CI.base_url + '/api/variables/' + vm.ProjectID + '/spread/matches', {
                source_uids: uids
            }).then(function(response) {
                if (token !== vm.requestToken) {
                    return;
                }
                var rows = (response.data && response.data.matches) ? response.data.matches : [];
                vm.variable_matches = rows.map(function(row) {
                    row.selected = false;
                    row.filename = row.file_name || '';
                    return row;
                });
            }).catch(function(error) {
                if (token !== vm.requestToken) {
                    return;
                }
                var msg = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (vm.$t('failed_to_spread_metadata') || 'Failed to load matches');
                vm.matches_error = msg;
                EventBus.$emit('onFail', msg);
            }).then(function() {
                if (token !== vm.requestToken) {
                    return;
                }
                vm.matches_loading = false;
            });
        },
        spreadMetadata: function()
        {
            var vm = this;
            var selected = vm.variable_matches.filter(function(m){ return m.selected === true; });
            if (!selected.length || vm.spreading) {
                return;
            }
            if (!vm.options.length) {
                return;
            }
            var items = selected.map(function(match) {
                return { source_uid: match.source_uid, target_uid: match.uid };
            });
            var token = ++vm.requestToken;
            vm.spreading = true;
            axios.post(CI.base_url + '/api/variables/' + vm.ProjectID + '/spread', {
                items: items,
                groups: vm.options
            }).then(function(response) {
                if (token !== vm.requestToken) {
                    return;
                }
                var skipped = response.data && response.data.skipped ? response.data.skipped : [];
                var count = (response.data && response.data.count) || 0;
                if (skipped.length && !count) {
                    EventBus.$emit('onFail', vm.$t('failed_to_spread_metadata') || 'Failed to spread metadata');
                    return;
                }
                // Some targets skipped: say so instead of plain success (review P1-5).
                if (skipped.length) {
                    EventBus.$emit('onFail', vm.$t('spread_partial', { count: count, skipped: skipped.length }));
                    vm.$emit('input', false);
                    return;
                }
                EventBus.$emit('onSuccess', vm.$t('spreading_metadata') || 'Metadata spread');
                vm.$emit('input', false);
            }).catch(function(error) {
                if (token !== vm.requestToken) {
                    return;
                }
                var msg = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (vm.$t('failed_to_spread_metadata') || 'Failed to spread metadata');
                EventBus.$emit('onFail', msg);
            }).then(function() {
                if (token !== vm.requestToken) {
                    return;
                }
                vm.spreading = false;
            });
        },
        toggleSelection: function(){
            var list = this.filteredVariableMatches;
            var allSelected = list.length > 0 && list.every(function(m){ return m.selected; });
            list.forEach(function(m){ m.selected = !allSelected; });
        }
    },
    
    computed: {
        IDNO(){
            return this.$store.getters["getIDNO"];
        },
        ProjectID(){
            return this.$store.getters["getProjectID"];            
        },
        dataFiles(){
            return this.$store.getters.getDataFiles;
        },
        dataFilesDictionary()
        {
            var dict={};
            for(var i=0;i<this.dataFiles.length;i++){
                dict[this.dataFiles[i].file_id]=this.dataFiles[i].file_name;
            }
            return dict;
        },
        sortedVariableMatches: function(){
            return this.variable_matches.slice().sort(function(a,b){
                return (a.fid || '').localeCompare(b.fid || '');
            });
        },
        filteredVariableMatches: function(){
            var list = this.sortedVariableMatches;
            if (!this.filterFid) return list;
            return list.filter(function(m){ return m.fid === this.filterFid; }.bind(this));
        },
        filterFidOptions: function(){
            var fids = [];
            var seen = {};
            this.sortedVariableMatches.forEach(function(m){
                if (!seen[m.fid]) { seen[m.fid] = true; fids.push(m.fid); }
            });
            var dict = this.dataFilesDictionary;
            var options = [{ text: this.$t('all'), value: '' }];
            fids.forEach(function(fid){
                var label = dict[fid] ? fid + ' - ' + dict[fid] : fid;
                options.push({ text: label, value: fid });
            });
            return options;
        },
        allFilteredSelected: function(){
            var list = this.filteredVariableMatches;
            return list.length > 0 && list.every(function(m){ return m.selected; });
        },
        someFilteredSelected: function(){
            var list = this.filteredVariableMatches;
            return list.some(function(m){ return m.selected; }) && !this.allFilteredSelected;
        },
        currentFilterLabel: function(){
            var opt = this.filterFidOptions.find(function(o){ return o.value === this.filterFid; }.bind(this));
            return opt ? opt.text : this.$t('all');
        }
    },  
    template: `
            <div class="spread-metadata-component">
                <v-dialog
                    v-model="value"
                    persistent
                    max-width="1100"
                    width="90vw"
                    content-class="page-dialog spread-metadata-dialog"
                >
                    <v-card class="page-card d-flex flex-column" style="max-height: 85vh;">
                        <div class="page-dialog-head">
                            <div class="page-dialog-title">
                                {{ $t('spread_metadata') }}
                                <span v-if="variable_matches.length > 0" class="page-dialog-count">{{ variable_matches.length }} {{ $t('matches') }}</span>
                            </div>
                            <v-btn icon small @click="$emit('input', false)" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                        </div>
                        <div class="page-dialog-body flex-grow-1 spread-metadata-body">
                            <div class="spread-metadata-options page-dialog-checks">
                                <label class="page-dialog-label">{{ $t('spread_metadata_options') }}</label>
                                <v-checkbox v-model="options" value="info" :label="$t('variable_label')" hide-details dense></v-checkbox>
                                <v-checkbox v-model="options" value="documentation" hide-details dense>
                                    <template v-slot:label>
                                        {{ $t('variable_documentation') }}
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }"><v-icon small class="spread-metadata-hint" v-on="on">mdi-information-outline</v-icon></template>
                                            <span>{{ $t('variable_documentation_tooltip') }}</span>
                                        </v-tooltip>
                                    </template>
                                </v-checkbox>
                                <v-checkbox v-model="options" value="categories" hide-details dense>
                                    <template v-slot:label>
                                        {{ $t('categories') }}
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }"><v-icon small class="spread-metadata-hint" v-on="on">mdi-information-outline</v-icon></template>
                                            <span>{{ $t('categories_tooltip') }}</span>
                                        </v-tooltip>
                                    </template>
                                </v-checkbox>
                                <v-checkbox v-model="options" value="question" hide-details dense>
                                    <template v-slot:label>
                                        {{ $t('question_and_instructions') }}
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }"><v-icon small class="spread-metadata-hint" v-on="on">mdi-information-outline</v-icon></template>
                                            <span>{{ $t('question_and_instructions_tooltip') }}</span>
                                        </v-tooltip>
                                    </template>
                                </v-checkbox>
                            </div>
                            <div class="spread-metadata-matches">
                                <div class="spread-metadata-filter" v-if="variable_matches.length > 0">
                                    <label class="page-dialog-label mb-0">{{ $t('filter_by_fid') }}</label>
                                    <v-menu offset-y left>
                                        <template v-slot:activator="{ on, attrs }">
                                            <v-btn class="page-btn" outlined small v-bind="attrs" v-on="on">
                                                {{ currentFilterLabel }}
                                                <v-icon small class="ml-1 mr-0">mdi-chevron-down</v-icon>
                                            </v-btn>
                                        </template>
                                        <v-list dense>
                                            <v-list-item v-for="opt in filterFidOptions" :key="opt.value" @click="filterFid = opt.value">
                                                <v-list-item-title>{{ opt.text }}</v-list-item-title>
                                            </v-list-item>
                                        </v-list>
                                    </v-menu>
                                    <span class="page-dialog-count" v-if="filterFid">{{ filteredVariableMatches.length }} {{ $t('matches') }}</span>
                                </div>
                                <div v-if="matches_loading" class="page-dialog-note">{{ $t('loading') }}...</div>
                                <div v-else-if="matches_error" class="page-dialog-note is-error">{{ matches_error }}</div>
                                <div v-else-if="filteredVariableMatches.length === 0" class="page-dialog-note">
                                    {{ variable_matches.length === 0 ? $t('no_matches_found') : $t('no_matches_for_filter') }}
                                </div>
                                <div v-else class="spread-metadata-table-wrap">
                                <table class="page-dialog-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 40px;">
                                                <v-checkbox
                                                    :input-value="allFilteredSelected"
                                                    :indeterminate="someFilteredSelected"
                                                    @change="toggleSelection"
                                                    hide-details
                                                    dense
                                                ></v-checkbox>
                                            </th>
                                            <th>{{ $t('fid') }}</th>
                                            <th>{{ $t('dataset') }}</th>
                                            <th>{{ $t('variable') }}</th>
                                            <th>{{ $t('type') }}</th>
                                            <th>{{ $t('type_match') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="match in filteredVariableMatches" :key="match.vid + '-' + match.fid">
                                            <td><v-checkbox v-model="match.selected" hide-details dense></v-checkbox></td>
                                            <td>{{ match.fid }}</td>
                                            <td>{{ match.filename || match.file_name }}</td>
                                            <td class="spread-metadata-name">{{ match.name }}</td>
                                            <td>{{ match.field_dtype }}</td>
                                            <td>
                                                <v-icon v-if="match.type_match" small color="success">mdi-check-circle</v-icon>
                                                <v-icon v-else small color="grey">mdi-close-circle</v-icon>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                </div>
                            </div>
                        </div>
                        <div class="page-dialog-actions">
                            <v-btn class="page-btn" outlined small @click="$emit('input', false)">{{ $t('cancel') }}</v-btn>
                            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="spreading || matches_loading" :loading="spreading" @click="spreadMetadata">{{ $t('spread_metadata') }}</v-btn>
                        </div>
                    </v-card>
                </v-dialog>
            </div>
            `    
});

