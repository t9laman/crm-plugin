<?php
namespace AIWP\Logging;

defined( 'ABSPATH' ) || exit;

final class Logger {
	private const TABLE_SUFFIX = 'aiwp_assistant_audit_log';

	public static function create_table(): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE {$table} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, created_at datetime NOT NULL, user_id bigint(20) unsigned NOT NULL DEFAULT 0, event varchar(100) NOT NULL, status varchar(20) NOT NULL, context longtext NULL, PRIMARY KEY  (id), KEY event (event), KEY created_at (created_at)) {$charset_collate};" );
	}

	public function log( string $event, string $status, array $context = array() ): void {
		global $wpdb;
		$context = $this->redact( $context );
		$wpdb->insert(
			$wpdb->prefix . self::TABLE_SUFFIX,
			array( 'created_at' => current_time( 'mysql', true ), 'user_id' => get_current_user_id(), 'event' => sanitize_key( $event ), 'status' => sanitize_key( $status ), 'context' => wp_json_encode( $context ) ),
			array( '%s', '%d', '%s', '%s', '%s' )
		);
	}

	public function recent( int $limit = 20 ): array { global $wpdb; return $wpdb->get_results( $wpdb->prepare( "SELECT created_at,user_id,event,status,context FROM {$wpdb->prefix}aiwp_assistant_audit_log ORDER BY id DESC LIMIT %d", min( 100, max( 1, $limit ) ) ), ARRAY_A ); }

	private function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( preg_match( '/(api[_-]?key|password|token|secret|authorization)/i', (string) $key ) ) {
				$context[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = $this->redact( $value );
			}
		}
		return $context;
	}
}
