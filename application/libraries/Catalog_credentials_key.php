<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Catalog credentials key: encrypts the API keys users save for catalog connections (NADA).
 *
 * The key is 32 random bytes, read from:
 *   1. the EDITOR_CATALOG_CREDENTIALS_KEY environment variable (base64 or 64 hex characters), or
 *   2. {userdata_path}/keys/catalog_credentials.key.php
 * It is created in (2) on the first save, by the web installer, or from the admin dashboard.
 * It is never stored in the database.
 *
 * An existing key file is never overwritten, even if it cannot be read: data encrypted
 * with it would be lost. Losing the key only means users re-enter their catalog keys.
 *
 * Encryption is libsodium secretbox (XSalsa20-Poly1305): the sodium extension, or the
 * pure-PHP paragonie/sodium_compat fallback when the extension is missing. Ciphertext format:
 *   v1.<base64(nonce . ciphertext)>
 */
class Catalog_credentials_key_exception extends Exception {

	private $reason;

	/**
	 * @param string $message Detailed message (paths, owners): for logs and the command line only
	 * @param string $reason  Short code, see Catalog_credentials_key::public_message()
	 */
	public function __construct($message, $reason = 'unavailable')
	{
		parent::__construct($message);
		$this->reason = $reason;
	}

	public function reason()
	{
		return $this->reason;
	}

	/**
	 * Message without server details, safe to show to administrators in the browser.
	 */
	public function public_message()
	{
		return Catalog_credentials_key::public_message($this->reason);
	}
}

class Catalog_credentials_key {

	const ENV_NAME = 'EDITOR_CATALOG_CREDENTIALS_KEY';
	const KEY_FILE = 'keys/catalog_credentials.key.php';
	const CIPHER_PREFIX = 'v1.';

	const HTACCESS = "# Apache 2.4+\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n\n# Apache 2.2\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\nOptions -Indexes\n";
	const WEB_CONFIG = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!--\n    files here are read only by the application (PHP),\n    never directly by IIS. Rejecting every file extension blocks direct\n    downloads and script execution for anything stored in this folder.\n-->\n<configuration>\n    <system.webServer>\n        <security>\n            <requestFiltering>\n                <fileExtensions allowUnlisted=\"false\" />\n            </requestFiltering>\n        </security>\n        <directoryBrowse enabled=\"false\" />\n    </system.webServer>\n</configuration>\n";
	const INDEX_HTML = "<html>\n<head>\n\t<title>403 Forbidden</title>\n</head>\n<body>\n\n<p>Directory access is forbidden.</p>\n\n</body>\n</html>\n";

	private $ci;
	private $key = null;

	public function __construct()
	{
		$this->ci =& get_instance();
	}

	/**
	 * Message for a reason code, without paths, owners or user names.
	 */
	public static function public_message($reason)
	{
		$messages = array(
			'sodium_missing' => 'Catalog API keys cannot be saved: enable the PHP sodium extension.',
			'not_writable' => 'The catalog credentials key could not be created: the user data folder is not writable by the web server.',
			'unreadable' => 'The catalog credentials key cannot be read. Check its file permissions. Do not delete it: saved catalog API keys depend on it.',
			'invalid' => 'The catalog credentials key is invalid.',
			'missing' => 'The catalog credentials key is missing.',
		);
		return isset($messages[$reason]) ? $messages[$reason] : 'The catalog credentials key is not available.';
	}

	/**
	 * A key is set: in the environment variable, or as a key file (readable or not).
	 */
	public function key_exists()
	{
		return $this->env_value() !== '' || file_exists($this->key_file_path());
	}

	/**
	 * Absolute path of the userdata folder (relative config paths resolve against FCPATH).
	 */
	public function userdata_path()
	{
		$path = (string) $this->ci->config->item('userdata_path');
		if ($path === '') {
			$path = 'userdata';
		}
		if (!$this->is_absolute_path($path)) {
			$path = rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . $path;
		}
		return rtrim($path, '/\\');
	}

