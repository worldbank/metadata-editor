/**
 * Project Issues Component
 * 
 * Main component for managing project issues
 * Integrates issue list, detail dialog, and create dialog
 * 
 * Props:
 *   - projectId: Number - Project ID (required)
 *   - canEdit: Boolean - Whether user has edit permission (default: false)
 */
Vue.component('project-issues', {
    props: {
        projectId: {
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
            listRefreshTrigger: 0,
            openCount: null,
            closedCount: null,
            activeTab: 0,
            assessmentSubmitting: false,
            assessmentPhase: 'idle', // 'idle' | 'submitting' | 'running'
            assessmentJobUuid: null,
            assessmentJobStatus: null,
            assessmentJobError: null,
            assessmentWorkerStatus: null,
            workerStatus: null,
            fastapiOnline: null,
            readinessLoading: false,
            assessmentPollIntervalMs: 5000,
            assessmentPollMaxWaitMs: 600000, // 10 minutes
            showAssessConfirm: false,
            showAssessmentStatusDialog: false,
            assessmentStatusLoading: false,
            assessmentCancelLoading: false,
            assessmentLastCheckedAt: null,
            assessmentStatusTimer: null,
            assessmentUsage: null
        };
    },
    computed: {
        isAdmin: function () {
            return !!(CI && CI.user_info && CI.user_info.is_admin);
        },
        metadataAssessmentEnabled: function () {
            return !!(CI && CI.user_info && CI.user_info.metadata_assessment_enabled);
        },
        hasActiveAssessmentJob: function () {
            return !!(this.assessmentJobUuid && this.isRunningStatus(this.assessmentJobStatus));
        },
        showAssessButton: function () {
            if (!this.canEdit) {
                return false;
            }
            if (this.hasActiveAssessmentJob) {
                return true;
            }
            return this.metadataAssessmentEnabled;
        },
        workerIsRunning: function () {
            return this.workerStatus === 'running';
        },
        fastApiIsOnline: function () {
            return this.fastapiOnline === true;
        },
        canStartNewAssessment: function () {
            if (!this.metadataAssessmentEnabled
                || !this.workerIsRunning
                || !this.fastApiIsOnline
                || this.assessmentSubmitting) {
                return false;
            }
            if (this.assessmentUsage && !this.assessmentUsage.unlimited && this.assessmentUsage.limit > 0) {
                return this.assessmentUsage.remaining_this_month > 0;
            }
            return true;
        },
        assessmentIsQueued: function () {
            return this.assessmentPhase === 'running'
                && this.assessmentJobStatus === 'pending'
                && this.assessmentWorkerStatus
                && this.assessmentWorkerStatus !== 'running';
        },
        assessmentButtonLabel: function () {
            if (this.assessmentSubmitting && this.assessmentPhase === 'running') {
                if (this.assessmentIsQueued) {
                    return this.$t('assessment_queued_view_status');
                }
                return this.$t('assessment_running_view_status');
            }
            if (this.assessmentSubmitting && this.assessmentPhase === 'submitting') {
                return this.$t('assessment_submitting');
            }
            return this.$t('assess_metadata');
        },
        assessButtonTooltip: function () {
            if (this.assessmentSubmitting && this.assessmentPhase === 'running') {
                return this.$t('assessment_view_live_status');
            }
            if (!this.workerIsRunning) {
                return this.$t('assessment_worker_offline');
            }
            if (!this.fastApiIsOnline) {
                return this.$t('assessment_fastapi_offline');
            }
            if (this.assessmentUsage && !this.assessmentUsage.unlimited && this.assessmentUsage.limit > 0 && this.assessmentUsage.remaining_this_month <= 0) {
                return this.$t('assessment_monthly_limit_reached');
            }
            return this.$t('assessment_run');
        },
        assessConfirmWarnings: function () {
            var warnings = [];
            if (!this.fastApiIsOnline) {
                warnings.push(this.$t('assessment_fastapi_offline'));
            }
            if (!this.workerIsRunning) {
                warnings.push(this.$t('assessment_worker_offline'));
            }
            if (this.assessmentUsage && !this.assessmentUsage.unlimited && this.assessmentUsage.limit > 0) {
                warnings.push(this.$t('assessment_monthly_usage', {
                    used: this.assessmentUsage.used_this_month,
                    limit: this.assessmentUsage.limit
                }));
                if (this.assessmentUsage.remaining_this_month <= 0) {
                    warnings.push(this.$t('assessment_monthly_limit_reached'));
                }
            }
            return warnings;
        }
    },
    mounted() {
        if (this.canEdit && this.metadataAssessmentEnabled) {
            this.loadAssessmentReadiness();
        }
        this.checkAssessmentStatus();
        this.loadIssueCounts();
    },
    beforeDestroy() {
        this.stopAssessmentStatusAutoRefresh();
    },
    watch: {
        showAssessmentStatusDialog(isOpen) {
            if (isOpen) {
                this.startAssessmentStatusAutoRefresh();
            } else {
                this.stopAssessmentStatusAutoRefresh();
            }
        },
        showAssessConfirm(isOpen) {
            if (isOpen) {
                this.loadAssessmentReadiness();
            }
        }
    },
    methods: {
        isRunningStatus(status) {
            return status === 'pending' || status === 'processing';
        },
        async loadAssessmentReadiness() {
            if (!this.canEdit || !this.metadataAssessmentEnabled) {
                return;
            }
            this.readinessLoading = true;
            var baseUrl = CI && CI.base_url ? CI.base_url : '';
            try {
                var response = await axios.get(baseUrl + '/api/jobs/assessment_readiness').catch(function () { return null; });
                if (response && response.data && response.data.status === 'success') {
                    this.workerStatus = response.data.worker_running ? 'running' : 'stopped';
                    this.fastapiOnline = response.data.fastapi_online === true;
                    this.assessmentUsage = response.data.usage || null;
                } else {
                    this.workerStatus = 'unknown';
                    this.fastapiOnline = false;
                    this.assessmentUsage = null;
                }
            } catch (err) {
                console.error('Load assessment readiness:', err);
                this.workerStatus = this.workerStatus || 'unknown';
                this.fastapiOnline = false;
                this.assessmentUsage = null;
            } finally {
                this.readinessLoading = false;
            }
        },
        async checkAssessmentStatus() {
            if (!this.projectId) return;
            try {
                const url = (CI && CI.base_url ? CI.base_url : '') + '/api/issues/project/' + this.projectId + '/assessment_status';
                const response = await axios.get(url);
                if (response.data.status !== 'success' || !response.data.assessment_job) return;
                const job = response.data.assessment_job;
                if (!this.isRunningStatus(job.status)) return;
                this.assessmentJobUuid = job.uuid;
                this.assessmentJobStatus = job.status;
                this.assessmentJobError = job.error_message || null;
                this.assessmentSubmitting = true;
                this.assessmentPhase = 'running';
                const result = await this.pollJobUntilDone(job.uuid);
                if (result.status === 'completed' && result.job && result.job.result) {
                    console.log('Metadata assessment result:', result.job.result);
                    if (result.job.result.issues && result.job.result.issues.length) {
                        console.log('Issues from assessment:', result.job.result.issues);
                    }
                    EventBus.$emit('onSuccess', this.$t('assessment_complete_logged'));
                    this.refreshIssueList();
                    this.assessmentSubmitting = false;
                    this.assessmentPhase = 'idle';
                    this.assessmentJobStatus = 'completed';
                    this.assessmentJobError = null;
                    this.assessmentWorkerStatus = result.workerStatus || this.assessmentWorkerStatus;
                } else if (result.status === 'failed') {
                    const msg = (result.job && result.job.error_message) ? result.job.error_message : this.$t('assessment_failed');
                    EventBus.$emit('onFail', msg);
                    this.assessmentSubmitting = false;
                    this.assessmentPhase = 'idle';
                    this.assessmentJobStatus = 'failed';
                    this.assessmentJobError = msg;
                    this.assessmentWorkerStatus = result.workerStatus || this.assessmentWorkerStatus;
                } else if (result.status === 'timeout') {
                    EventBus.$emit('onFail', this.$t('assessment_timeout'));
                    this.assessmentSubmitting = true;
                    this.assessmentPhase = 'running';
                }
            } catch (err) {
                console.error('Check assessment status:', err);
            }
        },
        createIssue() {
            this.$router.push('/issues/create');
        },
        async loadIssueCounts() {
            try {
                const url = CI.base_url + '/api/issues/project/' + this.projectId + '/stats';
                const response = await axios.get(url);
                if (response.data.status === 'success' && response.data.stats) {
                    this.openCount = response.data.stats.open;
                    this.closedCount = response.data.stats.closed;
                }
            } catch (err) {
                console.error('Load issue counts:', err);
            }
        },
        onIssueListChanged() {
            this.listRefreshTrigger++;
            this.loadIssueCounts();
        },
        refreshIssueList() {
            this.listRefreshTrigger++;
            this.loadIssueCounts();
            // Refresh Vuex open-issues summary so field-level badges/indicators update without page reload
            if (this.$store && this.projectId) {
                this.$store.dispatch('fetchOpenIssuesSummary', { projectId: this.projectId });
            }
            // Notify field-issues components to drop local cache so they use fresh store summary
            if (typeof EventBus !== 'undefined') {
                EventBus.$emit('project-issues-refreshed', this.projectId);
            }
        },
        openAssessConfirm() {
            if (this.assessmentSubmitting && this.assessmentPhase === 'running') {
                this.openAssessmentStatusDialog();
                return;
            }
            this.showAssessConfirm = true;
        },
        onAssessButtonClick() {
            if (this.assessmentSubmitting && this.assessmentPhase === 'running') {
                this.openAssessmentStatusDialog();
                return;
            }
            this.openAssessConfirm();
        },
        async submitForReview() {
            await this.loadAssessmentReadiness();
            if (!this.canStartNewAssessment) {
                EventBus.$emit(
                    'onFail',
                    this.$t('assessment_submit_blocked')
                );
                return;
            }
            this.showAssessConfirm = false;
            if (this.assessmentSubmitting) return;
            this.assessmentSubmitting = true;
            this.assessmentPhase = 'submitting';
            this.assessmentJobError = null;
            try {
                const url = (CI && CI.base_url ? CI.base_url : '') + '/api/jobs/metadata_assessment';
                const response = await axios.post(url, { project_id: this.projectId });
                if (response.data.status !== 'success' || !response.data.uuid) {
                    throw new Error(response.data.message || this.$t('assessment_submit_failed'));
                }
                const uuid = response.data.uuid;
                this.assessmentJobUuid = uuid;
                this.assessmentJobStatus = 'pending';
                this.assessmentPhase = 'running';
                const result = await this.pollJobUntilDone(uuid);
                if (result.status === 'completed' && result.job && result.job.result) {
                    console.log('Metadata assessment result:', result.job.result);
                    if (result.job.result.issues && result.job.result.issues.length) {
                        console.log('Issues from assessment:', result.job.result.issues);
                    }
                    EventBus.$emit('onSuccess', this.$t('assessment_complete_logged'));
                    this.refreshIssueList();
                    this.assessmentSubmitting = false;
                    this.assessmentPhase = 'idle';
                    this.assessmentJobStatus = 'completed';
                    this.assessmentJobError = null;
                } else if (result.status === 'failed') {
                    const msg = (result.job && result.job.error_message) ? result.job.error_message : this.$t('assessment_failed');
                    EventBus.$emit('onFail', msg);
                    this.assessmentSubmitting = false;
                    this.assessmentPhase = 'idle';
                    this.assessmentJobStatus = 'failed';
                    this.assessmentJobError = msg;
                } else if (result.status === 'timeout') {
                    EventBus.$emit('onFail', this.$t('assessment_timeout'));
                    this.assessmentSubmitting = true;
                    this.assessmentPhase = 'running';
                }
            } catch (error) {
                console.error('Assess metadata error:', error);
                EventBus.$emit(
                    'onFail',
                    error.response && error.response.data && error.response.data.message
                        ? error.response.data.message
                        : (error.message || this.$t('assessment_failed_to_assess'))
                );
                this.assessmentSubmitting = false;
                this.assessmentPhase = 'idle';
                this.assessmentJobStatus = 'failed';
                this.assessmentJobError = error && error.message ? error.message : this.$t('assessment_failed_to_assess');
            }
        },
        pollJobUntilDone(uuid) {
            const start = Date.now();
            const poll = () => {
                if (Date.now() - start > this.assessmentPollMaxWaitMs) {
                    return Promise.resolve({ status: 'timeout' });
                }
                const url = (CI && CI.base_url ? CI.base_url : '') + '/api/jobs/' + uuid;
                return axios.get(url).then((response) => {
                    const job = response.data.job;
                    const status = job ? job.status : response.data.status;
                    const workerStatus = response.data.worker_status && response.data.worker_status.status
                        ? response.data.worker_status.status
                        : null;
                    this.assessmentJobStatus = status;
                    this.assessmentWorkerStatus = workerStatus;
                    this.assessmentLastCheckedAt = new Date().toISOString();
                    this.assessmentJobError = job && job.error_message ? job.error_message : null;
                    if (status === 'completed' || status === 'failed') {
                        return { status: status, job: job, workerStatus: workerStatus };
                    }
                    return new Promise((resolve) => {
                        setTimeout(() => poll().then(resolve), this.assessmentPollIntervalMs);
                    });
                });
            };
            return poll();
        },
        async refreshAssessmentStatus() {
            if (!this.assessmentJobUuid) return;
            if (this.assessmentStatusLoading) return;
            this.assessmentStatusLoading = true;
            try {
                const url = (CI && CI.base_url ? CI.base_url : '') + '/api/jobs/' + this.assessmentJobUuid;
                const response = await axios.get(url);
                const job = response.data.job || {};
                const status = job.status || response.data.status || this.assessmentJobStatus;
                const workerStatus = response.data.worker_status && response.data.worker_status.status
                    ? response.data.worker_status.status
                    : null;
                this.assessmentJobStatus = status;
                this.assessmentWorkerStatus = workerStatus;
                this.assessmentJobError = job.error_message || null;
                this.assessmentLastCheckedAt = new Date().toISOString();

                if (status === 'completed' || status === 'failed' || status === 'cancelled') {
                    this.assessmentSubmitting = false;
                    this.assessmentPhase = 'idle';
                } else if (this.isRunningStatus(status)) {
                    this.assessmentSubmitting = true;
                    this.assessmentPhase = 'running';
                }
            } catch (error) {
                console.error('Refresh assessment status failed:', error);
                EventBus.$emit('onFail', this.$t('assessment_refresh_failed'));
            } finally {
                this.assessmentStatusLoading = false;
            }
        },
        async openAssessmentStatusDialog() {
            if (!this.assessmentJobUuid) return;
            this.showAssessmentStatusDialog = true;
            await this.refreshAssessmentStatus();
        },
        startAssessmentStatusAutoRefresh() {
            this.stopAssessmentStatusAutoRefresh();
            this.assessmentStatusTimer = setInterval(() => {
                if (!this.showAssessmentStatusDialog || !this.assessmentJobUuid) {
                    return;
                }
                this.refreshAssessmentStatus();
            }, this.assessmentPollIntervalMs);
        },
        stopAssessmentStatusAutoRefresh() {
            if (this.assessmentStatusTimer) {
                clearInterval(this.assessmentStatusTimer);
                this.assessmentStatusTimer = null;
            }
        },
        async cancelAssessmentJob() {
            if (!this.assessmentJobUuid || this.assessmentCancelLoading) return;
            this.assessmentCancelLoading = true;
            try {
                const url = (CI && CI.base_url ? CI.base_url : '') + '/api/jobs/' + this.assessmentJobUuid + '/cancel';
                const response = await axios.post(url, {});
                if (response.data.status !== 'success') {
                    throw new Error(response.data.message || this.$t('assessment_cancel_failed'));
                }
                this.assessmentSubmitting = false;
                this.assessmentPhase = 'idle';
                this.assessmentJobStatus = 'cancelled';
                this.assessmentJobError = null;
                this.assessmentWorkerStatus = this.assessmentWorkerStatus || null;
                this.showAssessmentStatusDialog = false;
                EventBus.$emit('onSuccess', this.$t('assessment_job_cancelled'));
            } catch (error) {
                console.error('Cancel assessment job failed:', error);
                EventBus.$emit(
                    'onFail',
                    error.response && error.response.data && error.response.data.message
                        ? error.response.data.message
                        : (error.message || this.$t('assessment_cancel_failed'))
                );
            } finally {
                this.assessmentCancelLoading = false;
            }
        }
    },
    template: `
        <div class="container-fluid pt-5 mt-5 mb-5 pb-5 project-issues">
            <v-card class="page-card">
                <div class="page-card-head">
                    <div>
                        <h5 class="page-card-title">
                            <v-icon class="page-card-title-icon">mdi-alert-circle-outline</v-icon>
                            {{ $t('issues') }}
                        </h5>
                    </div>
                    <div class="page-card-actions">
                        <v-tooltip v-if="showAssessButton" bottom>
                            <template v-slot:activator="{ on, attrs }">
                                <v-btn
                                    class="page-btn"
                                    outlined
                                    small
                                    :loading="(assessmentSubmitting && assessmentPhase === 'submitting') || readinessLoading"
                                    :disabled="!hasActiveAssessmentJob && (readinessLoading || !canStartNewAssessment)"
                                    @click="onAssessButtonClick"
                                    v-bind="attrs"
                                    v-on="on"
                                >
                                    <v-progress-circular
                                        v-if="assessmentSubmitting && assessmentPhase === 'running'"
                                        indeterminate
                                        size="14"
                                        width="2"
                                        class="mr-2"
                                    ></v-progress-circular>
                                    <v-icon v-else left small>mdi-auto-fix</v-icon>
                                    {{ assessmentButtonLabel }}
                                    <v-icon v-if="assessmentSubmitting && assessmentPhase === 'running'" right small>mdi-chevron-right</v-icon>
                                </v-btn>
                            </template>
                            <span>{{ assessButtonTooltip }}</span>
                        </v-tooltip>
                        <v-btn
                            v-if="canEdit"
                            class="page-btn page-btn-primary"
                            color="primary"
                            depressed
                            small
                            @click="createIssue"
                        >
                            <v-icon left small>mdi-plus</v-icon>{{ $t('create_issue') }}
                        </v-btn>
                    </div>
                </div>

                <!-- Issue Tabs -->
                <v-tabs v-model="activeTab" class="pissues-tabs" height="44">
                    <v-tab>
                        {{ $t('open') }}
                        <span v-if="openCount !== null" class="page-group-count ml-2">{{ openCount }}</span>
                    </v-tab>
                    <v-tab>
                        {{ $t('closed') }}
                        <span v-if="closedCount !== null" class="page-group-count ml-2">{{ closedCount }}</span>
                    </v-tab>
                </v-tabs>

                <v-tabs-items v-model="activeTab" class="pissues-tab-items">
                    <v-tab-item>
                        <issue-list
                            :project-id="projectId"
                            :can-edit="canEdit"
                            :refresh-trigger="listRefreshTrigger"
                            status-scope="open"
                            @changed="onIssueListChanged"
                        ></issue-list>
                    </v-tab-item>
                    <v-tab-item>
                        <issue-list
                            :project-id="projectId"
                            :can-edit="canEdit"
                            :refresh-trigger="listRefreshTrigger"
                            status-scope="closed"
                            @changed="onIssueListChanged"
                        ></issue-list>
                    </v-tab-item>
                </v-tabs-items>
            </v-card>

            <!-- Assess metadata confirm dialog -->
            <v-dialog v-model="showAssessConfirm" max-width="480" persistent content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h3 class="page-dialog-title">{{ $t('assess_metadata') }}</h3>
                        <v-btn icon small class="page-dialog-close" :disabled="readinessLoading" @click="showAssessConfirm = false">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <p class="mb-0">{{ $t('assessment_description') }}</p>
                        <p class="page-dialog-help mt-3 mb-0">{{ $t('assessment_async_note') }}</p>
                        <div
                            v-for="(warning, idx) in assessConfirmWarnings"
                            :key="'assess-warn-' + idx"
                            class="page-dialog-note is-warning"
                        >
                            {{ warning }}
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <v-btn class="page-btn" outlined small @click="showAssessConfirm = false">{{ $t('action_cancel') }}</v-btn>
                        <v-btn
                            class="page-btn page-btn-primary"
                            color="primary"
                            depressed
                            small
                            :disabled="!canStartNewAssessment || readinessLoading"
                            :loading="readinessLoading"
                            @click="submitForReview"
                        >
                            {{ $t('assess_metadata') }}
                        </v-btn>
                    </div>
                </v-card>
            </v-dialog>

            <v-dialog v-model="showAssessmentStatusDialog" max-width="600" content-class="page-dialog">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h3 class="page-dialog-title">{{ $t('assessment_status_title') }}</h3>
                        <v-btn icon small class="page-dialog-close" @click="showAssessmentStatusDialog = false">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>
                    <div class="page-dialog-body">
                        <div class="pissues-meta-row"><strong>{{ $t('assessment_job_uuid') }}:</strong> <span class="schemas-mono">{{ assessmentJobUuid || $t('assessment_na') }}</span></div>
                        <div class="pissues-meta-row"><strong>{{ $t('issue_status') }}:</strong> {{ assessmentJobStatus || $t('assessment_unknown') }}</div>
                        <div class="pissues-meta-row"><strong>{{ $t('assessment_worker') }}:</strong> {{ assessmentWorkerStatus || $t('assessment_unknown') }}</div>
                        <div
                            v-if="isRunningStatus(assessmentJobStatus) && assessmentWorkerStatus && assessmentWorkerStatus !== 'running'"
                            class="page-dialog-note is-warning"
                        >
                            {{ $t('assessment_worker_warning') }}
                        </div>
                        <div v-if="assessmentLastCheckedAt" class="pissues-meta-row mt-2"><strong>{{ $t('assessment_last_checked') }}:</strong> {{ assessmentLastCheckedAt }}</div>
                        <div v-if="assessmentJobError" class="page-dialog-note is-error">
                            <strong>{{ $t('assessment_error_label') }}:</strong> {{ assessmentJobError }}
                        </div>
                    </div>
                    <div class="page-dialog-actions">
                        <span class="page-dialog-actions-start caption codelists-muted">
                            {{ $t('assessment_auto_refresh', { seconds: Math.round(assessmentPollIntervalMs / 1000) }) }}
                        </span>
                        <v-btn
                            v-if="isRunningStatus(assessmentJobStatus)"
                            class="page-btn fm-btn-danger"
                            depressed
                            small
                            :loading="assessmentCancelLoading"
                            @click="cancelAssessmentJob"
                        >
                            {{ $t('assessment_cancel') }}
                        </v-btn>
                        <v-btn class="page-btn" outlined small @click="showAssessmentStatusDialog = false">{{ $t('action_close') }}</v-btn>
                    </div>
                </v-card>
            </v-dialog>
        </div>
    `
});
