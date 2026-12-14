<?php
/** Gutenberg dynamic ticker block. */
namespace TickerPress\Placement;

use TickerPress\Post_Types\Ticker_Post_Type;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Block {
	public function register_hooks() { add_action( 'init', array( $this, 'register' ) ); }
	public function register() {
		$metadata = TICKERPRESS_DIR . 'blocks/ticker/block.json';
		if ( ! file_exists( $metadata ) ) { return; }
		$asset_file = TICKERPRESS_DIR . 'assets/build/blocks/index.asset.php';
		$asset = file_exists( $asset_file ) ? require $asset_file : array( 'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ), 'version' => TICKERPRESS_VERSION );
		wp_register_script( 'tickerpress-block-editor', TICKERPRESS_URL . 'assets/build/blocks/index.js', array_unique( array_merge( array( 'wp-blocks' ), $asset['dependencies'] ) ), $asset['version'], true );
		register_block_type( TICKERPRESS_DIR . 'blocks/ticker', array( 'render_callback' => array( $this, 'render' ) ) );
	}
	public function render( $attributes ) {
		$id = absint( $attributes['tickerId'] ?? 0 );
		$ticker = $id ? \tickerpress()->get_renderer()->render_ticker( $id ) : '';
		if ( '' === $ticker ) { return ''; }
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : 'class="wp-block-tickerpress-ticker"';
		return sprintf( '<div %s>%s</div>', $wrapper, $ticker );
	}
}
