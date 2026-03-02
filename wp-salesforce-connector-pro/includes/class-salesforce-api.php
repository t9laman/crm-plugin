<?php

namespace WPSF;

if (! defined('ABSPATH')) {
    exit;
}

class Salesforce_API {
    const OPTION_CONNECTION = 'wpsf_connection';
    const OPTION_OBJECTS    = 'wpsf_objects_metadata';
    const API_VERSION       = 'v58.0';

    /** @var Logger */
    private $logger;

    public function __construct(Logger $logger) {
        $this->logger = $logger;
    }

    public function get_client_id() {
        return (string) apply_filters('wpsf_oauth_client_id', defined('WPSF_SF_CLIENT_ID') ? WPSF_SF_CLIENT_ID : '');
    }

    public function get_client_secret() {
        return (string) apply_filters('wpsf_oauth_client_secret', defined('WPSF_SF_CLIENT_SECRET') ? WPSF_SF_CLIENT_SECRET : '');
    }

    public function get_login_base_url() {
        $default = defined('WPSF_SF_SANDBOX') && WPSF_SF_SANDBOX ? 'https://test.salesforce.com' : 'https://login.salesforce.com';
        $base    = (string) apply_filters('wpsf_oauth_login_base_url', $default);

        return untrailingslashit(esc_url_raw($base));
    }

    public function get_redirect_uri() {
        return admin_url('admin-post.php?action=wpsf_oauth_callback');
    }

    public function has_oauth_config() {
        return '' !== $this->get_client_id() && '' !== $this->get_client_secret();
    }

    public function save_connection(array $data) {
        $sanitized = [
            'connection_method' => 'oauth',
            'instance_url'      => isset($data['instance_url']) ? esc_url_raw($data['instance_url']) : '',
            'issued_at'         => isset($data['issued_at']) ? sanitize_text_field($data['issued_at']) : '',
            'signature'         => isset($data['signature']) ? sanitize_text_field($data['signature']) : '',
            'connected_at'      => current_time('mysql', true),
            'status'            => 'connected',
        ];

        if (! empty($data['access_token'])) {
            $sanitized['access_token'] = $this->encrypt(sanitize_text_field($data['access_token']));
        }

        if (! empty($data['refresh_token'])) {
            $sanitized['refresh_token'] = $this->encrypt(sanitize_text_field($data['refresh_token']));
        }

        return update_option(self::OPTION_CONNECTION, $sanitized, false);
    }

    public function clear_connection() {
        return delete_option(self::OPTION_CONNECTION);
    }

    public function get_connection() {
        $data = get_option(self::OPTION_CONNECTION, []);
        if (! is_array($data)) {
            return [];
        }

        if (! empty($data['access_token'])) {
            $data['access_token'] = $this->decrypt($data['access_token']);
        }

        if (! empty($data['refresh_token'])) {
            $data['refresh_token'] = $this->decrypt($data['refresh_token']);
        }

        return $data;
    }

    public function is_connected() {
        $connection = $this->get_connection();

        return ! empty($connection['access_token']) && ! empty($connection['instance_url']);
    }

    public function exchange_code_for_token($code) {
        $response = wp_remote_post(
            $this->get_login_base_url() . '/services/oauth2/token',
            [
                'timeout' => 30,
                'body'    => [
                    'grant_type'    => 'authorization_code',
                    'client_id'     => $this->get_client_id(),
                    'client_secret' => $this->get_client_secret(),
                    'redirect_uri'  => $this->get_redirect_uri(),
                    'code'          => sanitize_text_field($code),
                ],
            ]
        );

        return $this->handle_auth_response($response);
    }

    public function refresh_access_token() {
        $connection = $this->get_connection();

        if (empty($connection['refresh_token']) || ! $this->has_oauth_config()) {
            return new \WP_Error('wpsf_refresh_unavailable', __('Refresh token or OAuth app credentials are missing.', 'wp-salesforce-connector-pro'));
        }

        $response = wp_remote_post(
            $this->get_login_base_url() . '/services/oauth2/token',
            [
                'timeout' => 30,
                'body'    => [
                    'grant_type'    => 'refresh_token',
                    'client_id'     => $this->get_client_id(),
                    'client_secret' => $this->get_client_secret(),
                    'refresh_token' => $connection['refresh_token'],
                ],
            ]
        );

        $result = $this->handle_auth_response($response, true);
        if (is_wp_error($result)) {
            return $result;
        }

        $connection['access_token'] = $result['access_token'];
        if (! empty($result['instance_url'])) {
            $connection['instance_url'] = $result['instance_url'];
        }

        if (! empty($result['refresh_token'])) {
            $connection['refresh_token'] = $result['refresh_token'];
        }

        $this->save_connection($connection);

        return $connection;
    }

