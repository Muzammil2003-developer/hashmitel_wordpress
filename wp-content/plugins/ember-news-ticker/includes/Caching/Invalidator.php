<?php
/** Broad source-aware invalidation for resolved ticker content. */
namespace TickerPress\Caching;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Invalidator {
	public function register_hooks() {
		add_action( 'tickerpress_invalidate_ticker_cache', array( $this, 'ticker' ), 10, 1 );
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post', 'set_object_terms', 'edited_terms', 'created_term', 'delete_term' ) as $hook ) { add_action( $hook, array( $this, 'all' ), 10, 0 ); }
	}
	public function ticker( $ticker_id ) { \tickerpress()->get_ticker_cache()->invalidate( $ticker_id ); }
	public function all() {
		// Constant-cost invalidation also covers new query matches and shortcode sources.
		\tickerpress()->get_ticker_cache()->invalidate_all();
	}
}
