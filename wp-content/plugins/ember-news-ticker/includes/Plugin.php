<?php
/**
 * Main plugin coordinator.
 *
 * @package TickerPress
 */

namespace TickerPress;

use TickerPress\Admin\Dashboard;
use TickerPress\Admin\Editor;
use TickerPress\Admin\Review_Notice;
use TickerPress\Admin\REST\Content_Controller;
use TickerPress\Admin\REST\Preview_Controller;
use TickerPress\Admin\REST\Import_Export_Controller;
use TickerPress\Admin\REST\Settings_Controller;
use TickerPress\Admin\REST\Usage_Tracking_Controller;
use TickerPress\Admin\REST\Public_Items_Controller;
use TickerPress\Admin\REST\Tickers_Controller;
use TickerPress\Components\Html_Component;
use TickerPress\Components\Posts_Component;
use TickerPress\Components\Registry as Component_Registry;
use TickerPress\Components\Shortcode_Component;
use TickerPress\Components\Simple_Component;
use TickerPress\Components\Wysiwyg_Component;
use TickerPress\Caching\Ticker_Cache;
use TickerPress\Caching\Invalidator;
use TickerPress\Data\Ticker_Repository;
use TickerPress\Data\Ticker_Service;
use TickerPress\Post_Types\Ticker_Post_Type;
use TickerPress\Placement\Shortcode as Shortcode_Placement;
use TickerPress\Placement\Automatic_Placement;
use TickerPress\Placement\Placement_Usage;
use TickerPress\Placement\Block;
use TickerPress\Placement\Elementor_Widget;
use TickerPress\Rendering\Renderer;
use TickerPress\Usage_Tracking\Tracker;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates TickerPress services and WordPress hooks.
 */
final class Plugin {

	/**
	 * The single plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether the plugin has registered its hooks.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Ticker post type service.
	 *
	 * @var Ticker_Post_Type
	 */
	private $post_type;

	/**
	 * Shared ticker configuration repository.
	 *
	 * @var Ticker_Repository
	 */
	private $ticker_repository;

	/**
	 * Shared ticker operations used by REST and abilities.
	 *
	 * @var Ticker_Service
	 */
	private $ticker_service;

	/**
	 * Shared Free/Pro component registry.
	 *
	 * @var Component_Registry
	 */
	private $component_registry;

	/**
	 * Shared renderer for all placement adapters.
	 *
	 * @var Renderer
	 */
	private $renderer;
	private $ticker_cache;

	/**
	 * Returns the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {
		$this->post_type         = new Ticker_Post_Type();
		$this->ticker_repository = new Ticker_Repository();
		$this->ticker_service    = new Ticker_Service( $this->ticker_repository );
		$this->component_registry = new Component_Registry();
		$this->renderer = new Renderer();
		$this->ticker_cache = new Ticker_Cache();
	}

	/**
	 * Returns the repository shared by admin, rendering, and integrations.
	 *
	 * @return Ticker_Repository
	 */
	public function get_ticker_repository() {
		return $this->ticker_repository;
	}

	/**
	 * Returns the shared ticker operations used by REST and abilities.
	 *
	 * @return Ticker_Service
	 */
	public function get_ticker_service() {
		return $this->ticker_service;
	}

	/**
	 * Returns the Free-owned component registration API.
	 *
	 * Pro and third-party integrations must use this registry rather than
	 * reading or modifying internal component storage.
	 *
	 * @return Component_Registry
	 */
	public function get_component_registry() {
		return $this->component_registry;
	}

	/**
	 * Returns the shared renderer.
	 *
	 * @return Renderer
	 */
	public function get_renderer() {
		return $this->renderer;
	}

	public function get_ticker_cache() { return $this->ticker_cache; }

	/**
	 * Registers plugin services.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;
		( new Invalidator() )->register_hooks();
		( new Tracker() )->register_hooks();

		add_action(
			'init',
			function () {
				$this->register_core_components();
				do_action( 'tickerpress_loaded', $this );
			},
			1
		);
		$this->post_type->register_hooks();

		$shortcode = new Shortcode_Placement();
		$shortcode->register_hooks();
		( new Automatic_Placement() )->register_hooks();
		( new Block() )->register_hooks();
		( new Elementor_Widget() )->register_hooks();

		if ( is_admin() ) {
			$dashboard = new Dashboard();
			$dashboard->register_hooks();

			$editor = new Editor();
			$editor->register_hooks();

			$review_notice = new Review_Notice( new Placement_Usage() );
			$review_notice->register_hooks();
		}

		$tickers_controller = new Tickers_Controller( $this->ticker_service );
		$tickers_controller->register_hooks();

		$content_controller = new Content_Controller();
		$content_controller->register_hooks();

		$preview_controller = new Preview_Controller( $this->ticker_service );
		$preview_controller->register_hooks();
		$import_export_controller = new Import_Export_Controller();
		$import_export_controller->register_hooks();
		( new Settings_Controller() )->register_hooks();
		add_action( 'rest_api_init', array( new Admin\REST\Newsletter_Controller(), 'register_routes' ) );
		add_action( 'rest_api_init', array( new Newsletter\Signup(), 'register_routes' ) );
		( new Usage_Tracking_Controller() )->register_hooks();
		( new Public_Items_Controller() )->register_hooks();

		if ( function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' ) ) {
			( new Abilities\Bootstrap( $this->ticker_service ) )->register_hooks();
		}
	}

	/**
	 * Registers the components that ship with Free before add-ons load.
	 *
	 * @return void
	 */
	private function register_core_components() {
		foreach ( array( new Simple_Component(), new Html_Component(), new Wysiwyg_Component(), new Posts_Component(), new Shortcode_Component() ) as $component ) {
			$this->component_registry->register( $component );
		}
	}

	/**
	 * Runs activation tasks.
	 *
	 * @return void
	 */
	public function activate() {
		$this->post_type->register();
		( new Activation( $this->ticker_repository ) )->run();
	}
}
