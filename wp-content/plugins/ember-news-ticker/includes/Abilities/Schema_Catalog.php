<?php
/**
 * Generated schema catalogue for ticker agents.
 *
 * @package TickerPress
 */

namespace TickerPress\Abilities;

use TickerPress\Data\Content_Options;
use TickerPress\Data\Schema;
use TickerPress\Data\Sanitizer;
use TickerPress\Data\Ticker_Service;
use TickerPress\Extras\Configuration as Extras_Configuration;
use TickerPress\Icons\Label_Icon_Registry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the discover-schema payload and the input schemas for ticker writes.
 *
 * Every key and enum comes from `Schema::defaults()`, `Sanitizer`, the live
 * component registry or `Label_Icon_Registry`. There is no second vocabulary
 * to drift, and the values an agent sees are the values the server enforces.
 */
final class Schema_Catalog {

	/**
	 * Settings groups that carry scalar or list options.
	 *
	 * @var array<int,string>
	 */
	const SETTINGS_GROUPS = array( 'content', 'design', 'animation', 'placement' );

	/**
	 * Bundled preset definitions, cached for the request.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $presets = null;

	/**
	 * Shared ticker service.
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
	 * Registers the discover-schema ability.
	 *
	 * @return bool
	 */
	public function register() {
		return Ability::register(
			'ember-news-ticker/discover-schema',
			array(
				'label'               => __( 'Discover ticker schema', 'ember-news-ticker' ),
				'description'         => __( 'Return the complete schema for Ember News Ticker / TickerPress tickers: news ticker, announcement bar, breaking-news strip and promotional bar settings. Lists every available component type with its default settings, every allowed value for content, design, animation and placement options, the display-condition vocabulary, the bundled preset ids, and the public post types and taxonomies you can reference. Call this first, before create-ticker or update-ticker; every key you may send is defined here.', 'ember-news-ticker' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				'output_schema'       => self::output_schema(),
				'execute_callback'    => function ( $input = array() ) {
					return $this->payload();
				},
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => array( 'annotations' => Ability::READ ),
			)
		);
	}

	/**
	 * Builds the discover-schema payload.
	 *
	 * @return array<string,mixed>
	 */
	public function payload() {
		$conditions = Sanitizer::condition_constraints();
		$content    = Sanitizer::group_constraints( 'content' );
		$settings   = array();

		foreach ( self::SETTINGS_GROUPS as $group ) {
			$settings[ $group ] = self::settings_properties( $group );
		}

		$payload = array(
			'plugin'           => array(
				'name'    => __( 'Ember News Ticker', 'ember-news-ticker' ),
				'version' => defined( 'TICKERPRESS_VERSION' ) ? TICKERPRESS_VERSION : '',
			),
			'schemaVersion'    => Schema::VERSION,
			'components'       => $this->components(),
			'extras'           => Extras_Configuration::catalogue(),
			'settings'         => $settings,
			'conditions'       => $conditions,
			'labelIcons'       => array_keys( Label_Icon_Registry::all() ),
			'deviceTargets'    => $conditions['deviceTargets'],
			'refreshIntervals' => $content['refreshIntervals'],
			'presets'          => self::presets(),
			'postTypes'        => self::post_types(),
			'taxonomies'       => self::taxonomies(),
		);

		/**
		 * Filters the discover-schema payload.
		 *
		 * Add-ons use this to describe their own vocabulary without Free
		 * knowing the add-on exists.
		 *
		 * @since 0.1.0
		 * @param array<string,mixed> $payload Discover-schema payload.
		 * @param Ticker_Service      $service Shared ticker service.
		 */
		return apply_filters( 'tickerpress_discover_schema', $payload, $this->service );
	}

	/**
	 * Returns the component catalogue: registered types first, then known IDs
	 * whose add-on is inactive so saved data can round-trip safely.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function components() {
		$registry   = \tickerpress()->get_component_registry();
		$registered = $registry->all();
		$components = array();

		foreach ( $registered as $id => $component ) {
			$components[] = array(
				'id'        => $id,
				'label'     => (string) $component->get_label(),
				'available' => true,
				'defaults'  => $component->get_defaults(),
			);
		}

		foreach ( Schema::component_defaults() as $id => $defaults ) {
			if ( isset( $registered[ $id ] ) ) {
				continue;
			}

			$components[] = array(
				'id'        => $id,
				'label'     => self::id_label( $id ),
				'available' => false,
				'defaults'  => $defaults,
			);
		}

		return $components;
	}

	/**
	 * Returns selectable public post types as id/label pairs.
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function post_types() {
		$items = array();

		foreach ( Content_Options::post_types() as $post_type ) {
			$items[] = array(
				'id'    => $post_type->name,
				'label' => $post_type->labels->name,
			);
		}

		return $items;
	}

	/**
	 * Returns the public taxonomies attached to each selectable post type.
	 *
	 * @return array<string,array<int,array<string,string>>>
	 */
	private static function taxonomies() {
		$taxonomies = array();

		foreach ( Content_Options::post_types() as $post_type ) {
			$items = array();

			foreach ( Content_Options::taxonomies( $post_type->name ) as $taxonomy ) {
				$items[] = array(
					'id'    => $taxonomy->name,
					'label' => $taxonomy->labels->name,
				);
			}

			$taxonomies[ $post_type->name ] = $items;
		}

		return $taxonomies;
	}

	/**
	 * Returns the bundled preset definitions.
	 *
	 * Names and descriptions are the raw English strings from the JSON files;
	 * the editor translates them through `getPresetText()`.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function presets() {
		if ( null !== self::$presets ) {
			return self::$presets;
		}

		self::$presets = array();
		$files         = glob( TICKERPRESS_DIR . 'assets/src/admin/presets/*.json' );

		if ( ! is_array( $files ) ) {
			return self::$presets;
		}

		sort( $files );

		foreach ( $files as $file ) {
			$contents = file_get_contents( $file );
			$preset   = is_string( $contents ) ? json_decode( $contents, true ) : null;

			if ( ! is_array( $preset ) ) {
				continue;
			}
			if ( ! isset( $preset['schemaVersion'] ) || 1 !== $preset['schemaVersion'] ) {
				continue;
			}
			if ( ! isset( $preset['id'] ) || ! is_string( $preset['id'] ) || ! preg_match( '/^[a-z][a-z0-9-]{0,63}$/', $preset['id'] ) ) {
				continue;
			}
			if ( ! isset( $preset['content'] ) || ! is_array( $preset['content'] ) ) {
				continue;
			}

			$types = array();
			$valid = true;

			foreach ( $preset['content'] as $component ) {
				if ( ! is_array( $component ) || ! isset( $component['type'] ) || ! is_string( $component['type'] ) || ! isset( $component['enabled'] ) || ! is_bool( $component['enabled'] ) ) {
					$valid = false;
					break;
				}

				$types[] = $component['type'];
			}

			if ( ! $valid ) {
				continue;
			}

			foreach ( self::$presets as $existing ) {
				if ( $existing['id'] === $preset['id'] ) {
					continue 2;
				}
			}

			$required = array();

			if ( isset( $preset['requiredFeatures'] ) && is_array( $preset['requiredFeatures'] ) ) {
				foreach ( $preset['requiredFeatures'] as $feature ) {
					if ( is_string( $feature ) && preg_match( '/^[a-z][a-zA-Z0-9]{0,31}$/', $feature ) ) {
						$required[] = $feature;
					}
				}
			}

			self::$presets[] = array(
				'id'               => $preset['id'],
				'name'             => isset( $preset['name'] ) && is_string( $preset['name'] ) ? $preset['name'] : $preset['id'],
				'description'      => isset( $preset['description'] ) && is_string( $preset['description'] ) ? $preset['description'] : '',
				'components'       => $types,
				'requiredFeatures' => $required,
			);
		}

		return self::$presets;
	}

	/**
	 * Builds the JSON schema for one configuration group.
	 *
	 * `additionalProperties` is false because the sanitizer retains
	 * unrecognised group keys as extension data; the schema is what turns a
	 * misspelled option into an immediate error instead of a stored no-op.
	 *
	 * @param string $group Group name.
	 * @return array<string,mixed>
	 */
	public static function settings_schema( $group ) {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => self::settings_properties( $group ),
		);
	}

