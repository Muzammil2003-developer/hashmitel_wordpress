<?php
/**
 * Consent state, scheduling, cadence, and background callbacks for usage tracking.
 *
 * @package TickerPress
 */

namespace TickerPress\Usage_Tracking;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns every usage-tracking decision and write.
 *
 * No other code reads the consent option directly. Reports are sent only from
 * a scheduled event. Opting out stops reports on this site and removes the
 * local identity; it cannot delete the report already stored by the receiver,
 * because that service exposes no deletion route.
 */
final class Tracker {

	/**
	 * Consent option. Absent means default-on; `'0'` is the only off value.
	 *
	 * @var string
	 */
	const OPTION_ENABLED = 'tickerpress_usage_tracking_enabled';

	/**
	 * Local fingerprint salt.
	 *
	 * @var string
	 */
	const OPTION_SALT = 'tickerpress_usage_tracking_salt';

	/**
	 * First-seen timestamp.
	 *
	 * @var string
	 */
	const OPTION_FIRST_SEEN = 'tickerpress_usage_tracking_first_seen';

	/**
	 * Last accepted send timestamp.
	 *
	 * @var string
	 */
	const OPTION_LAST_SENT = 'tickerpress_usage_tracking_last_sent';

	/**
	 * Accepted send counter.
	 *
	 * @var string
	 */
	const OPTION_SEND_COUNT = 'tickerpress_usage_tracking_send_count';

	/**
	 * Plugin version of the last accepted send.
	 *
	 * @var string
	 */
	const OPTION_LAST_VERSION = 'tickerpress_usage_tracking_last_version';

	/**
	 * Short diagnostics code for the last failure.
	 *
	 * @var string
	 */
	const OPTION_LAST_ERROR = 'tickerpress_usage_tracking_last_error';

	/**
	 * Consecutive transient failures.
	 *
	 * @var string
	 */
	const OPTION_FAILURES = 'tickerpress_usage_tracking_failures';

	/**
	 * End of the temporary daily-retry window.
	 *
	 * @var string
	 */
	const OPTION_BACKOFF_UNTIL = 'tickerpress_usage_tracking_backoff_until';

	/** Earliest permitted retry after a receiver rate limit. */
	const OPTION_RETRY_AFTER = 'tickerpress_usage_tracking_retry_after';

	/**
	 * Plugin version that paused reporting after a permanent error.
	 *
	 * @var string
	 */
	const OPTION_PAUSED = 'tickerpress_usage_tracking_paused';

	/**
	 * Usage-report action hook.
	 *
	 * @var string
	 */
	const SEND_HOOK = 'tickerpress_usage_tracking_send';

	/** Action Scheduler group for usage reports. */
	const ACTION_GROUP = 'tickerpress';

	/** Distinguishes queued actions from legacy WP-Cron events on the same hook. */
	const ACTION_ARGS = array( 'action-scheduler' );

	/**
	 * Lock transient that prevents overlapping sends.
	 *
	 * @var string
	 */
	const LOCK = 'tickerpress_usage_tracking_lock';

