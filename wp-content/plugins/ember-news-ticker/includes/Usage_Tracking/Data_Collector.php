<?php
/**
 * Builds the aggregate usage-tracking payload.
 *
 * @package TickerPress
 */

namespace TickerPress\Usage_Tracking;

use TickerPress\Data\Schema;
use TickerPress\Post_Types\Ticker_Post_Type;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads ticker configuration and WordPress environment facts.
 *
 * The receiver accepts one flat envelope: `schema`, `product`, `site_id`,
 * `site`, `plugin`, `wp`, `php` and a `metrics` map of booleans and bounded
 * integers. Nothing is read from post content, titles, feed or page URLs, or
 * user data, and every value below is a counter, boolean, version string, or
 * the canonical site origin. A metric key may only match
 * `[a-z][a-z0-9_]{0,39}`, so nested maps and arrays are flattened here.
 */
final class Data_Collector {

	/**
	 * Product key used by the reporting service.
	 *
	 * @var string
	 */
	const PRODUCT = Client::PRODUCT;

	/**
	 * Most per-component instance keys one report may carry.
	 *
	 * The receiver refuses a metrics map above 64 keys, so component keys are
	 * bounded well below that no matter how many component types exist.
	 *
	 * @var int
	 */
	const COMPONENT_KEY_MAX = 20;

	/**
	 * Longest component slug used inside a metric key.
	 *
	 * `component_` (10) + slug + `_instances` (10) must stay within the
	 * receiver's 40-character metric key limit.
	 *
	 * @var int
	 */
	const COMPONENT_SLUG_MAX = 20;

	/**
	 * Configuration repository.
	 *
	 * Deliberately untyped so smoke tests can supply a deterministic double.
	 *
	 * @var \TickerPress\Data\Ticker_Repository
	 */
	private $ticker_repository;

	/**
	 * @param \TickerPress\Data\Ticker_Repository $ticker_repository Configuration repository.
	 */
	public function __construct( $ticker_repository ) {
		$this->ticker_repository = $ticker_repository;
	}

	/**
	 * Builds one payload.
	 *
	 * `site` is only present when a usable origin can be built; an install
	 * whose `home_url()` yields nothing sends the envelope without it.
	 *
	 * @param string   $site Site digest.
	 * @param int|null $now  Unix timestamp for deterministic tests.
	 * @return array<string,mixed>
	 */
	public function build( $site, $now = null ) {
		$now     = null === $now ? time() : (int) $now;
		$tickers = $this->ticker_posts();
		$counts  = $this->ticker_counts();
		$metrics = $this->collect_metrics( $tickers, $now );

		$metrics['tickers_total']     = $counts['total'];
		$metrics['tickers_published'] = $counts['published'];

		// A stable key order keeps the body deterministic for the same input.
		ksort( $metrics );

		$payload = array(
			'schema'  => Client::SCHEMA_VERSION,
			'product' => Client::PRODUCT,
			'site_id' => strtolower( (string) $site ),
			'site'    => $this->site_origin(),
			'plugin'  => $this->version_string( defined( 'TICKERPRESS_VERSION' ) ? (string) TICKERPRESS_VERSION : '' ),
			'wp'      => $this->version_string( (string) get_bloginfo( 'version' ) ),
			'php'     => $this->version_string( PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION ),
			'metrics' => $metrics,
		);

		// The receiver's origin type refuses an empty string, so a site whose
		// `home_url()` yields nothing would be rejected forever and never
		// report again. Omit the key instead: it is optional, and `site_id`
		// still identifies the site.
		if ( '' === $payload['site'] ) {
			unset( $payload['site'] );
		}

		return $payload;
	}

	/**
	 * Returns the canonical site origin.
	 *
	 * The receiver shows which site a report came from, so the origin travels
	 * beside the salted `site_id`. It is built from `home_url()` so it always
	 * describes this install, never the page a report happened to run on, and
	 * it is reduced to scheme and host: lower-case, no path, no query, no user
	 * info and no trailing slash. A port is kept only when it is not the
	 * default for the scheme.
	 *
	 * @return string Empty when `home_url()` yields no usable origin.
	 */
	private function site_origin() {
		$home   = home_url( '/' );
		$scheme = strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
			return '';
		}

		// Keep hostname and IPv6 literal characters only, so nothing from a
		// malformed or hostile `home` option can reach the receiver.
		if ( 1 !== preg_match( '/^[a-z0-9.:\-\[\]]+$/D', $host ) ) {
			return '';
		}

