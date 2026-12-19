<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * API key generation, hashing and display helpers.
 *
 * Only the SHA-256 hash and the first 12 characters (prefix) of a key are stored.
 * The prefix finds the row, the hash proves the key. Keys are 256-bit random
 * values, so a plain SHA-256 is enough (no slow hash needed).
 */
class Api_key_manager {

	const PREFIX_LENGTH = 12;

	/**
	 * New random key: 32 bytes as 64 hex characters.
	 *
	 * @return array key (full, show once), prefix, hash
	 */
	public function generate_secure_key()
	{
		$key = bin2hex(random_bytes(32));

		return array(
			'key' => $key,
			'prefix' => $this->extract_prefix($key),
			'hash' => $this->hash_key($key),
		);
	}

	public function hash_key($key)
	{
		return hash('sha256', (string) $key);
	}

	public function extract_prefix($key)
	{
		return substr((string) $key, 0, self::PREFIX_LENGTH);
	}

	public function constant_time_compare($hash1, $hash2)
	{
		return is_string($hash1) && is_string($hash2) && hash_equals($hash1, $hash2);
	}

	/**
	 * Prefix followed by "..." for display.
	 */
	public function mask_key($prefix)
	{
		return $this->extract_prefix($prefix) . '...';
	}

	/**
	 * @param int|null $expires_at Unix timestamp, NULL = never expires
	 */
	public function is_key_expired($expires_at)
	{
		if ($expires_at === NULL || $expires_at === '') {
			return FALSE;
		}
		return time() > (int) $expires_at;
	}
}

/* End of file Api_key_manager.php */
/* Location: ./application/libraries/Api_key_manager.php */
