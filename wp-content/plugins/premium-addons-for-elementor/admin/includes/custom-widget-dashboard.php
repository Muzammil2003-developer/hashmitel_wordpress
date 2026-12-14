<?php
/**
 * Custom widget dashboard management.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Admin\Includes;

use PremiumAddons\Includes\CustomWidgets\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Adds management controls to the Premium Addons settings page.
 */
class Custom_Widget_Dashboard {

	/**
	 * Register the settings tab, scripts, and AJAX handlers.
	 *
	 * @return void
	 */
	public static function init() {
		$instance = new self();
		add_filter( 'pa_admin_register_tabs', array( $instance, 'register_tab' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $instance, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_pa_custom_widget_toggle', array( $instance, 'toggle_widget' ) );
		add_action( 'wp_ajax_pa_custom_widget_delete', array( $instance, 'delete_widget' ) );
	}

	/**
	 * Add the Custom Widgets settings tab.
	 *
	 * @param array $tabs Existing settings tabs.
	 * @return array
	 */
	public function register_tab( $tabs ) {
		if ( ! is_array( $tabs ) || ! Admin_Helper::check_user_can( 'manage_options' ) ) {
			return $tabs;
		}

		$slug = Admin_Helper::$page_slug;
		$tab  = array(
			'custom-widgets' => array(
				'id'       => 'custom-widgets',
				'slug'     => $slug . '#tab=custom-widgets',
				'title'    => __( 'AI Widget Builder', 'premium-addons-for-elementor' ),
				'href'     => '#tab=custom-widgets',
				'template' => PREMIUM_ADDONS_PATH . 'admin/includes/templates/custom-widgets',
			),
		);

		$position = array_search( 'ai-abilities', array_keys( $tabs ), true );

		if ( false === $position ) {
			return array_merge( $tabs, $tab );
		}

		++$position;

		return array_merge(
			array_slice( $tabs, 0, $position, true ),
			$tab,
			array_slice( $tabs, $position, null, true )
		);
	}

	/**
	 * Load dashboard behavior on Premium Addons settings pages.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_scripts( $hook ) {
		if ( false === strpos( $hook, 'premium-addons' ) ) {
			return;
		}

		wp_enqueue_script(
			'pa-custom-widget-dashboard',
			PREMIUM_ADDONS_URL . 'admin/assets/js/custom-widget-dashboard.js',
			array( 'jquery', 'pa-sweetalert' ),
			PREMIUM_ADDONS_VERSION,
			true
		);

		wp_localize_script(
			'pa-custom-widget-dashboard',
			'paCustomWidgetDashboard',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pa-custom-widget-management' ),
				'i18n'    => array(
					'deleteTitle'     => __( 'Delete this custom widget?', 'premium-addons-for-elementor' ),
					'deleteText'      => __( 'This permanently removes the widget code. Existing page content will not be changed.', 'premium-addons-for-elementor' ),
					'deleteInUseText' => __( 'This widget is used on a page. Confirming still allows deletion; existing page content will not be changed.', 'premium-addons-for-elementor' ),
					'deleteConfirm'   => __( 'Delete widget', 'premium-addons-for-elementor' ),
					'cancel'          => __( 'Cancel', 'premium-addons-for-elementor' ),
					'deleting'        => __( 'Deleting…', 'premium-addons-for-elementor' ),
					'deleted'         => __( 'Custom widget deleted.', 'premium-addons-for-elementor' ),
					'failed'          => __( 'The request failed. Please try again.', 'premium-addons-for-elementor' ),
					'copied'          => __( 'Copied', 'premium-addons-for-elementor' ),
					'statusLabels'    => array(
						'preview-failed' => __( 'Preview failed', 'premium-addons-for-elementor' ),
						'turned-off'     => __( 'Turned off', 'premium-addons-for-elementor' ),
						'update-waiting' => __( 'Update waiting', 'premium-addons-for-elementor' ),
						'draft'          => __( 'Draft', 'premium-addons-for-elementor' ),
						'published'      => __( 'Published', 'premium-addons-for-elementor' ),
					),
					'statusLines'     => array(
						/* translators: %d: test revision number. */
						'previewFailed'  => __( "Revision %d didn't render in Elementor. Ask your AI assistant to fix it.", 'premium-addons-for-elementor' ),
						'turnedOffInUse' => __( 'Hidden from the editor and the pages that use it.', 'premium-addons-for-elementor' ),
						'turnedOff'      => __( 'Hidden from the Elementor panel.', 'premium-addons-for-elementor' ),
						/* translators: 1: published revision number, 2: newer test revision number. */
						'updateWaiting'  => __( 'Pages use revision %1$d. Revision %2$d needs preview and publish.', 'premium-addons-for-elementor' ),
						/* translators: %d: test revision number. */
						'draft'          => __( 'Revision %d needs preview and publish before pages can use it.', 'premium-addons-for-elementor' ),
						/* translators: %d: published revision number. */
						'published'      => __( 'Revision %d is live.', 'premium-addons-for-elementor' ),
					),
				),
			)
		);
	}

	/**
	 * Get the dashboard status of a custom widget.
	 *
	 * @since 4.11.124
	 *
	 * @param array $widget One item from Manager::list_drafts().
	 * @return array Status key, label, and status line.
	 */
	public static function get_widget_status( $widget ) {
		if ( ! empty( $widget['last_error'] ) ) {
			return array(
				'key'   => 'preview-failed',
				'label' => __( 'Preview failed', 'premium-addons-for-elementor' ),
				/* translators: %d: test revision number. */
				'line'  => sprintf( __( "Revision %d didn't render in Elementor. Ask your AI assistant to fix it.", 'premium-addons-for-elementor' ), $widget['test_revision'] ),
			);
		}

		if ( ! $widget['enabled'] ) {
			return array(
				'key'   => 'turned-off',
				'label' => __( 'Turned off', 'premium-addons-for-elementor' ),
				'line'  => $widget['in_use'] ? __( 'Hidden from the editor and the pages that use it.', 'premium-addons-for-elementor' ) : __( 'Hidden from the Elementor panel.', 'premium-addons-for-elementor' ),
			);
		}

		if ( ! $widget['published_revision'] ) {
			return array(
				'key'   => 'draft',
				'label' => __( 'Draft', 'premium-addons-for-elementor' ),
				/* translators: %d: test revision number. */
				'line'  => sprintf( __( 'Revision %d needs preview and publish before pages can use it.', 'premium-addons-for-elementor' ), $widget['test_revision'] ),
			);
		}

		if ( $widget['test_revision'] > $widget['published_revision'] ) {
			return array(
				'key'   => 'update-waiting',
				'label' => __( 'Update waiting', 'premium-addons-for-elementor' ),
				/* translators: 1: published revision number, 2: newer test revision number. */
				'line'  => sprintf( __( 'Pages use revision %1$d. Revision %2$d needs preview and publish.', 'premium-addons-for-elementor' ), $widget['published_revision'], $widget['test_revision'] ),
			);
		}

		return array(
			'key'   => 'published',
			'label' => __( 'Published', 'premium-addons-for-elementor' ),
			/* translators: %d: published revision number. */
			'line'  => sprintf( __( 'Revision %d is live.', 'premium-addons-for-elementor' ), $widget['published_revision'] ),
		);
	}

	/**
	 * Count widgets per filter chip.
	 *
	 * @since 4.11.124
	 *
	 * @param string[] $status_keys Status key of each widget.
	 * @return int[] Count keyed by filter.
	 */
	public static function count_filters( $status_keys ) {
		$filters = array(
			'needs-attention' => array( 'preview-failed', 'update-waiting', 'draft' ),
			'published'       => array( 'published', 'update-waiting' ),
			'turned-off'      => array( 'turned-off' ),
		);

		$counts = array( 'all' => count( $status_keys ) );

		foreach ( $filters as $filter => $keys ) {
			$counts[ $filter ] = count( array_intersect( $status_keys, $keys ) );
		}

		return $counts;
	}

	/**
	 * Enable or disable a custom widget.
	 *
	 * @return void
	 */
	public function toggle_widget() {
		check_ajax_referer( 'pa-custom-widget-management', 'security' );

		if ( ! Admin_Helper::check_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change custom widgets.', 'premium-addons-for-elementor' ) ), 403 );
		}

		$post_id = isset( $_POST['widget_id'] ) && is_scalar( $_POST['widget_id'] ) ? absint( $_POST['widget_id'] ) : 0;
		$enabled = isset( $_POST['enabled'] ) && is_scalar( $_POST['enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) : '';

		if ( ! $post_id || ! in_array( $enabled, array( '0', '1' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'The custom widget setting is invalid.', 'premium-addons-for-elementor' ) ), 400 );
		}

		$result = Manager::set_enabled( $post_id, '1' === $enabled );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data()['status'] ?? 500 );
		}

		wp_send_json_success( array( 'enabled' => $result ) );
	}

	/**
	 * Delete a custom widget after the dashboard confirmation flow.
	 *
	 * @return void
	 */
	public function delete_widget() {
		check_ajax_referer( 'pa-custom-widget-management', 'security' );

		if ( ! Admin_Helper::check_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to delete custom widgets.', 'premium-addons-for-elementor' ) ), 403 );
		}

		$post_id = isset( $_POST['widget_id'] ) && is_scalar( $_POST['widget_id'] ) ? absint( $_POST['widget_id'] ) : 0;

		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => __( 'A custom widget ID is required.', 'premium-addons-for-elementor' ) ), 400 );
		}

		$result = Manager::delete_widget( $post_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $result->get_error_data()['status'] ?? 500 );
		}

		wp_send_json_success( array( 'deleted' => true ) );
	}
}
