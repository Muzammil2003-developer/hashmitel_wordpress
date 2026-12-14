<?php
/** Automatic top/bottom ticker placement. */
namespace TickerPress\Placement;

use TickerPress\Post_Types\Ticker_Post_Type;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Automatic_Placement {
	private $conditions;
	public function __construct() { $this->conditions = new Conditions(); }
	public function register_hooks() { add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 5 ); add_action( 'wp_body_open', array( $this, 'render_top' ), 20 ); add_action( 'wp_footer', array( $this, 'render_bottom' ), 1 ); }
	public function enqueue_assets() {
		if ( is_admin() ) { return; }
		foreach ( get_posts( array( 'post_type' => Ticker_Post_Type::POST_TYPE, 'post_status' => 'publish', 'numberposts' => -1 ) ) as $post ) {
			$config = \tickerpress()->get_ticker_repository()->get_configuration( $post->ID );
			if ( ! is_wp_error( $config ) && ! empty( $config['enabled'] ) && ! empty( $config['placement']['automaticPlacement'] ) && in_array( $config['placement']['placement'], array( 'top', 'bottom' ), true ) && $this->conditions->matches( $config['displayConditions'] ) && apply_filters( 'tickerpress_automatic_ticker_eligible', true, $post->ID, $config ) ) { \TickerPress\Rendering\Asset_Loader::enqueue(); return; }
		}
	}
	public function render_top() { $this->render_position( 'top' ); }
	public function render_bottom() { $this->render_position( 'bottom' ); }
	private function render_position( $position ) {
		if ( is_admin() || is_feed() ) { return; }
		$tickers = get_posts( array( 'post_type' => Ticker_Post_Type::POST_TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		$winner = null; $configuration = null;
		foreach ( $tickers as $ticker ) {
			$config = \tickerpress()->get_ticker_repository()->get_configuration( $ticker->ID );
			if ( is_wp_error( $config ) || empty( $config['enabled'] ) || empty( $config['placement']['automaticPlacement'] ) || $position !== $config['placement']['placement'] || ! $this->conditions->matches( $config['displayConditions'] ) ) { continue; }
			$eligible = apply_filters( 'tickerpress_automatic_ticker_eligible', true, $ticker->ID, $config );
			if ( $eligible ) { $winner = $ticker; $configuration = $config; }
		}
		if ( ! $winner ) { return; }
		$markup = \tickerpress()->get_renderer()->render_ticker( $winner->ID );
		if ( '' === $markup ) { return; }
		$fixed = 'fixed' === $configuration['placement']['positioning'];
		$classes = 'tickerpress-automatic tickerpress-automatic--' . $position . ( $fixed ? ' is-fixed' : ' is-flow' );
		if ( $fixed && ! empty( $configuration['placement']['reserveSpace'] ) ) { $classes .= ' has-reserved-space'; }
		$devices = apply_filters( 'tickerpress_automatic_placement_devices', array( 'desktop', 'tablet', 'mobile' ), $winner->ID, $configuration );
		$devices = is_array( $devices ) ? array_intersect( $devices, array( 'desktop', 'tablet', 'mobile' ) ) : array( 'desktop', 'tablet', 'mobile' );
		$hidden = false !== strpos( $markup, 'data-tickerpress-refresh-placeholder' ) ? ' hidden' : '';
		// Renderer escapes attributes and sanitizes item HTML; preserve its SVG icons and scoped styles.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $hidden is a literal attribute; $markup is escaped by the shared renderer.
		printf( '<div class="%1$s" data-tickerpress-placement="%2$s" data-tickerpress-devices="%3$s"%4$s>%5$s</div>', esc_attr( $classes ), esc_attr( $position ), esc_attr( implode( ',', $devices ) ), $hidden, $markup );
	}
}
