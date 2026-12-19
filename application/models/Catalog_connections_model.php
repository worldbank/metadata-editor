<?php

/**
 * API keys cannot be stored or read on this site (key file, folder, sodium or database
 * not ready). The message is detailed: show it to administrators only.
 */
class Catalog_credential_storage_exception extends Exception {

	private $public_message;

	/**
	 * @param string $message        Detailed message (may contain paths): for logs only
	 * @param string $public_message Message without server details, for administrators
	 */
	public function __construct($message, $public_message = null)
	{
		parent::__construct($message);
		$this->public_message = $public_message;
	}

	public function public_message()
	{
		return $this->public_message !== null ? $this->public_message : 'Catalog API keys cannot be saved right now.';
	}
}

/**
 * Shared and personal catalogs (publish destinations) and per-user API keys.
 */
class Catalog_connections_model extends CI_Model {

	public function __construct()
	{
		parent::__construct();
		$this->load->helper('catalog');
	}

	/**
	 * Catalogs this user may see: official, their private, or a row they have a key on.
	 *
	 * @param int $user_id
	 * @return array
	 */
	function get_connections($user_id)
	{
		$user_id = (int) $user_id;
		$this->db->select($this->catalog_select_fields());
		$this->db->order_by('title', 'ASC');
		$catalogs = $this->db->get('editor_catalogs')->result_array();

		$key_by_catalog = $this->credential_catalog_ids($user_id);
		$credentials = $this->user_credentials($user_id);

		$visible = array();
		foreach ($catalogs as $catalog) {
			if (!$this->user_can_see_catalog($catalog, $user_id, $key_by_catalog)) {
				continue;
			}
			$catalog = $this->normalize_catalog_row($catalog);
			$credential = isset($credentials[(int) $catalog['id']]) ? $credentials[(int) $catalog['id']] : false;
			$catalog = array_merge($catalog, $this->credential_summary($credential));
			$visible[] = $catalog;
		}

		return $visible;
	}

	/**
	 * Catalog plus this user's credential status (never the key). False if missing or not visible.
	 * Use require_connection() to get the decrypted key for publishing.
	 *
	 * @param int $user_id
	 * @param int $id
	 * @return array|false
	 */
	function get_connection($user_id, $id)
	{
		$catalog = $this->get_catalog($id);
		if (!$catalog) {
			return false;
		}

		$user_id = (int) $user_id;
		$credential = $this->get_credential((int) $id, $user_id);
		$key_by_catalog = $credential ? array((int) $id => true) : $this->credential_catalog_ids($user_id);
		if (!$this->user_can_see_catalog($catalog, $user_id, $key_by_catalog)) {
			return false;
		}

		$catalog = array_merge($catalog, $this->credential_summary($credential));
		$catalog['user_id'] = $user_id;

		return $catalog;
	}

	/**
	 * Catalog + API key, or throw.
	 *
	 * @param int $user_id
	 * @param int $id
	 * @return array
	 */
	function require_connection($user_id, $id)
	{
		$conn = $this->get_connection($user_id, $id);
		if (!$conn) {
			throw new Exception('Target catalog connection was not found');
		}

		if (!$this->credentials_encrypted()) {
			throw new Exception('Catalog API keys are not available until the database is updated. Ask your administrator to run the database migrations.');
		}

		$credential = $this->get_credential((int) $id, (int) $user_id);
		if (!$credential || empty($credential['api_key_enc'])) {
			throw new Exception('API key not found for this catalog. Add your API key in catalog settings.');
		}

		$this->load->library('Catalog_credentials_key');
		try {
			$conn['api_key'] = $this->catalog_credentials_key->decrypt($credential['api_key_enc']);
		} catch (Catalog_credentials_key_exception $e) {
			log_message('error', 'Catalog credential ' . (int) $credential['id'] . ' cannot be decrypted: ' . $e->getMessage());
			throw new Exception('Your saved API key for this catalog cannot be read (the catalog credentials key is missing or has changed). Re-enter your API key in catalog settings.');
		}

		return $conn;
	}

