<?php
/**
 * Get Custom Widget.
 *
 * Returns the stored source of one custom widget revision.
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
class Get_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'get-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Get Custom Widget Code', 'premium-addons-for-elementor' ),
			'description'         => __( 'Gets the code of a custom widget so it can be updated.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'widget_id' ),
				'properties'           => array(
					'widget_id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The stable ID returned by premium-addons/list-custom-widgets. Call this before premium-addons/update-custom-widget, edit only what the user asked to change, and keep the rest of the PHP, CSS, and JavaScript as returned.', 'premium-addons-for-elementor' ),
					),
					'revision'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Revision number to read. Omit it to read the newest test revision, which the next update builds on.', 'premium-addons-for-elementor' ),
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
					'slug'               => array(
						'type'        => 'string',
						'description' => __( 'Unique widget slug.', 'premium-addons-for-elementor' ),
					),
					'type'               => array(
						'type'        => 'string',
						'description' => __( 'Elementor widget type key.', 'premium-addons-for-elementor' ),
					),
					'revision'           => array(
						'type'        => 'integer',
						'description' => __( 'Revision number of the returned source.', 'premium-addons-for-elementor' ),
					),
					'test_revision'      => array(
						'type'        => 'integer',
						'description' => __( 'Latest test revision number.', 'premium-addons-for-elementor' ),
					),
					'published_revision' => array(
						'type'        => 'integer',
						'description' => __( 'Currently active published revision number, or 0 if unpublished.', 'premium-addons-for-elementor' ),
					),
					'php'                => array(
						'type'        => 'string',
						'description' => __( 'PHP source of the Elementor Widget_Base class.', 'premium-addons-for-elementor' ),
					),
					'css'                => array(
						'type'        => 'string',
						'description' => __( 'Widget CSS.', 'premium-addons-for-elementor' ),
					),
					'js'                 => array(
						'type'        => 'string',
						'description' => __( 'Widget JavaScript.', 'premium-addons-for-elementor' ),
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
	 * Return the stored source of one revision.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		if ( ! isset( $input['widget_id'] ) || ! is_numeric( $input['widget_id'] ) ) {
			return new \WP_Error( 'premium_addons_missing_widget_id', __( 'Provide a custom widget ID.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		return Manager::get_revision_source( absint( $input['widget_id'] ), isset( $input['revision'] ) ? absint( $input['revision'] ) : 0 );
	}
}
