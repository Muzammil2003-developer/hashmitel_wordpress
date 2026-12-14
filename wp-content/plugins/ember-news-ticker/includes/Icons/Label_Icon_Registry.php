<?php
/**
 * Ticker label icon registry.
 *
 * Icon paths are adapted from Lucide Icons (ISC License).
 * https://lucide.dev/
 *
 * @package TickerPress
 */

namespace TickerPress\Icons;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the approved set of icons available beside ticker labels.
 */
final class Label_Icon_Registry {

	/**
	 * Returns all available icons in a frontend-safe format.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all() {
		return array(
			'none'       => self::icon( __( 'None', 'ember-news-ticker' ) ),
			'megaphone'  => self::icon( __( 'Megaphone', 'ember-news-ticker' ), array( self::path( 'M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z' ), self::path( 'M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14' ), self::path( 'M8 6v8' ) ) ),
			'bell'       => self::icon( __( 'Bell', 'ember-news-ticker' ), array( self::path( 'M10.268 21a2 2 0 0 0 3.464 0' ), self::path( 'M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326' ) ) ),
			'newspaper'  => self::icon( __( 'Newspaper', 'ember-news-ticker' ), array( self::path( 'M15 18h-5' ), self::path( 'M18 14h-8' ), self::path( 'M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-4 0v-9a2 2 0 0 1 2-2h2' ), self::rect( '10', '6', '8', '4', '1' ) ) ),
			'globe'      => self::icon( __( 'Globe', 'ember-news-ticker' ), array( self::circle( '12', '12', '10' ), self::path( 'M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20' ), self::path( 'M2 12h20' ) ) ),
			'sparkles'   => self::icon( __( 'Sparkles', 'ember-news-ticker' ), array( self::path( 'M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z' ), self::path( 'M20 2v4' ), self::path( 'M22 4h-4' ), self::circle( '4', '20', '2' ) ) ),
			'flame'      => self::icon( __( 'Flame', 'ember-news-ticker' ), array( self::path( 'M12 3q1 4 4 6.5t3 5.5a1 1 0 0 1-14 0 5 5 0 0 1 1-3 1 1 0 0 0 5 0c0-2-1.5-3-1.5-5q0-2 2.5-4' ) ) ),
			'zap'        => self::icon( __( 'Lightning', 'ember-news-ticker' ), array( self::path( 'M15.914 4a1.5 1.5 0 0 0-2.474-1.561l-9 9A1.5 1.5 0 0 0 5.5 14h4.002a.5.5 0 0 1 .471.666L8.086 20a1.5 1.5 0 0 0 2.475 1.56l9-9A1.5 1.5 0 0 0 18.5 10h-3.997a.5.5 0 0 1-.472-.667z' ) ) ),
			'info'       => self::icon( __( 'Info', 'ember-news-ticker' ), array( self::circle( '12', '12', '10' ), self::path( 'M12 16v-4' ), self::path( 'M12 8h.01' ) ) ),
			'alert'      => self::icon( __( 'Alert', 'ember-news-ticker' ), array( self::path( 'm21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3' ), self::path( 'M12 9v4' ), self::path( 'M12 17h.01' ) ) ),
			'gift'       => self::icon( __( 'Gift', 'ember-news-ticker' ), array( self::path( 'M12 7v14' ), self::path( 'M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8' ), self::path( 'M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5' ), self::rect( '3', '7', '18', '4', '1' ) ) ),
			'star'       => self::icon( __( 'Star', 'ember-news-ticker' ), array( self::path( 'M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z' ) ) ),
			'calendar'   => self::icon( __( 'Calendar', 'ember-news-ticker' ), array( self::path( 'M8 2v3' ), self::path( 'M16 2v3' ), self::rect( '3', '3', '18', '18', '2' ), self::path( 'M3 9h18' ), self::path( 'M8 13h.01' ), self::path( 'M12 13h.01' ), self::path( 'M16 13h.01' ), self::path( 'M8 17h.01' ), self::path( 'M12 17h.01' ), self::path( 'M16 17h.01' ) ) ),
			'mail'       => self::icon( __( 'Mail', 'ember-news-ticker' ), array( self::path( 'm22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7' ), self::rect( '2', '4', '20', '16', '2' ) ) ),
			'check'      => self::icon( __( 'Check', 'ember-news-ticker' ), array( self::path( 'M20 6 9 17l-5-5' ) ) ),
		);
	}

	/**
	 * Returns one icon, falling back to no icon.
	 *
	 * @param string $id Icon ID.
	 * @return array<string,mixed>
	 */
	public static function get( $id ) {
		$icons = self::all();
		$id    = sanitize_key( $id );

		return isset( $icons[ $id ] ) ? $icons[ $id ] : $icons['none'];
	}

