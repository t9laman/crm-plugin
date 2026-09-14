<?php
namespace AIWP\Modules\Code;
defined( 'ABSPATH' ) || exit;
final class Code_Assistant { public function debug_log_available():bool{return defined('WP_DEBUG_LOG')&&WP_DEBUG_LOG&&is_readable(WP_CONTENT_DIR.'/debug.log');} }