	public function key_file_path()
	{
		return $this->userdata_path() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::KEY_FILE);
	}

	/**
	 * 'env' or 'file'.
	 */
	public function key_source()
	{
		return $this->env_value() !== '' ? 'env' : 'file';
	}

	/**
	 * Create userdata/ and userdata/keys/ with their web-access deny files. Safe to repeat.
	 *
	 * @throws Catalog_credentials_key_exception
	 */
	public function ensure_userdata_folder()
	{
		$root = $this->userdata_path();
		foreach (array($root, dirname($this->key_file_path())) as $dir) {
			if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
				throw new Catalog_credentials_key_exception('Cannot create folder ' . $dir . ': ' . $this->not_writable_hint($this->nearest_existing_dir($dir)), 'not_writable');
			}
		}

		$files = array(
			$root . DIRECTORY_SEPARATOR . '.htaccess' => self::HTACCESS,
			$root . DIRECTORY_SEPARATOR . 'web.config' => self::WEB_CONFIG,
			$root . DIRECTORY_SEPARATOR . 'index.html' => self::INDEX_HTML,
			dirname($this->key_file_path()) . DIRECTORY_SEPARATOR . 'index.html' => self::INDEX_HTML,
		);
		foreach ($files as $file => $content) {
			if (!file_exists($file) && @file_put_contents($file, $content) === false) {
				throw new Catalog_credentials_key_exception('Cannot write ' . $file . ': ' . $this->not_writable_hint(dirname($file)), 'not_writable');
			}
		}
	}

	/**
	 * The 32-byte key.
	 *
	 * @param bool $create Create the key file when there is no key yet
	 * @return string|null Raw key, or NULL when there is no key and $create is FALSE
	 * @throws Catalog_credentials_key_exception
	 */
	public function get_key($create = false)
	{
		if ($this->key !== null) {
			return $this->key;
		}

		$env = $this->env_value();
		if ($env !== '') {
			$this->key = $this->decode_key($env, self::ENV_NAME);
			return $this->key;
		}

		$file = $this->key_file_path();
		if (file_exists($file)) {
			$this->key = $this->read_key_file($file);
			return $this->key;
		}

		if (!$create) {
			return null;
		}

		$this->key = $this->create_key_file($file);
		return $this->key;
	}

	/**
	 * Short identifier of the current key, stored with each ciphertext so rows encrypted
	 * with a lost key can be told apart. Not secret, and reveals nothing about the key.
	 *
	 * @return string|null
	 */
	public function fingerprint($create = false)
	{
		$key = $this->get_key($create);
		return $key === null ? null : substr(hash_hmac('sha256', 'fingerprint', $key), 0, 16);
	}

	/**
	 * @return string v1.<base64>
	 * @throws Catalog_credentials_key_exception
	 */
	public function encrypt($plaintext)
	{
		$key = $this->get_key(true);
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		return self::CIPHER_PREFIX . base64_encode($nonce . sodium_crypto_secretbox((string) $plaintext, $nonce, $key));
	}

	/**
	 * @throws Catalog_credentials_key_exception when there is no key or the ciphertext does not match it
	 */
	public function decrypt($ciphertext)
	{
		$key = $this->get_key(false);
		if ($key === null) {
			throw new Catalog_credentials_key_exception('The catalog credentials key is missing (' . $this->key_file_path() . ').', 'missing');
		}

		$ciphertext = (string) $ciphertext;
		if (strpos($ciphertext, self::CIPHER_PREFIX) !== 0) {
			throw new Catalog_credentials_key_exception('Unknown ciphertext format.', 'ciphertext');
		}
		$raw = base64_decode(substr($ciphertext, strlen(self::CIPHER_PREFIX)), true);
		if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
			throw new Catalog_credentials_key_exception('Invalid ciphertext.', 'ciphertext');
		}

		try {
			$plain = sodium_crypto_secretbox_open(
				substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
				substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
				$key
			);
		} catch (Throwable $e) {
			// The pure-PHP fallback (paragonie/sodium_compat) may throw instead of returning false
			$plain = false;
		}
		if ($plain === false) {
			throw new Catalog_credentials_key_exception('The value was encrypted with a different key.', 'ciphertext');
		}
		return $plain;
	}

	/**
	 * Whether keys can be saved and read, without creating anything.
	 *
	 * @return array available (bool), reason (string|null), message (string|null, without
	 *               server details), detail (string|null, with paths: for logs only)
	 */
	public function storage_status()
	{
		if (!function_exists('sodium_crypto_secretbox')) {
			return $this->unavailable('sodium_missing', 'Encryption functions are not available: enable the PHP sodium extension.');
		}

		try {
			if ($this->key_exists()) {
				$this->get_key(false);
				return array('available' => true, 'reason' => null, 'message' => null, 'detail' => null);
			}

			// No key yet: it is created on first save, so the folder must be writable
			$existing = $this->nearest_existing_dir(dirname($this->key_file_path()));
			if (!is_writable($existing)) {
				return $this->unavailable('not_writable', 'The catalog credentials key cannot be created: ' . $this->not_writable_hint($existing));
			}
		} catch (Catalog_credentials_key_exception $e) {
			return $this->unavailable($e->reason(), $e->getMessage());
		}

		return array('available' => true, 'reason' => null, 'message' => null, 'detail' => null);
	}

	private function unavailable($reason, $detail)
	{
		return array('available' => false, 'reason' => $reason, 'message' => self::public_message($reason), 'detail' => $detail);
	}

	/**
	 * Owner, group and mode of the key file, for messages (e.g. after a CLI run).
	 */
	public function key_file_info()
	{
		$file = $this->key_file_path();
		if (!file_exists($file)) {
			return null;
		}
		return array(
			'owner' => $this->user_name(@fileowner($file)),
			'group' => $this->group_name(@filegroup($file)),
			'mode' => substr(sprintf('%o', @fileperms($file)), -4),
		);
	}

	/**
	 * Name of the user PHP runs as (the web server user for web requests).
	 */
	public function process_user()
	{
		if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
			$info = posix_getpwuid(posix_geteuid());
			if (!empty($info['name'])) {
				return $info['name'];
			}
		}
		return get_current_user();
	}

	private function env_value()
	{
		$value = getenv(self::ENV_NAME);
		if (($value === false || $value === '') && isset($_SERVER[self::ENV_NAME])) {
			$value = $_SERVER[self::ENV_NAME];
		}
		return $value === false ? '' : trim((string) $value);
	}

	private function read_key_file($file)
	{
		if (!is_readable($file)) {
			$info = $this->key_file_info();
			throw new Catalog_credentials_key_exception(
				'Cannot read the catalog credentials key ' . $file
				. ($info ? ' (owner ' . $info['owner'] . ', mode ' . $info['mode'] . ')' : '')
				. '. Make it readable by ' . $this->process_user() . '. Do not delete it: saved catalog keys depend on it.',
				'unreadable'
			);
		}

		$value = include $file;
		return $this->decode_key(is_string($value) ? $value : '', $file);
	}

	private function create_key_file($file)
	{
		$this->ensure_userdata_folder();

		$key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
		$content = "<?php\ndefined('BASEPATH') OR exit('No direct script access allowed');\n\n"
			. "// Catalog credentials key: encrypts the API keys saved for catalog connections. Keep it with backups of the database;\n"
			. "// without it users must re-enter their catalog keys. Never commit or share it.\n"
			. "return '" . base64_encode($key) . "';\n";

		// 'x' fails if the file appeared in the meantime: never overwrite a key
		$fh = @fopen($file, 'x');
		if ($fh === false) {
			if (file_exists($file)) {
				return $this->read_key_file($file);
			}
			throw new Catalog_credentials_key_exception('Cannot create the catalog credentials key ' . $file . ': ' . $this->not_writable_hint(dirname($file)), 'not_writable');
		}
		$written = fwrite($fh, $content);
		fclose($fh);
		if ($written !== strlen($content)) {
			@unlink($file);
			throw new Catalog_credentials_key_exception('Cannot write the catalog credentials key ' . $file . '.', 'not_writable');
		}
		@chmod($file, 0640);

		log_message('info', 'Catalog_credentials_key: created catalog credentials key ' . $file);
		return $key;
	}

	private function decode_key($value, $source)
	{
		$value = trim((string) $value);
		if (preg_match('/^[0-9a-f]{64}$/i', $value)) {
			$key = hex2bin($value);
		} else {
			$key = base64_decode($value, true);
		}
		if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
			throw new Catalog_credentials_key_exception('Invalid catalog credentials key in ' . $source . ': expected 32 bytes as base64 or 64 hex characters.', 'invalid');
		}
		return $key;
	}

	private function not_writable_hint($dir)
	{
		return 'make ' . $dir . ' writable by ' . $this->process_user() . ', or set ' . self::ENV_NAME . '.';
	}

	private function nearest_existing_dir($dir)
	{
		while ($dir !== '' && !is_dir($dir) && dirname($dir) !== $dir) {
			$dir = dirname($dir);
		}
		return $dir;
	}

	private function is_absolute_path($path)
	{
		return $path[0] === '/' || $path[0] === '\\' || preg_match('/^[A-Za-z]:[\\\\\/]/', $path);
	}

	private function user_name($uid)
	{
		if ($uid !== false && function_exists('posix_getpwuid')) {
			$info = posix_getpwuid($uid);
			if (!empty($info['name'])) {
				return $info['name'];
			}
		}
		return (string) $uid;
	}

	private function group_name($gid)
	{
		if ($gid !== false && function_exists('posix_getgrgid')) {
			$info = posix_getgrgid($gid);
			if (!empty($info['name'])) {
				return $info['name'];
			}
		}
		return (string) $gid;
	}
}
