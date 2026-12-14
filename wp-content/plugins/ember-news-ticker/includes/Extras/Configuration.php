<?php
/**
 * Shared ticker Extras configuration and editor catalogue.
 *
 * @package TickerPress
 */

namespace TickerPress\Extras;

use TickerPress\Newsletter\Connections;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Configuration {

	const TYPES = array( 'button', 'email-signup', 'countdown', 'coupon' );

	/**
	 * Defines the portable settings and editor controls for each stable type.
	 */
	public static function catalogue() {
		$text = array( 'type' => 'text', 'default' => '', 'maxLength' => 120 );
		$url  = array( 'type' => 'url', 'default' => '', 'maxLength' => 2048 );
		$definitions = array(
			'button' => array(
				'label'       => __( 'Button', 'ember-news-ticker' ),
				'description' => __( 'Link to an offer, page, or other destination.', 'ember-news-ticker' ),
				'fields'      => array(
					'label'  => array_merge( $text, array( 'label' => __( 'Button text', 'ember-news-ticker' ), 'default' => __( 'Learn more', 'ember-news-ticker' ) ) ),
					'url'    => $url + array( 'label' => __( 'Destination URL', 'ember-news-ticker' ) ),
					'newTab' => array( 'type' => 'boolean', 'default' => false, 'label' => __( 'Open in a new tab', 'ember-news-ticker' ) ),
				),
			),
			'email-signup' => array(
				'label'       => __( 'Email signup', 'ember-news-ticker' ),
				'description' => __( 'Let visitors subscribe to your newsletter.', 'ember-news-ticker' ),
				'fields'      => array(
					'provider' => array( 'type' => 'select', 'default' => 'mailchimp', 'label' => __( 'Email service', 'ember-news-ticker' ), 'options' => Connections::providers() ),
					'label'    => array_merge( $text, array( 'label' => __( 'Button text', 'ember-news-ticker' ), 'default' => __( 'Subscribe', 'ember-news-ticker' ) ) ),
				),
			),
			'countdown' => array(
				'label'       => __( 'Countdown', 'ember-news-ticker' ),
				'description' => __( 'Count down to a deadline or a repeating interval.', 'ember-news-ticker' ),
				'pro'         => true,
				'fields'      => array(
					'mode' => array(
						'type' => 'select', 'default' => 'fixed', 'label' => __( 'Countdown type', 'ember-news-ticker' ),
						'options' => array( 'fixed' => __( 'Fixed deadline', 'ember-news-ticker' ), 'repeating' => __( 'Repeating', 'ember-news-ticker' ) ),
					),
					'deadline' => array( 'type' => 'datetime-local', 'default' => '', 'label' => __( 'Deadline', 'ember-news-ticker' ), 'when' => array( 'mode' => 'fixed' ) ),
					'repeatHours' => array( 'type' => 'number', 'default' => 24, 'minimum' => 1, 'maximum' => 8760, 'label' => __( 'Repeat interval in hours', 'ember-news-ticker' ), 'when' => array( 'mode' => 'repeating' ) ),
				),
			),
			'coupon' => array(
				'label'       => __( 'Coupon code', 'ember-news-ticker' ),
				'description' => __( 'Give visitors a discount code they can copy.', 'ember-news-ticker' ),
				'pro'         => true,
				'fields'      => array(
					'code'   => $text + array( 'label' => __( 'Coupon code', 'ember-news-ticker' ) ),
					'action' => array(
						'type' => 'select', 'default' => 'copy', 'label' => __( 'Click action', 'ember-news-ticker' ),
						'options' => array(
							'copy' => __( 'Copy code', 'ember-news-ticker' ),
							'link' => __( 'Open link', 'ember-news-ticker' ),
							'copy-link' => __( 'Copy code and open link', 'ember-news-ticker' ),
						),
					),
					'url' => $url + array( 'label' => __( 'Destination URL', 'ember-news-ticker' ), 'when' => array( 'action' => array( 'link', 'copy-link' ) ) ),
				),
			),
		);

		foreach ( $definitions as $type => &$definition ) {
			$definition['available'] = empty( $definition['pro'] ) || is_callable( Renderer::pro_renderer( $type ) );
		}
		unset( $definition );

		return $definitions;
	}

	/**
	 * Validates the ordered list and preserves known Pro settings in Free.
	 */
	public static function sanitize( $extras ) {
		if ( ! is_array( $extras ) || count( $extras ) > count( self::TYPES ) ) {
			return self::error( 'extras', __( 'Extras must be a list with one entry per type.', 'ember-news-ticker' ) );
		}
		if ( ! $extras ) {
			return array();
		}

		$definitions = self::catalogue();
		$seen        = array();
		$clean       = array();

		foreach ( array_values( $extras ) as $index => $extra ) {
			$type     = $extra['type'] ?? null;
			$settings = $extra['settings'] ?? array();
			$enabled  = $extra['enabled'] ?? true;
			$path     = 'extras.' . $index;

			if ( ! is_string( $type ) || ! isset( $definitions[ $type ] ) || isset( $seen[ $type ] ) || ! is_array( $settings ) || ! is_bool( $enabled ) ) {
				return self::error( $path, __( 'Choose a supported Extra and add it only once.', 'ember-news-ticker' ) );
			}
			$seen[ $type ] = true;
			$values = array();
			foreach ( $definitions[ $type ]['fields'] as $key => $field ) {
				$value = self::sanitize_field( $settings[ $key ] ?? $field['default'], $field, $path . '.settings.' . $key );
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				$values[ $key ] = $value;
			}
			$clean[] = array( 'type' => $type, 'enabled' => $enabled, 'settings' => $values );
		}

		return $clean;
	}

	private static function sanitize_field( $value, $field, $path ) {
		switch ( $field['type'] ) {
			case 'boolean':
				if ( is_bool( $value ) ) {
					return $value;
				}
				break;
			case 'number':
				if ( is_int( $value ) && $value >= $field['minimum'] && $value <= $field['maximum'] ) {
					return $value;
				}
				break;
			case 'select':
				if ( is_string( $value ) && isset( $field['options'][ $value ] ) ) {
					return $value;
				}
				break;
			case 'datetime-local':
				if ( '' === $value || self::deadline( $value ) ) {
					return $value;
				}
				break;
			case 'url':
				if ( is_string( $value ) && strlen( $value ) <= $field['maxLength'] ) {
					$value = trim( $value );
					if ( '' === $value ) {
						return '';
					}
					$url = esc_url_raw( $value, array( 'http', 'https' ) );
					if ( wp_parse_url( $url, PHP_URL_HOST ) && in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
						return $url;
					}
				}
				break;
			default:
				if ( is_string( $value ) && strlen( $value ) <= 4 * $field['maxLength'] ) {
					return sanitize_text_field( $value );
				}
		}

		return self::error( $path, sprintf( /* translators: %s: field label. */ __( 'Enter a valid value for %s.', 'ember-news-ticker' ), $field['label'] ) );
	}

	/**
	 * Interprets a fixed deadline in the WordPress site timezone.
	 */
	public static function deadline( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value ) ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
		return $date && $date->format( 'Y-m-d\TH:i' ) === $value ? $date : null;
	}

	private static function error( $path, $message ) {
		return new WP_Error( 'tickerpress_invalid_configuration', $message, array( 'path' => $path, 'status' => 400 ) );
	}
}
