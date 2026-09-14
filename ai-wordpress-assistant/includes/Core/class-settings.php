<?php
namespace AIWP\Core;
defined( 'ABSPATH' ) || exit;
final class Settings {
	public const OPTION = 'aiwp_assistant_settings';
	public static function defaults(): array { return array( 'provider'=>'none','api_endpoint'=>'','api_key'=>'','model'=>'gpt-4o-mini','temperature'=>'0.2','max_tokens'=>800,'usage_limit'=>1000,'auto_safe'=>true,'auto_low'=>false,'auto_medium'=>false,'retain_logs_days'=>90,'allow_form_data'=>false,'modules'=>array( 'content'=>true,'seo'=>true,'website'=>true,'forms'=>false,'woocommerce'=>false,'image'=>true,'code'=>true,'health'=>true,'performance'=>true,'security'=>true ) ); }
	public static function all(): array { return wp_parse_args( get_option( self::OPTION, array() ), self::defaults() ); }
	public static function sanitize( mixed $input ): array {
		$old=self::all(); $input=is_array($input)?$input:array(); $d=self::defaults(); $p=sanitize_key($input['provider']??'none');
		$d['provider']=in_array($p,array('none','openai_compatible'),true)?$p:'none'; $d['api_endpoint']=esc_url_raw($input['api_endpoint']??''); $d['api_key']=!empty($input['api_key'])?sanitize_text_field($input['api_key']):$old['api_key']; $d['model']=sanitize_text_field($input['model']??$d['model']); $d['temperature']=(string)min(2,max(0,(float)($input['temperature']??.2))); $d['max_tokens']=min(4000,max(64,absint($input['max_tokens']??800))); $d['usage_limit']=max(0,absint($input['usage_limit']??1000)); $d['retain_logs_days']=min(365,max(7,absint($input['retain_logs_days']??90)));
		foreach(array('auto_safe','auto_low','auto_medium','allow_form_data') as $k){$d[$k]=!empty($input[$k]);} foreach(array_keys($d['modules']) as $m){$d['modules'][$m]=!empty($input['modules'][$m]);} return $d;
	}
}
