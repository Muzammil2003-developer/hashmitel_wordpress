<?php
/**
 * Create Custom Widget.
 *
 * Stores a validated Elementor widget as an unpublished test draft.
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
class Create_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'create-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Create Custom Widget Draft', 'premium-addons-for-elementor' ),
			'description'         => __( 'Creates a custom Elementor widget as an unpublished draft to preview in the editor.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'title', 'slug', 'php', 'css', 'js' ),
				'properties'           => array(
					'title' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 80,
						'description' => __( 'The human-readable name shown in the Elementor widget panel. Before proposing a custom widget, check premium-addons/list-available-elements and use an installed widget when one fits. Only when none fits, explain the proposal and get the user\'s explicit approval before calling this ability. After creation, ask an administrator to preview the draft; publishing is a separate step that needs their explicit approval.', 'premium-addons-for-elementor' ),
					),
					'slug'  => array(
						'type'        => 'string',
						'minLength'   => 2,
						'maxLength'   => 40,
						'description' => __( 'A unique lowercase kebab-case slug. The widget get_name() method must return pa-custom-{slug}; for example, slug product-card means get_name() returns pa-custom-product-card.', 'premium-addons-for-elementor' ),
					),
					'php'   => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200000,
						'description' => __( 'Never create a dynamic-data widget, such as one that queries posts or products, even if Premium Addons Pro is installed. Refuse, and tell the user dynamic-data widgets are coming soon in Premium Addons Pro. This is a workflow boundary, not a sandbox: the PHP can still query WordPress APIs and runs with WordPress privileges. PHP for one Elementor Widget_Base class.', 'premium-addons-for-elementor' ),
					),
					'css'   => array(
						'type'        => 'string',
						'maxLength'   => 100000,
						'description' => __( 'Optional widget CSS, without style tags.', 'premium-addons-for-elementor' ),
					),
					'js'    => array(
						'type'        => 'string',
						'maxLength'   => 100000,
						'description' => __( 'Optional widget JavaScript, without script tags. It runs on pages that use the widget and inside the Elementor editor preview, where widget markup is re-rendered after every change, so bind events with delegated listeners on document. Inside the editor preview, elements fail instanceof Element checks; test for methods such as closest() instead.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'        => 'object',
				'description' => __( 'The saved test draft and instructions for previewing it in Elementor.', 'premium-addons-for-elementor' ),
				'properties'  => array(
					'id'                   => array(
						'type'        => 'integer',
						'description' => __( 'Stable custom widget record ID.', 'premium-addons-for-elementor' ),
					),
					'title'                => array(
						'type'        => 'string',
						'description' => __( 'Widget title.', 'premium-addons-for-elementor' ),
					),
					'slug'                 => array(
						'type'        => 'string',
						'description' => __( 'Unique widget slug.', 'premium-addons-for-elementor' ),
					),
					'type'                 => array(
						'type'        => 'string',
						'description' => __( 'Elementor widget type key.', 'premium-addons-for-elementor' ),
					),
					'status'               => array(
						'type'        => 'string',
						'description' => __( 'Always test for a newly created widget.', 'premium-addons-for-elementor' ),
					),
					'test_revision'        => array(
						'type'        => 'integer',
						'description' => __( 'The initial test revision number.', 'premium-addons-for-elementor' ),
					),
					'preview_instructions' => array(
						'type'        => 'string',
						'description' => __( 'How an administrator or editor can preview this draft in Elementor.', 'premium-addons-for-elementor' ),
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
	 * Create a validated draft.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		foreach ( array( 'title', 'slug', 'php', 'css', 'js' ) as $field ) {
			if ( ! isset( $input[ $field ] ) || ! is_string( $input[ $field ] ) ) {
				return new \WP_Error( 'premium_addons_missing_' . $field, __( 'Provide a title, slug, and PHP, CSS, and JavaScript source as strings. CSS and JavaScript may be empty.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		foreach ( array( 'title', 'php' ) as $field ) {
			if ( '' === trim( $input[ $field ] ) ) {
				return new \WP_Error( 'premium_addons_missing_' . $field, __( 'A title and PHP source are required.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		if ( 80 < strlen( $input['title'] ) ) {
			return new \WP_Error( 'premium_addons_invalid_title', __( 'The widget title must be 80 characters or fewer.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$slug = $input['slug'];

		if ( 40 < strlen( $slug ) || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
			return new \WP_Error( 'premium_addons_invalid_slug', __( 'The widget slug must be 40 characters or fewer and use lowercase letters, numbers, and single hyphens only.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$post_id = Manager::create_draft(
			array(
				'title' => $input['title'],
				'slug'  => $slug,
				'php'   => $input['php'],
				'css'   => $input['css'],
				'js'    => $input['js'],
			)
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return array(
			'id'                   => (int) $post_id,
			'title'                => get_the_title( $post_id ),
			'slug'                 => $slug,
			'type'                 => 'pa-custom-' . $slug,
			'status'               => 'test',
			'test_revision'        => 1,
			'preview_instructions' => __( 'Open any page in Elementor as an administrator or editor. Find this widget in the Premium Addons category, drag it onto the canvas, and preview it there. Draft PHP, CSS, and JavaScript load only in authenticated Elementor editor preview requests.', 'premium-addons-for-elementor' ),
		);
	}
}
