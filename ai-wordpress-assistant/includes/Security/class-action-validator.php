<?php
namespace AIWP\Security;

defined( 'ABSPATH' ) || exit;

/** Validates AI proposals; it never executes them. */
final class Action_Validator {
	private const ALLOWED_MODULES = array( 'website_health', 'performance', 'seo', 'content', 'forms', 'woocommerce', 'image', 'code' );
	private const RISKS = array( 'safe', 'low', 'medium', 'high' );

	public function validate( array $proposal ): \WP_Error|array {
		$module = sanitize_key( $proposal['module'] ?? '' );
		$action = sanitize_key( $proposal['action'] ?? '' );
		$risk = sanitize_key( $proposal['risk'] ?? '' );
		if ( ! in_array( $module, self::ALLOWED_MODULES, true ) || ! $action || ! in_array( $risk, self::RISKS, true ) ) {
			return new \WP_Error( 'aiwp_invalid_proposal', __( 'The AI proposal does not match the permitted structured-action schema.', 'ai-wordpress-assistant' ) );
		}
		return array( 'module' => $module, 'action' => $action, 'risk' => $risk, 'requires_confirmation' => ! empty( $proposal['requires_confirmation'] ) );
	}
}
