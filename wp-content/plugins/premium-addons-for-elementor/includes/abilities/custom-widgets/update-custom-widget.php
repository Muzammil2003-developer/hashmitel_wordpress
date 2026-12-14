<?php
/**
 * Update Custom Widget.
 *
 * Stores a new test revision while keeping the published revision active.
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
class Update_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'update-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Update Custom Widget (Test Revision)', 'premium-addons-for-elementor' ),
			'description'         => __( 'Saves a new test revision of a custom widget; the published version stays live until you publish the new one.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'widget_id', 'php', 'css', 'js' ),
				'properties'           => array(
					'widget_id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The stable ID returned by premium-addons/create-custom-widget or premium-addons/list-custom-widgets. First read the current source with premium-addons/get-custom-widget and change only what the user asked for. Explain the requested changes and get the user\'s explicit approval before calling this ability. The published revision stays active until an administrator previews the new revision and separately confirms publishing it.', 'premium-addons-for-elementor' ),
					),
					'php'       => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200000,
						'description' => __( 'Never turn a widget into a dynamic-data widget, such as one that queries posts or products, even if Premium Addons Pro is installed. Refuse, and tell the user dynamic-data widgets are coming soon in Premium Addons Pro. This is a workflow boundary, not a sandbox: the PHP can still query WordPress APIs and runs with WordPress privileges. The complete replacement PHP class, based on the source returned by premium-addons/get-custom-widget.', 'premium-addons-for-elementor' ),
					),
					'css'       => array(
						'type'        => 'string',
						'maxLength'   => 100000,
						'description' => __( 'Replacement CSS for this test revision, without style tags. Elementor style-control selectors override this CSS, so when the widget has a style control for the property you are changing, change that control\'s default in the PHP instead of adding CSS.', 'premium-addons-for-elementor' ),
					),
					'js'        => array(
						'type'        => 'string',
						'maxLength'   => 100000,
						'description' => __( 'Replacement JavaScript for this test revision, without script tags. It runs on pages that use the widget and inside the Elementor editor preview, where widget markup is re-rendered after every change, so bind events with delegated listeners on document. Inside the editor preview, elements fail instanceof Element checks; test for methods such as closest() instead.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'                   => array(
						'type'        => 'integer',
						'description' => __( 'Stable custom widget ID.', 'premium-addons-for-elementor' ),
					),
					'test_revision'        => array(
						'type'        => 'integer',
						'description' => __( 'New test revision number.', 'premium-addons-for-elementor' ),
					),
					'published_revision'   => array(
						'type'        => 'integer',
						'description' => __( 'Published revision still active for visitors, or 0 if none is published.', 'premium-addons-for-elementor' ),
					),
					'status'               => array(
						'type'        => 'string',
						'description' => __( 'Always test after an AI update.', 'premium-addons-for-elementor' ),
					),
					'preview_instructions' => array(
						'type'        => 'string',
						'description' => __( 'How to preview the new test revision before publishing.', 'premium-addons-for-elementor' ),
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
	 * Store a new, unpublished test revision.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		foreach ( array( 'widget_id', 'php', 'css', 'js' ) as $field ) {
			if ( ! isset( $input[ $field ] ) || ( 'widget_id' === $field ? ! is_numeric( $input[ $field ] ) : ! is_string( $input[ $field ] ) ) ) {
				return new \WP_Error( 'premium_addons_missing_' . $field, __( 'Provide a widget ID and replacement PHP, CSS, and JavaScript source.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		$revision = Manager::update_draft(
			absint( $input['widget_id'] ),
			array(
				'php' => $input['php'],
				'css' => $input['css'],
				'js'  => $input['js'],
			)
		);

		if ( is_wp_error( $revision ) ) {
			return $revision;
		}

		return array(
			'id'                   => absint( $input['widget_id'] ),
			'test_revision'        => $revision,
			'published_revision'   => Manager::get_published_revision( absint( $input['widget_id'] ) ),
			'status'               => 'test',
			'preview_instructions' => __( 'Open a page in Elementor as an administrator or editor. The newest test revision appears under the widget’s existing type. The currently published version remains active for visitors until the administrator separately publishes this revision.', 'premium-addons-for-elementor' ),
		);
	}
}
