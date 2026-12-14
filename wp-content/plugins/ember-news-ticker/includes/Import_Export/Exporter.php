<?php
/** Portable ticker export. */
namespace TickerPress\Import_Export;

use TickerPress\Data\Schema;
use TickerPress\Post_Types\Ticker_Post_Type;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Exporter {
	public function export( $ticker_id ) {
		$ticker = get_post( absint( $ticker_id ) );
		if ( ! $ticker || Ticker_Post_Type::POST_TYPE !== $ticker->post_type || ! current_user_can( 'edit_post', $ticker->ID ) ) {
			return new \WP_Error( 'tickerpress_export_forbidden', __( 'You cannot export this ticker.', 'ember-news-ticker' ), array( 'status' => 403 ) );
		}
		$configuration = \tickerpress()->get_ticker_repository()->get_configuration( $ticker->ID );
		if ( is_wp_error( $configuration ) ) { return $configuration; }
		return array( 'format' => 'tickerpress-ticker', 'version' => Schema::VERSION, 'sourceSite' => home_url( '/' ), 'title' => get_the_title( $ticker ), 'configuration' => $this->strip_secrets( $configuration ) );
	}
	private function strip_secrets( $value ) {
		if ( ! is_array( $value ) ) { return $value; }
		$output = array();
		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) && preg_match( '/(token|secret|credential|license|password|api.?key)/i', $key ) ) { continue; }
			$output[ $key ] = $this->strip_secrets( $child );
		}
		return $output;
	}
}
