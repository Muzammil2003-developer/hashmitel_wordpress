<?php
/** Public normalized cached-item response for live refresh. */
namespace TickerPress\Admin\REST;

use TickerPress\Post_Types\Ticker_Post_Type;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Public_Items_Controller {
	public function register_hooks() { add_action( 'rest_api_init', array( $this, 'register_routes' ) ); }
	public function register_routes() {
		register_rest_route( 'tickerpress/v1', '/public/tickers/(?P<id>\d+)/items', array( 'methods' => 'GET', 'callback' => array( $this, 'get_items' ), 'permission_callback' => '__return_true', 'args' => array( 'id' => array( 'sanitize_callback' => 'absint' ) ) ) );
	}
	public function get_items( WP_REST_Request $request ) {
		$id = absint( $request['id'] ); $post = get_post( $id );
		if ( ! $post || Ticker_Post_Type::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) { return $this->response( array( 'items' => array(), 'markup' => '', 'available' => true ) ); }
		$config = \tickerpress()->get_ticker_repository()->get_configuration( $id );
		if ( is_wp_error( $config ) || empty( $config['enabled'] ) || empty( $config['content']['liveRefresh'] ) ) { return $this->response( array( 'items' => array(), 'markup' => '', 'available' => true ) ); }
		$items = \tickerpress()->get_ticker_cache()->get_cached_items( $id );
		if ( null === $items ) {
			// A post change or transient expiry clears the cache. This public read is
			// the next request that can safely rebuild it for live viewers.
			\tickerpress()->get_ticker_cache()->get_items( $id, $config['components'] );
			$items = \tickerpress()->get_ticker_cache()->get_cached_items( $id );
			if ( null === $items ) {
				// Another request holds the rebuild lock; keep the current ticker.
				return $this->response( array( 'items' => array(), 'markup' => '', 'available' => false ) );
			}
		}
		$values = array_map( static function ( $item ) { return $item->to_array(); }, $items );
		$markup = \tickerpress()->get_renderer()->render_items( $id, $config, $items, 'refresh' );
		return $this->response( array( 'items' => $values, 'markup' => $markup, 'available' => true ) );
	}
	private function response( $data ) {
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}
}
