<?php

namespace WPSF;

if (! defined('ABSPATH')) {
    exit;
}

class OAuth {
    /** @var Salesforce_API */
    private $api;

    public function __construct(Salesforce_API $api) {
        $this->api = $api;

        add_action('admin_post_wpsf_oauth_start', [$this, 'start']);
        add_action('admin_post_wpsf_oauth_callback', [$this, 'callback']);
    }

    public function start() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        check_admin_referer('wpsf_oauth_start');

        $connection = $this->api->get_connection();

        if (empty($connection['client_id'])) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'missing_client', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $is_sandbox  = ! empty($connection['is_sandbox']);
        $auth_base   = $is_sandbox ? 'https://test.salesforce.com/services/oauth2/authorize' : 'https://login.salesforce.com/services/oauth2/authorize';
        $redirect_uri = admin_url('admin-post.php?action=wpsf_oauth_callback');
        $state       = wp_create_nonce('wpsf_oauth_state');

        $url = add_query_arg(
            [
                'response_type' => 'code',
                'client_id'     => $connection['client_id'],
                'redirect_uri'  => $redirect_uri,
                'state'         => $state,
                'scope'         => 'api refresh_token',
            ],
            $auth_base
        );

        wp_safe_redirect($url);
        exit;
    }

    public function callback() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $code  = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';

        if (! wp_verify_nonce($state, 'wpsf_oauth_state') || empty($code)) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_failed', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $connection = $this->api->get_connection();
        $token_url  = ! empty($connection['is_sandbox']) ? 'https://test.salesforce.com/services/oauth2/token' : 'https://login.salesforce.com/services/oauth2/token';
        $redirect   = admin_url('admin-post.php?action=wpsf_oauth_callback');

        $response = wp_remote_post(
            $token_url,
            [
                'timeout' => 30,
                'body'    => [
                    'grant_type'    => 'authorization_code',
                    'client_id'     => $connection['client_id'],
                    'client_secret' => $connection['client_secret'],
                    'redirect_uri'  => $redirect,
                    'code'          => $code,
                ],
            ]
        );

        if (is_wp_error($response)) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_failed', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ((int) wp_remote_retrieve_response_code($response) < 200 || (int) wp_remote_retrieve_response_code($response) >= 300 || empty($body['access_token'])) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_failed', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $connection['connection_method'] = 'oauth';
        $connection['access_token']      = sanitize_text_field($body['access_token']);
        $connection['refresh_token']     = isset($body['refresh_token']) ? sanitize_text_field($body['refresh_token']) : '';
        $connection['instance_url']      = isset($body['instance_url']) ? esc_url_raw($body['instance_url']) : '';

        $this->api->save_connection($connection);

        wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_success', admin_url('admin.php?page=wpsf-settings')));
        exit;
    }
}
