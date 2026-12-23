<?php

/**
 * Project Issues Model
 *
 * Manages issues detected in project metadata
 * Table: project_issues
 */
class Project_issues_model extends CI_Model {

    const OPEN_STATUSES = array('open', 'accepted');
    const CLOSED_STATUSES = array('fixed', 'rejected', 'dismissed', 'false_positive');

    private $issue_fields = array(
        'project_id',
        'title',
        'description',
        'category',
        'field_path',
        'severity',
        'status',
        'current_metadata',
        'suggested_metadata',
        'source',
        'created_by',
        'created',
        'assigned_to',
        'resolved_by',
        'resolved',
        'applied',
        'applied_by',
        'applied_on',
        'notes'
    );

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get issue by ID
     *
     * @param int $id Issue ID
     * @return array|false Issue row or false
     */
    public function get_by_id($id)
    {
        $this->db->select('project_issues.*, editor_projects.title as project_title,
            u_created.username as created_by_username,
            u_assigned.username as assigned_to_username,
            u_resolved.username as resolved_by_username,
            u_applied.username as applied_by_username');
        $this->db->join('editor_projects', 'editor_projects.id = project_issues.project_id', 'left');
        $this->db->join('users as u_created', 'u_created.id = project_issues.created_by', 'left');
        $this->db->join('users as u_assigned', 'u_assigned.id = project_issues.assigned_to', 'left');
        $this->db->join('users as u_resolved', 'u_resolved.id = project_issues.resolved_by', 'left');
        $this->db->join('users as u_applied', 'u_applied.id = project_issues.applied_by', 'left');
        $this->db->where('project_issues.id', (int) $id);

        $query = $this->db->get('project_issues');

        if ($query === false) {
            log_message('error', 'Database query failed in get_by_id for ID: ' . $id);
            return false;
        }

        $row = $query->row_array();

        if ($row) {
            $row = $this->_decode_json_fields($row);
        }

        return $row ?: false;
    }

    /**
     * Load issue id and project_id for a set of primary keys (bulk ACL checks).
     *
     * @param array $ids Issue IDs
     * @return array Rows with keys id, project_id
     */
    public function get_by_ids(array $ids)
    {
        if (empty($ids) || !is_array($ids)) {
            return array();
        }

        $ids = array_map('intval', $ids);
        $ids = array_filter($ids);

        if (empty($ids)) {
            return array();
        }

        $this->db->select('id, project_id');
        $this->db->where_in('id', $ids);
        $query = $this->db->get('project_issues');

        if ($query === false) {
            return array();
        }

        return $query->result_array();
    }

    /**
     * Get all issues for a project
     *
     * @param int $project_id Project ID
     * @param array $filters Optional filters: status, category, severity, applied
     * @param int $limit Limit (default 50)
     * @param int $offset Offset
     * @param string $sort_by Sort column (default: created)
     * @param string $sort_order Sort order (ASC|DESC, default: DESC)
     * @return array Keys: total, issues, offset, limit
     */
    public function get_by_project($project_id, $filters = array(), $limit = 50, $offset = 0, $sort_by = 'created', $sort_order = 'DESC')
    {
        $project_id = (int) $project_id;
        $limit = $limit === null || $limit < 1 ? 50 : (int) $limit;
        $offset = (int) $offset;
        $sort_order = strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC';

        // Validate sort column
        $allowed_sort = array('id', 'title', 'created', 'resolved', 'status', 'severity', 'category');
        if (!in_array($sort_by, $allowed_sort)) {
            $sort_by = 'created';
        }

        // Count total
        $this->db->from('project_issues');
        $this->db->where('project_id', $project_id);
        $this->_apply_filters($filters);
        $total = $this->db->count_all_results();

        // Get issues: list columns only; full record (description, metadata) via get_by_id
        $this->db->select('id, project_id, title, category, field_path, severity, status, source,
            created, created_by, assigned_to, resolved, applied');
        $this->db->from('project_issues');
        $this->db->where('project_id', $project_id);
        $this->_apply_filters($filters);
        if ($sort_by === 'severity') {
            $this->db->order_by("CASE severity WHEN 'critical' THEN 4 WHEN 'high' THEN 3 WHEN 'medium' THEN 2 WHEN 'low' THEN 1 ELSE 0 END", $sort_order, false);
        } else {
            $this->db->order_by($sort_by, $sort_order);
        }
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit, $offset);
        $issues = $this->db->get()->result_array();

        return array(
            'total'  => $total,
            'issues' => $issues,
            'offset' => $offset,
            'limit'  => $limit,
        );
    }

    /**
     * Get an issue by project ID and title (exact match).
     * Used to find existing issues for assessment sync (match by detected_issue = title).
     *
     * @param int $project_id Project ID
     * @param string $title Issue title
     * @return array|false Issue row or false
     */
    public function get_by_project_and_title($project_id, $title)
    {
        $project_id = (int) $project_id;
        $title = trim((string) $title);
        if ($title === '') {
            return false;
        }
        $this->db->from('project_issues');
        $this->db->where('project_id', $project_id);
        $this->db->where('title', $title);
        $this->db->limit(1);
        $row = $this->db->get()->row_array();
        if ($row) {
            $row = $this->_decode_json_fields($row);
        }
        return $row ?: false;
    }

    /**
     * Get minimal list of open issues for a project (id, title, field_path, status).
     * Used for counts and badges; only returns open issues.
     *
     * @param int $project_id Project ID
     * @param int $limit Max rows (default 500)
     * @return array Keys: total, issues
     */
    public function get_open_summary_by_project($project_id, $limit = 500)
    {
        $project_id = (int) $project_id;
        $limit = $limit === null || $limit < 1 ? 500 : (int) $limit;

        $this->db->select('id, title, field_path, status');
        $this->db->from('project_issues');
        $this->db->where('project_id', $project_id);
        $this->db->where('status', 'open');
        $this->db->order_by('created', 'DESC');
        $this->db->limit($limit);
        $issues = $this->db->get()->result_array();

        $this->db->from('project_issues');
        $this->db->where('project_id', $project_id);
        $this->db->where('status', 'open');
        $total = $this->db->count_all_results();

        return array(
            'total'  => $total,
            'issues' => $issues,
        );
    }

    /**
     * Get all issues across projects
     *
     * @param array $filters Optional filters: status, category, severity, applied, project_ids
     * @param int $limit Limit (default 50)
     * @param int $offset Offset
     * @param string $sort_by Sort column (default: created)
     * @param string $sort_order Sort order (ASC|DESC, default: DESC)
     * @return array Keys: total, issues, offset, limit
     * @throws Exception When the issues query fails
     */
    public function get_all($filters = array(), $limit = 50, $offset = 0, $sort_by = 'created', $sort_order = 'DESC')
    {
        $limit = $limit === null || $limit < 1 ? 50 : min(200, (int) $limit);
        $offset = max(0, (int) $offset);
        $sort_order = strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC';

        // Validate sort column
        $allowed_sort = array('id', 'title', 'created', 'resolved', 'status', 'severity', 'category', 'project_id');
        if (!in_array($sort_by, $allowed_sort, true)) {
            $sort_by = 'created';
        }

        $has_search = !empty($filters['search']) && trim((string) $filters['search']) !== '';
        $has_project_ids = !empty($filters['project_ids']) && is_array($filters['project_ids']);

        // Count total for active scope + filters
        $this->db->from('project_issues');
        if ($has_search) {
            $this->db->join('editor_projects', 'editor_projects.id = project_issues.project_id', 'left');
        }
        $this->_apply_filters($filters, $has_search);
        if ($has_project_ids) {
            $this->db->where_in('project_issues.project_id', $filters['project_ids']);
        }
        $total = (int) $this->db->count_all_results();

        // Scope counts (open / closed) respecting non-scope filters
        $base_filters = $filters;
        unset($base_filters['scope'], $base_filters['status']);

        $this->db->from('project_issues');
        if ($has_search) {
            $this->db->join('editor_projects', 'editor_projects.id = project_issues.project_id', 'left');
        }
        $this->_apply_filters($base_filters, $has_search);
        $this->db->where_in('project_issues.status', self::OPEN_STATUSES);
        if ($has_project_ids) {
            $this->db->where_in('project_issues.project_id', $filters['project_ids']);
        }
        $open_count = (int) $this->db->count_all_results();

        $this->db->from('project_issues');
        if ($has_search) {
            $this->db->join('editor_projects', 'editor_projects.id = project_issues.project_id', 'left');
        }
        $this->_apply_filters($base_filters, $has_search);
        $this->db->where_in('project_issues.status', self::CLOSED_STATUSES);
        if ($has_project_ids) {
            $this->db->where_in('project_issues.project_id', $filters['project_ids']);
        }
        $closed_count = (int) $this->db->count_all_results();

        // Get issues: list columns only (full record/metadata blobs via get_by_id)
        $this->db->select('project_issues.id, project_issues.project_id, project_issues.title,
            project_issues.category, project_issues.field_path, project_issues.severity,
            project_issues.status, project_issues.source, project_issues.created,
            project_issues.created_by, project_issues.assigned_to, project_issues.resolved,
            project_issues.applied, editor_projects.title as project_title,
            u_created.username as created_by_username');
        $this->db->from('project_issues');
        $this->db->join('editor_projects', 'editor_projects.id = project_issues.project_id', 'left');
        $this->db->join('users u_created', 'u_created.id = project_issues.created_by', 'left');
        $this->_apply_filters($filters, $has_search);
        if ($has_project_ids) {
            $this->db->where_in('project_issues.project_id', $filters['project_ids']);
        }

        if ($sort_by === 'severity') {
            $this->db->order_by("CASE project_issues.severity WHEN 'critical' THEN 4 WHEN 'high' THEN 3 WHEN 'medium' THEN 2 WHEN 'low' THEN 1 ELSE 0 END", $sort_order, false);
        } else {
            $this->db->order_by('project_issues.' . $sort_by, $sort_order);
        }
        $this->db->order_by('project_issues.id', 'DESC');
        $this->db->limit($limit, $offset);
        $query = $this->db->get();
        if ($query === false) {
            $error = $this->db->error();
            $message = !empty($error['message']) ? $error['message'] : 'unknown database error';
            log_message('error', 'Database query failed in get_all: ' . $message);
            throw new Exception('Failed to load issues');
        }
        $issues = $query->result_array();

        return array(
            'total'        => $total,
            'open_count'   => $open_count,
            'closed_count' => $closed_count,
            'issues'       => $issues,
            'offset'       => $offset,
            'limit'        => $limit,
        );
    }

    /**
     * Create a new issue
     *
     * @param array $data Issue data
     * @return int Issue ID
     * @throws Exception
     */
    public function create($data)
    {
        // Validate required fields
        if (empty($data['project_id'])) {
            throw new Exception('project_id is required');
        }
        if (empty(trim((string) (isset($data['title']) ? $data['title'] : '')))) {
            throw new Exception('title is required');
        }
        if (empty(trim((string) (isset($data['description']) ? $data['description'] : '')))) {
            throw new Exception('description is required');
        }

        // Filter allowed fields
        $insert_data = $this->_filter_fields($data);
        $this->_validate_values($insert_data);

        // Encode JSON fields
        $insert_data = $this->_encode_json_fields($insert_data);

        // Set defaults
        if (!isset($insert_data['status'])) {
            $insert_data['status'] = 'open';
        }
        if (!isset($insert_data['applied'])) {
            $insert_data['applied'] = 0;
        }
        if (!isset($insert_data['created'])) {
            $insert_data['created'] = time();
        }

        $ok = $this->db->insert('project_issues', $insert_data);
        $insert_id = $ok ? $this->db->insert_id() : 0;

        if (!$insert_id) {
            throw new Exception($this->_db_failure_message('Failed to create issue'));
        }

        return $insert_id;
    }

    /**
     * Update an issue
     *
     * @param int $id Issue ID
     * @param array $data Update data
     * @return bool
     * @throws Exception
     */
    public function update($id, $data)
    {
        $id = (int) $id;
        
        if (!$this->exists($id)) {
            throw new Exception('Issue not found');
        }

        // Filter allowed fields
        $update_data = $this->_filter_fields($data);

        // Remove fields that shouldn't be updated
        unset($update_data['id']);
        unset($update_data['project_id']);
        unset($update_data['created']);
        unset($update_data['created_by']);

        // When clearing applied, clear applied_on and applied_by
        if (array_key_exists('applied', $update_data) && (int) $update_data['applied'] === 0) {
            $update_data['applied_on'] = null;
            $update_data['applied_by'] = null;
        }

        // Validate required fields when present
        if (array_key_exists('title', $update_data) && trim((string) $update_data['title']) === '') {
            throw new Exception('title is required');
        }
        if (array_key_exists('description', $update_data) && trim((string) $update_data['description']) === '') {
            throw new Exception('description is required');
        }

        if (empty($update_data)) {
            return true;
        }
        $this->_validate_values($update_data);

        // Encode JSON fields
        $update_data = $this->_encode_json_fields($update_data);

        $this->db->where('id', $id);
        if (!$this->db->update('project_issues', $update_data)) {
            throw new Exception($this->_db_failure_message('Failed to update issue'));
        }
        return true;
    }

    /**
     * Reject values the project_issues columns cannot hold, with a message naming the field,
     * instead of letting the insert fail on the server.
     *
     * @param array $data Filtered issue fields
     * @throws Exception
     */
    private function _validate_values($data)
    {
        $max_lengths = array('title' => 255, 'category' => 100, 'field_path' => 500, 'source' => 50);
        foreach ($max_lengths as $field => $max) {
            if (isset($data[$field]) && is_scalar($data[$field]) && mb_strlen((string) $data[$field]) > $max) {
                throw new Exception($field . ' must be ' . $max . ' characters or fewer');
            }
        }
        foreach (array('title', 'description', 'category', 'field_path', 'source', 'notes', 'severity', 'status') as $field) {
            if (isset($data[$field]) && !is_scalar($data[$field])) {
                throw new Exception($field . ' must be a string');
            }
        }
        if (isset($data['severity']) && $data['severity'] !== ''
            && !in_array($data['severity'], array('low', 'medium', 'high', 'critical'), true)) {
            throw new Exception('severity must be one of: low, medium, high, critical');
        }
        if (isset($data['status'])
            && !in_array($data['status'], array_merge(self::OPEN_STATUSES, self::CLOSED_STATUSES), true)) {
            throw new Exception('status must be one of: ' . implode(', ', array_merge(self::OPEN_STATUSES, self::CLOSED_STATUSES)));
        }
        if (isset($data['description']) && is_scalar($data['description']) && strlen((string) $data['description']) > 65535) {
            throw new Exception('description must be 64 KB or less');
        }
    }

    /**
     * Log the last database error and turn it into a message the API caller can act on.
     * Raw database text is only logged, not returned.
     *
     * @param string $prefix e.g. "Failed to create issue"
     * @return string
     */
    private function _db_failure_message($prefix)
    {
        $error = $this->db->error();
        $code = isset($error['code']) ? (int) $error['code'] : 0;
        $raw = !empty($error['message']) ? $error['message'] : 'unknown database error';
        log_message('error', 'project_issues: ' . $prefix . ' (' . $code . '): ' . $raw);

        switch ($code) {
            case 1054: // unknown column
            case 1146: // table doesn't exist
                return $prefix . ': the issues table is out of date on this server. An administrator needs to run the database migrations (Admin > Database Migrations, v1.3.0 upgrade).';
            case 1452: // foreign key: project_id
                return $prefix . ': project not found';
            case 1265: // data truncated (enum)
            case 1406: // data too long
                return $prefix . ': a field value is too long or not allowed (' . $raw . ')';
            default:
                return $prefix . ': database error ' . ($code ?: '') . ' (details in the server log)';
        }
    }

    /**
     * Delete an issue
     *
     * @param int $id Issue ID
     * @return bool
     */
    public function delete($id)
    {
        $id = (int) $id;
        $this->db->where('id', $id);
        return $this->db->delete('project_issues');
    }

    /**
     * Mark issue as applied
     *
     * @param int $id Issue ID
     * @param int $user_id User who applied the change
     * @return bool
     * @throws Exception
     */
    public function mark_as_applied($id, $user_id)
    {
        $id = (int) $id;
        $user_id = (int) $user_id;

        if (!$this->exists($id)) {
            throw new Exception('Issue not found');
        }

        $update_data = array(
            'applied'    => 1,
            'applied_by' => $user_id,
            'applied_on' => time(),
            'status'     => 'fixed',
        );

        $this->db->where('id', $id);
        return $this->db->update('project_issues', $update_data);
    }

    /**
     * Update issue status
     *
     * @param int $id Issue ID
     * @param string $status New status
     * @param int|null $user_id User making the change
     * @return bool
     * @throws Exception
     */
    public function update_status($id, $status, $user_id = null)
    {
        $id = (int) $id;
        $allowed_statuses = array('open', 'accepted', 'rejected', 'fixed', 'dismissed', 'false_positive');

        if (!in_array($status, $allowed_statuses)) {
            throw new Exception('Invalid status');
        }

        if (!$this->exists($id)) {
            throw new Exception('Issue not found');
        }

        $update_data = array(
            'status' => $status,
        );

        // If status is closed/resolved, set resolved timestamp
        if (in_array($status, self::CLOSED_STATUSES)) {
            $update_data['resolved'] = time();
            if ($user_id) {
                $update_data['resolved_by'] = (int) $user_id;
            }
        }

        $this->db->where('id', $id);
        return $this->db->update('project_issues', $update_data);
    }

    /**
     * Get issue statistics for a project
     *
     * @param int $project_id Project ID
     * @return array Statistics
     */
    public function get_project_stats($project_id)
    {
        $project_id = (int) $project_id;

        // Total issues
        $this->db->where('project_id', $project_id);
        $total = $this->db->count_all_results('project_issues');

        // By status
        $this->db->select('status, COUNT(*) as count');
        $this->db->where('project_id', $project_id);
        $this->db->group_by('status');
        $by_status = $this->db->get('project_issues')->result_array();

        // By category
        $this->db->select('category, COUNT(*) as count');
        $this->db->where('project_id', $project_id);
        $this->db->where('category IS NOT NULL');
        $this->db->group_by('category');
        $by_category = $this->db->get('project_issues')->result_array();

        // By severity
        $this->db->select('severity, COUNT(*) as count');
        $this->db->where('project_id', $project_id);
        $this->db->where('severity IS NOT NULL');
        $this->db->group_by('severity');
        $by_severity = $this->db->get('project_issues')->result_array();

        // Applied count
        $this->db->where('project_id', $project_id);
        $this->db->where('applied', 1);
        $applied_count = $this->db->count_all_results('project_issues');

        $open = 0;
        $closed = 0;
        foreach ($by_status as $row) {
            if (in_array($row['status'], self::OPEN_STATUSES, true)) {
                $open += (int) $row['count'];
            } elseif (in_array($row['status'], self::CLOSED_STATUSES, true)) {
                $closed += (int) $row['count'];
            }
        }

        return array(
            'total'       => $total,
            'open'        => $open,
            'closed'      => $closed,
            'by_status'   => $by_status,
            'by_category' => $by_category,
            'by_severity' => $by_severity,
            'applied'     => $applied_count,
        );
    }

    /**
     * Check if issue exists
     *
     * @param int $id Issue ID
     * @return bool
     */
    public function exists($id)
    {
        $this->db->where('id', (int) $id);
        return $this->db->count_all_results('project_issues') > 0;
    }

    /**
     * Bulk update status
     *
     * @param array $ids Issue IDs
     * @param string $status New status
     * @param int|null $user_id User making the change
     * @return int Number of rows affected
     * @throws Exception
     */
    public function bulk_update_status($ids, $status, $user_id = null)
    {
        if (empty($ids) || !is_array($ids)) {
            return 0;
        }

        $allowed_statuses = array('open', 'accepted', 'rejected', 'fixed', 'dismissed', 'false_positive');
        if (!in_array($status, $allowed_statuses)) {
            throw new Exception('Invalid status');
        }

        $ids = array_map('intval', $ids);
        $ids = array_filter($ids);

        if (empty($ids)) {
            return 0;
        }

        $update_data = array(
            'status' => $status,
        );

        // If status is closed/resolved, set resolved timestamp
        if (in_array($status, self::CLOSED_STATUSES)) {
            $update_data['resolved'] = time();
            if ($user_id) {
                $update_data['resolved_by'] = (int) $user_id;
            }
        }

        $this->db->where_in('id', $ids);
        $this->db->update('project_issues', $update_data);
        
        return $this->db->affected_rows();
    }

    /**
     * Bulk delete issues
     *
     * @param array $ids Issue IDs
     * @return int Number of rows affected
     */
    public function bulk_delete($ids)
    {
        if (empty($ids) || !is_array($ids)) {
            return 0;
        }

        $ids = array_map('intval', $ids);
        $ids = array_filter($ids);

        if (empty($ids)) {
            return 0;
        }

        $this->db->where_in('id', $ids);
        $this->db->delete('project_issues');

        return $this->db->affected_rows();
    }

    /**
     * Apply filters to query
     *
     * @param array $filters
     */
    private function _apply_filters($filters, $include_project_title_search = false)
    {
        // Scope restricts the status set; an explicit status filter further narrows within the scope.
        // Qualify columns: get_all() joins editor_projects, which also has status.
        if (isset($filters['scope']) && !empty($filters['scope'])) {
            if ($filters['scope'] === 'open') {
                $this->db->where_in('project_issues.status', self::OPEN_STATUSES);
            } elseif ($filters['scope'] === 'closed') {
                $this->db->where_in('project_issues.status', self::CLOSED_STATUSES);
            }
        }

        if (isset($filters['status']) && !empty($filters['status'])) {
            $vals = is_array($filters['status']) ? $filters['status'] : explode(',', $filters['status']);
            $vals = array_values(array_filter(array_map('trim', $vals), 'strlen'));
            if (count($vals) > 1) {
                $this->db->where_in('project_issues.status', $vals);
            } elseif (count($vals) === 1) {
                $this->db->where('project_issues.status', $vals[0]);
            }
        }

        if (isset($filters['category']) && !empty($filters['category'])) {
            $vals = is_array($filters['category']) ? $filters['category'] : explode(',', $filters['category']);
            $vals = array_values(array_filter(array_map('trim', $vals), 'strlen'));
            if (count($vals) > 1) {
                $this->db->where_in('project_issues.category', $vals);
            } elseif (count($vals) === 1) {
                $this->db->where('project_issues.category', $vals[0]);
            }
        }

        if (isset($filters['severity']) && !empty($filters['severity'])) {
            $vals = is_array($filters['severity']) ? $filters['severity'] : explode(',', $filters['severity']);
            $vals = array_values(array_filter(array_map('trim', $vals), 'strlen'));
            if (count($vals) > 1) {
                $this->db->where_in('project_issues.severity', $vals);
            } elseif (count($vals) === 1) {
                $this->db->where('project_issues.severity', $vals[0]);
            }
        }

        if (isset($filters['applied']) && $filters['applied'] !== null && $filters['applied'] !== '') {
            $vals = is_array($filters['applied']) ? $filters['applied'] : explode(',', (string) $filters['applied']);
            $vals = array_values(array_unique(array_filter(array_map('trim', $vals), function ($v) {
                return $v === '0' || $v === '1';
            })));
            if (count($vals) === 1) {
                $this->db->where('project_issues.applied', (int) $vals[0]);
            }
            // If both '0' and '1' are selected, do not restrict.
        }

        if (!empty($filters['search']) && trim((string) $filters['search']) !== '') {
            $q = trim((string) $filters['search']);
            $this->db->group_start();
            $this->db->like('project_issues.title', $q);
            $this->db->or_like('project_issues.field_path', $q);
            $this->db->or_like('project_issues.description', $q);
            if ($include_project_title_search) {
                $this->db->or_like('editor_projects.title', $q);
            }
            $this->db->group_end();
        }

        if (isset($filters['field_path']) && !empty($filters['field_path'])) {
            $this->db->like('project_issues.field_path', $filters['field_path']);
        }

        if (isset($filters['id']) && $filters['id'] !== null && $filters['id'] !== '') {
            $this->db->where('project_issues.id', (int) $filters['id']);
        }

        if (isset($filters['project_id']) && $filters['project_id'] !== null && $filters['project_id'] !== '') {
            $this->db->where('project_issues.project_id', (int) $filters['project_id']);
        }
    }

    /**
     * Filter fields to only allowed ones
     *
     * @param array $data
     * @return array
     */
    private function _filter_fields($data)
    {
        $filtered = array();
        foreach ($this->issue_fields as $field) {
            if (isset($data[$field])) {
                $filtered[$field] = $data[$field];
            }
        }
        return $filtered;
    }

    /**
     * Encode JSON fields
     *
     * @param array $data
     * @return array
     */
    private function _encode_json_fields($data)
    {
        $json_fields = array('current_metadata', 'suggested_metadata');
        foreach ($json_fields as $field) {
            if (isset($data[$field])) {
                if (is_array($data[$field]) || is_object($data[$field])) {
                    $data[$field] = json_encode($data[$field], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
        }
        return $data;
    }

    /**
     * Decode JSON fields
     *
     * @param array $row
     * @return array
     */
    private function _decode_json_fields($row)
    {
        $json_fields = array('current_metadata', 'suggested_metadata');
        foreach ($json_fields as $field) {
            if (isset($row[$field]) && !empty($row[$field])) {
                $decoded = json_decode($row[$field], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $row[$field] = $decoded;
                }
            }
        }
        return $row;
    }
}
