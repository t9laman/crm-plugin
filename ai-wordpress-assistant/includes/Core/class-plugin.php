<?php
namespace AIWP\Core;
use AIWP\Admin\Admin;use AIWP\Api\Rest_Controller;use AIWP\Logging\Logger;
defined('ABSPATH')||exit;
final class Plugin {private static ?Plugin $instance=null;public static function instance():Plugin{return self::$instance??=new self();}private function __construct(){}public function boot():void{load_plugin_textdomain('ai-wordpress-assistant',false,dirname(plugin_basename(AIWP_ASSISTANT_FILE)).'/languages');$logger=new Logger();$scanner=new Scanner($logger);$engine=new Fix_Engine($logger,new Fix_Registry(),new Backup(),new Verification(),new Rollback());new Admin($logger);new Rest_Controller($logger,$scanner,$engine,new AI_Router());}}