	/**
	 * Renders one trusted registry icon for the frontend ticker markup.
	 *
	 * @param string $id    Icon ID.
	 * @param string $class Optional additional CSS class.
	 * @return string SVG markup, or an empty string for no icon.
	 */
	public static function render( $id, $class = '' ) {
		$icon = self::get( $id );

		if ( empty( $icon['shapes'] ) ) {
			return '';
		}

		$classes = array_filter(
			array(
				'tickerpress-label-icon',
				sanitize_html_class( $class ),
			)
		);
		$markup  = sprintf(
			'<svg class="%1$s" width="20" height="20" viewBox="%2$s" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $icon['viewBox'] )
		);

		foreach ( $icon['shapes'] as $shape ) {
			$markup .= self::render_shape( $shape );
		}

		return $markup . '</svg>';
	}

	/**
	 * Creates an icon definition.
	 *
	 * @param string                         $label Icon label.
	 * @param array<int,array<string,mixed>> $shapes SVG shapes.
	 * @return array<string,mixed>
	 */
	private static function icon( $label, $shapes = array() ) {
		return array(
			'label'  => $label,
			'viewBox' => '0 0 24 24',
			'shapes' => $shapes,
		);
	}

	/**
	 * Creates a path shape.
	 *
	 * @param string $d SVG path data.
	 * @return array<string,mixed>
	 */
	private static function path( $d ) {
		return array(
			'type'       => 'path',
			'attributes' => array( 'd' => $d ),
		);
	}

	/**
	 * Creates a circle shape.
	 *
	 * @param string $cx Circle horizontal center.
	 * @param string $cy Circle vertical center.
	 * @param string $r Circle radius.
	 * @return array<string,mixed>
	 */
	private static function circle( $cx, $cy, $r ) {
		return array(
			'type'       => 'circle',
			'attributes' => compact( 'cx', 'cy', 'r' ),
		);
	}

	/**
	 * Creates a rectangle shape.
	 *
	 * @param string $x Horizontal position.
	 * @param string $y Vertical position.
	 * @param string $width Width.
	 * @param string $height Height.
	 * @param string $rx Corner radius.
	 * @return array<string,mixed>
	 */
	private static function rect( $x, $y, $width, $height, $rx ) {
		return array(
			'type'       => 'rect',
			'attributes' => compact( 'x', 'y', 'width', 'height', 'rx' ),
		);
	}

	/**
	 * Renders a trusted SVG shape from the registry.
	 *
	 * @param array<string,mixed> $shape Shape definition.
	 * @return string SVG shape markup.
	 */
	private static function render_shape( $shape ) {
		$tag = isset( $shape['type'] ) ? $shape['type'] : '';

		if ( ! in_array( $tag, array( 'path', 'circle', 'rect' ), true ) ) {
			return '';
		}

		$attributes = '';

		foreach ( $shape['attributes'] as $name => $value ) {
			$attributes .= sprintf( ' %1$s="%2$s"', esc_attr( $name ), esc_attr( $value ) );
		}

		return sprintf( '<%1$s%2$s />', $tag, $attributes );
	}
}
