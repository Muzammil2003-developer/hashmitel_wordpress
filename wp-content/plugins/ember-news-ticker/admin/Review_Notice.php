<?php
/**
 * Contextual WordPress.org review prompt for the Ember Ticker dashboard.
 *
 * @package TickerPress
 */

namespace TickerPress\Admin;

use TickerPress\Placement\Placement_Usage;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows a dismissible review prompt on the plugin dashboard after a ticker is placed.
 */
final class Review_Notice {

	const ACTION                = 'tickerpress_review_notice';
	const NONCE_ACTION          = 'tickerpress_review_notice_action';
	const REVIEW_URL            = 'https://wordpress.org/support/plugin/ember-news-ticker/reviews/#new-post';
	const INSTALLED_OPTION      = 'tickerpress_installed_at';
	const DISMISS_META_KEY      = 'tickerpress_review_notice_dismissed';
	const SNOOZE_META_KEY       = 'tickerpress_review_notice_snoozed_until';
	const CAPABILITY            = 'manage_options';
	const MINIMUM_AGE           = 14 * DAY_IN_SECONDS;
	const SNOOZE_DURATION       = 7 * DAY_IN_SECONDS;

	/** @var Placement_Usage */
	private $placement_usage;

	/** @param Placement_Usage $placement_usage Site-wide placement status. */
	public function __construct( Placement_Usage $placement_usage ) {
		$this->placement_usage = $placement_usage;
	}

	/** Registers the notice and its authenticated action handler. */
	public function register_hooks() {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_action' ) );
	}

	/** Whether the current administrator should see the prompt. */
	public function should_display() {
		if ( ! current_user_can( self::CAPABILITY ) || ! $this->is_dashboard_screen() ) {
			return false;
		}

		$installed_at = $this->observed_install_time();
		if ( $this->is_hidden() || $installed_at <= 0 || ( time() - $installed_at ) < self::MINIMUM_AGE ) {
			return false;
		}

		return ! empty( $this->placement_usage->get_used_ids() );
	}

	/** Renders the standard WordPress notice on the plugin dashboard. */
	public function render() {
		if ( ! $this->should_display() ) {
			return;
		}
		?>
		<div class="notice notice-info tickerpress-review-notice">
			<p>
				<?php
				printf(
					/* translators: %s: Plugin name. */
					esc_html__( '%s has been active on this site for a while now. You can share your experience with other site owners on WordPress.org.', 'ember-news-ticker' ),
					'<strong>' . esc_html__( 'Ember News Ticker', 'ember-news-ticker' ) . '</strong>'
				);
				?>
			</p>
			<p class="tickerpress-review-notice__actions">
				<a class="button button-primary" href="<?php echo esc_url( self::REVIEW_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'ember-news-ticker' ); ?></a>
				<a href="<?php echo esc_url( $this->action_url( 'remind' ) ); ?>"><?php esc_html_e( 'Remind me later', 'ember-news-ticker' ); ?></a>
				<a href="<?php echo esc_url( $this->action_url( 'dismiss' ) ); ?>"><?php esc_html_e( 'Dismiss', 'ember-news-ticker' ); ?></a>
			</p>
		</div>
		<?php
	}

	/** Handles a nonce-protected prompt action from admin-post.php. */
	public function handle_action() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'ember-news-ticker' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated against the action allow-list below.
		$action = isset( $_GET['notice_action'] ) ? sanitize_key( wp_unslash( $_GET['notice_action'] ) ) : '';
		if ( ! in_array( $action, array( 'dismiss', 'remind' ), true ) ) {
			wp_die( esc_html__( 'Unsupported review prompt action.', 'ember-news-ticker' ), '', array( 'response' => 400 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified on the next line.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION . '_' . $action ) ) {
			wp_die( esc_html__( 'This review prompt link has expired. Please try again.', 'ember-news-ticker' ), '', array( 'response' => 403 ) );
		}

		if ( 'dismiss' === $action ) {
			$this->dismiss();
		} else {
			$this->snooze();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . Dashboard::MENU_SLUG ) );
		exit;
	}

	/** Permanently dismisses the prompt for the current user and site. */
	public function dismiss() {
		$user_id = get_current_user_id();
		update_user_meta( $user_id, $this->meta_key( self::DISMISS_META_KEY ), '1' );
		delete_user_meta( $user_id, $this->meta_key( self::SNOOZE_META_KEY ) );
	}

	/** Hides the prompt for the current user and site for seven days. */
	public function snooze() {
		update_user_meta( get_current_user_id(), $this->meta_key( self::SNOOZE_META_KEY ), time() + self::SNOOZE_DURATION );
	}

	/**
	 * Records the first authorized dashboard observation without backdating.
	 *
	 * Existing timestamps are never changed. `add_option()` is atomic, so two
	 * concurrent first visits keep whichever value was written first.
	 *
	 * @return int Observation timestamp, or 0 when the existing value is invalid.
	 */
	private function observed_install_time() {
		$installed_at = get_option( self::INSTALLED_OPTION, 0 );
		if ( is_numeric( $installed_at ) && (int) $installed_at > 0 ) {
			return (int) $installed_at;
		}

		$now = time();
		if ( add_option( self::INSTALLED_OPTION, $now, '', false ) ) {
			return $now;
		}

		$installed_at = get_option( self::INSTALLED_OPTION, 0 );
		return is_numeric( $installed_at ) && (int) $installed_at > 0 ? (int) $installed_at : 0;
	}

	/** Whether the prompt is dismissed or inside an active snooze window. */
	private function is_hidden() {
		$user_id = get_current_user_id();

		if ( '1' === (string) get_user_meta( $user_id, $this->meta_key( self::DISMISS_META_KEY ), true ) ) {
			return true;
		}

		return (int) get_user_meta( $user_id, $this->meta_key( self::SNOOZE_META_KEY ), true ) > time();
	}

	/** Whether the current screen is the Ember Ticker dashboard. */
	private function is_dashboard_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'toplevel_page_' . Dashboard::MENU_SLUG === $screen->id;
	}

	/** Builds a nonce-protected admin-post URL for one prompt action. */
	private function action_url( $action ) {
		$url = add_query_arg(
			array(
				'action'        => self::ACTION,
				'notice_action' => $action,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, self::NONCE_ACTION . '_' . $action );
	}

	/** Prefixes user meta with the site ID so multisite choices stay local. */
	private function meta_key( $key ) {
		return $key . '_' . (int) get_current_blog_id();
	}
}
