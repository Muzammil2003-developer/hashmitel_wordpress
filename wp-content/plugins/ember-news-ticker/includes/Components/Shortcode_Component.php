<?php
/**
 * Free third-party shortcode component.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Data\Schema;
use TickerPress\Rendering\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcode_Component implements Component {
	public function get_id() { return 'shortcode'; }
	public function get_label() { return __( 'Shortcode', 'ember-news-ticker' ); }
	public function get_defaults() { $defaults = Schema::component_defaults(); return $defaults['shortcode']; }
	public function sanitize_settings( $settings ) { return Component_Settings::sanitize( $this->get_id(), $settings ); }

	public function resolve( $settings, $context = array() ) {
		if ( '' === trim( $settings['text'] ) || ! function_exists( 'do_shortcode' ) ) {
			return array();
		}

		global $shortcode_tags;
		$tags = is_array( $shortcode_tags ) ? array_keys( $shortcode_tags ) : array();
		$tags = array_values( array_diff( $tags, array( 'tickerpress' ) ) );
		if ( empty( $tags ) || ! preg_match( '/' . get_shortcode_regex( $tags ) . '/', $settings['text'] ) ) {
			return array();
		}

		$block_tickerpress = static function ( $output, $tag ) {
			return 'tickerpress' === $tag ? '' : $output;
		};
		add_filter( 'pre_do_shortcode_tag', $block_tickerpress, 10, 2 );
		try {
			$output = do_shortcode( $settings['text'] );
		} finally {
			remove_filter( 'pre_do_shortcode_tag', $block_tickerpress, 10 );
		}

		if ( ! is_string( $output ) || '' === trim( $output ) || strlen( $output ) > 1000000 ) {
			return array();
		}
		$item = Item::create( array( 'content' => $output ) );
		return is_wp_error( $item ) ? $item : array( $item );
	}
}
