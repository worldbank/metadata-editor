/// Template apply defaults component
Vue.component('template-apply-defaults-component', {
    props:['value'],
    data () {
        return {
            options: 'empty',
            validation_report: [],
            is_processed: false
        }
    },
    mounted: function(){
        this.resetDialogState();
    },
    watch:{
        dialog: function (isOpen) {
            if (isOpen) {
                this.resetDialogState();
            }
        },
        options: function () {
            if (this.is_processed) {
                this.is_processed = false;
                this.validation_report = [];
            }
        }
    },
    computed: {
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
        ProjectType(state){
            return this.$store.state.project_type;
        },
        ProjectMetadata(){
            return this.$store.state.formData;
        },
        dialog: {
            get () {
                return this.value
            },
            set (val) {
                this.$emit('input', val)
            }
        },
        previewFields: function () {
            if (!this.dialog || this.is_processed) {
                return [];
            }
            if (typeof TemplateDefaultsUtil === 'undefined') {
                return [];
            }
            return TemplateDefaultsUtil.listTemplateDefaultsToApply(
                this.ProjectTemplate,
                this.ProjectMetadata,
                this.options
            );
        },
        canApply: function () {
            return !this.is_processed && this.previewFields.length > 0;
        }
    },
    methods:{
        resetDialogState: function () {
            this.validation_report = [];
            this.is_processed = false;
            this.options = 'empty';
        },
        fieldDisplayTitle: function (entry) {
            if (entry.item && entry.item.title) {
                return entry.item.title;
            }
            return entry.key;
        },
        templateApplyDefaults: async function()
        {
            if (!this.canApply && !this.is_processed) {
                return;
            }

            if (typeof TemplateDefaultsUtil === 'undefined') {
                return;
            }

            this.validation_report = TemplateDefaultsUtil.applyTemplateDefaults(
                this.ProjectTemplate,
                this.ProjectMetadata,
                this.options
            );
            this.is_processed = true;
            this.markProjectDirtyAfterDefaults();
        },
        markProjectDirtyAfterDefaults: function () {
            if (!this.validation_report || this.validation_report.length === 0) {
                return;
            }
            // Re-observe newly added trees (Vue 2) and force the Save button on.
            // Do not rely on the ProjectMetadata watcher: it treats oldVal === '{}'
            // as "initial load" and would clear is_dirty on a new project.
            this.$store.state.formData = Object.assign({}, this.ProjectMetadata);
            var root = this.$root;
            this.$nextTick(function () {
                if (root && typeof root.is_dirty !== 'undefined') {
                    root.is_dirty = true;
                } else if (typeof vue_app !== 'undefined') {
                    vue_app.is_dirty = true;
                }
            });
        },
        closeDialog: function () {
            this.dialog = false;
            this.resetDialogState();
        }
    },
    template: `
        <div class="template-apply-defaults-component">
            <v-dialog v-model="dialog" max-width="620" scrollable persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <div>
                            <h2 class="page-dialog-title">{{$t('apply_template_defaults')}}</h2>
                            <div class="page-card-sub">{{$t('apply_template_defaults_description')}}</div>
                        </div>
                        <v-btn icon small class="page-dialog-close" @click="closeDialog">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body">
                        <v-radio-group
                            v-model="options"
                            mandatory
                            dense
                            hide-details
                            class="mt-0 pt-0 mb-4 er-gen-check"
                        >
                            <v-radio
                                :label="$t('update_empty_fields')"
                                value="empty"
                                color="primary"
                                class="mb-2"
                            ></v-radio>
                            <v-radio
                                :label="$t('update_all_fields')"
                                value="all"
                                color="primary"
                            ></v-radio>
                        </v-radio-group>

                        <div v-if="!is_processed" class="pt-3" style="border-top: 1px solid #eef0f5;">
                            <div class="pissues-field-label">
                                {{ $t('template_defaults_preview_heading') }}
                                <span v-if="previewFields.length" class="data-explorer-range ml-1">({{ previewFields.length }})</span>
                            </div>
                            <div v-if="previewFields.length === 0" class="page-empty-state">
                                {{ $t('template_defaults_preview_empty') }}
                            </div>
                            <ul v-else class="ir-list" style="max-height: 240px; overflow: auto;">
                                <li v-for="(entry, idx) in previewFields" :key="entry.key + '-' + idx" class="mb-2">
                                    <strong>{{ fieldDisplayTitle(entry) }}</strong>
                                    <span v-if="entry.willOverwrite" class="templates-badge is-draft ml-1">{{ $t('template_defaults_will_overwrite') }}</span>
                                    <div class="mt-1"><code class="schemas-code">{{ entry.key }}</code></div>
                                </li>
                            </ul>
                        </div>

                        <div v-if="is_processed && validation_report.length > 0" class="pt-3" style="border-top: 1px solid #eef0f5;">
                            <v-alert type="success" dense text class="mb-3">
                                {{$t('template_defaults_save_after_apply')}}
                            </v-alert>
                            <div class="pissues-field-label">{{$t('items_updated')}} ({{ validation_report.length }})</div>
                            <ul class="ir-list" style="max-height: 220px; overflow: auto;">
                                <li v-for="(item, idx) in validation_report" :key="item.key + '-' + idx" class="mb-1">
                                    <strong>{{ fieldDisplayTitle(item) }}</strong>
                                    <code class="schemas-code ml-1">{{item.key}}</code>
                                </li>
                            </ul>
                        </div>

                        <div v-if="is_processed && validation_report.length == 0" class="pt-3" style="border-top: 1px solid #eef0f5;">
                            <div class="page-empty-state">{{$t('no_items_updated')}}</div>
                        </div>
                    </div>

                    <div class="page-dialog-actions">
                        <v-btn outlined small class="page-btn" @click="closeDialog">
                            {{$t('close')}}
                        </v-btn>
                        <v-btn color="primary" small depressed class="page-btn page-btn-primary" @click="templateApplyDefaults" :disabled="!canApply">
                            {{$t('apply')}}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
