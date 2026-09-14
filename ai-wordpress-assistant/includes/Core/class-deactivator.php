<?php
namespace AIWP\Core;

defined( 'ABSPATH' ) || exit;

final class Deactivator {
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'aiwp_assistant_background_task' );
	}
}
