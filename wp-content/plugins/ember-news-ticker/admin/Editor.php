<?php
/**
 * TickerPress ticker editor integration.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin;

use TickerPress\Post_Types\Ticker_Post_Type;
use TickerPress\Icons\Label_Icon_Registry;
use TickerPress\Data\Schema;
use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mounts the React options application on ticker edit screens.
 */
final class Editor {

	/**
	 * Registers WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'edit_form_after_title', array( $this, 'render' ) );
		add_action( 'submitpost_box', array( $this, 'render_feature_suggestion_link' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'save_configuration_before_post' ), 20, 4 );
		add_action( 'admin_notices', array( $this, 'render_save_notice' ) );
	}

	/**
	 * Enqueues the editor and preview-animation assets only for the ticker CPT.
	 *
	 * Frontend assets are enqueued here only for the live editor preview. Public
	 * assets are loaded by the shared renderer when a ticker is rendered.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || Ticker_Post_Type::POST_TYPE !== $screen->post_type ) {
			return;
		}

		// Load the complete WordPress editor runtime, including TinyMCE and its styles.
		wp_enqueue_editor();

		$asset_path = TICKERPRESS_DIR . 'assets/build/editor.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;
		$ticker_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor context.
		if ( ! $ticker_id ) {
			global $post;
			$ticker_id = $post instanceof \WP_Post ? (int) $post->ID : 0;
		}

		// A new ticker screen holds a WordPress auto-draft. It has an ID, but the
		// ticker is not saved yet, so its shortcode and block placements do not
		// exist until the first save turns that auto-draft into a real draft.
		$ticker_status = $ticker_id ? get_post_status( $ticker_id ) : '';

		$configuration       = Schema::defaults();
		$configuration_error = '';
		if ( $ticker_id ) {
			$ticker = get_post( $ticker_id );
			$stored_configuration = get_post_meta(
				$ticker_id,
				\TickerPress\Data\Ticker_Repository::META_KEY,
				true
			);
			if ( $ticker && 'auto-draft' === $ticker->post_status && empty( $stored_configuration ) ) {
				$configuration['components'] = Schema::sample_components();
			} else {
				$loaded_configuration = \tickerpress()->get_ticker_repository()->get_configuration( $ticker_id );
				if ( is_wp_error( $loaded_configuration ) ) {
					$configuration_error = $loaded_configuration->get_error_message();
				} else {
					$configuration = $loaded_configuration;
				}
			}
		}

		/**
		 * Filters whether compatible Pro editor features are available.
		 *
		 * Runs during asset enqueueing after plugins_loaded; availability is
		 * independent of licensing.
		 *
		 * @since 0.1.0
		 * @param bool $available Whether Pro components may be added in the editor.
		 */
		$pro_available = (bool) apply_filters( 'tickerpress_editor_pro_available', false );
		$pro_active = (bool) apply_filters( 'tickerpress_editor_pro_active', false );

		/**
		 * Filters the Pro editor features supplied by compatible add-ons.
		 *
		 * Feature keys let the editor expose an installed component without
		 * assuming every Pro feature is available.
		 *
		 * @since 0.1.0
		 * @param array<string, bool> $features Available Pro editor features.
		 */
		$pro_features = (array) apply_filters( 'tickerpress_editor_pro_features', array() );
		$animation_options = (array) apply_filters(
			'tickerpress_editor_animation_options',
			array(
				array( 'value' => 'continuous', 'label' => __( 'Continuous scroll', 'ember-news-ticker' ) ),
				array( 'value' => 'slide', 'label' => __( 'Slide', 'ember-news-ticker' ) ),
				array( 'value' => 'fade', 'label' => __( 'Fade', 'ember-news-ticker' ) ),
			)
		);
		$registered_animations = wp_list_pluck( $animation_options, 'value' );
		$pro_animations        = array(
			'reveal'     => __( 'Horizontal reveal', 'ember-news-ticker' ),
			'typewriter' => __( 'Typewriter', 'ember-news-ticker' ),
		);
		foreach ( $pro_animations as $value => $label ) {
			if ( ! in_array( $value, $registered_animations, true ) ) {
				$animation_options[] = array(
					'value'    => $value,
					/* translators: %s: Animation name. */
					'label'    => sprintf( __( '%s (Pro)', 'ember-news-ticker' ), $label ),
					'disabled' => true,
				);
			}
		}

