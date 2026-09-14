<?php
namespace AIWP\Modules\Seo;
defined( 'ABSPATH' ) || exit;
final class SEO_AI { public function providers():array{return array_filter(array('yoast'=>defined('WPSEO_VERSION'),'rank_math'=>defined('RANK_MATH_VERSION'),'aioseo'=>defined('AIOSEO_VERSION')));} }
