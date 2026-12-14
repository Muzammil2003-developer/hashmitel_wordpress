<?php
/**
 * Dashboard ticker REST controller.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin\REST;

use TickerPress\Data\Ticker_Service;
use TickerPress\Placement\Placement_Usage;
use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supplies ticker management data to the React dashboard.
 */
final class Tickers_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'tickerpress/v1';

	/**
	 * Shared ticker operations.
	 *
	 * @var Ticker_Service
	 */
	private $ticker_service;

	/** @var Placement_Usage Site-wide placement status. */
	private $placement_usage;

	/**
	 * @param Ticker_Service $ticker_service Shared ticker operations.
	 */
	public function __construct( Ticker_Service $ticker_service ) {
		$this->ticker_service = $ticker_service;
		$this->placement_usage = new Placement_Usage();
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		$this->placement_usage->register_hooks();
	}

	/**
	 * Registers dashboard routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/tickers/usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_usage' ),
				'permission_callback' => array( $this, 'can_list_items' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/tickers',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'can_list_items' ),
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ) {
							return is_numeric( $value ) && (int) $value >= 1;
						},
					),
					'per_page' => array(
						'default'           => 20,
						'sanitize_callback' => 'absint',
						'validate_callback' => static function ( $value ) {
							return is_numeric( $value ) && (int) $value >= 1 && (int) $value <= 100;
						},
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/tickers/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_item' ),
				'permission_callback' => array( $this, 'can_delete_item' ),
				'args'                => array(
					'id' => array(
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route( self::REST_NAMESPACE, '/tickers/(?P<id>\d+)/duplicate', array( 'methods' => 'POST', 'callback' => array( $this, 'duplicate_item' ), 'permission_callback' => array( $this, 'can_edit_item' ) ) );
		register_rest_route( self::REST_NAMESPACE, '/tickers/(?P<id>\d+)/enabled', array( 'methods' => 'POST', 'callback' => array( $this, 'set_enabled' ), 'permission_callback' => array( $this, 'can_edit_item' ) ) );
	}

	/**
	 * Checks whether the current user can view ticker management data.
	 *
	 * @return bool
	 */
	public function can_list_items() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Returns the site-wide count independently of list pagination.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_usage() {
		$ids = $this->placement_usage->get_used_ids();
		if ( null === $ids ) {
			return new WP_Error( 'tickerpress_usage_unavailable', __( 'Ticker display status is unavailable.', 'ember-news-ticker' ), array( 'status' => 503 ) );
		}
		return new WP_REST_Response( array( 'count' => count( $ids ) ) );
	}

	/**
	 * Checks whether the current user can trash the requested ticker.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function can_delete_item( WP_REST_Request $request ) {
		$ticker = get_post( $request['id'] );

		return $ticker
			&& Ticker_Post_Type::POST_TYPE === $ticker->post_type
			&& current_user_can( 'delete_post', $ticker->ID );
	}

	/**
	 * Checks whether the current user can edit the requested ticker.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function can_edit_item( WP_REST_Request $request ) {
		$ticker = get_post( absint( $request['id'] ) );
		return (bool) ( $ticker && Ticker_Post_Type::POST_TYPE === $ticker->post_type && current_user_can( 'edit_post', $ticker->ID ) );
	}

	/**
	 * Duplicates a ticker into a new draft.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_item( WP_REST_Request $request ) {
		$source        = get_post( absint( $request['id'] ) );
		$configuration = \tickerpress()->get_ticker_repository()->get_configuration( $source->ID );
		if ( is_wp_error( $configuration ) ) { return $configuration; }
		foreach ( $configuration['components'] as &$component ) { $component['id'] = wp_generate_uuid4(); }
		unset( $component );
		/* translators: %s: Original ticker title. */
		$id = wp_insert_post( array( 'post_type' => Ticker_Post_Type::POST_TYPE, 'post_status' => 'draft', 'post_title' => sprintf( __( '%s (copy)', 'ember-news-ticker' ), get_the_title( $source ) ), 'post_author' => get_current_user_id() ), true );
		if ( is_wp_error( $id ) ) { return $id; }
		$saved = \tickerpress()->get_ticker_repository()->save_configuration( $id, $configuration );
		if ( is_wp_error( $saved ) ) { wp_delete_post( $id, true ); return $saved; }
		return new WP_REST_Response( array( 'id' => $id, 'editUrl' => get_edit_post_link( $id, 'raw' ) ), 201 );
	}

	/**
	 * Enables or disables a ticker.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_enabled( WP_REST_Request $request ) {
		$result = $this->ticker_service->set_enabled( absint( $request['id'] ), $request->get_param( 'enabled' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'id' => $result['id'], 'enabled' => $result['enabled'] ), 200 );
	}

	/**
	 * Returns a paginated list of ticker posts.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_items( WP_REST_Request $request ) {
		$result = $this->ticker_service->list_tickers(
			array(
				'page'     => $request->get_param( 'page' ),
				'per_page' => $request->get_param( 'per_page' ),
			)
		);

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Moves a ticker to the Trash.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$result = $this->ticker_service->trash_ticker( absint( $request['id'] ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'deleted' => $result['deleted'],
				'id'      => $result['id'],
			),
			200
		);
	}
}
