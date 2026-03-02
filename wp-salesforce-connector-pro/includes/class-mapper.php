<?php

namespace WPSF;

if (! defined('ABSPATH')) {
    exit;
}

class Mapper {
    const OPTION_MAPPING = 'wpsf_object_mapping';

    /** @var Salesforce_API */
    private $api;

    /** @var Logger */
    private $logger;

    public function __construct(Logger $logger, Salesforce_API $api) {
        $this->logger = $logger;
        $this->api    = $api;

        add_action('wpcf7_mail_sent', [$this, 'handle_cf7_submission']);
        add_action('wpsf_send_data', [$this, 'process_submission'], 10, 1);
    }

    public function save_mapping($object_name, array $mapping) {
        $clean_mapping = [];

        foreach ($mapping as $form_field => $sf_field) {
            $form_field = sanitize_key($form_field);
            $sf_field   = sanitize_text_field($sf_field);
            if ($form_field !== '' && $sf_field !== '') {
                $clean_mapping[$form_field] = $sf_field;
            }
        }

        return update_option(
            self::OPTION_MAPPING,
            [
                'object_name' => sanitize_text_field($object_name),
                'field_map'   => $clean_mapping,
            ],
            false
        );
    }

    public function get_mapping() {
        $mapping = get_option(self::OPTION_MAPPING, ['object_name' => '', 'field_map' => []]);
        if (! is_array($mapping)) {
            $mapping = ['object_name' => '', 'field_map' => []];
        }

        if (empty($mapping['field_map']) || ! is_array($mapping['field_map'])) {
            $mapping['field_map'] = [];
        }

        return $mapping;
    }

    public function handle_cf7_submission($contact_form) {
        if (! class_exists('WPCF7_Submission')) {
            return;
        }

        $submission = \WPCF7_Submission::get_instance();
        if (! $submission) {
            return;
        }

        $posted_data = $submission->get_posted_data();
        if (! is_array($posted_data)) {
            return;
        }

        $this->process_submission($posted_data);
    }

    public function handle_custom_post_submission() {
        $nonce = isset($_POST['wpsf_nonce']) ? sanitize_text_field(wp_unslash($_POST['wpsf_nonce'])) : '';
        if (! wp_verify_nonce($nonce, 'wpsf_custom_submit')) {
            wp_die(esc_html__('Security check failed.', 'wp-salesforce-connector-pro'));
        }

        $data = isset($_POST['wpsf_data']) ? (array) wp_unslash($_POST['wpsf_data']) : [];
        $data = $this->sanitize_data_array($data);

        $result = $this->process_submission($data);

        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg('wpsf_custom_status', 'error', wp_get_referer() ?: home_url('/')));
            exit;
        }

        wp_safe_redirect(add_query_arg('wpsf_custom_status', 'success', wp_get_referer() ?: home_url('/')));
        exit;
    }

    public function process_submission($data) {
        if (! is_array($data)) {
            return new \WP_Error('wpsf_invalid_data', __('Invalid submission data.', 'wp-salesforce-connector-pro'));
        }

        $mapping = $this->get_mapping();
        if (empty($mapping['object_name']) || empty($mapping['field_map'])) {
            return new \WP_Error('wpsf_mapping_missing', __('Salesforce object mapping is not configured.', 'wp-salesforce-connector-pro'));
        }

        $payload = [];

        foreach ($mapping['field_map'] as $form_field => $sf_field) {
            if (isset($data[$form_field]) && '' !== $data[$form_field]) {
                $payload[$sf_field] = is_scalar($data[$form_field]) ? sanitize_text_field((string) $data[$form_field]) : wp_json_encode($data[$form_field]);
            }
        }

        if (empty($payload)) {
            return new \WP_Error('wpsf_empty_payload', __('No mapped fields were found in the submitted data.', 'wp-salesforce-connector-pro'));
        }

        $response = $this->api->create_record($mapping['object_name'], $payload);

        if (is_wp_error($response)) {
            $this->logger->log($payload, $response->get_error_data(), 'error');
            return $response;
        }

        $this->logger->log($payload, $response, 'success');

        return $response;
    }

    private function sanitize_data_array(array $data) {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $clean_key = sanitize_key((string) $key);
            if (is_array($value)) {
                $sanitized[$clean_key] = array_map('sanitize_text_field', $value);
            } else {
                $sanitized[$clean_key] = sanitize_text_field((string) $value);
            }
        }

        return $sanitized;
    }
}