		if ( ! empty( $pro_features['promo'] ) ) {
			wp_enqueue_media();
		}

		wp_enqueue_style(
			'tickerpress-editor',
			TICKERPRESS_URL . 'assets/build/editor.css',
			array( 'wp-components' ),
			$asset['version']
		);
		$frontend_asset_path = TICKERPRESS_DIR . 'assets/build/index.asset.php';
		$frontend_asset = file_exists( $frontend_asset_path ) ? require $frontend_asset_path : array( 'dependencies' => array(), 'version' => $asset['version'] );
		wp_enqueue_script(
			'tickerpress-frontend-preview',
			TICKERPRESS_URL . 'assets/build/index.js',
			$frontend_asset['dependencies'],
			$frontend_asset['version'],
			true
		);
		wp_enqueue_style(
			'tickerpress-frontend-preview',
			TICKERPRESS_URL . 'assets/build/index.css',
			array( 'tickerpress-editor' ),
			$asset['version']
		);

		wp_enqueue_script(
			'tickerpress-editor',
			TICKERPRESS_URL . 'assets/build/editor.js',
			array_unique( array_merge( $asset['dependencies'], array( 'editor' ) ) ),
			$asset['version'],
			true
		);

		wp_localize_script(
			'tickerpress-editor',
			'tickerpressEditor',
			array(
				'labelIcons'        => Label_Icon_Registry::all(),
				'tickerId'          => $ticker_id,
				'tickerStatus'      => is_string( $ticker_status ) ? $ticker_status : '',
				'previewPath'       => $ticker_id ? '/tickerpress/v1/tickers/' . $ticker_id . '/preview' : '',
				'proAvailable'      => $pro_available,
				'proActive'         => $pro_active,
				'proFeatures'       => $pro_features,
				'siteTimezone'      => wp_timezone_string(),
				'animationOptions'  => $animation_options,
				'schemaVersion'        => Schema::VERSION,
				'configuration'        => $configuration,
				'configurationDefaults' => Schema::defaults(),
				'configurationError'   => $configuration_error,
				'componentDefaults' => Schema::component_defaults(),
				'extraTypes'        => \TickerPress\Extras\Configuration::catalogue(),
				'newsletter'        => REST\Newsletter_Controller::editor_config(),
			)
		);

