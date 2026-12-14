<?php
/**
 * Plugin Name: Ember News Ticker & Scrolling Text
 * Plugin URI:  https://emberwp.com/plugins/ember-news-ticker/
 * Description: Create and display customizable news tickers, announcements, and promotional bars.
 * Version:     1.3.0
 * Author:      EmberWP
 * Author URI:  https://emberwp.com/
 * Requires at least: 5.5
 * Requires PHP: 7.4
 * License:     GPLv3
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: ember-news-ticker
 *
 * @package TickerPress
 * @since 0.1.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// TickerPress constants.
define( 'TICKERPRESS_VERSION', '1.3.0' );
define( 'TICKERPRESS_FILE', __FILE__ );
define( 'TICKERPRESS_BASE', plugin_basename( TICKERPRESS_FILE ) );
define( 'TICKERPRESS_DIR', trailingslashit( plugin_dir_path( TICKERPRESS_FILE ) ) );
define( 'TICKERPRESS_URL', trailingslashit( plugin_dir_url( TICKERPRESS_FILE ) ) );

// Load Composer dependencies when they are introduced.
if ( file_exists( TICKERPRESS_DIR . 'vendor/autoload.php' ) ) {
	require_once TICKERPRESS_DIR . 'vendor/autoload.php';
}

// Register the bundled version before Action Scheduler selects the shared copy.
if ( version_compare( get_bloginfo( 'version' ), '6.9', '>=' ) && ! is_a( $GLOBALS['wpdb'], 'WP_SQLite_DB' ) ) {
	require_once TICKERPRESS_DIR . 'libraries/action-scheduler/action-scheduler.php';
}

require_once TICKERPRESS_DIR . 'includes/Post_Types/Ticker_Post_Type.php';
require_once TICKERPRESS_DIR . 'includes/Icons/Label_Icon_Registry.php';
require_once TICKERPRESS_DIR . 'includes/Data/Schema.php';
require_once TICKERPRESS_DIR . 'includes/Data/Sanitizer.php';
require_once TICKERPRESS_DIR . 'includes/Data/Migrator.php';
require_once TICKERPRESS_DIR . 'includes/Data/Ticker_Repository.php';
require_once TICKERPRESS_DIR . 'includes/Data/Content_Options.php';
require_once TICKERPRESS_DIR . 'includes/Data/Ticker_Service.php';
require_once TICKERPRESS_DIR . 'includes/Rendering/Item.php';
require_once TICKERPRESS_DIR . 'includes/Rendering/Asset_Loader.php';
require_once TICKERPRESS_DIR . 'includes/Rendering/Renderer.php';
require_once TICKERPRESS_DIR . 'includes/Extras/Configuration.php';
require_once TICKERPRESS_DIR . 'includes/Extras/Renderer.php';
require_once TICKERPRESS_DIR . 'includes/Newsletter/Connections.php';
require_once TICKERPRESS_DIR . 'includes/Newsletter/Signup.php';
require_once TICKERPRESS_DIR . 'admin/REST/Newsletter_Controller.php';
require_once TICKERPRESS_DIR . 'includes/Caching/Ticker_Cache.php';
require_once TICKERPRESS_DIR . 'includes/Caching/Invalidator.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Shortcode.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Conditions.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Automatic_Placement.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Placement_Usage.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Block.php';
require_once TICKERPRESS_DIR . 'includes/Placement/Elementor_Widget.php';
require_once TICKERPRESS_DIR . 'includes/Import_Export/Exporter.php';
require_once TICKERPRESS_DIR . 'includes/Import_Export/Importer.php';
require_once TICKERPRESS_DIR . 'includes/Activation.php';
require_once TICKERPRESS_DIR . 'includes/Usage_Tracking/Client.php';
require_once TICKERPRESS_DIR . 'includes/Usage_Tracking/Data_Collector.php';
require_once TICKERPRESS_DIR . 'includes/Usage_Tracking/Tracker.php';
require_once TICKERPRESS_DIR . 'includes/Components/Component.php';
require_once TICKERPRESS_DIR . 'includes/Components/Registry.php';
require_once TICKERPRESS_DIR . 'includes/Components/Component_Settings.php';
require_once TICKERPRESS_DIR . 'includes/Components/Simple_Component.php';
require_once TICKERPRESS_DIR . 'includes/Components/Html_Component.php';
require_once TICKERPRESS_DIR . 'includes/Components/Wysiwyg_Component.php';
require_once TICKERPRESS_DIR . 'includes/Components/Posts_Component.php';
require_once TICKERPRESS_DIR . 'includes/Components/Shortcode_Component.php';
require_once TICKERPRESS_DIR . 'admin/REST/Tickers_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Content_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Preview_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Import_Export_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Settings_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Usage_Tracking_Controller.php';
require_once TICKERPRESS_DIR . 'admin/REST/Public_Items_Controller.php';
require_once TICKERPRESS_DIR . 'admin/Dashboard.php';
require_once TICKERPRESS_DIR . 'admin/Review_Notice.php';
require_once TICKERPRESS_DIR . 'admin/Editor.php';
require_once TICKERPRESS_DIR . 'includes/Abilities/Ability.php';
require_once TICKERPRESS_DIR . 'includes/Abilities/Schema_Catalog.php';
require_once TICKERPRESS_DIR . 'includes/Abilities/Ticker_Abilities.php';
require_once TICKERPRESS_DIR . 'includes/Abilities/Bootstrap.php';
require_once TICKERPRESS_DIR . 'includes/Plugin.php';

/**
 * Returns the TickerPress instance.
 *
 * @return \TickerPress\Plugin
 */
function tickerpress() {
	return \TickerPress\Plugin::instance();
}

tickerpress()->boot();

// Register lifecycle hooks.
register_activation_hook( TICKERPRESS_FILE, array( tickerpress(), 'activate' ) );
register_deactivation_hook( TICKERPRESS_FILE, array( \TickerPress\Usage_Tracking\Tracker::class, 'cancel_scheduled' ) );
