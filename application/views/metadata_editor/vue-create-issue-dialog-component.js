/**
 * Create Issue Dialog Component
 * 
 * Modal dialog for creating new issues manually
 * 
 * Props:
 *   - value: Boolean - v-model for dialog visibility
 *   - projectId: Number - Project ID (required)
 *   - initialFieldPath: String - Optional field path to pre-fill when opened from field context
 * 
 * Events:
 *   - input: v-model update
 *   - issue-created: Emitted after issue is created
 */
Vue.component('create-issue-dialog', {
    props: {
        value: {
            type: Boolean,
            default: false
        },
        projectId: {
            type: Number,
            required: true
        },
        initialFieldPath: {
            type: String,
            default: ''
        }
    },
    data() {
        return {
            loading: false,
            isMaximized: false,
            newIssue: {
                project_id: null,
                title: '',
                description: '',
                category: '',
                field_path: '',
                severity: 'medium',
                current_metadata: {},
                suggested_metadata: {},
                source: 'manual'
            },
            currentMetadataText: '',
            suggestedMetadataText: '',
            errors: {},
            categoryOptions: [
                { text: this.$t('category_typo_wording'), value: 'typo_wording' },
                { text: this.$t('category_inconsistency'), value: 'inconsistency' },
                { text: this.$t('category_missing_data'), value: 'missing_data' },
                { text: this.$t('category_format_issue'), value: 'format_issue' },
                { text: this.$t('category_completeness'), value: 'completeness' },
                { text: this.$t('category_other'), value: 'other' }
            ],
            severityOptions: [
                { text: this.$t('severity_low'), value: 'low' },
                { text: this.$t('severity_medium'), value: 'medium' },
                { text: this.$t('severity_high'), value: 'high' },
                { text: this.$t('severity_critical'), value: 'critical' }
            ]
        };
    },
    computed: {
        dialogVisible: {
            get() {
                return this.value;
            },
            set(val) {
                this.$emit('input', val);
            }
        },
        isValid() {
            return this.newIssue.title && this.newIssue.title.trim().length > 0 &&
                   this.newIssue.description && this.newIssue.description.trim().length > 0;
        }
    },
    watch: {
        value(newVal) {
            if (newVal) {
                this.resetForm();
                this.newIssue.project_id = this.projectId;
                if (this.initialFieldPath) {
                    this.newIssue.field_path = this.initialFieldPath;
                    this.prepopulateCurrentMetadata();
                }
            } else {
                this.isMaximized = false;
            }
        },
        currentMetadataText(val) {
            this.parseMetadataText('current', val);
        },
        suggestedMetadataText(val) {
            this.parseMetadataText('suggested', val);
        }
    },
    methods: {
        prepopulateCurrentMetadata() {
            if (!this.initialFieldPath || !this.$store || !this.$store.state.formData) return;
            var formData = this.$store.state.formData;
            var value = this.getNestedValue(formData, this.initialFieldPath);
            if (value !== undefined && value !== null) {
                this.newIssue.current_metadata = {};
                this.newIssue.current_metadata[this.initialFieldPath] = value;
                this.currentMetadataText = (typeof value === 'object' && value !== null)
                    ? JSON.stringify(value, null, 2)
                    : String(value);
            }
        },
        getNestedValue(obj, path) {
            if (!obj || !path) return undefined;
            var keys = path.split('.');
            var current = obj;
            for (var i = 0; i < keys.length; i++) {
                if (current == null || typeof current !== 'object') return undefined;
                current = current[keys[i]];
            }
            return current;
        },
        parseMetadataText(type, text) {
            if (!text || text.trim() === '') {
                if (type === 'current') {
                    this.newIssue.current_metadata = {};
                } else {
                    this.newIssue.suggested_metadata = {};
                }
                return;
            }

            try {
                const parsed = JSON.parse(text);
                if (type === 'current') {
                    this.newIssue.current_metadata = this.newIssue.field_path
                        ? { [this.newIssue.field_path]: parsed }
                        : parsed;
                } else {
                    this.newIssue.suggested_metadata = parsed;
                }
                this.errors[type + '_metadata'] = null;
            } catch (e) {
                // If not JSON, treat as simple key-value
                if (this.newIssue.field_path) {
                    const obj = {};
                    obj[this.newIssue.field_path] = text;
                    if (type === 'current') {
                        this.newIssue.current_metadata = obj;
                    } else {
                        this.newIssue.suggested_metadata = obj;
                    }
                    this.errors[type + '_metadata'] = null;
                } else {
                    this.errors[type + '_metadata'] = this.$t('error_invalid_json');
                }
            }
        },
        resetForm() {
            this.newIssue = {
                project_id: this.projectId,
                title: '',
                description: '',
                category: '',
                field_path: '',
                severity: 'medium',
                current_metadata: {},
                suggested_metadata: {},
                source: 'manual'
            };
            this.currentMetadataText = '';
            this.suggestedMetadataText = '';
            this.errors = {};
        },
        showToast(message, type) {
            if (this.$root.$refs && this.$root.$refs.toast && typeof this.$root.$refs.toast.showAlert === 'function') {
                this.$root.$refs.toast.showAlert(message, type);
            }
        },
        async createIssue() {
            if (!this.isValid) {
                this.showToast(this.$t('validation_required_fields'), 'warning');
                return;
            }

            this.loading = true;
            try {
                const url = CI.base_url + '/api/issues';
                const response = await axios.post(url, this.newIssue);

                if (response.data.status === 'success') {
                    this.showToast(this.$t('issue_created'), 'success');
                    this.$emit('issue-created', response.data.issue);
                    this.dialogVisible = false;
                    this.resetForm();
                } else {
                    throw new Error(response.data.message || this.$t('error_create_issue'));
                }
            } catch (error) {
                console.error('Error creating issue:', error);
                this.showToast(
                    error.response?.data?.message || error.message || this.$t('error_create_issue'),
                    'error'
                );
            } finally {
                this.loading = false;
            }
        },
        useSimpleFormat() {
            // Pretty-print current value if it is valid JSON (e.g. object/array); leave plain values unchanged.
            if (this.currentMetadataText && this.currentMetadataText.trim()) {
                try {
                    const parsed = JSON.parse(this.currentMetadataText);
                    this.currentMetadataText = JSON.stringify(parsed, null, 2);
                } catch (e) {
                    // Not JSON – leave as-is (plain value)
                }
            }
        },
        close() {
            this.dialogVisible = false;
        }
    },
    template: `
        <v-dialog
            v-model="dialogVisible"
            :max-width="isMaximized ? undefined : '900px'"
            :fullscreen="isMaximized"
            persistent
            transition="dialog-transition"
            content-class="page-dialog create-issue-dialog"
        >
            <v-card class="page-card d-flex flex-column" :class="{ 'fill-height': isMaximized }">
                <div class="page-dialog-head flex-shrink-0">
                    <h3 class="page-dialog-title">{{ $t('create_issue') }}</h3>
                    <v-btn icon small @click="isMaximized = !isMaximized" :title="isMaximized ? $t('action_restore') : $t('action_maximize')">
                        <v-icon small>{{ isMaximized ? 'mdi-window-restore' : 'mdi-window-maximize' }}</v-icon>
                    </v-btn>
                    <v-btn icon small class="page-dialog-close" @click="close">
                        <v-icon small>mdi-close</v-icon>
                    </v-btn>
                </div>

                <div class="page-dialog-body flex-grow-1 overflow-auto" style="min-height: 320px;">
                    <div class="page-dialog-section">
                        <label class="page-dialog-label">{{ $t('issue_title') }} <span class="error--text">*</span></label>
                        <v-text-field
                            v-model="newIssue.title"
                            outlined
                            dense
                            class="page-field"
                            :placeholder="$t('placeholder_issue_title')"
                            hide-details="auto"
                            counter="255"
                        ></v-text-field>
                    </div>

                    <div class="page-dialog-section">
                        <label class="page-dialog-label">{{ $t('issue_description') }} <span class="error--text">*</span></label>
                        <v-textarea
                            v-model="newIssue.description"
                            outlined
                            rows="3"
                            class="page-field"
                            :placeholder="$t('placeholder_issue_description')"
                            hide-details="auto"
                        ></v-textarea>
                    </div>

                    <v-row dense class="page-dialog-section">
                        <v-col cols="12" md="6">
                            <label class="page-dialog-label">{{ $t('issue_category') }}</label>
                            <v-select
                                v-model="newIssue.category"
                                :items="categoryOptions"
                                item-text="text"
                                item-value="value"
                                outlined
                                dense
                                class="page-field"
                                :placeholder="$t('placeholder_issue_category')"
                                hide-details="auto"
                                clearable
                            ></v-select>
                        </v-col>
                        <v-col cols="12" md="6">
                            <label class="page-dialog-label">{{ $t('issue_severity') }}</label>
                            <v-select
                                v-model="newIssue.severity"
                                :items="severityOptions"
                                outlined
                                dense
                                class="page-field"
                                hide-details="auto"
                            ></v-select>
                        </v-col>
                    </v-row>

                    <div class="page-dialog-section">
                        <label class="page-dialog-label">{{ $t('issue_field_path') }}</label>
                        <v-text-field
                            v-model="newIssue.field_path"
                            outlined
                            dense
                            class="page-field"
                            :placeholder="$t('placeholder_issue_field_path')"
                            hint="Identifies the specific metadata field this issue refers to"
                            persistent-hint
                        ></v-text-field>
                    </div>

                    <v-row v-if="newIssue.field_path" dense class="page-dialog-section">
                        <v-col cols="12" md="6">
                            <label class="page-dialog-label">{{ $t('issue_current_value') }}</label>
                            <v-textarea
                                v-model="currentMetadataText"
                                outlined
                                rows="4"
                                class="page-field"
                                :placeholder="$t('placeholder_issue_current')"
                                hide-details="auto"
                                :error-messages="errors.current_metadata"
                            ></v-textarea>
                        </v-col>
                        <v-col cols="12" md="6">
                            <label class="page-dialog-label">{{ $t('issue_suggested_value') }}</label>
                            <v-textarea
                                v-model="suggestedMetadataText"
                                outlined
                                rows="4"
                                class="page-field"
                                :placeholder="$t('placeholder_issue_suggested')"
                                hide-details="auto"
                                :error-messages="errors.suggested_metadata"
                            ></v-textarea>
                        </v-col>
                    </v-row>
                </div>

                <div class="page-dialog-actions flex-shrink-0">
                    <v-btn class="page-btn" outlined small @click="close">{{ $t('action_cancel') }}</v-btn>
                    <v-btn
                        class="page-btn page-btn-primary"
                        color="primary"
                        depressed
                        small
                        @click="createIssue"
                        :loading="loading"
                        :disabled="!isValid"
                    >
                        <v-icon left small>mdi-plus</v-icon>{{ $t('action_create_issue') }}
                    </v-btn>
                </div>
            </v-card>
        </v-dialog>
    `
});
