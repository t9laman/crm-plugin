<?php
/**
 * Plugin Name: WP Salesforce Connector Pro
 * Description: Connect WordPress forms and submissions to Salesforce objects with OAuth, username-password auth, or direct access token.
 * Version: 1.1.0
 * Author: WP Salesforce Connector
 * Text Domain: wp-salesforce-connector-pro
 */

if (! defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-logger.php';
require_once __DIR__ . '/includes/class-salesforce-api.php';
require_once __DIR__ . '/includes/class-oauth.php';
require_once __DIR__ . '/includes/class-mapper.php';
require_once __DIR__ . '/includes/class-admin.php';

use WPSF\Admin;
use WPSF\Logger;
use WPSF\Mapper;
use WPSF\OAuth;
use WPSF\Salesforce_API;

final class WP_Salesforce_Connector_Pro {
    const VERSION = '1.1.0';

    /** @var WP_Salesforce_Connector_Pro|null */
    private static $instance = null;

    /** @var Logger */
    private $logger;

    /** @var Salesforce_API */
    private $api;

    /** @var Mapper */
    private $mapper;

    /** @var OAuth */
    private $oauth;

    /** @var Admin */
    private $admin;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {
        $this->logger = new Logger();
        $this->api    = new Salesforce_API($this->logger);
        $this->mapper = new Mapper($this->logger, $this->api);
        $this->oauth  = new OAuth($this->api);
        $this->admin  = new Admin($this->logger, $this->api, $this->mapper, $this->oauth);

        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('init', [$this, 'register_custom_submission_hooks']);
    }

    public function load_textdomain() {
        load_plugin_textdomain('wp-salesforce-connector-pro', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    public function register_custom_submission_hooks() {
        add_action('admin_post_wpsf_custom_submit', [$this->mapper, 'handle_custom_post_submission']);
        add_action('admin_post_nopriv_wpsf_custom_submit', [$this->mapper, 'handle_custom_post_submission']);
    }

    public static function activate() {
        $logger = new Logger();
        $logger->create_table();
    }

    public static function deactivate() {
        // Reserved for future teardown actions while preserving user data.
    }
}

register_activation_hook(__FILE__, ['WP_Salesforce_Connector_Pro', 'activate']);
register_deactivation_hook(__FILE__, ['WP_Salesforce_Connector_Pro', 'deactivate']);

WP_Salesforce_Connector_Pro::instance();
