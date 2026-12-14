<?php
/**
 * Shared contract implemented by every ticker content component.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines the version 1 PHP component extension contract.
 *
 * A component owns its stable type ID, defaults, setting validation, and
 * resolution. Resolvers return ordered Rendering\Item instances and must
 * return an empty array when they have no usable content.
 */
interface Component {

	/**
	 * Gets the component's stable, lowercase type ID.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Gets the translated component label.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Gets default component settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_defaults();

	/**
	 * Validates and sanitizes component settings.
	 *
	 * The registry supplies settings merged over `get_defaults()`.
	 *
	 * @param array<string,mixed> $settings Settings to validate.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function sanitize_settings( $settings );

	/**
	 * Resolves this component into normalized ticker items.
	 *
	 * Return items in the source's display order. Do not sort or merge results
	 * from another component; the registry preserves configured component order.
	 *
	 * @param array<string,mixed> $settings Sanitized settings.
	 * @param array<string,mixed> $context  Ticker and request context.
	 * @return array<int,\TickerPress\Rendering\Item>|\WP_Error
	 */
	public function resolve( $settings, $context = array() );
}
