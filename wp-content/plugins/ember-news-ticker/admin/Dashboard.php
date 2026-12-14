<?php
/**
 * TickerPress admin dashboard.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin;

use TickerPress\Post_Types\Ticker_Post_Type;
use TickerPress\Usage_Tracking\Tracker;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the TickerPress admin menu and routes dashboard tabs.
 */
final class Dashboard {

	/**
	 * Admin menu slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'tickerpress';

	/**
	 * Dashboard screen hook suffix.
	 *
	 * @var string|null
	 */
	private $hook_suffix = null;

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'parent_file', array( $this, 'highlight_menu' ) );
		add_filter( 'plugin_action_links_' . TICKERPRESS_BASE, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Adds settings and upgrade links on the Plugins screen.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Updated plugin action links.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_url = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' );
		array_unshift( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'ember-news-ticker' ) . '</a>' );

		if ( ! apply_filters( 'tickerpress_editor_pro_active', false ) ) {
			$upgrade_url = $this->get_upgrade_url( 'plugins-screen' );
			$links['upgrade'] = '<a href="' . esc_url( $upgrade_url ) . '" target="_blank" rel="noopener noreferrer" style="color: #008a20; font-weight: 600;">' . esc_html__( 'Upgrade to Pro', 'ember-news-ticker' ) . '</a>';
		}

		return $links;
	}

	/**
	 * Registers the dashboard and upgrade links in the TickerPress menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->hook_suffix = add_menu_page(
			__( 'Ember News Ticker', 'ember-news-ticker' ),
			__( 'Ember Ticker', 'ember-news-ticker' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-megaphone',
			58
		);

		// Reuse the parent slug so WordPress does not add a duplicate dashboard link.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Ember News Ticker', 'ember-news-ticker' ),
			esc_html__( 'Dashboard', 'ember-news-ticker' ),
			'edit_posts',
			self::MENU_SLUG
		);

		if ( apply_filters( 'tickerpress_editor_pro_active', false ) ) {
			return;
		}

		$upgrade_label = esc_html__( 'Upgrade to Pro', 'ember-news-ticker' );
		$upgrade_menu  = add_submenu_page(
			self::MENU_SLUG,
			$upgrade_label,
			$upgrade_label,
			'edit_posts',
			esc_url( $this->get_upgrade_url( 'admin-menu' ) )
		);

		if ( false !== $upgrade_menu ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_upgrade_menu_assets' ) );
		}
	}

	/**
	 * Styles the upgrade item and opens the pricing link in a new tab.
	 *
	 * @return void
	 */
	public function enqueue_upgrade_menu_assets() {
		// The admin color scheme can load after the menu stylesheet.
		$selector = '#adminmenu #toplevel_page_tickerpress .wp-submenu a[href$="utm_content=admin-menu#pricing"]';

		wp_add_inline_style(
			'admin-menu',
			"$selector {
				margin: 4px 8px;
				border-radius: 3px;
				background: #008a20;
				color: #fff;
				font-weight: 600;
			}
			$selector:hover,
			$selector:focus {
				background: #007017;
				box-shadow: none;
			}
			$selector:focus-visible {
				outline: 2px solid currentColor;
				outline-offset: -3px;
			}"
		);

		wp_add_inline_script(
			'common',
			'document.addEventListener( "DOMContentLoaded", function () {
				const link = document.querySelector( ' . wp_json_encode( $selector ) . ' );
				if ( link ) {
					link.target = "_blank";
					link.rel = "noopener noreferrer";
				}
			} );'
		);
	}

	/**
	 * Gets the Ember News Ticker pricing URL for an upgrade link.
	 *
	 * @param string $source Link placement for campaign attribution.
	 * @return string
	 */
	private function get_upgrade_url( $source ) {
		return add_query_arg(
			array(
				'utm_source'   => 'ember-news-ticker',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'pro-upgrade',
				'utm_content'  => $source,
			),
			'https://emberwp.com/plugins/ember-news-ticker/#pricing'
		);
	}

	/**
	 * Enqueues the React dashboard on its admin screen.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( $this->hook_suffix !== $hook_suffix ) {
			return;
		}

		$asset_path = TICKERPRESS_DIR . 'assets/build/dashboard.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_style(
			'tickerpress-dashboard',
			TICKERPRESS_URL . 'assets/build/dashboard.css',
			array( 'wp-components' ),
			$asset['version']
		);

		wp_enqueue_script(
			'tickerpress-dashboard',
			TICKERPRESS_URL . 'assets/build/dashboard.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_localize_script(
			'tickerpress-dashboard',
			'tickerpressDashboard',
			array(
				'initialTab'    => $this->get_active_tab(),
				'initialPage'   => $this->get_current_page(),
				'newTickerUrl'  => admin_url( 'post-new.php?post_type=' . Ticker_Post_Type::POST_TYPE ),
				'dashboardUrl'  => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
				'restPath'      => '/tickerpress/v1/tickers',
				'settingsPath'  => '/tickerpress/v1/settings/clear-cache',
				'canClearCache' => current_user_can( 'manage_options' ),
				'newsletter'    => REST\Newsletter_Controller::editor_config(),
				'usageTracking' => array(
					'path'      => '/tickerpress/v1/settings/usage-tracking',
					'enabled'   => Tracker::is_enabled(),
					'lastSent'  => (int) get_option( Tracker::OPTION_LAST_SENT, 0 ),
					'paused'    => Tracker::is_paused(),
					'canManage' => current_user_can( 'manage_options' ) && ( ! is_multisite() || is_main_site() ),
				),
				'proAvailable'  => (bool) apply_filters( 'tickerpress_editor_pro_available', false ),
				'proActive'     => (bool) apply_filters( 'tickerpress_editor_pro_active', false ),
			)
		);

		wp_set_script_translations( 'tickerpress-dashboard', 'ember-news-ticker', TICKERPRESS_DIR . 'languages' );
	}

	/**
	 * Renders the React dashboard mount point.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage tickers.', 'ember-news-ticker' ) );
		}

		?>
		<hr class="wp-header-end">
		<div id="tickerpress-dashboard-root">
			<p><?php esc_html_e( 'Loading Ember News Ticker…', 'ember-news-ticker' ); ?></p>
			<noscript><?php esc_html_e( 'Ember News Ticker requires JavaScript to display this dashboard.', 'ember-news-ticker' ); ?></noscript>
		</div>
		<?php
	}

	/**
	 * Keeps the TickerPress menu highlighted on ticker edit screens.
	 *
	 * @param string $parent_file Current parent menu file.
	 * @return string
	 */
	public function highlight_menu( $parent_file ) {
		$screen = get_current_screen();

		if ( $screen && Ticker_Post_Type::POST_TYPE === $screen->post_type ) {
			return self::MENU_SLUG;
		}

		return $parent_file;
	}

	/**
	 * Gets the requested dashboard tab, defaulting to Tickers.
	 *
	 * @return string
	 */
	private function get_active_tab() {
		$requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'tickers'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation value.

		return in_array( $requested_tab, array( 'tickers', 'settings', 'free-vs-pro' ), true ) ? $requested_tab : 'tickers';
	}

	/**
	 * Gets the requested ticker-list page.
	 *
	 * @return int
	 */
	private function get_current_page() {
		return isset( $_GET['tickerpress_page'] ) ? max( 1, absint( $_GET['tickerpress_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination value.
	}
}
