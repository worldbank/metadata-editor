/// Project validation card (overview page)
//
// Validation runs in layers, each with its own status:
//  - schema:    metadata structure against the schema, saved version (server)
//  - variables: variables without a label, saved version (server, microdata only)
//  - template:  template rules against the metadata being edited (browser)
Vue.component('template-validation-component', {
    data () {
        return {
            layers: {
                // status: checking | ok | issues | error
                schema: { status: 'checking', issues: [], message: '', limited: false },
                variables: { status: 'checking', issues: [], message: '', limited: false },
                template: { status: 'checking', issues: [], message: '', limited: false }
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
        },
        // saved or discarded: the saved version may have changed
        projectIsDirty: function (dirty) {
            if (!dirty) {
                this.runValidation();
            }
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
        // drop results of checks still running
        this._runs = null;
    },
    computed: {
        ProjectID(){
            return this.$store.state.project_id;
        },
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
        projectIsDirty(){
            return !!this.$root.is_dirty;
        },
        isMicrodataProject() {
            return this.ProjectType === 'microdata' || this.ProjectType === 'survey';
        },
        isChecking(){
            return this.visibleLayers.some(layer => layer.status === 'checking');
        },
        visibleLayers(){
            const saved = 'Last saved version' + (this.projectIsDirty ? ', without your unsaved changes' : '');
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
        // run one layer; only the latest run of a layer may set its result
        runLayer: async function(id) {
            if (this._isDestroyed) return;
            this._runs = this._runs || {};
            const run = this._runs[id] = (this._runs[id] || 0) + 1;
            this.layers[id].status = 'checking';

            const checks = {
                schema: this.checkSchema,
                variables: this.checkVariables,
                template: this.checkTemplate
            };
            let result;
            try {
                result = await checks[id]();
            } catch (error) {
                console.log(id + ' validation failed', error);
                const data = error.response && error.response.data;
                result = { status: 'error', message: (data && data.message) || error.message || '' };
            }
            if (!this._runs || this._runs[id] !== run) return;
            this.layers[id] = Object.assign({ issues: [], message: '', limited: false }, result);
        },
        loadServerValidation: async function(path) {
            const response = await axios.get(CI.base_url + '/api/validation/' + this.ProjectID + '/' + path);
            const data = response.data;
            if (!data || data.status !== 'success' || !data.validation) {
                throw new Error((data && data.message) || 'Unexpected response');
            }
            return data.validation;
        },
        serverResult: function(validation, issues) {
            if (validation.valid && !issues.length) {
                return { status: 'ok' };
            }
            return {
                status: 'issues',
                issues: issues,
                message: issues.length ? '' : 'The check failed without giving details.',
                limited: !!validation.limit_reached
            };
        },
        checkSchema: async function() {
            const validation = await this.loadServerValidation('schema');
            const issues = (validation.issues || []).map(issue => {
                // JSON pointer to dot notation: /study_desc/title -> study_desc.title
                const path = String(issue.path || issue.property || '').replace(/^\//, '').replace(/\//g, '.');
                const place = this.locateField(path);
                return {
                    messages: [issue.message || ''],
                    detail: place.label || path,
                    path: path,
                    route: place.route
                };
            });
            return this.serverResult(validation, issues);
        },
        checkVariables: async function() {
            const validation = await this.loadServerValidation('variables?limit=' + this.variables_limit + '&mode=light');
            const files = this.$store.state.data_files || [];
            const issues = (validation.issues || []).map(issue => {
                const fid = issue.variable_fid;
                const file = files.find(f => f.file_id === fid);
                const message = issue.property === 'labl' ? 'Label is missing' : (issue.message || '');
                return {
                    messages: [issue.variable_name ? issue.variable_name + ': ' + message : message],
                    detail: (file && file.file_name) || fid || '',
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
        // template fields with the titles of the groups they are in
        templateFields: function() {
            const list = [];
            const walk = (items, parents) => {
                (items || []).forEach(item => {
                    const is_group = Array.isArray(item.items);
                    list.push({ item: item, parents: parents, is_group: is_group });
                    if (is_group) {
                        walk(item.items, parents.concat(item));
                    }
                });
            };
            const template = this.ProjectTemplate && this.ProjectTemplate.template;
            walk(template && template.items, []);
            return list;
        },
        // find the form page for a metadata path: { route, label }, both empty if the template has no such field
        locateField: function(path) {
            const fields = this.templateFields();
            const titles = list => list.map(item => item.title).filter((t, i, all) => t && t !== all[i - 1]).join(' › ');
            const firstField = list => list.find(f => f.item.is_required) || list[0];

            // position of the first row number, written as a[0].b or a.0.b
            const row = path.match(/\[(\d+)\]|\.(\d+)(?=\.|$)/);
            const base = row ? path.substring(0, row.index) : path;
            const row_label = row ? ' · row ' + (Number(row[1] || row[2]) + 1) : '';

            const exact = fields.find(f => f.item.key === base);
            if (exact && !exact.is_group) {
                return {
                    route: '/study/' + base,
                    label: (row ? titles(exact.parents.concat(exact.item)) : titles(exact.parents)) + row_label
                };
            }

            // a group has no form of its own: open its first required field
            const inside = fields.filter(f => !f.is_group && (exact ? f.parents.includes(exact.item) : String(f.item.key).indexOf(base + '.') === 0));
            if (base && inside.length) {
                return {
                    route: '/study/' + firstField(inside).item.key,
                    label: exact ? titles(exact.parents) : ''
                };
            }

            // a value inside a field, such as a column of a table
            const parts = base.split('.');
            while (parts.length > 1) {
                parts.pop();
                const parent = fields.find(f => !f.is_group && f.item.key === parts.join('.'));
                if (parent) {
                    return { route: '/study/' + parent.item.key, label: titles(parent.parents.concat(parent.item)) };
                }
            }
            return { route: '', label: '' };
        },
        openIssue: function(issue) {
            if (!issue.route) return;
            store.commit('tree_active_node_path', issue.route.replace(/^\/(study\/)?/, ''));
            this.$router.push(issue.route);
        },
        openFullReport: function() {
            this.$router.push('/validation-report');
        },
        statusLabel: function(layer) {
            if (layer.status === 'checking') return 'Checking…';
            if (layer.status === 'ok') return 'No issues';
            if (layer.status === 'error') return 'Couldn\'t check';
            const n = layer.issues.length;
            if (!n) return 'Failed';
            return n + (layer.limited ? '+' : '') + (n === 1 && !layer.limited ? ' issue' : ' issues');
        },
        statusIcon: function(layer) {
            return {
                ok: 'mdi-check-circle-outline',
                issues: 'mdi-alert-circle-outline',
                error: 'mdi-help-circle-outline'
            }[layer.status];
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
