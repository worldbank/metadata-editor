<?php

use GuzzleHttp\Client;

defined('BASEPATH') OR exit('No direct script access allowed');

class Dashboard_model extends CI_Model {

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Editor_model');
        $this->load->model('User_model');
        $this->load->model('Audit_log_model');
        $this->load->library('DataUtils');
        $this->config->load('editor');
    }

    /**
     * Get comprehensive dashboard statistics (with caching)
     */
    public function get_dashboard_stats()
    {
        // Try to get cached dashboard stats first
        $cached_stats = $this->get_cached_dashboard_stats();
        if ($cached_stats !== false) {
            return $this->add_current_status($cached_stats);
        }
        
        // If no cache, calculate all stats
        $stats = [
            'projects' => $this->get_project_stats(),
            'users' => $this->get_user_stats(),
            'disk_space' => $this->get_disk_space_stats(),
            'activity' => $this->get_recent_activity(5),
            'analytics' => $this->get_analytics_summary(),
            'api_logs' => $this->get_api_logs_summary(),
            'system' => $this->get_system_info()
        ];

        // Cache the results for 15 minutes
        $this->cache_dashboard_stats($stats);
        
        return $this->add_current_status($stats);
    }

    /**
     * Add the parts that must be current and are never cached
     */
    private function add_current_status(array $stats)
    {
        $stats['fastapi'] = $this->get_fastapi_status();
        // Don't wait for a second timeout when the service is offline
        $stats['fastapi_jobs'] = $stats['fastapi']['status'] === 'online' ? $this->get_fastapi_jobs() : null;

        $this->load->library('Dashboard_attention');
        $stats['attention'] = $this->dashboard_attention->get_items($stats['fastapi'], $this->get_disk_space_stats());

        return $stats;
    }

    /**
     * Get cached dashboard statistics
     */
    private function get_cached_dashboard_stats()
    {
        $this->load->driver('cache');
        return $this->cache->get('dashboard_overview_stats');
    }

    /**
     * Cache dashboard statistics
     */
    private function cache_dashboard_stats($stats)
    {
        $this->load->driver('cache');
        $this->cache->save('dashboard_overview_stats', $stats, 900); // Cache for 15 minutes
    }

    /**
     * Clear dashboard cache (force refresh)
     */
    public function clear_dashboard_cache()
    {
        $this->load->driver('cache');
        $this->cache->delete('dashboard_overview_stats');
        $this->cache->delete('dashboard_project_storage');
    }

    public function clear_storage_cache()
    {
        $this->load->driver('cache');
        $this->cache->delete('dashboard_project_storage');
    }

    /**
     * Get project statistics by type (optimized with single query)
     */
    public function get_project_stats()
    {
        // Use a single optimized query to get all project stats
        $thirty_days_ago = time() - (30 * 24 * 60 * 60);
        $this_month_start = mktime(0, 0, 0, date('n'), 1, date('Y'));
        
        $this->db->select('
            COUNT(*) as total_projects,
            SUM(CASE WHEN created >= ' . $thirty_days_ago . ' THEN 1 ELSE 0 END) as recent_30_days,
            SUM(CASE WHEN created >= ' . $this_month_start . ' THEN 1 ELSE 0 END) as this_month
        ');
        if ($this->db->field_exists('status', 'editor_projects')) {
            $this->db->select('
                SUM(CASE WHEN status IS NULL THEN 1 ELSE 0 END) as unset,
                SUM(CASE WHEN status = \'draft\' THEN 1 ELSE 0 END) as draft,
                SUM(CASE WHEN status = \'complete\' THEN 1 ELSE 0 END) as complete,
                SUM(CASE WHEN status = \'archived\' THEN 1 ELSE 0 END) as archived
            ', false);
        }
        $this->db->from('editor_projects');
        $project_totals = $this->db->get()->row_array();

        // Get projects by type (separate query for grouping)
        $this->db->select('type, COUNT(*) as count');
        $this->db->from('editor_projects');
        $this->db->group_by('type');
        $projects_by_type = $this->db->get()->result_array();

        // Format project types for display
        $project_types = [];
        foreach ($projects_by_type as $type) {
            $project_types[] = [
                'type' => $type['type'] ?: 'unknown',
                'count' => (int)$type['count']
            ];
        }

        return [
            'total' => (int)$project_totals['total_projects'],
            'by_type' => $project_types,
            'unset' => isset($project_totals['unset']) ? (int)$project_totals['unset'] : 0,
            'draft' => isset($project_totals['draft']) ? (int)$project_totals['draft'] : 0,
            'complete' => isset($project_totals['complete']) ? (int)$project_totals['complete'] : 0,
            'archived' => isset($project_totals['archived']) ? (int)$project_totals['archived'] : 0,
            'recent_30_days' => (int)$project_totals['recent_30_days'],
            'this_month' => (int)$project_totals['this_month']
        ];
    }

    /**
     * Get user statistics
     */
    public function get_user_stats()
    {
        // Get total users count
        $total_users = $this->db->count_all('users');

        // Get active users (logged in within last 30 days)
        $thirty_days_ago = time() - (30 * 24 * 60 * 60);
        $this->db->where('last_login >=', $thirty_days_ago);
        $active_users = $this->db->count_all_results('users');

        // Get users created this month
        $this_month_start = mktime(0, 0, 0, date('n'), 1, date('Y'));
        $this->db->where('created_on >=', $this_month_start);
        $this_month_users = $this->db->count_all_results('users');

        // Get users created within the last 30 days
        $this->db->where('created_on >=', $thirty_days_ago);
        $recent_users = $this->db->count_all_results('users');

        // Get users by status
        $this->db->select('active, COUNT(*) as count');
        $this->db->from('users');
        $this->db->group_by('active');
        $users_by_status = $this->db->get()->result_array();

        // Get users with no projects
        $this->db->from('users u');
        $this->db->join('editor_projects ep', 'u.id = ep.created_by', 'left');
        $this->db->where('ep.id IS NULL');
        $users_without_projects = $this->db->count_all_results();

        // Get top active users (by project count)
        $this->db->select('u.username, u.email, COUNT(ep.id) as project_count');
        $this->db->from('users u');
        $this->db->join('editor_projects ep', 'u.id = ep.created_by', 'left');
        $this->db->group_by('u.id, u.username, u.email');
        $this->db->order_by('project_count', 'DESC');
        $this->db->limit(5);
        $top_users = $this->db->get()->result_array();

        // Format status stats
        $status_stats = [];
        foreach ($users_by_status as $status) {
            $status_stats[] = [
                'status' => $status['active'] ? 'active' : 'inactive',
                'count' => (int)$status['count']
            ];
        }

        return [
            'total' => $total_users,
            'active' => $active_users,
            'this_month' => $this_month_users,
            'recent_30_days' => $recent_users,
            'by_status' => $status_stats,
            'top_active' => $top_users,
            'no_projects' => $users_without_projects
        ];
    }

    /**
     * Storage used by project folders, from the saved project sizes (project_storage).
     * Files outside project folders, e.g. temporary exports, are not included.
     */
    public function get_storage_stats()
    {
        $this->load->model('Project_storage_model');
        if (!$this->Project_storage_model->table_exists()) {
            return [
                'available' => false,
                'total_size_formatted' => 'N/A',
                'file_count' => 0,
                'not_counted' => 0,
                'owners' => [],
                'projects' => []
            ];
        }

        $cached_stats = $this->get_cached_storage_stats();
        if ($cached_stats !== false) {
            return $cached_stats;
        }

        $totals = $this->Project_storage_model->get_totals();

        $owners = [];
        foreach ($this->Project_storage_model->get_owner_totals(5) as $row) {
            $owners[] = [
                'owner_id' => $row['owner_id'],
                'owner' => $row['owner'],
                'projects' => (int)$row['projects'],
                'size_formatted' => $this->format_bytes($row['size_bytes'])
            ];
        }

        $projects = [];
        foreach ($this->Project_storage_model->get_largest_projects(5) as $row) {
            $projects[] = [
                'id' => (int)$row['sid'],
                'title' => $row['title'],
                'version' => $row['version_number'],
                'owner_id' => $row['owner_id'],
                'owner' => $row['owner'],
                'size_formatted' => $this->format_bytes($row['size_bytes'])
            ];
        }

        $stats = [
            'available' => true,
            'total_size' => (int)$totals['size_bytes'],
            'total_size_formatted' => $this->format_bytes($totals['size_bytes']),
            'file_count' => (int)$totals['file_count'],
            'not_counted' => max(0, (int)$totals['projects'] - (int)$totals['counted']),
            'owners' => $owners,
            'projects' => $projects
        ];

        $this->cache_storage_stats($stats);

        return $stats;
    }

    /**
     * Get cached storage statistics
     */
    private function get_cached_storage_stats()
    {
        $this->load->driver('cache');
        return $this->cache->get('dashboard_project_storage');
    }

    /**
     * Cache storage statistics
     */
    private function cache_storage_stats($stats)
    {
        $this->load->driver('cache');
        $this->cache->save('dashboard_project_storage', $stats, 900); // Cache for 15 minutes
    }

    /**
     * Get recent activity feed
     */
    public function get_recent_activity($limit = 10)
    {
        // Get recent audit log entries
        // Only the columns the feed shows: sorting rows that carry large JSON (metadata)
        // can fail with "Out of sort memory"
        $this->db->select('al.id, al.obj_type, al.obj_id, al.user_id, al.action_type, al.created, al.obj_ref_id, u.username, ep.id as project_id, ep.title as project_title, ep.type as project_type, c.title as collection_title');
        $this->db->from('audit_logs al');
        $this->db->join('users u', 'al.user_id = u.id', 'left');
        $this->db->join('editor_projects ep', 'al.obj_id = ep.id AND al.obj_type = "project"', 'left');
        $this->db->join('editor_collections c', 'al.obj_id = c.id AND al.obj_type = "collection"', 'left');
        $this->db->order_by('al.created', 'DESC');
        $this->db->limit($limit);
        $query = $this->db->get();
        $audit_logs = $query ? $query->result_array() : array();
        $audit_logs = $this->add_deleted_project_titles($audit_logs);

        // Get recent project creations
        $this->db->select('ep.id, ep.title, ep.type, ep.created, ep.created_by, u.username');
        $this->db->from('editor_projects ep');
        $this->db->join('users u', 'ep.created_by = u.id', 'left');
        $this->db->order_by('ep.created', 'DESC');
        $this->db->limit(5);
        $query = $this->db->get();
        $recent_projects = $query ? $query->result_array() : array();

        // Format activity items
        $activity_items = [];
        $logged_project_ids = [];
        
        // Add audit log entries
        foreach ($audit_logs as $log) {
            // Convert datetime to timestamp for consistent handling
            $timestamp = is_string($log['created']) ? strtotime($log['created']) : $log['created'];
            
            if ($log['obj_type'] === 'project' && $log['action_type'] === 'create') {
                $logged_project_ids[(int)$log['obj_id']] = true;
            }

            $activity_items[] = [
                'type' => 'audit',
                'timestamp' => $timestamp,
                'user' => $log['username'],
                'action' => $log['action_type'],
                'object_type' => $log['obj_type'],
                'object_id' => $log['obj_id'],
                'project_id' => $log['project_id'],
                'project_title' => $log['project_title'],
                'project_type' => $log['project_type'],
                'description' => $this->format_activity_description($log)
            ];
        }

        // Add recent project creations
        foreach ($recent_projects as $project) {
            // Already listed from the audit log
            if (isset($logged_project_ids[(int)$project['id']])) {
                continue;
            }
            $activity_items[] = [
                'type' => 'project',
                'timestamp' => $project['created'],
                'user' => $project['username'],
                'action' => 'created',
                'object_type' => 'project',
                'object_id' => $project['id'],
                'project_id' => $project['id'],
                'project_title' => $project['title'],
                'project_type' => $project['type'],
                'description' => "Create project: {$project['title']}"
            ];
        }

        // Sort by timestamp and limit
        usort($activity_items, function($a, $b) {
            return $b['timestamp'] - $a['timestamp'];
        });

        return array_slice($activity_items, 0, $limit);
    }

    /**
     * Format bytes to human readable format
     */
    private function format_bytes($bytes, $precision = 2)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    /**
     * Format activity description
     */
    private function format_activity_description($log)
    {
        $action = ucfirst(str_replace(['_', '-'], ' ', $log['action_type']));
        $object_type = str_replace(['_', '-'], ' ', $log['obj_type']);
        $title = $log['project_title'] ?: $log['collection_title'];

        return "{$action} {$object_type}" . ($title ? ": {$title}" : " #{$log['obj_id']}");
    }

    /**
     * Titles of projects that no longer exist, from the metadata saved with the log entry.
     * A separate query, because sorting rows with the metadata JSON can run out of sort memory.
     */
    private function add_deleted_project_titles(array $logs)
    {
        $ids = [];
        foreach ($logs as $log) {
            if ($log['obj_type'] === 'project' && $log['project_id'] === null) {
                $ids[] = (int)$log['id'];
            }
        }
        if (!$ids) {
            return $logs;
        }

        $query = $this->db->query(
            'SELECT id, JSON_UNQUOTE(JSON_EXTRACT(metadata, "$.project_title")) AS title FROM audit_logs WHERE id IN (' . implode(',', $ids) . ')'
        );
        $titles = $query ? array_column($query->result_array(), 'title', 'id') : [];
        foreach ($logs as $i => $log) {
            if (!empty($titles[$log['id']])) {
                $logs[$i]['project_title'] = $titles[$log['id']];
            }
        }
        return $logs;
    }

    /**
     * Get disk space statistics
     * Uses native PHP functions for cross-platform compatibility
     */
    public function get_disk_space_stats()
    {
        $storage_path = $this->Editor_model->get_storage_path();
        
        try {
            // Use PHP native functions for cross-platform compatibility
            $total = @disk_total_space($storage_path);
            $free = @disk_free_space($storage_path);
            
            // Check if functions returned valid values
            if ($total === false || $free === false || $total === 0) {
                return $this->get_disk_space_fallback($storage_path);
            }
            
            $used = $total - $free;
            $percentage = ($used / $total) * 100;
            
            // Determine status based on usage
            $status = 'ok';
            if ($percentage >= 85) {
                $status = 'critical';
            } elseif ($percentage >= 70) {
                $status = 'warning';
            }
            
            return [
                'total' => $total,
                'total_formatted' => $this->format_bytes($total),
                'free' => $free,
                'free_formatted' => $this->format_bytes($free),
                'used' => $used,
                'used_formatted' => $this->format_bytes($used),
                'percentage' => round($percentage, 1),
                'status' => $status,
                'storage_path' => $storage_path,
                'available' => true
            ];
            
        } catch (Exception $e) {
            return $this->get_disk_space_fallback($storage_path);
        }
    }

    /**
     * Fallback when disk space functions are unavailable
     */
    private function get_disk_space_fallback($storage_path)
    {
        return [
            'total' => 0,
            'total_formatted' => 'N/A',
            'free' => 0,
            'free_formatted' => 'N/A',
            'used' => 0,
            'used_formatted' => 'N/A',
            'percentage' => 0,
            'status' => 'unavailable',
            'storage_path' => $storage_path,
            'available' => false,
            'error' => 'Disk space information unavailable'
        ];
    }

    /**
     * Get analytics summary for dashboard
     */
    private function get_analytics_summary()
    {
        // Check if analytics is enabled
        if (!$this->db->table_exists('analytics_events')) {
            return null;
        }

        $this->load->model('Analytics_model');
        
        try {
            // Use database timezone for accurate date comparison
            // Get current date from database to avoid timezone issues
            $today_result = $this->db->query('SELECT CURDATE() as today')->row();
            $today_from_db = $today_result ? $today_result->today : date('Y-m-d');
            $today_start = $today_from_db . ' 00:00:00';

            $today_date = new DateTime($today_from_db);
            $start_30d = (clone $today_date)->modify('-29 days');
            $thirty_days_ago_date = $start_30d->format('Y-m-d');
            $thirty_days_ago = $start_30d->format('Y-m-d H:i:s');
            
            // Fetch aggregated totals for the last 30 days (fallback to raw if missing)
            $aggregated_totals_query = $this->db
                ->select('stat_date, total_views, unique_users, unique_sessions, total_errors')
                ->from('analytics_daily')
                ->where('page', Analytics_model::DAILY_TOTAL_KEY)
                ->where('stat_date >=', $thirty_days_ago_date)
                ->order_by('stat_date', 'ASC')
                ->get();
            $aggregated_totals_rows = $aggregated_totals_query ? $aggregated_totals_query->result_array() : [];
            $aggregated_totals_map = [];
            foreach ($aggregated_totals_rows as $row) {
                $aggregated_totals_map[$row['stat_date']] = $row;
            }

            // Page views today: always counted, the day is not over
            $page_views_today = $this->db
                ->where('event_type', 'page_view')
                ->where('created_at >=', $today_start)
                ->count_all_results('analytics_events');
            
            // Active users (last hour); created_at is in database time, which can differ from PHP time
            $active_users = $this->db
                ->select('COUNT(DISTINCT user_id) as count')
                ->where('created_at >= NOW() - INTERVAL 1 HOUR', null, false)
                ->where('user_id IS NOT NULL')
                ->get('analytics_events')
                ->row()->count ?? 0;
            
            // Sessions (30 days) - prefer aggregated unique sessions sum
            if (!empty($aggregated_totals_rows)) {
                $sessions_30d = array_sum(array_map(function($row) {
                    return (int)($row['unique_sessions'] ?? 0);
                }, $aggregated_totals_rows));
            } else {
                $sessions_30d = $this->db
                    ->select('COUNT(DISTINCT session_id) as count')
                    ->where('created_at >=', $thirty_days_ago)
                    ->get('analytics_events')
                    ->row()->count ?? 0;
            }
            
            // Errors today, without the harmless message for clicking a link to the current page
            $errors_today = $this->db
                ->where('event_type', 'error')
                ->where('created_at >=', $today_start)
                ->where("(data IS NULL OR data NOT LIKE '%Avoided redundant navigation%')", null, false)
                ->count_all_results('analytics_events');
            
            // Top pages (today only, limit 10) - prefer aggregated page stats
            $top_pages_query = $this->db
                ->select('page, SUM(total_views) as views')
                ->from('analytics_daily')
                ->where('stat_date', $today_from_db)
                ->where('page !=', Analytics_model::DAILY_TOTAL_KEY)
                ->group_by('page')
                ->order_by('views', 'DESC')
                ->limit(10)
                ->get();
            $top_pages = $top_pages_query ? $top_pages_query->result_array() : [];

            if (empty($top_pages)) {
                $top_pages = $this->db
                    ->select('page, COUNT(*) as views')
                    ->where('event_type', 'page_view')
                    ->where('DATE(created_at) =', $today_from_db)
                    ->group_by('page')
                    ->order_by('views', 'DESC')
                    ->limit(10)
                    ->get('analytics_events')
                    ->result_array();
            }
            
            // Top user agents (browser-os-device)
            $top_user_agents = $this->db
                ->select('user_agent, COUNT(*) as count')
                ->where('user_agent IS NOT NULL')
                ->where('created_at >=', $thirty_days_ago)
                ->group_by('user_agent')
                ->order_by('count', 'DESC')
                ->limit(5)
                ->get('analytics_events')
                ->result_array();
            
            // Traffic chart data (last 30 days, daily counts) - prefer aggregated totals
            $traffic_chart = [];
            $chart_iter = clone $start_30d;
            while ($chart_iter <= $today_date) {
                $date_key = $chart_iter->format('Y-m-d');
                $views = isset($aggregated_totals_map[$date_key]) ? (int)$aggregated_totals_map[$date_key]['total_views'] : null;
                if ($views === null) {
                    $views = (int)$this->db
                        ->select('COUNT(*) as cnt')
                        ->where('event_type', 'page_view')
                        ->where('DATE(created_at) =', $date_key)
                        ->get('analytics_events')
                        ->row()->cnt ?? 0;
                }
                $traffic_chart[] = [
                    'date' => $date_key,
                    'views' => $views
                ];
                $chart_iter->modify('+1 day');
            }
            
            // Today's hourly traffic data (use DATE() for timezone-safe comparison)
            $hourly_traffic = $this->db
                ->select('HOUR(created_at) as hour, COUNT(*) as views')
                ->where('event_type', 'page_view')
                ->where('DATE(created_at) =', $today_from_db)
                ->group_by('HOUR(created_at)')
                ->order_by('hour', 'ASC')
                ->get('analytics_events')
                ->result_array();
            
            // Top users (today only, logged-in users only)
            $top_users = array();
            try {
                $top_users_data = $this->db
                    ->select('user_id, COUNT(*) as page_views')
                    ->where('event_type', 'page_view')
                    ->where('user_id IS NOT NULL')
                    ->where('DATE(created_at) =', $today_from_db)
                    ->group_by('user_id')
                    ->order_by('page_views', 'DESC')
                    ->limit(10)
                    ->get('analytics_events')
                    ->result_array();
                
                // Enrich with user details
                if (!empty($top_users_data)) {
                    // Get user details from users table directly
                    foreach ($top_users_data as $user_data) {
                        $user = $this->db
                            ->select('id, username, email')
                            ->where('id', $user_data['user_id'])
                            ->get('users')
                            ->row_array();
                        
                        if ($user) {
                            $top_users[] = array(
                                'user_id' => $user_data['user_id'],
                                'username' => $user['username'],
                                'email' => $user['email'],
                                'page_views' => (int)$user_data['page_views']
                            );
                        }
                    }
                }
            } catch (Exception $e) {
                // If top users query fails, just use empty array (don't break analytics)
                $top_users = array();
            }
            
            // Performance analytics (last 30 days)
            $performance = null;
            try {
                $performance = $this->Analytics_model->get_performance_analytics(30);
            } catch (Exception $e) {
                // If performance query fails, set to null (don't break analytics)
                $performance = null;
            }
            
            return array(
                'page_views_today' => (int)$page_views_today,
                'active_users' => (int)$active_users,
                'sessions_30d' => (int)$sessions_30d,
                'errors_today' => (int)$errors_today,
                'top_pages' => $top_pages,
                'top_user_agents' => $top_user_agents,
                'traffic_chart' => $traffic_chart,
                'hourly_traffic' => $hourly_traffic,
                'top_users' => $top_users,
                'performance' => $performance
            );
            
        } catch (Exception $e) {
            // If analytics fails, return null (don't break dashboard)
            return null;
        }
    }

    private function get_api_logs_summary($days = 30)
    {
        if (!$this->db->table_exists('api_logs_daily')) {
            return [
                'available' => false,
                'message' => 'API logs aggregation tables are unavailable.',
                'has_data' => false
            ];
        }

        $startDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $this->load->model('Analytics_model');

        // Each day has one row with the total, and one row per endpoint
        $totalsRow = $this->db
            ->select('SUM(total_requests) as total_requests, SUM(success_count) as success_count, SUM(error_count) as error_count, SUM(avg_response_time * total_requests) / NULLIF(SUM(total_requests), 0) as avg_response_time', false)
            ->where('stat_date >=', $startDate)
            ->where('uri', Analytics_model::API_LOGS_TOTAL_KEY)
            ->get('api_logs_daily')
            ->row_array();

        $totalRequests = (int)($totalsRow['total_requests'] ?? 0);
        $successCount = (int)($totalsRow['success_count'] ?? 0);
        $errorCount = (int)($totalsRow['error_count'] ?? 0);
        $avgResponse = isset($totalsRow['avg_response_time']) ? (float)$totalsRow['avg_response_time'] : null;
        $errorRate = $totalRequests > 0 ? ($errorCount / $totalRequests) : 0;

        $topEndpoints = $this->db
            ->select('uri, method, SUM(total_requests) as total_requests, SUM(success_count) as success_count, SUM(error_count) as error_count, SUM(avg_response_time * total_requests) / NULLIF(SUM(total_requests), 0) as avg_response_time', false)
            ->where('stat_date >=', $startDate)
            ->where('uri !=', Analytics_model::API_LOGS_TOTAL_KEY)
            ->group_by(['uri', 'method'])
            ->order_by('total_requests', 'DESC')
            ->limit(5)
            ->get('api_logs_daily')
            ->result_array();

        $topEndpoints = array_map(function ($row) {
            $total = (int)($row['total_requests'] ?? 0);
            $errors = (int)($row['error_count'] ?? 0);
            $success = (int)($row['success_count'] ?? 0);
            $avg = isset($row['avg_response_time']) ? (float)$row['avg_response_time'] : null;
            return [
                'uri' => $row['uri'],
                'method' => $row['method'],
                'total_requests' => $total,
                'success_count' => $success,
                'error_count' => $errors,
                'avg_response_time' => $avg,
                'error_rate' => $total > 0 ? ($errors / $total) : 0
            ];
        }, $topEndpoints);

        $topUsers = [];
        if ($this->db->table_exists('api_logs_user_daily')) {
            $topUsers = $this->db
                ->select('aul.user_id, aul.api_key, SUM(aul.total_requests) as total_requests, SUM(aul.error_count) as error_count, SUM(aul.avg_response_time * aul.total_requests) / NULLIF(SUM(aul.total_requests), 0) as avg_response_time, u.username', false)
                ->from('api_logs_user_daily aul')
                ->join('users u', 'aul.user_id = u.id', 'left')
                ->where('aul.stat_date >=', $startDate)
                ->group_by(['aul.user_id', 'aul.api_key', 'u.username'])
                ->order_by('total_requests', 'DESC')
                ->limit(5)
                ->get()
                ->result_array();

            $topUsers = array_map(function ($row) {
                $total = (int)($row['total_requests'] ?? 0);
                $errors = (int)($row['error_count'] ?? 0);
                $avg = isset($row['avg_response_time']) ? (float)$row['avg_response_time'] : null;
                $userId = (int)($row['user_id'] ?? 0);
                $apiKey = $row['api_key'] ?? '';
                $username = $row['username'] ?? null;
                return [
                    'user_id' => $userId,
                    'api_key' => $apiKey,
                    'username' => $username,
                    'display_name' => $this->resolve_api_log_user_display($userId, $username, $apiKey),
                    'total_requests' => $total,
                    'error_count' => $errors,
                    'avg_response_time' => $avg,
                    'error_rate' => $total > 0 ? ($errors / $total) : 0
                ];
            }, $topUsers);
        }

        return [
            'available' => true,
            'has_data' => $totalRequests > 0,
            'not_summarised' => $totalRequests === 0 && $this->has_api_logs_since($startDate),
            'days' => $days,
            'start_date' => $startDate,
            'totals' => [
                'total_requests' => $totalRequests,
                'success_count' => $successCount,
                'error_count' => $errorCount,
                'avg_response_time' => $avgResponse,
                'error_rate' => $errorRate
            ],
            'top_endpoints' => $topEndpoints,
            'top_users' => $topUsers
        ];
    }

    /**
     * Whether the newest logged API request is from this date or later
     */
    private function has_api_logs_since($date)
    {
        if (!$this->db->table_exists('api_logs')) {
            return false;
        }
        $query = $this->db->query('SELECT time FROM api_logs ORDER BY id DESC LIMIT 1');
        $row = $query ? $query->row_array() : null;
        return $row && (int)$row['time'] >= strtotime($date);
    }

    private function resolve_api_log_user_display($userId, $username, $apiKey)
    {
        if (!empty($username)) {
            return $username;
        }

        if (!empty($userId)) {
            return 'User #' . $userId;
        }

        if (!empty($apiKey)) {
            return 'API Key ' . substr($apiKey, 0, 8) . '…';
        }

        return 'Anonymous';
    }

    private function get_system_info()
    {
        $php_version = PHP_VERSION;

        $os_family = PHP_OS_FAMILY;
        switch ($os_family) {
            case 'Windows':
                $os_type = 'Windows';
                break;
            case 'Darwin':
                $os_type = 'macOS';
                break;
            case 'Linux':
                $os_type = 'Linux';
                break;
            default:
                $os_type = PHP_OS;
        }

        $memory_limit = ini_get('memory_limit');
        $upload_limit = ini_get('upload_max_filesize');
        $post_limit = ini_get('post_max_size');
        $timezone = function_exists('date_default_timezone_get') ? date_default_timezone_get() : 'UTC';

        return [
            'php_version' => $php_version,
            'os_type' => $os_type,
            'memory_limit' => $memory_limit,
            'upload_limit' => $upload_limit,
            'post_limit' => $post_limit,
            'timezone' => $timezone
        ];
    }

    public function get_fastapi_status()
    {
        $api_url = $this->config->item('data_api_url', 'editor');
        $result = [
            'status' => 'unknown',
            'label' => 'Unknown',
            'message' => 'FastAPI status is unavailable.',
            'color' => 'grey',
            'icon' => 'mdi-help-circle',
            'base_url' => $api_url,
            'details' => null
        ];

        $response = $this->datautils->status();

        if (isset($response['status']) && $response['status'] == 'ok') {
            $result['status'] = 'online';
            $result['label'] = 'Online';
            $result['color'] = 'success';
            $result['icon'] = 'mdi-check-circle';
            $result['message'] = 'FastAPI backend is online.';
        } else {
            $result['status'] = 'offline';
            $result['label'] = 'Offline';
            $result['color'] = 'error';
            $result['icon'] = 'mdi-alert-circle';

            if (!empty($response['message'])) {
                $result['message'] = $response['message'];
            } else {
                $result['message'] = 'FastAPI backend is offline.';
            }
        }

        return $result;
    }


    public function get_fastapi_jobs()
    {
        $response = $this->datautils->get_jobs();
        return $response;
    }

    /**
     * Problems with the catalog credentials key, for the admin dashboard. Read-only: creates nothing.
     *
     * Messages never include paths, owners or user names; the details go to the application log.
     *
     * @return array warnings (list of id, level error|warning, message), can_create (bool),
     *               key_missing (bool: no key yet, it is created on the first save)
     */
    public function get_catalog_key_status()
    {
        $this->load->library('Catalog_credentials_key');
        $manager = $this->catalog_credentials_key;
        $warnings = array();

        if (!function_exists('sodium_crypto_secretbox')) {
            $warnings[] = $this->catalog_key_warning('sodium_missing', 'error', Catalog_credentials_key::public_message('sodium_missing'), 'PHP sodium functions are not available');
            return array('warnings' => $warnings, 'can_create' => false, 'key_missing' => !$manager->key_exists());
        }

        // The database and the key are checked separately, so one problem does not hide the other
        $this->load->model('Catalog_connections_model');
        $storage = $this->Catalog_connections_model->credential_storage_status();
        if (!$storage['available'] && $storage['reason'] === 'migration_needed') {
            $warnings[] = $this->catalog_key_warning($storage['reason'], 'warning', $storage['message'], $storage['detail']);
        }

        $key_status = $manager->storage_status();
        if (!$key_status['available']) {
            $level = $key_status['reason'] === 'not_writable' ? 'warning' : 'error';
            $warnings[] = $this->catalog_key_warning($key_status['reason'], $level, $key_status['message'], $key_status['detail']);
        }

        if (!$manager->key_exists()) {
            return array('warnings' => $warnings, 'can_create' => true, 'key_missing' => true);
        }

        $fingerprint = null;
        try {
            $fingerprint = $manager->fingerprint(false);
        } catch (Catalog_credentials_key_exception $e) {
            // Already reported through the storage status
        }

        $info = $manager->key_source() === 'file' ? $manager->key_file_info() : null;
        if ($info && DIRECTORY_SEPARATOR === '/' && (octdec($info['mode']) & 0007)) {
            $warnings[] = $this->catalog_key_warning(
                'key_mode',
                'warning',
                'The catalog credentials key file can be read by any user on the server. Restrict its permissions (640).',
                'Key file ' . $manager->key_file_path() . ' has mode ' . $info['mode']
            );
        }

        // Without a readable key every saved key would look unreadable: skip the count
        if ($fingerprint !== null && $this->db->table_exists('editor_catalog_credentials') && $this->db->field_exists('key_fingerprint', 'editor_catalog_credentials')) {
            $unreadable = $this->Catalog_connections_model->count_unreadable_credentials($fingerprint);
            if ($unreadable > 0) {
                $warnings[] = array(
                    'id' => 'unreadable_credentials',
                    'level' => 'warning',
                    'message' => $unreadable . ' saved catalog API key(s) cannot be read and must be entered again by their owners.',
                );
            }
        }

        return array('warnings' => $warnings, 'can_create' => false, 'key_missing' => false);
    }

    /**
     * Create the catalog credentials key now (it is otherwise created on the first save).
     * Never replaces an existing key.
     *
     * @return array success (bool), created (bool), message (string, without server details)
     */
    public function create_catalog_key()
    {
        $this->load->library('Catalog_credentials_key');
        $manager = $this->catalog_credentials_key;

        if (!function_exists('sodium_crypto_secretbox')) {
            return array('success' => false, 'created' => false, 'message' => Catalog_credentials_key::public_message('sodium_missing'));
        }

        if ($manager->key_exists()) {
            return array('success' => true, 'created' => false, 'message' => 'The catalog credentials key already exists.');
        }

        try {
            $manager->get_key(true);
            return array('success' => true, 'created' => true, 'message' => 'The catalog credentials key was created. Keep a copy of it with your database backups.');
        } catch (Catalog_credentials_key_exception $e) {
            log_message('error', 'Catalog credentials key: ' . $e->getMessage());
            return array('success' => false, 'created' => false, 'message' => $e->public_message());
        }
    }

    private function catalog_key_warning($id, $level, $message, $detail)
    {
        if ($detail) {
            log_message('error', 'Catalog credentials key: ' . $detail);
        }
        return array('id' => $id, 'level' => $level, 'message' => $message);
    }
}
