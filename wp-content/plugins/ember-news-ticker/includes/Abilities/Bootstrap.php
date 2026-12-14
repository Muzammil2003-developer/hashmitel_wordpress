<?php
/**
 * Abilities API registration hooks.
 *
 * @package TickerPress
 */

namespace TickerPress\Abilities;

use TickerPress\Data\Ticker_Service;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the ability category and Free's abilities.
 *
 * Hooks are added during plugin boot, before `init`; the abilities registry
 * itself initializes lazily after `init`. Registration is not wrapped in
 * `is_admin()` because abilities are invoked from REST, MCP and CLI requests.
 */
final class Bootstrap {

	/**
	 * Shared ticker service passed to ability definitions and add-ons.
	 *
	 * @var Ticker_Service
	 */
	private $service;

	/**
	 * @param Ticker_Service $service Shared ticker service.
	 */
	public function __construct( Ticker_Service $service ) {
		$this->service = $service;
	}

	/**
	 * Registers the Abilities API hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Registers the shared ability category.
	 *
	 * @return void
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			Ability::CATEGORY,
			array(
				'label'       => __( 'Ember News Ticker', 'ember-news-ticker' ),
				'description' => __( 'Create, update, preview and remove Ember News Ticker tickers: the scrolling announcement bars, breaking-news strips and promotional bars on this site, including their content sources, colours, animation and placement.', 'ember-news-ticker' ),
			)
		);
	}

	/**
	 * Registers Free's abilities, then lets add-ons add to the same category.
	 *
	 * @return void
	 */
	public function register_abilities() {
		( new Schema_Catalog( $this->service ) )->register();
		( new Ticker_Abilities( $this->service ) )->register();

		/**
		 * Fires inside wp_abilities_api_init, after Free's abilities.
		 *
		 * Add-ons register abilities against the same category with
		 * `\TickerPress\Abilities\Ability::register()`.
		 *
		 * @since 0.1.0
		 * @param Ticker_Service $service Shared ticker service.
		 */
		do_action( 'tickerpress_abilities_init', $this->service );
	}
}
