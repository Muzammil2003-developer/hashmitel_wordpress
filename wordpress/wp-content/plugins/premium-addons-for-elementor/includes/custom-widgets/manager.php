<?php
/**
 * Custom widget draft storage and editor-only registration.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\CustomWidgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Stores generated widget drafts and registers them only in an authorized Elementor editor.
 */
class Manager {

	const POST_TYPE               = 'pa_custom_widget';
	const META_SLUG               = '_pa_custom_widget_slug';
	const META_PREVIEW_ERROR      = '_pa_custom_widget_preview_error';
	const META_ENABLED            = '_pa_custom_widget_enabled';
	const META_TEST_REVISION      = '_pa_custom_widget_test_revision';
	const META_PUBLISHED_REVISION = '_pa_custom_widget_published_revision';
	const META_PREVIEWED_REVISION = '_pa_custom_widget_previewed_revision';
	const META_FATAL_REVISION     = '_pa_custom_widget_fatal_revision';
	const MAX_ASSET_LENGTH        = 100000;

	/**
	 * Lowercase function, method, constant, and class names the validator rejects. Names only, never called.
	 */
	const BLOCKED_NAMES = array(
		// Code execution and process control.
		'assert',
		'exec',
		'passthru',
		'popen',
		'shell_exec',
		'system',
		'dl',
		'create_function',
		'mb_ereg_replace',
		'mb_eregi_replace',
		'extract',
		'phpinfo',
		// Callbacks invoked by name.
		'call_user_func',
		'call_user_func_array',
		'forward_static_call',
		'forward_static_call_array',
		'register_shutdown_function',
		'register_tick_function',
		'set_error_handler',
		'set_exception_handler',
		'spl_autoload_register',
		'header_register_callback',
		'session_set_save_handler',
		'preg_replace_callback_array',
		'filter_callback',
		// Object injection.
		'unserialize',
		'maybe_unserialize',
		// Filesystem.
		'file_put_contents',
		'file_get_contents',
		'file',
		'readfile',
		'fpassthru',
		'highlight_file',
		'show_source',
		'parse_ini_file',
		'fopen',
		'tmpfile',
		'tempnam',
		'unlink',
		'rmdir',
		'mkdir',
		'rename',
		'copy',
		'touch',
		'link',
		'symlink',
		'chmod',
		'chown',
		'chgrp',
		'scandir',
		'glob',
		'opendir',
		'move_uploaded_file',
		'splfileobject',
		'splfileinfo',
		'spltempfileobject',
		'directoryiterator',
		'filesystemiterator',
		'recursivedirectoryiterator',
		'globiterator',
		'ziparchive',
		'phar',
		'phardata',
		// Network, mail, and runtime configuration.
		'fsockopen',
		'pfsockopen',
		'download_url',
		'mail',
		'wp_mail',
		'soapclient',
		'ini_set',
		'ini_alter',
		'ini_restore',
		'set_include_path',
		'putenv',
		// Database connections.
		'pdo',
		'mysqli',
		// Decoding helpers used to hide code.
		'base64_decode',
		'str_rot13',
		'gzinflate',
		'gzuncompress',
		'gzdecode',
		'hex2bin',
		'convert_uudecode',
		// WordPress users, roles, and authentication.
		'wp_create_user',
		'add_role',
		'remove_role',
		'set_role',
		'add_cap',
		'remove_cap',
		'grant_super_admin',
		'reset_password',
		'wp_publish_post',
	);

	/**
	 * Name families the validator rejects: process, socket, HTTP, reflection, WordPress write APIs, and by-name callback sorts.
	 */
	const BLOCKED_NAME_PATTERN = '/^(?:proc_|pcntl_|posix_|curl_|socket_|stream_socket_|ftp_|wp_remote_|wp_safe_remote_|reflection|wp_set_|wp_(?:insert|update|delete|trash)_|array_(?:udiff|uintersect|diff_u|intersect_u))|^(?:add|update|delete)_(?:\w+_)?(?:meta|metadata|option)$/';

	/**
	 * Functions that take a callback, mapped to the callback's one-based argument position.
	 */
	const CALLBACK_ARGUMENTS = array(
		'array_map'                => 1,
		'ob_start'                 => 1,
		'fromcallable'             => 1,
		'array_filter'             => 2,
		'array_reduce'             => 2,
		'array_walk'               => 2,
		'array_walk_recursive'     => 2,
		'usort'                    => 2,
		'uasort'                   => 2,
		'uksort'                   => 2,
		'iterator_apply'           => 2,
		'preg_replace_callback'    => 2,
		'mb_ereg_replace_callback' => 2,
		'add_action'               => 2,
		'add_filter'               => 2,
		'add_shortcode'            => 2,
	);

	/**
	 * Functions whose result is safe to output.
	 */
	const ESCAPING_FUNCTIONS = array(
		'esc_html',
		'esc_html__',
		'esc_html_x',
		'esc_attr',
		'esc_attr__',
		'esc_attr_x',
		'esc_url',
		'esc_textarea',
		'esc_js',
		'wp_kses',
		'wp_kses_post',
		'absint',
		'intval',
	);

	/**
	 * Post ID and revision of the test revision currently running, so a fatal error can be traced to it.
	 *
	 * @var int[]
	 */
	private static $loading_test_revision = array();

	/**
	 * Whether the fatal-error shutdown handler is registered for this request.
	 *
	 * @var bool
	 */
	private static $fatal_handler_registered = false;

