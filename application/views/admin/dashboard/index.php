<?php
  $ci = get_instance();
  $ci->load->helper('registry_acl');
  $session_username = $ci->session->userdata('username');
  $user_info = array_merge(array(
    'username' => $session_username,
    'is_logged_in' => !empty($session_username),
    'is_admin' => $ci->ion_auth->is_admin(),
    'can_access_site_admin' => $ci->ion_auth->can_access_site_admin(),
    'can_access_admin_dashboard' => $ci->ion_auth->can_access_admin_dashboard(),
  ), function_exists('registry_acl_user_info_flags') ? registry_acl_user_info_flags() : array());
  $page_title = isset($title) && $title !== '' ? $title : t('Dashboard');
  $translations = isset($translations) ? $translations : $ci->lang->language;
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title><?php echo html_escape($page_title); ?></title>
  <link rel="icon" href="<?php echo base_url('favicon.ico'); ?>">
  <link href="https://fonts.googleapis.com/css?family=Roboto:300,400,500,600,700" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/mdi.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/vuetify.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo base_url('vue-app/assets/styles.css'); ?>?v=<?php echo @filemtime(FCPATH . 'vue-app/assets/styles.css'); ?>" rel="stylesheet">
  <script src="<?php echo base_url('vue-app/assets/moment-with-locales.min.js'); ?>"></script>
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, minimal-ui">
</head>
<body class="layout-top-nav">
  <script>
    var CI = {
      'site_url': '<?php echo site_url(); ?>',
      'base_url': '<?php echo base_url(); ?>',
      'user_info': <?php echo json_encode($user_info); ?>
    };
  </script>

<script type="text/x-template" id="dashboard-overview-template">
    <div class="dash-kpi-grid">
        <v-card class="page-card dash-kpi-card">
            <div class="dash-kpi-icon">
                <v-icon size="20">mdi-text-box-outline</v-icon>
            </div>
            <div class="dash-kpi-body">
                <div class="dash-kpi-value">{{ stats.projects.total }}</div>
                <div class="dash-kpi-label"><?php echo html_escape(t('Total Projects')); ?></div>
            </div>
        </v-card>

        <v-card class="page-card dash-kpi-card">
            <div class="dash-kpi-icon">
                <v-icon size="20">mdi-chart-line-variant</v-icon>
            </div>
            <div class="dash-kpi-body">
                <div class="dash-kpi-value">{{ stats.projects.recent_30_days }}</div>
                <div class="dash-kpi-label"><?php echo html_escape(t('New Projects (30d)')); ?></div>
            </div>
        </v-card>

        <v-card class="page-card dash-kpi-card">
            <div class="dash-kpi-icon is-success">
                <v-icon size="20">mdi-account-group-outline</v-icon>
            </div>
            <div class="dash-kpi-body">
                <div class="dash-kpi-value">{{ stats.users.active }}</div>
                <div class="dash-kpi-label"><?php echo html_escape(t('Active Users')); ?></div>
                <div class="dash-kpi-sub is-success" v-if="stats.users.recent_30_days > 0">
                    +{{ stats.users.recent_30_days }} <?php echo html_escape(t('new users')); ?>
                </div>
            </div>
        </v-card>

        <v-card class="page-card dash-kpi-card">
            <div class="dash-kpi-icon is-warning">
                <v-icon size="20">mdi-harddisk</v-icon>
            </div>
            <div class="dash-kpi-body">
                <div class="dash-kpi-value">{{ stats.storage.total_size_formatted }}</div>
                <div class="dash-kpi-label"><?php echo html_escape(t('Storage Used')); ?></div>
                <div class="dash-kpi-sub" v-if="stats.storage.available">{{ stats.storage.file_count }} <?php echo html_escape(t('files')); ?></div>
                <div class="dash-kpi-sub" v-if="stats.storage.not_counted > 0">
                    {{ stats.storage.not_counted }} <?php echo html_escape(t('projects not counted yet')); ?>
                </div>
            </div>
        </v-card>
    </div>
</script>

