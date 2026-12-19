Vue.component('validation-report', {
    mixins: [ValidationLayersUtil.mixin],
    data: function () {
        return {
            layers: {
                schema: ValidationLayersUtil.newLayer(),
                template: ValidationLayersUtil.newLayer(),
                variables: ValidationLayersUtil.newLayer(),
                extra: ValidationLayersUtil.newLayer()
            },
            variables_limit: 50,
            show_passed_fields: false,
            selected_extra_fields: [],
            processing_fields: false,
            error: null,
            notice: '',
            show_confirm_remove: false,
            fields_to_remove: []
        }
    },
    computed: {
        ProjectMetadata() {
            return this.$store.state.formData;
        },
        isMicrodataProject() {
            const projectType = this.$store.state.project_type;
            return projectType === 'microdata' || projectType === 'survey';
        },
        isChecking() {
            return this.visibleLayers.some(layer => layer.status === 'checking');
        },
        visibleLayers() {
            const saved = this.savedVersionLabel;
            const variables = this.layers.variables;
            // located here, not when the check ran: the template may load after the results
            const located = layer => Object.assign({}, layer, {
                issues: layer.issues.map(issue => {
                    const place = this.locateField(issue.path);
                    return Object.assign({}, issue, { route: place.route, detail: place.label || issue.path });
                })
            });
            const checked = variables.status === 'ok' && variables.data ? variables.data.validated_count : 0;
            const list = [
                Object.assign({ id: 'schema', title: this.$t('Schema'), source: saved }, located(this.layers.schema)),
                Object.assign({ id: 'template', title: this.$t('Template'), source: [saved, this.templateSourceNote].filter(Boolean).join(' · ') }, located(this.layers.template))
            ];
            if (this.isMicrodataProject) {
                list.push(Object.assign({
                    id: 'variables',
                    title: this.$t('Variables'),
                    source: saved + (checked ? ' · ' + Number(checked).toLocaleString() + (checked === 1 ? ' variable' : ' variables') + ' checked' : ''),
                    label: variables.status === 'empty' ? 'No variables' : ''
                }, variables));
            }
            const n = this.extraFieldsCount;
            list.push(Object.assign({
                id: 'extra',
                title: this.$t('extra_fields'),
                source: 'In your metadata, but not part of the schema',
                label: this.layers.extra.status === 'info' ? (n ? n + (n === 1 ? ' field' : ' fields') : 'None') : ''
            }, this.layers.extra));
            return list;
        },
        templateSourceNote() {
            const data = this.layers.template.data;
            if (!data || this.layers.template.status === 'skipped') return '';
            const suffix = data.template_uid ? ' (' + data.template_uid + ')' : '';
            if (data.template_uid_source === 'default') return this.$t('using_default_template') + suffix;
            if (data.template_uid_source === 'core') return this.$t('using_core_template') + suffix;
            return '';
        },
        templatePassedFields() {
            const data = this.layers.template.data;
            return ((data && data.validation_report) || []).filter(item => item.status === 'valid').map(item => {
                const path = this.jsonPointerToDot(item.path || item.field || '');
                const value = item.value;
                return {
                    title: item.title || path,
                    path: path,
                    rules: (item.rules_applied || []).join(', '),
                    value: this.shortValue(value),
                    route: this.locateField(path).route
                };
            });
        },
        // variable issues grouped by data file and message
        variableGroups() {
            const groups = {};
            this.layers.variables.issues.forEach(issue => {
                const key = issue.variable_fid + '|' + issue.message;
                groups[key] = groups[key] || {
                    key: key,
                    fid: issue.variable_fid,
                    file: this.dataFileName(issue.variable_fid),
                    message: issue.message,
                    names: []
                };
                groups[key].names.push(issue.variable_name || this.$t('unknown'));
            });
            return Object.values(groups);
        },
        // The server lists extra fields of the saved version. Show those still in the
        // draft, so fields moved or removed stay off the list until the project is saved.
        extraFieldsList() {
            const data = this.layers.extra.data;
            return ((data && data.extra_fields) || []).filter(field => field.path && this.pathExists(this.ProjectMetadata, field.path)).map(field => ({
                path: field.path,
                type: field.type || '',
                value: this.shortValue(this.getValueByPath(this.ProjectMetadata, field.path)),
                route: this.extraFieldRoute(field.path)
            }));
        },
        arrayAsObjectPaths() {
            return this.layers.schema.issues.filter(issue => issue.type === 'array_as_object').map(issue => issue.path);
        },
        // the ones not repaired yet in the open draft
        brokenListPaths() {
            return this.arrayAsObjectPaths.filter(path => this.isListStoredAsObject(_.get(this.ProjectMetadata, path)));
        },
        canEditProject() {
            return !!this.$store.getters.getUserHasEditAccess && !this.$store.getters.getProjectIsLocked;
        },
        hasExtraFields() {
            return this.extraFieldsCount > 0;
        },
        extraFieldsCount() {
            return this.extraFieldsList.length;
        },
        allExtraFieldsSelected() {
            return this.hasExtraFields && this.selected_extra_fields.length === this.extraFieldsCount;
        },
        someExtraFieldsSelected() {
            return this.selected_extra_fields.length > 0 && this.selected_extra_fields.length < this.extraFieldsCount;
        },
        canManageExtraFields() {
            return this.hasExtraFields && !this.processing_fields && this.canEditProject;
        }
    },
    created: function() {
        this.runValidation();
    },
    methods: {
        runValidation: function() {
            this.notice = '';
            this.error = null;
            this.visibleLayers.forEach(layer => this.runLayer(layer.id));
        },
        layerChecks: function() {
            return {
                schema: this.checkSchema,
                template: this.checkTemplate,
                variables: this.checkVariables,
                extra: this.checkExtraFields
            };
        },
        isListStoredAsObject: function(value) {
            return _.isPlainObject(value) && Object.keys(value).length > 0 && Object.keys(value).every(key => /^\d+$/.test(key));
        },
        // turns { 1: a, 2: b } into [a, b] in the draft
        repairLists: function() {
            const depth = path => path.split('.').length;
            // inner lists first: repairing an outer list renumbers the paths inside it
            this.brokenListPaths.slice().sort((a, b) => depth(b) - depth(a)).forEach(path => {
                // whole number keys are always read in ascending order
                _.set(this.ProjectMetadata, path, Object.values(_.get(this.ProjectMetadata, path)));
            });
            this.markFormDirty();
        },
        checkTemplate: async function() {
            const validation = await this.loadServerValidation('template');
            if (validation.error) {
                return {
                    status: 'skipped',
                    message: validation.error === 'Project does not have a template assigned'
                        ? this.$t('project_has_no_template_assigned')
                        : validation.error,
                    data: validation
                };
            }
            const issues = (validation.validation_report || []).filter(item => item.status === 'invalid').map(item => {
                const path = this.jsonPointerToDot(item.path || item.field || '');
                return {
                    messages: item.errors && item.errors.length ? item.errors : [(item.title || path) + ' is not valid'],
                    path: path,
                    // the value is only useful when there is one that breaks a rule
                    expected: this.isVacantMetadataSlot(item.value) || item.value === '' ? '' : 'Value: ' + this.shortValue(item.value)
                };
            });
            return this.serverResult(validation, issues);
        },
        checkVariables: async function() {
            const validation = await this.loadServerValidation('variables?limit=' + this.variables_limit);
            const issues = (validation.issues || []).map(issue => ({
                variable_fid: issue.variable_fid,
                variable_name: issue.variable_name,
                message: this.variableMessage(issue)
            }));
            const result = this.serverResult(validation, issues);
            if (result.status === 'ok' && !validation.validated_count) {
                result.status = 'empty';
            }
            return result;
        },
        checkExtraFields: async function() {
            const result = await this.loadServerValidation('extra_fields');
            if (result.error) {
                throw new Error(result.error);
            }
            this.selected_extra_fields = [];
            return { status: 'info', data: result };
        },
        // extra fields are not in the schema, but the template may still have a form for them
        extraFieldRoute: function(path) {
            const key = path.replace(/^\//, '').replace(/\//g, '.');
            const place = this.locateField(key);
            const base = place.route.replace('/study/', '');
            // not for a path that only leads to another field of the same group
            return base && (key === base || key.indexOf(base + '.') === 0) ? place.route : '';
        },
        shortValue: function(value) {
            if (value === null || value === undefined) return '';
            const text = typeof value === 'object' ? JSON.stringify(value) : String(value);
            return text.length > 120 ? text.substring(0, 120) + '…' : text;
        },
        pathExists: function(data, path) {
            const keys = path.replace(/^\//, '').split('/');
            const last = keys.pop();
            const parent = this.getValueByPath(data, keys.join('/'));
            return parent !== null && typeof parent === 'object' && Object.prototype.hasOwnProperty.call(parent, last);
        },
        goToLayer: function(id) {
            const el = this.$refs['layer-' + id];
            if (el && el[0]) {
                el[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        },
        toggleExtraField: function(path) {
            const index = this.selected_extra_fields.indexOf(path);
            if (index > -1) {
                this.selected_extra_fields.splice(index, 1);
            } else {
                this.selected_extra_fields.push(path);
            }
        },
        selectAllExtraFields: function() {
            if (this.allExtraFieldsSelected) {
                this.selected_extra_fields = [];
            } else {
                this.selected_extra_fields = this.extraFieldsList.map(field => field.path);
            }
        },
        /**
         * Convert JSON Pointer path to dot notation for lodash
         * @param {string} path JSON Pointer path (e.g., /path/to/field)
         * @returns {string} Dot notation path (e.g., path.to.field)
         */
        jsonPointerToDot: function(path) {
            // Remove leading slash
            path = path.replace(/^\//, '');
            // Replace slashes with dots
            return path.replace(/\//g, '.');
        },
        /**
         * True if value is null, undefined, empty plain object, or empty array.
         */
        isVacantMetadataSlot: function(value) {
            if (value === null || value === undefined) {
                return true;
            }
            if (typeof value !== 'object') {
                return false;
            }
            if (Array.isArray(value)) {
                return value.length === 0;
            }
            return Object.keys(value).length === 0;
        },
        /**
         * Remove null, undefined, empty {}, and empty [] from an array in place (Vue 2–friendly).
         */
        pruneVacantArraySlots: function(arr) {
            if (!Array.isArray(arr)) {
                return 0;
            }
            let removed = 0;
            for (let i = arr.length - 1; i >= 0; i--) {
                if (this.isVacantMetadataSlot(arr[i])) {
                    arr.splice(i, 1);
                    removed++;
                }
            }
            return removed;
        },
        /**
         * After unset/splice on a JSON Pointer: compact arrays at each numeric index in the path, then remove
         * empty {} ancestors. Arrays are chosen by prefix-before-numeric (e.g. /a/0/b/1 → compact /a and /a/0/b).
         */
        cleanupPathAfterExtraFieldRemoval: function(metadata, pointer) {
            if (!metadata || !pointer) {
                return;
            }
            const p = pointer.charAt(0) === '/' ? pointer : '/' + pointer;
            const segs = p.replace(/^\//, '').split('/').filter(function (s) {
                return s.length > 0;
            });
            if (segs.length === 0) {
                return;
            }
            const vm = this;

            function compactArraysOnPath() {
                for (let i = 0; i < segs.length; i++) {
                    if (!/^\d+$/.test(segs[i])) {
                        continue;
                    }
                    const parentPath = '/' + segs.slice(0, i).join('/');
                    const arr = vm.getValueByPath(metadata, parentPath);
                    if (Array.isArray(arr)) {
                        vm.pruneVacantArraySlots(arr);
                    }
                }
            }

            compactArraysOnPath();
            compactArraysOnPath();

            for (let d = segs.length - 2; d >= 0; d--) {
                const nodePath = '/' + segs.slice(0, d + 1).join('/');
                const node = vm.getValueByPath(metadata, nodePath);
                if (node === null || node === undefined) {
                    continue;
                }
                if (typeof node !== 'object' || Array.isArray(node)) {
                    continue;
                }
                if (Object.keys(node).length > 0) {
                    continue;
                }

                if (d === 0) {
                    vm.$delete(metadata, segs[0]);
                    break;
                }
                const parentPath = '/' + segs.slice(0, d).join('/');
                const parent = vm.getValueByPath(metadata, parentPath);
                const key = segs[d];
                if (parent == null) {
                    break;
                }
                if (Array.isArray(parent) && /^\d+$/.test(key)) {
                    const idx = parseInt(key, 10);
                    if (idx >= 0 && idx < parent.length) {
                        parent.splice(idx, 1);
                    }
                } else if (typeof parent === 'object' && !Array.isArray(parent)) {
                    vm.$delete(parent, key);
                }
                compactArraysOnPath();
            }
        },
        /**
         * Run path cleanup for each removed/moved extra field pointer.
         */
        cleanupAfterExtraFieldRemovals: function(metadata, pointers) {
            if (!metadata || !pointers || pointers.length === 0) {
                return;
            }
            const seen = {};
            const vm = this;
            pointers.forEach(function (ptr) {
                if (!ptr || seen[ptr]) {
                    return;
                }
                seen[ptr] = true;
                vm.cleanupPathAfterExtraFieldRemoval(metadata, ptr);
            });
        },
        /**
         * Get value from metadata using JSON Pointer path
         * @param {object} data Metadata object
         * @param {string} path JSON Pointer path
         * @returns {*} Value or null
         */
        getValueByPath: function(data, path) {
            // Remove leading slash
            path = path.replace(/^\//, '');
            if (!path) {
                return data;
            }

            const parts = path.split('/');
            let current = data;

            for (let i = 0; i < parts.length; i++) {
                const part = parts[i];
                if (current === null || current === undefined) {
                    return null;
                }

                if (/^\d+$/.test(part)) {
                    const index = parseInt(part, 10);
                    if (Array.isArray(current) && index >= 0 && index < current.length) {
                        current = current[index];
                    } else {
                        return null;
                    }
                } else {
                    if (typeof current === 'object' && current !== null && part in current) {
                        current = current[part];
                    } else {
                        return null;
                    }
                }
            }

            return current;
        },
        /**
         * When the leaf is null/undefined (e.g. sparse array hole or explicit null after bad unset),
         * remove that slot: splice for array index, $delete for object key. Returns true if something changed.
         */
        removeVacantSlotAtPointer: function(metadata, pointer) {
            const p = pointer && (pointer.charAt(0) === '/' ? pointer : '/' + pointer);
            if (!metadata || !p) {
                return false;
            }
            const segs = p.replace(/^\//, '').split('/').filter(function (s) {
                return s.length > 0;
            });
            if (segs.length === 0) {
                return false;
            }
            const last = segs[segs.length - 1];
            const parentPath = '/' + segs.slice(0, -1).join('/');
            const parent = this.getValueByPath(metadata, parentPath);
            if (Array.isArray(parent) && /^\d+$/.test(last)) {
                const idx = parseInt(last, 10);
                if (idx >= 0 && idx < parent.length) {
                    parent.splice(idx, 1);
                    return true;
                }
                return false;
            }
            if (parent && typeof parent === 'object' && !Array.isArray(parent) && Object.prototype.hasOwnProperty.call(parent, last)) {
                this.$delete(parent, last);
                return true;
            }
            return false;
        },
        /**
         * Create additional key from JSON Pointer path
         * @param {string} path JSON Pointer path
         * @returns {string} Dot notation key for additional section
         */
        createAdditionalKey: function(path) {
            // Remove leading slash
            path = path.replace(/^\//, '');
            // Replace slashes with dots
            return path.replace(/\//g, '.');
        },
        /**
         * Mark form as dirty to trigger save button
         */
        markFormDirty: function() {
            // Access parent component's is_dirty property
            if (this.$parent && typeof this.$parent.is_dirty !== 'undefined') {
                this.$parent.is_dirty = true;
            }
            // Also trigger Vue reactivity by updating the store
            this.$store.state.formData = Object.assign({}, this.$store.state.formData);
        },
        moveToAdditional: function() {
            if (this.selected_extra_fields.length === 0) {
                this.error = 'Please select at least one field to move';
                return;
            }

            this.processing_fields = true;
            this.error = null;
            const vm = this;
            const metadata = vm.ProjectMetadata;
            const paths_to_process = [...vm.selected_extra_fields]; // Store paths before processing
            let moved_count = 0;
            const errors = [];

            try {
                const removal_paths = [];
                paths_to_process.forEach(function(path) {
                    try {
                        const value = vm.getValueByPath(metadata, path);

                        if (value !== null && value !== undefined) {
                            const additional_key = vm.createAdditionalKey(path);

                            if (!metadata.additional) {
                                vm.$set(metadata, 'additional', {});
                            }

                            _.set(metadata.additional, additional_key, value);

                            const dot_path = vm.jsonPointerToDot(path);
                            _.unset(metadata, dot_path);
                            removal_paths.push(path);

                            moved_count++;
                        } else if (vm.removeVacantSlotAtPointer(metadata, path)) {
                            removal_paths.push(path);
                            moved_count++;
                        }
                    } catch(e) {
                        console.error('Error moving field:', path, e);
                        errors.push({ path: path, error: e.message });
                    }
                });
                vm.cleanupAfterExtraFieldRemovals(metadata, removal_paths);

                // Mark form as dirty
                vm.markFormDirty();
                
                // Clear selection
                vm.selected_extra_fields = [];
                
                if (errors.length > 0) {
                    vm.error = `Moved ${moved_count} field(s), but ${errors.length} error(s) occurred.`;
                } else {
                    vm.notice = moved_count + (moved_count === 1 ? ' field' : ' fields') + ' moved to additional in your draft. Save the project to keep the change.';
                }
            } catch(e) {
                console.error('Error in moveToAdditional:', e);
                vm.error = 'Failed to move fields: ' + e.message;
            } finally {
                vm.processing_fields = false;
            }
        },
        confirmRemoveFields: function() {
            if (this.selected_extra_fields.length === 0) {
                this.error = 'Please select at least one field to remove';
                return;
            }

            this.fields_to_remove = [...this.selected_extra_fields];
            this.show_confirm_remove = true;
        },
        removeFields: function() {
            this.show_confirm_remove = false;
            const paths = [...this.fields_to_remove];
            this.fields_to_remove = [];

            this.processing_fields = true;
            this.error = null;
            const vm = this;
            const metadata = vm.ProjectMetadata;
            let removed_count = 0;
            const errors = [];

            try {
                const removed_paths = [];
                paths.forEach(function(path) {
                    try {
                        const value = vm.getValueByPath(metadata, path);

                        if (value !== null && value !== undefined) {
                            const dot_path = vm.jsonPointerToDot(path);
                            _.unset(metadata, dot_path);
                            removed_paths.push(path);
                            removed_count++;
                        } else if (vm.removeVacantSlotAtPointer(metadata, path)) {
                            removed_paths.push(path);
                            removed_count++;
                        }
                    } catch(e) {
                        console.error('Error removing field:', path, e);
                        errors.push({ path: path, error: e.message });
                    }
                });
                vm.cleanupAfterExtraFieldRemovals(metadata, removed_paths);

                // Mark form as dirty
                vm.markFormDirty();
                
                // Clear selection
                vm.selected_extra_fields = [];
                
                if (errors.length > 0) {
                    vm.error = `Removed ${removed_count} field(s), but ${errors.length} error(s) occurred.`;
                } else {
                    vm.notice = removed_count + (removed_count === 1 ? ' field' : ' fields') + ' removed from your draft. Save the project to make it permanent.';
                }
            } catch(e) {
                console.error('Error in removeFields:', e);
                vm.error = 'Failed to remove fields: ' + e.message;
            } finally {
                vm.processing_fields = false;
            }
        },
        cancelRemoveFields: function() {
            this.show_confirm_remove = false;
            this.fields_to_remove = [];
        },
        confirmRemoveSingleField: function(path) {
            if (!path) {
                return;
            }
            this.fields_to_remove = [path];
            this.show_confirm_remove = true;
        }
    },
    template: `
        <div class="validation-report-page container-fluid pt-5 mt-5">

            <v-card class="page-card">
                <div class="page-card-head">
                    <h5 class="page-card-title">{{$t("validation_report")}}</h5>
                    <div class="page-card-actions">
                        <v-btn class="page-btn" outlined small :loading="isChecking" @click="runValidation">{{$t("refresh")}}</v-btn>
                    </div>
                </div>
                <div class="val-summary">
                    <button v-for="layer in visibleLayers" :key="layer.id" type="button" class="val-summary-item" @click="goToLayer(layer.id)">
                        <span class="val-layer-title">{{layer.title}}</span>
                        <span class="val-status" :class="'is-' + layer.status">
                            <v-icon v-if="statusIcon(layer)" small>{{statusIcon(layer)}}</v-icon>
                            {{statusLabel(layer)}}
                        </span>
                    </button>
                </div>
            </v-card>

            <div v-for="layer in visibleLayers" :key="layer.id" :ref="'layer-' + layer.id" :data-layer="layer.id" class="val-report-layer">
                <v-card class="page-card">
                    <div class="page-card-head">
                        <div>
                            <h6 class="page-card-title">{{layer.title}}</h6>
                            <div class="page-card-sub">{{layer.source}}</div>
                        </div>
                        <div class="page-card-actions">
                            <div class="val-status" :class="'is-' + layer.status" role="status">
                                <v-icon v-if="statusIcon(layer)" small>{{statusIcon(layer)}}</v-icon>
                                {{statusLabel(layer)}}
                            </div>
                            <v-btn v-if="layer.status === 'error'" class="page-btn" outlined small @click="runLayer(layer.id)">{{$t("retry")}}</v-btn>
                        </div>
                    </div>

                    <div v-if="layer.message" class="val-report-body"><div class="val-note">{{layer.message}}</div></div>

                    <!-- schema and template issues -->
                    <div v-if="(layer.id === 'schema' || layer.id === 'template') && layer.issues.length" class="val-report-body">
                        <component
                            :is="issue.route ? 'button' : 'div'"
                            v-for="(issue, i) in layer.issues"
                            :key="i"
                            :type="issue.route ? 'button' : null"
                            class="val-issue"
                            :class="{ 'is-link': issue.route }"
                            @click="openIssue(issue)"
                        >
                            <span class="val-issue-main">
                                <span v-for="(message, m) in issue.messages" :key="m" class="val-issue-message">{{message}}</span>
                                <span v-if="issue.expected" class="val-issue-detail">{{issue.expected}}</span>
                                <span class="val-issue-detail">
                                    <template v-if="issue.detail !== issue.path">{{issue.detail}} · </template><span class="val-path">{{issue.path}}</span>
                                </span>
                            </span>
                            <v-icon v-if="issue.route" small>mdi-chevron-right</v-icon>
                        </component>
                        <div v-if="layer.id === 'schema' && arrayAsObjectPaths.length" class="val-help" role="status">
                            <template v-if="brokenListPaths.length">
                                <span>The entries are still there, but {{brokenListPaths.length === 1 ? 'the list' : 'these lists'}} can't be edited properly until repaired. Repairing keeps every entry in the same order.</span>
                                <v-btn v-if="canEditProject" class="page-btn" outlined small @click="repairLists">{{brokenListPaths.length === 1 ? 'Repair' : 'Repair ' + brokenListPaths.length + ' lists'}}</v-btn>
                            </template>
                            <span v-else-if="projectIsDirty">Repaired in your draft. Save the project to make it permanent.</span>
                            <span v-else>The entries are still there. Reload the page to see the current version of this project.</span>
                        </div>
                    </div>

                    <!-- template fields that passed -->
                    <div v-if="layer.id === 'template' && templatePassedFields.length" class="val-report-body">
                        <v-btn class="page-btn" outlined small :aria-expanded="show_passed_fields ? 'true' : 'false'" @click="show_passed_fields = !show_passed_fields">
                            {{show_passed_fields ? 'Hide' : 'Show'}} {{templatePassedFields.length}} passed {{templatePassedFields.length === 1 ? 'field' : 'fields'}}
                        </v-btn>
                        <table v-if="show_passed_fields" class="table page-table mt-3">
                            <thead><tr><th>{{$t("field")}}</th><th>{{$t("rules")}}</th><th>{{$t("value")}}</th></tr></thead>
                            <tbody>
                                <tr v-for="(field, i) in templatePassedFields" :key="i">
                                    <td>
                                        <a v-if="field.route" class="page-table-link" :href="'#' + field.route">{{field.title}}</a>
                                        <span v-else>{{field.title}}</span>
                                        <div class="page-table-sub"><span class="val-path">{{field.path}}</span></div>
                                    </td>
                                    <td>{{field.rules}}</td>
                                    <td class="val-value">{{field.value}}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- variables grouped by file and problem -->
                    <div v-if="layer.id === 'variables' && layer.issues.length" class="val-report-body">
                        <div v-for="group in variableGroups" :key="group.key" class="val-group">
                            <div class="val-group-head">
                                <span class="val-issue-message">{{group.message}}</span>
                                <span class="page-group-count">{{group.names.length}}</span>
                                <a v-if="group.fid" class="page-table-link val-group-file" :href="'#/variables/' + group.fid">{{group.fid}}<template v-if="group.file"> · {{group.file}}</template></a>
                            </div>
                            <div class="val-names"><span v-for="(name, i) in group.names" :key="i" class="val-name">{{name}}</span></div>
                        </div>
                        <div v-if="layer.limited" class="val-note">First {{layer.issues.length}} issues shown. Fix these and refresh to see the rest.</div>
                    </div>

                    <!-- extra fields -->
                    <div v-if="layer.id === 'extra' && (hasExtraFields || notice || error)" class="val-report-body">
                        <div v-if="error" class="val-error" role="alert">{{error}}</div>
                        <div v-if="notice" class="val-notice" role="status">{{notice}}</div>
                        <template v-if="hasExtraFields">
                            <div class="val-extra-bar">
                                <div class="val-note">Move them under "additional" to keep them, or remove them.</div>
                                <div v-if="canManageExtraFields" class="page-card-actions">
                                    <v-btn class="page-btn" outlined small :disabled="!selected_extra_fields.length" @click="moveToAdditional">{{$t("move_selected_to_additional")}}</v-btn>
                                    <v-btn class="page-btn page-btn-danger" outlined small :disabled="!selected_extra_fields.length" @click="confirmRemoveFields">{{$t("remove_selected")}}</v-btn>
                                </div>
                            </div>
                            <table class="table page-table fm-table">
                                <thead>
                                    <tr>
                                        <th v-if="canManageExtraFields" class="fm-col-check">
                                            <v-checkbox :input-value="allExtraFieldsSelected" :indeterminate="someExtraFieldsSelected" hide-details dense aria-label="Select all" @change="selectAllExtraFields"></v-checkbox>
                                        </th>
                                        <th>{{$t("field")}}</th>
                                        <th>{{$t("type")}}</th>
                                        <th>{{$t("value")}}</th>
                                        <th v-if="canManageExtraFields"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="field in extraFieldsList" :key="field.path">
                                        <td v-if="canManageExtraFields" class="fm-col-check">
                                            <v-checkbox v-model="selected_extra_fields" :value="field.path" hide-details dense :aria-label="'Select ' + field.path"></v-checkbox>
                                        </td>
                                        <td>
                                            <a v-if="field.route" class="page-table-link val-path" :href="'#' + field.route">{{jsonPointerToDot(field.path)}}</a>
                                            <span v-else class="val-path">{{jsonPointerToDot(field.path)}}</span>
                                        </td>
                                        <td>{{field.type}}</td>
                                        <td class="val-value">{{field.value}}</td>
                                        <td v-if="canManageExtraFields" class="text-right">
                                            <v-btn icon small :title="$t('remove_this_field')" :aria-label="$t('remove_this_field') + ' ' + field.path" @click="confirmRemoveSingleField(field.path)">
                                                <v-icon small>mdi-delete-outline</v-icon>
                                            </v-btn>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </template>
                    </div>
                </v-card>
            </div>

            <v-dialog v-model="show_confirm_remove" max-width="480">
                <v-card class="page-card">
                    <div class="fm-confirm-body">
                        <div class="fm-confirm-title">
                            <v-icon class="fm-confirm-icon">mdi-alert-circle-outline</v-icon>
                            Remove {{fields_to_remove.length}} {{fields_to_remove.length === 1 ? 'field' : 'fields'}}?
                        </div>
                        <p class="fm-confirm-message">This changes your draft. Save the project to make it permanent.</p>
                        <ul class="fm-confirm-list">
                            <li v-for="path in fields_to_remove" :key="path">{{jsonPointerToDot(path)}}</li>
                        </ul>
                    </div>
                    <div class="fm-confirm-actions">
                        <v-btn class="page-btn" outlined small @click="cancelRemoveFields">{{$t("cancel")}}</v-btn>
                        <v-btn class="page-btn fm-btn-danger" color="error" depressed small @click="removeFields">{{$t("remove")}}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
