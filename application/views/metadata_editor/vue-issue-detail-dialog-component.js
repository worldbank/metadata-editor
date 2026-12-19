/**
 * Issue Detail Dialog Component
 *
 * Modal dialog for viewing and resolving issue details.
 * Uses a two-column layout: main content (title, description, field reference, resolution)
 * and a right sidebar (status, severity, category, notes, activity).
 *
 * Props:
 *   - value: Boolean - v-model for dialog visibility
 *   - issue: Object - Issue object to display
 *   - projectId: Number - Project ID
 *
 * Events:
 *   - input: v-model update
 *   - issue-updated: Emitted after issue is updated
 *   - issue-applied: Emitted after changes are applied to Vuex formData
 */
Vue.component('issue-detail-dialog', {
    props: {
        value: {
            type: Boolean,
            default: false
        },
        issue: {
            type: Object,
            default: null
        },
        projectId: {
            type: Number,
            required: true
        }
    },
    data() {
        return {
            loading: false,
            saving: false,
            applying: false,
            localIssue: null,
            resolutionNotes: '',
            applyValueToApply: '',
            isMaximized: false,
            diffRoot: null,
            advancedPanel: undefined,
            errors: {},
            severityOptions: [
                { text: this.$t('severity_low'), value: 'low' },
                { text: this.$t('severity_medium'), value: 'medium' },
                { text: this.$t('severity_high'), value: 'high' },
                { text: this.$t('severity_critical'), value: 'critical' }
            ],
            categoryOptions: [
                { text: this.$t('category_typo_wording'), value: 'typo_wording' },
                { text: this.$t('category_inconsistency'), value: 'inconsistency' },
                { text: this.$t('category_missing_data'), value: 'missing_data' },
                { text: this.$t('category_format_issue'), value: 'format_issue' },
                { text: this.$t('category_completeness'), value: 'completeness' },
                { text: this.$t('category_other'), value: 'other' }
            ]
        };
    },
    computed: {
        dialogVisible: {
            get() { return this.value; },
            set(val) { this.$emit('input', val); }
        },
        hasCurrentMetadata() {
            return this.localIssue && this.localIssue.current_metadata != null &&
                   typeof this.localIssue.current_metadata === 'object' &&
                   Object.keys(this.localIssue.current_metadata).length > 0;
        },
        hasSuggestedMetadata() {
            return this.localIssue && this.localIssue.suggested_metadata != null &&
                   typeof this.localIssue.suggested_metadata === 'object' &&
                   Object.keys(this.localIssue.suggested_metadata).length > 0;
        },
        hasAnyMetadata() {
            return this.localIssue &&
                   (this.localIssue.current_metadata != null || this.localIssue.suggested_metadata != null);
        },
        canApply() {
            return this.hasSuggestedMetadata && !!this.localIssue.field_path;
        },
        isEditable() {
            return this.localIssue &&
                   (this.localIssue.status === 'open' || this.localIssue.status === 'accepted');
        }
    },
    watch: {
        issue(newVal) {
            if (newVal) {
                this.localIssue = JSON.parse(JSON.stringify(newVal));
                this.resolutionNotes = '';
                this.applyValueToApply = this.getMetadataFieldValue(newVal.suggested_metadata, newVal.field_path);
                this.$nextTick(() => this.renderMetadataDiff());
            }
        },
        value(newVal) {
            if (newVal) {
                if (this.issue) {
                    this.localIssue = JSON.parse(JSON.stringify(this.issue));
                    this.resolutionNotes = '';
                    this.applyValueToApply = this.getMetadataFieldValue(this.issue.suggested_metadata, this.issue.field_path);
                }
                this.$nextTick(() => {
                    setTimeout(() => this.$nextTick(() => this.renderMetadataDiff()), 200);
                });
            } else {
                this.isMaximized = false;
                if (this.diffRoot && this.diffRoot.unmount) {
                    try { this.diffRoot.unmount(); } catch (e) { /* ignore */ }
                    this.diffRoot = null;
                }
                if (this.$refs && this.$refs.metadataDiffContainer) {
                    this.$refs.metadataDiffContainer.innerHTML = '';
                }
            }
        },
        advancedPanel(val) {
            if (val !== undefined) {
                this.$nextTick(() => {
                    setTimeout(() => this.$nextTick(() => this.renderMetadataDiff()), 200);
                });
            }
        }
    },
    methods: {
        formatDate(timestamp) {
            if (!timestamp) return '-';
            return moment.unix(timestamp).format('MMM D, YYYY');
        },
        formatMetadata(metadata) {
            if (metadata == null || (typeof metadata === 'object' && Object.keys(metadata).length === 0)) {
                return '';
            }
            const fieldPath = this.localIssue && this.localIssue.field_path;
            if (
                fieldPath &&
                typeof metadata === 'object' &&
                !Array.isArray(metadata) &&
                Object.prototype.hasOwnProperty.call(metadata, fieldPath)
            ) {
                const value = metadata[fieldPath];
                if (value === undefined || value === null) return '';
                if (typeof value === 'object') return JSON.stringify(value, null, 2);
                return String(value);
            }
            if (typeof metadata === 'object') return JSON.stringify(metadata, null, 2);
            return String(metadata);
        },
        getMetadataFieldValue(metadata, fieldPath) {
            if (metadata == null) return '';
            if (
                fieldPath &&
                typeof metadata === 'object' &&
                !Array.isArray(metadata) &&
                Object.prototype.hasOwnProperty.call(metadata, fieldPath)
            ) {
                const value = metadata[fieldPath];
                if (value === undefined || value === null) return '';
                if (typeof value === 'object') return JSON.stringify(value, null, 2);
                return String(value);
            }
            if (typeof metadata === 'object') return JSON.stringify(metadata, null, 2);
            return String(metadata);
        },
        parseMetadataForDiff(val) {
            if (val == null) return null;
            const fieldPath = this.localIssue && this.localIssue.field_path;
            let value = val;
            if (
                fieldPath &&
                typeof val === 'object' &&
                !Array.isArray(val) &&
                Object.prototype.hasOwnProperty.call(val, fieldPath)
            ) {
                value = val[fieldPath];
            }
            if (value == null) return null;
            if (typeof value === 'object') return value;
            if (typeof value === 'string') {
                try { return JSON.parse(value); } catch (e) { return { value: value }; }
            }
            return { value: String(value) };
        },
        renderMetadataDiff() {
            if (!this.localIssue) return;
            const container = this.$refs && this.$refs.metadataDiffContainer;
            if (!container) return;
            if (typeof JsonDiffKit === 'undefined') return;
            if (!document.contains(container)) return;

            const current = this.parseMetadataForDiff(this.localIssue.current_metadata);
            const suggested = this.parseMetadataForDiff(this.localIssue.suggested_metadata);
            const before = current !== null ? current : {};
            const after = suggested !== null ? suggested : {};

            try {
                if (this.diffRoot) {
                    try { this.diffRoot.unmount(); } catch (e) { /* ignore */ }
                    this.diffRoot = null;
                }
                container.innerHTML = '';
                const differ = new JsonDiffKit.Differ({
                    detectCircular: true,
                    showModifications: true,
                    arrayDiffMethod: 'lcs'
                });
                const diff = differ.diff(before, after);
                const viewer = new JsonDiffKit.Viewer({
                    diff: diff,
                    indent: 2,
                    lineNumbers: true,
                    highlightInlineDiff: true,
                    inlineDiffOptions: { mode: 'word', wordSeparator: ' ' },
                    syntaxHighlight: true
                });
                this.diffRoot = JsonDiffKit.ReactDOM.createRoot(container);
                this.diffRoot.render(JsonDiffKit.React.createElement(viewer.render));
            } catch (err) {
                console.error('Error rendering metadata diff:', err);
            }
        },
        showToast(message, type) {
            if (this.$root.$refs && this.$root.$refs.toast && typeof this.$root.$refs.toast.showAlert === 'function') {
                this.$root.$refs.toast.showAlert(message, type);
            } else {
                console.warn('[issue-detail-dialog] Toast not available:', message, type);
            }
        },
        async saveField(field, value) {
            if (!this.localIssue) return;
            try {
                const payload = {};
                payload[field] = value;
                const response = await axios.put(CI.base_url + '/api/issues/' + this.localIssue.id, payload);
                if (response.data.status === 'success') {
                    Vue.set(this.localIssue, field, value);
                    this.showToast('Saved', 'success');
                    this.$emit('issue-updated', { ...this.localIssue });
                } else {
                    throw new Error(response.data.message || this.$t('error_save_issue'));
                }
            } catch (error) {
                this.showToast(error.response?.data?.message || error.message || this.$t('error_save_issue'), 'error');
            }
        },
        async resolve(newStatus) {
            if (!this.localIssue) return;
            this.saving = true;
            try {
                if (this.resolutionNotes.trim()) {
                    await axios.put(CI.base_url + '/api/issues/' + this.localIssue.id, { notes: this.resolutionNotes });
                }
                const response = await axios.post(CI.base_url + '/api/issues/status/' + this.localIssue.id, { status: newStatus });
                if (response.data.status === 'success') {
                    this.showToast(this.$t('issue_updated'), 'success');
                    Vue.set(this.localIssue, 'status', newStatus);
                    if (this.resolutionNotes.trim()) {
                        Vue.set(this.localIssue, 'notes', this.resolutionNotes);
                    }
                    this.resolutionNotes = '';
                    this.$emit('issue-updated', { ...this.localIssue });
                } else {
                    throw new Error(response.data.message || this.$t('error_update_status'));
                }
            } catch (error) {
                this.showToast(error.response?.data?.message || error.message || this.$t('error_update_issue'), 'error');
            } finally {
                this.saving = false;
            }
        },
        applyChanges() {
            if (!confirm(this.$t('confirm_apply_to_field'))) return;
            const value = IssueApplyHelper.parseEditedValue(
                this.applyValueToApply,
                IssueApplyHelper.getSuggestedValue(this.localIssue)
            );
            try {
                if (!IssueApplyHelper.applyToForm(this, this.localIssue.field_path, value)) {
                    this.showToast(this.$t('error_apply_changes'), 'error');
                    return;
                }
                this.showToast(this.$t('changes_applied'), 'success');
                this.$emit('issue-applied', this.localIssue);
            } catch (error) {
                this.showToast(error.message || this.$t('error_apply_changes'), 'error');
            }
        },
        close() {
            this.dialogVisible = false;
        }
    },
    template: `
        <v-dialog
            v-model="dialogVisible"
            :max-width="isMaximized ? undefined : '1100px'"
            :fullscreen="isMaximized"
            scrollable
            transition="dialog-transition"
            content-class="page-dialog issue-detail-dialog"
        >
            <v-card v-if="localIssue" class="page-card d-flex flex-column" :class="{ 'fill-height': isMaximized }">

                <!-- Header -->
                <div class="page-dialog-head flex-shrink-0">
                    <h3 class="page-dialog-title text-truncate">
                        <span class="schemas-mono codelists-muted mr-2">#{{ localIssue.id }}</span>{{ localIssue.title }}
                    </h3>
                    <v-btn icon small @click="isMaximized = !isMaximized" :title="isMaximized ? $t('action_restore') : $t('action_maximize')">
                        <v-icon small>{{ isMaximized ? 'mdi-window-restore' : 'mdi-window-maximize' }}</v-icon>
                    </v-btn>
                    <v-btn icon small class="page-dialog-close" @click="close">
                        <v-icon small>mdi-close</v-icon>
                    </v-btn>
                </div>

                <div class="page-dialog-body flex-grow-1 overflow-auto" style="min-height: 320px;">
                    <div class="schemas-detail-grid">
                        <!-- Main content -->
                        <div>
                            <!-- Content -->
                            <div class="pissues-dialog-box mb-4">
                                <label class="page-dialog-label">{{ $t('issue_description') }}</label>
                                <div class="pissues-body-text mb-0">{{ localIssue.description }}</div>

                                <!-- Field Reference -->
                                <template v-if="localIssue.field_path || hasAnyMetadata">
                                    <v-expansion-panels v-model="advancedPanel" flat class="pissues-panel mt-4">
                                        <v-expansion-panel>
                                            <v-expansion-panel-header>
                                                <div class="d-flex align-center flex-wrap" style="gap: 8px; width: 100%; text-align: left;">
                                                    <v-icon small color="primary">mdi-code-tags</v-icon>
                                                    <span class="pissues-panel-title">{{ $t('issue_field_reference') }}</span>
                                                    <code v-if="localIssue.field_path" class="schemas-code">{{ localIssue.field_path }}</code>
                                                </div>
                                            </v-expansion-panel-header>
                                            <v-expansion-panel-content>
                                                <v-row v-if="hasAnyMetadata" dense class="mt-2">
                                                    <v-col cols="12" md="6">
                                                        <label class="page-dialog-label">{{ $t('issue_current_value') }}</label>
                                                        <pre class="pissues-pre">{{ formatMetadata(localIssue.current_metadata) }}</pre>
                                                    </v-col>
                                                    <v-col cols="12" md="6">
                                                        <label class="page-dialog-label">
                                                            {{ $t('issue_suggested_value') }}
                                                            <span v-if="localIssue.applied" class="templates-badge is-default ml-1">{{ $t('issue_applied') }}</span>
                                                        </label>
                                                        <v-textarea
                                                            v-if="canApply"
                                                            v-model="applyValueToApply"
                                                            outlined
                                                            dense
                                                            rows="4"
                                                            hide-details
                                                            class="page-field"
                                                        ></v-textarea>
                                                        <pre v-else class="pissues-pre">{{ formatMetadata(localIssue.suggested_metadata) }}</pre>
                                                        <v-btn
                                                            v-if="canApply"
                                                            class="page-btn mt-2"
                                                            outlined
                                                            small
                                                            @click="applyChanges"
                                                        >
                                                            <v-icon small left>mdi-check</v-icon>{{ $t('action_apply_to_field') }}
                                                        </v-btn>
                                                    </v-col>
                                                </v-row>

                                                <div v-if="hasAnyMetadata" class="mt-3">
                                                    <label class="page-dialog-label">{{ $t('issue_diff') }}</label>
                                                    <div ref="metadataDiffContainer" class="pissues-diff"></div>
                                                </div>
                                            </v-expansion-panel-content>
                                        </v-expansion-panel>
                                    </v-expansion-panels>
                                </template>
                            </div>

                            <!-- Resolution -->
                            <div class="pissues-dialog-box">
                                <div class="idsd-step-title mb-3">{{ $t('issue_resolution') }}</div>
                                <div class="page-dialog-section">
                                    <label class="page-dialog-label">{{ $t('issue_notes') }}</label>
                                    <v-textarea
                                        v-model="resolutionNotes"
                                        outlined
                                        rows="2"
                                        class="page-field"
                                        :placeholder="$t('placeholder_notes')"
                                        hide-details
                                    ></v-textarea>
                                </div>

                                <div class="d-flex flex-wrap mt-3" style="gap: 8px;">
                                    <!-- Open -->
                                    <template v-if="localIssue.status === 'open'">
                                        <v-btn class="page-btn pissues-btn-success" outlined small @click="resolve('accepted')" :loading="saving">
                                            <v-icon left small>mdi-check</v-icon>{{ $t('action_accept') }}
                                        </v-btn>
                                        <v-btn class="page-btn pissues-btn-success" outlined small @click="resolve('fixed')" :loading="saving">
                                            <v-icon left small>mdi-wrench-outline</v-icon>{{ $t('action_mark_fixed') }}
                                        </v-btn>
                                        <v-btn class="page-btn page-btn-danger" outlined small @click="resolve('rejected')" :loading="saving">
                                            <v-icon left small>mdi-close</v-icon>{{ $t('action_reject') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('dismissed')" :loading="saving">
                                            <v-icon left small>mdi-minus-circle-outline</v-icon>{{ $t('action_dismiss') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('false_positive')" :loading="saving">
                                            <v-icon left small>mdi-alert-remove-outline</v-icon>{{ $t('action_false_positive') }}
                                        </v-btn>
                                    </template>

                                    <!-- Accepted -->
                                    <template v-else-if="localIssue.status === 'accepted'">
                                        <v-btn class="page-btn pissues-btn-success" outlined small @click="resolve('fixed')" :loading="saving">
                                            <v-icon left small>mdi-wrench-outline</v-icon>{{ $t('action_mark_fixed') }}
                                        </v-btn>
                                        <v-btn class="page-btn page-btn-danger" outlined small @click="resolve('rejected')" :loading="saving">
                                            <v-icon left small>mdi-close</v-icon>{{ $t('action_reject') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('dismissed')" :loading="saving">
                                            <v-icon left small>mdi-minus-circle-outline</v-icon>{{ $t('action_dismiss') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('open')" :loading="saving">
                                            <v-icon left small>mdi-refresh</v-icon>{{ $t('action_reopen') }}
                                        </v-btn>
                                    </template>

                                    <!-- Closed -->
                                    <template v-else>
                                        <div class="w-100 caption codelists-muted mb-1">{{ $t('issue_is_closed') }}</div>
                                        <v-btn class="page-btn" outlined small @click="resolve('open')" :loading="saving">
                                            <v-icon left small>mdi-refresh</v-icon>{{ $t('action_reopen') }}
                                        </v-btn>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Sidebar -->
                        <div class="pissues-dialog-box">
                            <div class="pissues-side-group">
                                <label class="page-dialog-label">{{ $t('issue_status') }}</label>
                                <issue-status-badge :status="localIssue.status" small></issue-status-badge>
                            </div>

                            <div class="pissues-side-group">
                                <label class="page-dialog-label">{{ $t('issue_severity') }}</label>
                                <v-select
                                    :value="localIssue.severity"
                                    :items="severityOptions"
                                    outlined
                                    dense
                                    hide-details
                                    clearable
                                    class="page-field"
                                    :placeholder="$t('placeholder_not_set')"
                                    :disabled="!isEditable"
                                    @change="saveField('severity', $event)"
                                ></v-select>
                            </div>

                            <div class="pissues-side-group">
                                <label class="page-dialog-label">{{ $t('issue_category') }}</label>
                                <v-select
                                    :value="localIssue.category"
                                    :items="categoryOptions"
                                    item-text="text"
                                    item-value="value"
                                    outlined
                                    dense
                                    hide-details
                                    clearable
                                    class="page-field"
                                    :placeholder="$t('placeholder_not_set')"
                                    :disabled="!isEditable"
                                    @change="saveField('category', $event)"
                                ></v-select>
                            </div>

                            <div class="pissues-activity">
                                <div v-if="localIssue.created">
                                    Created {{ formatDate(localIssue.created) }}<span v-if="localIssue.created_by_username"> by {{ localIssue.created_by_username }}</span>
                                </div>
                                <div v-if="localIssue.assigned_to_username">
                                    Assigned to {{ localIssue.assigned_to_username }}
                                </div>
                                <div v-if="localIssue.resolved">
                                    Resolved {{ formatDate(localIssue.resolved) }}<span v-if="localIssue.resolved_by_username"> by {{ localIssue.resolved_by_username }}</span>
                                </div>
                                <div v-if="localIssue.applied_on">
                                    Applied {{ formatDate(localIssue.applied_on) }}<span v-if="localIssue.applied_by_username"> by {{ localIssue.applied_by_username }}</span>
                                </div>
                                <div v-if="localIssue.source" class="mt-2">
                                    Source: <span class="text-capitalize">{{ localIssue.source }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </v-card>
        </v-dialog>
    `,
    created() {
        this._styleEl = null;
    },
    beforeDestroy() {
        if (this._styleEl && this._styleEl.parentNode) {
            this._styleEl.parentNode.removeChild(this._styleEl);
        }
        if (this.diffRoot && this.diffRoot.unmount) {
            try { this.diffRoot.unmount(); } catch (e) { /* ignore */ }
        }
    }
});
