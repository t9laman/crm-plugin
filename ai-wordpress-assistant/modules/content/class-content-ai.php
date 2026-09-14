<?php
namespace AIWP\Modules\Content;
defined( 'ABSPATH' ) || exit;
final class Content_AI { public function preview(string $content,string $mode):string{return wp_kses_post(wp_trim_words(wp_strip_all_tags($content),$mode==='shorten'?50:200));} }
