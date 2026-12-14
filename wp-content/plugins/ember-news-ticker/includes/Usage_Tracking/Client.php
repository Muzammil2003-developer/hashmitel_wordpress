<?php
/**
 * Transport for usage-tracking reports.
 *
 * @package TickerPress
 */

namespace TickerPress\Usage_Tracking;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Posts one report to the shared Ember usage receiver.
 *
 * The receiver takes a single unauthenticated JSON report and answers `202`
 * when it stored it. There is no per-install token, no delete route and no
 * response body worth keeping: only a short code is retained for diagnostics.
 */
final class Client {

	/**
	 * Report schema this client sends.
	 *
	 * Mirrors `EmberUsage\Schema::VERSION` in the receiver. The receiver accepts
	 * exactly one schema number, so this is the single place to change it.
	 *
	 * @var int
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Product ID this plugin reports as.
	 *
	 * The receiver validates a report without a product as an Ember Class
	 * Manager report, so this is always sent.
	 *
	 * @var string
	 */
	const PRODUCT = 'ember-news-ticker';

	/**
	 * Default reporting endpoint.
	 *
	 * @var string
	 */
	const DEFAULT_ENDPOINT = 'https://usage.emberwp.com/v1/report';

	/**
	 * Maximum accepted request time in seconds.
	 *
	 * @var int
	 */
	const TIMEOUT = 5;

	/**
	 * Longest wait honoured from `Retry-After`, in seconds.
	 *
	 * @var int
	 */
	const MAX_RETRY_AFTER = 604800;

	/**
	 * Returns the configured reporting endpoint, or an empty string.
	 *
	 * Only HTTPS endpoints are accepted; an insecure endpoint is treated as
	 * "not configured" so reports never travel in clear text. An empty string
	 * turns reporting off without forking the plugin.
	 *
	 * @return string
	 */
	public static function endpoint() {
		/**
		 * Filters the usage-tracking endpoint.
		 *
		 * The default is the shared Ember usage receiver. Hosts and directory
		 * builds may return an empty string to block every outbound report.
		 *
		 * @since 0.1.0
		 * @param string $endpoint Reporting endpoint.
		 */
		return self::valid_endpoint( apply_filters( 'tickerpress_usage_tracking_endpoint', self::DEFAULT_ENDPOINT ) );
	}

	/**
	 * Whether a reporting endpoint is configured.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return '' !== self::endpoint();
	}

	/**
	 * Posts one report.
	 *
	 * @param array<string,mixed> $payload Report payload.
	 * @return array{success:bool,code:string,permanent:bool,retry_after:int}
	 */
	public static function post( array $payload ) {
		$endpoint = self::endpoint();
		if ( '' === $endpoint ) {
			return self::result( false, 'not_configured' );
		}

		// Guard the two envelope facts this client can check locally, so a
		// broken payload is never sent and never retried.
		if ( ! isset( $payload['schema'] ) || self::SCHEMA_VERSION !== (int) $payload['schema'] ) {
			return self::result( false, 'schema', true );
		}

		$site_id = isset( $payload['site_id'] ) ? (string) $payload['site_id'] : '';
		if ( ! preg_match( '/^[A-Fa-f0-9]{32,64}$/', $site_id ) ) {
			return self::result( false, 'identity', true );
		}

		$body = wp_json_encode( $payload );
		if ( false === $body || ! is_string( $body ) ) {
			return self::result( false, 'encode', true );
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'httpversion' => '1.1',
				'blocking'    => true,
				'headers'     => self::headers(),
				'body'        => $body,
				'data_format' => 'body',
			)
		);

		return self::map_response( $response );
	}

	/**
	 * Builds request headers.
	 *
	 * The receiver is unauthenticated, so no credential is sent and none can
	 * leak through a header.
	 *
	 * @return array<string,string>
	 */
	private static function headers() {
		return array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
			'User-Agent'   => 'EmberNewsTicker/' . self::plugin_version() . ' (+https://emberwp.com)',
		);
	}

	/**
	 * Maps an HTTP result to a short status without keeping the body.
	 *
	 * `202` is the only success. The receiver documents `400`, `413` and `415`
	 * as final, and `429`/`503` as retry-later. A `429` names its own wait in
	 * `Retry-After`.
	 *
	 * @param array<string,mixed>|\WP_Error $response HTTP response.
	 * @return array{success:bool,code:string,permanent:bool,retry_after:int}
	 */
	private static function map_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return self::result( false, 'network' );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 202 === $status ) {
			return self::result( true, '' );
		}

		if ( 429 === $status ) {
			return self::result( false, 'http_429', false, self::retry_after( $response ) );
		}

		if ( 503 === $status ) {
			return self::result( false, 'http_503' );
		}

		if ( $status >= 500 ) {
			return self::result( false, $status ? 'http_' . $status : 'http_error' );
		}

		// Any other answer, including a `200`, is a failure this version cannot
		// fix by retrying.
		return self::result( false, $status ? 'http_' . $status : 'http_error', true );
	}

	/**
	 * Reads `Retry-After` as a bounded number of seconds.
	 *
	 * The header may be a delay in seconds or an HTTP date. Anything unusable
	 * reads as zero so the normal retry policy applies.
	 *
	 * @param array<string,mixed> $response HTTP response.
	 * @return int
	 */
	private static function retry_after( $response ) {
		$header = wp_remote_retrieve_header( $response, 'retry-after' );
		$header = is_string( $header ) ? trim( $header ) : '';

		if ( '' === $header ) {
			return 0;
		}

		if ( ctype_digit( $header ) ) {
			$seconds = (int) $header;
		} else {
			$timestamp = strtotime( $header );
			$seconds   = false === $timestamp ? 0 : (int) $timestamp - time();
		}

		return max( 0, min( self::MAX_RETRY_AFTER, $seconds ) );
	}

	/**
	 * Builds a normalized client result.
	 *
	 * @param bool   $success     Whether the request succeeded.
	 * @param string $code        Short error code.
	 * @param bool   $permanent   Whether retrying cannot help.
	 * @param int    $retry_after Server-requested wait in seconds.
	 * @return array{success:bool,code:string,permanent:bool,retry_after:int}
	 */
	private static function result( $success, $code, $permanent = false, $retry_after = 0 ) {
		return array(
			'success'     => (bool) $success,
			'code'        => (string) $code,
			'permanent'   => (bool) $permanent,
			'retry_after' => max( 0, (int) $retry_after ),
		);
	}

	/**
	 * Validates a filtered endpoint.
	 *
	 * @param mixed $endpoint Candidate endpoint.
	 * @return string Empty when the endpoint is unusable.
	 */
	private static function valid_endpoint( $endpoint ) {
		if ( ! is_string( $endpoint ) ) {
			return '';
		}

		$endpoint = trim( $endpoint );
		if ( '' === $endpoint ) {
			return '';
		}

		$scheme = wp_parse_url( $endpoint, PHP_URL_SCHEME );
		$host   = wp_parse_url( $endpoint, PHP_URL_HOST );

		if ( 'https' !== strtolower( (string) $scheme ) || empty( $host ) ) {
			return '';
		}

		return $endpoint;
	}

	/**
	 * Returns the plugin version for the user agent.
	 *
	 * @return string
	 */
	private static function plugin_version() {
		return defined( 'TICKERPRESS_VERSION' ) ? (string) TICKERPRESS_VERSION : '0.0.0';
	}
}
