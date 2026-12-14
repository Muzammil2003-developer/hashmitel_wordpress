<?php
/** Shared resolved-content transient cache. */
namespace TickerPress\Caching;

use TickerPress\Rendering\Item;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Ticker_Cache {
	const TTL = 300;
	const GENERATION_OPTION = 'tickerpress_cache_generation';

	/** Invalidates every cache in constant time; old transients retain their expiry. */
	public function invalidate_all() {
		update_option( self::GENERATION_OPTION, wp_generate_uuid4(), false );
	}

	public function invalidate( $ticker_id ) {
		$key = 'tickerpress_items_' . absint( $ticker_id );
		delete_transient( $key );
		delete_transient( $key . '_failure' );
	}

	public function get_items( $ticker_id, $components ) {
		$key = 'tickerpress_items_' . absint( $ticker_id );
		$generation = $this->generation();
		$cached = $this->read_values( $key, $generation );
		if ( null !== $cached ) { return $this->hydrate( $cached ); }
		if ( $generation === get_transient( $key . '_failure' ) ) { return array(); }
		// A previous generation's in-flight rebuild must not block fresh content.
		$lock = $key . '_lock_' . $generation;
		if ( get_transient( $lock ) ) { return array(); }
		set_transient( $lock, 1, 15 );
		try {
			$items = \tickerpress()->get_component_registry()->resolve_all( $components, array( 'ticker_id' => absint( $ticker_id ) ) );
			if ( is_wp_error( $items ) ) {
				set_transient( $key . '_failure', $generation, 30 );
				set_transient( $key, array( 'generation' => $generation, 'items' => array() ), self::TTL );
				return array();
			}
			$values = array_map( static function ( $item ) { return $item instanceof Item ? $item->to_array() : array(); }, $items );
			// Content changed during resolution: do not publish results from the old revision.
			if ( $generation !== $this->generation() ) { return array(); }
			set_transient( $key, array( 'generation' => $generation, 'items' => $values ), self::TTL );
			return $this->hydrate( $values );
		} finally { delete_transient( $lock ); }
	}

	public function get_cached_items( $ticker_id ) {
		$values = $this->read_values( 'tickerpress_items_' . absint( $ticker_id ), $this->generation() );
		return null !== $values ? $this->hydrate( $values ) : null;
	}

	private function generation() {
		return (string) get_option( self::GENERATION_OPTION, 'initial' );
	}

	private function read_values( $key, $generation ) {
		$cached = get_transient( $key );
		// Legacy cache arrays are disposable and are rebuilt through the normal path.
		if ( ! is_array( $cached ) || ! isset( $cached['generation'], $cached['items'] ) || $generation !== $cached['generation'] || ! is_array( $cached['items'] ) ) {
			return null;
		}
		return $cached['items'];
	}

	private function hydrate( $values ) {
		$items = array();
		foreach ( $values as $value ) { $item = Item::create( $value ); if ( ! is_wp_error( $item ) ) { $items[] = $item; } }
		return $items;
	}
}
