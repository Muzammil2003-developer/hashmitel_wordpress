<?php
/**
 * Shared PHP registry for Free and Pro ticker components.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Rendering\Item;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns component registration and ordered resolution.
 */
final class Registry {

	/**
	 * Component registration API version consumed by compatible add-ons.
	 *
	 * @var int
	 */
	const API_VERSION = 1;

	/**
	 * Registered components keyed by stable type ID.
	 *
	 * @var array<string,Component>
	 */
	private $components = array();

	/**
	 * Registers a Free or Pro component.
	 *
	 * Registration is additive. A duplicate type ID is rejected rather than
	 * replacing the implementation for data already saved with that ID.
	 *
	 * @param Component $component Component implementation.
	 * @return true|WP_Error
	 */
	public function register( $component ) {
		if ( ! $component instanceof Component ) {
			return new WP_Error( 'tickerpress_invalid_component', __( 'Registered ticker components must implement the Free component contract.', 'ember-news-ticker' ) );
		}

		$id       = $component->get_id();
		$label    = $component->get_label();
		$defaults = $component->get_defaults();
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/', $id ) || ! is_string( $label ) || '' === trim( $label ) || ! is_array( $defaults ) ) {
			return new WP_Error( 'tickerpress_invalid_component_definition', __( 'A component needs a stable lowercase ID, a label, and an array of default settings.', 'ember-news-ticker' ) );
		}
		if ( isset( $this->components[ $id ] ) ) {
			return new WP_Error( 'tickerpress_duplicate_component', __( 'A ticker component with this ID is already registered.', 'ember-news-ticker' ) );
		}

		$this->components[ $id ] = $component;
		return true;
	}

	/**
	 * Gets one registered component.
	 *
	 * @param string $id Stable component type ID.
	 * @return Component|null
	 */
	public function get( $id ) {
		return isset( $this->components[ $id ] ) ? $this->components[ $id ] : null;
	}

	/**
	 * Gets all registered components keyed by stable type ID.
	 *
	 * @return array<string,Component>
	 */
	public function all() {
		return $this->components;
	}

	/**
	 * Resolves one registered component instance.
	 *
	 * @param string              $type_id Component type ID.
	 * @param array<string,mixed> $settings Saved component settings.
	 * @param array<string,mixed> $context  Ticker and request context.
	 * @return array<int,Item>|WP_Error Empty for an unavailable type or no results.
	 */
	public function resolve( $type_id, $settings, $context = array() ) {
		$component = $this->get( $type_id );
		if ( ! $component ) {
			// The saved entry remains in the repository; an inactive add-on is not data deletion.
			return array();
		}
		if ( ! is_array( $settings ) || ! is_array( $context ) ) {
			return new WP_Error( 'tickerpress_invalid_component_input', __( 'Component settings and context must be objects.', 'ember-news-ticker' ) );
		}

		$settings = array_merge( $component->get_defaults(), $settings );
		$settings = $component->sanitize_settings( $settings );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( ! is_array( $settings ) ) {
			return new WP_Error( 'tickerpress_invalid_component_settings', __( 'A component returned invalid sanitized settings.', 'ember-news-ticker' ) );
		}

		$items = $component->resolve( $settings, $context );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( ! is_array( $items ) ) {
			return new WP_Error( 'tickerpress_invalid_component_results', __( 'A component resolver must return an ordered list of ticker items.', 'ember-news-ticker' ) );
		}

		/**
		 * Extends a component's resolved items before normalization and caching.
		 *
		 * @param array|WP_Error $items Resolved items.
		 * @param string $type_id Stable component type ID.
		 * @param array $settings Validated component settings.
		 * @param array $context Resolution context.
		 */
		$items = apply_filters( 'tickerpress_component_items', $items, $type_id, $settings, $context );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( ! is_array( $items ) ) {
			return new WP_Error( 'tickerpress_invalid_component_results', __( 'A component resolver must return an ordered list of ticker items.', 'ember-news-ticker' ) );
		}

		$normalized = array();
		foreach ( array_values( $items ) as $item ) {
			if ( ! $item instanceof Item ) {
				return new WP_Error( 'tickerpress_invalid_component_item', __( 'Component resolvers must return normalized ticker item objects.', 'ember-news-ticker' ) );
			}
			if ( ! $item->is_empty() ) {
				$normalized[] = $item;
			}
		}

		return $normalized;
	}

	/**
	 * Resolves all enabled saved components in their configured order.
	 *
	 * Repeated type IDs are independent instances. Disabled and unavailable
	 * instances are skipped without modifying their saved data.
	 *
	 * @param mixed                $instances Saved component instance list.
	 * @param array<string,mixed>   $context   Ticker and request context.
	 * @return array<int,Item>|WP_Error Ordered normalized items.
	 */
	public function resolve_all( $instances, $context = array() ) {
		if ( ! is_array( $instances ) || ! is_array( $context ) || count( $instances ) > 100 ) {
			return new WP_Error( 'tickerpress_invalid_component_list', __( 'Ticker components must be a list of no more than 100 entries.', 'ember-news-ticker' ) );
		}

		$items = array();
		foreach ( array_values( $instances ) as $instance ) {
			if ( ! is_array( $instance ) || empty( $instance['type'] ) || ! is_string( $instance['type'] ) ) {
				return new WP_Error( 'tickerpress_invalid_component_instance', __( 'A ticker component instance is missing its type ID.', 'ember-news-ticker' ) );
			}
			$enabled = isset( $instance['enabled'] ) ? $instance['enabled'] : true;
			if ( ! is_bool( $enabled ) && ! in_array( $enabled, array( 0, 1, '0', '1' ), true ) ) {
				return new WP_Error( 'tickerpress_invalid_component_state', __( 'Component enabled state must be true or false.', 'ember-news-ticker' ) );
			}
			if ( false === $enabled || 0 === $enabled || '0' === $enabled ) {
				continue;
			}
			$settings = isset( $instance['settings'] ) ? $instance['settings'] : array();
			$resolved = $this->resolve( $instance['type'], $settings, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$items = array_merge( $items, $resolved );
		}

		return $items;
	}
}
