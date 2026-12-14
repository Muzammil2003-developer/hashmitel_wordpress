<?php
/**
 * Validates and sanitizes saved ticker configurations.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

use TickerPress\Icons\Label_Icon_Registry;
use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes known fields and safely retains JSON-compatible extension data.
 */
final class Sanitizer {

	/**
	 * Returns the allow-lists used to validate one top-level settings group.
	 *
	 * The abilities schema catalogue reads these same tables, so the values an
	 * agent is offered can never drift from the values the server enforces.
	 *
	 * @param string $group Group name.
	 * @return array<string,mixed> {
	 *     @type array<string,array<int,string>> $enums            Allowed values per key.
	 *     @type array<int,string>               $booleans         Boolean keys.
	 *     @type array<string,array{0:int,1:int}> $numbers         Numeric keys and bounds.
	 *     @type array<int,string>               $colors           Hexadecimal colour keys.
	 *     @type array<int,int>                  $refreshIntervals Allowed refresh intervals.
	 * }
	 */
	public static function group_constraints( $group ) {
		$constraints = array(
			'enums'            => array(),
			'booleans'         => array(),
			'numbers'          => array(),
			'colors'           => array(),
			'refreshIntervals' => array(),
		);

		switch ( $group ) {
			case 'content':
				$constraints['enums']             = array(
					'labelIcon'  => array_keys( Label_Icon_Registry::all() ),
					'labelShape' => array( 'none', 'chevron', 'arrow', 'slant-down', 'pill', 'slant-up' ),
					'separator'  => array( 'none', 'dot', 'line' ),
				);
				$constraints['booleans']          = array( 'showLabel', 'hideLabelOnMobile', 'newTab', 'liveRefresh' );
				$constraints['refreshIntervals']  = array( 60, 300, 900, 1800, 3600 );
				break;
			case 'design':
				$constraints['enums']    = array(
					'navigationStyle'    => array( 'normal', 'circle', 'square' ),
					'fontSize'           => array( 'small', 'medium', 'large', 'xlarge', 'huge' ),
					'labelFontSize'      => array( 'small', 'medium', 'large', 'xlarge', 'huge' ),
					'headingFontSize'    => array( 'small', 'medium', 'large', 'xlarge' ),
					'textTransform'      => array( 'none', 'uppercase', 'lowercase', 'capitalize' ),
					'labelTextTransform' => array( 'none', 'uppercase', 'lowercase', 'capitalize' ),
					'itemGap'            => array( 'small', 'medium', 'large', 'xlarge' ),
				);
				$constraints['booleans'] = array( 'navigationEnabled', 'backgroundGradientEnabled', 'labelGradientEnabled' );
				$constraints['numbers']  = array(
					'minHeight'    => array( 32, 96 ),
					'borderRadius' => array( 0, 48 ),
					'backgroundGradientAngle' => array( 0, 360 ),
					'labelGradientAngle'      => array( 0, 360 ),
				);
				$constraints['colors']   = array(
					'backgroundColor',
					'backgroundGradientColor',
					'textColor',
					'linkColor',
					'linkHoverColor',
					'separatorColor',
					'labelBackgroundColor',
					'labelGradientColor',
					'labelTextColor',
					'navigationBackgroundColor',
					'navigationColor',
					'buttonBackgroundColor',
					'buttonTextColor',
					'buttonHoverBackgroundColor',
					'buttonHoverTextColor',
				);
				break;
			case 'animation':
				$constraints['enums'] = array(
					// Preserve saved Pro modes when the add-on is temporarily inactive.
					'animation' => array( 'continuous', 'slide', 'fade', 'reveal', 'typewriter' ),
					'direction' => array( 'left', 'right' ),
				);
				$constraints['booleans'] = array( 'pauseOnHover' );
				$constraints['numbers']  = array(
					'scrollSpeed'        => array( 10, 120 ),
					'timePerItem'        => array( 1, 15 ),
					'transitionDuration' => array( 100, 2000 ),
				);
				break;
			case 'placement':
				$constraints['enums']    = array(
					'placement'        => array( 'top', 'bottom', 'selector' ),
					'selectorPosition' => array( 'before', 'after', 'prepend', 'append' ),
					'positioning'      => array( 'fixed', 'flow' ),
					'scheduleType'     => array( 'always', 'date-range', 'days-of-week' ),
				);
				$constraints['booleans'] = array( 'automaticPlacement', 'reserveSpace', 'showCloseButton' );
				break;
		}

		return $constraints;
	}