<script type="text/x-template" id="analytics-section-template">
    <div class="dash-grid-main">
        <div class="dash-stack">
            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Traffic Overview')); ?></h2>
                    <span class="dash-card-meta"><?php echo html_escape(t('Last 30 days')); ?></span>
                </div>
                <div class="dash-card-body">
                    <div v-if="hasData">
                        <canvas ref="trafficChartCanvas" height="80"></canvas>
                    </div>
                    <div v-else class="dash-empty"><?php echo html_escape(t('No analytics data available.')); ?></div>
                </div>
            </v-card>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Top Users')); ?></h2>
                    <span class="dash-card-meta"><?php echo html_escape(t('Today')); ?></span>
                </div>
                <div class="dash-card-body is-scroll">
                    <template v-if="topUsers.length > 0">
                        <div v-for="(user, index) in topUsers" :key="index" class="dash-user-row">
                            <div class="d-flex align-center" style="gap: 10px; min-width: 0;">
                                <span class="dash-avatar">{{ user.username.substring(0, 2).toUpperCase() }}</span>
                                <div style="min-width: 0;">
                                    <div class="dash-activity-title">{{ user.username }}</div>
                                    <div class="dash-activity-sub">{{ user.email }}</div>
                                </div>
                            </div>
                            <span class="templates-badge is-info">{{ user.page_views }}</span>
                        </div>
                    </template>
                    <div v-else class="dash-empty"><?php echo html_escape(t('No user activity tracked')); ?></div>
                </div>
            </v-card>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Pages with Slow Load Times')); ?></h2>
                    <span class="dash-card-meta"><?php echo html_escape(t('Last 30 days - Top 10 slowest')); ?></span>
                </div>
                <div v-if="slowPages.length > 0" style="max-height: 360px; overflow: auto;">
                    <table class="page-table dash-table">
                        <thead>
                            <tr>
                                <th style="width: 50%;"><?php echo html_escape(t('Page')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Avg Load Time')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Server Time')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('DOM Ready')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Samples')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(pageItem, index) in slowPages" :key="index">
                                <td><code class="dash-code">{{ pageItem.page || '(unknown)' }}</code></td>
                                <td class="is-num" :class="getPerformanceTextColor(pageItem.avg_load_time || 0) === 'error' ? 'dash-text-error' : ''">{{ formatTime(pageItem.avg_load_time || 0) }}</td>
                                <td class="is-num">{{ formatTime(pageItem.avg_server_time || 0) }}</td>
                                <td class="is-num">{{ formatTime(pageItem.avg_dom_ready || 0) }}</td>
                                <td class="is-num"><span class="templates-badge">{{ pageItem.samples || 0 }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="dash-empty"><?php echo html_escape(t('No slow pages detected. All pages are loading quickly!')); ?></div>
            </v-card>
        </div>

        <div class="dash-stack">
            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Today\'s Traffic')); ?></h2>
                    <span class="templates-badge is-default"><?php echo html_escape(t('Live')); ?></span>
                </div>
                <div class="dash-card-body">
                    <div v-if="hasData">
                        <canvas ref="hourlyChartCanvas" height="80"></canvas>
                    </div>
                    <div v-else class="dash-empty"><?php echo html_escape(t('No traffic data for today yet.')); ?></div>
                </div>
            </v-card>

            <div class="dash-mini-stats">
                <v-card class="page-card dash-mini-card">
                    <div class="dash-mini-value">{{ formatNumber(analytics.page_views_today || 0) }}</div>
                    <div class="dash-mini-label"><?php echo html_escape(t('Page Views Today')); ?></div>
                </v-card>
                <v-card class="page-card dash-mini-card">
                    <div class="dash-mini-value">{{ formatNumber(analytics.active_users || 0) }}</div>
                    <div class="dash-mini-label"><?php echo html_escape(t('Active Users')); ?></div>
                    <div class="dash-mini-sub"><?php echo html_escape(t('Last hour')); ?></div>
                </v-card>
                <v-card class="page-card dash-mini-card">
                    <div class="dash-mini-value">{{ formatNumber(analytics.sessions_30d || 0) }}</div>
                    <div class="dash-mini-label"><?php echo html_escape(t('Sessions')); ?></div>
                    <div class="dash-mini-sub"><?php echo html_escape(t('Last 30 days')); ?></div>
                </v-card>
                <v-card class="page-card dash-mini-card">
                    <div class="dash-mini-value" :class="(analytics.errors_today || 0) > 0 ? 'is-error' : ''">{{ formatNumber(analytics.errors_today || 0) }}</div>
                    <div class="dash-mini-label"><?php echo html_escape(t('Errors Today')); ?></div>
                </v-card>
            </div>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Top Pages')); ?></h2>
                    <span class="dash-card-meta"><?php echo html_escape(t('Today')); ?></span>
                </div>
                <div v-if="topPages.length > 0" style="max-height: 280px; overflow: auto;">
                    <table class="page-table dash-table">
                        <thead>
                            <tr>
                                <th><?php echo html_escape(t('Page')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Views')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(pageItem, index) in topPages" :key="index">
                                <td><code class="dash-code">{{ pageItem.page }}</code></td>
                                <td class="is-num">{{ formatNumber(pageItem.views) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="dash-empty"><?php echo html_escape(t('No data available')); ?></div>
            </v-card>
        </div>
    </div>
</script>

<script type="text/x-template" id="api-logs-section-template">
    <div class="dash-grid-main is-reverse">
        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('API Logs Overview')); ?></h2>
            </div>
            <div v-if="hasData" class="dash-card-body">
                <div class="dash-stat-list">
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left"><?php echo html_escape(t('Total requests (last')); ?> {{ apiLogs.days }} <?php echo html_escape(t('days)')); ?></span>
                        <span class="dash-stat-row-val">{{ formatNumber(totals.total_requests) }}</span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left"><?php echo html_escape(t('Errors')); ?></span>
                        <span class="dash-stat-row-val" :class="totals.error_rate > 0 ? 'dash-text-error' : ''">
                            {{ formatNumber(totals.error_count) }}
                            <span class="dash-text-muted">({{ formatPercent(totals.error_rate, 2) }})</span>
                        </span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left"><?php echo html_escape(t('Average response time')); ?></span>
                        <span class="dash-stat-row-val">{{ formatSeconds(totals.avg_response_time) }}</span>
                    </div>
                </div>
            </div>
            <div v-else-if="apiLogs.not_summarised" class="dash-empty">
                <?php echo html_escape(t('API requests are logged, but not summarised yet.')); ?>
                <router-link to="/api-log-aggregates"><?php echo html_escape(t('API Log Aggregates')); ?></router-link>
            </div>
            <div v-else class="dash-empty"><?php echo html_escape(t('No API log data available for the selected period.')); ?></div>
        </v-card>

        <div class="dash-stack">
            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Top Endpoints')); ?></h2>
                </div>
                <div v-if="hasData && topEndpoints.length > 0" style="overflow: auto;">
                    <table class="page-table dash-table">
                        <thead>
                            <tr>
                                <th><?php echo html_escape(t('Method')); ?></th>
                                <th><?php echo html_escape(t('Endpoint')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Requests')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Errors')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Avg Time')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(endpoint, index) in topEndpoints" :key="index">
                                <td><span class="templates-badge is-info">{{ endpoint.method }}</span></td>
                                <td><code class="dash-code">{{ endpoint.uri }}</code></td>
                                <td class="is-num">{{ formatNumber(endpoint.total_requests) }}</td>
                                <td class="is-num" :class="endpoint.error_count > 0 ? 'dash-text-error' : ''">
                                    {{ formatNumber(endpoint.error_count) }}
                                    <span class="dash-text-muted">({{ formatPercent(endpoint.error_rate, 2) }})</span>
                                </td>
                                <td class="is-num">{{ formatSeconds(endpoint.avg_response_time) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="dash-empty"><?php echo html_escape(t('No endpoint data available.')); ?></div>
            </v-card>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Top Users / API Keys')); ?></h2>
                </div>
                <div v-if="hasData && topUsers.length > 0" style="overflow: auto;">
                    <table class="page-table dash-table">
                        <thead>
                            <tr>
                                <th><?php echo html_escape(t('User / Key')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Requests')); ?></th>
                                <th class="is-num"><?php echo html_escape(t('Errors')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(user, index) in topUsers" :key="index">
                                <td>
                                    <div class="dash-activity-title">{{ getApiUserDisplay(user) }}</div>
                                    <div v-if="user.api_key" class="dash-activity-sub">{{ user.api_key }}</div>
                                </td>
                                <td class="is-num">{{ formatNumber(user.total_requests) }}</td>
                                <td class="is-num" :class="user.error_count > 0 ? 'dash-text-error' : ''">
                                    {{ formatNumber(user.error_count) }}
                                    <span class="dash-text-muted">({{ formatPercent(user.error_rate, 2) }})</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="dash-empty"><?php echo html_escape(t('No user or API key data available.')); ?></div>
            </v-card>
        </div>
    </div>
</script>

<script type="text/x-template" id="activity-section-template">
    <div class="dash-grid-2">
        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('Recent Activity')); ?></h2>
                <a class="auth-link" style="font-size: 12.5px;" href="<?php echo html_escape(site_url('admin/audit_logs')); ?>"><?php echo html_escape(t('View all')); ?></a>
            </div>
            <div class="dash-card-body">
                <template v-if="activity && activity.length > 0">
                    <div v-for="(item, index) in activity" :key="index" class="dash-activity-row">
                        <v-icon small style="margin-top: 2px;" :color="item.type === 'project' ? 'primary' : 'success'">
                            {{ item.type === 'project' ? 'mdi-folder-outline' : 'mdi-history' }}
                        </v-icon>
                        <div style="min-width: 0;">
                            <div class="dash-activity-title">
                                <a v-if="item.project_id" :href="'<?php echo html_escape(site_url('editor/edit')); ?>/' + item.project_id">{{ item.description }}</a>
                                <template v-else>{{ item.description }}</template>
                            </div>
                            <div class="dash-activity-sub">{{ formatTimeUnix(item.timestamp) }} &middot; {{ item.user || '-' }}</div>
                        </div>
                    </div>
                </template>
                <div v-else class="dash-empty"><?php echo html_escape(t('No recent activity')); ?></div>
            </div>
        </v-card>

        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('User Overview')); ?></h2>
                <a class="auth-link" style="font-size: 12.5px;" href="<?php echo html_escape(site_url('admin/users')); ?>"><?php echo html_escape(t('Manage users')); ?></a>
            </div>
            <div class="dash-card-body">
                <div class="dash-stat-list">
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left">
                            <v-icon small color="primary">mdi-account-outline</v-icon>
                            <?php echo html_escape(t('Total users')); ?>
                        </span>
                        <span class="dash-stat-row-val">{{ formatNumber(users.total) }}</span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left">
                            <v-icon small color="success">mdi-account-check-outline</v-icon>
                            <?php echo html_escape(t('Active users (last 30 days)')); ?>
                        </span>
                        <span class="dash-stat-row-val">{{ formatNumber(users.active) }}</span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left">
                            <v-icon small color="info">mdi-account-plus-outline</v-icon>
                            <?php echo html_escape(t('New users (30 days)')); ?>
                        </span>
                        <span class="dash-stat-row-val">{{ formatNumber(users.recent_30_days) }}</span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left">
                            <v-icon small color="grey">mdi-account-off-outline</v-icon>
                            <?php echo html_escape(t('Users without projects')); ?>
                        </span>
                        <span class="dash-stat-row-val">{{ formatNumber(users.no_projects) }}</span>
                    </div>
                    <div class="dash-stat-row">
                        <span class="dash-stat-row-left">
                            <v-icon small color="warning">mdi-account-alert-outline</v-icon>
                            <?php echo html_escape(t('Pending activation')); ?>
                        </span>
                        <span class="dash-stat-row-val">{{ formatNumber(inactiveUsersCount) }}</span>
                    </div>
                </div>
            </div>
        </v-card>
    </div>
</script>

<script type="text/x-template" id="catalog-key-alert-template">
    <div v-if="warnings.length || keyMissing || result" class="dash-key-alerts">
        <div v-if="warnings.length" class="schemas-note dash-key-alert" :class="hasError ? 'is-error' : 'is-warning'" role="alert">
            <span class="dash-key-icon" aria-hidden="true">
                <v-icon size="24">{{ hasError ? 'mdi-alert-circle-outline' : 'mdi-alert-outline' }}</v-icon>
            </span>
            <div class="dash-key-body">
                <div class="dash-key-title"><?php echo html_escape(t('Catalog credentials key')); ?></div>
                <div v-for="warning in warnings" :key="warning.id" class="dash-key-msg">{{ warning.message }}</div>
                <div class="dash-key-foot"><?php echo html_escape(t('Details are written to the application log.')); ?></div>
            </div>
            <div v-if="canCreate" class="dash-key-actions">
                <v-btn class="page-btn dash-key-btn" outlined small :loading="creating" @click="createKey">
                    <?php echo html_escape(t('Create key now')); ?>
                </v-btn>
            </div>
        </div>
        <div v-else-if="keyMissing" class="schemas-note dash-key-alert is-info" role="status">
            <span class="dash-key-icon" aria-hidden="true">
                <v-icon size="24">mdi-key-outline</v-icon>
            </span>
            <div class="dash-key-body">
                <div class="dash-key-title"><?php echo html_escape(t('Catalog credentials key')); ?></div>
                <div class="dash-key-msg"><?php echo html_escape(t('The catalog credentials key has not been created yet. It is created when the first catalog API key is saved, or you can create it now.')); ?></div>
            </div>
            <div class="dash-key-actions">
                <v-btn class="page-btn dash-key-btn" outlined small :loading="creating" @click="createKey">
                    <?php echo html_escape(t('Create key now')); ?>
                </v-btn>
            </div>
        </div>
        <div v-if="result" class="schemas-note dash-key-alert is-single" :class="result.success ? 'is-success' : 'is-error'" role="status">
            <span class="dash-key-icon" aria-hidden="true">
                <v-icon size="18">{{ result.success ? 'mdi-check-circle-outline' : 'mdi-alert-circle-outline' }}</v-icon>
            </span>
            <div class="dash-key-body">
                <div class="dash-key-msg">{{ result.message }}</div>
            </div>
        </div>
    </div>
</script>

<script type="text/x-template" id="system-status-section-template">
    <div>
        <div class="dash-grid-2">
            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('System Information')); ?></h2>
                </div>
                <div class="dash-card-body">
                    <div class="dash-kv-grid">
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('PHP Version')); ?></div>
                            <div class="dash-kv-value">{{ system.php_version }}</div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('Operating System')); ?></div>
                            <div class="dash-kv-value">{{ system.os_type }}</div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('PHP Memory Limit')); ?></div>
                            <div class="dash-kv-value">{{ system.memory_limit }}</div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('Upload Limit')); ?></div>
                            <div class="dash-kv-value">{{ system.upload_limit }}</div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('Post Limit')); ?></div>
                            <div class="dash-kv-value">{{ system.post_limit }}</div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('PHP Timezone')); ?></div>
                            <div class="dash-kv-value">{{ system.timezone }}</div>
                        </div>
                    </div>
                </div>
            </v-card>

            <v-card class="page-card schemas-section">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('FastAPI Status')); ?></h2>
                </div>
                <div class="dash-card-body">
                    <div class="dash-status-head">
                        <v-icon size="24" :color="fastapiStatus.color">{{ fastapiStatus.icon }}</v-icon>
                        <div>
                            <div class="dash-status-title">{{ fastapiStatus.label }}</div>
                            <div class="dash-status-sub">{{ fastapiStatus.message }}</div>
                        </div>
                    </div>

                    <div class="dash-kv-grid" style="margin-bottom: 14px;">
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('FastAPI URL')); ?></div>
                            <div class="dash-kv-value"><code class="dash-code">{{ fastapiStatus.base_url || '<?php echo html_escape(t('Not configured')); ?>' }}</code></div>
                        </div>
                        <div>
                            <div class="dash-kv-label"><?php echo html_escape(t('Queue Size')); ?></div>
                            <div class="dash-kv-value">{{ queueSize !== null ? queueSize : '<?php echo html_escape(t('N/A')); ?>' }}</div>
                        </div>
                    </div>

                    <div class="dash-kv-label" style="margin-bottom: 6px;"><?php echo html_escape(t('Recent Jobs')); ?></div>
                    <div v-if="hasFastApiJobs" style="max-height: 220px; overflow: auto; margin-bottom: 12px; border: 1px solid #eef0f5; border-radius: 6px;">
                        <table class="page-table dash-table">
                            <thead>
                                <tr>
                                    <th><?php echo html_escape(t('Job ID')); ?></th>
                                    <th><?php echo html_escape(t('Type')); ?></th>
                                    <th><?php echo html_escape(t('Status')); ?></th>
                                    <th><?php echo html_escape(t('Created')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="job in fastapiJobs" :key="job.jobid">
                                    <td><code class="dash-code">{{ job.jobid }}</code></td>
                                    <td>{{ job.jobtype }}</td>
                                    <td>{{ job.status }}</td>
                                    <td>{{ formatIsoDate(job.created_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="dash-text-muted" style="margin-bottom: 12px;"><?php echo html_escape(t('No active jobs.')); ?></div>

                    <template v-if="fastapiStatus.details">
                        <div class="dash-kv-label" style="margin-bottom: 4px;"><?php echo html_escape(t('Raw Response')); ?></div>
                        <pre class="dash-pre">{{ fastapiStatus.details }}</pre>
                    </template>
                </div>
            </v-card>
        </div>

        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('Disk Space Usage')); ?></h2>
                <span v-if="diskSpace && diskSpace.available" class="dash-card-meta">{{ diskSpace.storage_path }}</span>
            </div>
            <div v-if="diskSpace && diskSpace.available" class="dash-card-body">
                <div class="dash-kv-grid is-4">
                    <div>
                        <div class="dash-kv-label"><?php echo html_escape(t('Total space')); ?></div>
                        <div class="dash-kv-value">{{ diskSpace.total_formatted }}</div>
                    </div>
                    <div>
                        <div class="dash-kv-label"><?php echo html_escape(t('Used space')); ?></div>
                        <div class="dash-kv-value">{{ diskSpace.used_formatted }}</div>
                    </div>
                    <div>
                        <div class="dash-kv-label"><?php echo html_escape(t('Free space')); ?></div>
                        <div class="dash-kv-value">{{ diskSpace.free_formatted }}</div>
                    </div>
                    <div>
                        <div class="dash-kv-label"><?php echo html_escape(t('Usage')); ?> ({{ diskSpace.percentage }}%)</div>
                        <v-progress-linear
                            :value="diskSpace.percentage"
                            :color="diskSpaceColor"
                            height="10"
                            rounded
                            style="margin-top: 6px;"
                        ></v-progress-linear>
                    </div>
                </div>
            </div>
            <div v-else class="dash-empty">
                {{ diskSpace && diskSpace.error ? diskSpace.error : '<?php echo html_escape(t('Disk space information unavailable')); ?>' }}
            </div>
        </v-card>
    </div>
</script>

<script type="text/x-template" id="attention-section-template">
    <v-card v-if="items.length > 0" class="page-card schemas-section" style="margin-bottom: 16px;">
        <div class="page-card-head">
            <h2 class="page-card-title"><?php echo html_escape(t('Needs attention')); ?></h2>
        </div>
        <div class="dash-card-body">
            <div class="dash-stat-list">
                <div v-for="item in items" :key="item.id" class="dash-stat-row">
                    <span class="dash-stat-row-left">
                        <v-icon small :color="itemColor(item)" :aria-label="item.level">{{ itemIcon(item) }}</v-icon>
                        <span><strong>{{ item.title }}</strong><span v-if="item.message" class="dash-text-muted"> &middot; {{ item.message }}</span></span>
                    </span>
                    <a v-if="item.link && isAdmin" class="auth-link" style="font-size: 12.5px; white-space: nowrap;" :href="itemUrl(item)"><?php echo html_escape(t('Open')); ?></a>
                </div>
            </div>
        </div>
    </v-card>
    <div v-else-if="!otherProblem" class="schemas-note is-success" role="status">
        <v-icon small>mdi-check-circle-outline</v-icon>
        <div><?php echo html_escape(t('No problems found.')); ?></div>
    </div>
</script>

<script type="text/x-template" id="project-storage-section-template">
    <div class="dash-grid-2">
        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('Storage by owner')); ?></h2>
                <span class="dash-card-meta"><?php echo html_escape(t('Top 5')); ?></span>
            </div>
            <div v-if="storage.owners.length > 0" style="overflow: auto;">
                <table class="page-table dash-table">
                    <thead>
                        <tr>
                            <th><?php echo html_escape(t('Owner')); ?></th>
                            <th class="is-num"><?php echo html_escape(t('Projects')); ?></th>
                            <th class="is-num"><?php echo html_escape(t('Size')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(owner, index) in storage.owners" :key="index">
                            <td>{{ ownerName(owner) }}</td>
                            <td class="is-num">{{ formatNumber(owner.projects) }}</td>
                            <td class="is-num">{{ owner.size_formatted }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="dash-empty"><?php echo html_escape(t('No data available')); ?></div>
        </v-card>

        <v-card class="page-card schemas-section">
            <div class="page-card-head">
                <h2 class="page-card-title"><?php echo html_escape(t('Largest projects')); ?></h2>
                <span class="dash-card-meta"><?php echo html_escape(t('Top 5')); ?></span>
            </div>
            <div v-if="storage.projects.length > 0" style="overflow: auto;">
                <table class="page-table dash-table">
                    <thead>
                        <tr>
                            <th><?php echo html_escape(t('Project')); ?></th>
                            <th><?php echo html_escape(t('Owner')); ?></th>
                            <th class="is-num"><?php echo html_escape(t('Size')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="project in storage.projects" :key="project.id">
                            <td>
                                <a :href="projectUrl(project)">{{ project.title || project.id }}</a>
                                <span v-if="project.version" class="dash-text-muted">v{{ project.version }}</span>
                            </td>
                            <td>{{ ownerName(project) }}</td>
                            <td class="is-num">{{ project.size_formatted }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="dash-empty"><?php echo html_escape(t('No data available')); ?></div>
        </v-card>
    </div>
</script>

<script type="text/x-template" id="dashboard-home-template">
    <div style="position: relative;">
        <div class="projects-head">
            <div>
                <h1 class="projects-title">
                    <?php echo html_escape(t('Dashboard')); ?>
                    <?php if (defined('APP_VERSION')): ?>
                        <span class="admin-version-badge">v<?php echo html_escape(APP_VERSION); ?></span>
                    <?php endif; ?>
                </h1>
                <p class="projects-sub" v-if="lastUpdated">
                    <?php echo html_escape(t('Last updated')); ?>: {{ lastUpdated }}
                </p>
            </div>
            <div class="projects-head-actions">
                <v-btn class="page-btn" outlined small :to="{ path: '/api-log-aggregates' }">
                    <v-icon left small>mdi-traffic-light</v-icon>
                    <?php echo html_escape(t('API Log Aggregates')); ?>
                </v-btn>
                <v-btn class="page-btn" outlined small :to="{ path: '/analytics-aggregates' }">
                    <v-icon left small>mdi-table</v-icon>
                    <?php echo html_escape(t('Analytics Aggregates')); ?>
                </v-btn>
                <v-btn
                    class="page-btn"
                    outlined
                    small
                    @click="refreshDashboard"
                    :loading="refreshing"
                    :disabled="refreshing"
                    :title="'<?php echo html_escape(t('Refresh')); ?>'"
                    :aria-label="'<?php echo html_escape(t('Refresh')); ?>'"
                >
                    <v-icon small>mdi-refresh</v-icon>
                </v-btn>
            </div>
        </div>

        <div v-if="loadError" class="schemas-note is-error" role="alert">
            <v-icon small>mdi-alert-circle-outline</v-icon>
            <div><?php echo html_escape(t('The dashboard could not be loaded. The numbers below may be missing or out of date.')); ?></div>
        </div>

        <catalog-key-alert @checked="keyProblem = $event"></catalog-key-alert>

        <attention-section
            v-if="stats.attention"
            :items="stats.attention"
            :other-problem="keyProblem || loadError"
        ></attention-section>

        <dashboard-overview :stats="stats"></dashboard-overview>

        <template v-if="hasAnalytics">
            <analytics-section
                :analytics="safeAnalytics"
                :top-users="analyticsTopUsers"
                :top-pages="analyticsTopPages"
            ></analytics-section>
        </template>
        <div v-else-if="!loading" class="schemas-note is-info" role="status">
            <v-icon small>mdi-information-outline</v-icon>
            <div><?php echo html_escape(t('Analytics data is not available. Please ensure tracking is configured.')); ?></div>
        </div>

        <project-storage-section
            v-if="stats.storage.available"
            :storage="stats.storage"
        ></project-storage-section>

        <activity-section
            :activity="stats.activity"
            :users="stats.users"
        ></activity-section>

        <system-status-section
            :system="safeSystem"
            :fastapi-status="fastApiStatus"
            :fastapi-jobs="fastApiJobsList"
            :has-fastapi-jobs="hasFastApiJobs"
            :disk-space="stats.disk_space"
            :queue-size="fastApiJobsInfo.queue_size"
        ></system-status-section>

        <api-logs-section
            v-if="hasApiLogs"
            :api-logs="safeApiLogs"
        ></api-logs-section>

        <v-overlay :value="loading" absolute>
            <v-progress-circular indeterminate color="primary" size="40"></v-progress-circular>
        </v-overlay>
    </div>
</script>

<script type="text/x-template" id="analytics-aggregates-template">
    <div>
        <router-link to="/" class="members-back">
            <v-icon small>mdi-arrow-left</v-icon>
            <span><?php echo html_escape(t('Back to Dashboard')); ?></span>
        </router-link>

        <div class="projects-head">
            <div>
                <h1 class="projects-title"><?php echo html_escape(t('Analytics Aggregation')); ?></h1>
                <p class="projects-sub"><?php echo html_escape(t('Manage analytics aggregation jobs and view status.')); ?></p>
            </div>
            <div class="projects-head-actions">
                <v-btn class="page-btn" outlined small :to="{ path: '/api-log-aggregates' }">
                    <v-icon left small>mdi-traffic-light</v-icon>
                    <?php echo html_escape(t('API Log Aggregates')); ?>
                </v-btn>
                <v-btn class="page-btn" outlined small @click="refreshStatus" :loading="loadingStatus" :disabled="loadingStatus" :aria-label="'<?php echo html_escape(t('Refresh')); ?>'">
                    <v-icon small>mdi-refresh</v-icon>
                </v-btn>
            </div>
        </div>

        <div class="dash-grid-main">
            <div class="dash-stack">
                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title"><?php echo html_escape(t('Aggregation Status')); ?></h2>
                    </div>
                    <div class="dash-card-body" v-if="loadingStatus">
                        <v-skeleton-loader type="table-heading, text, table-tbody"></v-skeleton-loader>
                    </div>
                    <div class="dash-card-body" v-else-if="statusError">
                        <div class="schemas-note is-error" role="alert">{{ statusError }}</div>
                    </div>
                    <table v-else class="page-table dash-table">
                        <tbody>
                            <tr>
                                <th><?php echo html_escape(t('Last Aggregated Date')); ?></th>
                                <td class="is-num">{{ statusDisplay.lastAggregated }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('Total Raw Events')); ?></th>
                                <td class="is-num">{{ statusDisplay.totalRawEvents }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('Aggregated Day Rows')); ?></th>
                                <td class="is-num">{{ statusDisplay.aggregatedDays }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('Events Pending Cleanup')); ?></th>
                                <td class="is-num" :class="statusDisplay.oldEvents > 0 ? 'dash-text-error' : ''">{{ statusDisplay.oldEventsFormatted }}</td>
                            </tr>
                        </tbody>
                    </table>
                </v-card>

                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title"><?php echo html_escape(t('Run Aggregation')); ?></h2>
                    </div>
                    <div class="dash-card-body">
                        <div v-if="successMessage" class="schemas-note is-info" role="status">{{ successMessage }}</div>
                        <div v-if="runError" class="schemas-note is-error" role="alert">{{ runError }}</div>

                        <v-checkbox
                            v-model="includeCleanup"
                            dense
                            hide-details
                            style="margin-top: 0; margin-bottom: 16px;"
                            :label="'<?php echo html_escape(t('Also run cleanup (archive and purge raw data older than 90 days)')); ?>'"
                        ></v-checkbox>

                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="runAggregation" :loading="running" :disabled="running">
                            <v-icon left small>mdi-play</v-icon>
                            <?php echo html_escape(t('Start Aggregation')); ?>
                        </v-btn>
                    </div>
                </v-card>
            </div>

            <v-card class="page-card schemas-section" style="align-self: start;">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Notes')); ?></h2>
                </div>
                <div class="dash-card-body">
                    <ul class="dash-notes-list">
                        <li><?php echo html_escape(t('Aggregation processes raw analytics events into daily summaries for performance.')); ?></li>
                        <li><?php echo html_escape(t('To keep dashboards accurate, run aggregation regularly (daily via cron recommended).')); ?></li>
                        <li><?php echo html_escape(t('Cleanup archives raw logs older than 90 days before removing them.')); ?></li>
                        <li><?php echo html_escape(t('Run via CLI:')); ?> <code class="dash-code">php index.php api/analytics/aggregate</code></li>
                        <li><?php echo html_escape(t('use API:')); ?> <code class="dash-code"><?php echo html_escape(site_url('api/analytics/aggregate')); ?></code></li>
                    </ul>
                </div>
            </v-card>
        </div>
    </div>
</script>

<script type="text/x-template" id="api-logs-aggregates-template">
    <div style="position: relative;">
        <router-link to="/" class="members-back">
            <v-icon small>mdi-arrow-left</v-icon>
            <span><?php echo html_escape(t('Back to Dashboard')); ?></span>
        </router-link>

        <div class="projects-head">
            <div>
                <h1 class="projects-title"><?php echo html_escape(t('API Logs Aggregation')); ?></h1>
                <p class="projects-sub"><?php echo html_escape(t('Summarize API request logs for dashboard reporting.')); ?></p>
            </div>
            <div class="projects-head-actions">
                <v-btn class="page-btn" outlined small :to="{ path: '/analytics-aggregates' }">
                    <v-icon left small>mdi-table</v-icon>
                    <?php echo html_escape(t('Analytics Aggregates')); ?>
                </v-btn>
                <v-btn class="page-btn" outlined small @click="refreshStatus" :loading="loadingStatus" :disabled="loadingStatus" :aria-label="'<?php echo html_escape(t('Refresh')); ?>'">
                    <v-icon small>mdi-refresh</v-icon>
                </v-btn>
            </div>
        </div>

        <div class="dash-grid-main">
            <div class="dash-stack">
                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title"><?php echo html_escape(t('Aggregation Status')); ?></h2>
                    </div>
                    <div class="dash-card-body" v-if="loadingStatus">
                        <v-skeleton-loader type="table-heading, text, table-tbody"></v-skeleton-loader>
                    </div>
                    <div class="dash-card-body" v-else-if="statusError">
                        <div class="schemas-note is-error" role="alert">{{ statusError }}</div>
                    </div>
                    <div class="dash-card-body" v-else-if="statusData && statusData.available === false">
                        <div class="schemas-note is-info" role="status">{{ statusData.message || '<?php echo html_escape(t('API logs tables are unavailable.')); ?>' }}</div>
                    </div>
                    <table v-else-if="statusData && statusData.available" class="page-table dash-table">
                        <tbody>
                            <tr>
                                <th><?php echo html_escape(t('Last Aggregated Date')); ?></th>
                                <td class="is-num">{{ statusDisplay.lastAggregated }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('Total Raw Logs')); ?></th>
                                <td class="is-num">{{ statusDisplay.totalRawLogs }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('Daily Rollup Rows')); ?></th>
                                <td class="is-num">{{ statusDisplay.dailyRows }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('IP Rollup Rows')); ?></th>
                                <td class="is-num">{{ statusDisplay.ipRows }}</td>
                            </tr>
                            <tr>
                                <th><?php echo html_escape(t('User/API Key Rows')); ?></th>
                                <td class="is-num">{{ statusDisplay.userRows }}</td>
                            </tr>
                        </tbody>
                    </table>
                </v-card>

                <v-card class="page-card schemas-section">
                    <div class="page-card-head">
                        <h2 class="page-card-title"><?php echo html_escape(t('Run API Logs Aggregation')); ?></h2>
                    </div>
                    <div class="dash-card-body">
                        <div v-if="successMessage" class="schemas-note is-info" role="status">{{ successMessage }}</div>
                        <div v-if="runError" class="schemas-note is-error" role="alert">{{ runError }}</div>

                        <v-btn class="page-btn page-btn-primary" color="primary" depressed small @click="runAggregation" :loading="running" :disabled="running">
                            <v-icon left small>mdi-play</v-icon>
                            <?php echo html_escape(t('Start Aggregation')); ?>
                        </v-btn>
                    </div>
                </v-card>
            </div>

            <v-card class="page-card schemas-section" style="align-self: start;">
                <div class="page-card-head">
                    <h2 class="page-card-title"><?php echo html_escape(t('Notes')); ?></h2>
                </div>
                <div class="dash-card-body">
                    <ul class="dash-notes-list">
                        <li><?php echo html_escape(t('Rollups generate daily summaries for API endpoints, IP addresses, and users.')); ?></li>
                        <li><?php echo html_escape(t('Run regularly to keep dashboard metrics accurate (cron recommended).')); ?></li>
                        <li><?php echo html_escape(t('Run via CLI:')); ?> <code class="dash-code">php index.php api/analytics/api_logs_aggregate</code></li>
                        <li><?php echo html_escape(t('Use API:')); ?> <code class="dash-code"><?php echo html_escape(site_url('api/analytics/api_logs_aggregate')); ?></code></li>
                    </ul>
                </div>
            </v-card>
        </div>

        <v-overlay :value="running" absolute>
            <v-progress-circular indeterminate color="primary" size="40"></v-progress-circular>
        </v-overlay>
    </div>
</script>

<div id="app" data-app>
  <div class="wrapper">
    <v-app>
      <vue-global-site-header></vue-global-site-header>
      <global-sidebar active="admin"></global-sidebar>

      <div class="container-fluid projects-page admin-page dash-page" v-cloak>
        <?php $this->load->view('admin/_nav', array('active' => 'dashboard')); ?>
        <router-view></router-view>
      </div>
    </v-app>
  </div>
</div>

<!-- Vue.js and Vuetify -->
<script src="<?php echo base_url('vue-app/assets/vue.min.js'); ?>"></script>
<script src="<?php echo base_url('vue-app/assets/vue-router.min.js'); ?>"></script>
<script src="<?php echo base_url('vue-app/assets/vuetify.min.js'); ?>"></script>
<script src="<?php echo base_url('vue-app/assets/vue-i18n.min.js'); ?>"></script>
<script src="<?php echo base_url('vue-app/assets/axios.min.js'); ?>"></script>
<script src="<?php echo base_url('vue-app/assets/chart.min.js'); ?>"></script>
<script>
<?php echo $this->load->view('editor_common/global-site-header-component.js', null, true); ?>
<?php echo $this->load->view('editor_common/global-sidebar-component.js', null, true); ?>

const dashboard_i18n = new VueI18n({
    locale: 'default',
    messages: { default: <?php echo json_encode($translations, JSON_HEX_APOS | JSON_HEX_TAG); ?> }
});
</script>
<script>
window.DashboardI18n = {
    PAGE_VIEWS: '<?php echo t('Page Views'); ?>',
    LOAD_TIME: '<?php echo t('Load Time'); ?>',
    SERVER_TIME: '<?php echo t('Server Time'); ?>',
    TIME_MS: '<?php echo t('Time (ms)'); ?>',
    DATE: '<?php echo t('Date'); ?>',
    ANONYMOUS: '<?php echo t('Anonymous'); ?>',
    USER: '<?php echo t('User'); ?>',
    API_KEY: '<?php echo t('API Key'); ?>',
    JUST_NOW: '<?php echo t('Just now'); ?>',
    MINUTES_AGO: '<?php echo t('minutes ago'); ?>',
    HOURS_AGO: '<?php echo t('hours ago'); ?>'
};
</script>
<script src="<?php echo base_url('javascript/dashboard-components.js'); ?>"></script>

<script>
const formattingMixin = {
    methods: {
        formatNumber(value) {
            const number = Number(value || 0);
            if (Number.isNaN(number)) {
                return value;
            }
            return number.toLocaleString();
        },
        formatSeconds(seconds) {
            if (seconds === null || seconds === undefined) {
                return '—';
            }
            const value = Number(seconds);
            if (Number.isNaN(value)) {
                return seconds;
            }
            if (Math.abs(value) < 1) {
                return Math.round(value * 1000) + ' ms';
            }
            return value.toFixed(2) + ' s';
        },
        formatPercent(value, decimals = 1) {
            const number = Number(value || 0);
            return (number * 100).toFixed(decimals) + '%';
        },
        formatIsoDate(value) {
            if (!value) {
                return '';
            }
            try {
                const date = new Date(value);
                if (isNaN(date.getTime())) {
                    return value;
                }
                return date.toLocaleString();
            } catch (e) {
                return value;
            }
        }
    }
};

const DashboardOverview = {
    template: '#dashboard-overview-template',
    props: {
        stats: {
            type: Object,
            required: true
        }
    }
};

const AnalyticsSection = {
    template: '#analytics-section-template',
    mixins: [formattingMixin],
    props: {
        analytics: {
            type: Object,
            required: true
        },
        topUsers: {
            type: Array,
            default: () => []
        },
        topPages: {
            type: Array,
            default: () => []
        }
    },
    data() {
        return {
            trafficChart: null,
            hourlyChart: null
        };
    },
    computed: {
        hasData() {
            return Array.isArray(this.analytics && this.analytics.traffic_chart) && this.analytics.traffic_chart.length > 0;
        },
        slowPages() {
            const performance = this.analytics && this.analytics.performance;
            return performance && Array.isArray(performance.avg_load_times) ? performance.avg_load_times : [];
        }
    },
    watch: {
        analytics: {
            handler() {
                this.refreshCharts();
            },
            deep: true,
            immediate: true
        }
    },
    methods: {
        refreshCharts() {
            this.$nextTick(() => {
                this.updateTrafficChart();
                this.updateHourlyChart();
            });
        },
        destroyCharts() {
            if (this.trafficChart) {
                this.trafficChart.destroy();
                this.trafficChart = null;
            }
            if (this.hourlyChart) {
                this.hourlyChart.destroy();
                this.hourlyChart = null;
            }
        },
        updateTrafficChart() {
            const canvas = this.$refs.trafficChartCanvas;
            const ChartLib = window.Chart;
            if (!canvas || !ChartLib) {
                return;
            }
            if (this.trafficChart) {
                this.trafficChart.destroy();
                this.trafficChart = null;
            }
            const chartData = Array.isArray(this.analytics && this.analytics.traffic_chart) ? this.analytics.traffic_chart : [];
            const labels = [];
            const values = [];
            // The server sends all 30 days; using the browser's date could shift them by a day
            chartData.forEach(item => {
                const parts = item.date.split('-').map(Number);
                labels.push(new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
                values.push(parseInt(item.views, 10) || 0);
            });
            const ctx = canvas.getContext('2d');
            this.trafficChart = new ChartLib(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: '<?php echo t('Page Views'); ?>',
                        data: values,
                        borderColor: '#1976D2',
                        backgroundColor: 'rgba(25, 118, 210, 0.1)',
                        tension: 0.4,
                        fill: true,
                        pointRadius: 3,
                        pointHoverRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            padding: 12,
                            titleFont: { size: 14 },
                            bodyFont: { size: 13 }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 },
                            grid: { color: 'rgba(0, 0, 0, 0.05)' }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { maxRotation: 45, minRotation: 45 }
                        }
                    }
                }
            });
        },
        updateHourlyChart() {
            const canvas = this.$refs.hourlyChartCanvas;
            const ChartLib = window.Chart;
            if (!canvas || !ChartLib) {
                return;
            }
            if (this.hourlyChart) {
                this.hourlyChart.destroy();
                this.hourlyChart = null;
            }
            const chartData = Array.isArray(this.analytics && this.analytics.hourly_traffic) ? this.analytics.hourly_traffic : [];
            const labels = [];
            const values = [];
            for (let i = 0; i < 24; i++) {
                const found = chartData.find(item => parseInt(item.hour, 10) === i);
                if (i === 0) {
                    labels.push('12 AM');
                } else if (i < 12) {
                    labels.push(i + ' AM');
                } else if (i === 12) {
                    labels.push('12 PM');
                } else {
                    labels.push((i - 12) + ' PM');
                }
                values.push(found ? parseInt(found.views, 10) : 0);
            }
            const ctx = canvas.getContext('2d');
            this.hourlyChart = new ChartLib(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: '<?php echo t('Page Views'); ?>',
                        data: values,
                        borderColor: '#4CAF50',
                        backgroundColor: 'rgba(76, 175, 80, 0.1)',
                        tension: 0.4,
                        fill: true,
                        pointRadius: 2,
                        pointHoverRadius: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            padding: 8,
                            titleFont: { size: 12 },
                            bodyFont: { size: 11 }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0 },
                            grid: { color: 'rgba(0, 0, 0, 0.05)' }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { maxRotation: 45, minRotation: 45, maxTicksLimit: 12 }
                        }
                    }
                }
            });
        },
        formatTime(ms) {
            if (!ms || ms === 0) return '0ms';
            if (ms < 1000) return Math.round(ms) + 'ms';
            const seconds = (ms / 1000).toFixed(1);
            return seconds + 's';
        },
        getPerformanceColor(ms) {
            if (!ms || ms === 0) return 'grey--text';
            if (ms < 1000) return 'success--text';
            if (ms < 3000) return 'warning--text';
            return 'error--text';
        },
        getPerformanceTextColor(ms) {
            if (!ms || ms === 0) return '';
            if (ms < 1000) return 'success';
            if (ms < 3000) return 'warning';
            return 'error';
        }
    },
    beforeDestroy() {
        this.destroyCharts();
    }
};