		wp_set_script_translations( 'tickerpress-editor', 'ember-news-ticker', TICKERPRESS_DIR . 'languages' );
	}

	/**
	 * Renders the React editor mount point after the post title.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render( $post ) {
		if ( Ticker_Post_Type::POST_TYPE !== $post->post_type ) {
			return;
		}

		?>
		<?php wp_nonce_field( 'tickerpress_save_configuration', 'tickerpress_configuration_nonce', false ); ?>
		<input type="hidden" id="tickerpress-configuration-payload" name="tickerpress_configuration" value="">
		<div id="tickerpress-editor-root">
			<p><?php esc_html_e( 'Loading ticker options…', 'ember-news-ticker' ); ?></p>
			<noscript><?php esc_html_e( 'Ember News Ticker requires JavaScript to display ticker options.', 'ember-news-ticker' ); ?></noscript>
		</div>
		<?php
	}

	/**
	 * Provides the feedback link for placement below the core Publish box.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render_feature_suggestion_link( $post ) {
		if ( Ticker_Post_Type::POST_TYPE !== $post->post_type ) {
			return;
		}

		$url = 'https://emberwp.com/ent-feature-suggestions/?utm_source=ember-news-ticker&utm_medium=plugin&utm_campaign=feature-suggestions&utm_content=ticker-editor';

		?>
		<p id="tickerpress-feature-suggestion" hidden>
			<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Suggest a Feature', 'ember-news-ticker' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'ember-news-ticker' ); ?></span>
			</a>
		</p>
		<?php
	}

	/**
	 * Saves the configuration before WordPress applies a requested publication status.
	 *
	 * The classic editor submits ticker settings and post fields in one request.
	 * Persisting the validated configuration in this pre-insert filter ensures
	 * status-transition hooks cannot observe a newly published ticker before its
	 * options are saved. On validation failure, a draft is not published.
	 *
	 * @param array<string,mixed> $data                Sanitized post data.
	 * @param array<string,mixed> $postarr             Post data.
	 * @param array<string,mixed> $unsanitized_postarr Original post data.
	 * @param bool                $update              Whether this is an update.
	 * @return array<string,mixed>
	 */
	public function save_configuration_before_post( $data, $postarr, $unsanitized_postarr, $update ) {
		unset( $unsanitized_postarr, $update );
		if ( empty( $data['post_type'] ) || Ticker_Post_Type::POST_TYPE !== $data['post_type'] || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! isset( $_POST['tickerpress_configuration_nonce'] ) ) {
			return $data;
		}

		$ticker_id = isset( $postarr['ID'] ) ? absint( $postarr['ID'] ) : 0;
		$error     = null;
		$nonce = is_string( $_POST['tickerpress_configuration_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['tickerpress_configuration_nonce'] ) ) : '';
		if ( ! $ticker_id || ! wp_verify_nonce( $nonce, 'tickerpress_save_configuration' ) ) {
			$error = new WP_Error( 'tickerpress_invalid_editor_nonce', __( 'Ticker options could not be saved because the editor session could not be verified.', 'ember-news-ticker' ) );
		} elseif ( ! current_user_can( 'edit_post', $ticker_id ) ) {
			$error = new WP_Error( 'tickerpress_cannot_edit_ticker', __( 'You are not allowed to edit this ticker.', 'ember-news-ticker' ) );
		} elseif ( ! isset( $_POST['tickerpress_configuration'] ) || ! is_string( $_POST['tickerpress_configuration'] ) ) {
			$error = new WP_Error( 'tickerpress_missing_editor_configuration', __( 'Ticker options were missing or exceeded the allowed size.', 'ember-news-ticker' ) );
		} else {
			// Decode intact JSON; the repository validates and sanitizes every configuration field before saving.
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Text sanitization would corrupt JSON and authored HTML before schema validation.
			$configuration_json = wp_unslash( $_POST['tickerpress_configuration'] );
			$raw_configuration = strlen( $configuration_json ) <= 2000000 ? json_decode( $configuration_json, true, 64 ) : null;
			if ( strlen( $configuration_json ) > 2000000 ) {
				$error = new WP_Error( 'tickerpress_missing_editor_configuration', __( 'Ticker options were missing or exceeded the allowed size.', 'ember-news-ticker' ) );
			} elseif ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $raw_configuration ) ) {
				$error = new WP_Error( 'tickerpress_invalid_editor_configuration', __( 'Ticker options could not be read. Your ticker settings were not saved.', 'ember-news-ticker' ) );
			} else {
				$saved = \tickerpress()->get_ticker_repository()->save_configuration( $ticker_id, $raw_configuration );
				if ( is_wp_error( $saved ) ) {
					$error = $saved;
				}
			}
		}

		$notice_key = $this->get_save_notice_key();
		if ( $error ) {
			set_transient( $notice_key, $error->get_error_message(), MINUTE_IN_SECONDS );
			$current_post = get_post( $ticker_id );
			if ( $current_post && in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) && ! in_array( $current_post->post_status, array( 'publish', 'future', 'private' ), true ) ) {
				$data['post_status'] = 'draft';
			}
		} else {
			delete_transient( $notice_key );
		}

		return $data;
	}

	/**
	 * Renders one escaped, user-specific ticker save error.
	 *
	 * @return void
	 */
	public function render_save_notice() {
		$screen = get_current_screen();
		if ( ! $screen || Ticker_Post_Type::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$key     = $this->get_save_notice_key();
		$message = get_transient( $key );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $key );
		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Gets the transient key for the current user's next editor notice.
	 *
	 * @return string
	 */
	private function get_save_notice_key() {
		return 'tickerpress_editor_save_error_' . get_current_user_id();
	}
}
