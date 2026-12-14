<?php
/**
 * Usage-tracking settings endpoints.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin\REST;

use TickerPress\Usage_Tracking\Tracker;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the site-level usage-tracking consent flag.
 */
final class Usage_Tracking_Controller {

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the settings route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'tickerpress/v1',
			'/settings/usage-tracking',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'enabled' => array(
							'required' => true,
							'type'     => 'boolean',
						),
					),
				),
			)
		);
	}

	/**
	 * Requires a site-level capability and a REST nonce.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return bool
	 */
	public function can_manage( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$nonce = $request->get_header( 'X-WP-Nonce' );

		return ! empty( $nonce ) && false !== wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Returns the current consent state.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return new WP_REST_Response( $this->settings(), 200 );
	}

	/**
	 * Writes the consent state.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( $request ) {
		if ( is_multisite() && ! is_main_site() ) {
			return new WP_Error(
				'tickerpress_usage_tracking_not_main_site',
				__( 'Usage tracking can only be managed from the main site of a network.', 'ember-news-ticker' ),
				array( 'status' => 403 )
			);
		}

		$enabled = $request->get_param( 'enabled' );

		if ( null === $enabled ) {
			return new WP_Error(
				'tickerpress_usage_tracking_missing_value',
				__( 'Choose whether to share usage data.', 'ember-news-ticker' ),
				array( 'status' => 400 )
			);
		}

		if ( rest_sanitize_boolean( $enabled ) ) {
			update_option( Tracker::OPTION_ENABLED, '1', false );
			// An explicit re-enable must schedule the first report right away.
			Tracker::ensure_scheduled();
		} else {
			Tracker::opt_out();
		}

		return new WP_REST_Response( $this->settings(), 200 );
	}

	/**
	 * Builds the settings payload.
	 *
	 * @return array<string,mixed>
	 */
	private function settings() {
		return array(
			'enabled'   => Tracker::is_enabled(),
			'lastSent'  => (int) get_option( Tracker::OPTION_LAST_SENT, 0 ),
			'paused'    => Tracker::is_paused(),
			'canManage' => current_user_can( 'manage_options' ) && ( ! is_multisite() || is_main_site() ),
		);
	}
}