const ApiLogsSection = {
    template: '#api-logs-section-template',
    mixins: [formattingMixin],
    props: {
        apiLogs: {
            type: Object,
            required: true
        }
    },
    computed: {
        hasData() {
            return !!(this.apiLogs && this.apiLogs.has_data);
        },
        totals() {
            return this.apiLogs && this.apiLogs.totals ? this.apiLogs.totals : {
                total_requests: 0,
                success_count: 0,
                error_count: 0,
                avg_response_time: null,
                error_rate: 0
            };
        },
        topEndpoints() {
            return this.apiLogs && Array.isArray(this.apiLogs.top_endpoints) ? this.apiLogs.top_endpoints : [];
        },
        topUsers() {
            return this.apiLogs && Array.isArray(this.apiLogs.top_users) ? this.apiLogs.top_users : [];
        }
    },
    methods: {
        getApiUserDisplay(user) {
            if (!user) {
                return '<?php echo t('Anonymous'); ?>';
            }
            if (user.display_name) {
                return user.display_name;
            }
            if (user.username) {
                return user.username;
            }
            if (user.user_id && user.user_id !== 0) {
                return '<?php echo t('User'); ?> #' + user.user_id;
            }
            if (user.api_key) {
                return '<?php echo t('API Key'); ?> ' + user.api_key;
            }
            return '<?php echo t('Anonymous'); ?>';
        }
    }
};

