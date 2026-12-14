<?php
/**
 * Conditional loader for public ticker assets.
 *
 * @package TickerPress
 */

namespace TickerPress\Rendering;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues built frontend files only for requests that render tickers.
 */
final class Asset_Loader {

	/**
	 * Enqueues ticker CSS and animation runtime.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$asset_file = TICKERPRESS_DIR . 'assets/build/index.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array( 'dependencies' => array(), 'version' => TICKERPRESS_VERSION );
		$version    = isset( $asset['version'] ) ? $asset['version'] : TICKERPRESS_VERSION;

		wp_enqueue_style(
			'tickerpress-frontend',
			TICKERPRESS_URL . 'assets/build/index.css',
			array(),
			$version
		);
		if ( did_action( 'wp_head' ) && ! wp_style_is( 'tickerpress-frontend', 'done' ) ) {
			wp_print_styles( array( 'tickerpress-frontend' ) );
		}
		wp_enqueue_script(
			'tickerpress-frontend',
			TICKERPRESS_URL . 'assets/build/index.js',
			isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
			$version,
			true
		);
		wp_set_script_translations( 'tickerpress-frontend', 'ember-news-ticker', TICKERPRESS_DIR . 'languages' );
	}
}
