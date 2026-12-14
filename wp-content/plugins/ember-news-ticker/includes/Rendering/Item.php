<?php
/**
 * Normalized, safely prepared item returned by ticker components.
 *
 * @package TickerPress
 */

namespace TickerPress\Rendering;

use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared output contract for manual entries, query results, and Pro sources.
 */
final class Item {

	/**
	 * Normalized item values.
	 *
	 * @var array<string,mixed>
	 */
	private $values;

	/**
	 * Creates a normalized item from shared fields.
	 *
	 * `content` supports safe post HTML. Renderers should still escape URLs and
	 * attributes for their output context. Component-specific display details
	 * can be carried in the scalar `meta` map for a renderer that understands it.
	 *
	 * @param array<string,mixed> $values Item fields.
	 * @return Item|WP_Error
	 */
	public static function create( $values ) {
		if ( ! is_array( $values ) || ! isset( $values['content'] ) || ! is_string( $values['content'] ) || strlen( $values['content'] ) > 1000000 ) {
			return new WP_Error(
				'tickerpress_invalid_item_content',
				__( 'A ticker item must contain text or safe HTML under 1 MB.', 'ember-news-ticker' )
			);
		}

		$fields = array(
			'content'   => wp_kses_post( $values['content'] ),
			'url'       => '',
			'image_url' => '',
			'image_alt' => '',
			'date'      => '',
			'term'      => '',
			'heading'   => '',
			'price'     => '',
			'meta'      => array(),
		);

		foreach ( array( 'url', 'image_url' ) as $key ) {
			if ( ! isset( $values[ $key ] ) || '' === $values[ $key ] ) {
				continue;
			}
			if ( ! is_string( $values[ $key ] ) || strlen( $values[ $key ] ) > 2048 ) {
				return new WP_Error( 'tickerpress_invalid_item_url', __( 'Ticker item URLs must be text under 2 KB.', 'ember-news-ticker' ) );
			}
			$url = esc_url_raw( $values[ $key ], array( 'http', 'https' ) );
			if ( '' === $url ) {
				return new WP_Error( 'tickerpress_invalid_item_url', __( 'Ticker item URLs must use a safe HTTP or HTTPS address.', 'ember-news-ticker' ) );
			}
			$fields[ $key ] = $url;
		}

		foreach ( array( 'image_alt', 'date', 'term', 'heading', 'price' ) as $key ) {
			if ( ! isset( $values[ $key ] ) ) {
				continue;
			}
			if ( ! is_string( $values[ $key ] ) || strlen( $values[ $key ] ) > 10000 ) {
				return new WP_Error( 'tickerpress_invalid_item_field', __( 'Ticker item labels must be text under 10 KB.', 'ember-news-ticker' ) );
			}
			$fields[ $key ] = sanitize_text_field( $values[ $key ] );
		}

		if ( isset( $values['meta'] ) ) {
			$meta = self::sanitize_meta( $values['meta'] );
			if ( is_wp_error( $meta ) ) {
				return $meta;
			}
			$fields['meta'] = $meta;
		}

		return new self( $fields );
	}

	/**
	 * Returns the normalized item values.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array() {
		return $this->values;
	}

	/**
	 * Returns whether this item has visible content.
	 *
	 * @return bool
	 */
	public function is_empty() {
		return '' === trim( wp_strip_all_tags( $this->values['content'] ) )
			&& '' === $this->values['heading'];
	}

	/**
	 * Initializes a trusted, already-normalized instance.
	 *
	 * @param array<string,mixed> $values Item values.
	 */
	private function __construct( $values ) {
		$this->values = $values;
	}

	/**
	 * Sanitizes item extension metadata as bounded scalar values.
	 *
	 * @param mixed $meta Metadata.
	 * @return array<string,string|int|float|bool|null>|WP_Error
	 */
	private static function sanitize_meta( $meta ) {
		if ( ! is_array( $meta ) || count( $meta ) > 32 ) {
			return new WP_Error( 'tickerpress_invalid_item_meta', __( 'Ticker item metadata must be a small object.', 'ember-news-ticker' ) );
		}

		$output = array();
		foreach ( $meta as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/', $key ) || ( ! is_null( $value ) && ! is_scalar( $value ) ) ) {
				return new WP_Error( 'tickerpress_invalid_item_meta', __( 'Ticker item metadata must contain short keys and scalar values.', 'ember-news-ticker' ) );
			}
			if ( is_string( $value ) ) {
				if ( strlen( $value ) > 10000 ) {
					return new WP_Error( 'tickerpress_invalid_item_meta', __( 'Ticker item metadata values must be under 10 KB.', 'ember-news-ticker' ) );
				}
				$value = sanitize_text_field( $value );
			}
			$output[ $key ] = $value;
		}

		return $output;
	}
}
