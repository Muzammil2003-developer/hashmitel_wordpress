<?php
/**
 * TickerPress activation and first-install setup.
 *
 * @package TickerPress
 */

namespace TickerPress;

use TickerPress\Data\Schema;
use TickerPress\Data\Ticker_Repository;
use TickerPress\Post_Types\Ticker_Post_Type;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates initial plugin data without duplicating user-created tickers.
 */
final class Activation {

	/**
	 * Option recording that first-install ticker setup has been checked.
	 *
	 * @var string
	 */
	const STARTER_CHECKED_OPTION = 'tickerpress_starter_ticker_checked';

	/**
	 * Shared configuration repository.
	 *
	 * @var Ticker_Repository
	 */
	private $ticker_repository;

	/**
	 * @param Ticker_Repository $ticker_repository Configuration repository.
	 */
	public function __construct( Ticker_Repository $ticker_repository ) {
		$this->ticker_repository = $ticker_repository;
	}

	/**
	 * Creates one active sample ticker on a site with no ticker posts.
	 *
	 * @return void
	 */
	public function run() {
		if ( ! get_option( 'tickerpress_installed_at' ) ) {
			add_option( 'tickerpress_installed_at', time(), '', false );
		}

		if ( get_option( self::STARTER_CHECKED_OPTION ) ) {
			return;
		}

		$ticker_ids = get_posts(
			array(
				'post_type'              => Ticker_Post_Type::POST_TYPE,
				'post_status'            => array_keys( get_post_stati() ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( ! empty( $ticker_ids ) ) {
			add_option( self::STARTER_CHECKED_OPTION, 1, '', false );
			return;
		}

		$ticker_id = wp_insert_post(
			array(
				'post_type'   => Ticker_Post_Type::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => __( 'Welcome ticker', 'ember-news-ticker' ),
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $ticker_id ) ) {
			return;
		}

		$configuration               = Schema::defaults();
		$configuration['enabled']    = true;
		$configuration['components'] = Schema::sample_components();
		$saved_configuration         = $this->ticker_repository->initialize_configuration( $ticker_id, $configuration );

		if ( is_wp_error( $saved_configuration ) ) {
			wp_delete_post( $ticker_id, true );
			return;
		}

		add_option( 'tickerpress_starter_ticker_id', $ticker_id, '', false );
		add_option( self::STARTER_CHECKED_OPTION, 1, '', false );
	}
}
