<?php
namespace AIWP\Modules\Image;
defined( 'ABSPATH' ) || exit;
final class Image_AI { public function alt_suggestion(int $id):string{return sanitize_text_field(get_the_title($id));} }
