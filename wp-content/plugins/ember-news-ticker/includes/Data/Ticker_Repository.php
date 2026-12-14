<?php
/**
 * Central storage for ticker configuration.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the versioned configuration attached to ticker posts.
 */
final class Ticker_Repository {

	/**
	 * Private post-meta key for the complete configuration object.
	 *
	 * @var string
	 */
	const META_KEY = '_tickerpress_configuration';

	/**
	 * Returns a ticker's normalized configuration.
	 *
	 * A ticker without saved configuration receives in-memory defaults. The
	 * default is not persisted until a successful save. Older configurations are
	 * migrated and normalized on read, then written in the current format only
	 * when the next save occurs.
	 *
	 * @param int $ticker_id Ticker post ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_configuration( $ticker_id ) {
		$ticker = $this->get_ticker( $ticker_id );
		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}

		$stored = get_post_meta( $ticker->ID, self::META_KEY, true );
		if ( '' === $stored || array() === $stored || null === $stored ) {
			return Schema::defaults();
		}

		$migrated = Migrator::migrate( $stored );
		if ( is_wp_error( $migrated ) ) {
			return $migrated;
		}

		return Sanitizer::sanitize( $migrated );
	}

	/**
	 * Validates and persists a complete ticker configuration.
	 *
	 * Callers must separately save the post title and publication status through
	 * WordPress. This method checks per-post edit capability as a defense in
	 * depth; REST or classic-editor entry points must also perform nonce checks.
	 *
	 * @param int   $ticker_id    Ticker post ID.
	 * @param mixed $configuration Submitted configuration.
	 * @return array<string,mixed>|WP_Error The normalized configuration on success.
	 */
	public function save_configuration( $ticker_id, $configuration ) {
		$ticker = $this->get_ticker( $ticker_id );
		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}
		if ( ! current_user_can( 'edit_post', $ticker->ID ) ) {
			return new WP_Error(
				'tickerpress_cannot_edit_ticker',
				__( 'You are not allowed to edit this ticker.', 'ember-news-ticker' ),
				array( 'status' => 403 )
			);
		}

		$previous = $this->get_configuration( $ticker->ID );
		if ( is_wp_error( $previous ) ) {
			// Do not overwrite corrupt or newer-format data that cannot be read.
			return $previous;
		}

		$migrated = Migrator::migrate( $configuration );
		if ( is_wp_error( $migrated ) ) {
			return $migrated;
		}

		$normalized = Sanitizer::sanitize( $migrated );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		$existing = get_post_meta( $ticker->ID, self::META_KEY, true );
		$updated  = update_post_meta( $ticker->ID, self::META_KEY, wp_slash( $normalized ) );
		if ( false === $updated && $existing !== $normalized ) {
			return new WP_Error(
				'tickerpress_configuration_save_failed',
				__( 'Ticker settings could not be saved. Please try again.', 'ember-news-ticker' ),
				array( 'status' => 500 )
			);
		}

		if ( false !== $updated ) {
			/**
			 * Signals that this ticker's resolved-content cache must be invalidated.
			 *
			 * The caching service can subscribe to this action without coupling the
			 * repository to a cache implementation or caching placement decisions.
			 *
			 * @since 0.1.0
			 * @param int                  $ticker_id    Ticker post ID.
			 * @param array<string,mixed> $previous     Previous normalized config.
			 * @param array<string,mixed> $configuration New normalized config.
			 */
			do_action( 'tickerpress_invalidate_ticker_cache', $ticker->ID, $previous, $normalized );
		}

		return $normalized;
	}

	/**
	 * Persists configuration for a newly created ticker during trusted setup.
	 *
	 * Unlike the editor save path, this internal initialization path does not
	 * require a logged-in editor capability. It only writes a configuration when
	 * the ticker has no configuration yet.
	 *
	 * @param int   $ticker_id     Ticker post ID.
	 * @param mixed $configuration Initial configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	public function initialize_configuration( $ticker_id, $configuration ) {
		$ticker = $this->get_ticker( $ticker_id );
		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}

		if ( metadata_exists( 'post', $ticker->ID, self::META_KEY ) ) {
			return new WP_Error(
				'tickerpress_configuration_already_initialized',
				__( 'Ticker configuration has already been initialized.', 'ember-news-ticker' )
			);
		}

		$normalized = Sanitizer::sanitize( $configuration );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		if ( ! add_post_meta( $ticker->ID, self::META_KEY, wp_slash( $normalized ), true ) ) {
			return new WP_Error(
				'tickerpress_configuration_initialization_failed',
				__( 'Ticker configuration could not be initialized.', 'ember-news-ticker' )
			);
		}

		return $normalized;
	}

	/**
	 * Gets a valid ticker post or a structured error.
	 *
	 * @param int $ticker_id Post ID.
	 * @return \WP_Post|WP_Error
	 */
	private function get_ticker( $ticker_id ) {
		$ticker_id = absint( $ticker_id );
		$ticker    = $ticker_id ? get_post( $ticker_id ) : null;

		if ( ! $ticker || Ticker_Post_Type::POST_TYPE !== $ticker->post_type ) {
			return new WP_Error(
				'tickerpress_ticker_not_found',
				__( 'The requested ticker could not be found.', 'ember-news-ticker' ),
				array( 'status' => 404 )
			);
		}

		return $ticker;
	}
}
