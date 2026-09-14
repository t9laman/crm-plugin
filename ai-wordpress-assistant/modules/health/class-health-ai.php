<?php
namespace AIWP\Modules\Health;
defined( 'ABSPATH' ) || exit;
final class Health_AI { public function status():array{return array('wordpress'=>get_bloginfo('version'),'php'=>PHP_VERSION,'https'=>is_ssl());} }
