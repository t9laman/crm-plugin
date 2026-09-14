<?php
namespace AIWP\Admin;

use AIWP\Core\Settings;
use AIWP\Logging\Logger;

defined( 'ABSPATH' ) || exit;

final class Admin {
	private const CAPABILITY = 'manage_options';
	private const SLUG = 'aiwp-assistant';

	public function __construct( private readonly Logger $logger ) {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_aiwp_assistant_foundation_check', array( $this, 'foundation_check' ) );
	}

	public function register_menu(): void {
		add_menu_page( __( 'AI WordPress Assistant', 'ai-wordpress-assistant' ), __( 'AI Assistant', 'ai-wordpress-assistant' ), self::CAPABILITY, self::SLUG, array( $this, 'render_dashboard' ), 'dashicons-superhero-alt', 58 );
		$pages=array( self::SLUG=>'Dashboard','aiwp-command'=>'AI Command Center','aiwp-content'=>'Content AI','aiwp-seo'=>'SEO AI','aiwp-website'=>'Website AI','aiwp-forms'=>'Form AI','aiwp-image'=>'Image AI','aiwp-code'=>'Code Assistant','aiwp-health'=>'Website Health','aiwp-performance'=>'Performance','aiwp-security'=>'Security','aiwp-fixes'=>'AI Fixes','aiwp-activity'=>'Activity Log','aiwp-assistant-settings'=>'Settings' );
		if ( class_exists( 'WooCommerce' ) ) { $pages['aiwp-woocommerce']='WooCommerce AI'; }
		foreach($pages as $slug=>$title){if($slug!==self::SLUG)add_submenu_page(self::SLUG,__( $title,'ai-wordpress-assistant'),__( $title,'ai-wordpress-assistant'),self::CAPABILITY,$slug,$slug==='aiwp-assistant-settings'?array($this,'render_settings'):array($this,'render_module'));}
	}

	public function render_module(): void { $this->require_capability(); $title=get_admin_page_title(); echo '<div class="wrap aiwp-wrap"><h1>'.esc_html($title).'</h1><div class="aiwp-card"><p>'.esc_html__('This module is available through the Scan, Fix Plan, and Command Center workflow. It never performs changes directly from this page.','ai-wordpress-assistant').'</p></div></div>'; }

	public function register_settings(): void {
		register_setting( 'aiwp_assistant_settings', Settings::OPTION, array( 'sanitize_callback' => array( Settings::class, 'sanitize' ) ) );
		add_settings_section( 'aiwp_general', __( 'AI provider, privacy, and automation settings', 'ai-wordpress-assistant' ), static function (): void { echo '<p>' . esc_html__( 'Configure server-side AI access and safety controls. API keys are never displayed after saving.', 'ai-wordpress-assistant' ) . '</p>'; }, 'aiwp-assistant-settings' );
		add_settings_field( 'provider', __( 'AI provider', 'ai-wordpress-assistant' ), array( $this, 'provider_field' ), 'aiwp-assistant-settings', 'aiwp_general' );
		add_settings_field( 'api_key', __( 'API key', 'ai-wordpress-assistant' ), array( $this, 'api_key_field' ), 'aiwp-assistant-settings', 'aiwp_general' );
		add_settings_field( 'api_endpoint', __( 'OpenAI-compatible chat endpoint', 'ai-wordpress-assistant' ), array( $this, 'endpoint_field' ), 'aiwp-assistant-settings', 'aiwp_general' );
		add_settings_field( 'auto_medium', __( 'Automatically apply medium-risk fixes', 'ai-wordpress-assistant' ), array( $this, 'medium_risk_field' ), 'aiwp-assistant-settings', 'aiwp_general' );
		add_settings_field( 'retain_logs_days', __( 'Audit-log retention (days)', 'ai-wordpress-assistant' ), array( $this, 'log_retention_field' ), 'aiwp-assistant-settings', 'aiwp_general' );
	}

