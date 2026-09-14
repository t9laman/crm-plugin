<?php
namespace AIWP\Modules\Performance;
defined( 'ABSPATH' ) || exit;
final class Performance_AI { public function expired_transients():int{global $wpdb;return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",$wpdb->esc_like('_transient_timeout_').'%',time()));} }