	/**
	 * Catalog identity (never includes api_key).
	 *
	 * @param int $id
	 * @return array|false
	 */
	function get_catalog($id)
	{
		$this->db->select($this->catalog_select_fields());
		$this->db->where('id', (int) $id);
		$row = $this->db->get('editor_catalogs')->row_array();
		return $row ? $this->normalize_catalog_row($row) : false;
	}

	/**
	 * @param int $catalog_id
	 * @param int $user_id
	 * @return array|false
	 */
	function get_credential($catalog_id, $user_id)
	{
		$row = $this->db
			->where('catalog_id', (int) $catalog_id)
			->where('user_id', (int) $user_id)
			->get('editor_catalog_credentials')
			->row_array();
		return $row ? $row : false;
	}

	/**
	 * Create a catalog and optionally store this user's API key.
	 * Personal rows may reuse a shared URL. Shared URLs must be unique among shared rows.
	 *
	 * @param array $options title, url, api_key, user_id, type, is_official
	 * @param bool $can_manage_official
	 * @return int catalog id
	 */
	function create($options = [], $can_manage_official = false)
	{
		$user_id = isset($options['user_id']) ? (int) $options['user_id'] : 0;
		if ($user_id < 1) {
			throw new Exception('Field is required: user_id');
		}

		$type = $this->normalize_type(isset($options['type']) ? $options['type'] : 'nada');
		$title = isset($options['title']) ? trim((string) $options['title']) : '';
		if ($title === '') {
			throw new Exception('Field is required: title');
		}

		$is_official = 0;
		if ($can_manage_official && array_key_exists('is_official', $options)) {
			$is_official = catalog_is_official($options['is_official']) ? 1 : 0;
		}

		$url = isset($options['url']) ? trim((string) $options['url']) : '';
		if ($url === 'https://' || $url === 'http://') {
			$url = '';
		}
		$url_normalized = null;

		if (catalog_type_is_nada($type)) {
			if ($url === '') {
				throw new Exception('Field is required: url');
			}
			$this->assert_nada_url($url);
			$url_normalized = normalize_catalog_url($url);
			$url = $url_normalized;
		} elseif ($url !== '') {
			$url_normalized = normalize_catalog_url($url);
			$url = $url_normalized;
		} else {
			$url = null;
		}

		if ($is_official && $url_normalized) {
			$existing = $this->get_official_by_normalized_url($url_normalized);
			if ($existing) {
				throw new Exception('A shared connection with this URL already exists');
			}
		}

		$now = time();
		$data = array(
			'uid' => $this->allocate_uid($title),
			'title' => $title,
			'type' => $type,
			'is_official' => $is_official,
			'url' => $url,
			'url_normalized' => $url_normalized,
			'created' => $now,
			'changed' => $now,
			'created_by' => $user_id,
		);

		$api_key = isset($options['api_key']) ? trim((string) $options['api_key']) : '';
		if ($api_key !== '') {
			$this->assert_credential_storage();
		}

		// Catalog and key together: a failed key save must not leave a catalog behind
		$this->db->trans_begin();
		try {
			$this->db->insert('editor_catalogs', $data);
			$catalog_id = (int) $this->db->insert_id();
			$this->upsert_credential($catalog_id, $user_id, $api_key);
		} catch (Exception $e) {
			$this->db->trans_rollback();
			throw $e;
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			throw new Exception('Failed to create catalog connection');
		}
		$this->db->trans_commit();

		return $catalog_id;
	}

	/**
	 * Update identity (owner or catalog admin) and/or this user's API key.
	 *
	 * @param int $catalog_id
	 * @param array $options
	 * @param bool $can_manage_official
	 * @return bool
	 */
	function update($catalog_id, $options = [], $can_manage_official = false)
	{
		$catalog = $this->get_catalog($catalog_id);
		if (!$catalog) {
			throw new Exception('Catalog connection was not found');
		}

		$user_id = isset($options['user_id']) ? (int) $options['user_id'] : 0;
		if ($user_id < 1) {
			throw new Exception('Field is required: user_id');
		}

		if (!$this->user_can_see_catalog($catalog, $user_id)) {
			throw new Exception('Catalog connection was not found');
		}

		$is_official = catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0);
		if ($can_manage_official && array_key_exists('is_official', $options)) {
			$is_official = catalog_is_official($options['is_official']);
		}

