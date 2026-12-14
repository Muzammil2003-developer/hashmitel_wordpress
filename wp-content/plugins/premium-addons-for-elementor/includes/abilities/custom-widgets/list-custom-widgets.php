<?php
/**
 * List Custom Widgets.
 *
 * Lists draft custom widgets available for preview and later update.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\CustomWidgets;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Includes\CustomWidgets\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 */
class List_Custom_Widgets implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'list-custom-widgets';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'List Custom Widget Drafts', 'premium-addons-for-elementor' ),
			'description'         => __( 'Lists custom widgets and their status.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(),
			),
			'output_schema'       => array(
				'type'        => 'object',
				'description' => __( 'Custom widget test drafts. PHP, CSS, and JavaScript source are omitted; read them with premium-addons/get-custom-widget.', 'premium-addons-for-elementor' ),
				'properties'  => array(
					'widgets' => array(
						'type'        => 'array',
						'description' => __( 'Up to 100 newest custom widget drafts.', 'premium-addons-for-elementor' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'                 => array(
									'type'        => 'integer',
									'description' => __( 'Stable custom widget record ID.', 'premium-addons-for-elementor' ),
								),
								'title'              => array(
									'type'        => 'string',
									'description' => __( 'Widget title.', 'premium-addons-for-elementor' ),
								),
								'slug'               => array(
									'type'        => 'string',
									'description' => __( 'Unique widget slug.', 'premium-addons-for-elementor' ),
								),
								'type'               => array(
									'type'        => 'string',
									'description' => __( 'Elementor widget type key.', 'premium-addons-for-elementor' ),
								),
								'status'             => array(
									'type'        => 'string',
									'description' => __( 'Draft lifecycle state.', 'premium-addons-for-elementor' ),
								),
								'date'               => array(
									'type'        => 'string',
									'description' => __( 'Draft creation time in ISO 8601 format.', 'premium-addons-for-elementor' ),
								),
								'last_error'         => array(
									'type'        => 'string',
									'description' => __( 'Most recent editor-preview failure, when the draft could not load.', 'premium-addons-for-elementor' ),
								),
								'test_revision'      => array(
									'type'        => 'integer',
									'description' => __( 'Latest test revision number.', 'premium-addons-for-elementor' ),
								),
								'published_revision' => array(
									'type'        => 'integer',
									'description' => __( 'Currently active published revision number, or 0 if unpublished.', 'premium-addons-for-elementor' ),
								),
								'enabled'            => array(
									'type'        => 'boolean',
									'description' => __( 'Whether the custom widget is enabled in Elementor.', 'premium-addons-for-elementor' ),
								),
								'in_use'             => array(
									'type'        => 'boolean',
									'description' => __( 'Whether an Elementor document currently contains this widget type.', 'premium-addons-for-elementor' ),
								),
							),
						),
					),
				),
			),
			'permission_callback' => function () {
				return Admin_Helper::check_user_can( 'manage_options' );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);
	}

	/**
	 * Return stored draft metadata.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		return array( 'widgets' => Manager::list_drafts() );
	}
}