const ActivitySection = {
    template: '#activity-section-template',
    mixins: [formattingMixin],
    props: {
        activity: {
            type: Array,
            default: () => []
        },
        users: {
            type: Object,
            required: true
        }
    },
    computed: {
        inactiveUsersCount() {
            const statuses = Array.isArray(this.users && this.users.by_status) ? this.users.by_status : [];
            const inactive = statuses.find(status => status.status === 'inactive');
            return inactive ? inactive.count : 0;
        }
    },
    methods: {
        formatTimeUnix(timestamp) {
            if (!timestamp) {
                return '';
            }
            const date = new Date(parseInt(timestamp, 10) * 1000);
            const now = new Date();
            const diff = now - date;
            if (diff < 60000) {
                return '<?php echo t('Just now'); ?>';
            } else if (diff < 3600000) {
                const mins = Math.floor(diff / 60000);
                return mins + ' <?php echo t('minutes ago'); ?>';
            } else if (diff < 86400000) {
                const hours = Math.floor(diff / 3600000);
                return hours + ' <?php echo t('hours ago'); ?>';
            }
            return date.toLocaleDateString();
        }
    }
};

const SystemStatusSection = {
    template: '#system-status-section-template',
    mixins: [formattingMixin],
    props: {
        system: {
            type: Object,
            required: true
        },
        fastapiStatus: {
            type: Object,
            required: true
        },
        fastapiJobs: {
            type: Array,
            default: () => []
        },
        hasFastApiJobs: {
            type: Boolean,
            default: false
        },
        diskSpace: {
            type: Object,
            required: true
        },
        queueSize: {
            type: [Number, String],
            default: null
        }
    },
    computed: {
        fastapiJobsList() {
            return Array.isArray(this.fastapiJobs) ? this.fastapiJobs : [];
        },
        diskSpaceColor() {
            if (!this.diskSpace || !this.diskSpace.available) {
                return 'grey';
            }
            switch (this.diskSpace.status) {
                case 'critical':
                    return 'error';
                case 'warning':
                    return 'warning';
                default:
                    return 'success';
            }
        }
    }
};

