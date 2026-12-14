<?php
/** Global dashboard settings actions. */
namespace TickerPress\Admin\REST;

use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Settings_Controller {
	public function register_hooks() { add_action( 'rest_api_init', array( $this, 'register_routes' ) ); }
	public function register_routes() {
		register_rest_route( 'tickerpress/v1', '/settings/clear-cache', array( 'methods' => 'POST', 'callback' => array( $this, 'clear_cache' ), 'permission_callback' => static function () { return current_user_can( 'manage_options' ); } ) );
	}
	public function clear_cache() {
		\tickerpress()->get_ticker_cache()->invalidate_all();
		return new WP_REST_Response( array( 'cleared' => true ), 200 );
	}
}
