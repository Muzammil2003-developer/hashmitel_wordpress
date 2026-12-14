<?php
/**
 * Free rich-text component.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Data\Schema;
use TickerPress\Rendering\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wysiwyg_Component implements Component {
	public function get_id() { return 'wysiwyg'; }
	public function get_label() { return __( 'Visual editor', 'ember-news-ticker' ); }
	public function get_defaults() { $defaults = Schema::component_defaults(); return $defaults['wysiwyg']; }
	public function sanitize_settings( $settings ) { return Component_Settings::sanitize( $this->get_id(), $settings ); }

	public function resolve( $settings, $context = array() ) {
		if ( '' === trim( wp_strip_all_tags( $settings['text'] ) ) ) {
			return array();
		}
		$item = Item::create( array( 'content' => wp_kses_post( $settings['text'] ) ) );
		return is_wp_error( $item ) ? $item : array( $item );
	}
}
