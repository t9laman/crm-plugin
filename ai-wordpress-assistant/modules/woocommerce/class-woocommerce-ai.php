<?php
namespace AIWP\Modules\Woocommerce;
defined( 'ABSPATH' ) || exit;
final class WooCommerce_AI { public function supported():bool{return class_exists('WooCommerce');} }
