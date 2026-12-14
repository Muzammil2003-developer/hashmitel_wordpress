<?php
/**
 * Versioned migrations for saved ticker configurations.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upgrades stored configurations to the current schema version.
 */
final class Migrator {

	/**
	 * Migrates one configuration to the current schema version.
	 *
	 * Unversioned configurations are treated as the editor's original flat
	 * prototype shape and upgraded through explicit versioned migrations.
	 * Unknown component settings and root extension data are retained.
	 *
	 * @param mixed $configuration Stored configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function migrate( $configuration ) {
		if ( ! is_array( $configuration ) ) {
			return new WP_Error(
				'tickerpress_invalid_configuration',
				__( 'Ticker configuration must be an object.', 'ember-news-ticker' ),
				array( 'status' => 400 )
			);
		}

		$version = isset( $configuration['schemaVersion'] ) ? $configuration['schemaVersion'] : 0;
		if ( ! is_numeric( $version ) || (float) $version !== (float) (int) $version || (int) $version < 0 || (int) $version > Schema::VERSION ) {
			return new WP_Error(
				'tickerpress_unsupported_schema_version',
				__( 'Ticker configuration version is not supported.', 'ember-news-ticker' ),
				array( 'status' => 400 )
			);
		}

		$version     = (int) $version;
		$migrations  = array(
			0 => array( self::class, 'migrate_0_to_1' ),
			1 => array( self::class, 'migrate_1_to_2' ),
		);

		while ( $version < Schema::VERSION ) {
			if ( ! isset( $migrations[ $version ] ) ) {
				return new WP_Error(
					'tickerpress_missing_schema_migration',
					sprintf(
						/* translators: %d: Configuration schema version. */
						__( 'No migration is available for ticker configuration version %d.', 'ember-news-ticker' ),
						$version
					),
					array( 'status' => 500 )
				);
			}

			$configuration = call_user_func( $migrations[ $version ], $configuration );
			if ( is_wp_error( $configuration ) ) {
				return $configuration;
			}
			++$version;
		}

		return $configuration;
	}

	/**
	 * Converts the original flat editor configuration into grouped schema v1.
	 *
	 * @param array<string,mixed> $legacy Legacy configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function migrate_0_to_1( $legacy ) {
		$defaults = Schema::defaults();
		$flat_defaults = array_merge(
			$defaults['content'],
			$defaults['design'],
			$defaults['animation'],
			$defaults['placement'],
			array( 'displayConditions' => $defaults['displayConditions'] )
		);
		$known = array_fill_keys( array_keys( $flat_defaults ), true );
		$groups = array(
			'content'   => array_keys( $defaults['content'] ),
			'design'    => array_keys( $defaults['design'] ),
			'animation' => array_keys( $defaults['animation'] ),
			'placement' => array_keys( $defaults['placement'] ),
		);

		foreach ( $groups as $group => $keys ) {
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $legacy ) ) {
					$defaults[ $group ][ $key ] = $legacy[ $key ];
				}
			}
		}

		if ( isset( $legacy['displayConditions'] ) ) {
			$defaults['displayConditions'] = $legacy['displayConditions'];
		}
		$defaults['schemaVersion'] = 1;
		$defaults['enabled']       = isset( $legacy['enabled'] ) ? $legacy['enabled'] : true;

		$components = isset( $legacy['components'] ) ? $legacy['components'] : ( isset( $legacy['items'] ) ? $legacy['items'] : array() );
		if ( ! is_array( $components ) ) {
			return new WP_Error(
				'tickerpress_invalid_legacy_components',
				__( 'Legacy ticker components must be a list.', 'ember-news-ticker' ),
				array( 'status' => 400 )
			);
		}

		$defaults['components'] = array();
		foreach ( array_values( $components ) as $index => $component ) {
			if ( ! is_array( $component ) || empty( $component['type'] ) || ! is_string( $component['type'] ) ) {
				return new WP_Error(
					'tickerpress_invalid_legacy_component',
					__( 'A legacy ticker component is missing its type.', 'ember-news-ticker' ),
					array( 'status' => 400, 'component' => $index )
				);
			}

			$id       = isset( $component['id'] ) && is_string( $component['id'] ) && '' !== $component['id'] ? $component['id'] : 'legacy-' . ( $index + 1 );
			$settings = isset( $component['settings'] ) && is_array( $component['settings'] ) ? $component['settings'] : $component;
			unset( $settings['id'], $settings['type'], $settings['enabled'], $settings['settings'] );
			$defaults['components'][] = array(
				'id'       => $id,
				'type'     => $component['type'],
				'enabled'  => isset( $component['enabled'] ) ? $component['enabled'] : true,
				'settings' => $settings,
			);
		}

		// Keep root extension data, but do not retain the pre-v1 flat core fields.
		foreach ( $legacy as $key => $value ) {
			if ( ! isset( $known[ $key ] ) && ! in_array( $key, array( 'schemaVersion', 'items', 'components', 'enabled' ), true ) ) {
				$defaults[ $key ] = $value;
			}
		}

		return $defaults;
	}

	/**
	 * Replaces the old free-text specific-page field with structured references.
	 *
	 * @param array<string,mixed> $configuration Version 1 configuration.
	 * @return array<string,mixed>
	 */
	private static function migrate_1_to_2( $configuration ) {
		if ( ! empty( $configuration['displayConditions'] ) && is_array( $configuration['displayConditions'] ) ) {
			foreach ( $configuration['displayConditions'] as &$condition ) {
				if ( ! is_array( $condition ) ) {
					continue;
				}
				$legacy = isset( $condition['specificPages'] ) ? $condition['specificPages'] : '';
				if ( is_string( $legacy ) && '' !== trim( $legacy ) ) {
					$condition['legacySpecificPages'] = $legacy;
				}
				$condition['specificPages'] = array(
					'contentIds' => array(),
					'terms'      => array(),
				);
			}
			unset( $condition );
		}
		$configuration['schemaVersion'] = 2;
		return $configuration;
	}
}
