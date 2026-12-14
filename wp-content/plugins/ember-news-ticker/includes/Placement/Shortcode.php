<?php
/**
 * Manual shortcode placement adapter.
 *
 * @package TickerPress
 */

namespace TickerPress\Placement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects [tickerpress id="…"] to the shared repository and renderer.
 */
final class Shortcode {

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'preflight_assets' ), 10 );
	}
	public function preflight_assets() {
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || false === strpos( $post->post_content, '[tickerpress' ) ) { return; }
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'tickerpress' ) ) . '/s', $post->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) { $attributes = shortcode_parse_atts( $match[3] ); if ( is_array( $attributes ) && ! empty( $attributes['id'] ) ) { \tickerpress()->get_renderer()->render_ticker( absint( $attributes['id'] ) ); } }
		}
	}

	/**
	 * Registers the public shortcode tag.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'tickerpress', array( $this, 'render' ) );
	}

	/**
	 * Renders one published ticker, independent of automatic placement rules.
	 *
	 * @param array|string $attributes Shortcode attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = shortcode_atts( array( 'id' => 0 ), $attributes, 'tickerpress' );
		$ticker_id  = isset( $attributes['id'] ) ? absint( $attributes['id'] ) : 0;
		if ( ! $ticker_id ) {
			return '';
		}
		return \tickerpress()->get_renderer()->render_ticker( $ticker_id );
	}
}