	/**
	 * Builds the property map for one configuration group.
	 *
	 * @param string $group Group name.
	 * @return array<string,array<string,mixed>>
	 */
	public static function settings_properties( $group ) {
		$defaults    = Schema::defaults();
		$constraints = Sanitizer::group_constraints( $group );
		$properties  = array();

		if ( ! isset( $defaults[ $group ] ) || ! is_array( $defaults[ $group ] ) ) {
			return $properties;
		}

		foreach ( $defaults[ $group ] as $key => $default ) {
			$property = array(
				'type'    => self::json_type( $default ),
				'default' => $default,
			);

			if ( isset( $constraints['enums'][ $key ] ) && ! empty( $constraints['enums'][ $key ] ) ) {
				$property['enum'] = array_values( $constraints['enums'][ $key ] );
			} elseif ( in_array( $key, $constraints['colors'], true ) ) {
				$property['pattern'] = '' === $default ? '^(?:#([A-Fa-f0-9]{3}){1,2})?$' : '^#([A-Fa-f0-9]{3}){1,2}$';
			} elseif ( isset( $constraints['numbers'][ $key ] ) ) {
				$bounds              = $constraints['numbers'][ $key ];
				$property['minimum'] = (int) $bounds[0];
				$property['maximum'] = (int) $bounds[1];

				if ( 'minHeight' === $key ) {
					$property['multipleOf'] = 4;
				}
			} elseif ( 'refreshInterval' === $key && 'content' === $group ) {
				$property['enum'] = array_values( $constraints['refreshIntervals'] );
			} elseif ( in_array( $key, array( 'deviceTargets', 'scheduleDays' ), true ) ) {
				$property['items'] = array(
					'type' => 'string',
					'enum' => array_values( Sanitizer::condition_constraints()[ $key ] ),
				);
			} elseif ( in_array( $key, array( 'scheduleStart', 'scheduleEnd' ), true ) ) {
				$property['pattern'] = '^(?:[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2})?$';
			}

			$properties[ $key ] = $property;
		}

		return $properties;
	}

