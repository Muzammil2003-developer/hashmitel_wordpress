<?php
/** Optional Elementor widget adapter. */
namespace TickerPress\Placement;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Elementor_Widget {
	public function register_hooks() { add_action( 'elementor/widgets/register', array( $this, 'register' ) ); }
	public function register( $manager ) {
		if ( ! class_exists( '\\Elementor\\Widget_Base' ) ) { return; }
		if ( ! class_exists( '\\Ember News Ticker\\Placement\\Ticker_Elementor_Widget' ) ) {
			require_once TICKERPRESS_DIR . 'includes/Placement/Ticker_Elementor_Widget.php';
		}
		$manager->register( new Ticker_Elementor_Widget() );
	}
}