	/**
	 * Returns the allow-lists used to validate component settings.
	 *
	 * @return array<string,mixed> Boolean keys and per-key enums.
	 */
	public static function component_constraints() {
		return array(
			'booleans' => array( 'image', 'date', 'category', 'showPrice' ),
			'enums'    => array(
				'mode'              => array( 'automatic', 'handpicked' ),
				'order'             => array( 'newest', 'oldest', 'alphabetical', 'random' ),
				'linkMode'          => array( 'none', 'whole', 'label' ),
				'productCollection' => array( 'all', 'on-sale', 'featured' ),
			),
		);
	}

	/**
	 * Returns the allow-lists used to validate display conditions.
	 *
	 * @return array<string,array<int,string>> Condition vocabulary.
	 */
	public static function condition_constraints() {
		return array(
			'types'         => array( 'include', 'exclude' ),
			'locations'     => array( 'everywhere', 'general-pages', 'specific-pages' ),
			'generalPages'  => array( 'front-page', 'blog-page', 'single-post', 'single-page', 'search', '404', 'category-archive', 'tag-archive', 'date-archive', 'author-archive' ),
			'termMatches'   => array( 'archive', 'has-term' ),
			'scheduleDays'  => array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ),
			'deviceTargets' => array( 'desktop', 'tablet', 'mobile' ),
		);
	}

	/**
	 * Sanitizes one configuration and fills in missing current defaults.
	 *
	 * Unknown component types and settings are retained as bounded JSON-safe
	 * values. This lets an unavailable extension component survive an unrelated
	 * save; the extension remains responsible for validating its own settings.
	 *
	 * @param mixed $input Submitted configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			return self::error( 'configuration', __( 'Ticker configuration must be an object.', 'ember-news-ticker' ) );
		}

		$version = isset( $input['schemaVersion'] ) ? $input['schemaVersion'] : Schema::VERSION;
		if ( ! is_numeric( $version ) || (float) $version !== (float) Schema::VERSION ) {
			return self::error( 'schemaVersion', __( 'Ticker configuration version is not supported.', 'ember-news-ticker' ) );
		}

		$defaults = Schema::defaults();
		$output   = self::sanitize_extension_values( $input );
		if ( is_wp_error( $output ) ) {
			return $output;
		}

		$output['schemaVersion'] = Schema::VERSION;
		$output['enabled']       = self::boolean( $input, 'enabled', true );
		if ( is_wp_error( $output['enabled'] ) ) {
			return $output['enabled'];
		}

		foreach ( array( 'content', 'design', 'animation', 'placement' ) as $group ) {
			$provided = isset( $input[ $group ] ) ? $input[ $group ] : array();
			if ( ! is_array( $provided ) ) {
				return self::error( $group, sprintf( /* translators: %s: Setting group. */ __( 'The %s settings must be an object.', 'ember-news-ticker' ), $group ) );
			}

			$values = self::sanitize_group( $group, $provided, $defaults[ $group ] );
			if ( is_wp_error( $values ) ) {
				return $values;
			}

			$output[ $group ] = array_merge( $provided, $values );
		}

		$conditions = isset( $input['displayConditions'] ) ? $input['displayConditions'] : $defaults['displayConditions'];
		$output['displayConditions'] = self::sanitize_conditions( $conditions );
		if ( is_wp_error( $output['displayConditions'] ) ) {
			return $output['displayConditions'];
		}

		$components = isset( $input['components'] ) ? $input['components'] : array();
		$output['components'] = self::sanitize_components( $components );
		if ( is_wp_error( $output['components'] ) ) {
			return $output['components'];
		}

		$output['extras'] = \TickerPress\Extras\Configuration::sanitize( $input['extras'] ?? $defaults['extras'] );
		if ( is_wp_error( $output['extras'] ) ) {
			return $output['extras'];
		}

		return $output;
	}

	/**
	 * Sanitizes the settings in a top-level group.
	 *
	 * @param string               $group    Group name.
	 * @param array<string,mixed>  $provided Submitted values.
	 * @param array<string,mixed>  $defaults Defaults.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function sanitize_group( $group, $provided, $defaults ) {
		$constraints = self::group_constraints( $group );
		$enums       = $constraints['enums'];
		$booleans    = $constraints['booleans'];
		$numbers     = $constraints['numbers'];
		$colors      = $constraints['colors'];
		$output      = $defaults;

		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $provided ) ) {
				continue;
			}

			$value = $provided[ $key ];
			if ( in_array( $key, $booleans, true ) ) {
				$valid = self::boolean_value( $value );
				if ( null === $valid ) {
					return self::error( $group . '.' . $key, __( 'This setting must be true or false.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $valid;
			} elseif ( isset( $enums[ $key ] ) ) {
				if ( ! is_string( $value ) || ! in_array( $value, $enums[ $key ], true ) ) {
					return self::error( $group . '.' . $key, __( 'This setting contains an unsupported value.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $value;
			} elseif ( 'refreshInterval' === $key && 'content' === $group ) {
				$intervals = array_merge( $constraints['refreshIntervals'], array_map( 'strval', $constraints['refreshIntervals'] ) );
				if ( ! in_array( $value, $intervals, true ) ) {
					return self::error( $group . '.' . $key, __( 'Choose a supported content refresh interval.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = (int) $value;
			} elseif ( isset( $numbers[ $key ] ) ) {
				$bounds = $numbers[ $key ];
				if ( ! is_numeric( $value ) || (int) $value != $value || (float) $value < $bounds[0] || (float) $value > $bounds[1] ) {
					return self::error( $group . '.' . $key, __( 'This number is outside the supported range.', 'ember-news-ticker' ) );
				}
				if ( 'minHeight' === $key && 0 !== ( (int) $value - 32 ) % 4 ) {
					return self::error( $group . '.' . $key, __( 'Minimum height must use a 4-pixel increment.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = 0 === $default % 1 ? (int) $value : (float) $value;
			} elseif ( in_array( $key, $colors, true ) ) {
				if ( '' === $default && '' === $value ) {
					continue;
				}
				$color = is_string( $value ) ? sanitize_hex_color( $value ) : false;
				if ( ! $color ) {
					return self::error( $group . '.' . $key, __( 'Enter a valid hexadecimal color.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $color;
			} elseif ( in_array( $key, array( 'deviceTargets', 'scheduleDays' ), true ) ) {
				$condition_constraints = self::condition_constraints();
				$output[ $key ]        = self::sanitize_string_list( $value, $condition_constraints[ $key ], $group . '.' . $key );
				if ( is_wp_error( $output[ $key ] ) ) {
					return $output[ $key ];
				}
			} elseif ( in_array( $key, array( 'scheduleStart', 'scheduleEnd' ), true ) ) {
				if ( ! is_string( $value ) || ! self::is_local_datetime( $value ) ) {
					return self::error( $group . '.' . $key, __( 'Enter a valid local date and time.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $value;
			} elseif ( in_array( $key, array( 'label', 'selector' ), true ) ) {
				if ( ! is_string( $value ) || strlen( $value ) > 1024 ) {
					return self::error( $group . '.' . $key, __( 'This value must be text of 1024 characters or less.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = sanitize_text_field( $value );
			} else {
				return self::error( $group . '.' . $key, __( 'This setting is not supported.', 'ember-news-ticker' ) );
			}
		}

		return $output;
	}

	/**
	 * Sanitizes component instances in display order.
	 *
	 * @param mixed $components Submitted entries.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function sanitize_components( $components ) {
		if ( ! is_array( $components ) || count( $components ) > 100 ) {
			return self::error( 'components', __( 'Components must be a list of no more than 100 items.', 'ember-news-ticker' ) );
		}

		$known_types = Schema::component_defaults();
		$seen_ids    = array();
		$output      = array();
		foreach ( array_values( $components ) as $index => $component ) {
			$path = 'components.' . $index;
			if ( ! is_array( $component ) || empty( $component['id'] ) || ! is_string( $component['id'] ) || empty( $component['type'] ) || ! is_string( $component['type'] ) ) {
				return self::error( $path, __( 'Each component needs an instance ID and a stable type ID.', 'ember-news-ticker' ) );
			}

			$id   = sanitize_key( $component['id'] );
			$type = sanitize_key( $component['type'] );
			if ( '' === $id || $id !== $component['id'] || strlen( $id ) > 128 || '' === $type || $type !== $component['type'] || strlen( $type ) > 128 || isset( $seen_ids[ $id ] ) ) {
				return self::error( $path, __( 'Component IDs must be unique and component type IDs must be valid.', 'ember-news-ticker' ) );
			}
			$seen_ids[ $id ] = true;

			$enabled = array_key_exists( 'enabled', $component ) ? self::boolean_value( $component['enabled'] ) : true;
			if ( null === $enabled ) {
				return self::error( $path . '.enabled', __( 'Component enabled state must be true or false.', 'ember-news-ticker' ) );
			}
			$settings = isset( $component['settings'] ) ? $component['settings'] : array();
			if ( ! is_array( $settings ) ) {
				return self::error( $path . '.settings', __( 'Component settings must be an object.', 'ember-news-ticker' ) );
			}

			$settings = self::sanitize_extension_values( $settings, $path . '.settings' );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			if ( isset( $known_types[ $type ] ) ) {
				$settings = self::sanitize_component_settings( $type, $settings, $known_types[ $type ], $path . '.settings' );
				if ( is_wp_error( $settings ) ) {
					return $settings;
				}
			}

			/**
			 * Validates add-on settings after Free's component validation, on saves and reads.
			 *
			 * @param array|\WP_Error $settings Sanitized component settings.
			 * @param string $type Stable component type ID.
			 */
			$settings = apply_filters( 'tickerpress_component_settings', $settings, $type );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			if ( ! is_array( $settings ) ) {
				return self::error( $path . '.settings', __( 'Component settings must be an object.', 'ember-news-ticker' ) );
			}
			$settings = self::sanitize_extension_values( $settings, $path . '.settings' );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}

			$output[] = array(
				'id'       => $id,
				'type'     => $type,
				'enabled'  => $enabled,
				'settings' => $settings,
			);
		}

		return $output;
	}

	/**
	 * Validates settings for a known component type while retaining extension keys.
	 *
	 * @param string              $type     Component type.
	 * @param array<string,mixed> $settings Settings.
	 * @param array<string,mixed> $defaults Type defaults.
	 * @param string              $path     Error path.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function sanitize_component_settings( $type, $settings, $defaults, $path ) {
		$constraints = self::component_constraints();
		$booleans    = $constraints['booleans'];
		$enums       = $constraints['enums'];
		$output      = array_merge( $defaults, $settings );

		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $settings ) ) {
				continue;
			}
			$value = $settings[ $key ];

			if ( in_array( $key, $booleans, true ) ) {
				$boolean = self::boolean_value( $value );
				if ( null === $boolean ) {
					return self::error( $path . '.' . $key, __( 'This component setting must be true or false.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $boolean;
			} elseif ( isset( $enums[ $key ] ) ) {
				if ( ! is_string( $value ) || ! in_array( $value, $enums[ $key ], true ) ) {
					return self::error( $path . '.' . $key, __( 'This component setting contains an unsupported value.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = $value;
			} elseif ( in_array( $key, array( 'count', 'offset', 'imageId' ), true ) ) {
				$minimum = 'count' === $key ? 1 : 0;
				$maximum = 'count' === $key ? 100 : 1000000;
				if ( ! is_numeric( $value ) || (int) $value != $value || (int) $value < $minimum || (int) $value > $maximum ) {
					return self::error( $path . '.' . $key, __( 'This component number is outside the supported range.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = (int) $value;
				if ( 'imageId' === $key && $output[ $key ] > 0 && function_exists( 'get_post' ) ) {
					$attachment = get_post( $output[ $key ] );
					if ( $attachment && 'attachment' !== $attachment->post_type ) {
						return self::error( $path . '.' . $key, __( 'The selected media ID is not an attachment.', 'ember-news-ticker' ) );
					}
				}
			} elseif ( in_array( $key, array( 'url', 'feedUrl', 'imageUrl' ), true ) ) {
				$url = self::url( $value, $path . '.' . $key );
				if ( is_wp_error( $url ) ) {
					return $url;
				}
				$output[ $key ] = $url;
			} elseif ( 'text' === $key && in_array( $type, array( 'html', 'wysiwyg' ), true ) ) {
				if ( ! is_string( $value ) || strlen( $value ) > 1000000 ) {
					return self::error( $path . '.text', __( 'Component content must be text under 1 MB.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = wp_kses_post( $value );
			} elseif ( is_string( $default ) ) {
				if ( ! is_string( $value ) || strlen( $value ) > 1000000 ) {
					return self::error( $path . '.' . $key, __( 'This component value must be text under 1 MB.', 'ember-news-ticker' ) );
				}
				$output[ $key ] = sanitize_text_field( $value );
			} elseif ( 'termFilters' === $key ) {
				$output[ $key ] = self::sanitize_term_filters( $value, $path . '.' . $key );
				if ( is_wp_error( $output[ $key ] ) ) {
					return $output[ $key ];
				}
			} elseif ( is_array( $default ) ) {
				$output[ $key ] = self::sanitize_id_list( $value, $path . '.' . $key );
				if ( is_wp_error( $output[ $key ] ) ) {
					return $output[ $key ];
				}
				if ( 'selectedIds' === $key ) {
					$references = self::validate_selected_content( $type, $settings, $output[ $key ], $path . '.' . $key );
					if ( is_wp_error( $references ) ) {
						return $references;
					}
				} elseif ( 'categoryIds' === $key || 'tagIds' === $key ) {
					$taxonomy = 'tagIds' === $key ? 'post_tag' : ( 'woocommerce' === $type ? 'product_cat' : 'category' );
					$references = self::validate_term_ids( $output[ $key ], $taxonomy, $path . '.' . $key );
					if ( is_wp_error( $references ) ) {
						return $references;
					}
				}
			} else {
				return self::error( $path . '.' . $key, __( 'This component setting has an invalid type.', 'ember-news-ticker' ) );
			}
		}

		return $output;
	}

	/**
	 * Sanitizes ticker display conditions.
	 *
	 * @param mixed $conditions Submitted conditions.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function sanitize_conditions( $conditions ) {
		$constraints = self::condition_constraints();
		$locations   = $constraints['locations'];
		$pages       = $constraints['generalPages'];
		if ( ! is_array( $conditions ) || count( $conditions ) > 100 ) {
			return self::error( 'displayConditions', __( 'Display conditions must be a list of no more than 100 rules.', 'ember-news-ticker' ) );
		}

		$output = array();
		$ids    = array();
		foreach ( array_values( $conditions ) as $index => $condition ) {
			$path = 'displayConditions.' . $index;
			if ( ! is_array( $condition ) ) {
				return self::error( $path, __( 'Each display condition must be an object.', 'ember-news-ticker' ) );
			}
			$id       = isset( $condition['id'] ) && is_string( $condition['id'] ) ? sanitize_key( $condition['id'] ) : '';
			$type     = isset( $condition['type'] ) ? $condition['type'] : 'include';
			$location = isset( $condition['location'] ) ? $condition['location'] : 'everywhere';
			if ( '' === $id || isset( $ids[ $id ] ) || ! in_array( $type, $constraints['types'], true ) || ! in_array( $location, $locations, true ) ) {
				return self::error( $path, __( 'Display condition has an invalid ID, rule, or location.', 'ember-news-ticker' ) );
			}
			$ids[ $id ] = true;
			$general    = isset( $condition['generalPages'] ) ? self::sanitize_string_list( $condition['generalPages'], $pages, $path . '.generalPages' ) : array();
			if ( is_wp_error( $general ) ) {
				return $general;
			}
			$specific = self::sanitize_specific_pages( isset( $condition['specificPages'] ) ? $condition['specificPages'] : array(), $path . '.specificPages' );
			if ( is_wp_error( $specific ) ) {
				return $specific;
			}
			$output[] = array(
				'id'            => $id,
				'type'          => $type,
				'location'      => $location,
				'generalPages'  => $general,
				'specificPages' => $specific,
				'legacySpecificPages' => isset( $condition['legacySpecificPages'] ) && is_string( $condition['legacySpecificPages'] ) ? sanitize_text_field( $condition['legacySpecificPages'] ) : '',
			);
		}

		return $output;
	}

	/**
	 * Sanitizes specific content and taxonomy-archive/has-term references.
	 *
	 * @param mixed  $specific Specific references.
	 * @param string $path     Error path.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function sanitize_specific_pages( $specific, $path ) {
		if ( is_string( $specific ) ) {
			// A direct v1 save is handled safely like a migration from its text field.
			$specific = array( 'contentIds' => array(), 'terms' => array() );
		}
		if ( ! is_array( $specific ) ) {
			return self::error( $path, __( 'Specific page references must be an object.', 'ember-news-ticker' ) );
		}
		$content_ids = self::sanitize_id_list( isset( $specific['contentIds'] ) ? $specific['contentIds'] : array(), $path . '.contentIds' );
		if ( is_wp_error( $content_ids ) ) {
			return $content_ids;
		}
		foreach ( $content_ids as $content_id ) {
			$post = function_exists( 'get_post' ) ? get_post( $content_id ) : null;
			if ( $post ) {
				$post_type = get_post_type_object( $post->post_type );
				if ( ! $post_type || ! $post_type->public || ! $post_type->publicly_queryable || 'attachment' === $post->post_type || Ticker_Post_Type::POST_TYPE === $post->post_type ) {
					return self::error( $path . '.contentIds', __( 'Specific content references must be public posts or pages.', 'ember-news-ticker' ) );
				}
			}
		}
		$terms = isset( $specific['terms'] ) ? $specific['terms'] : array();
		if ( ! is_array( $terms ) || count( $terms ) > 100 ) {
			return self::error( $path . '.terms', __( 'Specific term rules must be a list of no more than 100 entries.', 'ember-news-ticker' ) );
		}
		$clean_terms = array();
		foreach ( array_values( $terms ) as $index => $term_rule ) {
			if ( ! is_array( $term_rule ) || empty( $term_rule['taxonomy'] ) || ! is_string( $term_rule['taxonomy'] ) ) {
				return self::error( $path . '.terms.' . $index, __( 'Each term rule needs a taxonomy.', 'ember-news-ticker' ) );
			}
			$taxonomy = sanitize_key( $term_rule['taxonomy'] );
			$match    = isset( $term_rule['match'] ) ? $term_rule['match'] : 'archive';
			if ( '' === $taxonomy || strlen( $taxonomy ) > 32 || ! in_array( $match, self::condition_constraints()['termMatches'], true ) ) {
				return self::error( $path . '.terms.' . $index, __( 'A term rule contains an unsupported taxonomy or match type.', 'ember-news-ticker' ) );
			}
			$ids = self::sanitize_id_list( isset( $term_rule['ids'] ) ? $term_rule['ids'] : array(), $path . '.terms.' . $index . '.ids' );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}
			$references = self::validate_term_ids( $ids, $taxonomy, $path . '.terms.' . $index );
			if ( is_wp_error( $references ) ) {
				return $references;
			}
			$clean_terms[] = array(
				'taxonomy' => $taxonomy,
				'ids'      => $ids,
				'match'    => $match,
			);
		}
		return array( 'contentIds' => $content_ids, 'terms' => $clean_terms );
	}

	/**
	 * Recursively validates values that belong to extension components/settings.
	 *
	 * @param mixed  $value Value to inspect.
	 * @param string $path  Error path.
	 * @param int    $depth Current nesting depth.
	 * @return mixed|WP_Error
	 */
	private static function sanitize_extension_values( $value, $path = 'configuration', $depth = 0 ) {
		if ( $depth > 12 ) {
			return self::error( $path, __( 'Configuration data is nested too deeply.', 'ember-news-ticker' ) );
		}
		if ( is_null( $value ) || is_bool( $value ) || is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return is_finite( $value ) ? $value : self::error( $path, __( 'Configuration numbers must be finite.', 'ember-news-ticker' ) );
		}
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 1000000 ) {
				return self::error( $path, __( 'Configuration text must be under 1 MB.', 'ember-news-ticker' ) );
			}
			return wp_check_invalid_utf8( $value );
		}
		if ( ! is_array( $value ) || count( $value ) > 1000 ) {
			return self::error( $path, __( 'Configuration values must be bounded JSON-compatible data.', 'ember-news-ticker' ) );
		}

		$output = array();
		foreach ( $value as $key => $child ) {
			if ( ! is_int( $key ) && ( ! is_string( $key ) || '' === $key || strlen( $key ) > 128 ) ) {
				return self::error( $path, __( 'Configuration keys must be short strings or list indexes.', 'ember-news-ticker' ) );
			}
			$clean = self::sanitize_extension_values( $child, $path . '.' . $key, $depth + 1 );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$output[ $key ] = $clean;
		}

		return $output;
	}

	/**
	 * Validates an optional URL and returns its normalized form.
	 *
	 * @param mixed  $value URL value.
	 * @param string $path  Error path.
	 * @return string|WP_Error
	 */
	private static function url( $value, $path ) {
		if ( ! is_string( $value ) || strlen( $value ) > 2048 ) {
			return self::error( $path, __( 'URL must be text under 2 KB.', 'ember-news-ticker' ) );
		}
		if ( '' === trim( $value ) ) {
			return '';
		}

		$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return self::error( $path, __( 'Enter a valid HTTP or HTTPS URL.', 'ember-news-ticker' ) );
		}

		return $url;
	}

	/**
	 * Sanitizes a list of allowed strings.
	 *
	 * @param mixed               $values  Values.
	 * @param array<int,string>   $allowed Allowed values.
	 * @param string              $path    Error path.
	 * @return array<int,string>|WP_Error
	 */
	private static function sanitize_string_list( $values, $allowed, $path ) {
		if ( ! is_array( $values ) || count( $values ) > 100 ) {
			return self::error( $path, __( 'This value must be a list of supported options.', 'ember-news-ticker' ) );
		}
		$output = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || ! in_array( $value, $allowed, true ) ) {
				return self::error( $path, __( 'This list contains an unsupported option.', 'ember-news-ticker' ) );
			}
			if ( ! in_array( $value, $output, true ) ) {
				$output[] = $value;
			}
		}
		return $output;
	}

	/**
	 * Validates a list of WordPress content/media IDs.
	 *
	 * @param mixed  $values IDs.
	 * @param string $path   Error path.
	 * @return array<int,int>|WP_Error
	 */
	private static function sanitize_id_list( $values, $path ) {
		if ( ! is_array( $values ) || count( $values ) > 1000 ) {
			return self::error( $path, __( 'Selected content must be a list of IDs.', 'ember-news-ticker' ) );
		}
		$output = array();
		foreach ( $values as $id ) {
			if ( ! is_numeric( $id ) || (int) $id < 1 || (int) $id != $id ) {
				return self::error( $path, __( 'Selected content IDs must be positive whole numbers.', 'ember-news-ticker' ) );
			}
			$output[] = (int) $id;
		}
		return array_values( array_unique( $output ) );
	}

	/**
	 * Validates taxonomy filters while preserving their selected term IDs.
	 *
	 * @param mixed  $filters Submitted filters.
	 * @param string $path    Error path.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function sanitize_term_filters( $filters, $path ) {
		if ( ! is_array( $filters ) || count( $filters ) > 100 ) {
			return self::error( $path, __( 'Taxonomy filters must be a list.', 'ember-news-ticker' ) );
		}
		$output = array();
		foreach ( array_values( $filters ) as $index => $filter ) {
			if ( ! is_array( $filter ) || empty( $filter['taxonomy'] ) || ! is_string( $filter['taxonomy'] ) ) {
				return self::error( $path . '.' . $index, __( 'Each taxonomy filter needs a taxonomy ID.', 'ember-news-ticker' ) );
			}
			$taxonomy = sanitize_key( $filter['taxonomy'] );
			if ( '' === $taxonomy || strlen( $taxonomy ) > 32 ) {
				return self::error( $path . '.' . $index . '.taxonomy', __( 'The selected taxonomy ID is invalid.', 'ember-news-ticker' ) );
			}
			$include = self::sanitize_id_list( isset( $filter['include'] ) ? $filter['include'] : array(), $path . '.' . $index . '.include' );
			$exclude = self::sanitize_id_list( isset( $filter['exclude'] ) ? $filter['exclude'] : array(), $path . '.' . $index . '.exclude' );
			if ( is_wp_error( $include ) ) {
				return $include;
			}
			if ( is_wp_error( $exclude ) ) {
				return $exclude;
			}
			$references = self::validate_term_ids( array_merge( $include, $exclude ), $taxonomy, $path . '.' . $index );
			if ( is_wp_error( $references ) ) {
				return $references;
			}
			$output[] = array(
				'taxonomy' => $taxonomy,
				'include'  => $include,
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Stored taxonomy-filter data, not a get_posts() query argument.
				'exclude'  => $exclude,
			);
		}
		return $output;
	}

	/**
	 * Confirms existing selected content IDs belong to the component's source.
	 * Missing records are retained so deleting content does not erase references.
	 *
	 * @param string              $type     Component type.
	 * @param array<string,mixed> $settings Component settings.
	 * @param array<int,int>      $ids      Selected IDs.
	 * @param string              $path     Error path.
	 * @return true|WP_Error
	 */
	private static function validate_selected_content( $type, $settings, $ids, $path ) {
		if ( ! function_exists( 'get_post' ) ) {
			return true;
		}
		$expected = 'wordpress-posts' === $type ? 'post' : ( 'woocommerce' === $type ? 'product' : ( 'query' === $type && isset( $settings['postType'] ) ? $settings['postType'] : '' ) );
		if ( '' === $expected ) {
			return true;
		}
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && $expected !== $post->post_type ) {
				return self::error( $path, __( 'A selected content ID does not match this component’s content type.', 'ember-news-ticker' ) );
			}
		}
		return true;
	}

	/**
	 * Confirms existing selected term IDs belong to the requested taxonomy.
	 * Missing terms are retained for safe recovery after content deletion.
	 *
	 * @param array<int,int> $ids      Selected term IDs.
	 * @param string         $taxonomy Taxonomy slug.
	 * @param string         $path     Error path.
	 * @return true|WP_Error
	 */
	private static function validate_term_ids( $ids, $taxonomy, $path ) {
		if ( ! function_exists( 'get_term' ) ) {
			return true;
		}
		foreach ( $ids as $id ) {
			$term = get_term( $id );
			if ( $term && ! is_wp_error( $term ) && $taxonomy !== $term->taxonomy ) {
				return self::error( $path, __( 'A selected term ID does not match its taxonomy.', 'ember-news-ticker' ) );
			}
		}
		return true;
	}

	/**
	 * Checks the datetime-local control's YYYY-MM-DDTHH:MM shape and calendar date.
	 *
	 * @param string $value Submitted date.
	 * @return bool
	 */
	private static function is_local_datetime( $value ) {
		if ( '' === $value ) {
			return true;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value );
		$errors = \DateTimeImmutable::getLastErrors();
		return $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d\TH:i' ) === $value;
	}

	/**
	 * Reads a strict boolean field from a group.
	 *
	 * @param array<string,mixed> $source Source group.
	 * @param string              $key    Field key.
	 * @param bool                $default Default.
	 * @return bool|WP_Error
	 */
	private static function boolean( $source, $key, $default ) {
		if ( ! array_key_exists( $key, $source ) ) {
			return $default;
		}
		$value = self::boolean_value( $source[ $key ] );
		return null === $value ? self::error( $key, __( 'This setting must be true or false.', 'ember-news-ticker' ) ) : $value;
	}

	/**
	 * Converts JSON boolean-compatible values while rejecting arbitrary strings.
	 *
	 * @param mixed $value Submitted value.
	 * @return bool|null
	 */
	private static function boolean_value( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( 0 === $value || '0' === $value ) {
			return false;
		}
		if ( 1 === $value || '1' === $value ) {
			return true;
		}
		return null;
	}

	/**
	 * Creates a structured validation error.
	 *
	 * @param string $path    Invalid field path.
	 * @param string $message Human-readable message.
	 * @return WP_Error
	 */
	private static function error( $path, $message ) {
		return new WP_Error( 'tickerpress_invalid_configuration', $message, array( 'path' => $path, 'status' => 400 ) );
	}
}
