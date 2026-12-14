<?php
/**
 * Uninstall cleanup for usage tracking.
 *
 * Removes only the tracker's own options and scheduled events. Ticker posts,
 * their meta, and every other plugin option are deliberately preserved.
 *
 * @package TickerPress
 */

// Exit if accessed directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( version_compare( get_bloginfo( 'version' ), '6.9', '>=' ) && ! is_a( $GLOBALS['wpdb'], 'WP_SQLite_DB' ) ) {
	require_once __DIR__ . '/libraries/action-scheduler/action-scheduler.php';
}
require_once __DIR__ . '/includes/Usage_Tracking/Tracker.php';

\TickerPress\Usage_Tracking\Tracker::cancel_scheduled();

$tickerpress_usage_tracking_options = array(
	'tickerpress_usage_tracking_enabled',
	'tickerpress_usage_tracking_salt',
	'tickerpress_usage_tracking_first_seen',
	'tickerpress_usage_tracking_last_sent',
	'tickerpress_usage_tracking_send_count',
	'tickerpress_usage_tracking_last_version',
	'tickerpress_usage_tracking_last_error',
	'tickerpress_usage_tracking_failures',
	'tickerpress_usage_tracking_backoff_until',
	'tickerpress_usage_tracking_retry_after',
	'tickerpress_usage_tracking_paused',
);

foreach ( $tickerpress_usage_tracking_options as $tickerpress_usage_tracking_option ) {
	delete_option( $tickerpress_usage_tracking_option );
}
