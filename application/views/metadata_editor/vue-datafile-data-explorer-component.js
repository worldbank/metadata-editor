/// datafile data explorer
Vue.component('datafile-data-explorer', {
    props:['file_id','value'],
    data: function () {    
        return {
            field_data: this.value,
            form_local:{},
            fid:this.file_id,
            variable_data:[],            
            errors:[],            
            file:null,
            rows_limit:50,
            data_loading_dialog:false,
            delete_in_progress: false,
            export_dialog:{
                show:false,
                file_id:null,
                file_name:'',
                file_physical_name:''
            }
        }
    },
    mounted: function(){
        this.fid=this.$route.params.file_id;
        this.loadData();
    },
    
    computed: {
        dataFiles(){
            return this.$store.getters.getDataFiles;
        },
        activeDataFile(){
            return this.$store.getters.getDataFileById(this.fid);
        },
        ProjectID(){
            return this.$store.state.project_id;
        },

        /*
        Offset: {{variable_data.offset}} 
                Limit: {{variable_data.limit}} 
                Rows: {{variable_data.total}} 
        */

        PageOffset(){
            return this.variable_data.offset;
        },
        CurrentPage:{
            get: function () {
                currentPage_ = Math.ceil(this.variable_data.offset / this.rows_limit);

                if (currentPage_<=0){
                    return 1;
                }
    
                return currentPage_+1;
            },
            set: function (newValue) {
                
            }
        },
        
        PaginationTotalRecords()
        {
            return this.variable_data.total;
        },
        PaginationPageSize()
        {
            return this.rows_limit;
        },
        PaginationPages()
        {
            return Math.ceil((this.variable_data.total) / this.rows_limit);            
        },
    },
    methods:{        
        loadData: function(offset=0,limit=50) {
            this.data_loading_dialog=true;
            vm=this;
            let url=CI.base_url + '/api/data/read_csv/'+this.ProjectID+'/'+this.fid+'?offset='+offset+'&limit='+limit;            
            axios.get(url)
            .then(function (response) {
                if(response.data){                    
                    vm.variable_data=response.data;
                    vm.data_loading_dialog=false;
                }
            })
            .catch(function (error) {
                console.log(error);
                vm.data_loading_dialog=false;
                vm.errors=error;
            })
            .then(function () {
                console.log("request completed");
                vm.data_loading_dialog=false;
            });
        },
        navigatePage: function(page)
        {
            page_offset=(page - 1) * this.PaginationPageSize;
            this.loadData(page_offset, this.PaginationPageSize);
        },
        exportFile: function(){
            this.export_dialog.file_id = this.activeDataFile.file_id;
            this.export_dialog.file_name = this.activeDataFile.file_name;
            this.export_dialog.file_physical_name = (this.activeDataFile && this.activeDataFile.file_physical_name) ? this.activeDataFile.file_physical_name : '';
            this.export_dialog.show = true;
        },
        exportDictionaryCsv: function() {
            if (!this.ProjectID || !this.fid) {
                return;
            }
            var url = CI.base_url + '/api/variables/export_csv/' + this.ProjectID + '/' + encodeURIComponent(this.fid) + '?download=1';
            window.location.href = url;
        },
        exportVariableDocumentationCsv: function() {
            if (!this.ProjectID || !this.fid) {
                return;
            }
            var url = CI.base_url + '/api/variables/export_documentation_csv/' + this.ProjectID + '/' + encodeURIComponent(this.fid) + '?download=1&profile=full';
            window.location.href = url;
        },
        confirmDeleteData: async function(){
            const confirmed = await PageConfirm.ask({
                title: this.$t('delete_data') || 'Delete data',
                message: this.$t('confirm_delete_data_files'),
                confirmLabel: this.$t('delete') || 'Delete',
                danger: true
            });
            if (confirmed) {
                this.deleteData();
            }
        },
        deleteData: async function(){
            if (!this.ProjectID || !this.fid) return;
            this.delete_in_progress = true;
            const vm = this;            
            // Delete the uploaded original (.dta/.sav/.csv) and the working CSV; keep the
            // file definition and its variables (FINDINGS F-55)
            const url = CI.base_url + '/api/datafiles/delete_file/' + this.ProjectID + '/' + encodeURIComponent(this.fid);
            try {
                const res = await axios.post(url);
                if (res.data && res.data.status === 'success') {
                    if (vm.$store && vm.$store.dispatch) {
                        await vm.$store.dispatch('loadDataFiles', { dataset_id: vm.ProjectID });
                    }
                    vm.variable_data = [];
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onSuccess', vm.$t('data_files_deleted'));
                    }
                } else {
                    if (typeof EventBus !== 'undefined') {
                        EventBus.$emit('onFail', (res.data && res.data.message) || vm.$t('failed'));
                    }
                }
            } catch (err) {
                const msg = (err.response && err.response.data && err.response.data.message) || err.message;
                if (typeof EventBus !== 'undefined') EventBus.$emit('onFail', msg);
            } finally {
                vm.delete_in_progress = false;
            }
        },
        sleep: function(ms) {
            return new Promise(resolve => setTimeout(resolve, ms));
        },
    },  
    template: `
            <div class="datafile-component data-explorer-page container-fluid pt-5 mt-5">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div>
                        <h5 class="page-card-title">
                            <v-icon class="page-card-title-icon">mdi-table-eye</v-icon>
                            {{ activeDataFile ? activeDataFile.file_name : $t('Data') }}
                        </h5>
                        <div v-if="activeDataFile" class="page-card-sub">
                            {{$t('Data')}} · {{activeDataFile.file_id}}<template v-if="variable_data.records"> · {{ $tc('rows_count', Number(PaginationTotalRecords), {count: PaginationTotalRecords}) }}</template>
                        </div>
                    </div>
                    <div v-if="activeDataFile" class="page-card-actions">
                        <v-btn class="page-btn" outlined small @click="exportDictionaryCsv">
                            <v-icon small left>mdi-book-open-variant</v-icon>{{$t("export_data_dictionary")}}
                        </v-btn>
                        <v-btn class="page-btn" outlined small @click="exportVariableDocumentationCsv">
                            <v-icon small left>mdi-file-document-outline</v-icon>{{$t("export_variable_documentation")}}
                        </v-btn>
                        <v-btn v-if="variable_data.records" class="page-btn" outlined small @click="exportFile">
                            <v-icon small left>mdi-export</v-icon>{{$t("export")}}
                        </v-btn>
                        <v-btn class="page-btn page-btn-danger" outlined small @click="confirmDeleteData" :loading="delete_in_progress" :disabled="delete_in_progress">
                            <v-icon small left>mdi-delete-outline</v-icon>{{$t("delete_data") || "Delete data"}}
                        </v-btn>
                    </div>
                </div>
                <v-progress-linear v-if="data_loading_dialog" indeterminate color="primary" height="2"></v-progress-linear>

                <v-card-text class="page-card-body">
                    <div v-if="!activeDataFile" class="page-empty-state">
                        <v-icon size="40">mdi-database-off-outline</v-icon>
                        <div>{{$t('no_data_file') || 'No data file found.'}}</div>
                    </div>

                    <template v-else>
                        <div v-if="!data_loading_dialog && !variable_data.records" class="page-empty-state">
                            <v-icon size="40">mdi-table-off</v-icon>
                            <div>{{$t('no_data_available')}}</div>
                        </div>

                        <template v-if="variable_data.records">
                            <div class="data-explorer-scroll">
                                <table class="table page-table data-explorer-table">
                                    <thead>
                                    <tr v-for="row_first in variable_data.records.slice(0,1)">
                                        <th>#</th>
                                        <th v-for="(column_key,column_value) in row_first">{{column_value}}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <tr v-for="(row,index) in variable_data.records">
                                        <td class="data-explorer-rownum">{{PageOffset + index +1}}</td>
                                        <td v-for="(column_key,column_value) in row">
                                            <span class="d-inline-block text-truncate" style="max-width: 150px;">{{column_key}}</span>
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="data-explorer-footer">
                                <div class="data-explorer-range">{{$t('showing_records_range', {start: PageOffset+1, end: PageOffset+variable_data.records.length, total: PaginationTotalRecords})}}</div>
                                <v-pagination
                                    v-model="CurrentPage"
                                    :length="PaginationPages"
                                    :total-visible="8"
                                    @input="navigatePage"
                                ></v-pagination>
                            </div>
                        </template>
                    </template>
                </v-card-text>
            </v-card>

            <dialog-datafile-export
                v-if="activeDataFile"
                v-model="export_dialog.show"
                :file_id="export_dialog.file_id"
                :file_name="export_dialog.file_name"
                :file_physical_name="export_dialog.file_physical_name || ''">
            </dialog-datafile-export>
            </div>
            `
});