	/**
	 * Builds the JSON schema for a create/update configuration object.
	 *
	 * `schemaVersion` and `enabled` are accepted so the object returned by
	 * get-ticker can be sent straight back without stripping fields.
	 *
	 * @return array<string,mixed>
	 */
	public static function configuration_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'schemaVersion'     => array(
					'type' => 'integer',
					'enum' => array( Schema::VERSION ),
				),
				'enabled'           => array( 'type' => 'boolean' ),
				'components'        => self::components_schema(),
				'extras'            => self::extras_schema(),
				'displayConditions' => self::conditions_schema(),
				'content'           => self::settings_schema( 'content' ),
				'design'            => self::settings_schema( 'design' ),
				'animation'         => self::settings_schema( 'animation' ),
				'placement'         => self::settings_schema( 'placement' ),
			),
		);
	}

	/**
	 * Builds the schema for Extra instances; the shared catalogue describes their fields.
	 */
	private static function extras_schema() {
		return array(
			'type'     => 'array',
			'maxItems' => count( Extras_Configuration::TYPES ),
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'type' ),
				'properties'           => array(
					'type'     => array( 'type' => 'string', 'enum' => Extras_Configuration::TYPES ),
					'enabled'  => array( 'type' => 'boolean' ),
					'settings' => array( 'type' => 'object' ),
				),
			),
		);
	}

	/**
	 * Builds the JSON schema for the ordered component instance list.
	 *
	 * The component type is a pattern, not an enum: the sanitizer retains
	 * settings for a component whose add-on is inactive, and an enum would
	 * block re-saving existing data.
	 *
	 * @return array<string,mixed>
	 */
	public static function components_schema() {
		return array(
			'type'     => 'array',
			'maxItems' => 100,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id', 'type' ),
				'properties'           => array(
					'id'       => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9_-]{1,128}$',
					),
					'type'     => array(
						'type'    => 'string',
						'pattern' => '^[a-z][a-z0-9_-]{0,63}$',
					),
					'enabled'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'settings' => array( 'type' => 'object' ),
				),
			),
		);
	}

	/**
	 * Builds the JSON schema for the ordered display condition list.
	 *
	 * @return array<string,mixed>
	 */
	public static function conditions_schema() {
		$constraints = Sanitizer::condition_constraints();

		return array(
			'type'     => 'array',
			'maxItems' => 100,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id', 'type', 'location' ),
				'properties'           => array(
					'id'                  => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9_-]+$',
					),
					'type'                => array(
						'type' => 'string',
						'enum' => array_values( $constraints['types'] ),
					),
					'location'            => array(
						'type' => 'string',
						'enum' => array_values( $constraints['locations'] ),
					),
					'generalPages'        => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => array_values( $constraints['generalPages'] ),
						),
					),
					'specificPages'       => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'contentIds' => array(
								'type'  => 'array',
								'items' => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
							),
							'terms'      => array(
								'type'  => 'array',
								'items' => array(
									'type'                 => 'object',
									'additionalProperties' => false,
									'properties'           => array(
										'taxonomy' => array( 'type' => 'string' ),
										'ids'      => array(
											'type'  => 'array',
											'items' => array( 'type' => 'integer' ),
										),
										'match'    => array(
											'type' => 'string',
											'enum' => array_values( $constraints['termMatches'] ),
										),
									),
								),
							),
						),
					),
					'legacySpecificPages' => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Returns the discover-schema output schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function output_schema() {
		$id_label = array(
			'type'                 => 'object',
			'required'             => array( 'id', 'label' ),
			'properties'           => array(
				'id'    => array( 'type' => 'string' ),
				'label' => array( 'type' => 'string' ),
			),
		);

		return array(
			'type'       => 'object',
			'required'   => array( 'plugin', 'schemaVersion', 'components', 'settings', 'conditions', 'labelIcons', 'deviceTargets', 'refreshIntervals', 'presets', 'postTypes', 'taxonomies' ),
			'properties' => array(
				'plugin'           => array(
					'type'       => 'object',
					'required'   => array( 'name', 'version' ),
					'properties' => array(
						'name'    => array( 'type' => 'string' ),
						'version' => array( 'type' => 'string' ),
					),
				),
				'schemaVersion'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'components'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'required'   => array( 'id', 'label', 'available', 'defaults' ),
						'properties' => array(
							'id'        => array( 'type' => 'string' ),
							'label'     => array( 'type' => 'string' ),
							'available' => array( 'type' => 'boolean' ),
							'defaults'  => array( 'type' => 'object' ),
						),
					),
				),
				'settings'         => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'object' ),
					),
				),
				'extras'           => array( 'type' => 'object' ),
				'conditions'       => array( 'type' => 'object' ),
				'labelIcons'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'deviceTargets'    => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'refreshIntervals' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'presets'          => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'required'   => array( 'id', 'name', 'description', 'components', 'requiredFeatures' ),
						'properties' => array(
							'id'               => array( 'type' => 'string' ),
							'name'             => array( 'type' => 'string' ),
							'description'      => array( 'type' => 'string' ),
							'components'       => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'requiredFeatures' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
						),
					),
				),
				'postTypes'        => array(
					'type'  => 'array',
					'items' => $id_label,
				),
				'taxonomies'       => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'  => 'array',
						'items' => $id_label,
					),
				),
			),
		);
	}

	/**
	 * Infers a JSON schema type from a default value.
	 *
	 * @param mixed $value Default value.
	 * @return string
	 */
	private static function json_type( $value ) {
		if ( is_bool( $value ) ) {
			return 'boolean';
		}
		if ( is_int( $value ) ) {
			return 'integer';
		}
		if ( is_float( $value ) ) {
			return 'number';
		}
		if ( is_array( $value ) ) {
			return 'array';
		}
		if ( null === $value ) {
			return 'null';
		}

		return 'string';
	}

	/**
	 * Builds a readable label for a component whose add-on is inactive.
	 *
	 * @param string $id Stable component type ID.
	 * @return string
	 */
	private static function id_label( $id ) {
		$label = ucwords( str_replace( array( '-', '_' ), ' ', $id ) );

		return '' !== $label ? $label : $id;
	}
}
