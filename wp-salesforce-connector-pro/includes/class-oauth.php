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
        add_action('admin_post_wpsf_disconnect', [$this, 'disconnect']);
    }

    public function start() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        check_admin_referer('wpsf_oauth_start');

        if (! $this->api->has_oauth_config()) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_config_missing', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $state = wp_create_nonce('wpsf_oauth_state');

        $url = add_query_arg(
            [
                'response_type' => 'code',
                'client_id'     => $this->api->get_client_id(),
                'redirect_uri'  => $this->api->get_redirect_uri(),
                'state'         => $state,
                'scope'         => 'api refresh_token',
            ],
            $this->api->get_login_base_url() . '/services/oauth2/authorize'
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

        if (! wp_verify_nonce($state, 'wpsf_oauth_state') || '' === $code) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_failed', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $result = $this->api->exchange_code_for_token($code);

        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_failed', admin_url('admin.php?page=wpsf-settings')));
            exit;
        }

        $this->api->save_connection($result);

        wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_success', admin_url('admin.php?page=wpsf-settings')));
        exit;
    }

    public function disconnect() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        check_admin_referer('wpsf_disconnect');

        $this->api->clear_connection();

        wp_safe_redirect(add_query_arg('wpsf_notice', 'oauth_disconnected', admin_url('admin.php?page=wpsf-settings')));
        exit;
    }
}
