<?php
/**
 * Shared content vocabulary for ticker selectors and agents.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

use TickerPress\Post_Types\Ticker_Post_Type;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines which public content types and taxonomies a ticker may reference.
 *
 * The editor pickers, the content REST controller and the abilities schema
 * catalogue all read these rules, so what an agent may reference is exactly
 * what the editor offers.
 */
final class Content_Options {

	/**
	 * Returns the selectable public post types.
	 *
	 * @return array<int,\WP_Post_Type>
	 */
	public static function post_types() {
		$post_types = array();

		foreach ( get_post_types( array( 'public' => true, 'publicly_queryable' => true, 'show_ui' => true ), 'objects' ) as $post_type ) {
			if ( 'attachment' !== $post_type->name && Ticker_Post_Type::POST_TYPE !== $post_type->name ) {
				$post_types[] = $post_type;
			}
		}

		return $post_types;
	}

	/**
	 * Checks whether a post type may be referenced by ticker content.
	 *
	 * @param string $name Post type name.
	 * @return bool
	 */
	public static function is_selectable( $name ) {
		$post_type = get_post_type_object( $name );

		return (bool) (
			$post_type
			&& $post_type->public
			&& $post_type->publicly_queryable
			&& $post_type->show_ui
			&& 'attachment' !== $name
			&& Ticker_Post_Type::POST_TYPE !== $name
		);
	}

	/**
	 * Returns one selectable post type object.
	 *
	 * @param string $name Post type name.
	 * @return \WP_Post_Type|null
	 */
	public static function post_type( $name ) {
		return self::is_selectable( $name ) ? get_post_type_object( $name ) : null;
	}

	/**
	 * Returns the public taxonomies attached to one selectable post type.
	 *
	 * @param string $post_type_name Post type name.
	 * @return array<string,\WP_Taxonomy> Taxonomy objects keyed by name.
	 */
	public static function taxonomies( $post_type_name ) {
		$taxonomies = array();

		if ( ! self::is_selectable( $post_type_name ) ) {
			return $taxonomies;
		}

		foreach ( get_object_taxonomies( $post_type_name, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy;
			}
		}

		return $taxonomies;
	}
}
