<?php
/**
 * Ability registration wrapper shared by Free and compatible add-ons.
 *
 * @package TickerPress
 */

namespace TickerPress\Abilities;

use Throwable;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers abilities with stable defaults and contains callback failures.
 *
 * Everything product-specific (labels, descriptions, schemas, callbacks) stays
 * with the ability definition. This wrapper only owns the category, the
 * metadata every TickerPress ability shares, input-schema normalisation and
 * Throwable containment.
 */
final class Ability {

	/**
	 * Version of this extension contract consumed by compatible add-ons.
	 *
	 * @var int
	 */
	const API_VERSION = 1;

	/**
	 * Shared ability category slug.
	 *
	 * @var string
	 */
	const CATEGORY = 'ember-news-ticker';

	/**
	 * Annotations for an ability that only reads state.
	 *
	 * @var array<string,bool>
	 */
	const READ = array(
		'readonly'    => true,
		'destructive' => false,
		'idempotent'  => true,
	);

	/**
	 * Annotations for a repeatable additive write.
	 *
	 * @var array<string,bool>
	 */
	const WRITE = array(
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => true,
	);

	/**
	 * Annotations for a write that creates a new record each call.
	 *
	 * @var array<string,bool>
	 */
	const CREATE = array(
		'readonly'    => false,
		'destructive' => false,
		'idempotent'  => false,
	);

	/**
	 * Annotations for a repeatable destructive write.
	 *
	 * @var array<string,bool>
	 */
	const DESTRUCTIVE = array(
		'readonly'    => false,
		'destructive' => true,
		'idempotent'  => true,
	);

	/**
	 * Registers one ability in the shared category.
	 *
	 * Returns false when the Abilities API is unavailable, so add-ons can
	 * register unconditionally on older WordPress versions.
	 *
	 * @param string              $name Ability name, `namespace/verb-noun`.
	 * @param array<string,mixed> $args Ability arguments.
	 * @return bool Whether the ability was registered.
	 */
	public static function register( $name, array $args ) {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return false;
		}

		$args['category']     = self::CATEGORY;
		$args['meta']         = self::prepare_meta( $args );
		$args['input_schema'] = self::prepare_input_schema( isset( $args['input_schema'] ) && is_array( $args['input_schema'] ) ? $args['input_schema'] : array() );

		if ( isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] ) ) {
			$args['execute_callback'] = self::contain( $args['execute_callback'] );
		}

		$registered = wp_register_ability( $name, $args );

		return null !== $registered && false !== $registered && ! is_wp_error( $registered );
	}

	/**
	 * Applies the shared metadata defaults.
	 *
	 * @param array<string,mixed> $args Ability arguments.
	 * @return array<string,mixed>
	 */
	private static function prepare_meta( array $args ) {
		$meta = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();

		$meta = array_merge(
			array(
				'annotations'  => self::READ,
				'public'       => true,
				'show_in_rest' => true,
				// MCP clients discover abilities as callable tools.
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
			),
			$meta
		);

		if ( ! isset( $meta['annotations'] ) || ! is_array( $meta['annotations'] ) ) {
			$meta['annotations'] = self::READ;
		}

		return $meta;
	}

	/**
	 * Normalizes an input schema for core validation and JSON output.
	 *
	 * An empty `properties` map is removed because it serialises as `[]`, which
	 * is not an object for schema consumers. A top-level `default` is added
	 * only when nothing is required, so no-input reads validate while writes
	 * still fail loudly for a missing field.
	 *
	 * @param array<string,mixed> $schema Input schema.
	 * @return array<string,mixed>
	 */
	private static function prepare_input_schema( array $schema ) {
		if ( ! isset( $schema['type'] ) ) {
			$schema['type'] = 'object';
		}

		if ( isset( $schema['properties'] ) && array() === $schema['properties'] ) {
			unset( $schema['properties'] );
		}

		if ( empty( $schema['required'] ) ) {
			unset( $schema['required'] );
			$schema['default'] = array();
		}

		return $schema;
	}

	/**
	 * Wraps an execute callback so a crash becomes a documented error.
	 *
	 * The exception message is never returned to the caller; it is logged only
	 * when debugging is on.
	 *
	 * @param callable $callback Execute callback.
	 * @return callable
	 */
	private static function contain( $callback ) {
		return static function ( $input = null ) use ( $callback ) {
			try {
				return $callback( $input );
			} catch ( Throwable $error ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log(
						sprintf(
							'TickerPress ability callback failed: %s in %s:%d',
							$error->getMessage(),
							$error->getFile(),
							$error->getLine()
						)
					);
				}

				return new WP_Error(
					'tickerpress_ability_error',
					__( 'The ticker operation could not be completed.', 'ember-news-ticker' ),
					array( 'status' => 500 )
				);
			}
		};
	}
}
