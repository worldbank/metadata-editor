/// Project templates + admin metadata templates
Vue.component('summary-templates-component', {
    data () {
        return {
          validation_errors: "",
          dialog_template:false,
          selected_template_uid:'',
          template_filter:'',
          template_error:'',
          template_updating:false,
          dialog_admin_metadata:false
        }
      },
    mounted: function(){
       // this.loadAdminMetadataTemplates();
    },
    computed: {
        isProjectEditable(){
            return this.$store.getters.getUserHasEditAccess;
        },
        ProjectID(){
            return this.$store.state.project_id;
        },
        ProjectIDNo(){
            return this.$store.state.idno;
        },
        ProjectTemplates()
        {
            return this.$store.state.templates;
        },
        ProjectTemplate()
        {
            return this.$store.state.formTemplate;
        },
        projectTemplateUID(){
            return this.$store.state.formTemplate.uid;
        },
        showTemplateFilter(){
            return (this.ProjectTemplates || []).length > 8;
        },
        filteredTemplates(){
            const templates = this.ProjectTemplates || [];
            const q = (this.template_filter || '').trim().toLowerCase();
            if (!q) return templates;
            return templates.filter(t => [t.name, t.lang, t.version, t.uid].join(' ').toLowerCase().indexOf(q) !== -1);
        },
        canApplyTemplate(){
            return !!this.selected_template_uid
                && this.selected_template_uid !== this.projectTemplateUID
                && !this.template_updating;
        },
        ProjectType(state){
            return this.$store.state.project_type;
        },
        ProjectMetadata(){
            return this.$store.state.formData;
        },
        AdminMetadataTemplates(){
            return this.$store.getters.getAdminMetadataTemplates;   
        },
        ActiveAdminMetadataTemplates(){
            return (this.AdminMetadataTemplates || []).filter(t => t.is_active);
        },
        templateStructureInvalid(){
            return !this.$store.state.template_structure_valid;
        },
        pendingEmptyTemplateDefaultsCount(){
            if (typeof TemplateDefaultsUtil === 'undefined') {
                return 0;
            }
            return TemplateDefaultsUtil.countPendingEmptyDefaults(
                this.ProjectTemplate,
                this.ProjectMetadata
            );
        },
        showTemplateDefaultsReminder(){
            return this.isProjectEditable
                && !this.templateStructureInvalid
                && this.pendingEmptyTemplateDefaultsCount > 0;
        },
        showTemplateDefaultsApplyButton(){
            return this.isProjectEditable && !this.templateStructureInvalid;
        }
    },
    methods:{
        openApplyTemplateDefaults: function(){
            if (typeof vue_app !== 'undefined' && vue_app.templateApplyDefaults) {
                vue_app.templateApplyDefaults();
            }
        },
        momentDate(date) {
            return moment.utc(date).local().format("YYYY-MM-DD HH:mm:ss");
          },
        templateChangedDate(template) {
            // unix seconds; built-in templates have no date
            const changed = Number(template.changed);
            return changed ? moment.unix(changed).format("YYYY-MM-DD") : '';
        },
        selectProjectTemplate: function(){
            
            if (!this.isProjectEditable){
                alert(this.$t("project_locked_message"));
                return false;
            }

            // always start from the template the project uses now
            this.selected_template_uid=this.projectTemplateUID || '';
            this.template_filter='';
            this.template_error='';
            this.dialog_template=true;
            // the list scrolls: bring the current template into view once the dialog is drawn
            setTimeout(() => {
                const el=this.$refs.templateList && this.$refs.templateList.querySelector('.is-selected');
                if (el) el.scrollIntoView({block:'nearest'});
            }, 100);
        },

        UpdateTemplate: async function(){
            if (!this.canApplyTemplate) return;

            const template_uid=this.selected_template_uid;
            this.template_updating=true;
            this.template_error='';

            // save first: if the server refuses, the page keeps the current template
            try {
                await axios.post(CI.base_url + '/api/editor/options/'+ this.ProjectID, {"template_uid":template_uid});
            } catch (error) {
                console.error("Error updating template",error);
                const data=error.response && error.response.data;
                this.template_error=(data && data.message) || error.message || this.$t("failed");
                this.template_updating=false;
                return;
            }

            // loading the template re-creates this component (it is keyed by template), so close the dialog first
            this.dialog_template=false;
            try {
                await store.dispatch('loadTemplateByUID',{template_uid:template_uid});
                await store.dispatch('initTreeItems');
                if (typeof vue_app !== 'undefined' && vue_app.init_tree_data) {
                    vue_app.init_tree_data();
                }
            } catch (error) {
                console.error("Error loading template",error);
                alert("The template was changed but could not be loaded. Reload the page.");
            }
            this.template_updating=false;
        },
        loadTemplates: async function(){
            await store.dispatch('loadTemplatesList',{});
        },
        loadAdminMetadataTemplates: async function(){
            await store.dispatch('loadAdminMetadataTemplates',{});
        },
    },     
    template: `
            <div class="summary-templates-component">

                <v-card class="page-card project-template-selection">
                    <div class="page-card-head">
                        <h6 class="page-card-title">{{$t("Template")}}</h6>
                        <div class="page-card-actions">
                            <v-btn
                                v-if="showTemplateDefaultsApplyButton"
                                class="page-btn"
                                outlined
                                small
                                @click="openApplyTemplateDefaults"
                            >
                                {{ $t('apply_template_defaults_short') }}
                            </v-btn>
                        </div>
                    </div>

                    <div class="ov-card-body">
                        <v-alert v-if="templateStructureInvalid" type="error" dense outlined class="mb-3">
                            {{ $t('template_structure_invalid') }}
                        </v-alert>

                        <v-alert
                            v-if="showTemplateDefaultsReminder"
                            color="amber lighten-4"
                            dense
                            icon="mdi-checkbox-multiple-marked-circle"
                            class="mb-3 template-defaults-alert"
                        >
                            <span>{{ $t('template_defaults_pending_hint') }}</span>
                            <v-btn
                                text
                                small
                                color="grey darken-4"
                                class="ml-1 template-defaults-alert-link px-1"
                                @click="openApplyTemplateDefaults"
                            >
                                {{ $t('apply_template_defaults_short') }}
                            </v-btn>
                        </v-alert>

                        <div class="ov-row">
                            <div class="ov-row-main">
                                <div class="ov-label">{{$t('project_template')}}</div>
                                <div class="ov-value">
                                    <template v-if="ProjectTemplate && ProjectTemplate.name">
                                        {{ProjectTemplate.name}}<span v-if="ProjectTemplate.version" class="ov-muted"> · {{ProjectTemplate.version}}</span>
                                    </template>
                                    <span v-else class="ov-muted">—</span>
                                </div>
                                <div v-if="projectTemplateUID" class="tpl-sub"><span class="tpl-uid">{{projectTemplateUID}}</span></div>
                            </div>
                            <v-btn v-if="isProjectEditable" class="page-btn" outlined small @click="selectProjectTemplate">{{$t('change')}}</v-btn>
                        </div>

                        <!--admin metadata-->
                        <div class="ov-row">
                            <div class="ov-row-main">
                                <div class="ov-label">{{$t('administrative_metadata_templates')}}</div>
                                <div v-if="ActiveAdminMetadataTemplates.length" class="ov-chips">
                                    <span v-for="template in ActiveAdminMetadataTemplates" :key="template.uid || template.id || template.name" class="ov-chip">{{template.name}}</span>
                                </div>
                                <div v-else class="ov-value ov-muted">{{$t('None')}}</div>
                            </div>
                            <v-btn v-if="isProjectEditable" class="page-btn" outlined small @click="dialog_admin_metadata=true">{{$t('edit')}}</v-btn>
                        </div>

                        <vue-dialog-admin-metadata-component v-model="dialog_admin_metadata" v-on:dialog-close="loadAdminMetadataTemplates" ></vue-dialog-admin-metadata-component>
                        <!--end admin metadata-->
                    </div>
                </v-card>


                <!-- template dialog -->
                <v-dialog v-model="dialog_template" max-width="600" scrollable :persistent="template_updating">
                    <v-card class="page-card tpl-dialog">
                        <div class="page-card-head">
                            <div>
                                <h5 class="page-card-title">Change template</h5>
                                <div class="page-card-sub">Choose the template used to edit this project</div>
                            </div>
                        </div>

                        <div v-if="showTemplateFilter" class="tpl-filter">
                            <input type="text" v-model="template_filter" placeholder="Filter templates" aria-label="Filter templates" />
                        </div>

                        <div ref="templateList" class="v-card__text tpl-list" role="radiogroup" aria-label="Templates">
                            <label
                                v-for="item in filteredTemplates"
                                :key="item.uid"
                                class="tpl-item"
                                :class="{ 'is-selected': selected_template_uid === item.uid }"
                            >
                                <input type="radio" name="project-template" :value="item.uid" v-model="selected_template_uid" :disabled="template_updating" />
                                <span class="tpl-main">
                                    <span class="tpl-name">{{item.name}}</span>
                                    <span class="tpl-sub"><span class="tpl-uid">{{item.uid}}</span><template v-if="templateChangedDate(item)"> · Changed {{templateChangedDate(item)}}</template></span>
                                </span>
                                <span v-if="item.uid === projectTemplateUID" class="tpl-tag tpl-tag-current">Current</span>
                                <span v-if="item.version" class="tpl-tag">v{{item.version}}</span>
                                <span v-if="item.lang" class="tpl-tag">{{String(item.lang).toUpperCase()}}</span>
                            </label>
                            <div v-if="filteredTemplates.length === 0" class="tpl-empty">No templates found</div>
                        </div>

                        <div class="tpl-foot">
                            <div v-if="template_error" class="tpl-error" role="alert">{{template_error}}</div>
                            <div class="tpl-note">Your metadata is kept. Fields not in the new template are hidden, not deleted.</div>
                            <div class="tpl-actions">
                                <v-btn class="page-btn" outlined small :disabled="template_updating" @click="dialog_template = false">{{$t('cancel')}}</v-btn>
                                <v-btn class="page-btn page-btn-primary" color="primary" depressed small :disabled="!canApplyTemplate" :loading="template_updating" @click="UpdateTemplate">{{$t('apply')}}</v-btn>
                            </div>
                        </div>
                    </v-card>
                </v-dialog>
                <!-- end template dialog -->


            </div>          
            `    
});

