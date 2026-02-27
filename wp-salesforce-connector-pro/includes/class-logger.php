<?php

namespace WPSF;

if (! defined('ABSPATH')) {
    exit;
}

class Logger {
    const TABLE_SUFFIX = 'wpsf_logs';

    public function create_table() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table_name      = $wpdb->prefix . self::TABLE_SUFFIX;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_payload LONGTEXT NOT NULL,
            response_payload LONGTEXT NOT NULL,
            status VARCHAR(50) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql);
    }

    public function log($request_payload, $response_payload, $status) {
        global $wpdb;

        $table_name = $wpdb->prefix . self::TABLE_SUFFIX;

        $wpdb->insert(
            $table_name,
            [
                'request_payload'  => wp_json_encode($request_payload),
                'response_payload' => wp_json_encode($response_payload),
                'status'           => sanitize_text_field($status),
                'created_at'       => current_time('mysql', true),
            ],
            ['%s', '%s', '%s', '%s']
        );
    }

    public function get_logs($limit = 50) {
        global $wpdb;

        $table_name = $wpdb->prefix . self::TABLE_SUFFIX;
        $limit      = absint($limit);
        if ($limit < 1) {
            $limit = 50;
        }

        $query = $wpdb->prepare("SELECT * FROM {$table_name} ORDER BY id DESC LIMIT %d", $limit);

        return $wpdb->get_results($query, ARRAY_A);
    }
}
