<?php
/**
 * Publish Custom Widget.
 *
 * Makes a successfully previewed test revision available to visitors.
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
class Publish_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'publish-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Publish Custom Widget Revision', 'premium-addons-for-elementor' ),
			'description'         => __( 'Publishes a previewed custom widget revision so visitors see it.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'widget_id', 'test_revision' ),
				'properties'           => array(
					'widget_id'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The custom widget ID returned by the create, update, or list ability.', 'premium-addons-for-elementor' ),
					),
					'test_revision' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The exact test revision number that an administrator previewed successfully in Elementor and explicitly confirmed publishing. Publishing is separate from creating or updating a widget.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'                 => array(
						'type'        => 'integer',
						'description' => __( 'Stable custom widget ID.', 'premium-addons-for-elementor' ),
					),
					'title'              => array(
						'type'        => 'string',
						'description' => __( 'Widget title.', 'premium-addons-for-elementor' ),
					),
					'type'               => array(
						'type'        => 'string',
						'description' => __( 'Elementor widget type key.', 'premium-addons-for-elementor' ),
					),
					'published_revision' => array(
						'type'        => 'integer',
						'description' => __( 'New published revision number.', 'premium-addons-for-elementor' ),
					),
					'status'             => array(
						'type'        => 'string',
						'description' => __( 'Published lifecycle status.', 'premium-addons-for-elementor' ),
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
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		);
	}

	/**
	 * Publish the requested test revision.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		foreach ( array( 'widget_id', 'test_revision' ) as $field ) {
			if ( empty( $input[ $field ] ) ) {
				return new \WP_Error( 'premium_addons_missing_' . $field, __( 'A widget ID and test revision number are required.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		return Manager::publish_draft( absint( $input['widget_id'] ), absint( $input['test_revision'] ) );
	}
}
