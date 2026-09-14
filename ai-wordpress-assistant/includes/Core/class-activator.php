<?php
namespace AIWP\Core;

use AIWP\Logging\Logger;

defined( 'ABSPATH' ) || exit;

final class Activator {
	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) { deactivate_plugins( plugin_basename( AIWP_ASSISTANT_FILE ) ); wp_die( esc_html__( 'AI WordPress Assistant requires PHP 8.1 or newer.', 'ai-wordpress-assistant' ) ); }
		Logger::create_table();
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE {$wpdb->prefix}aiwp_assistant_issues (id bigint unsigned NOT NULL AUTO_INCREMENT, scan_id varchar(36) NOT NULL, issue_key varchar(100) NOT NULL, module varchar(40) NOT NULL, severity varchar(20) NOT NULL, risk_level varchar(20) NOT NULL, data longtext NOT NULL, status varchar(20) NOT NULL DEFAULT 'open', created_at datetime NOT NULL, PRIMARY KEY(id), KEY scan_id(scan_id), KEY status(status), KEY module(module)) {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}aiwp_assistant_sessions (id bigint unsigned NOT NULL AUTO_INCREMENT, session_id varchar(36) NOT NULL, user_id bigint unsigned NOT NULL, mode varchar(20) NOT NULL, status varchar(20) NOT NULL, summary longtext NOT NULL, created_at datetime NOT NULL, completed_at datetime NULL, PRIMARY KEY(id), UNIQUE KEY session_id(session_id), KEY status(status)) {$charset};" );
		dbDelta( "CREATE TABLE {$wpdb->prefix}aiwp_assistant_backups (id bigint unsigned NOT NULL AUTO_INCREMENT, session_id varchar(36) NOT NULL, fix_id varchar(100) NOT NULL, object_type varchar(30) NOT NULL, object_id varchar(191) NOT NULL, before_value longtext NULL, after_value longtext NULL, created_at datetime NOT NULL, restored_at datetime NULL, PRIMARY KEY(id), KEY session_id(session_id), KEY object_lookup(object_type,object_id)) {$charset};" );
		add_option( Settings::OPTION, Settings::defaults(), '', false ); add_option( 'aiwp_assistant_version', AIWP_ASSISTANT_VERSION, '', false );
	}
}