const AttentionSection = {
    template: '#attention-section-template',
    props: {
        items: {
            type: Array,
            required: true
        },
        otherProblem: {
            type: Boolean,
            default: false
        }
    },
    computed: {
        isAdmin() {
            return !!(CI.user_info && CI.user_info.is_admin);
        }
    },
    methods: {
        itemColor(item) {
            return { error: 'error', warning: 'warning' }[item.level] || 'info';
        },
        itemIcon(item) {
            return { error: 'mdi-alert-circle-outline', warning: 'mdi-alert-outline' }[item.level] || 'mdi-information-outline';
        },
        itemUrl(item) {
            return '<?php echo site_url(); ?>'.replace(/\/+$/, '') + '/' + item.link;
        }
    }
};

const ProjectStorageSection = {
    template: '#project-storage-section-template',
    mixins: [formattingMixin],
    props: {
        storage: {
            type: Object,
            required: true
        }
    },
    methods: {
        ownerName(row) {
            if (row.owner) {
                return row.owner;
            }
            return row.owner_id ? '<?php echo t('Deleted user'); ?> ' + row.owner_id : '-';
        },
        projectUrl(project) {
            return '<?php echo site_url('editor/edit'); ?>/' + project.id;
        }
    }
};

Vue.component('dashboard-overview', DashboardOverview);
Vue.component('analytics-section', AnalyticsSection);
Vue.component('api-logs-section', ApiLogsSection);
Vue.component('activity-section', ActivitySection);
Vue.component('system-status-section', SystemStatusSection);
Vue.component('project-storage-section', ProjectStorageSection);
Vue.component('attention-section', AttentionSection);