	/**
	 * Register storage and Elementor hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 0 );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ), 20 );
	}

	/**
	 * Register private records used to own each generated widget.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'public'              => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Explain why this site or user cannot author custom widgets, or return null when authoring is allowed.
	 *
	 * Published widgets keep loading either way; only create, update, and publish are gated.
	 *
	 * @return \WP_Error|null
	 */
	public static function get_authoring_block() {
		if ( is_multisite() ) {
			return new \WP_Error( 'premium_addons_not_initialized_multisite', __( 'Custom widgets are disabled on multisite in this version. Existing published widgets keep working.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) );
		}

		// Core's rule for who may put PHP on the site: refused by DISALLOW_FILE_EDIT, DISALLOW_FILE_MODS, and for non-super-admins on multisite.
		if ( ! current_user_can( 'edit_plugins' ) ) {
			return new \WP_Error( 'premium_addons_not_initialized_edit_plugins', __( 'Custom widgets cannot be created, updated, or published because PHP editing is disabled on this site (DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS) or your account cannot edit plugins. Existing published widgets keep working.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) );
		}

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return new \WP_Error( 'premium_addons_not_initialized_unfiltered_html', __( 'Custom widgets cannot be created, updated, or published because unfiltered HTML is not allowed for your account on this site (DISALLOW_UNFILTERED_HTML or a missing unfiltered_html capability). Existing published widgets keep working.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) );
		}

		return null;
	}

	/**
	 * Create a draft record and its protected PHP file.
	 *
	 * @param array $data Draft fields.
	 * @return int|\WP_Error
	 */
	public static function create_draft( $data ) {
		$authoring_block = self::get_authoring_block();

		if ( $authoring_block ) {
			return $authoring_block;
		}

		$slug       = sanitize_title( $data['slug'] );
		$title      = sanitize_text_field( $data['title'] );
		$php_source = self::validate_php( $data['php'], $slug );

		if ( is_wp_error( $php_source ) ) {
			return $php_source;
		}

		$assets_error = self::validate_assets( $data['css'], $data['js'] );

		if ( is_wp_error( $assets_error ) ) {
			return $assets_error;
		}

		if ( self::slug_exists( $slug ) ) {
			return new \WP_Error(
				'premium_addons_invalid_slug',
				__( 'A custom widget already uses this slug. Choose a different slug.', 'premium-addons-for-elementor' ),
				array( 'status' => 409 )
			);
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $title,
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$revision   = 1;
		$class_name = self::get_class_name( $post_id, $revision, 'test' );
		$php_file   = self::get_php_file( $post_id, $revision, 'test' );

		if ( ! self::write_protected_php( $php_file, self::compile_php( $php_source, $class_name ) ) ) {
			self::delete_generated_files( $post_id );
			wp_delete_post( $post_id, true );

			return new \WP_Error(
				'premium_addons_custom_widget_data_unavailable',
				__( 'The protected custom widget storage could not be prepared. No draft was saved.', 'premium-addons-for-elementor' ),
				array( 'status' => 500 )
			);
		}

		$slug_saved          = update_post_meta( $post_id, self::META_SLUG, $slug );
		$revision_saved      = self::save_revision( $post_id, $revision, $php_source, $data['css'], $data['js'] );
		$test_revision_saved = update_post_meta( $post_id, self::META_TEST_REVISION, $revision );

		if ( false === $slug_saved || false === $revision_saved || false === $test_revision_saved ) {
			self::delete_generated_files( $post_id );
			wp_delete_post( $post_id, true );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The custom widget record could not be saved. No draft was kept.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return $post_id;
	}

	/**
	 * Store one revision's source.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $php      Validated PHP source.
	 * @param string $css      CSS source.
	 * @param string $js       JavaScript source.
	 * @return int|false
	 */
	private static function save_revision( $post_id, $revision, $php, $css, $js ) {
		$revision_data = array(
			'revision' => $revision,
			'php'      => $php,
			'css'      => $css,
			'js'       => $js,
		);

		// Post meta APIs unslash their input; without this, every backslash in the source (\Elementor\..., CSS escapes, JS regexes) is lost.
		return add_post_meta( $post_id, self::get_revision_meta_key( $revision ), wp_slash( $revision_data ), true );
	}

	/**
	 * Validate generated CSS and JavaScript before they are stored.
	 *
	 * @param string $css CSS source.
	 * @param string $js  JavaScript source.
	 * @return true|\WP_Error
	 */
	private static function validate_assets( $css, $js ) {
		foreach ( array(
			'css' => $css,
			'js'  => $js,
		) as $field => $source ) {
			if ( self::MAX_ASSET_LENGTH < strlen( $source ) ) {
				/* translators: %d: maximum length in bytes. */
				return new \WP_Error( 'premium_addons_invalid_' . $field, sprintf( __( 'Widget CSS and JavaScript must each be %d bytes or smaller.', 'premium-addons-for-elementor' ), self::MAX_ASSET_LENGTH ), array( 'status' => 413 ) );
			}

			// The source is printed inside an inline style or script tag, so a closing tag would break out of it.
			if ( preg_match( '/<\/?(?:script|style)\b/i', $source ) ) {
				return new \WP_Error( 'premium_addons_invalid_' . $field, __( 'Provide CSS and JavaScript without script or style tags.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		return true;
	}

	/**
	 * Save an update as a new test revision without touching the published version.
	 *
	 * @param int   $post_id Widget record ID.
	 * @param array $data    Revision source and assets.
	 * @return int|\WP_Error
	 */
	public static function update_draft( $post_id, $data ) {
		$authoring_block = self::get_authoring_block();

		if ( $authoring_block ) {
			return $authoring_block;
		}

		$post = self::get_widget_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$slug       = get_post_meta( $post->ID, self::META_SLUG, true );
		$php_source = self::validate_php( $data['php'], $slug );

		if ( is_wp_error( $php_source ) ) {
			return $php_source;
		}

		$assets_error = self::validate_assets( $data['css'], $data['js'] );

		if ( is_wp_error( $assets_error ) ) {
			return $assets_error;
		}

		$revision   = absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) ) + 1;
		$class_name = self::get_class_name( $post->ID, $revision, 'test' );
		$file       = self::get_php_file( $post->ID, $revision, 'test' );

		if ( ! self::write_protected_php( $file, self::compile_php( $php_source, $class_name ) ) ) {
			self::delete_generated_file( $file );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The update revision could not be stored. The previous test and published versions remain unchanged.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		if ( ! self::save_revision( $post->ID, $revision, $php_source, $data['css'], $data['js'] ) ) {
			self::delete_generated_file( $file );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The update revision record could not be saved. Existing versions remain unchanged.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		$revision_updated = update_post_meta( $post->ID, self::META_TEST_REVISION, $revision );

		if ( false === $revision_updated && absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) ) !== $revision ) {
			delete_post_meta( $post->ID, self::get_revision_meta_key( $revision ) );
			self::delete_generated_file( $file );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The new test revision could not be activated. The previous test and published versions remain unchanged.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		delete_post_meta( $post->ID, self::META_PREVIEWED_REVISION );
		delete_post_meta( $post->ID, self::META_PREVIEW_ERROR );

		return $revision;
	}

	/**
	 * Get a custom widget record by ID.
	 *
	 * @param int $post_id Widget record ID.
	 * @return \WP_Post|\WP_Error
	 */
	private static function get_widget_post( $post_id ) {
		$post = get_post( absint( $post_id ) );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'premium_addons_invalid_widget_id', __( 'No custom widget was found with that ID.', 'premium-addons-for-elementor' ), array( 'status' => 404 ) );
		}

		return $post;
	}

	/**
	 * Change whether a custom widget is loaded in Elementor.
	 *
	 * @param int  $post_id Widget record ID.
	 * @param bool $enabled Enabled state.
	 * @return bool|\WP_Error
	 */
	public static function set_enabled( $post_id, $enabled ) {
		$post = self::get_widget_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$enabled = (bool) $enabled;
		$updated = update_post_meta( $post->ID, self::META_ENABLED, $enabled ? 1 : 0 );

		if ( false === $updated && self::is_enabled( $post->ID ) !== $enabled ) {
			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The custom widget setting could not be saved.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return $enabled;
	}

	/**
	 * Delete a custom widget and its generated revision files.
	 *
	 * @param int $post_id Widget record ID.
	 * @return bool|\WP_Error
	 */
	public static function delete_widget( $post_id ) {
		$post = self::get_widget_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! self::delete_generated_files( $post->ID ) ) {
			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The widget files could not be removed. The widget record was kept; try deleting it again.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return (bool) wp_delete_post( $post->ID, true );
	}

	/**
	 * Remove every custom widget record and generated file of the current site.
	 *
	 * @return void
	 */
	public static function uninstall() {
		$post_ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $post_ids as $post_id ) {
			self::delete_generated_files( $post_id );
			wp_delete_post( $post_id, true );
		}

		if ( self::initialize_filesystem() ) {
			global $wp_filesystem;

			// Plain rmdir first: the recursive one lists the folder, which PHP on Windows cannot do under C:\Windows\Temp.
			$wp_filesystem->rmdir( self::get_storage_directory() ) || $wp_filesystem->rmdir( self::get_storage_directory(), true );
		}
	}

	/**
	 * Publish the current test revision after it has loaded successfully in Elementor.
	 *
	 * @param int $post_id  Widget record ID.
	 * @param int $revision Revision number explicitly reviewed by the administrator.
	 * @return array|\WP_Error
	 */
	public static function publish_draft( $post_id, $revision ) {
		$authoring_block = self::get_authoring_block();

		if ( $authoring_block ) {
			return $authoring_block;
		}

		$post = self::get_widget_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$current_revision = absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) );

		if ( ! $revision || $revision !== $current_revision ) {
			return new \WP_Error( 'premium_addons_invalid_test_revision', __( 'That test revision is no longer current. List custom widgets and preview the latest revision before publishing.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) );
		}

		if ( absint( get_post_meta( $post->ID, self::META_PREVIEWED_REVISION, true ) ) !== $revision || get_post_meta( $post->ID, self::META_PREVIEW_ERROR, true ) ) {
			return new \WP_Error( 'premium_addons_invalid_test_revision', __( 'Preview this test revision successfully in Elementor before publishing it.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) );
		}

		$data = self::get_revision( $post->ID, $revision );

		if ( ! $data ) {
			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The selected test revision could not be found.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		$class_name = self::get_class_name( $post->ID, $revision, 'published' );
		$file       = self::get_php_file( $post->ID, $revision, 'published' );

		if ( ! self::write_protected_php( $file, self::compile_php( $data['php'], $class_name ) ) ) {
			self::delete_generated_file( $file );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The published PHP file could not be prepared. The currently published revision remains active.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		$published_updated = update_post_meta( $post->ID, self::META_PUBLISHED_REVISION, $revision );

		if ( false === $published_updated && absint( get_post_meta( $post->ID, self::META_PUBLISHED_REVISION, true ) ) !== $revision ) {
			self::delete_generated_file( $file );

			return new \WP_Error( 'premium_addons_custom_widget_data_unavailable', __( 'The published revision could not be activated. The current published version remains active.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return array(
			'id'                 => (int) $post->ID,
			'title'              => get_the_title( $post ),
			'type'               => 'pa-custom-' . get_post_meta( $post->ID, self::META_SLUG, true ),
			'published_revision' => $revision,
			'status'             => 'published',
		);
	}

	/**
	 * Get a stored test revision.
	 *
	 * @param int $post_id  Widget record ID.
	 * @param int $revision Revision number.
	 * @return array|false
	 */
	private static function get_revision( $post_id, $revision ) {
		$data = get_post_meta( $post_id, self::get_revision_meta_key( $revision ), true );

		if ( is_array( $data ) && isset( $data['php'], $data['css'], $data['js'] ) ) {
			return $data;
		}

		return false;
	}

	/**
	 * Get the revision-specific metadata key.
	 *
	 * @param int $revision Revision number.
	 * @return string
	 */
	private static function get_revision_meta_key( $revision ) {
		return '_pa_custom_widget_revision_' . absint( $revision );
	}

	/**
	 * Build a unique class name for a test or published revision.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     test or published.
	 * @return string
	 */
	private static function get_class_name( $post_id, $revision, $kind ) {
		$suffix = 'published' === $kind ? 'Published' : 'Test';

		return 'Premium_Addons_Custom_Widget_' . absint( $post_id ) . '_' . $suffix . '_' . absint( $revision );
	}

	/**
	 * Compile validated source into a revision-specific widget class.
	 *
	 * @param string $source PHP source.
	 * @param string $class_name  Unique class name.
	 * @return string
	 */
	private static function compile_php( $source, $class_name ) {
		$source = self::rewrite_class_name( $source, $class_name );
		$source = self::rewrite_render_method( $source );

		return preg_replace_callback(
			'/\bextends\s+\\\\?Elementor\\\\Widget_Base\b/i',
			function () {
				return 'extends \\PremiumAddons\\Includes\\CustomWidgets\\Generated_Widget_Base';
			},
			$source
		);
	}

	/**
	 * Rename the generated render method so the base class can catch its failures.
	 *
	 * @param string $source PHP source.
	 * @return string
	 */
	private static function rewrite_render_method( $source ) {
		$tokens = token_get_all( "<?php\n" . $source );
		$output = '';

		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$token   = $tokens[ $index ];
			$output .= is_array( $token ) ? $token[1] : $token;

			if ( ! is_array( $token ) || T_FUNCTION !== $token[0] ) {
				continue;
			}

			$next = $index + 1;

			while ( isset( $tokens[ $next ] ) ) {
				$next_token    = $tokens[ $next ];
				$is_whitespace = is_array( $next_token ) && T_WHITESPACE === $next_token[0];
				$is_reference  = '&' === $next_token
					|| ( is_array( $next_token ) && defined( 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG' ) && constant( 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG' ) === $next_token[0] );

				if ( ! $is_whitespace && ! $is_reference ) {
					break;
				}

				$output .= is_array( $next_token ) ? $next_token[1] : $next_token;
				++$next;
			}

			$index = $next - 1;

			if ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && T_STRING === $tokens[ $next ][0] && 'render' === strtolower( $tokens[ $next ][1] ) ) {
				$output .= 'render_custom_widget';
				$index   = $next;
			}
		}

		return preg_replace( '/^<\?php\s*/', '', $output );
	}

	/**
	 * Validate PHP syntax, widget structure, blocked constructs, and output escaping.
	 *
	 * @param string $source PHP source.
	 * @param string $slug   Widget slug.
	 * @return string|\WP_Error
	 */
	private static function validate_php( $source, $slug ) {
		if ( strlen( $source ) > 200000 ) {
			return new \WP_Error( 'premium_addons_invalid_php', __( 'Widget PHP must be 200 KB or smaller.', 'premium-addons-for-elementor' ), array( 'status' => 413 ) );
		}

		$source = trim( $source );
		$source = preg_replace( '/^<\?php\s*/i', '', $source );
		$source = preg_replace( '/\s*\?>$/', '', $source );

		try {
			$tokens = token_get_all( "<?php\n" . $source, TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			return new \WP_Error(
				'premium_addons_invalid_php',
				/* translators: 1: PHP parser message, 2: line number in the submitted source. */
				sprintf( __( 'The widget PHP has a syntax error: %1$s on line %2$d. Correct it and try again.', 'premium-addons-for-elementor' ), $error->getMessage(), max( 1, $error->getLine() - 1 ) ),
				array( 'status' => 400 )
			);
		}

		$class_count                   = 0;
		$has_title                     = false;
		$has_category                  = false;
		$has_controls                  = false;
		$has_render                    = false;
		$has_custom_asset_dependencies = false;
		$has_internal_render_name      = false;

		if ( ! preg_match( '/^\s*class\s+[A-Za-z_][A-Za-z0-9_]*\s+extends\s+\\\\?Elementor\\\\Widget_Base\b/i', $source ) || ! self::ends_after_first_class( $tokens ) ) {
			return new \WP_Error( 'premium_addons_invalid_php', __( 'Provide only one class declaration extending \\Elementor\\Widget_Base. Do not include top-level PHP statements, use statements, or a namespace.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$token = $tokens[ $index ];

			if ( is_array( $token ) && T_CLASS === $token[0] && self::is_named_class_declaration( $tokens, $index ) ) {
				++$class_count;
			}

			$blocked = self::get_blocked_construct( $tokens, $index );

			if ( '' !== $blocked ) {
				return new \WP_Error(
					'premium_addons_invalid_php',
					/* translators: 1: the blocked PHP construct, 2: line number in the submitted source. */
					sprintf( __( 'The widget uses %1$s on line %2$d, which the custom widget validator blocks. Remove it and try again.', 'premium-addons-for-elementor' ), $blocked, self::get_token_line( $tokens, $index ) ),
					array( 'status' => 400 )
				);
			}

			if ( is_array( $token ) && in_array( $token[0], self::get_name_token_types(), true ) ) {
				$lower = strtolower( ltrim( $token[1], '\\' ) );

				if ( 'get_title' === $lower ) {
					$has_title = true;
				}
				if ( 'get_categories' === $lower ) {
					$has_category = true;
				}
				if ( 'register_controls' === $lower ) {
					$has_controls = true;
				}

				if ( 'render' === $lower ) {
					$has_render = true;
				}
				if ( in_array( $lower, array( 'get_style_depends', 'get_script_depends' ), true ) ) {
					$has_custom_asset_dependencies = true;
				}
				if ( 'render_custom_widget' === $lower ) {
					$has_internal_render_name = true;
				}
			}
		}

		if ( 1 !== $class_count || ! $has_title || ! $has_category || ! $has_controls || ! $has_render ) {
			return new \WP_Error(
				'premium_addons_invalid_php',
				__( 'The widget class must define get_name(), get_title(), get_categories(), register_controls(), and render().', 'premium-addons-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		if ( $has_custom_asset_dependencies ) {
			return new \WP_Error( 'premium_addons_invalid_php', __( 'Do not define get_style_depends() or get_script_depends(); the plugin attaches the revision assets only when the widget is used.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( $has_internal_render_name ) {
			return new \WP_Error( 'premium_addons_invalid_php', __( 'The method name render_custom_widget is reserved by the custom widget loader. Define render() instead.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( ! self::get_name_returns( $tokens, 'pa-custom-' . $slug ) ) {
			return new \WP_Error(
				'premium_addons_invalid_php',
				/* translators: %s: the required Elementor widget name. */
				sprintf( __( 'The widget class must define get_name() as a method whose only statement is return \'pa-custom-%s\';', 'premium-addons-for-elementor' ), $slug ),
				array( 'status' => 400 )
			);
		}

		$unescaped = self::find_unescaped_output( $tokens );

		if ( $unescaped ) {
			return new \WP_Error(
				'premium_addons_invalid_php',
				/* translators: 1: line number in the submitted source, 2: the unescaped PHP expression. */
				sprintf( __( 'Line %1$d outputs %2$s without escaping. Wrap it in esc_html(), esc_attr(), esc_url(), esc_textarea(), esc_js(), wp_kses(), wp_kses_post(), absint(), or intval() inside the echo, print, or printf statement itself; a value escaped earlier into a variable is still rejected.', 'premium-addons-for-elementor' ), $unescaped['line'], $unescaped['expression'] ),
				array( 'status' => 400 )
			);
		}

		return $source;
	}

	/**
	 * Describe the blocked construct that starts at a token, or return an empty string.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $index  Current token index.
	 * @return string
	 */
	private static function get_blocked_construct( $tokens, $index ) {
		$type      = self::get_token_type( $tokens, $index );
		$next      = self::get_next_significant( $tokens, $index );
		$next_type = self::get_token_type( $tokens, $next );

		if ( '`' === $type ) {
			return __( 'the backtick operator', 'premium-addons-for-elementor' );
		}

		if ( in_array( $type, array( T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EXIT, T_HALT_COMPILER ), true ) ) {
			return $tokens[ $index ][1];
		}

		if ( '$' === $type || T_DOLLAR_OPEN_CURLY_BRACES === $type ) {
			return __( 'a variable variable', 'premium-addons-for-elementor' );
		}

		if ( T_NEW === $type && T_CLASS === $next_type ) {
			return __( 'an anonymous class (new class)', 'premium-addons-for-elementor' );
		}

		if ( T_NEW === $type && T_STATIC !== $next_type && T_NS_SEPARATOR !== $next_type && ! in_array( $next_type, self::get_name_token_types(), true ) ) {
			return __( 'a variable class name (new $class)', 'premium-addons-for-elementor' );
		}

		// A call whose target is a variable, a string, or the result of another expression.
		if ( '(' === $next_type && in_array( $type, array( T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, T_END_HEREDOC, '"', ')', ']', '}' ), true ) ) {
			return __( 'a dynamic call (a call through a variable, a variable method or class name, or a string)', 'premium-addons-for-elementor' );
		}

		if ( T_DOUBLE_COLON === $next_type && in_array( $type, array( T_VARIABLE, T_CONSTANT_ENCAPSED_STRING ), true ) ) {
			return __( 'a variable class name ($class::method())', 'premium-addons-for-elementor' );
		}

		if ( T_VARIABLE === $type && in_array( strtolower( $tokens[ $index ][1] ), array( '$wpdb', '$globals', '$wp_filesystem' ), true ) ) {
			return $tokens[ $index ][1];
		}

		if ( ! in_array( $type, self::get_name_token_types(), true ) ) {
			return '';
		}

		$name = strtolower( ltrim( $tokens[ $index ][1], '\\' ) );

		if ( self::is_blocked_name( $name ) ) {
			return $tokens[ $index ][1];
		}

		if ( isset( self::CALLBACK_ARGUMENTS[ $name ] ) && '(' === $next_type && ! self::is_allowed_callback( self::get_call_argument( $tokens, $next, self::CALLBACK_ARGUMENTS[ $name ] ) ) ) {
			/* translators: %s: PHP function name. */
			return sprintf( __( 'a callback passed to %s() that is not a closure, an arrow function, [ $this, \'method\' ], or an allowed function name', 'premium-addons-for-elementor' ), $name );
		}

		return '';
	}

	/**
	 * Whether a lowercase function, method, constant, or class name is blocked.
	 *
	 * @param string $name Lowercase name without a leading namespace separator.
	 * @return bool
	 */
	private static function is_blocked_name( $name ) {
		return in_array( $name, self::BLOCKED_NAMES, true ) || 1 === preg_match( self::BLOCKED_NAME_PATTERN, $name );
	}

	/**
	 * Whether a callback argument is a closure, [ $this, 'method' ], or the name of an allowed function.
	 *
	 * @param array $argument Significant tokens of the argument.
	 * @return bool
	 */
	private static function is_allowed_callback( $argument ) {
		$types = array_map(
			function ( $token ) {
				return is_array( $token ) ? $token[0] : $token;
			},
			$argument
		);

		if ( empty( $types ) || in_array( $types[0], array( T_FUNCTION, T_FN ), true ) ) {
			return true;
		}

		if ( T_STATIC === $types[0] && isset( $types[1] ) && in_array( $types[1], array( T_FUNCTION, T_FN ), true ) ) {
			return true;
		}

		if ( array( T_CONSTANT_ENCAPSED_STRING ) === $types ) {
			$name = strtolower( ltrim( substr( $argument[0][1], 1, -1 ), '\\' ) );

			return 1 === preg_match( '/^[a-z_][a-z0-9_]*$/', $name ) && ! self::is_blocked_name( $name ) && ! isset( self::CALLBACK_ARGUMENTS[ $name ] );
		}

		if ( T_ARRAY === $types[0] ) {
			array_shift( $types );
			array_shift( $argument );
		}

		$inner = array_slice( $types, 1, -1 );

		if ( ',' === end( $inner ) ) {
			array_pop( $inner );
		}

		return in_array( $types[0], array( '[', '(' ), true )
			&& array( T_VARIABLE, ',', T_CONSTANT_ENCAPSED_STRING ) === $inner
			&& '$this' === $argument[1][1];
	}

	/**
	 * Get the significant tokens of one call argument.
	 *
	 * @param array $tokens   PHP tokens.
	 * @param int   $open     Index of the call's opening parenthesis.
	 * @param int   $position One-based argument position.
	 * @return array
	 */
	private static function get_call_argument( $tokens, $open, $position ) {
		$depth    = 0;
		$current  = 1;
		$argument = array();

		for ( $index = $open + 1, $count = count( $tokens ); $index < $count; $index++ ) {
			$type = self::get_token_type( $tokens, $index );

			if ( 0 === $depth && ( ')' === $type || ( ',' === $type && ++$current > $position ) ) ) {
				break;
			}

			if ( self::is_opening_bracket( $type ) ) {
				++$depth;
			} elseif ( in_array( $type, array( ')', ']', '}' ), true ) ) {
				--$depth;
			}

			if ( $current === $position && ! ( 0 === $depth && ',' === $type ) && ! self::is_insignificant( $type ) ) {
				$argument[] = $tokens[ $index ];
			}
		}

		return $argument;
	}

	/**
	 * Whether the class's get_name() method consists only of returning the exact widget name.
	 *
	 * @param array  $tokens   PHP tokens.
	 * @param string $expected Required widget name.
	 * @return bool
	 */
	private static function get_name_returns( $tokens, $expected ) {
		$depth = 0;

		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$type = self::get_token_type( $tokens, $index );

			if ( self::is_opening_bracket( $type ) && '(' !== $type && '[' !== $type ) {
				++$depth;
			} elseif ( '}' === $type ) {
				--$depth;
			}

			// Depth 1 is the class body, so a get_name() function nested inside another method does not count.
			if ( 1 !== $depth || T_FUNCTION !== $type ) {
				continue;
			}

			$name = self::get_next_significant( $tokens, $index );

			if ( 'get_name' !== strtolower( (string) self::get_token_text( $tokens, $name ) ) ) {
				continue;
			}

			$body = $name;

			while ( isset( $tokens[ $body ] ) && '{' !== $tokens[ $body ] ) {
				++$body;
			}

			$statements = array();
			$close      = self::find_closing_bracket( $tokens, $body );

			for ( $inner = $body + 1; $inner < $close; $inner++ ) {
				if ( ! self::is_insignificant( self::get_token_type( $tokens, $inner ) ) ) {
					$statements[] = $tokens[ $inner ];
				}
			}

			return 3 === count( $statements )
				&& is_array( $statements[0] ) && T_RETURN === $statements[0][0]
				&& is_array( $statements[1] ) && T_CONSTANT_ENCAPSED_STRING === $statements[1][0]
				&& substr( $statements[1][1], 1, -1 ) === $expected
				&& ';' === $statements[2];
		}

		return false;
	}

	/**
	 * Find the first echo, print, printf, vprintf, or short echo tag that outputs an unescaped value.
	 *
	 * @param array $tokens PHP tokens.
	 * @return array|null Line and expression of the unescaped value.
	 */
	private static function find_unescaped_output( $tokens ) {
		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$type = self::get_token_type( $tokens, $index );

			if ( in_array( $type, array( T_ECHO, T_PRINT, T_OPEN_TAG_WITH_ECHO ), true ) ) {
				$end = $index + 1;

				for ( $depth = 0; $end < $count; $end++ ) {
					$end_type = self::get_token_type( $tokens, $end );

					if ( 0 === $depth && ( ';' === $end_type || T_CLOSE_TAG === $end_type ) ) {
						break;
					}

					if ( self::is_opening_bracket( $end_type ) ) {
						++$depth;
					} elseif ( in_array( $end_type, array( ')', ']', '}' ), true ) ) {
						--$depth;
					}
				}

				$unescaped = self::find_unescaped_value( $tokens, $index + 1, $end );
			} elseif ( in_array( $type, self::get_name_token_types(), true ) && in_array( strtolower( ltrim( $tokens[ $index ][1], '\\' ) ), array( 'printf', 'vprintf' ), true ) ) {
				$open = self::get_next_significant( $tokens, $index );

				if ( '(' !== self::get_token_type( $tokens, $open ) ) {
					continue;
				}

				$unescaped = self::find_unescaped_value( $tokens, $open + 1, self::find_closing_bracket( $tokens, $open ) );
			} else {
				continue;
			}

			if ( $unescaped ) {
				return $unescaped;
			}
		}

		return null;
	}

	/**
	 * Find a variable, property, object, or function result that is not wrapped in an escaping function.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $start  First token of the output expression.
	 * @param int   $end    Token index after the output expression.
	 * @return array|null Line and expression of the unescaped value.
	 */
	private static function find_unescaped_value( $tokens, $start, $end ) {
		for ( $index = $start; $index < $end; $index++ ) {
			$type = self::get_token_type( $tokens, $index );
			$next = self::get_next_significant( $tokens, $index );

			if ( in_array( $type, self::get_name_token_types(), true ) && '(' === self::get_token_type( $tokens, $next ) ) {
				if ( in_array( strtolower( ltrim( $tokens[ $index ][1], '\\' ) ), self::ESCAPING_FUNCTIONS, true ) ) {
					$index = self::find_closing_bracket( $tokens, $next );
					continue;
				}
			} elseif ( T_VARIABLE !== $type && T_NEW !== $type ) {
				continue;
			}

			return array(
				'line'       => self::get_token_line( $tokens, $index ),
				'expression' => self::get_operand_text( $tokens, $index, $end ),
			);
		}

		return null;
	}

	/**
	 * Get the source text from a token to the end of its output operand.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $index  First token of the operand.
	 * @param int   $end    Token index after the output expression.
	 * @return string
	 */
	private static function get_operand_text( $tokens, $index, $end ) {
		$text = '';

		for ( $depth = 0; $index < $end; $index++ ) {
			$type = self::get_token_type( $tokens, $index );

			if ( 0 === $depth && in_array( $type, array( '.', ',' ), true ) ) {
				break;
			}

			if ( self::is_opening_bracket( $type ) ) {
				++$depth;
			} elseif ( in_array( $type, array( ')', ']', '}' ), true ) && 0 > --$depth ) {
				break;
			}

			$text .= self::get_token_text( $tokens, $index );
		}

		return trim( $text );
	}

	/**
	 * Find the index of the bracket that closes the one at $open.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $open   Index of an opening bracket.
	 * @return int
	 */
	private static function find_closing_bracket( $tokens, $open ) {
		$depth = 0;

		for ( $index = $open, $count = count( $tokens ); $index < $count; $index++ ) {
			$type = self::get_token_type( $tokens, $index );

			if ( self::is_opening_bracket( $type ) ) {
				++$depth;
			} elseif ( in_array( $type, array( ')', ']', '}' ), true ) && 0 === --$depth ) {
				return $index;
			}
		}

		return $count;
	}

	/**
	 * Whether a token type opens a bracket pair.
	 *
	 * @param int|string|null $type Token type.
	 * @return bool
	 */
	private static function is_opening_bracket( $type ) {
		return in_array( $type, array( '(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true );
	}

	/**
	 * Whether a token type is whitespace or a comment.
	 *
	 * @param int|string|null $type Token type.
	 * @return bool
	 */
	private static function is_insignificant( $type ) {
		return in_array( $type, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
	}

	/**
	 * Get the index of the next token that is not whitespace or a comment.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $index  Current token index.
	 * @return int|null
	 */
	private static function get_next_significant( $tokens, $index ) {
		for ( $next = $index + 1, $count = count( $tokens ); $next < $count; $next++ ) {
			if ( ! self::is_insignificant( self::get_token_type( $tokens, $next ) ) ) {
				return $next;
			}
		}

		return null;
	}

	/**
	 * Get a token's type: its token ID, or the character itself for single-character tokens.
	 *
	 * @param array    $tokens PHP tokens.
	 * @param int|null $index  Token index.
	 * @return int|string|null
	 */
	private static function get_token_type( $tokens, $index ) {
		if ( null === $index || ! isset( $tokens[ $index ] ) ) {
			return null;
		}

		return is_array( $tokens[ $index ] ) ? $tokens[ $index ][0] : $tokens[ $index ];
	}

	/**
	 * Get a token's source text.
	 *
	 * @param array    $tokens PHP tokens.
	 * @param int|null $index  Token index.
	 * @return string|null
	 */
	private static function get_token_text( $tokens, $index ) {
		if ( null === $index || ! isset( $tokens[ $index ] ) ) {
			return null;
		}

		return is_array( $tokens[ $index ] ) ? $tokens[ $index ][1] : $tokens[ $index ];
	}

	/**
	 * Get the submitted-source line of a token; the tokenized source has one extra opening line.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $index  Token index.
	 * @return int
	 */
	private static function get_token_line( $tokens, $index ) {
		for ( ; $index >= 0; $index-- ) {
			if ( is_array( $tokens[ $index ] ) ) {
				return max( 1, $tokens[ $index ][2] - 1 );
			}
		}

		return 1;
	}

	/**
	 * Replace the submitted class name with the record-specific class name.
	 *
	 * @param string $source PHP source.
	 * @param string $class_name  Generated class name.
	 * @return string
	 */
	private static function rewrite_class_name( $source, $class_name ) {
		$tokens = token_get_all( "<?php\n" . $source );
		$output = '';

		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$token = $tokens[ $index ];

			if ( is_array( $token ) && T_CLASS === $token[0] && self::is_named_class_declaration( $tokens, $index ) ) {
				$output .= $token[1];
				++$index;

				while ( isset( $tokens[ $index ] ) && is_array( $tokens[ $index ] ) && T_WHITESPACE === $tokens[ $index ][0] ) {
					$output .= $tokens[ $index ][1];
					++$index;
				}

				$output .= $class_name;
				continue;
			}

			$output .= is_array( $token ) ? $token[1] : $token;
		}

		return preg_replace( '/^<\?php\s*/', '', $output );
	}

	/**
	 * Determine whether a T_CLASS token begins a named class declaration.
	 *
	 * @param array $tokens PHP tokens.
	 * @param int   $index  Current token index.
	 * @return bool
	 */
	private static function is_named_class_declaration( $tokens, $index ) {
		$previous = $index - 1;
		$next     = $index + 1;

		while ( $previous >= 0 && is_array( $tokens[ $previous ] ) && in_array( $tokens[ $previous ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			--$previous;
		}

		while ( isset( $tokens[ $next ] ) && is_array( $tokens[ $next ] ) && T_WHITESPACE === $tokens[ $next ][0] ) {
			++$next;
		}

		return isset( $tokens[ $next ] )
			&& is_array( $tokens[ $next ] )
			&& T_STRING === $tokens[ $next ][0]
			&& ( $previous < 0 || ! is_array( $tokens[ $previous ] ) || T_DOUBLE_COLON !== $tokens[ $previous ][0] );
	}

	/**
	 * Get the token types that can hold a function name: PHP 8 adds qualified-name tokens.
	 *
	 * @return int[]
	 */
	private static function get_name_token_types() {
		$types = array( T_STRING );

		foreach ( array( 'T_NAME_FULLY_QUALIFIED', 'T_NAME_QUALIFIED', 'T_NAME_RELATIVE' ) as $name ) {
			if ( defined( $name ) ) {
				$types[] = constant( $name );
			}
		}

		return $types;
	}

	/**
	 * Check that nothing but whitespace or comments follows the first class body.
	 *
	 * @param array $tokens PHP tokens.
	 * @return bool
	 */
	private static function ends_after_first_class( $tokens ) {
		$depth      = 0;
		$class_seen = false;
		$closed     = false;

		foreach ( $tokens as $token ) {
			if ( $closed ) {
				if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
					return false;
				}

				continue;
			}

			if ( ! $class_seen ) {
				$class_seen = is_array( $token ) && T_CLASS === $token[0];
				continue;
			}

			if ( '{' === $token || ( is_array( $token ) && in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$depth;
			} elseif ( '}' === $token ) {
				--$depth;
				$closed = 0 === $depth;
			}
		}

		return $closed;
	}

	/**
	 * Remove a partially written generated PHP file.
	 *
	 * @param string $file Full file path.
	 * @return bool
	 */
	private static function delete_generated_file( $file ) {
		if ( ! file_exists( $file ) ) {
			return true;
		}

		if ( ! self::initialize_filesystem() ) {
			return false;
		}

		global $wp_filesystem;

		if ( $wp_filesystem->exists( $file ) ) {
			return $wp_filesystem->delete( $file );
		}

		return true;
	}

	/**
	 * Remove every generated PHP file of one widget, across revisions and plugin versions.
	 *
	 * @param int $post_id Widget record ID.
	 * @return bool
	 */
	private static function delete_generated_files( $post_id ) {
		$directory = trailingslashit( self::get_storage_directory() );
		$files     = array_merge(
			(array) glob( $directory . 'test-' . absint( $post_id ) . '-*.php' ),
			(array) glob( $directory . 'published-' . absint( $post_id ) . '-*.php' )
		);

		// PHP on Windows cannot list folders under C:\Windows\Temp, so glob() finds nothing there; name the current-version files directly.
		// shortcut: files left by older plugin versions stay there, harmless without a record; list them if that ever matters.
		$last_revision = max( 1, absint( get_post_meta( $post_id, self::META_TEST_REVISION, true ) ) );
		for ( $revision = 1; $revision <= $last_revision; $revision++ ) {
			$files[] = self::get_php_file( $post_id, $revision, 'test' );
			$files[] = self::get_php_file( $post_id, $revision, 'published' );
		}

		foreach ( array_unique( array_filter( $files ) ) as $file ) {
			if ( ! self::delete_generated_file( $file ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * List draft metadata without returning executable source.
	 *
	 * @return array
	 */
	public static function list_drafts() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'draft',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		return array_map(
			function ( $post ) {
				$preview_error      = get_post_meta( $post->ID, self::META_PREVIEW_ERROR, true );
				$test_revision      = absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) );
				$published_revision = absint( get_post_meta( $post->ID, self::META_PUBLISHED_REVISION, true ) );
				$item               = array(
					'id'                 => (int) $post->ID,
					'title'              => get_the_title( $post ),
					'slug'               => get_post_meta( $post->ID, self::META_SLUG, true ),
					'type'               => 'pa-custom-' . get_post_meta( $post->ID, self::META_SLUG, true ),
					'status'             => $preview_error ? 'test-failed' : ( $published_revision ? 'published-with-test' : 'test' ),
					'test_revision'      => $test_revision,
					'published_revision' => $published_revision,
					'enabled'            => self::is_enabled( $post->ID ),
					'in_use'             => self::is_widget_in_use( 'pa-custom-' . get_post_meta( $post->ID, self::META_SLUG, true ) ),
					'date'               => get_post_time( DATE_ATOM, false, $post ),
				);

				if ( $preview_error ) {
					$item['last_error'] = $preview_error;
				}

				return $item;
			},
			$posts
		);
	}

	/**
	 * Get the stored source of one widget revision.
	 *
	 * @param int $post_id  Widget record ID.
	 * @param int $revision Revision number, or 0 for the newest test revision.
	 * @return array|\WP_Error
	 */
	public static function get_revision_source( $post_id, $revision = 0 ) {
		$post = self::get_widget_post( $post_id );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$test_revision = absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) );
		$revision      = absint( $revision ) ? absint( $revision ) : $test_revision;
		$data          = self::get_revision( $post->ID, $revision );

		if ( ! $data ) {
			return new \WP_Error( 'premium_addons_invalid_revision', __( 'This custom widget has no revision with that number.', 'premium-addons-for-elementor' ), array( 'status' => 404 ) );
		}

		$slug = get_post_meta( $post->ID, self::META_SLUG, true );

		return array(
			'id'                 => $post->ID,
			'title'              => get_the_title( $post ),
			'slug'               => $slug,
			'type'               => 'pa-custom-' . $slug,
			'revision'           => $revision,
			'test_revision'      => $test_revision,
			'published_revision' => self::get_published_revision( $post->ID ),
			'php'                => $data['php'],
			'css'                => $data['css'],
			'js'                 => $data['js'],
		);
	}

	/**
	 * Get the currently published revision number for a widget.
	 *
	 * @param int $post_id Widget record ID.
	 * @return int
	 */
	public static function get_published_revision( $post_id ) {
		return absint( get_post_meta( absint( $post_id ), self::META_PUBLISHED_REVISION, true ) );
	}

	/**
	 * Check whether one custom widget is enabled.
	 *
	 * @param int $post_id Widget record ID.
	 * @return bool
	 */
	public static function is_enabled( $post_id ) {
		$value = get_post_meta( absint( $post_id ), self::META_ENABLED, true );

		return '' === $value || (bool) $value;
	}

	/**
	 * Check whether an Elementor document contains this widget type.
	 *
	 * @param string $widget_type Elementor widget type.
	 * @return bool
	 */
	private static function is_widget_in_use( $widget_type ) {
		$posts = get_posts(
			array(
				// 'any' skips types excluded from search, such as Elementor templates, headers, and footers.
				'post_type'      => array_values( get_post_types() ),
				'post_status'    => array( 'publish', 'future', 'private', 'draft', 'pending' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'     => '_elementor_data',
						'value'   => '"widgetType":"' . $widget_type . '"',
						'compare' => 'LIKE',
					),
				),
			)
		);

		return ! empty( $posts );
	}

	/**
	 * Record whether a generated test revision rendered successfully.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     Revision kind.
	 * @param string $error    Render failure, if any.
	 * @return void
	 */
	public static function record_preview_result( $post_id, $revision, $kind, $error = '' ) {
		$post_id  = absint( $post_id );
		$revision = absint( $revision );

		if ( 'published' === $kind && '' !== $error ) {
			error_log( sprintf( 'Premium Addons published custom widget %1$d revision %2$d failed to render: %3$s', $post_id, $revision, sanitize_text_field( $error ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- visitors must not see the failure, so the log is the only place to report it.
			return;
		}

		if ( 'test' !== $kind || absint( get_post_meta( $post_id, self::META_TEST_REVISION, true ) ) !== $revision ) {
			return;
		}

		if ( '' === $error ) {
			update_post_meta( $post_id, self::META_PREVIEWED_REVISION, $revision );
			delete_post_meta( $post_id, self::META_PREVIEW_ERROR );
			return;
		}

		if ( absint( get_post_meta( $post_id, self::META_PREVIEWED_REVISION, true ) ) === $revision ) {
			delete_post_meta( $post_id, self::META_PREVIEWED_REVISION );
		}

		self::save_preview_error( $post_id, $error );
	}

	/**
	 * Register each enabled widget: its test revision in authorized editor requests, its published revision everywhere else.
	 *
	 * @param object $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		$is_preview = self::can_preview_drafts();

		foreach ( self::get_enabled_widget_posts() as $post ) {
			$published_revision = absint( get_post_meta( $post->ID, self::META_PUBLISHED_REVISION, true ) );
			$test_loaded        = false;

			if ( $is_preview ) {
				$test_revision = absint( get_post_meta( $post->ID, self::META_TEST_REVISION, true ) );
				$test_loaded   = ! self::is_fatal_revision( $post->ID, $test_revision ) && self::register_revision_widget( $widgets_manager, $post, $test_revision, 'test' );
			}

			// A broken update must not hide the working version from pages that already use it.
			if ( ! $test_loaded && $published_revision ) {
				self::register_revision_widget( $widgets_manager, $post, $published_revision, 'published' );
			}
		}
	}

	/**
	 * Get custom widget records that are switched on in the dashboard.
	 *
	 * @return \WP_Post[]
	 */
	private static function get_enabled_widget_posts() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'draft',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);

		return array_filter(
			$posts,
			function ( $post ) {
				return self::is_enabled( $post->ID );
			}
		);
	}

	/**
	 * Check whether a test revision crashed PHP the last time it ran.
	 *
	 * @param int $post_id  Widget record ID.
	 * @param int $revision Test revision number.
	 * @return bool
	 */
	private static function is_fatal_revision( $post_id, $revision ) {
		return absint( get_post_meta( $post_id, self::META_FATAL_REVISION, true ) ) === $revision;
	}

	/**
	 * Remember which test revision is running, so a fatal error it causes can be traced back to it.
	 *
	 * Compile errors and timeouts cannot be caught, so the shutdown handler marks the revision and the next request skips it.
	 *
	 * @param int $post_id  Widget record ID.
	 * @param int $revision Test revision number.
	 * @return void
	 */
	public static function start_test_revision_watch( $post_id, $revision ) {
		if ( ! self::$fatal_handler_registered ) {
			register_shutdown_function( array( __CLASS__, 'record_fatal_error' ) );
			self::$fatal_handler_registered = true;
		}

		self::$loading_test_revision = array( absint( $post_id ), absint( $revision ) );
	}

	/**
	 * Stop tracing the running test revision.
	 *
	 * @return void
	 */
	public static function end_test_revision_watch() {
		self::$loading_test_revision = array();
	}

	/**
	 * Mark the running test revision as failed when PHP stops with a fatal error.
	 *
	 * @return void
	 */
	public static function record_fatal_error() {
		$error = error_get_last();

		if ( empty( self::$loading_test_revision ) || ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			return;
		}

		list( $post_id, $revision ) = self::$loading_test_revision;

		update_post_meta( $post_id, self::META_FATAL_REVISION, $revision );
		self::save_preview_error( $post_id, $error['message'] );
	}

	/**
	 * Load and register one selected revision.
	 *
	 * @param object   $widgets_manager Elementor widgets manager.
	 * @param \WP_Post $post            Custom widget record.
	 * @param int      $revision        Revision number.
	 * @param string   $kind            Either test or published.
	 * @return bool Whether the widget was registered.
	 */
	private static function register_revision_widget( $widgets_manager, $post, $revision, $kind ) {
		$data = self::get_revision( $post->ID, $revision );

		if ( ! $data ) {
			self::report_load_failure( $post->ID, $revision, $kind, __( 'The selected widget revision is missing.', 'premium-addons-for-elementor' ) );
			return false;
		}

		$class_name = self::get_class_name( $post->ID, $revision, $kind );
		$class      = 'PremiumAddons\\Generated\\CustomWidgets\\' . $class_name;
		$file       = self::get_php_file( $post->ID, $revision, $kind );

		if ( ! is_readable( $file ) && ! self::write_protected_php( $file, self::compile_php( $data['php'], $class_name ) ) ) {
			self::report_load_failure( $post->ID, $revision, $kind, __( 'The protected PHP revision file could not be restored.', 'premium-addons-for-elementor' ) );
			return false;
		}

		if ( 'test' === $kind ) {
			self::start_test_revision_watch( $post->ID, $revision );
		}

		try {
			require_once $file;

			if ( ! class_exists( $class ) ) {
				throw new \RuntimeException( __( 'The generated widget class could not be loaded.', 'premium-addons-for-elementor' ) );
			}

			$widget = new $class();

			if ( 'pa-custom-' . get_post_meta( $post->ID, self::META_SLUG, true ) !== $widget->get_name() ) {
				throw new \RuntimeException( __( 'The widget get_name() value does not match its saved slug.', 'premium-addons-for-elementor' ) );
			}

			$style_handle  = '';
			$script_handle = '';
			if ( ! empty( $data['css'] ) ) {
				$style_handle = self::register_inline_style( $post->ID, $revision, $kind, $data['css'] );
			}
			if ( ! empty( $data['js'] ) ) {
				$script_handle = self::register_inline_script( $post->ID, $revision, $kind, $data['js'] );
			}

			if ( $widget instanceof Generated_Widget_Base ) {
				$widget->set_custom_asset_handles( $style_handle, $script_handle, $post->ID, $revision, $kind );
			}

			$widgets_manager->register( $widget );
		} catch ( \Throwable $error ) {
			self::end_test_revision_watch();
			self::report_load_failure( $post->ID, $revision, $kind, $error->getMessage() );

			return false;
		}

		self::end_test_revision_watch();

		return true;
	}

	/**
	 * Report a revision that could not be loaded: test failures show in the list ability, published ones go to the error log.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     test or published.
	 * @param string $message  Failure message.
	 * @return void
	 */
	private static function report_load_failure( $post_id, $revision, $kind, $message ) {
		if ( 'test' === $kind ) {
			self::save_preview_error( $post_id, $message );
			return;
		}

		error_log( sprintf( 'Premium Addons published custom widget %1$d revision %2$d failed to load: %3$s', absint( $post_id ), absint( $revision ), $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- visitors must not see the failure, so the log is the only place to report it.
	}

	/**
	 * Register a revision's inline assets with Elementor's per-widget dependencies.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     test or published.
	 * @param string $css      CSS source.
	 * @return string
	 */
	private static function register_inline_style( $post_id, $revision, $kind, $css ) {
		$handle = 'pa-custom-widget-' . absint( $post_id ) . '-' . sanitize_key( $kind ) . '-' . absint( $revision );
		wp_register_style( $handle, false, array(), PREMIUM_ADDONS_VERSION );
		wp_add_inline_style( $handle, $css );

		return $handle;
	}

	/**
	 * Register a revision's inline script with Elementor's per-widget dependencies.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     test or published.
	 * @param string $js       JavaScript source.
	 * @return string
	 */
	private static function register_inline_script( $post_id, $revision, $kind, $js ) {
		$handle = 'pa-custom-widget-' . absint( $post_id ) . '-' . sanitize_key( $kind ) . '-' . absint( $revision );
		wp_register_script( $handle, false, array(), PREMIUM_ADDONS_VERSION, true );
		wp_add_inline_script( $handle, $js );

		return $handle;
	}

	/**
	 * Determine whether the current request is an authorized Elementor preview.
	 *
	 * @return bool
	 */
	private static function can_preview_drafts() {
		// Test code is limited to administrators and editors.
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_others_posts' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}

		$elementor = \Elementor\Plugin::instance();

		return ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() )
			|| ( isset( $elementor->preview ) && $elementor->preview->is_preview_mode() )
			|| self::is_elementor_editor_ajax( $elementor );
	}

	/**
	 * Elementor loads widget controls over elementor_ajax, which is_edit_mode() does not report.
	 *
	 * @param \Elementor\Plugin $elementor Elementor instance.
	 * @return bool
	 */
	private static function is_elementor_editor_ajax( $elementor ) {
		if ( ! wp_doing_ajax() || ! isset( $_REQUEST['action'], $elementor->common ) || 'elementor_ajax' !== $_REQUEST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is verified below.
			return false;
		}

		return (bool) $elementor->common->get_component( 'ajax' )->verify_request_nonce();
	}

	/**
	 * Check whether a widget slug is already reserved.
	 *
	 * @param string $slug Widget slug.
	 * @return bool
	 */
	private static function slug_exists( $slug ) {
		$matches = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'draft', 'publish', 'private', 'pending' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_SLUG,
				'meta_value'     => $slug,
			)
		);

		return ! empty( $matches );
	}

	/**
	 * Write generated PHP outside the public web root.
	 *
	 * @param string $file   Full PHP file path.
	 * @param string $source Generated PHP class source.
	 * @return bool
	 */
	private static function write_protected_php( $file, $source ) {
		$directory = dirname( $file );
		$temp_root = realpath( sys_get_temp_dir() );
		$web_root  = realpath( ABSPATH );

		if ( false === $temp_root || false === $web_root || self::path_is_within( $temp_root, $web_root ) ) {
			return false;
		}

		if ( ! wp_mkdir_p( $directory ) || ! self::initialize_filesystem() ) {
			return false;
		}

		global $wp_filesystem;

		$guarded_source = "<?php\nnamespace PremiumAddons\\Generated\\CustomWidgets;\nif ( ! defined( 'ABSPATH' ) ) { exit; }\n" . $source;
		if ( ! $wp_filesystem->chmod( $directory, 0700 ) ) {
			return false;
		}

		$written = $wp_filesystem->put_contents( $file, $guarded_source, 0600 );

		$real_directory = self::resolve_directory( $directory );

		return $written
			&& is_readable( $file )
			&& self::path_is_within( $real_directory, $temp_root )
			&& ! self::path_is_within( $real_directory, $web_root );
	}

	/**
	 * Resolve the storage directory to its real path.
	 *
	 * @param string $directory Storage directory.
	 * @return string|false False when the directory is a link that cannot be resolved.
	 */
	private static function resolve_directory( $directory ) {
		$real_directory = realpath( $directory );

		if ( false !== $real_directory ) {
			return $real_directory;
		}

		// Windows denies realpath() inside folders users can write to but not list, such as C:\Windows\Temp (LocalWP's default temp dir).
		return is_dir( $directory ) && ! is_link( $directory ) ? $directory : false;
	}

	/**
	 * Initialize WordPress filesystem access.
	 *
	 * @return bool
	 */
	private static function initialize_filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! $wp_filesystem && ! WP_Filesystem() ) {
			return false;
		}

		return is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'put_contents' );
	}

	/**
	 * Get generated PHP file path.
	 *
	 * @param int    $post_id  Widget record ID.
	 * @param int    $revision Revision number.
	 * @param string $kind     test or published.
	 * @return string
	 */
	private static function get_php_file( $post_id, $revision, $kind ) {
		// The plugin version is part of the name so files compiled by an older loader are rebuilt after an update.
		$version = str_replace( '.', '-', PREMIUM_ADDONS_VERSION );

		return trailingslashit( self::get_storage_directory() ) . sanitize_key( $kind ) . '-' . absint( $post_id ) . '-' . absint( $revision ) . '-' . sanitize_key( $version ) . '.php';
	}

	/**
	 * Get the per-site directory that holds generated PHP files.
	 *
	 * @return string
	 */
	private static function get_storage_directory() {
		return trailingslashit( sys_get_temp_dir() ) . 'premium-addons-custom-widgets-' . substr( hash( 'sha256', wp_salt( 'auth' ) . get_current_blog_id() . ABSPATH ), 0, 24 );
	}

	/**
	 * Check whether a path is equal to or nested under another path.
	 *
	 * @param string|false $path        Path to check.
	 * @param string       $parent_path Parent path.
	 * @return bool
	 */
	private static function path_is_within( $path, $parent_path ) {
		if ( ! is_string( $path ) ) {
			return true;
		}

		$path        = trailingslashit( strtolower( wp_normalize_path( $path ) ) );
		$parent_path = trailingslashit( strtolower( wp_normalize_path( $parent_path ) ) );

		return 0 === strpos( $path, $parent_path );
	}

	/**
	 * Store a bounded editor-preview failure message for the list ability.
	 *
	 * @param int    $post_id Widget record ID.
	 * @param string $message Failure message.
	 * @return void
	 */
	private static function save_preview_error( $post_id, $message ) {
		$message = sanitize_text_field( $message );
		update_post_meta( $post_id, self::META_PREVIEW_ERROR, wp_slash( substr( $message, 0, 500 ) ) );
	}
}
