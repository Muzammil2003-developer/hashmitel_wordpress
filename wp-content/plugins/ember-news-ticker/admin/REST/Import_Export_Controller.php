<?php
/** Protected portable ticker import/export endpoints. */
namespace TickerPress\Admin\REST;

use TickerPress\Import_Export\Exporter;
use TickerPress\Import_Export\Importer;
use TickerPress\Post_Types\Ticker_Post_Type;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Import_Export_Controller {
	public function register_hooks() { add_action( 'rest_api_init', array( $this, 'register_routes' ) ); }
	public function register_routes() {
		register_rest_route( 'tickerpress/v1', '/tickers/(?P<id>\d+)/export', array( 'methods' => 'GET', 'callback' => array( $this, 'export_ticker' ), 'permission_callback' => array( $this, 'can_export' ) ) );
		register_rest_route( 'tickerpress/v1', '/tickers/import', array( 'methods' => 'POST', 'callback' => array( $this, 'import_ticker' ), 'permission_callback' => static function () { return current_user_can( 'edit_posts' ); } ) );
	}
	public function can_export( WP_REST_Request $request ) {
		$ticker = get_post( absint( $request['id'] ) );
		return (bool) ( $ticker && Ticker_Post_Type::POST_TYPE === $ticker->post_type && current_user_can( 'edit_post', $ticker->ID ) );
	}
	public function export_ticker( WP_REST_Request $request ) { return ( new Exporter() )->export( $request['id'] ); }
	public function import_ticker( WP_REST_Request $request ) {
		$payload = $request->get_param( 'ticker' );
		$encoded = is_array( $payload ) ? wp_json_encode( $payload ) : false;
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 2000000 ) { return new \WP_Error( 'tickerpress_import_too_large', __( 'The ticker file is invalid or too large.', 'ember-news-ticker' ), array( 'status' => 400 ) ); }
		return ( new Importer() )->import( $payload );
	}
}
