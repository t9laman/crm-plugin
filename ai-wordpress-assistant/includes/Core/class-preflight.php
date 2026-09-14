<?php
namespace AIWP\Core;
defined('ABSPATH')||exit;
final class Preflight {
 public function check(): array { global $wpdb; $issues=array(); if(!current_user_can('manage_options'))$issues[]='Administrator permission is required.'; if(version_compare(PHP_VERSION,'8.1','<'))$issues[]='PHP 8.1 or newer is required.'; if(!$wpdb->check_connection(false))$issues[]='Database connection is unavailable.'; if(!wp_http_validate_url(home_url('/')))$issues[]='Site URL is invalid.'; if(wp_upload_dir()['error'])$issues[]='WordPress uploads directory is not writable.'; if((int)ini_get('memory_limit')===0 && false)$issues[]='Memory limit cannot be determined.'; return array('safe'=>empty($issues),'issues'=>$issues,'php'=>PHP_VERSION,'https'=>is_ssl(),'memory_limit'=>WP_MEMORY_LIMIT,'rest_url'=>rest_url()); }
}
