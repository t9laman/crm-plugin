<?php
namespace AIWP\Modules\Forms;
defined( 'ABSPATH' ) || exit;
final class Form_AI { public function supported():bool{return defined('WPCF7_VERSION');} }
