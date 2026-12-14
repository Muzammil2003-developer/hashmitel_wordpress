<?php
/** Elementor widget implementation, loaded only when Elementor is available. */
namespace TickerPress\Placement;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Ticker_Elementor_Widget extends \Elementor\Widget_Base {
	public function get_name() { return 'tickerpress-ticker'; }
	public function get_title() { return __( 'Ember News Ticker', 'ember-news-ticker' ); }
	public function get_icon() { return 'eicon-posts-ticker'; }
	public function get_categories() { return array( 'general' ); }
	protected function register_controls() {
		$choices = array( '' => __( 'Select a ticker', 'ember-news-ticker' ) );
		foreach ( get_posts( array( 'post_type' => 'tickerpress_ticker', 'post_status' => 'publish', 'numberposts' => 100 ) ) as $ticker ) { $choices[ $ticker->ID ] = get_the_title( $ticker ); }
		$this->start_controls_section( 'content', array( 'label' => __( 'Ticker', 'ember-news-ticker' ) ) );
		$this->add_control( 'ticker_id', array( 'label' => __( 'Ticker', 'ember-news-ticker' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $choices ) );
		$this->end_controls_section();
	}
	protected function render() {
		$settings = $this->get_settings_for_display();
		$id = absint( $settings['ticker_id'] ?? 0 );
		if ( $id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared renderer escapes attributes and sanitizes item HTML, including SVG icons and scoped styles.
			echo \tickerpress()->get_renderer()->render_ticker( $id );
		}
	}
}