		$port    = (int) wp_parse_url( $home, PHP_URL_PORT );
		$default = 'https' === $scheme ? 443 : 80;
		$origin  = $scheme . '://' . $host;

		if ( $port > 0 && $port !== $default ) {
			$origin .= ':' . $port;
		}

		return $origin;
	}

	/**
	 * Collects aggregate configuration metrics as one flat map.
	 *
	 * @param array<int,\WP_Post> $tickers Ticker posts.
	 * @param int                 $now     Current timestamp.
	 * @return array<string,int|bool>
	 */
	private function collect_metrics( $tickers, $now ) {
		$metrics   = $this->empty_metrics();
		$instances = array();
		$modes     = array( 'continuous', 'slide', 'fade' );

		foreach ( $tickers as $ticker ) {
			$configuration = $this->ticker_repository->get_configuration( $ticker->ID );
			if ( is_wp_error( $configuration ) || ! is_array( $configuration ) ) {
				continue;
			}

			$content   = isset( $configuration['content'] ) && is_array( $configuration['content'] ) ? $configuration['content'] : array();
			$design    = isset( $configuration['design'] ) && is_array( $configuration['design'] ) ? $configuration['design'] : array();
			$animation = isset( $configuration['animation'] ) && is_array( $configuration['animation'] ) ? $configuration['animation'] : array();
			$placement = isset( $configuration['placement'] ) && is_array( $configuration['placement'] ) ? $configuration['placement'] : array();

			if ( ! empty( $configuration['enabled'] ) ) {
				++$metrics['tickers_enabled'];
			}

			$mode = isset( $animation['animation'] ) ? (string) $animation['animation'] : '';
			if ( in_array( $mode, $modes, true ) ) {
				++$metrics[ 'animation_' . $mode ];
			}
			if ( ! empty( $animation['pauseOnHover'] ) ) {
				++$metrics['animation_pause_on_hover'];
			}

			if ( ! empty( $content['showLabel'] ) ) {
				++$metrics['design_label_enabled'];
			}
			if ( ! empty( $design['navigationEnabled'] ) ) {
				++$metrics['design_navigation_enabled'];
			}

			$automatic = ! empty( $placement['automaticPlacement'] );
			$position  = isset( $placement['placement'] ) ? (string) $placement['placement'] : '';
			$fixed     = $automatic && isset( $placement['positioning'] ) && 'fixed' === $placement['positioning'];

			if ( $automatic ) {
				++$metrics['tickers_automatic'];

				if ( 'top' === $position ) {
					++$metrics['placement_automatic_top'];
				} elseif ( 'bottom' === $position ) {
					++$metrics['placement_automatic_bottom'];
				}

				if ( $fixed ) {
					++$metrics['placement_fixed'];
				}
				if ( ! empty( $placement['reserveSpace'] ) ) {
					++$metrics['placement_reserve_space'];
				}
				if ( isset( $placement['scheduleType'] ) && 'always' !== $placement['scheduleType'] ) {
					++$metrics['placement_schedule'];
				}
				if ( $this->has_device_targeting( $placement ) ) {
					++$metrics['placement_device_targeting'];
				}
			}

			if ( $this->has_page_conditions( isset( $configuration['displayConditions'] ) ? $configuration['displayConditions'] : array() ) ) {
				++$metrics['placement_page_conditions'];
			}

			foreach ( $configuration['extras'] ?? array() as $extra ) {
				$key = 'extra_' . str_replace( '-', '_', $extra['type'] ) . '_enabled';
				if ( ! empty( $extra['enabled'] ) && isset( $metrics[ $key ] ) ) {
					++$metrics[ $key ];
				}
			}

			if ( isset( $configuration['components'] ) && is_array( $configuration['components'] ) ) {
				foreach ( $configuration['components'] as $component ) {
					if ( ! is_array( $component ) || empty( $component['type'] ) ) {
						continue;
					}

					$slug = $this->component_slug( $component['type'] );
					if ( '' === $slug ) {
						continue;
					}

					$instances[ $slug ] = isset( $instances[ $slug ] ) ? $instances[ $slug ] + 1 : 1;
					++$metrics['components_instances'];
					if ( ! empty( $component['enabled'] ) ) {
						++$metrics['components_enabled_instances'];
					}
				}
			}
		}

		ksort( $instances );
		$metrics['components_types'] = count( $instances );

		foreach ( array_slice( $instances, 0, self::COMPONENT_KEY_MAX, true ) as $slug => $count ) {
			$metrics[ 'component_' . $slug . '_instances' ] = $count;
		}

		$lifecycle = $this->lifecycle( $tickers );

		$metrics['installed_days']                 = $this->installed_days( $now );
		$metrics['lifecycle_starter_ticker']       = $lifecycle['has_starter_ticker'];
		$metrics['lifecycle_edited_after_starter'] = $lifecycle['edited_after_starter'];

		$pro = $this->pro_state();
		$metrics['pro_active'] = $pro['active'];
		if ( null !== $pro['licensed'] ) {
			$metrics['pro_licensed'] = $pro['licensed'];
		}

		return $metrics;
	}

	/**
	 * Returns the empty metric map.
	 *
	 * Every fixed key is always present so the receiver never has to infer
	 * absence.
	 *
	 * @return array<string,int|bool>
	 */
	private function empty_metrics() {
		return array(
			'tickers_total'                  => 0,
			'tickers_published'              => 0,
			'tickers_enabled'                => 0,
			'tickers_automatic'              => 0,
			'components_types'               => 0,
			'components_instances'           => 0,
			'components_enabled_instances'   => 0,
			'animation_continuous'           => 0,
			'animation_slide'                => 0,
			'animation_fade'                 => 0,
			'animation_pause_on_hover'       => 0,
			'placement_automatic_top'        => 0,
			'placement_automatic_bottom'     => 0,
			'placement_fixed'                => 0,
			'placement_reserve_space'        => 0,
			'placement_page_conditions'      => 0,
			'placement_schedule'             => 0,
			'placement_device_targeting'     => 0,
			'design_label_enabled'           => 0,
			'design_navigation_enabled'      => 0,
			'extra_button_enabled'           => 0,
			'extra_email_signup_enabled'     => 0,
			'extra_countdown_enabled'        => 0,
			'extra_coupon_enabled'           => 0,
			'installed_days'                 => 0,
			'lifecycle_starter_ticker'       => false,
			'lifecycle_edited_after_starter' => false,
			'multisite'                      => (bool) is_multisite(),
			'ssl'                            => (bool) is_ssl(),
			'config_schema'                  => (int) Schema::VERSION,
			'pro_active'                     => false,
		);
	}

	/**
	 * Reads total and published ticker counts.
	 *
	 * @return array{total:int,published:int}
	 */
	private function ticker_counts() {
		$counts = wp_count_posts( Ticker_Post_Type::POST_TYPE );
		$total  = 0;

		if ( is_object( $counts ) ) {
			foreach ( array( 'publish', 'future', 'draft', 'pending', 'private' ) as $status ) {
				$total += isset( $counts->$status ) ? (int) $counts->$status : 0;
			}

			return array(
				'total'     => $total,
				'published' => isset( $counts->publish ) ? (int) $counts->publish : 0,
			);
		}

		return array(
			'total'     => 0,
			'published' => 0,
		);
	}

	/**
	 * Returns every non-trashed ticker post.
	 *
	 * @return array<int,\WP_Post>
	 */
	private function ticker_posts() {
		return get_posts(
			array(
				'post_type'        => Ticker_Post_Type::POST_TYPE,
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
	}

	/**
	 * Computes install age in days.
	 *
	 * @param int $now Current timestamp.
	 * @return int
	 */
	private function installed_days( $now ) {
		$installed = (int) get_option( 'tickerpress_installed_at', 0 );
		if ( ! $installed ) {
			$installed = (int) get_option( 'tickerpress_usage_tracking_first_seen', 0 );
		}
		if ( ! $installed || $now < $installed ) {
			return 0;
		}

		return max( 0, (int) floor( ( $now - $installed ) / DAY_IN_SECONDS ) );
	}

	/**
	 * Reports whether Pro is active, its version, and its licence state.
	 *
	 * The licence key is never read. Pro reports only a boolean through the
	 * `tickerpress_usage_tracking_pro_licensed` filter. Its version has no
	 * place in a metrics report, so only the boolean is sent.
	 *
	 * @return array{active:bool,version:string,licensed:bool|null}
	 */
	private function pro_state() {
		$active  = defined( 'TICKERPRESS_PRO_VERSION' ) || (bool) apply_filters( 'tickerpress_editor_pro_active', false );
		$version = defined( 'TICKERPRESS_PRO_VERSION' ) ? (string) TICKERPRESS_PRO_VERSION : '';

		/**
		 * Filters the aggregate Pro licence state.
		 *
		 * Pro owns licensing and reports only a boolean. The default is null so
		 * an absent or non-reporting Pro never implies "unlicensed".
		 *
		 * @since 0.1.0
		 * @param bool|null $licensed Whether Pro is licensed.
		 */
		$licensed = apply_filters( 'tickerpress_usage_tracking_pro_licensed', null );
		$licensed = is_bool( $licensed ) ? $licensed : null;

		return array(
			'active'   => (bool) $active,
			'version'  => $version,
			'licensed' => $licensed,
		);
	}

	/**
	 * Whether the ticker restricts placement by device.
	 *
	 * @param array<string,mixed> $placement Placement settings.
	 * @return bool
	 */
	private function has_device_targeting( $placement ) {
		$targets = isset( $placement['deviceTargets'] ) && is_array( $placement['deviceTargets'] ) ? array_values( $placement['deviceTargets'] ) : array();
		$all     = array( 'desktop', 'tablet', 'mobile' );

		sort( $targets );
		sort( $all );

		return $targets !== $all;
	}

	/**
	 * Whether the ticker narrows automatic placement with page rules.
	 *
	 * @param mixed $conditions Display conditions.
	 * @return bool
	 */
	private function has_page_conditions( $conditions ) {
		if ( ! is_array( $conditions ) || empty( $conditions ) ) {
			return false;
		}

		if ( 1 !== count( $conditions ) ) {
			return true;
		}

		$only = reset( $conditions );
		if ( ! is_array( $only ) ) {
			return true;
		}

		return ! ( isset( $only['type'], $only['location'] ) && 'include' === $only['type'] && 'everywhere' === $only['location'] );
	}

	/**
	 * Reports onboarding lifecycle facts.
	 *
	 * @param array<int,\WP_Post> $tickers Ticker posts.
	 * @return array{has_starter_ticker:bool,edited_after_starter:bool}
	 */
	private function lifecycle( $tickers ) {
		$starter_id = (int) get_option( 'tickerpress_starter_ticker_id', 0 );
		$has        = false;
		$edited     = false;

		foreach ( $tickers as $ticker ) {
			if ( $starter_id && (int) $ticker->ID === $starter_id ) {
				$has = 'trash' !== $ticker->post_status;
				if ( (string) $ticker->post_modified_gmt !== (string) $ticker->post_date_gmt ) {
					$edited = true;
				}
				continue;
			}

			$edited = true;
		}

		return array(
			'has_starter_ticker'   => (bool) $has,
			'edited_after_starter' => (bool) $edited,
		);
	}

	/**
	 * Reduces one component type ID to a metric-key-safe slug.
	 *
	 * Component IDs are stable slugs `[a-z0-9-]`; the receiver needs lower-case
	 * `[a-z0-9_]`. A prefix is added by the caller, and the length is bounded so
	 * the whole key fits the receiver's 40-character limit.
	 *
	 * @param mixed $type Component type ID.
	 * @return string Empty when nothing usable remains.
	 */
	private function component_slug( $type ) {
		if ( ! is_string( $type ) ) {
			return '';
		}

		$slug = preg_replace( '/[^a-z0-9_]/', '', str_replace( '-', '_', strtolower( $type ) ) );
		$slug = trim( substr( (string) $slug, 0, self::COMPONENT_SLUG_MAX ), '_' );

		return '' === $slug ? '' : $slug;
	}

	/**
	 * Coerces a version string to the receiver's version grammar.
	 *
	 * The receiver refuses a report whose version field carries anything else,
	 * which would pause reporting for the whole install. A value outside the
	 * grammar reads as `0.0.0` rather than being sent.
	 *
	 * @param mixed $version Candidate version.
	 * @return string
	 */
	private function version_string( $version ) {
		if ( ! is_string( $version ) ) {
			return '0.0.0';
		}

		$version = trim( $version );
		if ( strlen( $version ) > 40 || 1 !== preg_match( '/^\d{1,3}(?:\.\d{1,4}){0,3}(?:[-+][A-Za-z0-9.]{1,24})?$/D', $version ) ) {
			return '0.0.0';
		}

		return $version;
	}
}
