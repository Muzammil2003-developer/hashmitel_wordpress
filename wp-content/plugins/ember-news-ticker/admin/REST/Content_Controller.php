<?php
/**
 * Searchable public content for ticker editor selectors.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin\REST;

use TickerPress\Data\Content_Options;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides read-only searches used by Free and compatible Pro content pickers.
 */
final class Content_Controller {

	const REST_NAMESPACE = 'tickerpress/v1';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers content search endpoints.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/content/post-types',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_post_types' ),
				'permission_callback' => array( $this, 'can_search' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/content/taxonomies',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_taxonomies' ),
				'permission_callback' => array( $this, 'can_search' ),
				'args'                => array( 'post_type' => array( 'default' => 'post', 'sanitize_callback' => 'sanitize_key' ) ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/content/posts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'search_posts' ),
				'permission_callback' => array( $this, 'can_search' ),
				'args'                => array(
					'post_type' => array( 'default' => 'post', 'sanitize_callback' => 'sanitize_key' ),
					'search'    => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'include'   => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/content/terms',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'search_terms' ),
				'permission_callback' => array( $this, 'can_search' ),
				'args'                => array(
					'post_type' => array( 'default' => 'post', 'sanitize_callback' => 'sanitize_key' ),
					'taxonomy'  => array( 'default' => 'category', 'sanitize_callback' => 'sanitize_key' ),
					'search'    => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
					'include'   => array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
	}

	/**
	 * Checks editor access.
	 *
	 * @return bool
	 */
	public function can_search() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Searches published posts for selectors.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function search_posts( WP_REST_Request $request ) {
		$post_types = $this->resolve_post_types( $request->get_param( 'post_type' ) );
		if ( empty( $post_types ) ) {
			return new \WP_Error( 'tickerpress_invalid_content_type', __( 'This content type is not available for selection.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}
		$post_type_names = array_map( static function ( $post_type ) { return $post_type->name; }, $post_types );

		$args = array(
			'post_type'              => $post_type_names,
			'post_status'            => 'publish',
			'posts_per_page'         => 20,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'suppress_filters'       => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$search  = $request->get_param( 'search' );
		$include = $this->parse_ids( $request->get_param( 'include' ) );
		if ( '' !== $search ) {
			$args['s'] = substr( $search, 0, 100 );
		}
		if ( ! empty( $include ) ) {
			$args['post__in'] = $include;
			$args['orderby']  = 'post__in';
			$args['posts_per_page'] = min( 100, count( $include ) );
		}

		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! in_array( $post->post_type, $post_type_names, true ) || 'publish' !== $post->post_status ) {
				continue;
			}
			$items[] = array(
				'id'    => (int) $post->ID,
				'label' => wp_strip_all_tags( get_the_title( $post ) ),
				'postType' => $post->post_type,
			);
		}

		return new WP_REST_Response( $items, 200 );
	}

	/**
	 * Lists selectable public post types.
	 *
	 * @return WP_REST_Response
	 */
	public function get_post_types() {
		$items = array();
		foreach ( Content_Options::post_types() as $post_type ) {
			$items[] = array( 'id' => $post_type->name, 'label' => $post_type->labels->name );
		}
		return new WP_REST_Response( $items, 200 );
	}

	/**
	 * Lists public taxonomies registered to a selectable post type.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function get_taxonomies( WP_REST_Request $request ) {
		$post_types = $this->resolve_post_types( $request->get_param( 'post_type' ) );
		if ( empty( $post_types ) ) {
			return new \WP_Error( 'tickerpress_invalid_content_type', __( 'This content type is not available for selection.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}
		$items = array();
		foreach ( $post_types as $post_type ) {
			foreach ( Content_Options::taxonomies( $post_type->name ) as $taxonomy ) {
				if ( ! isset( $items[ $taxonomy->name ] ) ) {
					$items[ $taxonomy->name ] = array( 'id' => $taxonomy->name, 'label' => $taxonomy->labels->name );
				}
			}
		}
		return new WP_REST_Response( array_values( $items ), 200 );
	}

	/**
	 * Searches public taxonomy terms associated with the requested public post type.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function search_terms( WP_REST_Request $request ) {
		$post_types    = $this->resolve_post_types( $request->get_param( 'post_type' ) );
		$taxonomy      = get_taxonomy( $request->get_param( 'taxonomy' ) );
		$allowed_types = array_map( static function ( $post_type ) { return $post_type->name; }, $post_types );
		if ( empty( $allowed_types ) || ! $taxonomy || ! $taxonomy->public || ! array_intersect( $allowed_types, (array) $taxonomy->object_type ) ) {
			return new \WP_Error( 'tickerpress_invalid_taxonomy', __( 'This taxonomy is not available for the selected content type.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}

		$args = array(
			'taxonomy'   => $taxonomy->name,
			'hide_empty' => false,
			'number'     => 20,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);
		$search  = $request->get_param( 'search' );
		$include = $this->parse_ids( $request->get_param( 'include' ) );
		if ( '' !== $search ) {
			$args['search'] = substr( $search, 0, 100 );
		}
		if ( ! empty( $include ) ) {
			$args['include'] = $include;
			$args['number']  = min( 100, count( $include ) );
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$items = array();
		foreach ( $terms as $term ) {
			$items[] = array(
				'id'    => (int) $term->term_id,
				'label' => $term->name,
			);
		}
		return new WP_REST_Response( $items, 200 );
	}

	/**
	 * Resolves the requested post type selection to selectable post types.
	 *
	 * @param string $post_type_name Requested post type or "any".
	 * @return array<int,\WP_Post_Type>
	 */
	private function resolve_post_types( $post_type_name ) {
		$post_types = 'any' === $post_type_name ? Content_Options::post_types() : array( Content_Options::post_type( $post_type_name ) );

		return array_values( array_filter( $post_types ) );
	}

	/**
	 * Parses a bounded comma-separated list of IDs.
	 *
	 * @param string $value Comma-separated IDs.
	 * @return int[]
	 */
	private function parse_ids( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return array();
		}
		$ids = array_filter( array_map( 'absint', array_slice( explode( ',', $value ), 0, 100 ) ) );
		return array_values( array_unique( $ids ) );
	}
}