const CatalogKeyAlert = {
    template: '#catalog-key-alert-template',
    data() {
        return { warnings: [], canCreate: false, keyMissing: false, creating: false, result: null };
    },
    computed: {
        hasError() {
            return this.warnings.some(w => w.level === 'error');
        }
    },
    mounted() {
        this.load();
    },
    methods: {
        async load() {
            try {
                const response = await axios.get('<?php echo site_url('api/dashboard/catalog_key'); ?>');
                const data = response.data && response.data.success ? (response.data.data || {}) : {};
                this.warnings = data.warnings || [];
                this.canCreate = !!data.can_create;
                this.keyMissing = !!data.key_missing;
            } catch (error) {
                // Not a site administrator (403) or check unavailable: show nothing
                this.warnings = [];
                this.canCreate = false;
                this.keyMissing = false;
            }
            this.$emit('checked', this.warnings.length > 0);
        },
        async createKey() {
            this.creating = true;
            this.result = null;
            try {
                const response = await axios.post('<?php echo site_url('api/dashboard/catalog_key'); ?>');
                this.result = { success: !!response.data.success, message: response.data.message };
            } catch (error) {
                const data = error.response && error.response.data ? error.response.data : {};
                this.result = { success: false, message: data.message || <?php echo json_encode(t('The catalog credentials key could not be created.')); ?> };
            }
            this.creating = false;
            await this.load();
        }
    }
};
Vue.component('catalog-key-alert', CatalogKeyAlert);