    public function request($method, $path, $body = []) {
        $connection = $this->get_connection();

        if (empty($connection['access_token']) || empty($connection['instance_url'])) {
            return new \WP_Error('wpsf_no_connection', __('Salesforce is not connected.', 'wp-salesforce-connector-pro'));
        }

        $url = trailingslashit($connection['instance_url']) . ltrim($path, '/');

        $args = [
            'timeout' => 30,
            'method'  => strtoupper($method),
            'headers' => [
                'Authorization' => 'Bearer ' . $connection['access_token'],
                'Content-Type'  => 'application/json',
            ],
        ];

        if (! empty($body)) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (401 === $code) {
            $refresh = $this->refresh_access_token();
            if (! is_wp_error($refresh)) {
                return $this->request($method, $path, $body);
            }
        }

        if ($code < 200 || $code >= 300) {
            return new \WP_Error('wpsf_api_error', __('Salesforce API request failed.', 'wp-salesforce-connector-pro'), [
                'code' => $code,
                'body' => $data,
            ]);
        }

        return $data;
    }

    public function fetch_objects() {
        $response = $this->request('GET', '/services/data/' . self::API_VERSION . '/sobjects');

        if (! is_wp_error($response)) {
            update_option(self::OPTION_OBJECTS, $response, false);
        }

        return $response;
    }

    public function fetch_object_fields($object_name) {
        $object_name = sanitize_text_field($object_name);

        return $this->request('GET', '/services/data/' . self::API_VERSION . '/sobjects/' . rawurlencode($object_name) . '/describe');
    }

    public function create_record($object_name, array $payload) {
        $path = '/services/data/' . self::API_VERSION . '/sobjects/' . rawurlencode(sanitize_text_field($object_name)) . '/';

        return $this->request('POST', $path, $payload);
    }

    private function handle_auth_response($response, $allow_missing_refresh_token = false) {
        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || empty($body['access_token'])) {
            return new \WP_Error('wpsf_auth_failed', __('Failed to authenticate with Salesforce.', 'wp-salesforce-connector-pro'), $body);
        }

        if (! $allow_missing_refresh_token && empty($body['refresh_token'])) {
            return new \WP_Error('wpsf_auth_failed', __('Refresh token was not returned. Ensure Connected App has refresh token scope.', 'wp-salesforce-connector-pro'));
        }

        return [
            'connection_method' => 'oauth',
            'access_token'      => sanitize_text_field($body['access_token']),
            'refresh_token'     => isset($body['refresh_token']) ? sanitize_text_field($body['refresh_token']) : '',
            'instance_url'      => isset($body['instance_url']) ? esc_url_raw($body['instance_url']) : '',
            'issued_at'         => isset($body['issued_at']) ? sanitize_text_field($body['issued_at']) : '',
            'signature'         => isset($body['signature']) ? sanitize_text_field($body['signature']) : '',
        ];
    }

    private function encrypt($plain_text) {
        if (empty($plain_text)) {
            return '';
        }

        $key    = hash('sha256', wp_salt('auth'));
        $iv     = substr(hash('sha256', wp_salt('secure_auth')), 0, 16);
        $cipher = openssl_encrypt($plain_text, 'AES-256-CBC', $key, 0, $iv);

        return base64_encode($cipher ?: '');
    }

    private function decrypt($encrypted_text) {
        if (empty($encrypted_text)) {
            return '';
        }

        $decoded = base64_decode($encrypted_text, true);
        if (false === $decoded) {
            return '';
        }

        $key = hash('sha256', wp_salt('auth'));
        $iv  = substr(hash('sha256', wp_salt('secure_auth')), 0, 16);

        $plain = openssl_decrypt($decoded, 'AES-256-CBC', $key, 0, $iv);

        return $plain ?: '';
    }
}
