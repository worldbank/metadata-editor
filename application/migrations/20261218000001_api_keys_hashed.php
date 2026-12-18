<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * API keys: store a SHA-256 hash and a 12-character prefix instead of the key.
 *
 * Existing keys are hashed in place, so scripts that use them keep working.
 * Keys of deleted users are removed. Keys shorter than 20 characters, and keys
 * whose prefix clashes with an older key, are revoked (their users can create
 * new ones from the profile page).
 */
class Migration_Api_keys_hashed extends MY_Migration {

	public function up()
	{
		$this->load->library('api_key_manager');

		if (!$this->db->table_exists('api_keys')) {
			throw new Exception('Migration_Api_keys_hashed: api_keys table missing');
		}

		$this->add_columns();
		$this->delete_orphan_keys();
		$this->hash_existing_keys();
		$this->add_indexes();

		log_message('info', 'Migration_Api_keys_hashed: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}

	private function add_columns()
	{
		$this->db->query('ALTER TABLE `api_keys` MODIFY `api_key` varchar(40) NULL');

		$columns = array(
			'key_hash' => 'ALTER TABLE `api_keys` ADD COLUMN `key_hash` varchar(64) NULL AFTER `api_key`',
			'key_prefix' => 'ALTER TABLE `api_keys` ADD COLUMN `key_prefix` varchar(12) NULL AFTER `key_hash`',
			'name' => 'ALTER TABLE `api_keys` ADD COLUMN `name` varchar(100) NULL',
			'expires_at' => 'ALTER TABLE `api_keys` ADD COLUMN `expires_at` int NULL',
			'last_used_at' => 'ALTER TABLE `api_keys` ADD COLUMN `last_used_at` int NULL',
			'revoked_at' => 'ALTER TABLE `api_keys` ADD COLUMN `revoked_at` int NULL',
			'created_by' => 'ALTER TABLE `api_keys` ADD COLUMN `created_by` int NULL',
		);

		foreach ($columns as $field => $sql) {
			if (!$this->db->field_exists($field, 'api_keys')) {
				$this->db->query($sql);
			}
		}
	}

	/**
	 * Keys with no user, or whose user was deleted.
	 */
	private function delete_orphan_keys()
	{
		$this->db->query('
			DELETE k FROM `api_keys` k
			LEFT JOIN `users` u ON u.id = k.user_id
			WHERE u.id IS NULL
		');
		$deleted = $this->db->affected_rows();
		if ($deleted > 0) {
			echo "API keys: removed {$deleted} key(s) of deleted users\n";
		}
	}

	private function hash_existing_keys()
	{
		$rows = $this->db
			->select('id, api_key')
			->where('key_hash IS NULL', null, false)
			->where('api_key IS NOT NULL', null, false)
			->order_by('id', 'ASC')
			->get('api_keys')
			->result_array();

		$used_prefixes = array();
		foreach ($this->db->select('key_prefix')->where('key_prefix IS NOT NULL', null, false)->get('api_keys')->result_array() as $row) {
			$used_prefixes[$row['key_prefix']] = true;
		}

		$now = time();
		$hashed = 0;
		$revoked = 0;

		foreach ($rows as $row) {
			$key = trim((string) $row['api_key']);

			if ($key === '' || strlen($key) < 20) {
				// Too short to look up safely by prefix: revoke and drop the plain value.
				$this->db->where('id', (int) $row['id'])->update('api_keys', array(
					'api_key' => null,
					'revoked_at' => $now,
				));
				$revoked++;
				continue;
			}

			$prefix = $this->api_key_manager->extract_prefix($key);
			$update = array(
				'api_key' => null,
				'key_hash' => $this->api_key_manager->hash_key($key),
				'key_prefix' => $prefix,
			);

			if (isset($used_prefixes[$prefix])) {
				// Unique prefix index: keep the older key, revoke this one.
				$update['key_prefix'] = null;
				$update['revoked_at'] = $now;
				$revoked++;
			} else {
				$used_prefixes[$prefix] = true;
				$hashed++;
			}

			$this->db->where('id', (int) $row['id'])->update('api_keys', $update);
		}

		echo "API keys: hashed {$hashed} key(s), revoked {$revoked}\n";
	}

	private function add_indexes()
	{
		$this->add_index_if_missing('unq_api_keys_key_prefix', 'ADD UNIQUE KEY `unq_api_keys_key_prefix` (`key_prefix`)');
		$this->add_index_if_missing('idx_api_keys_user_revoked', 'ADD KEY `idx_api_keys_user_revoked` (`user_id`, `revoked_at`)');
	}

	private function add_index_if_missing($index_name, $definition)
	{
		$found = $this->db->query('SHOW INDEX FROM `api_keys` WHERE Key_name = ' . $this->db->escape($index_name))->row_array();
		if (!$found) {
			$this->db->query('ALTER TABLE `api_keys` ' . $definition);
		}
	}
}
