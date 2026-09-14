<?php
namespace AIWP\AI;

defined( 'ABSPATH' ) || exit;

final class Unconfigured_Provider implements Provider {
	public function __construct( private readonly string $provider ) {}

	public function analyze( array $request ): \WP_Error {
		return new \WP_Error( 'aiwp_provider_unavailable', __( 'No AI provider is configured. Configure a server-side provider in Settings before asking AI.', 'ai-wordpress-assistant' ), array( 'status' => 503 ) );
	}
}
