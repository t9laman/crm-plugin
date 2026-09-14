<?php
namespace AIWP\Modules\Website;
defined( 'ABSPATH' ) || exit;
final class Website_AI { public function find(string $phrase,int $page=1):array{$q=new \WP_Query(array('s'=>sanitize_text_field($phrase),'post_type'=>'any','posts_per_page'=>20,'paged'=>max(1,$page),'fields'=>'ids'));return $q->posts;} }