	public function enqueue_assets( string $hook ): void {
		if ( ! str_contains( $hook, 'aiwp-assistant' ) ) { return; }
		wp_enqueue_style( 'aiwp-assistant-admin', AIWP_ASSISTANT_URL . 'assets/admin.css', array(), AIWP_ASSISTANT_VERSION );
		wp_enqueue_script( 'aiwp-assistant-admin', AIWP_ASSISTANT_URL . 'assets/admin.js', array(), AIWP_ASSISTANT_VERSION, true );
		wp_add_inline_script( 'aiwp-assistant-admin', 'window.aiwpAssistant=' . wp_json_encode( array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'aiwp_assistant_admin' ), 'restUrl' => esc_url_raw( rest_url( 'aiwp-assistant/v1' ) ), 'restNonce' => wp_create_nonce( 'wp_rest' ), 'checking' => __( 'Checking foundation…', 'ai-wordpress-assistant' ), 'failed' => __( 'Unable to complete the foundation check.', 'ai-wordpress-assistant' ) ) ) . ';', 'before' );
	}

	public function render_dashboard(): void {
		$this->require_capability();
		?>
		<div class="wrap aiwp-wrap"><h1><?php esc_html_e( 'AI WordPress Assistant', 'ai-wordpress-assistant' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Safety-first scanning, planning, verified fixes, and restore points.', 'ai-wordpress-assistant' ); ?></p>
		<div class="aiwp-notice"><strong><?php esc_html_e( 'Safe automation is protected.', 'ai-wordpress-assistant' ); ?></strong> <?php esc_html_e( 'Every allowed change receives a restore record and post-change health verification.', 'ai-wordpress-assistant' ); ?></div>
		<div class="aiwp-grid">
		<section class="aiwp-card"><h2><?php esc_html_e( 'Website Health', 'ai-wordpress-assistant' ); ?></h2><p class="aiwp-score">— <span>/ 100</span></p><p><?php esc_html_e( 'Run a scan to calculate health and issue counts.', 'ai-wordpress-assistant' ); ?></p></section>
		<section class="aiwp-card"><h2><?php esc_html_e( 'Issues', 'ai-wordpress-assistant' ); ?></h2><ul><li><?php esc_html_e( 'Critical: not scanned', 'ai-wordpress-assistant' ); ?></li><li><?php esc_html_e( 'Warnings: not scanned', 'ai-wordpress-assistant' ); ?></li><li><?php esc_html_e( 'Improvements: not scanned', 'ai-wordpress-assistant' ); ?></li></ul></section>
		</div>
		<section class="aiwp-card"><h2><?php esc_html_e( 'Safe automation pipeline', 'ai-wordpress-assistant' ); ?></h2><p><?php esc_html_e( 'Scan → Analyze → Classify → Create restore point → Plan fixes → Apply safe fixes → Verify → Compare → Rollback failures → Report.', 'ai-wordpress-assistant' ); ?></p><p><button class="button button-secondary" id="aiwp-foundation-check"><?php esc_html_e( 'Run Foundation Check', 'ai-wordpress-assistant' ); ?></button> <button class="button" id="aiwp-scan"><?php esc_html_e( 'Scan Website', 'ai-wordpress-assistant' ); ?></button> <button class="button" id="aiwp-fix-safe"><?php esc_html_e( 'AI Fix Safe Issues', 'ai-wordpress-assistant' ); ?></button> <button class="button button-primary" id="aiwp-fix-all"><?php esc_html_e( 'AI Fix All', 'ai-wordpress-assistant' ); ?></button></p><div id="aiwp-foundation-result" aria-live="polite"></div></section>
		<?php
	}

	public function render_settings(): void { $this->require_capability(); ?><div class="wrap"><h1><?php esc_html_e( 'AI WordPress Assistant Settings', 'ai-wordpress-assistant' ); ?></h1><form action="options.php" method="post"><?php settings_fields( 'aiwp_assistant_settings' ); do_settings_sections( 'aiwp-assistant-settings' ); submit_button(); ?></form></div><?php }
	public function provider_field(): void { $s = Settings::all(); ?><select name="<?php echo esc_attr( Settings::OPTION ); ?>[provider]"><option value="none" <?php selected( $s['provider'], 'none' ); ?>><?php esc_html_e( 'None (AI commands disabled)', 'ai-wordpress-assistant' ); ?></option><option value="openai_compatible" <?php selected( $s['provider'], 'openai_compatible' ); ?>><?php esc_html_e( 'OpenAI-compatible API', 'ai-wordpress-assistant' ); ?></option></select><?php }
	public function api_key_field(): void { ?><input type="password" class="regular-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[api_key]" value="" autocomplete="new-password"><p class="description"><?php esc_html_e( 'Leave blank to keep the current key. It is never displayed or sent to the browser.', 'ai-wordpress-assistant' ); ?></p><?php }
	public function endpoint_field(): void { $s = Settings::all(); ?><input type="url" class="regular-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[api_endpoint]" value="<?php echo esc_attr( $s['api_endpoint'] ); ?>" placeholder="https://api.example.com"><p class="description"><?php esc_html_e( 'Use the provider\'s chat-completions URL. Requests are made server-side only.', 'ai-wordpress-assistant' ); ?></p><?php }
	public function medium_risk_field(): void { $s = Settings::all(); ?><label><input type="checkbox" disabled <?php checked( $s['auto_medium'] ); ?>> <?php esc_html_e( 'Disabled by policy: medium-risk fixes always need a separate administrator review.', 'ai-wordpress-assistant' ); ?></label><?php }
	public function log_retention_field(): void { $s = Settings::all(); ?><input type="number" min="7" max="365" name="<?php echo esc_attr( Settings::OPTION ); ?>[retain_logs_days]" value="<?php echo esc_attr( (string) $s['retain_logs_days'] ); ?>"><?php }

	public function foundation_check(): void {
		check_ajax_referer( 'aiwp_assistant_admin', 'nonce' );
		$this->require_capability();
		$result = array( 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'rest_api' => rest_url(), 'https' => is_ssl(), 'automation_enabled' => false );
		$this->logger->log( 'foundation_check', 'success', $result );
		wp_send_json_success( $result );
	}

	private function require_capability(): void { if ( ! current_user_can( self::CAPABILITY ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-wordpress-assistant' ), 403 ); } }
}
