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
                    'var_resp_unit',
                    'var_imputation',
                    'var_codinstr'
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
                    max-width="1200"
                    width="90vw"
                    content-class="spread-metadata-dialog"
                >
                    <v-card class="d-flex flex-column" style="max-height: 85vh; height: 100%;">
                        <v-toolbar flat dense class="flex-grow-0">
                            <v-toolbar-title>
                                {{ $t('spread_metadata') }}
                                <span v-if="variable_matches.length > 0" class="grey--text text--darken-1 font-weight-regular">[{{ variable_matches.length }} {{ $t('matches') }}]</span>
                            </v-toolbar-title>
                            <v-spacer></v-spacer>
                            <v-btn small icon @click="$emit('input', false)">
                                <v-icon>mdi-close</v-icon>
                            </v-btn>
                        </v-toolbar>
                        <v-divider></v-divider>
                        <v-card-text class="flex-grow-1 overflow-auto pa-0">
                            <v-container fluid class="fill-height pa-4" style="max-width: 100%;!important">
                                <v-row class="fill-height">
                                    <v-col cols="12" md="4" lg="3" class="d-flex flex-column">
                                        <div class="subtitle-2 mb-3 v-font-weight-bold">{{ $t('spread_metadata_options')}}</div>
                                        
                                            <v-checkbox v-model="options" value="info" hide-details class="mt-0 v-font-weight-normal">
                                                <template v-slot:label><span class="body-2">{{ $t('variable_label') }}</span></template>
                                            </v-checkbox>                                            
                                        
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }">
                                                <div v-on="on" class="d-inline-block">
                                                    <v-checkbox v-model="options" value="documentation" hide-details class="mt-0 v-font-weight-normal">
                                                        <template v-slot:label>
                                                            <span class="body-2">{{ $t('variable_documentation') }}</span> <v-icon small color="info">mdi-information-outline</v-icon>
                                                        </template>
                                                    </v-checkbox>
                                                </div>
                                            </template>
                                            <span>{{ $t('variable_documentation_tooltip') }}</span>
                                        </v-tooltip>
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }">
                                                <div v-on="on" class="d-inline-block">
                                                    <v-checkbox v-model="options" value="categories" hide-details class="mt-0 v-font-weight-normal">
                                                        <template v-slot:label>
                                                            <span class="body-2">{{ $t('categories') }}</span> <v-icon small color="info">mdi-information-outline</v-icon>
                                                        </template>
                                                    </v-checkbox>
                                                </div>
                                            </template>
                                            <span>{{ $t('categories_tooltip') }}</span>
                                        </v-tooltip>
                                        <v-tooltip bottom max-width="280">
                                            <template v-slot:activator="{ on }">
                                                <div v-on="on" class="d-inline-block">
                                                    <v-checkbox v-model="options" value="question" hide-details class="mt-0 v-font-weight-normal">
                                                        <template v-slot:label>
                                                            <span class="body-2">{{ $t('question_and_instructions') }}</span> <v-icon small color="info">mdi-information-outline</v-icon>
                                                        </template>
                                                    </v-checkbox>
                                                </div>
                                            </template>
                                            <span>{{ $t('question_and_instructions_tooltip') }}</span>
                                        </v-tooltip>                                        
                                    </v-col>
                                    <v-col cols="12" md="8" lg="9" class="d-flex flex-column overflow-hidden">
                                        <div class="d-flex align-center mb-2" v-if="variable_matches.length > 0">
                                            <span class="body-2 mr-2">{{ $t('filter_by_fid')}}:</span>
                                            <v-menu offset-y left>
                                                <template v-slot:activator="{ on, attrs }">
                                                    <v-btn x-small depressed v-bind="attrs" v-on="on" class="text-capitalize">
                                                        {{ currentFilterLabel }}
                                                        <v-icon right small>mdi-chevron-down</v-icon>
                                                    </v-btn>
                                                </template>
                                                <v-list dense>
                                                    <v-list-item v-for="opt in filterFidOptions" :key="opt.value" @click="filterFid = opt.value">
                                                        <v-list-item-title class="body-2">{{ opt.text }}</v-list-item-title>
                                                    </v-list-item>
                                                </v-list>
                                            </v-menu>
                                            <span class="body-2 grey--text ml-2" v-if="filterFid">({{ filteredVariableMatches.length }} {{ $t('matches') }})</span>
                                        </div>
                                        <div v-if="matches_loading" class="body-2 grey--text">
                                            {{ $t('loading') }}...
                                        </div>
                                        <div v-else-if="matches_error" class="body-2 red--text">
                                            {{ matches_error }}
                                        </div>
                                        <div v-else-if="filteredVariableMatches.length === 0" class="body-2 grey--text">
                                            {{ variable_matches.length === 0 ? $t('no_matches_found') : $t('no_matches_for_filter') }}
                                        </div>
                                        <v-simple-table v-else-if="filteredVariableMatches.length > 0" dense class="elevation-1" style="font-size: 0.875rem; min-height: 0;">
                                            <thead>
                                                <tr>
                                                    <th class="text-left" style="width: 48px;">
                                                        <v-checkbox
                                                            :input-value="allFilteredSelected"
                                                            :indeterminate="someFilteredSelected"
                                                            @change="toggleSelection"
                                                            hide-details
                                                            class="mt-0 pt-0"
                                                        ></v-checkbox>
                                                    </th>
                                                    <th class="text-left">{{ $t('fid') }}</th>
                                                    <th class="text-left">{{ $t('dataset') }}</th>
                                                    <th class="text-left">{{ $t('variable') }}</th>
                                                    <th class="text-left">{{ $t('type') }}</th>
                                                    <th class="text-left">{{ $t('type_match') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="match in filteredVariableMatches" :key="match.vid + '-' + match.fid">
                                                    <td>
                                                        <v-checkbox
                                                            v-model="match.selected"
                                                            hide-details
                                                            class="mt-0 pt-0"
                                                        ></v-checkbox>
                                                    </td>
                                                    <td>{{ match.fid }}</td>
                                                    <td>{{ match.filename || match.file_name }}</td>
                                                    <td>{{ match.name }}</td>
                                                    <td>{{ match.field_dtype }}</td>
                                                    <td>
                                                        <v-icon v-if="match.type_match" small color="success">mdi-check-circle</v-icon>
                                                        <v-icon v-else small color="grey">mdi-close-circle</v-icon>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </v-simple-table>
                                    </v-col>
                                </v-row>
                            </v-container>
                        </v-card-text>
                        <v-divider></v-divider>
                        <v-card-actions class="pa-4 flex-grow-0">
                            <v-btn small color="primary" :disabled="spreading || matches_loading" :loading="spreading" @click="spreadMetadata">
                                {{ $t('spread_metadata') }}
                            </v-btn>
                            <v-btn small text @click="$emit('input', false)">
                                {{ $t('cancel') }}
                            </v-btn>
                        </v-card-actions>
                    </v-card>
                </v-dialog>
            </div>
            `    
});

