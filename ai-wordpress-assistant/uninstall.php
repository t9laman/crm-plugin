<?php
/** Data is retained unless the owner deliberately opts into removal. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
if ( ! defined( 'AIWP_ASSISTANT_REMOVE_DATA' ) || true !== AIWP_ASSISTANT_REMOVE_DATA ) { return; }
global $wpdb;
foreach ( array( 'aiwp_assistant_audit_log', 'aiwp_assistant_issues', 'aiwp_assistant_sessions', 'aiwp_assistant_backups' ) as $table ) { $wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$table}`" ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
delete_option( 'aiwp_assistant_settings' ); delete_option( 'aiwp_assistant_version' ); delete_option( 'aiwp_assistant_last_scan' ); delete_option( 'aiwp_assistant_ai_usage' );
