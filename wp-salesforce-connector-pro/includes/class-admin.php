<?php

namespace WPSF;

if (! defined('ABSPATH')) {
    exit;
}

class Admin {
    /** @var Logger */
    private $logger;

    /** @var Salesforce_API */
    private $api;

    /** @var Mapper */
    private $mapper;

    /** @var OAuth */
    private $oauth;

    public function __construct(Logger $logger, Salesforce_API $api, Mapper $mapper, OAuth $oauth) {
        $this->logger = $logger;
        $this->api    = $api;
        $this->mapper = $mapper;
        $this->oauth  = $oauth;

        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_init', [$this, 'handle_mapping_save']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        add_action('wp_ajax_wpsf_load_objects', [$this, 'ajax_load_objects']);
        add_action('wp_ajax_wpsf_load_fields', [$this, 'ajax_load_fields']);
        add_action('wp_ajax_wpsf_test_connection', [$this, 'ajax_test_connection']);
    }

    public function register_menu() {
        add_menu_page(__('Salesforce Connector', 'wp-salesforce-connector-pro'), __('Salesforce Connector', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-settings', [$this, 'render_settings_page'], 'dashicons-cloud', 56);

        add_submenu_page('wpsf-settings', __('Settings', 'wp-salesforce-connector-pro'), __('Settings', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-settings', [$this, 'render_settings_page']);
        add_submenu_page('wpsf-settings', __('Connections', 'wp-salesforce-connector-pro'), __('Connections', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-connections', [$this, 'render_connections_page']);
        add_submenu_page('wpsf-settings', __('Object Mapping', 'wp-salesforce-connector-pro'), __('Object Mapping', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-mapping', [$this, 'render_mapping_page']);
        add_submenu_page('wpsf-settings', __('Logs', 'wp-salesforce-connector-pro'), __('Logs', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-logs', [$this, 'render_logs_page']);
    }

    public function handle_mapping_save() {
        if (
            ! isset($_POST['wpsf_save_mapping']) ||
            ! current_user_can('manage_options') ||
            ! check_admin_referer('wpsf_save_mapping_nonce', 'wpsf_mapping_nonce')
        ) {
            return;
        }

        $object_name = isset($_POST['wpsf_object_name']) ? sanitize_text_field(wp_unslash($_POST['wpsf_object_name'])) : '';
        $form_keys   = isset($_POST['wpsf_form_keys']) ? (array) wp_unslash($_POST['wpsf_form_keys']) : [];
        $sf_fields   = isset($_POST['wpsf_sf_fields']) ? (array) wp_unslash($_POST['wpsf_sf_fields']) : [];
        $field_map   = [];

        foreach ($form_keys as $index => $form_key) {
            $sf_field = isset($sf_fields[$index]) ? $sf_fields[$index] : '';
            $form_key = sanitize_key((string) $form_key);
            $sf_field = sanitize_text_field((string) $sf_field);

            if ('' !== $form_key && '' !== $sf_field) {
                $field_map[$form_key] = $sf_field;
            }
        }

        if ('' === $object_name || empty($field_map)) {
            add_settings_error('wpsf_notices', 'mapping_invalid', __('Please select object and provide at least one valid mapping row.', 'wp-salesforce-connector-pro'), 'error');
            return;
        }

        $this->mapper->save_mapping($object_name, $field_map);
        add_settings_error('wpsf_notices', 'mapping_saved', __('Mapping saved successfully.', 'wp-salesforce-connector-pro'), 'updated');
    }

    public function enqueue_assets($hook_suffix) {
        if (false === strpos($hook_suffix, 'wpsf')) {
            return;
        }

        wp_enqueue_style('wpsf-admin', plugin_dir_url(dirname(__FILE__)) . 'assets/admin.css', [], '2.0.0');
        wp_enqueue_script('wpsf-admin', plugin_dir_url(dirname(__FILE__)) . 'assets/admin.js', ['jquery'], '2.0.0', true);
        wp_localize_script('wpsf-admin', 'wpsfAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('wpsf_admin_nonce'),
        ]);
    }

    public function render_settings_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $is_connected   = $this->api->is_connected();
        $connect_url    = wp_nonce_url(admin_url('admin-post.php?action=wpsf_oauth_start'), 'wpsf_oauth_start');
        $disconnect_url = wp_nonce_url(admin_url('admin-post.php?action=wpsf_disconnect'), 'wpsf_disconnect');
        $connection     = $this->api->get_connection();

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Salesforce Connector', 'wp-salesforce-connector-pro') . '</h1>';
        settings_errors('wpsf_notices');
        $this->render_status_notice();

        echo '<div class="wpsf-card">';
        echo '<h2>' . esc_html__('One-click Salesforce OAuth Connection', 'wp-salesforce-connector-pro') . '</h2>';
        echo '<p class="wpsf-note">' . esc_html__('If your browser is already logged into Salesforce, clicking Connect will authorize instantly. Otherwise Salesforce will ask you to log in, then return connected status.', 'wp-salesforce-connector-pro') . '</p>';

        if (! $this->api->has_oauth_config()) {
            echo '<div class="notice notice-error"><p>' . esc_html__('OAuth credentials are not configured. Add constants WPSF_SF_CLIENT_ID and WPSF_SF_CLIENT_SECRET in wp-config.php or use filters wpsf_oauth_client_id / wpsf_oauth_client_secret.', 'wp-salesforce-connector-pro') . '</p></div>';
        }

        echo '<p>';
        echo '<a class="button button-primary" href="' . esc_url($connect_url) . '">' . esc_html__('Login & Connect Salesforce', 'wp-salesforce-connector-pro') . '</a> ';
        if ($is_connected) {
            echo '<a class="button" href="' . esc_url($disconnect_url) . '">' . esc_html__('Disconnect', 'wp-salesforce-connector-pro') . '</a>';
        }
        echo '</p>';

        echo '<table class="widefat striped wpsf-status-table"><tbody>';
        echo '<tr><th>' . esc_html__('Connection Status', 'wp-salesforce-connector-pro') . '</th><td>' . ($is_connected ? '<span class="wpsf-status wpsf-status-success">Connected</span>' : '<span class="wpsf-status wpsf-status-error">Disconnected</span>') . '</td></tr>';
        echo '<tr><th>' . esc_html__('Method', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html__('OAuth 2.0', 'wp-salesforce-connector-pro') . '</td></tr>';
        echo '<tr><th>' . esc_html__('Instance URL', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(isset($connection['instance_url']) ? $connection['instance_url'] : '-') . '</td></tr>';
        echo '<tr><th>' . esc_html__('Connected At', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(isset($connection['connected_at']) ? $connection['connected_at'] : '-') . '</td></tr>';
        echo '</tbody></table>';

        echo '</div>';
        echo '</div>';
    }

    public function render_connections_page() {
        $this->render_settings_page();
    }

    public function render_mapping_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $mapping = $this->mapper->get_mapping();

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Object Mapping', 'wp-salesforce-connector-pro') . '</h1>';
        settings_errors('wpsf_notices');
        echo '<p>' . esc_html__('Load Salesforce objects and map WordPress form field keys to Salesforce field API names.', 'wp-salesforce-connector-pro') . '</p>';

        echo '<div class="wpsf-card">';
        echo '<button class="button" id="wpsf-load-objects" type="button">' . esc_html__('Load Salesforce Objects', 'wp-salesforce-connector-pro') . '</button>';
        echo '<select id="wpsf-object-select" class="wpsf-object-select" data-selected="' . esc_attr($mapping['object_name']) . '">';
        echo '<option value="">' . esc_html__('Select object', 'wp-salesforce-connector-pro') . '</option>';
        echo '</select>';
        echo '<button class="button" id="wpsf-load-fields" type="button">' . esc_html__('Load Fields', 'wp-salesforce-connector-pro') . '</button>';
        echo '</div>';

        echo '<form method="post">';
        wp_nonce_field('wpsf_save_mapping_nonce', 'wpsf_mapping_nonce');
        echo '<input type="hidden" name="wpsf_object_name" id="wpsf_object_name" value="' . esc_attr($mapping['object_name']) . '">';

        echo '<table class="widefat striped" id="wpsf-mapping-table">';
        echo '<thead><tr><th>' . esc_html__('WordPress Field Key', 'wp-salesforce-connector-pro') . '</th><th>' . esc_html__('Salesforce Field API Name', 'wp-salesforce-connector-pro') . '</th></tr></thead>';
        echo '<tbody>';
        foreach ($mapping['field_map'] as $form_field => $sf_field) {
            echo '<tr>';
            echo '<td><input type="text" name="wpsf_form_keys[]" value="' . esc_attr($form_field) . '" class="regular-text" pattern="[a-zA-Z0-9_\-]+" required></td>';
            echo '<td><input type="text" name="wpsf_sf_fields[]" value="' . esc_attr($sf_field) . '" class="regular-text" required></td>';
            echo '</tr>';
        }
        echo '</tbody>';
        echo '</table>';

        echo '<p><button type="button" class="button" id="wpsf-add-map-row">' . esc_html__('Add Mapping Row', 'wp-salesforce-connector-pro') . '</button></p>';
        echo '<p><input type="submit" class="button button-primary" name="wpsf_save_mapping" value="' . esc_attr__('Save Mapping', 'wp-salesforce-connector-pro') . '"></p>';
        echo '</form>';
        echo '</div>';
    }

    public function render_logs_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $logs = $this->logger->get_logs(100);

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Salesforce Logs', 'wp-salesforce-connector-pro') . '</h1>';

        echo '<table class="widefat striped">';
        echo '<thead><tr><th>ID</th><th>' . esc_html__('Status', 'wp-salesforce-connector-pro') . '</th><th>' . esc_html__('Request', 'wp-salesforce-connector-pro') . '</th><th>' . esc_html__('Response', 'wp-salesforce-connector-pro') . '</th><th>' . esc_html__('Created', 'wp-salesforce-connector-pro') . '</th></tr></thead>';
        echo '<tbody>';

        if (empty($logs)) {
            echo '<tr><td colspan="5">' . esc_html__('No logs found.', 'wp-salesforce-connector-pro') . '</td></tr>';
        } else {
            foreach ($logs as $log) {
                echo '<tr>';
                echo '<td>' . esc_html($log['id']) . '</td>';
                echo '<td><span class="wpsf-status wpsf-status-' . esc_attr($log['status']) . '">' . esc_html($log['status']) . '</span></td>';
                echo '<td><pre>' . esc_html($log['request_payload']) . '</pre></td>';
                echo '<td><pre>' . esc_html($log['response_payload']) . '</pre></td>';
                echo '<td>' . esc_html($log['created_at']) . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }

    public function ajax_load_objects() {
        $this->validate_ajax_permissions();

        $response = $this->api->fetch_objects();
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()]);
        }

        $objects = isset($response['sobjects']) ? $response['sobjects'] : [];
        wp_send_json_success(['objects' => $objects]);
    }

    public function ajax_load_fields() {
        $this->validate_ajax_permissions();

        $object = isset($_POST['object']) ? sanitize_text_field(wp_unslash($_POST['object'])) : '';
        if ('' === $object) {
            wp_send_json_error(['message' => __('Object name is required.', 'wp-salesforce-connector-pro')]);
        }

        $response = $this->api->fetch_object_fields($object);
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()]);
        }

        $fields = isset($response['fields']) && is_array($response['fields']) ? $response['fields'] : [];
        $fields = array_values(array_filter($fields, function ($field) {
            return ! empty($field['createable']);
        }));

        wp_send_json_success(['fields' => $fields]);
    }

    public function ajax_test_connection() {
        $this->validate_ajax_permissions();

        $response = $this->api->fetch_objects();
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => $response->get_error_message()]);
        }

        wp_send_json_success(['message' => __('Connection successful.', 'wp-salesforce-connector-pro')]);
    }

    private function render_status_notice() {
        if (! isset($_GET['wpsf_notice'])) {
            return;
        }

        $notice = sanitize_text_field(wp_unslash($_GET['wpsf_notice']));
        $map    = [
            'oauth_success'        => ['updated', __('Salesforce connected successfully.', 'wp-salesforce-connector-pro')],
            'oauth_failed'         => ['error', __('Salesforce connection failed.', 'wp-salesforce-connector-pro')],
            'oauth_disconnected'   => ['updated', __('Salesforce disconnected.', 'wp-salesforce-connector-pro')],
            'oauth_config_missing' => ['error', __('OAuth app credentials are missing.', 'wp-salesforce-connector-pro')],
        ];

        if (! isset($map[$notice])) {
            return;
        }

        echo '<div class="notice notice-' . esc_attr($map[$notice][0]) . ' is-dismissible"><p>' . esc_html($map[$notice][1]) . '</p></div>';
    }

    private function validate_ajax_permissions() {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized.', 'wp-salesforce-connector-pro')], 403);
        }

        check_ajax_referer('wpsf_admin_nonce', 'nonce');
    }
}
