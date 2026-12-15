/// Project summary page
Vue.component('summary-component', {
    data () {
        return {
          project_edit_stats:{},
          project_disk_usage:{},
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
                                <dd class="ov-mono">{{ProjectIDNo || '—'}}</dd>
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

            </div>
            `
});
