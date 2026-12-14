<?php
/**
 * Free manual text component.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Data\Schema;
use TickerPress\Rendering\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Simple_Component implements Component {
	public function get_id() { return 'simple'; }
	public function get_label() { return __( 'Simple text', 'ember-news-ticker' ); }
	public function get_defaults() { $defaults = Schema::component_defaults(); return $defaults['simple']; }
	public function sanitize_settings( $settings ) { return Component_Settings::sanitize( $this->get_id(), $settings ); }

	public function resolve( $settings, $context = array() ) {
		if ( '' === trim( $settings['text'] ) ) {
			return array();
		}

		$values = array( 'content' => esc_html( $settings['text'] ) );
		if ( 'none' !== $settings['linkMode'] && '' !== $settings['url'] ) {
			$values['url']  = $settings['url'];
			$values['meta'] = array(
				'link_mode'  => $settings['linkMode'],
				'link_label' => $settings['linkLabel'],
			);
		}

		$item = Item::create( $values );
		return is_wp_error( $item ) ? $item : array( $item );
	}
}
