<?php
/**
 * Site-wide email service connections and subscription requests.
 *
 * @package TickerPress
 */

namespace TickerPress\Newsletter;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Connections {

	const MAX_API_KEY_LENGTH = 4096;

	public static function providers() {
		return array( 'mailchimp' => 'Mailchimp', 'brevo' => 'Brevo', 'mailerlite' => 'MailerLite' );
	}

	private static function option( $provider ) {
		return 'tickerpress_newsletter_' . $provider;
	}

	public static function is_connected( $provider ) {
		return isset( self::providers()[ $provider ] ) && ! empty( get_option( self::option( $provider ) ) );
	}

	/**
	 * Includes only the information needed by the Settings and editor controls.
	 */
	public static function status( $include_destination = false ) {
		$status = array();
		foreach ( self::providers() as $id => $label ) {
			$connection    = get_option( self::option( $id ), array() );
			$status[ $id ] = array( 'label' => $label, 'connected' => ! empty( $connection ) );
			if ( $include_destination ) {
				$status[ $id ]['listId']   = $connection['listId'] ?? '';
				$status[ $id ]['listName'] = $connection['listName'] ?? '';
			}
		}
		return $status;
	}

	/**
	 * Lists subscriber destinations without persisting the submitted key.
	 */
	public static function lists( $provider, $key, $offset ) {
		$existing = get_option( self::option( $provider ), array() );
		$config   = self::credentials( $provider, $key, $existing );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$limit = 50;
		if ( 'mailerlite' === $provider ) {
			$page        = $offset + 1;
			$data        = self::mailerlite_groups( $config, $page, $limit );
			$entries     = $data['data'] ?? null;
			$next_offset = $page < (int) ( $data['meta']['last_page'] ?? 0 ) ? $page : null;
		} else {
			$path = 'mailchimp' === $provider
				? 'lists?fields=lists.id,lists.name,total_items&count=' . $limit
				: 'contacts/lists?limit=' . $limit;
			$data        = self::read( $provider, $config, $path . '&offset=' . $offset );
			$entries     = $data['lists'] ?? null;
			$total       = (int) ( $data['total_items'] ?? $data['count'] ?? 0 );
			$next        = $offset + ( is_array( $entries ) ? count( $entries ) : 0 );
			$next_offset = $next > $offset && $next < $total ? $next : null;
		}
		if ( ! is_array( $entries ) ) {
			return new WP_Error( 'tickerpress_newsletter_lists_failed', __( 'The service could not load your subscriber destinations. Check the API key and try again.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}

		$lists = array();
		foreach ( $entries as $list ) {
			$id = $list['id'] ?? '';
			if ( ( is_string( $id ) || is_int( $id ) ) && is_string( $list['name'] ?? null ) ) {
				$lists[] = array( 'id' => (string) $id, 'name' => sanitize_text_field( $list['name'] ) );
			}
		}

		return array(
			'lists'      => $lists,
			'nextOffset' => $next_offset,
		);
	}

	public static function save( $provider, $data ) {
		$option   = self::option( $provider );
		$existing = get_option( $option, array() );
		$config   = self::credentials( $provider, $data['apiKey'] ?? '', $existing );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$list     = trim( $data['listId'] ?? '' );
		$patterns = array(
			'mailchimp'  => '/^[a-z0-9]{1,64}$/iD',
			'brevo'      => '/^[1-9][0-9]{0,9}$/D',
			'mailerlite' => '/^[1-9][0-9]{0,63}$/D',
		);
		if ( ! preg_match( $patterns[ $provider ], $list ) ) {
			return new WP_Error( 'tickerpress_newsletter_invalid_list', __( 'Choose a destination for new subscribers.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}

		if ( 'mailerlite' === $provider ) {
			$destination = self::find_mailerlite_group( $config, $list );
		} else {
			$path        = 'mailchimp' === $provider ? 'lists/' . $list . '?fields=id,name' : 'contacts/lists/' . $list;
			$destination = self::read( $provider, $config, $path );
		}
		if ( ! is_string( $destination['name'] ?? null ) ) {
			return new WP_Error( 'tickerpress_newsletter_connection_failed', __( 'The service could not verify the selected destination. Check the API key and try again.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}
		$config['listId']   = $list;
		$config['listName'] = sanitize_text_field( $destination['name'] );

		if ( 'brevo' === $provider ) {
			$previous = $config['apiKey'] === ( $existing['apiKey'] ?? '' ) ? ( $existing['templateId'] ?? '' ) : '';
			$template = self::brevo_template( $config, $previous );
			if ( is_wp_error( $template ) ) {
				return $template;
			}
			$config['templateId'] = $template;
		}

		if ( $config !== $existing && ! update_option( $option, $config, false ) && $config !== get_option( $option ) ) {
			return self::storage_error();
		}
		return true;
	}

	private static function credentials( $provider, $input, $existing ) {
		$key = trim( $input );
		$key = '' === $key ? ( $existing['apiKey'] ?? '' ) : $key;
		if ( 'mailchimp' === $provider && preg_match( '/^[a-z0-9]+-(us[0-9]{1,4})$/iD', $key, $matches ) ) {
			return array( 'apiKey' => $key, 'region' => strtolower( $matches[1] ) );
		}
		if ( 'brevo' === $provider && preg_match( '/^[a-z0-9_-]{1,256}$/iD', $key ) ) {
			return array( 'apiKey' => $key );
		}
		if ( 'mailerlite' === $provider && strlen( $key ) <= self::MAX_API_KEY_LENGTH && preg_match( '/^[a-z0-9._~+\/-]+=*$/iD', $key ) ) {
			return array( 'apiKey' => $key );
		}
		return new WP_Error( 'tickerpress_newsletter_invalid_connection', __( 'Enter a valid API key for this email service.', 'ember-news-ticker' ), array( 'status' => 400 ) );
	}

	private static function mailerlite_groups( $config, $page, $limit ) {
		return self::read( 'mailerlite', $config, 'groups?limit=' . $limit . '&page=' . $page );
	}

	/**
	 * MailerLite exposes group details through its paginated groups collection.
	 */
	private static function find_mailerlite_group( $config, $id ) {
		$page = 1;
		do {
			$data   = self::mailerlite_groups( $config, $page, 100 );
			$groups = $data['data'] ?? array();
			if ( ! is_array( $groups ) || ! $groups ) {
				break;
			}
			foreach ( $groups as $group ) {
				if ( $id === (string) ( $group['id'] ?? '' ) ) {
					return $group;
				}
			}
			++$page;
		} while ( $page <= (int) ( $data['meta']['last_page'] ?? 0 ) );

		return null;
	}

	/**
	 * Keeps the existing confirmation template or finds an active API-ready one.
	 */
	private static function brevo_template( $config, $previous ) {
		if ( '' !== (string) $previous ) {
			$details = self::read( 'brevo', $config, 'smtp/templates/' . absint( $previous ) );
			if ( ! empty( $details['isActive'] ) && ! empty( $details['doiTemplate'] ) ) {
				return (string) $previous;
			}
		}

		$offset = 0;
		do {
			$data = self::read( 'brevo', $config, 'smtp/templates?templateStatus=true&sort=asc&limit=10&offset=' . $offset );
			if ( ! isset( $data['templates'] ) || ! is_array( $data['templates'] ) ) {
				return new WP_Error( 'tickerpress_newsletter_template_lookup_failed', __( 'Brevo could not load your email templates. Check the API key and try again.', 'ember-news-ticker' ), array( 'status' => 400 ) );
			}

			foreach ( $data['templates'] as $template ) {
				$id = absint( $template['id'] ?? 0 );
				$html = $template['htmlContent'] ?? '';
				// Brevo's API replaces this variable with the signup confirmation URL.
				if ( $id && ! empty( $template['isActive'] ) && is_string( $html ) && preg_match( '/\{\{\s*params\.DOIurl\s*\}\}/', $html ) ) {
					return (string) $id;
				}
			}

			$count   = count( $data['templates'] );
			$offset += $count;
		} while ( $count && $offset < (int) ( $data['count'] ?? 0 ) );

		return new WP_Error( 'tickerpress_newsletter_invalid_template', __( 'Activate a Brevo double opt-in template that uses {{ params.DOIurl }}, then try again.', 'ember-news-ticker' ), array( 'status' => 400 ) );
	}

	private static function read( $provider, $config, $path ) {
		$response = self::request( $provider, $config, $path );
		return self::succeeded( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
	}

	public static function disconnect( $provider ) {
		$option = self::option( $provider );
		if ( false !== get_option( $option ) && ! delete_option( $option ) && false !== get_option( $option ) ) {
			return self::storage_error();
		}
		return true;
	}

	private static function storage_error() {
		return new WP_Error( 'tickerpress_newsletter_storage_error', __( 'The email connection settings could not be saved. Please try again.', 'ember-news-ticker' ), array( 'status' => 500 ) );
	}

	/**
	 * Requests confirmation without changing an existing Mailchimp member's status.
	 */
	public static function subscribe( $provider, $email ) {
		if ( ! self::is_connected( $provider ) ) {
			return false;
		}

		$config = get_option( self::option( $provider ) );
		if ( 'mailerlite' === $provider ) {
			return self::subscribe_mailerlite( $config, $email );
		}
		if ( 'mailchimp' === $provider ) {
			$path = 'lists/' . $config['listId'] . '/members/' . md5( strtolower( $email ) ) . '?skip_merge_validation=true';
			$response = self::request(
				$provider,
				$config,
				$path,
				'PUT',
				array( 'email_address' => $email, 'status_if_new' => 'pending' )
			);
		} else {
			$response = self::request(
				$provider,
				$config,
				'contacts/doubleOptinConfirmation',
				'POST',
				array(
					'email'           => $email,
					'includeListIds'  => array( (int) $config['listId'] ),
					'templateId'      => (int) $config['templateId'],
					'redirectionUrl'  => home_url( '/' ),
				)
			);
			$details = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 'duplicate_parameter' === ( $details['code'] ?? '' ) ) {
				return true;
			}
		}

		return self::succeeded( $response );
	}

	private static function subscribe_mailerlite( $config, $email ) {
		// MailerLite applies the account's API double opt-in setting to new signups.
		$response = self::request(
			'mailerlite',
			$config,
			'subscribers',
			'POST',
			array( 'email' => $email, 'groups' => array( $config['listId'] ) )
		);
		if ( 422 === (int) wp_remote_retrieve_response_code( $response ) ) {
			// MailerLite rejects upserts for suppressed subscribers. Keep their status
			// and return the same result shown for other signups.
			$subscriber = self::read( 'mailerlite', $config, 'subscribers/' . rawurlencode( $email ) );
			return in_array( $subscriber['data']['status'] ?? '', array( 'unsubscribed', 'bounced', 'junk' ), true );
		}
		return self::succeeded( $response );
	}

	private static function request( $provider, $config, $path, $method = 'GET', $body = null ) {
		$bases = array(
			'mailchimp'  => 'https://' . ( $config['region'] ?? '' ) . '.api.mailchimp.com/3.0/',
			'brevo'      => 'https://api.brevo.com/v3/',
			'mailerlite' => 'https://connect.mailerlite.com/api/',
		);
		$brevo = 'brevo' === $provider;
		$args = array(
			'method'             => $method,
			'timeout'            => 8,
			'redirection'        => 0,
			'limit_response_size' => 262144,
			'headers'            => array(
				'Accept' => 'application/json',
				$brevo ? 'api-key' : 'Authorization' => $brevo ? $config['apiKey'] : 'Bearer ' . $config['apiKey'],
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body'] = wp_json_encode( $body );
		}
		return wp_safe_remote_request( $bases[ $provider ] . $path, $args );
	}

	private static function succeeded( $response ) {
		$status = (int) wp_remote_retrieve_response_code( $response );
		return $status >= 200 && $status < 300;
	}
}
