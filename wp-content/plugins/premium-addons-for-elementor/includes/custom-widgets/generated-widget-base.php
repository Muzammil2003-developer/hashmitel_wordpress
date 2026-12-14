<?php
/**
 * Base class used to attach revision-scoped assets to generated widgets.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\CustomWidgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Generated widget base with Elementor-managed, per-widget asset dependencies.
 */
abstract class Generated_Widget_Base extends \Elementor\Widget_Base {

	/**
	 * Revision details keyed by generated class name.
	 *
	 * Elementor builds a new instance for every element on a page, so the details live on the
	 * class: each revision compiles to its own class name.
	 *
	 * @var array
	 */
	private static $revisions = array();

	/**
	 * Attach the revision's asset handles and identity before Elementor registers this widget.
	 *
	 * @param string $style_handle  Style handle.
	 * @param string $script_handle Script handle.
	 * @param int    $post_id       Custom widget record ID.
	 * @param int    $revision      Revision number.
	 * @param string $kind          Revision kind.
	 * @return void
	 */
	public function set_custom_asset_handles( $style_handle, $script_handle, $post_id, $revision, $kind ) {
		self::$revisions[ static::class ] = array(
			'style'    => $style_handle,
			'script'   => $script_handle,
			'post_id'  => absint( $post_id ),
			'revision' => absint( $revision ),
			'kind'     => sanitize_key( $kind ),
		);
	}

	/**
	 * Read one detail of this class's revision.
	 *
	 * @param string $key Detail name.
	 * @return string|int
	 */
	private function get_revision_detail( $key ) {
		return isset( self::$revisions[ static::class ][ $key ] ) ? self::$revisions[ static::class ][ $key ] : '';
	}

	/**
	 * The generated widget's own render(), renamed by the loader so render() below can wrap it.
	 *
	 * @return void
	 */
	abstract protected function render_custom_widget();

	/**
	 * Catch widget render failures and report test results without breaking Elementor.
	 *
	 * @return void
	 */
	public function render() {
		$post_id  = $this->get_revision_detail( 'post_id' );
		$revision = $this->get_revision_detail( 'revision' );
		$kind     = $this->get_revision_detail( 'kind' );
		$is_test  = 'test' === $kind;

		if ( $is_test ) {
			Manager::start_test_revision_watch( $post_id, $revision );
		}

		try {
			$this->render_custom_widget();
			Manager::record_preview_result( $post_id, $revision, $kind );
		} catch ( \Throwable $error ) {
			Manager::record_preview_result( $post_id, $revision, $kind, $error->getMessage() );

			if ( $is_test ) {
				echo '<div class="pa-custom-widget-error">' . esc_html__( 'This custom widget could not render. Review its test status and error details before publishing.', 'premium-addons-for-elementor' ) . '</div>';
			}
		}

		Manager::end_test_revision_watch();
	}

	/**
	 * Return Elementor dependencies for this widget's CSS.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return $this->add_dependency( parent::get_style_depends(), $this->get_revision_detail( 'style' ) );
	}

	/**
	 * Return Elementor dependencies for this widget's JavaScript.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return $this->add_dependency( parent::get_script_depends(), $this->get_revision_detail( 'script' ) );
	}

	/**
	 * Append a revision asset handle to Elementor's dependency list.
	 *
	 * @param array  $dependencies Existing handles.
	 * @param string $handle       Revision handle, empty when the revision has no asset.
	 * @return array
	 */
	private function add_dependency( $dependencies, $handle ) {
		if ( $handle ) {
			$dependencies[] = $handle;
		}

		return array_values( array_unique( $dependencies ) );
	}
}