const DashboardHome = {
    template: '#dashboard-home-template',
    data() {
        return {
            loading: true,
            refreshing: false,
            loadError: false,
            keyProblem: false,
            lastUpdated: null,
            liveRefreshInterval: null,
            liveRefreshEnabled: true,
            stats: {
                projects: {
                    total: 0,
                    by_type: [],
                    unset: 0,
                    draft: 0,
                    complete: 0,
                    archived: 0,
                    recent_30_days: 0,
                    this_month: 0
                },
                users: {
                    total: 0,
                    active: 0,
                    this_month: 0,
                    recent_30_days: 0,
                    by_status: [],
                    top_active: [],
                    no_projects: 0 // Added for users without projects
                },
                storage: {
                    available: false,
                    total_size: 0,
                    total_size_formatted: '0 B',
                    file_count: 0,
                    not_counted: 0,
                    owners: [],
                    projects: []
                },
                disk_space: {
                    total: 0,
                    total_formatted: 'N/A',
                    free: 0,
                    free_formatted: 'N/A',
                    used: 0,
                    used_formatted: 'N/A',
                    percentage: 0,
                    status: 'ok',
                    storage_path: '',
                    available: false
                },
                attention: null,
                activity: [],
                analytics: null,
                api_logs: null,
                fastapi: null,
                fastapi_jobs: null,
                system: null
            }
        };
    },
    computed: {
        hasAnalytics() {
            return !this.loading && this.stats.analytics !== null && this.stats.analytics !== undefined;
        },
        safeAnalytics() {
            return this.stats.analytics || {
                page_views_today: 0,
                active_users: 0,
                sessions_30d: 0,
                errors_today: 0,
                top_pages: [],
                top_user_agents: [],
                traffic_chart: [],
                hourly_traffic: [],
                top_users: [],
                performance: null
            };
        },
        analyticsTopPages() {
            if (!this.stats || !this.stats.analytics || !this.stats.analytics.top_pages) {
                return [];
            }
            return this.stats.analytics.top_pages;
        },
        analyticsTopUserAgents() {
            if (!this.stats || !this.stats.analytics || !this.stats.analytics.top_user_agents) {
                return [];
            }
            return this.stats.analytics.top_user_agents;
        },
        analyticsTopUsers() {
            if (!this.stats || !this.stats.analytics || !this.stats.analytics.top_users) {
                return [];
            }
            return this.stats.analytics.top_users;
        },
        inactiveUsersCount() {
            if (!this.stats || !this.stats.users || !this.stats.users.by_status) {
                return 0;
            }
            const inactive = this.stats.users.by_status.find(status => status.status === 'inactive');
            return inactive ? inactive.count : 0;
        },
        fastApiStatus() {
            const defaults = {
                status: 'unknown',
                label: '<?php echo t('Unknown'); ?>',
                message: '<?php echo t('FastAPI status is unavailable.'); ?>',
                color: 'grey',
                icon: 'mdi-help-circle',
                base_url: '',
                details: null
            };
            const fastapiData = (this.stats && this.stats.fastapi) ? this.stats.fastapi : {};
            const merged = Object.assign({}, defaults, fastapiData);
            if (merged.details && typeof merged.details !== 'string') {
                try {
                    merged.details = JSON.stringify(merged.details, null, 2);
                } catch (e) {
                    merged.details = String(merged.details);
                }
            }
            return merged;
        },
        fastApiJobsInfo() {
            const empty = {
                queue_size: null,
                active_jobs: []
            };
            if (!this.stats || !this.stats.fastapi_jobs) {
                return empty;
            }
            const payload = this.stats.fastapi_jobs;
            const data = payload && payload.success && payload.data ? payload.data : payload;
            const queue_size = typeof data.queue_size === 'number' ? data.queue_size : null;
            let active_jobs = [];
            if (Array.isArray(data.active_jobs)) {
                active_jobs = data.active_jobs;
            } else if (data.active_jobs && typeof data.active_jobs === 'object') {
                active_jobs = Object.keys(data.active_jobs).map(id => {
                    const jobData = data.active_jobs[id] || {};
                    return Object.assign({ jobid: id }, jobData);
                });
            }
            return {
                queue_size,
                active_jobs
            };
        },
        fastApiJobsList() {
            const jobs = Array.isArray(this.fastApiJobsInfo.active_jobs) ? this.fastApiJobsInfo.active_jobs : [];
            return jobs
                .filter(job => job && typeof job === 'object')
                .map(entry => ({
                    jobid: entry.jobid || '<?php echo t('Unknown'); ?>',
                    jobtype: entry.jobtype || '',
                    status: entry.status || '',
                    created_at: entry.created_at || ''
                }));
        },
        hasFastApiJobs() {
            return this.fastApiJobsList.length > 0;
        },
        safeSystem() {
            return this.stats && this.stats.system ? this.stats.system : {
                php_version: '<?php echo t('Unknown'); ?>',
                os_type: '<?php echo t('Unknown'); ?>',
                memory_limit: '<?php echo t('N/A'); ?>',
                upload_limit: '<?php echo t('N/A'); ?>',
                post_limit: '<?php echo t('N/A'); ?>',
                timezone: '<?php echo t('UTC'); ?>'
            };
        },
        safeApiLogs() {
            return this.stats && this.stats.api_logs ? this.stats.api_logs : {
                available: false,
                has_data: false,
                days: 30,
                totals: {
                    total_requests: 0,
                    success_count: 0,
                    error_count: 0,
                    avg_response_time: null,
                    error_rate: 0
                },
                top_endpoints: [],
                top_users: []
            };
        },
        hasApiLogs() {
            return this.safeApiLogs && this.safeApiLogs.available;
        },
        hasApiLogsData() {
            return this.safeApiLogs && this.safeApiLogs.has_data;
        },
        apiLogsTotals() {
            return this.safeApiLogs && this.safeApiLogs.totals ? this.safeApiLogs.totals : {
                total_requests: 0,
                success_count: 0,
                error_count: 0,
                avg_response_time: null,
                error_rate: 0
            };
        },
        apiLogsTopEndpoints() {
            return this.safeApiLogs && Array.isArray(this.safeApiLogs.top_endpoints) ? this.safeApiLogs.top_endpoints : [];
        },
        apiLogsTopUsers() {
            return this.safeApiLogs && Array.isArray(this.safeApiLogs.top_users) ? this.safeApiLogs.top_users : [];
        }
    },
    mounted() {
        this.loadDashboardStats();
        this.startLiveRefresh();
    },
    beforeDestroy() {
        this.stopLiveRefresh();
    },
    methods: {
        async loadDashboardStats(refresh = false) {
            this.loading = true;
            const storage = this.loadStorageStats(refresh);
            try {
                const url = '<?php echo site_url('api/dashboard/stats'); ?>' + (refresh ? '?refresh=1' : '');
                const response = await axios.get(url);
                if (response.data.success) {
                    const incoming = response.data.data || {};
                    this.stats = Object.assign({}, this.stats, incoming);
                    this.loadError = false;
                    this.updateLastUpdatedTime(incoming.generated_at);
                } else {
                    this.loadError = true;
                    console.error('Failed to load dashboard stats:', response.data.error);
                }
            } catch (error) {
                this.loadError = true;
                console.error('Error loading dashboard stats:', error);
            }
            await storage;
            this.loading = false;
        },
        async loadStorageStats(refresh = false) {
            try {
                const url = '<?php echo site_url('api/dashboard/storage'); ?>' + (refresh ? '?refresh=1' : '');
                const response = await axios.get(url);
                if (response.data.success) {
                    this.stats.storage = response.data.data;
                } else {
                    console.error('Failed to load storage stats:', response.data.error);
                }
            } catch (error) {
                console.error('Error loading storage stats:', error);
            }
        },
        async refreshDashboard() {
            try {
                this.refreshing = true;
                await this.loadDashboardStats(true);
            } finally {
                this.refreshing = false;
            }
        },
        updateLastUpdatedTime(timestamp) {
            // The numbers can be up to 15 minutes old
            const now = timestamp ? new Date(timestamp * 1000) : new Date();
            const hours = now.getHours().toString().padStart(2, '0');
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');
            this.lastUpdated = `${hours}:${minutes}:${seconds}`;
        },
        startLiveRefresh() {
            if (!this.liveRefreshEnabled) return;
            this.liveRefreshInterval = setInterval(() => {
                this.updateTrafficToday();
            }, 60000); // 60 seconds
        },
        
        stopLiveRefresh() {
            if (this.liveRefreshInterval) {
                clearInterval(this.liveRefreshInterval);
                this.liveRefreshInterval = null;
            }
        },
        
        async updateTrafficToday() {
            // Not while loading, or when nobody sees the page
            if (this.loading || document.hidden || !this.stats.analytics) return;
            try {
                const response = await axios.get('<?php echo site_url('api/dashboard/traffic_today'); ?>');
                const today = response.data.data;
                if (!response.data.success || !this.stats.analytics) return;
                this.stats.analytics = Object.assign({}, this.stats.analytics, today, {
                    traffic_chart: (this.stats.analytics.traffic_chart || []).map(day =>
                        day.date === today.date ? { date: day.date, views: today.page_views_today } : day)
                });
            } catch (error) {
                console.error('Error updating today\'s traffic:', error);
            }
        }
    }
};

