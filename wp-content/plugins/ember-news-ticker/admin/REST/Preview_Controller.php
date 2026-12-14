<?php
/**
 * Authenticated ticker editor preview endpoint.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin\REST;

use TickerPress\Data\Ticker_Service;
use TickerPress\Post_Types\Ticker_Post_Type;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves unsaved editor configuration for authorized preview requests.
 */
final class Preview_Controller {

	const REST_NAMESPACE = 'tickerpress/v1';

	/**
	 * Shared ticker operations.
	 *
	 * @var Ticker_Service
	 */
	private $ticker_service;

	/**
	 * @param Ticker_Service $ticker_service Shared ticker operations.
	 */
	public function __construct( Ticker_Service $ticker_service ) {
		$this->ticker_service = $ticker_service;
	}

	/**
	 * Registers preview routes.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the preview route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/tickers/(?P<id>\d+)/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_preview' ),
				'args'                => array( 'id' => array( 'sanitize_callback' => 'absint' ) ),
			)
		);
	}

	/**
	 * Requires edit permission for this exact ticker post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_preview( WP_REST_Request $request ) {
		$ticker = get_post( absint( $request['id'] ) );
		return (bool) ( $ticker && Ticker_Post_Type::POST_TYPE === $ticker->post_type && current_user_can( 'edit_post', $ticker->ID ) );
	}

	/**
	 * Resolves and renders the submitted unsaved configuration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$raw = $request->get_param( 'configuration' );
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'tickerpress_invalid_preview', __( 'Preview configuration is missing or too large.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}

		$result = $this->ticker_service->render_preview( absint( $request['id'] ), $raw );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'markup' => $result['markup'] ), 200 );
	}
}
