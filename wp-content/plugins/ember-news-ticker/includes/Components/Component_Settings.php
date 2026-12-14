<?php
/**
 * Helpers for applying the canonical configuration sanitizer to components.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Data\Sanitizer;
use TickerPress\Data\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuses the saved-configuration validator for standalone component settings.
 */
final class Component_Settings {

	/**
	 * Sanitizes one component's settings using the shared schema rules.
	 *
	 * @param string              $type     Component type ID.
	 * @param array<string,mixed> $settings Settings to sanitize.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function sanitize( $type, $settings ) {
		if ( ! is_array( $settings ) ) {
			return new \WP_Error( 'tickerpress_invalid_component_settings', __( 'Component settings must be an object.', 'ember-news-ticker' ) );
		}

		$configuration             = Schema::defaults();
		$configuration['components'] = array(
			array(
				'id'       => 'component-settings',
				'type'     => $type,
				'enabled'  => true,
				'settings' => $settings,
			),
		);
		$sanitized = Sanitizer::sanitize( $configuration );
		if ( is_wp_error( $sanitized ) ) {
			return $sanitized;
		}

		return $sanitized['components'][0]['settings'];
	}
}
