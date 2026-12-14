<?php
/**
 * Ticker custom post type.
 *
 * @package TickerPress
 */

namespace TickerPress\Post_Types;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Registers and configures the Ticker post type.
 */
final class Ticker_Post_Type {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	const POST_TYPE = 'tickerpress_ticker';

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_block_editor' ), 10, 2 );
	}

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public function register() {
		$labels = array(
			'name'                  => _x( 'Tickers', 'Post type general name', 'ember-news-ticker' ),
			'singular_name'         => _x( 'Ticker', 'Post type singular name', 'ember-news-ticker' ),
			'menu_name'             => _x( 'Tickers', 'Admin menu text', 'ember-news-ticker' ),
			'name_admin_bar'        => _x( 'Ticker', 'Add New on Toolbar', 'ember-news-ticker' ),
			'add_new'               => __( 'Add New', 'ember-news-ticker' ),
			'add_new_item'          => __( 'Add New Ticker', 'ember-news-ticker' ),
			'new_item'              => __( 'New Ticker', 'ember-news-ticker' ),
			'edit_item'             => __( 'Edit Ticker', 'ember-news-ticker' ),
			'view_item'             => __( 'View Ticker', 'ember-news-ticker' ),
			'all_items'             => __( 'All Tickers', 'ember-news-ticker' ),
			'search_items'          => __( 'Search Tickers', 'ember-news-ticker' ),
			'parent_item_colon'     => __( 'Parent Tickers:', 'ember-news-ticker' ),
			'not_found'             => __( 'No tickers found.', 'ember-news-ticker' ),
			'not_found_in_trash'    => __( 'No tickers found in Trash.', 'ember-news-ticker' ),
			'archives'              => __( 'Ticker archives', 'ember-news-ticker' ),
			'attributes'            => __( 'Ticker attributes', 'ember-news-ticker' ),
			'insert_into_item'      => __( 'Insert into ticker', 'ember-news-ticker' ),
			'uploaded_to_this_item' => __( 'Uploaded to this ticker', 'ember-news-ticker' ),
			'filter_items_list'     => __( 'Filter tickers list', 'ember-news-ticker' ),
			'items_list_navigation' => __( 'Tickers list navigation', 'ember-news-ticker' ),
			'items_list'            => __( 'Tickers list', 'ember-news-ticker' ),
			'item_published'        => __( 'Ticker published.', 'ember-news-ticker' ),
			'item_updated'          => __( 'Ticker updated.', 'ember-news-ticker' ),
	);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'query_var'           => false,
				'rewrite'             => false,
				'has_archive'         => false,
				'hierarchical'        => false,
				'menu_position'       => null,
				'menu_icon'           => 'dashicons-megaphone',
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Keeps the ticker editor on the classic CPT screen.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        Current post type.
	 * @return bool
	 */
	public function disable_block_editor( $use_block_editor, $post_type ) {
		if ( self::POST_TYPE === $post_type ) {
			return false;
		}

		return $use_block_editor;
	}
}
