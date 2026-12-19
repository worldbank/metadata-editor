<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Profile page API key actions shared by the auth drivers.
 *
 * Generate and delete are POST-only with a CSRF token. The new key is shown once
 * (via flashdata) and only its prefix is listed afterwards.
 *
 * The using class must provide $this->ci and _is_logged_in().
 */
trait Api_key_profile_actions
{
	function generate_api_key()
	{
		$this->_is_logged_in();
		$this->_require_post_with_csrf();

		$user_id = (int) $this->ci->session->userdata('user_id');
		$max = Ion_auth_model::MAX_API_KEYS_PER_USER;

		if ($this->ci->ion_auth->count_active_api_keys($user_id) >= $max) {
			$this->ci->session->set_flashdata('api_key_error', sprintf(t('api_key_limit_reached'), $max));
			redirect('auth/profile', 'refresh');
		}

		$name = trim((string) $this->ci->input->post('name', true));
		$name = $name !== '' ? mb_substr(strip_tags($name), 0, 100) : null;

		$result = $this->ci->ion_auth->set_api_key($user_id, $name);

		if ($result && isset($result['key'])) {
			$this->ci->session->set_flashdata('new_api_key', $result['key']);
		}

		redirect('auth/profile', 'refresh');
	}

	function delete_api_key()
	{
		$this->_is_logged_in();
		$this->_require_post_with_csrf();

		$key_id = (int) $this->ci->input->post('key_id');
		if ($key_id > 0) {
			$this->ci->ion_auth->delete_api_key((int) $this->ci->session->userdata('user_id'), $key_id);
		}

		redirect('auth/profile', 'refresh');
	}

	/**
	 * View data for the API keys section of the profile page.
	 *
	 * @return array
	 */
	protected function api_key_profile_data()
	{
		$user_id = (int) $this->ci->session->userdata('user_id');
		$this->ci->load->library('Nada_csrf');

		return array(
			'api_keys' => $this->ci->ion_auth->get_api_keys($user_id),
			'api_key_limit' => Ion_auth_model::MAX_API_KEYS_PER_USER,
			'api_key_can_generate' => $this->ci->ion_auth->count_active_api_keys($user_id) < Ion_auth_model::MAX_API_KEYS_PER_USER,
			'api_key_csrf' => $this->ci->nada_csrf->generate_token(),
			'new_api_key' => $this->ci->session->flashdata('new_api_key'),
			'api_key_error' => $this->ci->session->flashdata('api_key_error'),
		);
	}

	private function _require_post_with_csrf()
	{
		if (strtoupper((string) $this->ci->input->server('REQUEST_METHOD')) !== 'POST') {
			show_error('The action you have requested is not allowed.', 405);
		}

		// Nada_csrf learns the posted field names from generate_token()
		$this->ci->load->library('Nada_csrf');
		$this->ci->nada_csrf->generate_token();
		if (!$this->ci->nada_csrf->validate_token()) {
			show_error('The action you have requested is not allowed.', 403);
		}
	}
}
