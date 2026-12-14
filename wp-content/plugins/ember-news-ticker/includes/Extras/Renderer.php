<?php
/**
 * Renders ticker Extras outside the animated content.
 *
 * @package TickerPress
 */

namespace TickerPress\Extras;

use TickerPress\Newsletter\Connections;
use TickerPress\Newsletter\Signup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Renderer {

	const API_VERSION = 1;

	/**
	 * Gets the optional extension renderer for a reserved Pro type.
	 */
	public static function pro_renderer( $type ) {
		/**
		 * Supplies a callable that takes sanitized settings and returns escaped Extra markup.
		 *
		 * @param callable|null $renderer Current renderer.
		 * @param string        $type     Reserved Extra type ID.
		 */
		return apply_filters( 'tickerpress_extra_renderer', null, $type );
	}

	public static function render( $extras, $ticker_id, $preview ) {
		$markup = '';
		foreach ( $extras as $extra ) {
			if ( empty( $extra['enabled'] ) ) {
				continue;
			}

			$type = $extra['type'];
			$settings = $extra['settings'];
			if ( 'button' === $type ) {
				if ( '' !== $settings['url'] && '' !== $settings['label'] ) {
					$markup .= $preview ? sprintf(
						'<span class="tickerpress__extra-action">%s</span>',
						esc_html( $settings['label'] )
					) : sprintf(
						'<a class="tickerpress__extra-action" href="%s"%s>%s</a>',
						esc_url( $settings['url'] ),
						$settings['newTab'] ? ' target="_blank" rel="noopener noreferrer"' : '',
						esc_html( $settings['label'] )
					);
				}
			} elseif ( 'email-signup' === $type ) {
				if ( $preview || Connections::is_connected( $settings['provider'] ) ) {
					$markup .= Signup::markup( $ticker_id, $settings['label'], $preview );
				}
			} else {
				$renderer = self::pro_renderer( $type );
				if ( is_callable( $renderer ) ) {
					// Earlier Pro renderers still expect this key after it leaves the saved schema.
					if ( 'countdown' === $type ) {
						$settings['finishedMessage'] = '';
					}
					$extra_markup = $renderer( $settings );
					// The countdown is read-only. Coupon actions stay inactive in the editor.
					$markup .= $preview && 'coupon' === $type && '' !== $extra_markup
						? '<div inert>' . $extra_markup . '</div>'
						: $extra_markup;
				}
			}
		}
		return '' === $markup ? '' : '<div class="tickerpress__extras">' . $markup . '</div>';
	}
}
