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
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        add_action('wp_ajax_wpsf_load_objects', [$this, 'ajax_load_objects']);
        add_action('wp_ajax_wpsf_load_fields', [$this, 'ajax_load_fields']);
        add_action('wp_ajax_wpsf_test_connection', [$this, 'ajax_test_connection']);
    }

    public function register_menu() {
        add_menu_page(
            __('Salesforce Connector', 'wp-salesforce-connector-pro'),
            __('Salesforce Connector', 'wp-salesforce-connector-pro'),
            'manage_options',
            'wpsf-settings',
            [$this, 'render_settings_page'],
            'dashicons-cloud',
            56
        );

        add_submenu_page('wpsf-settings', __('Settings', 'wp-salesforce-connector-pro'), __('Settings', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-settings', [$this, 'render_settings_page']);
        add_submenu_page('wpsf-settings', __('Connections', 'wp-salesforce-connector-pro'), __('Connections', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-connections', [$this, 'render_connections_page']);
        add_submenu_page('wpsf-settings', __('Object Mapping', 'wp-salesforce-connector-pro'), __('Object Mapping', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-mapping', [$this, 'render_mapping_page']);
        add_submenu_page('wpsf-settings', __('Logs', 'wp-salesforce-connector-pro'), __('Logs', 'wp-salesforce-connector-pro'), 'manage_options', 'wpsf-logs', [$this, 'render_logs_page']);
    }

    public function register_settings() {
        register_setting('wpsf_settings_group', Salesforce_API::OPTION_CONNECTION, [$this, 'sanitize_connection_setting']);

        add_settings_section('wpsf_main', __('Connection Configuration', 'wp-salesforce-connector-pro'), function () {
            echo '<p>' . esc_html__('Configure your Salesforce connection and credentials.', 'wp-salesforce-connector-pro') . '</p>';
        }, 'wpsf-settings');

        add_settings_field('connection_method', __('Connection Method', 'wp-salesforce-connector-pro'), [$this, 'render_connection_method_field'], 'wpsf-settings', 'wpsf_main');
        add_settings_field('client_id', __('Client ID', 'wp-salesforce-connector-pro'), [$this, 'render_text_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'client_id', 'class' => 'wpsf-method-oauth wpsf-method-password']);
        add_settings_field('client_secret', __('Client Secret', 'wp-salesforce-connector-pro'), [$this, 'render_text_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'client_secret', 'class' => 'wpsf-method-oauth wpsf-method-password']);
        add_settings_field('username', __('Salesforce Username', 'wp-salesforce-connector-pro'), [$this, 'render_text_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'username', 'class' => 'wpsf-method-password']);
        add_settings_field('password', __('Salesforce Password', 'wp-salesforce-connector-pro'), [$this, 'render_password_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'password', 'class' => 'wpsf-method-password']);
        add_settings_field('security_token', __('Security Token', 'wp-salesforce-connector-pro'), [$this, 'render_password_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'security_token', 'class' => 'wpsf-method-password']);
        add_settings_field('access_token', __('Access Token', 'wp-salesforce-connector-pro'), [$this, 'render_text_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'access_token', 'class' => 'wpsf-method-direct']);
        add_settings_field('instance_url', __('Instance URL', 'wp-salesforce-connector-pro'), [$this, 'render_text_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'instance_url', 'class' => 'wpsf-method-direct']);
        add_settings_field('is_sandbox', __('Use Sandbox', 'wp-salesforce-connector-pro'), [$this, 'render_checkbox_field'], 'wpsf-settings', 'wpsf_main', ['key' => 'is_sandbox', 'class' => 'wpsf-method-oauth wpsf-method-password']);

        if (
            isset($_POST['wpsf_save_mapping']) &&
            check_admin_referer('wpsf_save_mapping_nonce', 'wpsf_mapping_nonce') &&
            current_user_can('manage_options')
        ) {
            $object_name = isset($_POST['wpsf_object_name']) ? sanitize_text_field(wp_unslash($_POST['wpsf_object_name'])) : '';
            $form_keys   = isset($_POST['wpsf_form_keys']) ? (array) wp_unslash($_POST['wpsf_form_keys']) : [];
            $sf_fields   = isset($_POST['wpsf_sf_fields']) ? (array) wp_unslash($_POST['wpsf_sf_fields']) : [];
            $field_map   = [];

            foreach ($form_keys as $index => $form_key) {
                $sf_field = isset($sf_fields[$index]) ? $sf_fields[$index] : '';
                if ('' !== trim((string) $form_key) && '' !== trim((string) $sf_field)) {
                    $field_map[sanitize_key((string) $form_key)] = sanitize_text_field((string) $sf_field);
                }
            }

            $this->mapper->save_mapping($object_name, $field_map);
            add_settings_error('wpsf_notices', 'mapping_saved', __('Mapping saved successfully.', 'wp-salesforce-connector-pro'), 'updated');
        }
    }

    public function sanitize_connection_setting($input) {
        if (! current_user_can('manage_options')) {
            return $this->api->get_connection();
        }

        $input = is_array($input) ? $input : [];

        $method = isset($input['connection_method']) ? sanitize_text_field($input['connection_method']) : 'oauth';

        $data = [
            'connection_method' => $method,
            'client_id'         => isset($input['client_id']) ? sanitize_text_field($input['client_id']) : '',
            'client_secret'     => isset($input['client_secret']) ? sanitize_text_field($input['client_secret']) : '',
            'username'          => isset($input['username']) ? sanitize_text_field($input['username']) : '',
            'access_token'      => isset($input['access_token']) ? sanitize_text_field($input['access_token']) : '',
            'instance_url'      => isset($input['instance_url']) ? esc_url_raw($input['instance_url']) : '',
            'is_sandbox'        => ! empty($input['is_sandbox']) ? 1 : 0,
        ];

        $plain_password       = isset($input['password']) ? sanitize_text_field($input['password']) : '';
        $plain_security_token = isset($input['security_token']) ? sanitize_text_field($input['security_token']) : '';

        $existing = $this->api->get_connection();

        if ('password' === $method) {
            if (empty($data['client_id']) || empty($data['client_secret']) || empty($data['username']) || empty($plain_password)) {
                add_settings_error('wpsf_notices', 'connection_failed', __('Password method requires Client ID, Client Secret, Username, Password, and Security Token.', 'wp-salesforce-connector-pro'), 'error');
            } else {
                $auth = $this->api->authenticate_password_grant($data['client_id'], $data['client_secret'], $data['username'], $plain_password, $plain_security_token, ! empty($data['is_sandbox']));
                if (! is_wp_error($auth)) {
                    $data['access_token']  = $auth['access_token'];
                    $data['refresh_token'] = $auth['refresh_token'];
                    $data['instance_url']  = $auth['instance_url'];
                    add_settings_error('wpsf_notices', 'connection_ok', __('Salesforce authenticated successfully.', 'wp-salesforce-connector-pro'), 'updated');
                } else {
                    add_settings_error('wpsf_notices', 'connection_failed', esc_html($auth->get_error_message()), 'error');
                }
            }
        }

        if ('direct' === $method) {
            if (empty($data['access_token']) || empty($data['instance_url'])) {
                add_settings_error('wpsf_notices', 'connection_failed_direct', __('Direct token method requires Access Token and Instance URL.', 'wp-salesforce-connector-pro'), 'error');
            } else {
                $verified = $this->api->verify_direct_token($data['access_token'], $data['instance_url']);
                if (is_wp_error($verified)) {
                    add_settings_error('wpsf_notices', 'connection_failed_direct', esc_html($verified->get_error_message()), 'error');
                } else {
                    add_settings_error('wpsf_notices', 'connection_ok_direct', __('Direct token connection verified.', 'wp-salesforce-connector-pro'), 'updated');
                }
            }
        }

        if ('oauth' === $method) {
            if (empty($data['client_id']) || empty($data['client_secret'])) {
                add_settings_error('wpsf_notices', 'oauth_missing_values', __('OAuth requires Client ID and Client Secret before clicking Connect via OAuth 2.0.', 'wp-salesforce-connector-pro'), 'error');
            } else {
                add_settings_error('wpsf_notices', 'oauth_ready', __('OAuth app credentials saved. Use the Connections page to authorize.', 'wp-salesforce-connector-pro'), 'updated');
            }

            if (empty($data['access_token']) && ! empty($existing['access_token'])) {
                $data['access_token'] = $existing['access_token'];
            }
            if (empty($data['refresh_token']) && ! empty($existing['refresh_token'])) {
                $data['refresh_token'] = $existing['refresh_token'];
            }
            if (empty($data['instance_url']) && ! empty($existing['instance_url'])) {
                $data['instance_url'] = $existing['instance_url'];
            }
        }

        return $data;
    }

    public function enqueue_assets($hook_suffix) {
        if (false === strpos($hook_suffix, 'wpsf')) {
            return;
        }

        wp_enqueue_style('wpsf-admin', plugin_dir_url(dirname(__FILE__)) . 'assets/admin.css', [], '1.1.0');
        wp_enqueue_script('wpsf-admin', plugin_dir_url(dirname(__FILE__)) . 'assets/admin.js', ['jquery'], '1.1.0', true);
        wp_localize_script('wpsf-admin', 'wpsfAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('wpsf_admin_nonce'),
        ]);
    }

    public function render_settings_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Salesforce Connector Settings', 'wp-salesforce-connector-pro') . '</h1>';
        settings_errors('wpsf_notices');
        $this->render_status_notice();

        echo '<form method="post" action="options.php">';
        settings_fields('wpsf_settings_group');
        do_settings_sections('wpsf-settings');
        submit_button(__('Save Settings', 'wp-salesforce-connector-pro'));
        echo '</form>';
        echo '</div>';
    }

    public function render_connections_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $connection = $this->api->get_connection();
        $auth_url   = wp_nonce_url(admin_url('admin-post.php?action=wpsf_oauth_start'), 'wpsf_oauth_start');

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Salesforce Connections', 'wp-salesforce-connector-pro') . '</h1>';
        echo '<p>' . esc_html__('Use OAuth or saved credentials from Settings.', 'wp-salesforce-connector-pro') . '</p>';

        echo '<a class="button button-primary" href="' . esc_url($auth_url) . '">' . esc_html__('Connect via OAuth 2.0', 'wp-salesforce-connector-pro') . '</a> ';
        echo '<button type="button" class="button" id="wpsf-test-connection">' . esc_html__('Test Connection', 'wp-salesforce-connector-pro') . '</button>';
        echo '<span id="wpsf-test-result" class="wpsf-inline-result"></span>';

        echo '<table class="widefat striped wpsf-status-table"><tbody>';
        echo '<tr><th>' . esc_html__('Method', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(isset($connection['connection_method']) ? $connection['connection_method'] : __('Not set', 'wp-salesforce-connector-pro')) . '</td></tr>';
        echo '<tr><th>' . esc_html__('Instance URL', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(isset($connection['instance_url']) ? $connection['instance_url'] : '-') . '</td></tr>';
        echo '<tr><th>' . esc_html__('Access Token', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(! empty($connection['access_token']) ? __('Stored securely', 'wp-salesforce-connector-pro') : __('Missing', 'wp-salesforce-connector-pro')) . '</td></tr>';
        echo '<tr><th>' . esc_html__('Refresh Token', 'wp-salesforce-connector-pro') . '</th><td>' . esc_html(! empty($connection['refresh_token']) ? __('Stored securely', 'wp-salesforce-connector-pro') : __('Missing', 'wp-salesforce-connector-pro')) . '</td></tr>';
        echo '</tbody></table>';
        echo '</div>';
    }

    public function render_mapping_page() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'wp-salesforce-connector-pro'));
        }

        $mapping = $this->mapper->get_mapping();

        echo '<div class="wrap wpsf-wrap">';
        echo '<h1>' . esc_html__('Object Mapping', 'wp-salesforce-connector-pro') . '</h1>';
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

    public function render_connection_method_field() {
        $connection = $this->api->get_connection();
        $value      = isset($connection['connection_method']) ? $connection['connection_method'] : 'oauth';
        ?>
        <select name="<?php echo esc_attr(Salesforce_API::OPTION_CONNECTION); ?>[connection_method]" id="wpsf-connection-method">
            <option value="oauth" <?php selected($value, 'oauth'); ?>><?php esc_html_e('OAuth 2.0 Login', 'wp-salesforce-connector-pro'); ?></option>
            <option value="password" <?php selected($value, 'password'); ?>><?php esc_html_e('Client ID + Secret + Username + Password + Security Token', 'wp-salesforce-connector-pro'); ?></option>
            <option value="direct" <?php selected($value, 'direct'); ?>><?php esc_html_e('Direct Access Token + Instance URL', 'wp-salesforce-connector-pro'); ?></option>
        </select>
        <?php
    }

    public function render_text_field($args) {
        $connection = $this->api->get_connection();
        $key        = $args['key'];
        $value      = isset($connection[$key]) ? $connection[$key] : '';
        $class      = isset($args['class']) ? $args['class'] : '';

        echo '<input type="text" class="regular-text wpsf-field ' . esc_attr($class) . '" data-method-class="' . esc_attr($class) . '" name="' . esc_attr(Salesforce_API::OPTION_CONNECTION) . '[' . esc_attr($key) . ']" value="' . esc_attr($value) . '">';
    }

    public function render_password_field($args) {
        $key   = $args['key'];
        $class = isset($args['class']) ? $args['class'] : '';

        echo '<input type="password" autocomplete="new-password" class="regular-text wpsf-field ' . esc_attr($class) . '" data-method-class="' . esc_attr($class) . '" name="' . esc_attr(Salesforce_API::OPTION_CONNECTION) . '[' . esc_attr($key) . ']" value="">';
    }

    public function render_checkbox_field($args) {
        $connection = $this->api->get_connection();
        $key        = $args['key'];
        $checked    = ! empty($connection[$key]);
        $class      = isset($args['class']) ? $args['class'] : '';

        echo '<label class="wpsf-field ' . esc_attr($class) . '" data-method-class="' . esc_attr($class) . '"><input type="checkbox" name="' . esc_attr(Salesforce_API::OPTION_CONNECTION) . '[' . esc_attr($key) . ']" value="1" ' . checked($checked, true, false) . '> ' . esc_html__('Enable', 'wp-salesforce-connector-pro') . '</label>';
    }

    private function render_status_notice() {
        if (! isset($_GET['wpsf_notice'])) {
            return;
        }

        $notice = sanitize_text_field(wp_unslash($_GET['wpsf_notice']));
        $map    = [
            'oauth_success'  => ['updated', __('OAuth connection successful.', 'wp-salesforce-connector-pro')],
            'oauth_failed'   => ['error', __('OAuth connection failed.', 'wp-salesforce-connector-pro')],
            'missing_client' => ['error', __('Please save Client ID and Client Secret first.', 'wp-salesforce-connector-pro')],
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
