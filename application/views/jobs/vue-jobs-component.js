Vue.component('vue-jobs-component', {
    data: function () {
        return {
            jobs: [],
            job_types: [],
            users: [],
            queue_stats: null,
            worker_status: null,
            stale_count: 0,
            stale_config: null,
            loading: false,
            loaded_once: false,
            loading_detail: false,
            loading_summary: false,
            error_message: '',
            notice_message: '',
            page: 1,
            per_page: 25,
            total: 0,
            view_tab: 'active',
            filters: {
                status: null,
                job_type: null,
                user_id: null,
                stale_only: false,
                created_from: '',
                created_to: ''
            },
            date_menu: false,
            assessment_usage: null,
            selected_job: null,
            detail_dialog: false,
            copied_uuid: false,
            copy_timer: null,
            poll_timer: null,
            selected_uuids: [],
            action_loading: false
        };
    },

    mounted: function () {
        var highlightUuid = this.getHighlightUuid();
        this.loadJobTypes();
        this.loadSummary();
        if (this.isAdmin) {
            this.loadUsers();
        }
        this.loadJobs();
        if (highlightUuid) {
            this.openJobDetail(highlightUuid);
        }
        this.startPolling();
    },

    beforeDestroy: function () {
        this.stopPolling();
        if (this.copy_timer) {
            clearTimeout(this.copy_timer);
            this.copy_timer = null;
        }
    },

    computed: {
        isAdmin: function () {
            return Boolean(CI && CI.user_info && CI.user_info.is_admin === true);
        },

        pageTitle: function () {
            return this.isAdmin
                ? this.tr('background_jobs', 'Background jobs')
                : this.tr('my_jobs', 'My jobs');
        },

        apiBase: function () {
            return (CI.site_url || '').replace(/\/?$/, '/') + 'api/jobs';
        },

        isActiveTab: function () {
            return this.view_tab === 'active';
        },

        activeCount: function () {
            if (!this.queue_stats) {
                return null;
            }
            return (Number(this.queue_stats.pending) || 0)
                + (Number(this.queue_stats.held) || 0)
                + (Number(this.queue_stats.processing) || 0);
        },

        historyCount: function () {
            if (!this.queue_stats) {
                return null;
            }
            return (Number(this.queue_stats.completed) || 0)
                + (Number(this.queue_stats.failed) || 0)
                + (Number(this.queue_stats.cancelled) || 0);
        },

        filterStatusOptions: function () {
            if (this.isActiveTab) {
                return [
                    { value: null, text: this.tr('all_active', 'All active') },
                    { value: 'pending', text: this.tr('pending', 'Pending') },
                    { value: 'held', text: this.tr('held', 'Held') },
                    { value: 'processing', text: this.tr('processing', 'Processing') }
                ];
            }
            return [
                { value: null, text: this.tr('all_history', 'All finished') },
                { value: 'completed', text: this.tr('completed', 'Completed') },
                { value: 'failed', text: this.tr('failed', 'Failed') },
                { value: 'cancelled', text: this.tr('cancelled', 'Cancelled') }
            ];
        },

        statusFilterLabel: function () {
            if (!this.filters.status) {
                return this.tr('status', 'Status');
            }
            var status = this.filters.status;
            var match = this.filterStatusOptions.find(function (opt) { return opt.value === status; });
            return match ? match.text : status;
        },

        jobTypeFilterLabel: function () {
            if (!this.filters.job_type) {
                return this.tr('job_type', 'Job type');
            }
            return this.jobTypeLabel(this.filters.job_type);
        },

        userFilterLabel: function () {
            if (!this.filters.user_id) {
                return this.tr('user', 'User');
            }
            return this.userLabel(this.filters.user_id);
        },

        dateFilterLabel: function () {
            if (this.filters.created_from && this.filters.created_to) {
                return this.filters.created_from + ' – ' + this.filters.created_to;
            }
            if (this.filters.created_from) {
                return this.tr('date_from', 'From') + ' ' + this.filters.created_from;
            }
            if (this.filters.created_to) {
                return this.tr('date_to', 'To') + ' ' + this.filters.created_to;
            }
            return this.tr('date_range', 'Date range');
        },

        emptyJobsMessage: function () {
            return this.isActiveTab
                ? this.tr('no_active_jobs_found', 'No active jobs found')
                : this.tr('no_history_jobs_found', 'No finished jobs found');
        },

        has_active_jobs: function () {
            return this.jobs.some(function (job) {
                return job.status === 'pending' || job.status === 'held' || job.status === 'processing';
            });
        },

        workerIsRunning: function () {
            return this.isAdmin && this.worker_status && this.worker_status.status === 'running';
        },

        workerAlert: function () {
            if (!this.isAdmin || !this.worker_status || this.worker_status.status === 'running') {
                return null;
            }
            if (this.worker_status.status === 'stopped') {
                return {
                    cls: 'is-error',
                    icon: 'mdi-alert-circle-outline',
                    text: this.tr('worker_stopped', 'Background worker is not running — pending jobs will not be processed.')
                };
            }
            return {
                cls: 'is-warning',
                icon: 'mdi-alert-outline',
                text: this.tr('worker_unknown', 'Background worker status is unknown.')
            };
        },

        pageOffset: function () {
            return (this.page - 1) * this.per_page;
        },

        selectedJobs: function () {
            var uuids = this.selected_uuids;
            if (!uuids.length) {
                return [];
            }
            return this.jobs.filter(function (j) {
                return j.uuid && uuids.indexOf(j.uuid) !== -1;
            });
        },

        allSelected: function () {
            return this.jobs.length > 0 && this.selectedJobs.length === this.jobs.length;
        },

        someSelected: function () {
            return this.selectedJobs.length > 0 && this.selectedJobs.length < this.jobs.length;
        },

        selectedLabel: function () {
            return this.selectedJobs.length + ' ' + this.tr('selected', 'selected');
        },

        can_batch_hold: function () {
            return this.isAdmin && this.selectedJobs.some(function (j) { return j.status === 'pending'; });
        },

        can_batch_release: function () {
            return this.isAdmin && this.selectedJobs.some(function (j) { return j.status === 'held'; });
        },

        can_batch_cancel: function () {
            return this.selectedJobs.some(function (j) {
                return j.status === 'pending' || j.status === 'processing';
            });
        },

        can_batch_retry: function () {
            return this.selectedJobs.some(function (j) { return j.status === 'failed'; });
        },

        can_batch_delete: function () {
            return this.isAdmin && this.selectedJobs.some(function (j) {
                return j.status === 'completed' || j.status === 'failed' || j.status === 'cancelled';
            });
        },

        can_hold_all_pending: function () {
            return this.isAdmin && this.queue_stats && (Number(this.queue_stats.pending) || 0) > 0;
        },

        can_release_all_held: function () {
            return this.isAdmin && this.queue_stats && (Number(this.queue_stats.held) || 0) > 0;
        },

        can_hold_selected_job: function () {
            return this.isAdmin && this.selected_job && this.selected_job.status === 'pending';
        },

        can_release_selected_job: function () {
            return this.isAdmin && this.selected_job && this.selected_job.status === 'held';
        },

        can_retry_selected_job: function () {
            return Boolean(this.selected_job && this.selected_job.status === 'failed');
        },

        can_cancel_selected_job: function () {
            return Boolean(this.selected_job &&
                (this.selected_job.status === 'pending' || this.selected_job.status === 'processing'));
        },

        can_delete_selected_job: function () {
            return Boolean(this.isAdmin && this.selected_job &&
                (this.selected_job.status === 'completed' || this.selected_job.status === 'failed' ||
                 this.selected_job.status === 'cancelled'));
        },

        hasDateFilter: function () {
            return Boolean(this.filters.created_from || this.filters.created_to);
        },

        hasActiveFilters: function () {
            return Boolean(this.filters.status || this.filters.job_type || this.filters.user_id
                || this.filters.stale_only || this.filters.created_from || this.filters.created_to);
        },

        assessmentUsageBanner: function () {
            if (!this.isAdmin || this.filters.job_type !== 'metadata_assessment_result' || !this.assessment_usage) {
                return null;
            }
            var usage = this.assessment_usage;
            if (usage.unlimited || !usage.limit || usage.limit <= 0) {
                return this.tr('assessment_monthly_unlimited', 'Monthly metadata assessment limit: unlimited.');
            }
            if (this.$te && this.$te('assessment_monthly_usage')) {
                return this.$t('assessment_monthly_usage', {
                    used: usage.used_this_month,
                    limit: usage.limit
                });
            }
            return 'Metadata assessments used this month: ' + usage.used_this_month + ' / ' + usage.limit;
        },

        dashboardStatCards: function () {
            return [
                { key: 'pending', label: this.tr('pending', 'Pending'), cls: '' },
                { key: 'processing', label: this.tr('processing', 'Processing'), cls: 'is-info' },
                { key: 'held', label: this.tr('held', 'Held'), cls: 'is-draft' },
                { key: 'stale', label: this.tr('stale_jobs', 'Stale'), cls: 'is-error', value: this.stale_count }
            ];
        }
    },

    methods: {
        tr: function (key, fallback) {
            if (this.$te && this.$te(key)) {
                return this.$t(key);
            }
            var val = this.$t ? this.$t(key) : key;
            return (val && val !== key) ? val : fallback;
        },

        getHighlightUuid: function () {
            try {
                var params = new URLSearchParams(window.location.search);
                return params.get('highlight') || null;
            } catch (e) {
                return null;
            }
        },

        loadJobs: function (silent) {
            var vm = this;
            if (!silent) {
                vm.loading = true;
                vm.error_message = '';
            }

            var params = new URLSearchParams();
            params.append('limit', vm.per_page);
            params.append('offset', vm.pageOffset);

            if (vm.filters.job_type) {
                params.append('job_type', vm.filters.job_type);
            }
            if (vm.filters.created_from) {
                params.append('created_from', vm.filters.created_from);
            }
            if (vm.filters.created_to) {
                params.append('created_to', vm.filters.created_to);
            }
            if (!vm.hasDateFilter) {
                if (vm.isActiveTab) {
                    if (vm.filters.stale_only) {
                        params.append('stale', '1');
                    } else if (vm.filters.status === 'pending' || vm.filters.status === 'held' || vm.filters.status === 'processing') {
                        params.append('status', vm.filters.status);
                    } else {
                        params.append('active', '1');
                    }
                } else if (vm.filters.status === 'completed' || vm.filters.status === 'failed' || vm.filters.status === 'cancelled') {
                    params.append('status', vm.filters.status);
                } else {
                    params.append('history', '1');
                }
            } else if (vm.filters.status) {
                params.append('status', vm.filters.status);
            } else if (vm.isActiveTab && vm.filters.stale_only) {
                params.append('stale', '1');
            }
            if (vm.isAdmin && vm.filters.user_id) {
                params.append('user_id', vm.filters.user_id);
            }

            fetch(vm.apiBase + '?' + params.toString(), {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.status === 'success') {
                    var rows = data.jobs || [];
                    var total = data.total != null ? Number(data.total) : rows.length;
                    vm.total = total;
                    if (!rows.length && total > 0 && vm.page > 1) {
                        vm.page = Math.max(1, Math.ceil(total / vm.per_page));
                        vm.loadJobs(silent);
                        return;
                    }
                    vm.jobs = rows;
                    vm.assessment_usage = data.assessment_usage || null;
                    if (data.stale_config) {
                        vm.stale_config = data.stale_config;
                    }
                    if (vm.selected_uuids.length) {
                        var present = {};
                        rows.forEach(function (r) { if (r.uuid) { present[r.uuid] = true; } });
                        vm.selected_uuids = vm.selected_uuids.filter(function (u) { return Boolean(present[u]); });
                    }
                    vm.loaded_once = true;
                } else if (!silent) {
                    vm.error_message = data.message || vm.tr('error_loading_jobs', 'Failed to load jobs.');
                    vm.jobs = [];
                    vm.total = 0;
                    vm.loaded_once = true;
                }
            })
            .catch(function () {
                if (!silent) {
                    vm.error_message = vm.tr('error_loading_jobs', 'Failed to load jobs.');
                    vm.jobs = [];
                    vm.total = 0;
                    vm.loaded_once = true;
                }
            })
            .finally(function () {
                if (!silent) {
                    vm.loading = false;
                }
            });
        },

        loadJobTypes: function () {
            var vm = this;
            fetch(vm.apiBase + '/types', {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.status === 'success' && data.job_types) {
                    vm.job_types = data.job_types;
                }
            })
            .catch(function () {});
        },

        loadUsers: function () {
            var vm = this;
            fetch((CI.site_url || '').replace(/\/?$/, '/') + 'api/users', {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.status === 'success' && data.users) {
                    vm.users = data.users.map(function (user) {
                        return {
                            value: user.id,
                            text: user.display_name || user.username || ('User #' + user.id)
                        };
                    });
                }
            })
            .catch(function () {});
        },

        loadSummary: function () {
            var vm = this;
            vm.loading_summary = true;

            var requests = [
                fetch(vm.apiBase + '/status', {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (r) { return r.json(); })
            ];

            if (vm.isAdmin) {
                requests.push(
                    fetch(vm.apiBase + '/worker_status', {
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    }).then(function (r) { return r.json(); })
                );
            }

            Promise.all(requests)
            .then(function (results) {
                if (results[0] && results[0].status === 'success') {
                    vm.queue_stats = results[0].queue || null;
                    vm.stale_count = (results[0].stale && results[0].stale.count != null)
                        ? Number(results[0].stale.count)
                        : 0;
                    if (results[0].stale_config) {
                        vm.stale_config = results[0].stale_config;
                    }
                }
                if (vm.isAdmin && results[1] && results[1].status === 'success' && results[1].worker) {
                    var worker = results[1].worker;
                    vm.worker_status = {
                        status: worker.is_running && worker.is_alive
                            ? 'running'
                            : (worker.is_running === false || worker.is_alive === false ? 'stopped' : 'unknown'),
                        raw: worker
                    };
                }
            })
            .catch(function () {})
            .finally(function () {
                vm.loading_summary = false;
            });
        },

        setTab: function (tab) {
            if (this.view_tab === tab) {
                return;
            }
            this.view_tab = tab;
            this.filters.status = null;
            this.filters.stale_only = false;
            this.clearSelection();
            this.page = 1;
            this.loadJobs();
            if (this.isActiveTab) {
                this.startPolling();
            } else {
                this.stopPolling();
            }
        },

        setStatusFilter: function (value) {
            this.filters.status = value;
            if (value) {
                this.filters.stale_only = false;
            }
            this.applyFilters();
        },

        setJobTypeFilter: function (value) {
            this.filters.job_type = value;
            this.applyFilters();
        },

        setUserFilter: function (value) {
            this.filters.user_id = value;
            this.applyFilters();
        },

        toggleStaleFilter: function () {
            this.filters.stale_only = !this.filters.stale_only;
            if (this.filters.stale_only) {
                this.filters.status = null;
            }
            this.applyFilters();
        },

        clearDateFilter: function () {
            this.filters.created_from = '';
            this.filters.created_to = '';
            this.applyFilters();
        },

        applyFilters: function () {
            this.page = 1;
            this.clearSelection();
            this.loadJobs();
        },

        clearFilters: function () {
            this.filters = {
                status: null,
                job_type: null,
                user_id: null,
                stale_only: false,
                created_from: '',
                created_to: ''
            };
            this.page = 1;
            this.clearSelection();
            this.loadJobs();
        },

        prevPage: function () {
            if (this.page <= 1 || this.loading) {
                return;
            }
            this.page -= 1;
            this.clearSelection();
            this.loadJobs();
        },

        nextPage: function () {
            if (this.pageOffset + this.per_page >= this.total || this.loading) {
                return;
            }
            this.page += 1;
            this.clearSelection();
            this.loadJobs();
        },

        refresh: function () {
            this.loadSummary();
            this.loadJobs();
        },

        isDashboardStatActive: function (key) {
            if (!this.isActiveTab) {
                return false;
            }
            if (key === 'stale') {
                return this.filters.stale_only === true;
            }
            return this.filters.status === key;
        },

        dashboardStatCount: function (item) {
            if (item.value != null) {
                return item.value;
            }
            return (this.queue_stats && this.queue_stats[item.key]) || 0;
        },

        applyDashboardFilter: function (key) {
            var toggleOff = this.isDashboardStatActive(key);
            this.view_tab = 'active';
            if (toggleOff) {
                this.filters.status = null;
                this.filters.stale_only = false;
            } else if (key === 'stale') {
                this.filters.stale_only = true;
                this.filters.status = null;
            } else {
                this.filters.status = key;
                this.filters.stale_only = false;
            }
            this.clearSelection();
            this.page = 1;
            this.loadJobs();
            this.startPolling();
        },

        isSelected: function (item) {
            return Boolean(item && item.uuid && this.selected_uuids.indexOf(item.uuid) !== -1);
        },

        toggleSelect: function (item) {
            if (!item || !item.uuid) {
                return;
            }
            var idx = this.selected_uuids.indexOf(item.uuid);
            if (idx === -1) {
                this.selected_uuids.push(item.uuid);
            } else {
                this.selected_uuids.splice(idx, 1);
            }
        },

        toggleSelectAll: function () {
            if (this.allSelected) {
                this.selected_uuids = [];
            } else {
                this.selected_uuids = this.jobs.map(function (j) { return j.uuid; }).filter(Boolean);
            }
        },

        clearSelection: function () {
            this.selected_uuids = [];
        },

        onRowClick: function (item, event) {
            if (event && event.target && event.target.closest('input, button, a, .projects-col-check, .projects-col-actions')) {
                return;
            }
            if (!item || !item.uuid) {
                return;
            }
            this.openJobDetail(item.uuid);
        },

        openJobDetail: function (uuid) {
            var vm = this;
            if (!uuid) {
                return;
            }
            vm.loading_detail = true;
            vm.detail_dialog = true;
            vm.selected_job = null;
            vm.copied_uuid = false;

            fetch(vm.apiBase + '/' + encodeURIComponent(uuid), {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.status === 'success') {
                    vm.selected_job = data.job;
                } else {
                    vm.error_message = data.message || vm.tr('error_loading_job', 'Failed to load job details.');
                    vm.detail_dialog = false;
                }
            })
            .catch(function () {
                vm.error_message = vm.tr('error_loading_job', 'Failed to load job details.');
                vm.detail_dialog = false;
            })
            .finally(function () {
                vm.loading_detail = false;
            });
        },

        closeDetail: function () {
            this.detail_dialog = false;
            this.selected_job = null;
            this.copied_uuid = false;
        },

        copyUuid: function (uuid) {
            var vm = this;
            if (!uuid || !navigator.clipboard) {
                return;
            }
            navigator.clipboard.writeText(uuid).then(function () {
                vm.copied_uuid = true;
                if (vm.copy_timer) {
                    clearTimeout(vm.copy_timer);
                }
                vm.copy_timer = setTimeout(function () {
                    vm.copied_uuid = false;
                }, 1500);
            }).catch(function () {});
        },

        jobTypeLabel: function (jobType) {
            if (!jobType) {
                return '';
            }
            var match = this.job_types.find(function (item) {
                return item.job_type === jobType;
            });
            if (match && match.description) {
                return match.description;
            }
            return jobType.replace(/_/g, ' ');
        },

        statusBadgeClass: function (status) {
            var map = {
                completed: 'is-default',
                processing: 'is-info',
                held: 'is-draft',
                failed: 'is-error'
            };
            return map[status] || '';
        },

        formatStatus: function (status) {
            if (!status) {
                return '–';
            }
            return this.tr(status, status.charAt(0).toUpperCase() + status.slice(1));
        },

        jobIcon: function (status) {
            var map = {
                completed: 'mdi-check-circle-outline',
                failed: 'mdi-alert-circle-outline',
                processing: 'mdi-progress-clock',
                held: 'mdi-pause-circle-outline',
                cancelled: 'mdi-cancel'
            };
            return map[status] || 'mdi-clock-outline';
        },

        formatDate: function (value) {
            if (!value) {
                return '–';
            }
            if (typeof moment !== 'undefined') {
                return moment(value).format('YYYY-MM-DD HH:mm');
            }
            return value;
        },

        formatDateTitle: function (value) {
            if (!value) {
                return '';
            }
            if (typeof moment !== 'undefined') {
                return moment(value).format('YYYY-MM-DD HH:mm:ss');
            }
            return value;
        },

        formatJson: function (value) {
            if (value === null || value === undefined || value === '') {
                return '–';
            }
            if (typeof value === 'string') {
                return value;
            }
            try {
                return JSON.stringify(value, null, 2);
            } catch (e) {
                return String(value);
            }
        },

        userLabel: function (userId) {
            if (!userId) {
                return '–';
            }
            var match = this.users.find(function (u) {
                return String(u.value) === String(userId);
            });
            return match ? match.text : ('#' + userId);
        },

        startPolling: function () {
            var vm = this;
            vm.stopPolling();
            vm.poll_timer = setInterval(function () {
                if (vm.isActiveTab && vm.has_active_jobs && !vm.action_loading) {
                    vm.loadJobs(true);
                    vm.loadSummary();
                }
            }, 8000);
        },

        stopPolling: function () {
            if (this.poll_timer) {
                clearInterval(this.poll_timer);
                this.poll_timer = null;
            }
        },

        postJson: function (url, body) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                body: JSON.stringify(body || {})
            }).then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, status: response.status, data: data };
                });
            });
        },

        handleActionError: function (result, fallback) {
            var msg = fallback || 'Request failed.';
            if (result && result.data && result.data.message) {
                msg = result.data.message;
            }
            this.notice_message = '';
            this.error_message = msg;
        },

        setNotice: function (message) {
            this.error_message = '';
            this.notice_message = message;
        },

        askConfirm: function (opts) {
            if (typeof PageConfirm !== 'undefined') {
                return PageConfirm.ask(opts);
            }
            return Promise.resolve(window.confirm(opts.message));
        },

        runJobAction: function (url, body, onSuccess, failFallback) {
            var vm = this;
            vm.action_loading = true;
            vm.error_message = '';
            return vm.postJson(url, body || {})
                .then(function (result) {
                    if (result.data && result.data.status === 'success') {
                        onSuccess(result.data);
                    } else {
                        vm.handleActionError(result, failFallback);
                    }
                })
                .catch(function () {
                    vm.handleActionError(null, failFallback);
                })
                .finally(function () {
                    vm.action_loading = false;
                });
        },

        confirmRetryJob: function (uuid) {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('retry_job', 'Retry job'),
                message: vm.tr('confirm_retry_job', 'Retry this job?'),
                confirmLabel: vm.tr('retry', 'Retry')
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/' + encodeURIComponent(uuid) + '/retry',
                    {},
                    function (data) {
                        vm.loadJobs();
                        vm.loadSummary();
                        if (data.job) {
                            vm.selected_job = data.job;
                        }
                        vm.setNotice(vm.tr('job_retry_created', 'Retry job created.'));
                    },
                    vm.tr('job_retry_failed', 'Retry failed.')
                );
            });
        },

        confirmCancelJob: function (uuid) {
            var vm = this;
            var job = vm.selected_job;
            if (!job || job.uuid !== uuid) {
                job = vm.jobs.find(function (j) { return j.uuid === uuid; }) || null;
            }
            var message = (job && job.status === 'processing')
                ? vm.tr('confirm_cancel_processing_job', 'Cancel this running job? It may take a moment to stop.')
                : vm.tr('confirm_cancel_job', 'Cancel this pending job?');
            vm.askConfirm({
                title: vm.tr('cancel_job', 'Cancel job'),
                message: message,
                confirmLabel: vm.tr('cancel_job', 'Cancel job'),
                danger: true
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/' + encodeURIComponent(uuid) + '/cancel',
                    {},
                    function () {
                        vm.loadJobs();
                        vm.loadSummary();
                        if (vm.detail_dialog && vm.selected_job && vm.selected_job.uuid === uuid) {
                            vm.openJobDetail(uuid);
                        }
                        vm.setNotice(vm.tr('job_cancelled', 'Job cancelled.'));
                    },
                    vm.tr('job_cancel_failed', 'Cancel failed.')
                );
            });
        },

        confirmDeleteJob: function (uuid) {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('delete_job', 'Delete job'),
                message: vm.tr('confirm_delete_job', 'Delete this job permanently?'),
                confirmLabel: vm.tr('delete', 'Delete'),
                danger: true
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/' + encodeURIComponent(uuid) + '/delete',
                    {},
                    function () {
                        vm.closeDetail();
                        vm.clearSelection();
                        vm.loadJobs();
                        vm.loadSummary();
                        vm.setNotice(vm.tr('job_deleted', 'Job deleted.'));
                    },
                    vm.tr('job_delete_failed', 'Delete failed.')
                );
            });
        },

        confirmHoldJob: function (uuid) {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('hold_job', 'Hold job'),
                message: vm.tr('confirm_hold_job', 'Hold this pending job?'),
                confirmLabel: vm.tr('hold_job', 'Hold')
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/' + encodeURIComponent(uuid) + '/hold',
                    {},
                    function () {
                        vm.loadJobs();
                        vm.loadSummary();
                        if (vm.detail_dialog && vm.selected_job) {
                            vm.openJobDetail(vm.selected_job.uuid);
                        }
                        vm.setNotice(vm.tr('job_held', 'Job held.'));
                    },
                    vm.tr('job_hold_failed', 'Hold failed.')
                );
            });
        },

        confirmReleaseJob: function (uuid) {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('release_job', 'Release job'),
                message: vm.tr('confirm_release_job', 'Release this job back to the pending queue?'),
                confirmLabel: vm.tr('release_job', 'Release')
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/' + encodeURIComponent(uuid) + '/release',
                    {},
                    function () {
                        vm.loadJobs();
                        vm.loadSummary();
                        if (vm.detail_dialog && vm.selected_job) {
                            vm.openJobDetail(vm.selected_job.uuid);
                        }
                        vm.setNotice(vm.tr('job_released', 'Job released.'));
                    },
                    vm.tr('job_release_failed', 'Release failed.')
                );
            });
        },

        holdAllPending: function () {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('hold_all_pending', 'Hold all pending'),
                message: vm.tr('confirm_hold_all_pending', 'Hold all pending jobs? They will not run until released.'),
                confirmLabel: vm.tr('hold_all_pending', 'Hold all pending')
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/hold_all',
                    {},
                    function (data) {
                        var n = data.held_count != null ? data.held_count : 0;
                        vm.setNotice(vm.tr('jobs_held_count', '{n} job(s) held.').replace('{n}', n));
                        vm.loadJobs();
                        vm.loadSummary();
                    },
                    vm.tr('job_hold_failed', 'Hold failed.')
                );
            });
        },

        releaseAllHeld: function () {
            var vm = this;
            vm.askConfirm({
                title: vm.tr('release_all_held', 'Release all held'),
                message: vm.tr('confirm_release_all_held', 'Release all held jobs back to the pending queue?'),
                confirmLabel: vm.tr('release_all_held', 'Release all held')
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/release_all',
                    {},
                    function (data) {
                        var n = data.released_count != null ? data.released_count : 0;
                        vm.setNotice(vm.tr('jobs_released_count', '{n} job(s) released.').replace('{n}', n));
                        vm.loadJobs();
                        vm.loadSummary();
                    },
                    vm.tr('job_release_failed', 'Release failed.')
                );
            });
        },

        batchAction: function (action) {
            var vm = this;
            var uuids = vm.selectedJobs.map(function (j) { return j.uuid; }).filter(Boolean);
            if (!uuids.length) {
                return;
            }
            var confirmMsg = vm.tr('confirm_batch_' + action, 'Proceed with ' + action + ' for the selected jobs?');
            vm.askConfirm({
                title: vm.tr('confirm', 'Confirm'),
                message: confirmMsg,
                confirmLabel: vm.tr(action, action.charAt(0).toUpperCase() + action.slice(1)),
                danger: action === 'delete' || action === 'cancel'
            }).then(function (ok) {
                if (!ok) { return; }
                vm.runJobAction(
                    vm.apiBase + '/batch/' + action,
                    { uuids: uuids },
                    function (data) {
                        var n = data.succeeded_count != null ? data.succeeded_count : 0;
                        var skipped = data.skipped_count != null ? data.skipped_count : 0;
                        var msg = vm.tr('batch_action_done', '{n} succeeded, {s} skipped.')
                            .replace('{n}', n)
                            .replace('{s}', skipped);
                        vm.setNotice(msg);
                        vm.clearSelection();
                        vm.loadJobs();
                        vm.loadSummary();
                        if (vm.detail_dialog && vm.selected_job) {
                            vm.openJobDetail(vm.selected_job.uuid);
                        }
                    },
                    vm.tr('batch_action_failed', 'Batch action failed.')
                );
            });
        }
    },

    template: `
        <div class="jobs-page">
            <div class="projects-head justify-space-between">
                <div class="d-flex align-center flex-wrap" style="gap: 10px;">
                    <h1 class="projects-title">{{ pageTitle }}</h1>
                    <span v-if="workerIsRunning" class="templates-badge is-default">
                        <span class="jobs-worker-dot"></span>
                        {{ tr('worker_running_short', 'Worker running') }}
                    </span>
                </div>
                <div class="d-flex align-center flex-wrap" style="gap: 8px;">
                    <v-btn
                        v-if="can_hold_all_pending"
                        class="page-btn"
                        small
                        outlined
                        :disabled="action_loading"
                        @click="holdAllPending"
                    >
                        <v-icon left small>mdi-pause-circle-outline</v-icon>
                        {{ tr('hold_all_pending', 'Hold all pending') }}
                    </v-btn>
                    <v-btn
                        v-if="can_release_all_held"
                        class="page-btn"
                        small
                        outlined
                        :disabled="action_loading"
                        @click="releaseAllHeld"
                    >
                        <v-icon left small>mdi-play-circle-outline</v-icon>
                        {{ tr('release_all_held', 'Release all held') }}
                    </v-btn>
                    <v-btn
                        class="page-btn"
                        small
                        outlined
                        :loading="loading"
                        @click="refresh"
                    >
                        <v-icon left small>mdi-refresh</v-icon>
                        {{ tr('refresh', 'Refresh') }}
                    </v-btn>
                </div>
            </div>

            <div v-if="workerAlert" class="schemas-note mb-3" :class="workerAlert.cls" role="alert">
                <v-icon small>{{ workerAlert.icon }}</v-icon>
                <span>{{ workerAlert.text }}</span>
            </div>

            <div v-if="assessmentUsageBanner" class="schemas-note is-info mb-3" role="status">
                <v-icon small>mdi-information-outline</v-icon>
                <span>{{ assessmentUsageBanner }}</span>
            </div>

            <div v-if="notice_message" class="schemas-note is-info mb-3 d-flex align-center justify-space-between" role="status">
                <span>{{ notice_message }}</span>
                <v-btn icon x-small @click="notice_message = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <div v-if="error_message" class="schemas-note is-error mb-3 d-flex align-center justify-space-between" role="alert">
                <span>{{ error_message }}</span>
                <v-btn icon x-small @click="error_message = ''" :aria-label="tr('close', 'Close')">
                    <v-icon small>mdi-close</v-icon>
                </v-btn>
            </div>

            <div v-if="isAdmin && queue_stats" class="jobs-stats-grid">
                <button
                    v-for="item in dashboardStatCards"
                    :key="item.key"
                    type="button"
                    class="jobs-stat-card"
                    :class="{ 'is-active': isDashboardStatActive(item.key) }"
                    :aria-pressed="isDashboardStatActive(item.key) ? 'true' : 'false'"
                    @click="applyDashboardFilter(item.key)"
                >
                    <span class="jobs-stat-label">{{ item.label }}</span>
                    <span class="jobs-stat-value" :class="item.cls">{{ dashboardStatCount(item).toLocaleString() }}</span>
                </button>
            </div>

            <div class="projects-tabs" role="tablist">
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': isActiveTab }"
                    :aria-selected="isActiveTab ? 'true' : 'false'"
                    @click="setTab('active')"
                >
                    <v-icon small class="mr-1" :color="isActiveTab ? 'primary' : ''">mdi-clock-outline</v-icon>
                    <span>{{ tr('jobs_tab_active', 'Active') }}</span>
                    <span v-if="activeCount !== null" class="page-group-count ml-2">{{ activeCount.toLocaleString() }}</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    class="projects-tab d-inline-flex align-center"
                    :class="{ 'is-on': !isActiveTab }"
                    :aria-selected="!isActiveTab ? 'true' : 'false'"
                    @click="setTab('history')"
                >
                    <v-icon small class="mr-1" :color="!isActiveTab ? 'primary' : ''">mdi-history</v-icon>
                    <span>{{ tr('jobs_tab_history', 'History') }}</span>
                    <span v-if="historyCount !== null" class="page-group-count ml-2">{{ historyCount.toLocaleString() }}</span>
                </button>
            </div>

            <div class="projects-toolbar">
                <v-menu offset-y nudge-bottom="4">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': Boolean(filters.status) }" v-bind="attrs" v-on="on">
                            <span>{{ statusFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item v-for="opt in filterStatusOptions" :key="String(opt.value)" @click="setStatusFilter(opt.value)">
                            <v-list-item-title>{{ opt.text }}</v-list-item-title>
                            <v-icon v-if="filters.status === opt.value" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <v-menu offset-y nudge-bottom="4" max-height="320">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': Boolean(filters.job_type) }" v-bind="attrs" v-on="on">
                            <span>{{ jobTypeFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="setJobTypeFilter(null)">
                            <v-list-item-title>{{ tr('all', 'All') }}</v-list-item-title>
                            <v-icon v-if="!filters.job_type" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                        <v-list-item v-for="jt in job_types" :key="jt.job_type" @click="setJobTypeFilter(jt.job_type)">
                            <v-list-item-title>{{ jobTypeLabel(jt.job_type) }}</v-list-item-title>
                            <v-icon v-if="filters.job_type === jt.job_type" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <v-menu v-if="isAdmin" offset-y nudge-bottom="4" max-height="320">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': Boolean(filters.user_id) }" v-bind="attrs" v-on="on">
                            <span>{{ userFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <v-list dense class="datafiles-menu">
                        <v-list-item @click="setUserFilter(null)">
                            <v-list-item-title>{{ tr('all', 'All') }}</v-list-item-title>
                            <v-icon v-if="!filters.user_id" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                        <v-list-item v-for="u in users" :key="u.value" @click="setUserFilter(u.value)">
                            <v-list-item-title>{{ u.text }}</v-list-item-title>
                            <v-icon v-if="String(filters.user_id) === String(u.value)" small color="primary" class="ml-3">mdi-check</v-icon>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <v-menu v-model="date_menu" offset-y nudge-bottom="4" :close-on-content-click="false">
                    <template v-slot:activator="{ on, attrs }">
                        <button type="button" class="projects-filter" :class="{ 'is-on': hasDateFilter }" v-bind="attrs" v-on="on">
                            <span>{{ dateFilterLabel }}</span>
                            <v-icon small>mdi-chevron-down</v-icon>
                        </button>
                    </template>
                    <div class="jobs-date-panel">
                        <div class="jobs-date-field">
                            <label for="jobs-date-from">{{ tr('date_from', 'From') }}</label>
                            <input id="jobs-date-from" type="date" v-model="filters.created_from" @change="applyFilters">
                        </div>
                        <div class="jobs-date-field">
                            <label for="jobs-date-to">{{ tr('date_to', 'To') }}</label>
                            <input id="jobs-date-to" type="date" v-model="filters.created_to" @change="applyFilters">
                        </div>
                        <div class="d-flex justify-space-between align-center">
                            <button v-if="hasDateFilter" type="button" class="projects-link" @click="clearDateFilter">{{ tr('clear', 'Clear') }}</button>
                            <span v-else></span>
                            <button type="button" class="projects-link" @click="date_menu = false">{{ tr('close', 'Close') }}</button>
                        </div>
                    </div>
                </v-menu>

                <button
                    v-if="isActiveTab"
                    type="button"
                    class="projects-filter"
                    :class="{ 'is-on': filters.stale_only }"
                    :aria-pressed="filters.stale_only ? 'true' : 'false'"
                    @click="toggleStaleFilter"
                >
                    <span>{{ tr('stale_jobs', 'Stale only') }}</span>
                </button>

                <button v-if="hasActiveFilters" type="button" class="projects-link" @click="clearFilters">
                    {{ tr('clear_filters', 'Clear filters') }}
                </button>

                <v-spacer></v-spacer>
                <span v-if="loaded_once" class="projects-count">{{ total.toLocaleString() }}</span>
            </div>

            <div v-if="loading && !loaded_once" class="page-card templates-state">
                <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
            </div>

            <div v-else-if="!jobs.length" class="page-card templates-state page-empty-state">
                <v-icon size="40">{{ isActiveTab ? 'mdi-clock-outline' : 'mdi-history' }}</v-icon>
                <div>{{ emptyJobsMessage }}</div>
                <button v-if="hasActiveFilters" type="button" class="projects-link" @click="clearFilters">
                    {{ tr('clear_filters', 'Clear filters') }}
                </button>
            </div>

            <v-card v-else class="page-card projects-card">
                <v-progress-linear v-if="loading || action_loading" indeterminate height="2" color="primary"></v-progress-linear>
                <div class="projects-table-wrap" :class="{ 'is-updating': loading }">
                    <table class="table page-table projects-table codelists-table">
                        <thead>
                            <tr>
                                <th class="projects-col-check">
                                    <input
                                        type="checkbox"
                                        :checked="allSelected"
                                        :indeterminate.prop="someSelected"
                                        :disabled="!jobs.length || action_loading"
                                        :aria-label="tr('select_all', 'Select all')"
                                        @change="toggleSelectAll"
                                    >
                                </th>
                                <th>
                                    <div v-if="selectedJobs.length" class="projects-batch">
                                        <span class="projects-batch-count" aria-live="polite">{{ selectedLabel }}</span>
                                        <button v-if="can_batch_hold" type="button" class="projects-batch-button" :disabled="action_loading" @click="batchAction('hold')">
                                            {{ tr('hold_selected', 'Hold pending') }}
                                        </button>
                                        <button v-if="can_batch_release" type="button" class="projects-batch-button" :disabled="action_loading" @click="batchAction('release')">
                                            {{ tr('release_selected', 'Release held') }}
                                        </button>
                                        <button v-if="can_batch_cancel" type="button" class="projects-batch-button codelists-batch-danger" :disabled="action_loading" @click="batchAction('cancel')">
                                            {{ tr('cancel_selected', 'Cancel selected') }}
                                        </button>
                                        <button v-if="can_batch_retry" type="button" class="projects-batch-button" :disabled="action_loading" @click="batchAction('retry')">
                                            {{ tr('retry_selected', 'Retry failed') }}
                                        </button>
                                        <button v-if="can_batch_delete" type="button" class="projects-batch-button codelists-batch-danger" :disabled="action_loading" @click="batchAction('delete')">
                                            {{ tr('delete_selected', 'Delete') }}
                                        </button>
                                        <button type="button" class="projects-link" :disabled="action_loading" @click="clearSelection">
                                            {{ tr('clear', 'Clear') }}
                                        </button>
                                    </div>
                                    <span v-else>{{ tr('type', 'Job') }}</span>
                                </th>
                                <th class="codelists-col-status jobs-col-status">{{ tr('status', 'Status') }}</th>
                                <th v-if="isAdmin" class="codelists-col-agency">{{ tr('user', 'User') }}</th>
                                <th class="jobs-col-attempts">{{ tr('attempts', 'Attempts') }}</th>
                                <th class="codelists-col-date">{{ tr('created', 'Created') }}</th>
                                <th class="projects-col-actions"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in jobs"
                                :key="item.uuid"
                                class="jobs-row-clickable"
                                :class="{ 'is-selected': isSelected(item) }"
                                @click="onRowClick(item, $event)"
                            >
                                <td class="projects-col-check">
                                    <input
                                        type="checkbox"
                                        :checked="isSelected(item)"
                                        :disabled="action_loading"
                                        :aria-label="jobTypeLabel(item.job_type) + ' ' + item.uuid"
                                        @change="toggleSelect(item)"
                                    >
                                </td>
                                <td>
                                    <div class="projects-item">
                                        <div class="projects-thumb codelists-thumb" aria-hidden="true">
                                            <v-icon size="18" :color="item.status === 'processing' ? 'primary' : (item.status === 'failed' ? 'error' : 'grey')">
                                                {{ jobIcon(item.status) }}
                                            </v-icon>
                                        </div>
                                        <div class="projects-item-body">
                                            <div class="projects-item-title">{{ jobTypeLabel(item.job_type) }}</div>
                                            <div class="projects-item-sub">
                                                <span class="codelists-mono" :title="item.uuid">{{ item.uuid }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="codelists-col-status jobs-col-status">
                                    <div class="d-flex align-center flex-wrap" style="gap: 4px;">
                                        <span class="templates-badge" :class="statusBadgeClass(item.status)">{{ formatStatus(item.status) }}</span>
                                        <span
                                            v-if="item.is_stale"
                                            class="templates-badge"
                                            :class="item.stale_level === 'critical' ? 'is-error' : 'is-draft'"
                                            :title="item.stale_reason || ''"
                                        >
                                            {{ tr('stale', 'Stale') }}
                                        </span>
                                    </div>
                                </td>
                                <td v-if="isAdmin" class="codelists-col-agency">
                                    <span class="codelists-muted issues-user-name" :title="userLabel(item.user_id)">{{ userLabel(item.user_id) }}</span>
                                </td>
                                <td class="jobs-col-attempts">{{ item.attempts }} / {{ item.max_attempts }}</td>
                                <td class="codelists-col-date" :title="formatDateTitle(item.created_at)">
                                    {{ formatDate(item.created_at) }}
                                </td>
                                <td class="projects-col-actions">
                                    <div class="d-inline-flex align-center" style="gap: 2px;">
                                        <v-btn
                                            v-if="item.status === 'pending' || item.status === 'processing'"
                                            icon
                                            small
                                            :title="tr('cancel_job', 'Cancel')"
                                            :aria-label="tr('cancel_job', 'Cancel')"
                                            :disabled="action_loading"
                                            @click.stop="confirmCancelJob(item.uuid)"
                                        >
                                            <v-icon small>mdi-cancel</v-icon>
                                        </v-btn>
                                        <v-btn
                                            icon
                                            small
                                            :title="tr('job_details', 'Job details')"
                                            :aria-label="tr('job_details', 'Job details')"
                                            @click.stop="openJobDetail(item.uuid)"
                                        >
                                            <v-icon small>mdi-chevron-right</v-icon>
                                        </v-btn>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="total > per_page || page > 1" class="codelists-pager">
                    <span class="projects-count">
                        {{ (pageOffset + 1).toLocaleString() }}–{{ Math.min(pageOffset + per_page, total).toLocaleString() }} of {{ total.toLocaleString() }}
                    </span>
                    <div class="d-flex align-center" style="gap: 4px;">
                        <v-btn icon small class="page-btn" :disabled="page <= 1 || loading" @click="prevPage" aria-label="Previous page">
                            <v-icon small>mdi-chevron-left</v-icon>
                        </v-btn>
                        <v-btn icon small class="page-btn" :disabled="pageOffset + per_page >= total || loading" @click="nextPage" aria-label="Next page">
                            <v-icon small>mdi-chevron-right</v-icon>
                        </v-btn>
                    </div>
                </div>
            </v-card>

            <v-dialog v-model="detail_dialog" max-width="860" scrollable content-class="page-dialog" @input="function (v) { if (!v) { closeDetail(); } }">
                <v-card class="page-card">
                    <div class="page-dialog-head">
                        <h2 class="page-dialog-title">{{ tr('job_details', 'Job details') }}</h2>
                        <v-btn icon small @click="closeDetail" :aria-label="tr('close', 'Close')">
                            <v-icon small>mdi-close</v-icon>
                        </v-btn>
                    </div>

                    <div class="page-dialog-body" style="max-height: 70vh;">
                        <div v-if="loading_detail" class="text-center py-8">
                            <v-progress-circular indeterminate color="primary" size="28" width="3"></v-progress-circular>
                        </div>
                        <div v-else-if="selected_job">
                            <div class="jobs-detail-meta">
                                <div class="jobs-detail-meta-wide">
                                    <div class="jobs-detail-label">UUID</div>
                                    <div class="d-flex align-center" style="gap: 6px;">
                                        <span class="codelists-mono" style="word-break: break-all;">{{ selected_job.uuid }}</span>
                                        <v-btn x-small icon @click="copyUuid(selected_job.uuid)" :title="copied_uuid ? 'Copied' : 'Copy UUID'">
                                            <v-icon x-small :color="copied_uuid ? 'success' : ''">{{ copied_uuid ? 'mdi-check' : 'mdi-content-copy' }}</v-icon>
                                        </v-btn>
                                    </div>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('status', 'Status') }}</div>
                                    <span class="templates-badge" :class="statusBadgeClass(selected_job.status)">{{ formatStatus(selected_job.status) }}</span>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('type', 'Type') }}</div>
                                    <div>{{ jobTypeLabel(selected_job.job_type) }}</div>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('created', 'Created') }}</div>
                                    <div>{{ formatDateTitle(selected_job.created_at) || '–' }}</div>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('started', 'Started') }}</div>
                                    <div>{{ formatDateTitle(selected_job.started_at) || '–' }}</div>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('completed', 'Completed') }}</div>
                                    <div>{{ formatDateTitle(selected_job.completed_at) || '–' }}</div>
                                </div>
                                <div>
                                    <div class="jobs-detail-label">{{ tr('attempts', 'Attempts') }}</div>
                                    <div>{{ selected_job.attempts }} / {{ selected_job.max_attempts }}</div>
                                </div>
                            </div>

                            <div v-if="selected_job.error_message" class="schemas-note is-error mb-3">
                                {{ selected_job.error_message }}
                            </div>

                            <div
                                v-if="selected_job.is_stale"
                                class="schemas-note mb-3"
                                :class="selected_job.stale_level === 'critical' ? 'is-error' : 'is-warning'"
                            >
                                {{ selected_job.stale_reason || tr('stale', 'Stale') }}
                            </div>

                            <div class="mb-4">
                                <div class="page-dialog-label">{{ tr('payload', 'Payload') }}</div>
                                <pre class="jobs-json-block">{{ formatJson(selected_job.payload) }}</pre>
                            </div>

                            <div v-if="selected_job.result">
                                <div class="page-dialog-label">{{ tr('result', 'Result') }}</div>
                                <pre class="jobs-json-block">{{ formatJson(selected_job.result) }}</pre>
                            </div>
                        </div>
                    </div>

                    <v-card-actions v-if="selected_job && !loading_detail" class="px-5 py-3" style="gap: 8px; border-top: 1px solid #eef0f5;">
                        <v-btn v-if="can_hold_selected_job" class="page-btn" small outlined :disabled="action_loading" @click="confirmHoldJob(selected_job.uuid)">
                            {{ tr('hold_job', 'Hold') }}
                        </v-btn>
                        <v-btn v-if="can_release_selected_job" class="page-btn" small outlined :disabled="action_loading" @click="confirmReleaseJob(selected_job.uuid)">
                            {{ tr('release_job', 'Release') }}
                        </v-btn>
                        <v-btn v-if="can_retry_selected_job" class="page-btn" small outlined color="primary" :disabled="action_loading" @click="confirmRetryJob(selected_job.uuid)">
                            {{ tr('retry_job', 'Retry') }}
                        </v-btn>
                        <v-btn v-if="can_cancel_selected_job" class="page-btn" small outlined color="error" :disabled="action_loading" @click="confirmCancelJob(selected_job.uuid)">
                            {{ tr('cancel_job', 'Cancel') }}
                        </v-btn>
                        <v-btn v-if="can_delete_selected_job" class="page-btn" small outlined color="error" :disabled="action_loading" @click="confirmDeleteJob(selected_job.uuid)">
                            {{ tr('delete_job', 'Delete') }}
                        </v-btn>
                        <v-spacer></v-spacer>
                        <v-btn class="page-btn" small text @click="closeDetail">{{ tr('close', 'Close') }}</v-btn>
                    </v-card-actions>
                </v-card>
            </v-dialog>
        </div>
    `
});
