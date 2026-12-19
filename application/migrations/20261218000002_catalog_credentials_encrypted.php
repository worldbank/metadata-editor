<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once(APPPATH . 'core/MY_Migration.php');

/**
 * Catalog API keys: encrypt at rest.
 *
 * Adds api_key_enc (libsodium secretbox), key_fingerprint (which key encrypted it)
 * and key_last4 (display), encrypts existing plaintext keys with the catalog credentials key
 * (EDITOR_CATALOG_CREDENTIALS_KEY or userdata/keys/catalog_credentials.key.php, created if
 * missing), then drops the plaintext api_key column. Credentials of deleted users are removed.
 *
 * If the catalog credentials key cannot be created or read, the migration stops before changing any
 * key, so nothing is lost; fix the folder permissions and run it again.
 */
class Migration_Catalog_credentials_encrypted extends MY_Migration {

	const TABLE = 'editor_catalog_credentials';

	public function up()
	{
		if (!$this->db->table_exists(self::TABLE)) {
			throw new Exception('Migration_Catalog_credentials_encrypted: ' . self::TABLE . ' table missing');
		}

		$this->add_columns();
		$this->delete_orphan_credentials();

		if ($this->db->field_exists('api_key', self::TABLE)) {
			$this->encrypt_plaintext_keys();
			$this->db->query('ALTER TABLE `' . self::TABLE . '` DROP COLUMN `api_key`');
		}

		log_message('info', 'Migration_Catalog_credentials_encrypted: completed');
	}

	public function down()
	{
		throw new Exception('Rollback not supported — restore from database backup if needed.');
	}

	private function add_columns()
	{
		$columns = array(
			'api_key_enc' => 'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `api_key_enc` text NULL AFTER `user_id`',
			'key_fingerprint' => 'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `key_fingerprint` varchar(16) NULL AFTER `api_key_enc`',
			'key_last4' => 'ALTER TABLE `' . self::TABLE . '` ADD COLUMN `key_last4` varchar(4) NULL AFTER `key_fingerprint`',
		);
		foreach ($columns as $field => $sql) {
			if (!$this->db->field_exists($field, self::TABLE)) {
				$this->db->query($sql);
			}
		}
	}

	private function delete_orphan_credentials()
	{
		$this->db->query('
			DELETE c FROM `' . self::TABLE . '` c
			LEFT JOIN `users` u ON u.id = c.user_id
			WHERE u.id IS NULL
		');
		$deleted = $this->db->affected_rows();
		if ($deleted > 0) {
			echo "Catalog credentials: removed {$deleted} key(s) of deleted users\n";
		}
	}

	private function encrypt_plaintext_keys()
	{
		$rows = $this->db
			->select('id, api_key')
			->where('api_key_enc IS NULL', null, false)
			->get(self::TABLE)
			->result_array();

		$empty_ids = array();
		$to_encrypt = array();
		foreach ($rows as $row) {
			$key = trim((string) $row['api_key']);
			if ($key === '') {
				$empty_ids[] = (int) $row['id'];
			} else {
				$to_encrypt[(int) $row['id']] = $key;
			}
		}

		if (!empty($empty_ids)) {
			$this->db->where_in('id', $empty_ids)->delete(self::TABLE);
		}

		if (empty($to_encrypt)) {
			return;
		}

		// Get (or create) the catalog credentials key before touching any row
		$this->load->library('Catalog_credentials_key');
		$manager = $this->catalog_credentials_key;
		$manager->get_key(true);
		$fingerprint = $manager->fingerprint();

		foreach ($to_encrypt as $id => $key) {
			$this->db->where('id', $id)->update(self::TABLE, array(
				'api_key_enc' => $manager->encrypt($key),
				'key_fingerprint' => $fingerprint,
				'key_last4' => substr($key, -4),
			));
		}

		echo 'Catalog credentials: encrypted ' . count($to_encrypt) . " key(s)\n";

		if ($manager->key_source() === 'file') {
			$info = $manager->key_file_info();
			echo 'Catalog credentials key: ' . $manager->key_file_path();
			if ($info) {
				echo ' (owner ' . $info['owner'] . ', group ' . $info['group'] . ', mode ' . $info['mode'] . ')';
			}
			echo "\nThe web server user must be able to read this file. Copy it with database backups.\n";
		}
	}
}