		if ($this->user_can_edit_identity($catalog, $user_id, $can_manage_official)) {
			$update = array();
			if (isset($options['title']) && trim((string) $options['title']) !== '') {
				$update['title'] = trim((string) $options['title']);
			}
			if (isset($options['type']) && trim((string) $options['type']) !== '') {
				$update['type'] = $this->normalize_type($options['type']);
			}

			$type = isset($update['type']) ? $update['type'] : $catalog['type'];
			if (array_key_exists('url', $options)) {
				$url = trim((string) $options['url']);
				if ($url === 'https://' || $url === 'http://') {
					$url = '';
				}
				if (catalog_type_is_nada($type)) {
					if ($url === '') {
						throw new Exception('Field is required: url');
					}
					$this->assert_nada_url($url);
					$url_normalized = normalize_catalog_url($url);
					$update['url'] = $url_normalized;
					$update['url_normalized'] = $url_normalized;
				} elseif ($url === '') {
					$update['url'] = null;
					$update['url_normalized'] = null;
				} else {
					$url_normalized = normalize_catalog_url($url);
					$update['url'] = $url_normalized;
					$update['url_normalized'] = $url_normalized;
				}
			}

			$url_normalized = array_key_exists('url_normalized', $update)
				? $update['url_normalized']
				: $catalog['url_normalized'];

			if ($is_official && $url_normalized) {
				$other = $this->get_official_by_normalized_url($url_normalized);
				if ($other && (int) $other['id'] !== (int) $catalog_id) {
					throw new Exception('A shared connection with this URL already exists');
				}
			}

			if (!empty($update)) {
				$update['changed'] = time();
				$this->db->where('id', (int) $catalog_id)->update('editor_catalogs', $update);
			}
		}