	/**
	 * Accepted sends before switching from weekly to monthly.
	 *
	 * @var int
	 */
	const MONTHLY_AFTER = 8;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( __CLASS__, 'init' ), 20 );
		add_action( self::SEND_HOOK, array( __CLASS__, 'send' ) );
	}

	/**
	 * Returns whether usage tracking is enabled.
	 *
	 * A stored admin choice always wins. Only an absent option consults the
	 * default filter, so a later filter change cannot flip an explicit choice.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$stored = get_option( self::OPTION_ENABLED, null );

		if ( null !== $stored ) {
			return '0' !== (string) $stored;
		}

		/**
		 * Filters the default usage-tracking state for never-configured sites.
		 *
		 * Has no effect once an administrator has stored an explicit choice.
		 *
		 * @since 0.1.0
		 * @param bool $enabled Default state.
		 */
		return (bool) apply_filters( 'tickerpress_usage_tracking_default_enabled', true );
	}

	/**
	 * Whether a permanent error paused reporting for the current version.
	 *
	 * @return bool
	 */
	public static function is_paused() {
		return defined( 'TICKERPRESS_VERSION' ) && (string) TICKERPRESS_VERSION === (string) get_option( self::OPTION_PAUSED, '' );
	}

	/**
	 * Reconciles the background queue after WordPress has loaded its plugins.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::is_admin_context() ) {
			self::ensure_scheduled();
		}
	}

	/**
	 * Restores a missing report, moves up an upgrade report when needed,
	 * and transfers the next legacy due date to Action Scheduler.
	 *
	 * @return void
	 */
	public static function ensure_scheduled() {
		$paused_version = (string) get_option( self::OPTION_PAUSED, '' );
		$last_sent      = (int) get_option( self::OPTION_LAST_SENT, 0 );

		if ( $last_sent && '' !== $paused_version && defined( 'TICKERPRESS_VERSION' ) && TICKERPRESS_VERSION !== $paused_version ) {
			delete_option( self::OPTION_PAUSED );
		}

		if ( ! self::can_report() ) {
			self::cancel_scheduled();
			return;
		}
		if ( ! self::scheduler_ready() ) {
			return;
		}

		$next = as_next_scheduled_action( self::SEND_HOOK, self::ACTION_ARGS, self::ACTION_GROUP );
		if ( true === $next ) {
			// A send is in progress and will schedule its successor.
			return;
		}

		$legacy   = wp_get_scheduled_event( self::SEND_HOOK );
		$now      = time();
		$retry_at = (int) get_option( self::OPTION_RETRY_AFTER, 0 );
		$backoff  = (int) get_option( self::OPTION_BACKOFF_UNTIL, 0 );
		if ( $legacy && ! $legacy->schedule && $legacy->timestamp === $backoff && $backoff > $now ) {
			// Older releases used the same option for a rate limit and the daily retry window.
			self::store_option( self::OPTION_RETRY_AFTER, $backoff );
			delete_option( self::OPTION_BACKOFF_UNTIL );
			$retry_at = $backoff;
		}

		if ( $retry_at > $now ) {
			$due = $retry_at;
		} else {
			$regular_due = $last_sent ? $last_sent + self::interval() : $now + MINUTE_IN_SECONDS;
			$due         = $next ?: ( $legacy ? $legacy->timestamp : ( $retry_at ?: $regular_due ) );
			if ( $last_sent && defined( 'TICKERPRESS_VERSION' ) && TICKERPRESS_VERSION !== get_option( self::OPTION_LAST_VERSION, '' ) ) {
				$due = min( $due, $now + DAY_IN_SECONDS + wp_rand( 0, HOUR_IN_SECONDS ) );
			}
		}

		if ( $next && $next !== $due ) {
			self::cancel_actions();
			$next = false;
		}

		if ( $next || self::schedule_action( max( $due, $now ) ) ) {
			self::clear_legacy_events();
		}
	}

	/**
	 * Sends one queued report and schedules its successor using the latest state.
	 *
	 * @param string $source Marker supplied by our Action Scheduler action.
	 * @return void
	 */
	public static function send( $source = '' ) {
		if ( self::ACTION_ARGS[0] !== $source || ! self::scheduler_ready() ) {
			return;
		}

		// Consent is re-checked so an opt-out beats an already-queued action.
		if ( ! self::can_report() ) {
			return;
		}

		$retry_at = (int) get_option( self::OPTION_RETRY_AFTER, 0 );
		if ( $retry_at > time() ) {
			self::schedule_action( $retry_at, false );
			return;
		}

		if ( get_transient( self::LOCK ) ) {
			return;
		}

		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		try {
			$site    = self::get_site_id();
			$payload = ( new Data_Collector( tickerpress()->get_ticker_repository() ) )->build( $site, time() );
			$result  = Client::post( $payload );

			if ( ! self::is_enabled() ) {
				return;
			}

			if ( ! empty( $result['success'] ) ) {
				self::handle_success();
			} else {
				self::handle_failure( $result );
			}
		} catch ( \Throwable $exception ) {
			self::store_error( 'exception' );
		} finally {
			delete_transient( self::LOCK );
		}

		if ( self::can_report() ) {
			$retry_at = (int) get_option( self::OPTION_RETRY_AFTER, 0 );
			$due      = $retry_at > time() ? $retry_at : time() + self::interval();
			// The current action still owns the unique key until this callback returns.
			self::schedule_action( $due, false );
		}
	}

	/**
	 * Writes the opt-out, clears the queue and forgets the local identity.
	 *
	 * There is no deletion request any more: the receiver has no delete route,
	 * and inventing one would be a call it does not answer. Stored server-side
	 * rows age out under the service's retention policy; a deletion route is a
	 * follow-up.
	 *
	 * @return void
	 */
	public static function opt_out() {
		// Written first so nothing below can run with the flag still on.
		self::store_option( self::OPTION_ENABLED, '0' );

		self::cancel_scheduled();

		foreach ( self::tracking_options() as $option ) {
			if ( self::OPTION_ENABLED !== $option ) {
				delete_option( $option );
			}
		}

		// Re-enabling creates a new site digest. Reports can still be grouped
		// by their reported origin on the receiver.
	}

	/**
	 * Returns the current fingerprint without creating a salt.
	 *
	 * @return string
	 */
	public static function current_site_id() {
		$salt = get_option( self::OPTION_SALT, '' );
		if ( ! is_string( $salt ) || 64 !== strlen( $salt ) ) {
			return '';
		}

		return hash( 'sha256', untrailingslashit( strtolower( home_url( '/' ) ) ) . '|' . $salt );
	}

	/**
	 * Returns the fingerprint, creating the salt on the first send.
	 *
	 * @return string
	 */
	public static function get_site_id() {
		$salt = get_option( self::OPTION_SALT, '' );
		if ( ! is_string( $salt ) || 64 !== strlen( $salt ) ) {
			$salt = self::generate_salt();
			self::store_option( self::OPTION_SALT, $salt );
		}

		if ( ! (int) get_option( self::OPTION_FIRST_SEEN, 0 ) ) {
			self::store_option( self::OPTION_FIRST_SEEN, time() );
		}

		return hash( 'sha256', untrailingslashit( strtolower( home_url( '/' ) ) ) . '|' . $salt );
	}

	/**
	 * Records an accepted send and reschedules the cadence.
	 *
	 * @return void
	 */
	private static function handle_success() {
		$count = (int) get_option( self::OPTION_SEND_COUNT, 0 ) + 1;

		self::store_option( self::OPTION_LAST_SENT, time() );
		self::store_option( self::OPTION_SEND_COUNT, $count );
		self::store_option( self::OPTION_LAST_VERSION, defined( 'TICKERPRESS_VERSION' ) ? (string) TICKERPRESS_VERSION : '' );
		self::store_option( self::OPTION_FIRST_SEEN, (int) get_option( self::OPTION_FIRST_SEEN, 0 ) ? (int) get_option( self::OPTION_FIRST_SEEN, 0 ) : time() );

		delete_option( self::OPTION_LAST_ERROR );
		delete_option( self::OPTION_FAILURES );
		delete_option( self::OPTION_BACKOFF_UNTIL );
		delete_option( self::OPTION_RETRY_AFTER );
	}

	/**
	 * Records a failed send and applies the retry policy.
	 *
	 * A `429` names its own wait in `Retry-After`, which wins over the local
	 * backoff. Every other retryable failure keeps the three-day daily-retry
	 * window.
	 *
	 * @param array{success:bool,code:string,permanent:bool,retry_after:int} $result Client result.
	 * @return void
	 */
	private static function handle_failure( $result ) {
		$code = isset( $result['code'] ) ? self::sanitize_code( $result['code'] ) : 'unknown';
		self::store_error( $code );

		if ( ! empty( $result['permanent'] ) ) {
			self::store_option( self::OPTION_PAUSED, defined( 'TICKERPRESS_VERSION' ) ? (string) TICKERPRESS_VERSION : '' );
			self::cancel_actions();
			return;
		}

		$retry_after = isset( $result['retry_after'] ) ? (int) $result['retry_after'] : 0;

		if ( $retry_after > 0 ) {
			self::store_option( self::OPTION_RETRY_AFTER, time() + $retry_after );
			return;
		}

		delete_option( self::OPTION_RETRY_AFTER );
		self::expire_backoff();

		$failures = (int) get_option( self::OPTION_FAILURES, 0 ) + 1;
		self::store_option( self::OPTION_FAILURES, $failures );

		if ( $failures >= 3 && ! (int) get_option( self::OPTION_BACKOFF_UNTIL, 0 ) ) {
			self::store_option( self::OPTION_BACKOFF_UNTIL, time() + 3 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Clears an expired retry window.
	 *
	 * @return void
	 */
	private static function expire_backoff() {
		$until = (int) get_option( self::OPTION_BACKOFF_UNTIL, 0 );
		if ( $until && time() >= $until ) {
			delete_option( self::OPTION_BACKOFF_UNTIL );
			delete_option( self::OPTION_FAILURES );
		}
	}

	/**
	 * Returns the normal delay until the next report.
	 *
	 * @return int
	 */
	private static function interval() {
		$backoff = (int) get_option( self::OPTION_BACKOFF_UNTIL, 0 );
		if ( $backoff > time() ) {
			return min( DAY_IN_SECONDS, $backoff - time() );
		}

		return (int) get_option( self::OPTION_SEND_COUNT, 0 ) >= self::MONTHLY_AFTER ? 30 * DAY_IN_SECONDS : WEEK_IN_SECONDS;
	}

	/** Whether Action Scheduler has initialized its store. */
	private static function scheduler_ready() {
		return class_exists( '\ActionScheduler', false ) && \ActionScheduler::is_initialized();
	}

	/** Whether a queued report may be sent. */
	private static function can_report() {
		return self::is_enabled() && ! self::is_paused() && self::reporting_allowed() && Client::is_configured();
	}

	/**
	 * Queues one report.
	 *
	 * @param int  $due    Report timestamp.
	 * @param bool $unique Whether to prevent a duplicate pending or running action.
	 * @return int Action ID, or zero when no action was created.
	 */
	private static function schedule_action( $due, $unique = true ) {
		return as_schedule_single_action( $due, self::SEND_HOOK, self::ACTION_ARGS, self::ACTION_GROUP, $unique );
	}

	/** Cancels pending reports without touching other products' jobs. */
	private static function cancel_actions() {
		as_unschedule_all_actions( self::SEND_HOOK, self::ACTION_ARGS, self::ACTION_GROUP );
	}

	/** Removes entries created by releases that used WP-Cron. */
	private static function clear_legacy_events() {
		wp_clear_scheduled_hook( self::SEND_HOOK );
		wp_unschedule_hook( 'tickerpress_usage_tracking_delete' );
	}

	/** Cleans up this plugin's queue on opt-out, deactivation, or uninstall. */
	public static function cancel_scheduled() {
		if ( self::scheduler_ready() ) {
			self::cancel_actions();
		}

		self::clear_legacy_events();
	}

	/**
	 * Whether this WordPress environment is eligible to report.
	 *
	 * @return bool
	 */
	private static function reporting_allowed() {
		if ( 'production' !== wp_get_environment_type() || ( is_multisite() && ! is_main_site() ) ) {
			return false;
		}

		$host = strtolower( rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), '.' ) );
		if ( false === strpos( $host, '.' ) || preg_match( '/(?:^|\.)(?:localhost|local|test|invalid|example|wp\.build)$/D', $host ) ) {
			return false;
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 )
			&& ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}

		/**
		 * Hard code-level kill switch for eligible sites, including explicit opt-ins.
		 *
		 * @since 0.1.0
		 * @param bool $allowed Whether reporting may run.
		 */
		return (bool) apply_filters( 'tickerpress_usage_tracking_is_allowed', true );
	}

	/**
	 * Whether the current request can change scheduling state.
	 *
	 * @return bool
	 */
	private static function is_admin_context() {
		return is_admin()
			|| ( defined( 'DOING_CRON' ) && DOING_CRON )
			|| ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * Generates a 64-character hexadecimal salt.
	 *
	 * @return string
	 */
	private static function generate_salt() {
		try {
			return bin2hex( random_bytes( 32 ) );
		} catch ( \Exception $exception ) {
			return md5( uniqid( (string) wp_rand(), true ) ) . md5( uniqid( (string) wp_rand(), true ) );
		}
	}

	/**
	 * Options owned by the tracker.
	 *
	 * @return array<int,string>
	 */
	private static function tracking_options() {
		return array(
			self::OPTION_ENABLED,
			self::OPTION_SALT,
			self::OPTION_FIRST_SEEN,
			self::OPTION_LAST_SENT,
			self::OPTION_SEND_COUNT,
			self::OPTION_LAST_VERSION,
			self::OPTION_LAST_ERROR,
			self::OPTION_FAILURES,
			self::OPTION_BACKOFF_UNTIL,
			self::OPTION_RETRY_AFTER,
			self::OPTION_PAUSED,
		);
	}

	/**
	 * Persists a tracking option without autoloading it.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	private static function store_option( $key, $value ) {
		update_option( $key, $value, false );
	}

	/**
	 * Stores a short diagnostics code.
	 *
	 * @param string $code Error code.
	 * @return void
	 */
	private static function store_error( $code ) {
		self::store_option( self::OPTION_LAST_ERROR, self::sanitize_code( $code ) );
	}

	/**
	 * Reduces a code to letters, digits, and underscores.
	 *
	 * Response bodies are never stored.
	 *
	 * @param mixed $code Raw code.
	 * @return string
	 */
	private static function sanitize_code( $code ) {
		return substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $code ) ), 0, 40 );
	}
}
