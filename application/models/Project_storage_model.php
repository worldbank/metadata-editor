<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Size of each project folder (table project_storage).
 *
 * Code that adds or removes project files calls Editor_model::storage_changed(). The folder is
 * counted once, at the end of the request or background job, however many files changed.
 * The numbers are a copy of what is on disk and can be rebuilt with cli/project_storage/update.
 */
class Project_storage_model extends CI_Model
{
	/** @var array Projects to count, sid => true */
	private $changed = array();

	private $registered = false;

	/** @var bool|null */
	private $has_table = null;

	/**
	 * Count this project when the request ends.
	 *
	 * @param int $sid
	 */
	public function mark_changed($sid)
	{
		if ((int) $sid < 1) {
			return;
		}
		$this->changed[(int) $sid] = true;

		if (!$this->registered) {
			$this->registered = true;
			register_shutdown_function(array($this, 'update_changed'));
		}
	}

	/**
	 * Count the projects marked as changed. Never throws: a wrong size must not fail an upload.
	 */
	public function update_changed()
	{
		$sids = array_keys($this->changed);
		$this->changed = array();

		foreach ($sids as $sid) {
			try {
				$this->update($sid);
			} catch (Throwable $e) {
				log_message('error', 'Project size not updated, project ' . $sid . ': ' . $e->getMessage());
			}
		}
	}

	/**
	 * Count the files of a project and save the result.
	 *
	 * @param int $sid
	 * @return array size, file_count
	 * @throws Exception
	 */
	public function update($sid)
	{
		// An error elsewhere in the request can leave a half-built query behind
		$this->db->reset_query();

		$result = $this->count_files($this->Editor_model->get_project_folder($sid));
		$this->save($sid, $result['size'], $result['file_count']);
		return $result;
	}

	/**
	 * Save the size of a project. Does nothing when the project doesn't exist.
	 *
	 * @param int $sid
	 * @param int $size_bytes
	 * @param int $file_count
	 * @throws Exception
	 */
	public function save($sid, $size_bytes, $file_count)
	{
		if (!$this->table_exists()) {
			return;
		}

		$db_debug = $this->db->db_debug;
		$this->db->db_debug = false;
		try {
			$saved = $this->db->query(
				'INSERT INTO project_storage (sid, size_bytes, file_count, changed_at)
				SELECT id, ?, ?, ? FROM editor_projects WHERE id = ?
				ON DUPLICATE KEY UPDATE size_bytes = VALUES(size_bytes), file_count = VALUES(file_count), changed_at = VALUES(changed_at)',
				array((int) $size_bytes, (int) $file_count, time(), (int) $sid)
			);
			$error = $this->db->error();
		} finally {
			$this->db->db_debug = $db_debug;
		}

		if ($saved === false) {
			throw new Exception($error['message']);
		}
	}

	/**
	 * @param int $sid
	 */
	public function delete($sid)
	{
		unset($this->changed[(int) $sid]);
		if ($this->table_exists()) {
			$this->db->where('sid', (int) $sid);
			$this->db->delete('project_storage');
		}
	}

	/**
	 * Largest projects.
	 *
	 * @param int $limit
	 * @return array
	 */
	public function get_largest_projects($limit = 20)
	{
		return $this->db->query(
			$this->project_sql() . ' ORDER BY s.size_bytes DESC, s.sid LIMIT ' . (int) $limit
		)->result_array();
	}

	/**
	 * All counted projects after a project ID, for exports in parts.
	 *
	 * @param int $after_id
	 * @param int $limit
	 * @return array
	 */
	public function get_projects($after_id, $limit)
	{
		return $this->db->query(
			$this->project_sql() . ' WHERE s.sid > ? ORDER BY s.sid LIMIT ' . (int) $limit,
			array((int) $after_id)
		)->result_array();
	}

	/**
	 * Total per owner, largest first. A version counts for the owner of its main project.
	 *
	 * @param int|null $limit
	 * @return array
	 */
	public function get_owner_totals($limit = null)
	{
		return $this->db->query(
			'SELECT t.owner_id, u.username AS owner, t.projects, t.size_bytes, t.file_count
			FROM (
				SELECT COALESCE(m.created_by, p.created_by) AS owner_id, COUNT(*) AS projects,
					SUM(s.size_bytes) AS size_bytes, SUM(s.file_count) AS file_count
				FROM project_storage s
				JOIN editor_projects p ON p.id = s.sid
				LEFT JOIN editor_projects m ON m.id = p.pid
				GROUP BY COALESCE(m.created_by, p.created_by)
			) t
			LEFT JOIN users u ON u.id = t.owner_id
			ORDER BY t.size_bytes DESC, t.owner_id' . ($limit ? ' LIMIT ' . (int) $limit : '')
		)->result_array();
	}

	/**
	 * @return array projects, counted, size_bytes, file_count, oldest (time of the oldest count)
	 */
	public function get_totals()
	{
		return $this->db->query(
			'SELECT (SELECT COUNT(*) FROM editor_projects) AS projects, COUNT(*) AS counted,
				COALESCE(SUM(s.size_bytes), 0) AS size_bytes,
				COALESCE(SUM(s.file_count), 0) AS file_count, MIN(s.changed_at) AS oldest
			FROM project_storage s JOIN editor_projects p ON p.id = s.sid'
		)->row_array();
	}

	public function table_exists()
	{
		if ($this->has_table === null) {
			$this->has_table = $this->db->table_exists('project_storage');
		}
		return $this->has_table;
	}

	private function count_files($folder)
	{
		$storage = $this->Editor_model->get_storage_path();
		// Without this, a storage drive that is not mounted would set every project to 0
		if (!is_dir($storage)) {
			throw new Exception('Storage folder not found');
		}
		if (!$folder || !is_dir($folder)) {
			return array('size' => 0, 'file_count' => 0);
		}
		if (realpath($folder) === realpath($storage)) {
			throw new Exception('Project has no folder of its own');
		}
		$this->load->helper('file');
		return get_dir_size($folder);
	}

	private function project_sql()
	{
		return 'SELECT s.sid, p.idno, p.type, p.title, p.pid, p.version_number,
				COALESCE(m.created_by, p.created_by) AS owner_id, u.username AS owner,
				s.size_bytes, s.file_count, s.changed_at
			FROM project_storage s
			JOIN editor_projects p ON p.id = s.sid
			LEFT JOIN editor_projects m ON m.id = p.pid
			LEFT JOIN users u ON u.id = COALESCE(m.created_by, p.created_by)';
	}
}
