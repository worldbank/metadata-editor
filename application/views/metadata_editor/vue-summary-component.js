/// Project summary page
Vue.component('summary-component', {
    data () {
        return {
          project_edit_stats:{},
          project_disk_usage:{},
          idno_dialog:false,
          idno_value:'',
          idno_error:'',
          idno_saving:false,
        }
      },
    created: function(){
        this.getProjectEditStats();
        this.getProjectDiskUsage();
    },
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectIDNo(){
            return this.$store.state.idno;
        },
        projectTemplateUID(){
            return this.$store.state.formTemplate.uid;
        },
        ProjectVersionInfo(){
            return this.$store.state.project_version_info;
        },
        ProjectType(state){
            return this.$store.state.project_type;
        },
        templateLabel(){
            const t = this.$store.state.formTemplate;
            if (!t || !t.name) return '—';
            return t.version ? (t.name + ' · ' + t.version) : t.name;
        },
        summaryTemplatesComponentKey(){
            return String(this.ProjectID) + '-' + String(this.projectTemplateUID || '');
        },
        canEditIdno(){
            return this.$store.getters.getUserHasEditAccess && !this.$store.getters.getProjectIsLocked;
        },
        idnoFormatError(){
            var value = this.idno_value.trim();
            if (!value) return this.$t('idno_required');
            if (value.length > 200) return this.$t('idno_too_long', {max: 200});
            if (!/^[A-Za-z0-9._-]+$/.test(value)) return this.$t('idno_invalid_chars');
            if (/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/.test(value)) return this.$t('idno_numeric_only');
            return '';
        },
        idnoUnchanged(){
            return this.idno_value.trim() === String(this.ProjectIDNo || '');
        },
        idnoMessage(){
            return this.idno_error || (this.idnoUnchanged ? '' : this.idnoFormatError);
        }
    },
    watch:{
        idno_value(){
            this.idno_error = '';
        }
    },
    methods:{
        momentDate(date) {
            return moment.utc(date).local().format("YYYY-MM-DD HH:mm:ss");
          },
        getProjectEditStats: function() {
            let vm=this;
            let url=CI.base_url + '/api/editor/edit_stats/'+this.ProjectID;

            axios.get(url)
            .then(function (response) {
                if (response.data && response.data.info){
                    vm.project_edit_stats=response.data.info;
                }
            })
            .catch(function (error) {
                console.log("edit_stats_failed",error);
            });
        },
        getProjectDiskUsage: function() {
            let vm=this;
            let url=CI.base_url + '/api/files/size/'+this.ProjectID;

            axios.get(url)
            .then(function (response) {
                if (response.data && response.data.result){
                    vm.project_disk_usage=response.data.result;
                }
            })
            .catch(function (error) {
                console.log("disk_usage_stats_failed",error);
            });
        },
        openIdnoDialog(){
            this.idno_value = String(this.ProjectIDNo || '');
            this.idno_error = '';
            this.idno_dialog = true;
        },
        async saveIdno(){
            if (this.idnoFormatError || this.idnoUnchanged || this.idno_saving) return;
            var idno = this.idno_value.trim();
            this.idno_saving = true;
            try {
                await axios.post(CI.base_url + '/api/editor/options/' + this.ProjectID, {idno: idno});
                this.$store.state.idno = idno;
                this.idno_dialog = false;
                this.$alert(this.$t('idno_updated'), {color: 'success'});
            } catch (error) {
                var message = error.response && error.response.data && error.response.data.message
                    ? String(error.response.data.message) : '';
                if (message.indexOf('IDNO_EXISTS') === 0) {
                    this.idno_error = this.$t('idno_already_used');
                } else {
                    this.idno_error = this.$extractErrorMessage ? this.$extractErrorMessage(error) : (message || String(error));
                }
            } finally {
                this.idno_saving = false;
            }
        },
    },
    template: `
            <div class="summary-component container-fluid pt-5 mt-5">

                <v-card class="page-card ov-project-card mb-5">
                    <div class="ov-project">
                        <div class="ov-thumb">
                            <project-thumbnail/>
                        </div>
                        <dl class="ov-facts">
                            <div class="ov-fact">
                                <dt>{{$t("Project IDNO")}}</dt>
                                <dd class="ov-idno">
                                    <span class="ov-mono">{{ProjectIDNo || '—'}}</span>
                                    <button v-if="canEditIdno" type="button" class="ov-edit" @click="openIdnoDialog" :title="$t('edit_project_idno')" :aria-label="$t('edit_project_idno')">
                                        <v-icon small>mdi-pencil-outline</v-icon>
                                    </button>
                                </dd>
                            </div>
                            <div class="ov-fact">
                                <dt>{{$t("Template")}}</dt>
                                <dd>{{templateLabel}}</dd>
                            </div>
                            <div class="ov-fact">
                                <dt>{{$t("version")}}</dt>
                                <dd v-if="ProjectVersionInfo && ProjectVersionInfo.version_number">{{ProjectVersionInfo.version_number}}</dd>
                                <dd v-else>{{$t('latest')}}</dd>
                            </div>
                            <div class="ov-fact">
                                <dt>{{$t("Project owner")}}</dt>
                                <dd class="ov-name">{{project_edit_stats.username_cr || '—'}}</dd>
                            </div>
                            <div class="ov-fact">
                                <dt>{{$t("Created on")}}</dt>
                                <dd>{{project_edit_stats.created ? momentDate(project_edit_stats.created) : '—'}}</dd>
                            </div>
                            <div class="ov-fact">
                                <dt>{{$t("Changed on")}}</dt>
                                <dd>
                                    {{project_edit_stats.changed ? momentDate(project_edit_stats.changed) : '—'}}
                                    <span v-if="project_edit_stats.username" class="ov-muted">by <span class="ov-name">{{project_edit_stats.username}}</span></span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </v-card>

                <div class="ov-columns">
                    <div class="ov-col">
                        <summary-templates-component :key="summaryTemplatesComponentKey"></summary-templates-component>

                        <div class="project-validation-container">
                            <template-validation-component></template-validation-component>
                        </div>
                    </div>

                    <div class="ov-col">
                        <!-- project sharing -->
                        <vue-summary-sharing-stats></vue-summary-sharing-stats>

                        <!-- project collections -->
                        <vue-summary-collections></vue-summary-collections>

                        <!-- project tags -->
                        <vue-project-tags></vue-project-tags>

                        <v-card>
                            <v-card-title class="d-flex justify-space-between">
                                <h6>{{$t("Data and Documentation")}}</h6>

                                <div v-if="project_disk_usage.size_formatted">
                                    <v-chip color="light" small style="font-size:small">{{$t("Disk usage")}}: {{project_disk_usage.size_formatted}}</v-chip>
                                </div>

                            </v-card-title>
                            <v-card-text>
                                <div class="files-container" v-if="ProjectType!=='timeseries-db'" style="max-height:400px;overflow:auto;">
                                <summary-files v-on:file-deleted="getProjectDiskUsage" ></summary-files>
                                </div>
                            </v-card-text>
                        </v-card>
                    </div>
                </div>

                <v-dialog v-model="idno_dialog" max-width="520" persistent content-class="page-dialog">
                    <v-card class="page-card">
                        <div class="page-dialog-head">
                            <div class="page-dialog-title">{{$t('edit_project_idno')}}</div>
                            <v-btn icon small @click="idno_dialog = false" :disabled="idno_saving" :aria-label="$t('close')"><v-icon small>mdi-close</v-icon></v-btn>
                        </div>
                        <div class="page-dialog-body">
                            <div class="page-dialog-label">{{$t('Project IDNO')}}</div>
                            <v-text-field
                                v-model="idno_value"
                                class="ov-idno-input"
                                outlined
                                dense
                                autofocus
                                dir="auto"
                                maxlength="200"
                                hide-details
                                :error="!!idnoMessage"
                                @keydown.enter.prevent="saveIdno"
                            ></v-text-field>
                            <div class="ov-idno-message" :class="{'is-error': !!idnoMessage}">{{idnoMessage || $t('idno_format_hint')}}</div>                        </div>
                        <div class="page-dialog-actions">
                            <v-btn class="page-btn" outlined small @click="idno_dialog = false" :disabled="idno_saving">{{$t('cancel')}}</v-btn>
                            <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!!idnoFormatError || idnoUnchanged" :loading="idno_saving" @click="saveIdno">
                                {{$t('save')}}
                            </v-btn>
                        </div>
                    </v-card>
                </v-dialog>

            </div>
            `
});