		if ($can_manage_official && array_key_exists('is_official', $options)) {
			$was_official = catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0);
			if ($is_official && !$was_official) {
				$latest = $this->get_catalog($catalog_id);
				$url_normalized = $latest && !empty($latest['url_normalized'])
					? $latest['url_normalized']
					: (isset($catalog['url_normalized']) ? $catalog['url_normalized'] : null);
				if ($url_normalized) {
					$other = $this->get_official_by_normalized_url($url_normalized);
					if ($other && (int) $other['id'] !== (int) $catalog_id) {
						throw new Exception('A shared connection with this URL already exists');
					}
				}
			}
			if ($is_official !== $was_official) {
				$this->db->where('id', (int) $catalog_id)->update('editor_catalogs', array(
					'is_official' => $is_official ? 1 : 0,
					'changed' => time(),
				));
				if (!$is_official) {
					$this->clear_curators((int) $catalog_id);
				}
			}
		}

		if (array_key_exists('api_key', $options) && $options['api_key'] !== null && trim((string) $options['api_key']) !== '') {
			$this->upsert_credential((int) $catalog_id, $user_id, $options['api_key']);
		}

		return true;
	}

	/**
	 * Remove this user's API key. Owner or catalog admin may delete the catalog row.
	 *
	 * @param int $catalog_id
	 * @param int $user_id
	 * @param bool $delete_catalog
	 * @param bool $can_manage_official
	 * @return bool
	 */
	function delete($catalog_id, $user_id, $delete_catalog = false, $can_manage_official = false)
	{
		$catalog = $this->get_catalog($catalog_id);
		if (!$catalog) {
			throw new Exception('Catalog connection was not found');
		}

		if (!$this->user_can_see_catalog($catalog, $user_id)) {
			throw new Exception('Catalog connection was not found');
		}

		$this->db
			->where('catalog_id', (int) $catalog_id)
			->where('user_id', (int) $user_id)
			->delete('editor_catalog_credentials');

		if ($delete_catalog) {
			if (!$this->user_can_edit_identity($catalog, $user_id, $can_manage_official)) {
				throw new Exception('You cannot delete this catalog connection');
			}
			$this->db->where('id', (int) $catalog_id)->delete('editor_catalogs');
		}

		return true;
	}

	function exists($catalog_id, $user_id)
	{
		return $this->get_connection($user_id, $catalog_id) ? true : false;
	}

	function get_by_id($id, $user_id)
	{
		return $this->get_connection($user_id, $id);
	}

	function validate($data, $is_update = false)
	{
		if (empty($data['title'])) {
			throw new Exception('Field is required: title');
		}
		$type = $this->normalize_type(isset($data['type']) ? $data['type'] : 'nada');
		if (catalog_type_is_nada($type)) {
			if (empty($data['url'])) {
				throw new Exception('Field is required: url');
			}
			$this->assert_nada_url($data['url']);
			normalize_catalog_url($data['url']);
		} elseif (!empty($data['url'])) {
			normalize_catalog_url($data['url']);
		}
		if ($is_update && empty($data['id'])) {
			throw new Exception('Field is required: id');
		}
		return true;
	}

	function count_by_user($user_id)
	{
		$this->db->where('user_id', (int) $user_id);
		return $this->db->count_all_results('editor_catalog_credentials');
	}

	function get_all()
	{
		$this->db->select($this->catalog_select_fields());
		$this->db->order_by('title', 'ASC');
		return $this->db->get('editor_catalogs')->result_array();
	}

	/**
	 * Shared catalogs available for Submit for publishing.
	 *
	 * @return array<int, array>
	 */
	function get_official_catalogs()
	{
		$this->db->select($this->catalog_select_fields());
		$this->db->where('is_official', 1);
		$this->db->order_by('title', 'ASC');
		$rows = $this->db->get('editor_catalogs')->result_array();

		$out = array();
		foreach ($rows as $row) {
			$out[] = $this->normalize_catalog_row($row);
		}
		return $out;
	}

	function get_official_by_normalized_url($url_normalized)
	{
		if ($url_normalized === null || $url_normalized === '') {
			return false;
		}
		$row = $this->db
			->where('url_normalized', $url_normalized)
			->where('is_official', 1)
			->get('editor_catalogs')
			->row_array();
		return $row ? $row : false;
	}

	function get_catalog_by_normalized_url($url_normalized)
	{
		return $this->get_official_by_normalized_url($url_normalized);
	}

	/**
	 * @param array $catalog
	 * @param int $user_id
	 * @param bool $can_manage_official
	 * @return bool
	 */
	function user_can_edit_identity($catalog, $user_id, $can_manage_official)
	{
		if (catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0)) {
			return (bool) $can_manage_official;
		}
		if ((int) $catalog['created_by'] === (int) $user_id) {
			return true;
		}
		return $can_manage_official && empty($catalog['created_by']);
	}

	private function user_can_see_catalog($catalog, $user_id, $key_by_catalog = null)
	{
		if (catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0)) {
			return true;
		}
		if ((int) $catalog['created_by'] === (int) $user_id) {
			return true;
		}
		if ($key_by_catalog === null) {
			$key_by_catalog = $this->credential_catalog_ids($user_id);
		}
		return !empty($key_by_catalog[(int) $catalog['id']]);
	}

	private function credential_catalog_ids($user_id)
	{
		$key_by_catalog = array();
		if (!$user_id) {
			return $key_by_catalog;
		}
		$rows = $this->db
			->select('catalog_id')
			->where('user_id', (int) $user_id)
			->get('editor_catalog_credentials')
			->result_array();
		foreach ($rows as $row) {
			$key_by_catalog[(int) $row['catalog_id']] = true;
		}
		return $key_by_catalog;
	}

	private function catalog_select_fields()
	{
		return 'id, uid, title, type, is_official, url, url_normalized, created, changed, created_by';
	}

	private function normalize_catalog_row($catalog)
	{
		$catalog['is_official'] = catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0) ? 1 : 0;
		return $catalog;
	}

	private function upsert_credential($catalog_id, $user_id, $api_key)
	{
		$api_key = $api_key === null ? '' : trim((string) $api_key);
		if ($api_key === '') {
			return;
		}

		$this->assert_credential_storage();

		$this->load->library('Catalog_credentials_key');
		try {
			$encrypted = array(
				'api_key_enc' => $this->catalog_credentials_key->encrypt($api_key),
				'key_fingerprint' => $this->catalog_credentials_key->fingerprint(),
				'key_last4' => substr($api_key, -4),
			);
		} catch (Catalog_credentials_key_exception $e) {
			throw new Catalog_credential_storage_exception('Cannot save the API key: ' . $e->getMessage(), $e->public_message());
		}

		$now = time();
		$existing = $this->get_credential($catalog_id, $user_id);
		if ($existing) {
			$this->db
				->where('id', (int) $existing['id'])
				->update('editor_catalog_credentials', array_merge($encrypted, array(
					'changed' => $now,
				)));
			return;
		}

		$this->db->insert('editor_catalog_credentials', array_merge($encrypted, array(
			'catalog_id' => (int) $catalog_id,
			'user_id' => (int) $user_id,
			'created' => $now,
			'changed' => $now,
		)));
	}

	/**
	 * Whether API keys can be saved and read on this site, without creating anything.
	 *
	 * @return array available (bool), message (string|null, detailed: administrators only)
	 */
	function credential_storage_status()
	{
		if (!$this->credentials_encrypted()) {
			return array(
				'available' => false,
				'reason' => 'migration_needed',
				'message' => 'Run the database migrations before catalog API keys can be saved.',
				'detail' => 'editor_catalog_credentials.api_key_enc is missing: run php index.php cli/migrate latest.',
			);
		}
		$this->load->library('Catalog_credentials_key');
		return $this->catalog_credentials_key->storage_status();
	}

	/**
	 * @throws Catalog_credential_storage_exception
	 */
	private function assert_credential_storage()
	{
		$status = $this->credential_storage_status();
		if (!$status['available']) {
			throw new Catalog_credential_storage_exception('Cannot save the API key: ' . $status['detail'], $status['message']);
		}
	}

	/**
	 * The encrypted-credentials migration has run.
	 */
	private function credentials_encrypted()
	{
		static $migrated = null;
		if ($migrated === null) {
			$migrated = $this->db->field_exists('api_key_enc', 'editor_catalog_credentials');
		}
		return $migrated;
	}

	/**
	 * This user's credential rows keyed by catalog id (encrypted values only).
	 *
	 * @param int $user_id
	 * @return array<int, array>
	 */
	private function user_credentials($user_id)
	{
		$out = array();
		if (!$user_id || !$this->credentials_encrypted()) {
			return $out;
		}
		$query = $this->db
			->select('id, catalog_id, api_key_enc, key_fingerprint, key_last4')
			->where('user_id', (int) $user_id)
			->get('editor_catalog_credentials');
		$rows = $query ? $query->result_array() : array();
		foreach ($rows as $row) {
			$out[(int) $row['catalog_id']] = $row;
		}
		return $out;
	}

	/**
	 * has_credential: a key is saved and can be read with the current catalog credentials key.
	 * credential_unreadable: a key is saved but was encrypted with a key that is gone.
	 *
	 * @param array|false $credential
	 * @return array
	 */
	private function credential_summary($credential)
	{
		if (!$credential || empty($credential['api_key_enc'])) {
			return array('has_credential' => false, 'credential_unreadable' => false, 'key_last4' => null);
		}

		$readable = isset($credential['key_fingerprint'])
			&& $credential['key_fingerprint'] !== ''
			&& $credential['key_fingerprint'] === $this->current_fingerprint();

		return array(
			'has_credential' => $readable,
			'credential_unreadable' => !$readable,
			'key_last4' => $readable ? $credential['key_last4'] : null,
		);
	}

	/**
	 * Fingerprint of the catalog credentials key, or NULL when there is no usable key.
	 */
	private function current_fingerprint()
	{
		$this->load->library('Catalog_credentials_key');
		try {
			return $this->catalog_credentials_key->fingerprint(false);
		} catch (Catalog_credentials_key_exception $e) {
			return null;
		}
	}

	/**
	 * Saved keys that cannot be decrypted with the current catalog credentials key (for the dashboard check).
	 *
	 * @param string|null $fingerprint
	 * @return int
	 */
	function count_unreadable_credentials($fingerprint)
	{
		$this->db->from('editor_catalog_credentials');
		if ($fingerprint !== null && $fingerprint !== '') {
			$this->db->group_start()
				->where('key_fingerprint IS NULL', null, false)
				->or_where('key_fingerprint !=', $fingerprint)
				->group_end();
		}
		return (int) $this->db->count_all_results();
	}

	/**
	 * Remove all of a user's saved catalog keys (user deletion).
	 *
	 * @param int $user_id
	 */
	function delete_user_credentials($user_id)
	{
		$this->db->where('user_id', (int) $user_id)->delete('editor_catalog_credentials');
	}

	private function allocate_uid($title)
	{
		$base = catalog_uid_slug($title);
		$uid = $base;
		$i = 2;
		while ($this->uid_exists($uid)) {
			$uid = $base . '-' . $i;
			$i++;
		}
		return $uid;
	}

	private function uid_exists($uid)
	{
		$row = $this->db->select('id')->where('uid', $uid)->get('editor_catalogs')->row_array();
		return !empty($row);
	}

	private function normalize_type($type)
	{
		$type = strtolower(trim((string) $type));
		if ($type === '' || $type === 'nada') {
			return 'nada';
		}
		if ($type === 'other' || $type === 'external') {
			return 'other';
		}
		return $type;
	}

	/**
	 * Curators assigned to a shared catalog.
	 *
	 * @param int $catalog_id
	 * @return array<int, array>
	 */
	function get_curators($catalog_id)
	{
		if (!$this->db->table_exists('catalog_curators')) {
			return array();
		}

		$this->db->select('catalog_curators.user_id, users.username, users.email, meta.first_name, meta.last_name');
		$this->db->from('catalog_curators');
		$this->db->join('users', 'users.id = catalog_curators.user_id');
		$this->db->join('meta', 'meta.user_id = users.id', 'left');
		$this->db->where('catalog_curators.catalog_id', (int) $catalog_id);
		$this->db->order_by('users.username', 'ASC');
		return $this->db->get()->result_array();
	}

	/**
	 * @param int $catalog_id
	 * @param int $user_id
	 * @return bool
	 */
	function add_curator($catalog_id, $user_id)
	{
		$catalog = $this->get_catalog($catalog_id);
		if (!$catalog) {
			throw new Exception('Catalog connection was not found');
		}
		if (!catalog_is_official(isset($catalog['is_official']) ? $catalog['is_official'] : 0)) {
			throw new Exception('Curators can only be assigned to shared connections');
		}

		$user_id = (int) $user_id;
		if ($user_id < 1) {
			throw new Exception('User is required');
		}

		$user = $this->db->select('id')->where('id', $user_id)->get('users')->row_array();
		if (!$user) {
			throw new Exception('User was not found');
		}

		if (!$this->db->table_exists('catalog_curators')) {
			throw new Exception('Catalog curators table is missing');
		}

		$existing = $this->db
			->where('catalog_id', (int) $catalog_id)
			->where('user_id', $user_id)
			->get('catalog_curators')
			->row_array();
		if ($existing) {
			return true;
		}

		$this->db->insert('catalog_curators', array(
			'catalog_id' => (int) $catalog_id,
			'user_id' => $user_id,
			'created' => time(),
		));
		return true;
	}

	/**
	 * @param int $catalog_id
	 * @param int $user_id
	 * @return bool
	 */
	function remove_curator($catalog_id, $user_id)
	{
		if (!$this->db->table_exists('catalog_curators')) {
			return true;
		}

		$this->db
			->where('catalog_id', (int) $catalog_id)
			->where('user_id', (int) $user_id)
			->delete('catalog_curators');
		return true;
	}

	/**
	 * @param int $catalog_id
	 * @return bool
	 */
	function clear_curators($catalog_id)
	{
		if (!$this->db->table_exists('catalog_curators')) {
			return true;
		}

		$this->db->where('catalog_id', (int) $catalog_id)->delete('catalog_curators');
		return true;
	}

	private function assert_nada_url($url)
	{
		$lower = strtolower($url);
		if (strpos($lower, 'index.php') !== false || preg_match('#/api(/|$)#', $lower)) {
			throw new Exception('URL must point to the root of the catalog. Remove index.php or /api');
		}
	}
}
