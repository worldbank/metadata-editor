/// Project validation card (overview page)
//
// Validation runs in layers, each with its own status:
//  - schema:    metadata structure against the schema, saved version (server)
//  - variables: variables without a label, saved version (server, microdata only)
//  - template:  template rules against the metadata being edited (browser)
Vue.component('template-validation-component', {
    mixins: [ValidationLayersUtil.mixin],
    data () {
        return {
            layers: {
                schema: ValidationLayersUtil.newLayer(),
                variables: ValidationLayersUtil.newLayer(),
                template: ValidationLayersUtil.newLayer()
            },
            variables_limit: 5,
            validation_delay_ms: 2000,
            validation_debounce_ms: 600
        }
    },
    watch:{
        ProjectMetadata: {
            immediate: true,
            handler: function () {
                this.scheduleValidation();
            }
        },
        // template loaded or changed
        templateLoadState: function () {
            this.scheduleValidation();
        }
    },
    created: function() {
        const vm = this;
        this.runValidationDebounced = _.debounce(function () {
            vm.runValidation();
        }, this.validation_debounce_ms);
    },
    beforeDestroy: function() {
        clearTimeout(this._validationDelayTimer);
        this.runValidationDebounced.cancel();
    },
    computed: {
        ProjectTemplate(){
            return this.$store.state.formTemplate;
        },
        ProjectMetadata(){
            return this.$store.state.formData;
        },
        ProjectType(){
            return this.$store.state.project_type;
        },
        templateLoadState(){
            const template = this.ProjectTemplate;
            return ((template && template.uid) || '') + '|' + this.$store.state.template_isloading;
        },
        isMicrodataProject() {
            return this.ProjectType === 'microdata' || this.ProjectType === 'survey';
        },
        isChecking(){
            return this.visibleLayers.some(layer => layer.status === 'checking');
        },
        visibleLayers(){
            const saved = this.savedVersionLabel;
            const list = [
                Object.assign({ id: 'schema', title: this.$t('Schema'), source: saved }, this.layers.schema)
            ];
            if (this.isMicrodataProject) {
                list.push(Object.assign({ id: 'variables', title: this.$t('Variables'), source: 'Labels only · ' + saved }, this.layers.variables));
            }
            list.push(Object.assign({ id: 'template', title: this.$t('Template'), source: 'Current edits' }, this.layers.template));
            return list;
        }
    },
    methods:{
        scheduleValidation: function() {
            const vm = this;
            clearTimeout(this._validationDelayTimer);
            this._validationDelayTimer = setTimeout(function () {
                if (typeof requestIdleCallback === 'function') {
                    requestIdleCallback(function () { vm.runValidationDebounced(); }, { timeout: 1500 });
                } else {
                    vm.runValidationDebounced();
                }
            }, this.validation_delay_ms);
        },
        runValidation: function() {
            this.runLayer('schema');
            if (this.isMicrodataProject) {
                this.runLayer('variables');
            }
            this.runLayer('template');
        },
        layerChecks: function() {
            return {
                schema: this.checkSchema,
                variables: this.checkVariables,
                template: this.checkTemplate
            };
        },
        checkVariables: async function() {
            const validation = await this.loadServerValidation('variables?limit=' + this.variables_limit + '&mode=light');
            const issues = (validation.issues || []).map(issue => {
                const fid = issue.variable_fid;
                const message = this.variableMessage(issue);
                return {
                    messages: [issue.variable_name ? issue.variable_name + ': ' + message : message],
                    detail: this.dataFileName(fid) || fid || '',
                    path: issue.path || '',
                    route: fid ? '/variables/' + fid : ''
                };
            });
            return this.serverResult(validation, issues);
        },
        checkTemplate: async function() {
            if (!this.$store.state.template_structure_valid) {
                if (this.$store.state.template_isloading) {
                    // runs again when the template has loaded
                    return { status: 'checking' };
                }
                throw new Error('The template is not loaded.');
            }

            const checks = [];
            const addCheck = (item, key, value) => {
                const rules = this.fieldValidationRules(item);
                if (this.hasRules(rules)) {
                    checks.push(VeeValidate.validate(value, rules, { name: item.title })
                        .then(result => ({ key: key, item: item, result: result })));
                }
            };
            // columns of a repeated field, one pass per row
            const walkRows = (item, rows, path) => {
                if (!Array.isArray(rows)) return;
                rows.forEach((row, index) => {
                    item.props.forEach(prop => {
                        const prop_path = path + '[' + index + '].' + prop.key;
                        const value = _.get(row, prop.key, null);
                        addCheck(prop, prop_path, value);
                        if (Array.isArray(prop.props)) {
                            walkRows(prop, value, prop_path);
                        }
                    });
                });
            };
            const walk = (item) => {
                if (item.hasOwnProperty('is_custom')) return;
                const value = item.key ? _.get(this.ProjectMetadata, item.key, null) : null;
                addCheck(item, item.key, value);
                (item.items || []).forEach(walk);
                if (Array.isArray(item.props)) {
                    walkRows(item, value, item.key);
                }
            };
            walk(this.ProjectTemplate.template);

            const issues = (await Promise.all(checks)).filter(check => !check.result.valid).map(check => {
                const place = this.locateField(check.key);
                return {
                    messages: check.result.errors,
                    detail: place.label || check.key,
                    path: check.key,
                    route: place.route
                };
            });
            return issues.length ? { status: 'issues', issues: issues } : { status: 'ok' };
        },
        fieldValidationRules: function(item) {
            if (typeof FieldValidationRulesUtil !== 'undefined') {
                return FieldValidationRulesUtil.normalize(item, { addDataType: false });
            }
            const rules = item.rules || {};
            return item.is_required && typeof rules === 'object' && !Array.isArray(rules)
                ? Object.assign({}, rules, { required: true })
                : rules;
        },
        hasRules: function(rules) {
            if (!rules) return false;
            if (typeof rules === 'string') return rules.trim() !== '';
            return Object.keys(rules).length > 0;
        },
        openFullReport: function() {
            this.$router.push('/validation-report');
        }
    },
    template: `
            <div class="summary-template-validation-component">

                <v-card class="page-card">
                    <div class="page-card-head">
                        <h6 class="page-card-title">{{$t("project_validation")}}</h6>
                        <div class="page-card-actions">
                            <v-btn class="page-btn" outlined small :loading="isChecking" @click="runValidation">{{$t("refresh")}}</v-btn>
                            <v-btn class="page-btn" outlined small :title="$t('view_full_validation_report')" @click="openFullReport">Full report</v-btn>
                        </div>
                    </div>

                    <div class="ov-card-body">
                        <section v-for="layer in visibleLayers" :key="layer.id" class="val-layer" :data-layer="layer.id">
                            <div class="val-layer-head">
                                <div class="ov-row-main">
                                    <div class="val-layer-title">{{layer.title}}</div>
                                    <div class="ov-label">{{layer.source}}</div>
                                </div>
                                <div class="val-status" :class="'is-' + layer.status" role="status">
                                    <v-icon v-if="statusIcon(layer)" small>{{statusIcon(layer)}}</v-icon>
                                    {{statusLabel(layer)}}
                                </div>
                                <v-btn v-if="layer.status === 'error'" class="page-btn" outlined small @click="runLayer(layer.id)">{{$t("retry")}}</v-btn>
                            </div>

                            <div v-if="layer.message" class="val-note">{{layer.message}}</div>

                            <div v-if="layer.issues.length" class="val-issues">
                                <component
                                    :is="issue.route ? 'button' : 'div'"
                                    v-for="(issue, i) in layer.issues"
                                    :key="i"
                                    :type="issue.route ? 'button' : null"
                                    class="val-issue"
                                    :class="{ 'is-link': issue.route }"
                                    :title="issue.path"
                                    @click="openIssue(issue)"
                                >
                                    <span class="val-issue-main">
                                        <span v-for="(message, m) in issue.messages" :key="m" class="val-issue-message">{{message}}</span>
                                        <span v-if="issue.detail" class="val-issue-detail">{{issue.detail}}</span>
                                    </span>
                                    <v-icon v-if="issue.route" small>mdi-chevron-right</v-icon>
                                </component>
                            </div>

                            <div v-if="layer.limited" class="val-note">
                                First {{layer.issues.length}} shown.
                                <a href="#/validation-report" class="page-table-link">{{$t("view_full_validation_report")}}</a>
                            </div>
                        </section>
                    </div>
                </v-card>
            </div>
            `
});
