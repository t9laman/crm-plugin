<?php
/**
 * Plugin Name: AI WordPress Assistant
 * Description: A safety-first foundation for AI-assisted WordPress analysis, planning, and future verified remediation.
 * Version: 0.2.0
 * Requires at least: 6.8
 * Requires PHP: 8.1
 * Author: Aman AI
 * Text Domain: ai-wordpress-assistant
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'AIWP_ASSISTANT_VERSION', '0.2.0' );
define( 'AIWP_ASSISTANT_FILE', __FILE__ );
define( 'AIWP_ASSISTANT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIWP_ASSISTANT_URL', plugin_dir_url( __FILE__ ) );

require_once AIWP_ASSISTANT_DIR . 'includes/Core/class-autoloader.php';

AIWP\Core\Autoloader::register();

register_activation_hook( __FILE__, array( AIWP\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( AIWP\Core\Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		AIWP\Core\Plugin::instance()->boot();
	}
);