const AnalyticsAggregates = {
    template: '#analytics-aggregates-template',
    mixins: [formattingMixin],
    data() {
        return {
            loadingStatus: false,
            statusData: null,
            statusError: null,
            running: false,
            includeCleanup: false,
            successMessage: '',
            runError: ''
        };
    },
    computed: {
        statusDisplay() {
            const data = this.statusData || {};
            const oldEventsRaw = Number(data.old_events_pending_cleanup ?? 0);
            return {
                lastAggregated: data.last_aggregated || '<?php echo t('Never'); ?>',
                totalRawEvents: this.formatNumber(data.total_raw_events ?? 0),
                aggregatedDays: this.formatNumber(data.aggregated_days ?? 0),
                oldEvents: oldEventsRaw,
                oldEventsFormatted: this.formatNumber(oldEventsRaw)
            };
        }
    },
    methods: {
        async refreshStatus() {
            this.loadingStatus = true;
            this.statusError = null;
            try {
                const response = await axios.get('<?php echo site_url('api/analytics/status'); ?>');
                if (response.data.status === 'success') {
                    this.statusData = response.data.data;
                } else {
                    this.statusError = response.data.message || '<?php echo t('Unable to load aggregation status.'); ?>';
                }
            } catch (error) {
                this.statusError = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (error.message || '<?php echo t('An unexpected error occurred while loading status.'); ?>');
            } finally {
                this.loadingStatus = false;
            }
        },
        buildSuccessMessage(result) {
            if (!result) {
                return '<?php echo t('Aggregation completed successfully.'); ?>';
            }
            const aggregated = result.days_aggregated ?? 0;
            const last = result.last_aggregated ? `<?php echo t('Last aggregated date'); ?>: ${result.last_aggregated}` : '';
            return `${'<?php echo t('Aggregation completed. Days processed'); ?>'}: ${aggregated}${last ? ' • ' + last : ''}`;
        },
        async runAggregation() {
            this.running = true;
            this.successMessage = '';
            this.runError = '';
            try {
                const cleanupParam = this.includeCleanup ? '?cleanup=1' : '';
                const response = await axios.post('<?php echo site_url('api/analytics/aggregate'); ?>' + cleanupParam);
                if (response.data.status === 'success') {
                    this.successMessage = this.buildSuccessMessage(response.data.data);
                    await this.refreshStatus();
                } else {
                    this.runError = response.data.message || '<?php echo t('Aggregation failed to run.'); ?>';
                }
            } catch (error) {
                this.runError = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (error.message || '<?php echo t('An unexpected error occurred while running aggregation.'); ?>');
            } finally {
                this.running = false;
            }
        }
    },
    mounted() {
        this.refreshStatus();
    }
};

const ApiLogsAggregates = {
    template: '#api-logs-aggregates-template',
    mixins: [formattingMixin],
    data() {
        return {
            loadingStatus: false,
            statusData: null,
            statusError: null,
            running: false,
            successMessage: '',
            runError: ''
        };
    },
    computed: {
        statusDisplay() {
            const data = (this.statusData && this.statusData.available) ? this.statusData : {};
            return {
                lastAggregated: data.last_aggregated || '<?php echo t('Never'); ?>',
                totalRawLogs: this.formatNumber(data.total_raw_logs ?? 0),
                dailyRows: this.formatNumber(data.daily_rows ?? 0),
                ipRows: this.formatNumber(data.ip_rows ?? 0),
                userRows: this.formatNumber(data.user_rows ?? 0)
            };
        }
    },
    methods: {
        async refreshStatus() {
            this.loadingStatus = true;
            this.statusError = null;
            try {
                const response = await axios.get('<?php echo site_url('api/analytics/api_logs_status'); ?>');
                if (response.data.status === 'success') {
                    this.statusData = response.data.data;
                } else {
                    this.statusError = response.data.message || '<?php echo t('Unable to load API logs status.'); ?>';
                }
            } catch (error) {
                this.statusError = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (error.message || '<?php echo t('An unexpected error occurred while loading status.'); ?>');
            } finally {
                this.loadingStatus = false;
            }
        },
        buildSuccessMessage(result) {
            if (!result) {
                return '<?php echo t('API Logs aggregation completed successfully.'); ?>';
            }
            const aggregated = result.days_aggregated ?? 0;
            const last = result.last_aggregated ? `<?php echo t('Last aggregated date'); ?>: ${result.last_aggregated}` : '';
            return `${'<?php echo t('Aggregation completed. Days processed'); ?>'}: ${aggregated}${last ? ' • ' + last : ''}`;
        },
        async runAggregation() {
            this.running = true;
            this.successMessage = '';
            this.runError = '';
            try {
                const response = await axios.post('<?php echo site_url('api/analytics/api_logs_aggregate'); ?>');
                if (response.data.status === 'success') {
                    this.successMessage = this.buildSuccessMessage(response.data.data);
                    await this.refreshStatus();
                } else {
                    this.runError = response.data.message || '<?php echo t('API Logs aggregation failed to run.'); ?>';
                }
            } catch (error) {
                this.runError = (error.response && error.response.data && error.response.data.message)
                    ? error.response.data.message
                    : (error.message || '<?php echo t('An unexpected error occurred while running API logs aggregation.'); ?>');
            } finally {
                this.running = false;
            }
        }
    },
    mounted() {
        this.refreshStatus();
    }
};

const router = new VueRouter({
    mode: 'hash',
    routes: [
        { path: '/', component: DashboardHome },
        { path: '/analytics-aggregates', component: AnalyticsAggregates },
        { path: '/api-log-aggregates', component: ApiLogsAggregates },
        { path: '*', redirect: '/' }
    ]
});

new Vue({
    el: '#app',
    i18n: dashboard_i18n,
    vuetify: new Vuetify({
        theme: {
            themes: {
                light: {
                    primary: '#526bc7',
                    'primary-dark': '#0c1a4d',
                    secondary: '#424242',
                    accent: '#82B1FF',
                    error: '#b42318',
                    warning: '#b54708',
                    info: '#526bc7',
                    success: '#067647'
                }
            }
        }
    }),
    router
});
</script>
</body>
</html>
