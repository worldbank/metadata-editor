/**
 * Issue Detail View Component
 *
 * Full-page view of a single issue using the two-column layout from the project editor dialog.
 * Main (md=8): title, description, field reference (collapsible), resolution
 * Sidebar (md=4): status badge, severity, category, project, activity
 *
 * Auto-saves title, description, severity, category on change.
 * Resolution notes + status action buttons mirror the dialog component.
 *
 * Props:
 *   - issueId: Number (required) - Issue ID to load
 *
 * Used on: issues/edit/{id} page
 */
Vue.component('issue-detail-view', {
    props: {
        issueId: {
            type: Number,
            required: true
        },
        canEdit: {
            type: Boolean,
            default: false
        }
    },
    data() {
        return {
            localIssue: null,
            loading: true,
            saving: false,
            loadError: null,
            feedback: null,
            resolutionNotes: '',
            advancedPanel: undefined,
            diffRoot: null,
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
        baseUrl() {
            return (typeof CI !== 'undefined' && CI.site_url ? CI.site_url : '').replace(/\/?$/, '');
        },
        apiBase() {
            return this.baseUrl + '/api/issues';
        },
        issuesListUrl() {
            return this.baseUrl + '/issues';
        },
        projectUrl() {
            if (!this.localIssue || !this.localIssue.project_id) return '#';
            return this.baseUrl + '/editor/edit/' + this.localIssue.project_id;
        },
        isEditable() {
            return this.canEdit && this.localIssue &&
                (this.localIssue.status === 'open' || this.localIssue.status === 'accepted');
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
        }
    },
    watch: {
        issueId: {
            immediate: true,
            handler(id) { if (id) this.fetchIssue(); }
        },
        advancedPanel(val) {
            if (val !== undefined) {
                this.$nextTick(() => {
                    setTimeout(() => this.$nextTick(() => this.renderMetadataDiff()), 200);
                });
            }
        }
    },
    beforeDestroy() {
        if (this.diffRoot && this.diffRoot.unmount) {
            try { this.diffRoot.unmount(); } catch (e) {}
            this.diffRoot = null;
        }
    },
    methods: {
        getCategoryLabel(code) {
            const opt = this.categoryOptions.find(o => o.value === code);
            return opt ? opt.text : (code || '');
        },
        showAlert(message, type) {
            this.feedback = { text: message, error: type === 'error' };
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit(type === 'error' ? 'onFail' : 'onSuccess', message);
            }
        },
        fetchIssue() {
            this.loading = true;
            this.loadError = null;
            this.localIssue = null;
            axios.get(this.apiBase + '/' + this.issueId)
                .then(res => {
                    if (res.data && res.data.status === 'success' && res.data.issue) {
                        this.localIssue = res.data.issue;
                        this.$nextTick(() => this.renderMetadataDiff());
                    } else {
                        this.loadError = (res.data && res.data.message) || this.$t('error_load_issue');
                    }
                })
                .catch(err => {
                    this.loadError = (err.response && err.response.status === 404)
                        ? this.$t('error_issue_not_found')
                        : ((err.response && err.response.data && err.response.data.message) || err.message || this.$t('error_load_issue'));
                })
                .finally(() => { this.loading = false; });
        },
        async saveField(field, value) {
            if (!this.canEdit || !this.localIssue) return;
            try {
                const payload = {};
                payload[field] = value;
                const res = await axios.put(this.apiBase + '/' + this.localIssue.id, payload);
                if (res.data && res.data.status === 'success') {
                    Vue.set(this.localIssue, field, value);
                    this.showAlert('Saved', 'success');
                } else {
                    throw new Error((res.data && res.data.message) || this.$t('error_save_issue'));
                }
            } catch (err) {
                this.showAlert(
                    (err.response && err.response.data && err.response.data.message) || err.message || this.$t('error_save_issue'),
                    'error'
                );
            }
        },
        async resolve(newStatus) {
            if (!this.canEdit || !this.localIssue) return;
            this.saving = true;
            try {
                if (this.resolutionNotes.trim()) {
                    await axios.put(this.apiBase + '/' + this.localIssue.id, { notes: this.resolutionNotes });
                    Vue.set(this.localIssue, 'notes', this.resolutionNotes);
                }
                const res = await axios.post(this.baseUrl + '/api/issues/status/' + this.localIssue.id, { status: newStatus });
                if (res.data && res.data.status === 'success') {
                    if (res.data.issue) {
                        this.localIssue = res.data.issue;
                    } else {
                        Vue.set(this.localIssue, 'status', newStatus);
                    }
                    this.resolutionNotes = '';
                    this.showAlert(this.$t('issue_updated'), 'success');
                } else {
                    throw new Error((res.data && res.data.message) || this.$t('error_update_status'));
                }
            } catch (err) {
                this.showAlert(
                    (err.response && err.response.data && err.response.data.message) || err.message || this.$t('error_update_issue'),
                    'error'
                );
            } finally {
                this.saving = false;
            }
        },
        formatDate(timestamp) {
            if (!timestamp) return '-';
            return typeof moment !== 'undefined'
                ? moment.unix(timestamp).format('MMM D, YYYY')
                : new Date(timestamp * 1000).toLocaleString();
        },
        formatMetadata(metadata) {
            if (metadata == null || metadata === '') return '';
            if (typeof metadata === 'string') return metadata;
            if (typeof metadata === 'object') {
                const fieldPath = this.localIssue && this.localIssue.field_path;
                if (fieldPath && !Array.isArray(metadata) && Object.prototype.hasOwnProperty.call(metadata, fieldPath)) {
                    const val = metadata[fieldPath];
                    if (val == null) return '';
                    if (typeof val === 'object') return JSON.stringify(val, null, 2);
                    return String(val);
                }
                return JSON.stringify(metadata, null, 2);
            }
            return String(metadata);
        },
        parseMetadataForDiff(val) {
            if (val == null) return null;
            const fieldPath = this.localIssue && this.localIssue.field_path;
            let value = val;
            if (fieldPath && typeof val === 'object' && !Array.isArray(val) &&
                Object.prototype.hasOwnProperty.call(val, fieldPath)) {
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
            if (!container || !document.contains(container)) return;
            if (typeof JsonDiffKit === 'undefined') return;
            const current = this.parseMetadataForDiff(this.localIssue.current_metadata);
            const suggested = this.parseMetadataForDiff(this.localIssue.suggested_metadata);
            const before = current !== null ? current : {};
            const after = suggested !== null ? suggested : {};
            try {
                if (this.diffRoot) {
                    try { this.diffRoot.unmount(); } catch (e) {}
                    this.diffRoot = null;
                }
                container.innerHTML = '';
                const differ = new JsonDiffKit.Differ({
                    detectCircular: true, showModifications: true, arrayDiffMethod: 'lcs'
                });
                const diff = differ.diff(before, after);
                const viewer = new JsonDiffKit.Viewer({
                    diff, indent: 2, lineNumbers: true, highlightInlineDiff: true,
                    inlineDiffOptions: { mode: 'word', wordSeparator: ' ' }, syntaxHighlight: true
                });
                this.diffRoot = JsonDiffKit.ReactDOM.createRoot(container);
                this.diffRoot.render(JsonDiffKit.React.createElement(viewer.render));
            } catch (err) {
                console.error('Metadata diff render error:', err);
            }
        },
        formatStatus(status) {
            const key = 'status_' + status;
            return this.$te(key) ? this.$t(key) : (status || '').replace(/_/g, ' ');
        },
        statusBadgeClass(status) {
            if (status === 'fixed') return 'is-default';
            if (status === 'open' || status === 'accepted') return 'is-info';
            if (status === 'rejected') return 'is-error';
            if (status === 'false_positive') return 'is-draft';
            return '';
        },
        getSeverityColor(severity) {
            const colors = { low: 'blue', medium: 'orange', high: 'deep-orange', critical: 'red' };
            return colors[severity] || 'grey';
        },
        getStatusColor(status) {
            const colors = {
                open: 'primary', accepted: 'blue', fixed: 'success',
                rejected: 'error', dismissed: 'grey', false_positive: 'warning'
            };
            return colors[status] || 'grey';
        }
    },
    template: `
        <div>
            <a :href="issuesListUrl" class="members-back">
                <v-icon small>mdi-arrow-left</v-icon>{{ $t('back_to_issues') }}
            </a>

            <div v-if="loading" class="page-card page-empty-state">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
            </div>

            <div v-else-if="loadError" class="page-card page-empty-state">
                <v-icon size="40">mdi-alert-circle-outline</v-icon>
                <div>{{ loadError }}</div>
                <v-btn :href="issuesListUrl" class="page-btn" small outlined>{{ $t('back_to_issues') }}</v-btn>
            </div>

            <template v-else-if="localIssue">
                <div class="projects-head">
                    <h1 class="projects-title d-flex align-center flex-wrap" style="gap: 8px;" dir="auto">
                        <span class="codelists-mono projects-not-shared">#{{ localIssue.id }}</span>
                        <span>{{ localIssue.title || '(no title)' }}</span>
                        <span class="templates-badge" :class="statusBadgeClass(localIssue.status)">{{ formatStatus(localIssue.status) }}</span>
                    </h1>
                    <div class="projects-head-actions">
                        <v-btn
                            v-if="localIssue.project_id"
                            :href="projectUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="page-btn"
                            outlined
                            small
                        >
                            <v-icon small left>mdi-open-in-new</v-icon>{{ $t('issue_project') }}
                        </v-btn>
                    </div>
                </div>

                <div v-if="feedback" class="schemas-note mb-4 d-flex align-center" :class="feedback.error ? 'is-error' : 'is-info'" style="gap: 8px;" role="status">
                    <v-icon small>{{ feedback.error ? 'mdi-alert-circle-outline' : 'mdi-check-circle-outline' }}</v-icon>
                    <span class="flex-grow-1">{{ feedback.text }}</span>
                    <v-btn icon x-small @click="feedback = null" :aria-label="$t('clear')">
                        <v-icon small>mdi-close</v-icon>
                    </v-btn>
                </div>

                <div class="schemas-detail-grid">
                    <div>
                        <v-card class="page-card schemas-section mb-4">
                            <div class="page-card-head">
                                <h2 class="page-card-title">{{ $t('issue_description') }}</h2>
                            </div>
                            <div class="schemas-section-body">
                                <div class="body-2" style="white-space: pre-wrap;" dir="auto">{{ localIssue.description || '–' }}</div>

                                <template v-if="localIssue.field_path || hasAnyMetadata">
                                    <v-divider class="my-4"></v-divider>
                                    <v-expansion-panels v-model="advancedPanel" flat>
                                        <v-expansion-panel style="border: 1px solid #e5e7ef; border-radius: 8px;">
                                            <v-expansion-panel-header>
                                                <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                                                    <v-icon small>mdi-code-tags</v-icon>
                                                    <span class="text-subtitle-2">{{ $t('issue_field_reference') }}</span>
                                                    <code v-if="localIssue.field_path" class="schemas-code">{{ localIssue.field_path }}</code>
                                                </div>
                                            </v-expansion-panel-header>
                                            <v-expansion-panel-content>
                                                <v-row v-if="hasAnyMetadata" class="mt-1">
                                                    <v-col cols="12" md="6">
                                                        <div class="text-subtitle-2 mb-2">
                                                            <v-icon left small>mdi-file-document-outline</v-icon>
                                                            {{ $t('issue_current_value') }}
                                                        </div>
                                                        <pre style="background-color:#f6f7fb;border:1px solid #e5e7ef;padding:10px;border-radius:6px;overflow:auto;font-size:12px;line-height:1.5;max-height:220px;white-space:pre-wrap;word-wrap:break-word;">{{ formatMetadata(localIssue.current_metadata) }}</pre>
                                                    </v-col>
                                                    <v-col cols="12" md="6">
                                                        <div class="text-subtitle-2 mb-2 d-flex align-center" style="gap: 6px;">
                                                            <v-icon small color="primary">mdi-file-document-edit-outline</v-icon>
                                                            <span>{{ $t('issue_suggested_value') }}</span>
                                                            <span v-if="localIssue.applied" class="templates-badge is-default">{{ $t('issue_applied') }}</span>
                                                        </div>
                                                        <pre style="background-color:#f6f7fb;border:1px solid #e5e7ef;padding:10px;border-radius:6px;overflow:auto;font-size:12px;line-height:1.5;max-height:220px;white-space:pre-wrap;word-wrap:break-word;">{{ formatMetadata(localIssue.suggested_metadata) }}</pre>
                                                    </v-col>
                                                </v-row>

                                                <v-row v-if="hasAnyMetadata" class="mt-3">
                                                    <v-col cols="12">
                                                        <div class="text-subtitle-2 mb-2">
                                                            <v-icon left small>mdi-compare</v-icon>
                                                            {{ $t('issue_diff') }}
                                                        </div>
                                                        <div ref="metadataDiffContainer" style="min-height:100px;max-height:350px;overflow:auto;background-color:#fafafa;border:1px solid #e5e7ef;border-radius:6px;padding:8px;"></div>
                                                    </v-col>
                                                </v-row>
                                            </v-expansion-panel-content>
                                        </v-expansion-panel>
                                    </v-expansion-panels>
                                </template>
                            </div>
                        </v-card>

                        <v-card class="page-card schemas-section">
                            <div class="page-card-head">
                                <h2 class="page-card-title">{{ $t('issue_resolution') }}</h2>
                            </div>
                            <div class="schemas-section-body">
                                <div v-if="localIssue.notes" class="schemas-note is-info mb-4" style="white-space: pre-wrap;" dir="auto">{{ localIssue.notes }}</div>

                                <template v-if="isEditable">
                                    <label class="page-dialog-label">{{ $t('issue_notes') }}</label>
                                    <v-textarea
                                        v-model="resolutionNotes"
                                        outlined
                                        rows="2"
                                        :placeholder="$t('placeholder_notes')"
                                        hide-details
                                        class="mb-4"
                                    ></v-textarea>

                                    <div v-if="localIssue.status === 'open'" class="d-flex flex-wrap" style="gap: 8px;">
                                        <v-btn class="page-btn" outlined small color="success" @click="resolve('accepted')" :loading="saving">
                                            <v-icon left small>mdi-check</v-icon>{{ $t('action_accept') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small color="success" @click="resolve('fixed')" :loading="saving">
                                            <v-icon left small>mdi-wrench</v-icon>{{ $t('action_mark_fixed') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small color="error" @click="resolve('rejected')" :loading="saving">
                                            <v-icon left small>mdi-close</v-icon>{{ $t('action_reject') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('dismissed')" :loading="saving">
                                            <v-icon left small>mdi-minus-circle-outline</v-icon>{{ $t('action_dismiss') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('false_positive')" :loading="saving">
                                            <v-icon left small>mdi-alert-remove-outline</v-icon>{{ $t('action_false_positive') }}
                                        </v-btn>
                                    </div>

                                    <div v-else-if="localIssue.status === 'accepted'" class="d-flex flex-wrap" style="gap: 8px;">
                                        <v-btn class="page-btn" outlined small color="success" @click="resolve('fixed')" :loading="saving">
                                            <v-icon left small>mdi-wrench</v-icon>{{ $t('action_mark_fixed') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small color="error" @click="resolve('rejected')" :loading="saving">
                                            <v-icon left small>mdi-close</v-icon>{{ $t('action_reject') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('dismissed')" :loading="saving">
                                            <v-icon left small>mdi-minus-circle-outline</v-icon>{{ $t('action_dismiss') }}
                                        </v-btn>
                                        <v-btn class="page-btn" outlined small @click="resolve('open')" :loading="saving">
                                            <v-icon left small>mdi-refresh</v-icon>{{ $t('action_reopen') }}
                                        </v-btn>
                                    </div>
                                </template>

                                <template v-else-if="localIssue.status !== 'open' && localIssue.status !== 'accepted'">
                                    <div class="text-caption grey--text mb-3">{{ $t('issue_is_closed') }}</div>
                                    <v-btn v-if="canEdit" class="page-btn" outlined small @click="resolve('open')" :loading="saving">
                                        <v-icon left small>mdi-refresh</v-icon>{{ $t('action_reopen') }}
                                    </v-btn>
                                </template>

                                <div v-else class="text-caption grey--text">
                                    {{ formatStatus(localIssue.status) }}
                                </div>
                            </div>
                        </v-card>
                    </div>

                    <div>
                        <v-card class="page-card schemas-section">
                            <div class="page-card-head">
                                <h2 class="page-card-title">{{ $t('issue_detail') }}</h2>
                            </div>
                            <div class="schemas-section-body">
                                <div class="text-caption grey--text mb-1">{{ $t('issue_status') }}</div>
                                <div class="mb-4">
                                    <span class="templates-badge" :class="statusBadgeClass(localIssue.status)">{{ formatStatus(localIssue.status) }}</span>
                                </div>

                                <div class="text-caption grey--text mb-1">{{ $t('issue_severity') }}</div>
                                <div class="mb-4">
                                    <v-select
                                        :value="localIssue.severity"
                                        :items="severityOptions"
                                        outlined dense hide-details clearable
                                        :placeholder="$t('placeholder_not_set')"
                                        :disabled="!isEditable"
                                        @change="saveField('severity', $event)"
                                    ></v-select>
                                </div>

                                <div class="text-caption grey--text mb-1">{{ $t('issue_category') }}</div>
                                <div class="mb-4">
                                    <v-select
                                        :value="localIssue.category"
                                        :items="categoryOptions"
                                        item-text="text"
                                        item-value="value"
                                        outlined dense hide-details clearable
                                        :placeholder="$t('placeholder_not_set')"
                                        :disabled="!isEditable"
                                        @change="saveField('category', $event)"
                                    ></v-select>
                                </div>

                                <div class="text-caption grey--text mb-1">{{ $t('issue_project') }}</div>
                                <div class="mb-4">
                                    <a :href="projectUrl" target="_blank" rel="noopener noreferrer" class="projects-link d-inline-flex align-center" style="gap: 4px;" dir="auto">
                                        <v-icon x-small>mdi-open-in-new</v-icon>
                                        <span>{{ localIssue.project_title || ('Project ' + localIssue.project_id) }}</span>
                                    </a>
                                </div>

                                <v-divider class="my-3"></v-divider>

                                <div class="text-caption grey--text">
                                    <div v-if="localIssue.created" class="mb-1">
                                        {{ $t('activity_created') }} {{ formatDate(localIssue.created) }}<span v-if="localIssue.created_by_username"> &middot; {{ localIssue.created_by_username }}</span>
                                    </div>
                                    <div v-if="localIssue.assigned_to_username" class="mb-1">
                                        {{ String($t('activity_assigned_to')).replace(':user', localIssue.assigned_to_username) }}
                                    </div>
                                    <div v-if="localIssue.resolved" class="mb-1">
                                        {{ String($t('activity_resolved')).replace(':date', formatDate(localIssue.resolved)).replace(':user', localIssue.resolved_by_username || '–') }}
                                    </div>
                                    <div v-if="localIssue.applied_on" class="mb-1">
                                        {{ String($t('activity_applied')).replace(':date', formatDate(localIssue.applied_on)).replace(':user', localIssue.applied_by_username || '–') }}
                                    </div>
                                    <div v-if="localIssue.source" class="mt-2">
                                        {{ $t('issue_source') }}: <span class="text-capitalize">{{ localIssue.source }}</span>
                                    </div>
                                </div>
                            </div>
                        </v-card>
                    </div>
                </div>
            </template>
        </div>
    `
});
