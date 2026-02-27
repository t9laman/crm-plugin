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

    public function save_connection(array $data) {
        $data = $this->sanitize_connection_data($data);

        if (! empty($data['access_token'])) {
            $data['access_token'] = $this->encrypt($data['access_token']);
        }

        if (! empty($data['refresh_token'])) {
            $data['refresh_token'] = $this->encrypt($data['refresh_token']);
        }

        return update_option(self::OPTION_CONNECTION, $data, false);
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

    public function authenticate_password_grant($client_id, $client_secret, $username, $password, $security_token, $is_sandbox = false) {
        $endpoint = $is_sandbox ? 'https://test.salesforce.com/services/oauth2/token' : 'https://login.salesforce.com/services/oauth2/token';

        $response = wp_remote_post(
            $endpoint,
            [
                'timeout' => 30,
                'body'    => [
                    'grant_type'    => 'password',
                    'client_id'     => $client_id,
                    'client_secret' => $client_secret,
                    'username'      => $username,
                    'password'      => $password . $security_token,
                ],
            ]
        );

        return $this->handle_auth_response($response, 'password');
    }

    public function verify_direct_token($access_token, $instance_url) {
        $url      = trailingslashit($instance_url) . 'services/data/' . self::API_VERSION . '/sobjects';
        $response = wp_remote_get(
            $url,
            [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type'  => 'application/json',
                ],
            ]
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code >= 200 && $code < 300) {
            return true;
        }

        return new \WP_Error('wpsf_invalid_token', wp_remote_retrieve_body($response));
    }

    public function refresh_access_token() {
        $connection = $this->get_connection();

        if (empty($connection['refresh_token']) || empty($connection['client_id']) || empty($connection['client_secret'])) {
            return new \WP_Error('wpsf_refresh_unavailable', __('Refresh token data is incomplete.', 'wp-salesforce-connector-pro'));
        }

        $token_url = ! empty($connection['is_sandbox']) ? 'https://test.salesforce.com/services/oauth2/token' : 'https://login.salesforce.com/services/oauth2/token';

        $response = wp_remote_post(
            $token_url,
            [
                'timeout' => 30,
                'body'    => [
                    'grant_type'    => 'refresh_token',
                    'client_id'     => $connection['client_id'],
                    'client_secret' => $connection['client_secret'],
                    'refresh_token' => $connection['refresh_token'],
                ],
            ]
        );

        $result = $this->handle_auth_response($response, 'oauth');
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

    private function handle_auth_response($response, $method) {
        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || empty($body['access_token'])) {
            return new \WP_Error('wpsf_auth_failed', __('Failed to authenticate with Salesforce.', 'wp-salesforce-connector-pro'), $body);
        }

        return [
            'connection_method' => $method,
            'access_token'      => sanitize_text_field($body['access_token']),
            'refresh_token'     => isset($body['refresh_token']) ? sanitize_text_field($body['refresh_token']) : '',
            'instance_url'      => isset($body['instance_url']) ? esc_url_raw($body['instance_url']) : '',
            'issued_at'         => isset($body['issued_at']) ? sanitize_text_field($body['issued_at']) : '',
            'signature'         => isset($body['signature']) ? sanitize_text_field($body['signature']) : '',
        ];
    }

    private function sanitize_connection_data(array $data) {
        $sanitized = [];
        $keys      = [
            'connection_method',
            'client_id',
            'client_secret',
            'username',
            'instance_url',
            'access_token',
            'refresh_token',
            'is_sandbox',
            'issued_at',
            'signature',
        ];

        foreach ($keys as $key) {
            if (! isset($data[$key])) {
                continue;
            }

            if (in_array($key, ['instance_url'], true)) {
                $sanitized[$key] = esc_url_raw($data[$key]);
            } elseif ('is_sandbox' === $key) {
                $sanitized[$key] = ! empty($data[$key]) ? 1 : 0;
            } else {
                $sanitized[$key] = sanitize_text_field($data[$key]);
            }
        }

        return $sanitized;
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
