<?php
/**
 * Administrator-only newsletter connection settings.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin\REST;

use TickerPress\Newsletter\Connections;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Newsletter_Controller {

	const PATH = '/tickerpress/v1/settings/newsletter';

	public function register_routes() {
		$connection_route = '/settings/newsletter/(?P<provider>' . implode( '|', array_keys( Connections::providers() ) ) . ')';
		register_rest_route(
			'tickerpress/v1',
			$connection_route,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'apiKey'     => array( 'type' => 'string', 'maxLength' => Connections::MAX_API_KEY_LENGTH ),
						'listId'     => array( 'type' => 'string', 'maxLength' => 64, 'required' => true ),
					),
				),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'disconnect' ), 'permission_callback' => array( $this, 'can_manage' ) ),
			)
		);
		register_rest_route(
			'tickerpress/v1',
			$connection_route . '/lists',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'get_lists' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'apiKey' => array( 'type' => 'string', 'maxLength' => Connections::MAX_API_KEY_LENGTH ),
					'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
				),
			)
		);
	}

	public static function editor_config() {
		$can_manage = current_user_can( 'manage_options' );
		return array(
			'path'      => $can_manage ? self::PATH : '',
			'providers' => Connections::status( $can_manage ),
		);
	}

	public function can_manage( $request ) {
		return current_user_can( 'manage_options' ) && wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' );
	}

	public function save( $request ) {
		$result = Connections::save( $request->get_url_params()['provider'], $request->get_json_params() );
		return is_wp_error( $result ) ? $result : $this->response( Connections::status( true ) );
	}

	public function get_lists( $request ) {
		$data = $request->get_json_params();
		$result = Connections::lists( $request->get_url_params()['provider'], $data['apiKey'] ?? '', (int) $request['offset'] );
		return is_wp_error( $result ) ? $result : $this->response( $result );
	}

	public function disconnect( $request ) {
		$result = Connections::disconnect( $request->get_url_params()['provider'] );
		return is_wp_error( $result ) ? $result : $this->response( Connections::status( true ) );
	}

	private function response( $data ) {
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}
}
