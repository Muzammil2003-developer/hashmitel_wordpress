<?php
/**
 * Ticker abilities for the WordPress Abilities API.
 *
 * @package TickerPress
 */

namespace TickerPress\Abilities;

use TickerPress\Data\Ticker_Service;
use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the read and write abilities that wrap Ticker_Service.
 *
 * `discover-schema` is registered by Schema_Catalog because its payload and
 * the write input schemas are generated from the same catalogue.
 */
final class Ticker_Abilities {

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
	 * Registers list, get, preview, create, update and delete.
	 *
	 * @return void
	 */
	public function register() {
		Ability::register( 'ember-news-ticker/list-tickers', $this->list_args() );
		Ability::register( 'ember-news-ticker/get-ticker', $this->get_args() );
		Ability::register( 'ember-news-ticker/preview-ticker', $this->preview_args() );
		Ability::register( 'ember-news-ticker/create-ticker', $this->create_args() );
		Ability::register( 'ember-news-ticker/update-ticker', $this->update_args() );
		Ability::register( 'ember-news-ticker/delete-ticker', $this->delete_args() );
	}

	/**
	 * Registers `list-tickers`.
	 *
	 * @return array<string,mixed>
	 */
	private function list_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'List tickers', 'ember-news-ticker' ),
			'description'         => __( 'List the news tickers on this site, newest edit first, with id, title, status, whether the ticker is enabled, and its editor URL. Use this to find an existing ticker before creating one, and call get-ticker for the full settings of an id.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'items', 'total', 'totalPages', 'page', 'perPage' ),
				'properties' => array(
					'items'      => array(
						'type'  => 'array',
						'items' => self::summary_schema(),
					),
					'total'      => array( 'type' => 'integer' ),
					'totalPages' => array( 'type' => 'integer' ),
					'page'       => array( 'type' => 'integer' ),
					'perPage'    => array( 'type' => 'integer' ),
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input = is_array( $input ) ? $input : array();

				return $service->list_tickers(
					array(
						'page'     => isset( $input['page'] ) ? $input['page'] : 1,
						'per_page' => isset( $input['per_page'] ) ? $input['per_page'] : 20,
					)
				);
			},
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
			'meta'                => array( 'annotations' => Ability::READ ),
		);
	}

	/**
	 * Registers `get-ticker`.
	 *
	 * @return array<string,mixed>
	 */
	private function get_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'Get ticker', 'ember-news-ticker' ),
			'description'         => __( 'Return one ticker\'s full saved configuration: enabled state, component instances in display order, content, design, animation and placement settings, and display conditions, in the same format update-ticker accepts. Read this before patching so partial list fields such as components are sent complete.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'id', 'title', 'status', 'statusLabel', 'enabled', 'editUrl', 'canDelete', 'configuration' ),
				'properties' => array_merge(
					self::summary_schema()['properties'],
					array( 'configuration' => array( 'type' => 'object' ) )
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input = is_array( $input ) ? $input : array();

				return $service->get_ticker( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );
			},
			'permission_callback' => static function ( $input = array() ) {
				return self::can_edit_ticker( is_array( $input ) ? $input : array() );
			},
			'meta'                => array( 'annotations' => Ability::READ ),
		);
	}

	/**
	 * Registers `preview-ticker`.
	 *
	 * @return array<string,mixed>
	 */
	private function preview_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'Preview ticker', 'ember-news-ticker' ),
			'description'         => __( 'Render a ticker and return its HTML, without saving anything. Pass an id to preview the saved ticker, or pass only a configuration object to preview settings you have not saved yet. An empty markup string means the ticker is disabled, has no enabled components, or its sources resolved no items. Use it to check a change before updating.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'id'            => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'configuration' => Schema_Catalog::configuration_schema(),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'tickerId', 'rendered', 'markup' ),
				'properties' => array(
					'tickerId' => array( 'type' => 'integer' ),
					'rendered' => array( 'type' => 'boolean' ),
					'markup'   => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input      = is_array( $input ) ? $input : array();
				$has_id     = ! empty( $input['id'] );
				$has_config = isset( $input['configuration'] ) && is_array( $input['configuration'] );

				if ( ! $has_id && ! $has_config ) {
					return new WP_Error(
						'tickerpress_preview_missing',
						__( 'Provide a ticker id or a configuration to preview.', 'ember-news-ticker' ),
						array( 'status' => 400 )
					);
				}

				return $service->render_preview(
					$has_id ? absint( $input['id'] ) : 0,
					$has_config ? $input['configuration'] : null
				);
			},
			'permission_callback' => static function ( $input = array() ) {
				$input = is_array( $input ) ? $input : array();

				if ( empty( $input['id'] ) ) {
					return current_user_can( 'edit_posts' );
				}

				return self::can_edit_ticker( $input );
			},
			'meta'                => array( 'annotations' => Ability::READ ),
		);
	}

	/**
	 * Registers `create-ticker`.
	 *
	 * @return array<string,mixed>
	 */
	private function create_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'Create ticker', 'ember-news-ticker' ),
			'description'         => __( 'Create a new ticker as a draft that is disabled by default, so it cannot appear on the site until it is enabled and published. Every setting is optional and falls back to the plugin defaults; send components, content, design, animation, placement or displayConditions to shape it. Returns the new id and the saved configuration. Call discover-schema first for the settings vocabulary, and preview-ticker to check the result. A draft is never rendered by any placement, so setting enabled true on a draft is safe and lets preview-ticker return markup. Not idempotent: each call creates another ticker.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'title' ),
				'properties'           => array(
					'title'         => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'status'        => array(
						'type'    => 'string',
						'enum'    => array( 'draft', 'publish' ),
						'default' => 'draft',
					),
					'enabled'       => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'configuration' => Schema_Catalog::configuration_schema(),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'id', 'title', 'status', 'statusLabel', 'enabled', 'editUrl', 'canDelete', 'configuration' ),
				'properties' => array_merge(
					self::summary_schema()['properties'],
					array( 'configuration' => array( 'type' => 'object' ) )
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input         = is_array( $input ) ? $input : array();
				$configuration = isset( $input['configuration'] ) && is_array( $input['configuration'] ) ? $input['configuration'] : array();

				return $service->create_ticker(
					isset( $input['title'] ) ? $input['title'] : '',
					isset( $input['status'] ) ? $input['status'] : 'draft',
					isset( $input['enabled'] ) ? (bool) $input['enabled'] : false,
					$configuration
				);
			},
			'permission_callback' => static function ( $input = array() ) {
				$input         = is_array( $input ) ? $input : array();
				$post_type     = get_post_type_object( Ticker_Post_Type::POST_TYPE );
				$can_publish   = isset( $input['status'] ) ? 'publish' === $input['status'] : false;

				if ( ! $post_type || ! current_user_can( $post_type->cap->create_posts ) ) {
					return false;
				}

				if ( $can_publish && ! current_user_can( $post_type->cap->publish_posts ) ) {
					return false;
				}

				return true;
			},
			'meta'                => array( 'annotations' => Ability::CREATE ),
		);
	}

	/**
	 * Registers `update-ticker`.
	 *
	 * @return array<string,mixed>
	 */
	private function update_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'Update ticker', 'ember-news-ticker' ),
			'description'         => __( 'Update an existing ticker. Send only what changes: content, design, animation and placement merge key by key, while components and displayConditions replace the whole list, so send them complete from get-ticker. Set enabled to show or hide the ticker, and status to publish or return it to draft. Idempotent: the same call twice leaves the same state, and the response reports which keys actually changed. Use preview-ticker with a configuration object to test a change before saving it.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id'            => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'         => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'status'        => array(
						'type' => 'string',
						'enum' => array( 'draft', 'publish' ),
					),
					'enabled'       => array( 'type' => 'boolean' ),
					'configuration' => Schema_Catalog::configuration_schema(),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'id', 'title', 'status', 'statusLabel', 'enabled', 'editUrl', 'canDelete', 'configuration', 'changed' ),
				'properties' => array_merge(
					self::summary_schema()['properties'],
					array(
						'configuration' => array( 'type' => 'object' ),
						'changed'       => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					)
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input = is_array( $input ) ? $input : array();
				$id    = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
				$patch = $input;
				unset( $patch['id'] );

				if ( empty( $patch ) ) {
					return new WP_Error(
						'tickerpress_nothing_to_update',
						__( 'Provide at least one field to update: title, status, enabled or configuration.', 'ember-news-ticker' ),
						array( 'status' => 400 )
					);
				}

				return $service->update_ticker( $id, $patch );
			},
			'permission_callback' => static function ( $input = array() ) {
				$input = is_array( $input ) ? $input : array();
				$id    = isset( $input['id'] ) ? absint( $input['id'] ) : 0;

				if ( ! self::can_edit_ticker( $input ) ) {
					return false;
				}

				if ( isset( $input['status'] ) ) {
					$ticker = get_post( $id );

					if ( $ticker && $input['status'] !== $ticker->post_status && ! current_user_can( 'publish_post', $ticker->ID ) ) {
						return false;
					}
				}

				return true;
			},
			'meta'                => array( 'annotations' => Ability::WRITE ),
		);
	}

	/**
	 * Registers `delete-ticker`.
	 *
	 * @return array<string,mixed>
	 */
	private function delete_args() {
		$service = $this->service;

		return array(
			'label'               => __( 'Delete ticker', 'ember-news-ticker' ),
			'description'         => __( 'Move a ticker to the Trash, which stops it rendering immediately. The row is recoverable from the WordPress Trash until it is emptied, so this is not a permanent delete. To stop showing a ticker without removing it, call update-ticker with enabled false instead. Calling this on a ticker that is already trashed succeeds without changing anything.', 'ember-news-ticker' ),
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'id' ),
				'properties'           => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'id', 'deleted', 'alreadyTrashed' ),
				'properties' => array(
					'id'             => array( 'type' => 'integer' ),
					'deleted'        => array( 'type' => 'boolean' ),
					'alreadyTrashed' => array( 'type' => 'boolean' ),
				),
			),
			'execute_callback'    => static function ( $input = array() ) use ( $service ) {
				$input = is_array( $input ) ? $input : array();

				return $service->trash_ticker( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );
			},
			'permission_callback' => static function ( $input = array() ) {
				$input  = is_array( $input ) ? $input : array();
				$ticker = get_post( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );

				return (bool) ( $ticker && Ticker_Post_Type::POST_TYPE === $ticker->post_type && current_user_can( 'delete_post', $ticker->ID ) );
			},
			'meta'                => array( 'annotations' => Ability::DESTRUCTIVE ),
		);
	}

	/**
	 * Checks the post-type and per-post edit capability for an input id.
	 *
	 * Returns a bool only: core turns a permission-callback WP_Error into a
	 * generic error plus debug noise.
	 *
	 * @param array<string,mixed> $input Validated ability input.
	 * @return bool
	 */
	private static function can_edit_ticker( array $input ) {
		$ticker = get_post( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );

		return (bool) ( $ticker && Ticker_Post_Type::POST_TYPE === $ticker->post_type && current_user_can( 'edit_post', $ticker->ID ) );
	}

	/**
	 * Returns the JSON schema properties shared by every ticker summary.
	 *
	 * @return array<string,mixed>
	 */
	private static function summary_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'id', 'title', 'status', 'statusLabel', 'enabled', 'automaticPlacement', 'editUrl', 'canDelete' ),
			'properties' => array(
				'id'                 => array( 'type' => 'integer' ),
				'title'              => array( 'type' => 'string' ),
				'status'             => array( 'type' => 'string' ),
				'statusLabel'        => array( 'type' => 'string' ),
				'enabled'            => array( 'type' => 'boolean' ),
				'automaticPlacement' => array( 'type' => 'boolean' ),
				'editUrl'            => array( 'type' => 'string' ),
				'canDelete'          => array( 'type' => 'boolean' ),
			),
		);
	}
}
