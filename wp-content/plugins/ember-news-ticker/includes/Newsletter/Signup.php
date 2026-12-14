<?php
/**
 * Public newsletter signup for published tickers.
 *
 * @package TickerPress
 */

namespace TickerPress\Newsletter;

use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Signup {

	public function register_routes() {
		register_rest_route(
			'tickerpress/v1',
			'/newsletter/(?P<id>\d+)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'nonce' ), 'permission_callback' => '__return_true' ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'subscribe' ), 'permission_callback' => array( $this, 'can_subscribe' ) ),
			)
		);
	}

	public static function markup( $ticker_id, $label, $preview ) {
		$email = sprintf(
			'<input class="tickerpress__signup-email" type="email" name="email" aria-label="%1$s" placeholder="%1$s" autocomplete="email" maxlength="254" %2$s>',
			esc_attr__( 'Email address', 'ember-news-ticker' ),
			$preview ? 'disabled' : 'required'
		);
		$button_text = esc_html( '' === $label ? __( 'Subscribe', 'ember-news-ticker' ) : $label );
		if ( $preview ) {
			return '<div class="tickerpress__signup">' . $email . '<span class="tickerpress__extra-action">' . $button_text . '</span></div>';
		}

		$url = rest_url( 'tickerpress/v1/newsletter/' . absint( $ticker_id ) );
		return sprintf(
			'<form class="tickerpress__signup" data-tickerpress-signup action="%1$s" method="post">%2$s<button class="tickerpress__extra-action" type="submit">%3$s</button><input type="text" name="website" class="tickerpress__signup-trap" aria-hidden="true" tabindex="-1" autocomplete="off"><span class="tickerpress__signup-status" role="status"></span></form>',
			esc_url( $url ),
			$email,
			$button_text
		);
	}

	public function nonce( $request ) {
		$id = absint( $request->get_url_params()['id'] );
		if ( '' === $this->provider( $id ) ) {
			return $this->unavailable();
		}

		// Issue a fresh nonce when submitting so full-page caches can keep the form.
		$response = new WP_REST_Response( array( 'nonce' => wp_create_nonce( 'tickerpress_newsletter_' . $id ) ) );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	public function can_subscribe( $request ) {
		$nonce = $request->get_header( 'X-TickerPress-Nonce' );
		return $nonce && wp_verify_nonce( $nonce, 'tickerpress_newsletter_' . absint( $request->get_url_params()['id'] ) );
	}

	public function subscribe( $request ) {
		$provider = $this->provider( absint( $request->get_url_params()['id'] ) );
		if ( '' === $provider ) {
			return $this->unavailable();
		}

		$data  = $request->get_json_params();
		$email = $data['email'] ?? '';
		if ( ! is_string( $email ) || strlen( $email ) > 254 || ! is_email( $email ) ) {
			return new WP_Error( 'tickerpress_newsletter_invalid_email', __( 'Enter a valid email address.', 'ember-news-ticker' ), array( 'status' => 400 ) );
		}

		$result = new WP_REST_Response( array( 'message' => __( 'Thanks for signing up. Check your inbox for a confirmation email if needed.', 'ember-news-ticker' ) ) );
		if ( ! empty( $data['website'] ) ) {
			return $result;
		}

		// Store only a salted digest of the request IP for short-term throttling.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'tickerpress_nl_' . hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
		$attempts = (int) get_transient( $key );
		if ( $attempts >= 5 ) {
			return new WP_Error( 'tickerpress_newsletter_rate_limit', __( 'Too many signup attempts. Please try again in a minute.', 'ember-news-ticker' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $attempts + 1, MINUTE_IN_SECONDS );

		return Connections::subscribe( $provider, $email ) ? $result : $this->unavailable();
	}

	private function provider( $ticker_id ) {
		$post = get_post( $ticker_id );
		if ( ! $post || Ticker_Post_Type::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}
		$config = \tickerpress()->get_ticker_repository()->get_configuration( $ticker_id );
		if ( is_wp_error( $config ) || empty( $config['enabled'] ) ) {
			return '';
		}
		foreach ( $config['extras'] as $extra ) {
			if ( 'email-signup' === $extra['type'] && $extra['enabled'] && Connections::is_connected( $extra['settings']['provider'] ) ) {
				return $extra['settings']['provider'];
			}
		}
		return '';
	}

	private function unavailable() {
		return new WP_Error( 'tickerpress_newsletter_unavailable', __( 'Signup is temporarily unavailable. Please try again later.', 'ember-news-ticker' ), array( 'status' => 503 ) );
	}
}
