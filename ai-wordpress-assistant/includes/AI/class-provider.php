<?php
namespace AIWP\AI;

defined( 'ABSPATH' ) || exit;

interface Provider {
	/** @return array|\WP_Error A validated, non-executable structured response. */
	public function analyze( array $request ): array|\WP_Error;
}
