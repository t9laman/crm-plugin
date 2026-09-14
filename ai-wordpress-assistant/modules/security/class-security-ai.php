<?php
namespace AIWP\Modules\Security;
defined( 'ABSPATH' ) || exit;
final class Security_AI { public function indicators():array{return array('https'=>is_ssl(),'debug'=>defined('WP_DEBUG')&&WP_DEBUG,'xmlrpc'=>apply_filters('xmlrpc_enabled',true));} }
