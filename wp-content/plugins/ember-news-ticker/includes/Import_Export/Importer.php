<?php
/** Portable ticker import. */
namespace TickerPress\Import_Export;

use TickerPress\Data\Migrator;
use TickerPress\Data\Sanitizer;
use TickerPress\Post_Types\Ticker_Post_Type;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Importer {
	public function import( $payload ) {
		if ( ! is_array( $payload ) || 'tickerpress-ticker' !== ( $payload['format'] ?? '' ) || ! is_array( $payload['configuration'] ?? null ) ) {
			return new \WP_Error( 'tickerpress_invalid_import', __( 'This is not a valid Ember News Ticker ticker export.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}
		$configuration = Migrator::migrate( $payload['configuration'] );
		if ( is_wp_error( $configuration ) ) { return $configuration; }
		$warnings = array();
		if ( empty( $payload['sourceSite'] ) || untrailingslashit( $payload['sourceSite'] ) !== untrailingslashit( home_url( '/' ) ) ) {
			$this->clear_site_references( $configuration );
			$warnings[] = __( 'Site-specific content, taxonomy, media, and placement selections were cleared because numeric IDs may refer to different content on this site. Review those source settings before publishing.', 'ember-news-ticker' );
		}
		$configuration = Sanitizer::sanitize( $configuration );
		if ( is_wp_error( $configuration ) ) { return $configuration; }
		foreach ( $configuration['components'] as &$component ) { $component['id'] = wp_generate_uuid4(); }
		unset( $component );
		$title = sanitize_text_field( $payload['title'] ?? '' );
		/* translators: %s: Original ticker title. */
		$post_id = wp_insert_post( array( 'post_type' => Ticker_Post_Type::POST_TYPE, 'post_status' => 'draft', 'post_title' => $title ? sprintf( __( '%s (imported)', 'ember-news-ticker' ), $title ) : __( 'Imported ticker', 'ember-news-ticker' ), 'post_author' => get_current_user_id() ), true );
		if ( is_wp_error( $post_id ) ) { return $post_id; }
		$saved = \tickerpress()->get_ticker_repository()->save_configuration( $post_id, $configuration );
		if ( is_wp_error( $saved ) ) { wp_delete_post( $post_id, true ); return $saved; }
		return array( 'id' => $post_id, 'editUrl' => get_edit_post_link( $post_id, 'raw' ), 'warnings' => $warnings );
	}
	private function clear_site_references( &$configuration ) {
		$components = isset( $configuration['components'] ) && is_array( $configuration['components'] ) ? $configuration['components'] : array();
		foreach ( $components as &$component ) {
			if ( ! is_array( $component ) || ! isset( $component['settings'] ) || ! is_array( $component['settings'] ) ) { continue; }
			$settings = &$component['settings'];
			foreach ( array( 'selectedIds', 'categoryIds', 'tagIds' ) as $key ) { if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ) { $settings[ $key ] = array(); } }
			if ( isset( $settings['imageId'] ) ) { $settings['imageId'] = 0; }
			if ( isset( $settings['termFilters'] ) && is_array( $settings['termFilters'] ) ) { $settings['termFilters'] = array(); }
			unset( $settings );
		}
		unset( $component );
		$configuration['components'] = $components;
		$conditions = isset( $configuration['displayConditions'] ) && is_array( $configuration['displayConditions'] ) ? $configuration['displayConditions'] : array();
		foreach ( $conditions as &$condition ) {
			if ( ! is_array( $condition ) || ! isset( $condition['specificPages'] ) || ! is_array( $condition['specificPages'] ) ) { continue; }
			if ( isset( $condition['specificPages']['contentIds'] ) ) { $condition['specificPages']['contentIds'] = array(); }
			if ( isset( $condition['specificPages']['terms'] ) ) { $condition['specificPages']['terms'] = array(); }
			if ( isset( $condition['legacySpecificPages'] ) ) { $condition['legacySpecificPages'] = ''; }
		}
		unset( $condition );
		$configuration['displayConditions'] = $conditions;
	}
}
