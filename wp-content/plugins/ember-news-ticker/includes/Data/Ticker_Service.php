<?php
/**
 * Shared ticker operations used by REST controllers and abilities.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

use TickerPress\Post_Types\Ticker_Post_Type;
use WP_Error;
use WP_Query;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, creates, updates, previews and trashes tickers in one place.
 *
 * The dashboard REST controllers and the Abilities API both call these
 * methods, so behaviour, validation and error codes cannot diverge. The
 * service performs no capability checks of its own: entry points own
 * authorization, and the repository re-checks per-post editing as defense in
 * depth.
 */
final class Ticker_Service {

	/**
	 * Maximum JSON length accepted for an unsaved preview configuration.
	 *
	 * @var int
	 */
	const PREVIEW_MAX_BYTES = 2000000;

	/**
	 * Top-level configuration groups that merge key by key.
	 *
	 * @var array<int,string>
	 */
	const MERGE_GROUPS = array( 'content', 'design', 'animation', 'placement' );

	/**
	 * Top-level configuration lists that replace wholesale.
	 *
	 * @var array<int,string>
	 */
	const REPLACE_KEYS = array( 'components', 'displayConditions', 'extras' );

	/**
	 * Configuration repository.
	 *
	 * @var Ticker_Repository
	 */
	private $ticker_repository;

	/**
	 * @param Ticker_Repository $ticker_repository Configuration repository.
	 */
	public function __construct( Ticker_Repository $ticker_repository ) {
		$this->ticker_repository = $ticker_repository;
	}

	/**
	 * Returns a paginated ticker list, newest edit first.
	 *
	 * Results are author-scoped exactly like the dashboard list when the
	 * current user cannot edit other authors' tickers.
	 *
	 * @param array<string,mixed> $args Page and per-page arguments.
	 * @return array<string,mixed>
	 */
	public function list_tickers( array $args = array() ) {
		$page       = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
		$per_page   = min( 100, max( 1, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
		$query_args = array(
			'post_type'      => Ticker_Post_Type::POST_TYPE,
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);

		$post_type_object = get_post_type_object( Ticker_Post_Type::POST_TYPE );

		if ( $post_type_object && ! current_user_can( $post_type_object->cap->edit_others_posts ) ) {
			$query_args['author'] = get_current_user_id();
		}

		$query = new WP_Query( $query_args );

		$items = array();

		foreach ( $query->posts as $ticker ) {
			$items[] = $this->summarize( $ticker );
		}

		return array(
			'items'      => $items,
			'total'      => (int) $query->found_posts,
			'totalPages' => (int) $query->max_num_pages,
			'page'       => $page,
			'perPage'    => $per_page,
		);
	}

	/**
	 * Returns the dashboard summary for one ticker.
	 *
	 * @param int $ticker_id Ticker post ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function summary( $ticker_id ) {
		$ticker = $this->get_ticker_post( $ticker_id );

		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}

		return $this->summarize( $ticker );
	}

	/**
	 * Returns a ticker summary plus its complete saved configuration.
	 *
	 * @param int $ticker_id Ticker post ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_ticker( $ticker_id ) {
		$configuration = $this->ticker_repository->get_configuration( $ticker_id );

		if ( is_wp_error( $configuration ) ) {
			return $configuration;
		}

		$summary = $this->summary( $ticker_id );

		if ( is_wp_error( $summary ) ) {
			return $summary;
		}

		$summary['configuration'] = $configuration;

		return $summary;
	}

	/**
	 * Creates a ticker and initializes its configuration.
	 *
	 * The caller owns the create/publish capability checks because
	 * `wp_insert_post()` performs none. A configuration failure removes the
	 * new post so no half-created ticker survives.
	 *
	 * @param string              $title         Post title.
	 * @param string              $status        Either draft or publish.
	 * @param bool                $enabled       Whether the ticker starts enabled.
	 * @param array<string,mixed> $configuration Initial configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create_ticker( $title, $status, $enabled, array $configuration ) {
		$status = in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft';

		$ticker_id = wp_insert_post(
			array(
				'post_type'   => Ticker_Post_Type::POST_TYPE,
				'post_status' => $status,
				'post_title'  => sanitize_text_field( (string) $title ),
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $ticker_id ) ) {
			return $this->insert_error();
		}

		$configuration['enabled'] = (bool) $enabled;

		$saved = $this->ticker_repository->initialize_configuration( $ticker_id, $configuration );

		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $ticker_id, true );
			return $saved;
		}

		return $this->get_ticker( $ticker_id );
	}

	/**
	 * Applies a partial patch to an existing ticker.
	 *
	 * Option groups merge key by key; component and condition lists replace
	 * wholesale. The repository saves the merged configuration, which
	 * re-checks per-post edit permission, sanitizes and invalidates the cache.
	 *
	 * @param int                 $ticker_id Ticker post ID.
	 * @param array<string,mixed> $patch     Accepted keys: title, status, enabled, configuration.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update_ticker( $ticker_id, array $patch ) {
		$ticker = $this->get_ticker_post( $ticker_id );

		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}

		$before = $this->ticker_repository->get_configuration( $ticker->ID );

		if ( is_wp_error( $before ) ) {
			return $before;
		}

		$changed = array();

		if ( array_key_exists( 'title', $patch ) ) {
			$title = sanitize_text_field( (string) $patch['title'] );

			if ( $title !== get_the_title( $ticker ) ) {
				$updated = wp_update_post(
					array(
						'ID'         => $ticker->ID,
						'post_title' => $title,
					),
					true
				);

				if ( is_wp_error( $updated ) ) {
					return $this->update_error();
				}

				$changed[] = 'title';
			}
		}

		if ( array_key_exists( 'status', $patch ) ) {
			$status = $patch['status'];

			if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
				return new WP_Error(
					'tickerpress_invalid_status',
					__( 'Ticker status must be draft or publish.', 'ember-news-ticker' ),
					array( 'status' => 400 )
				);
			}

			if ( $status !== $ticker->post_status ) {
				$updated = wp_update_post(
					array(
						'ID'          => $ticker->ID,
						'post_status' => $status,
					),
					true
				);

				if ( is_wp_error( $updated ) ) {
					return $this->update_error();
				}

				$changed[] = 'status';
			}
		}

		$current     = $before;
		$has_config  = isset( $patch['configuration'] ) && is_array( $patch['configuration'] );
		$has_enabled = array_key_exists( 'enabled', $patch );

		if ( $has_config ) {
			$current = $this->merge_configuration( $current, $patch['configuration'] );
		}
		if ( $has_enabled ) {
			$current['enabled'] = (bool) $patch['enabled'];
		}

		if ( $has_config || $has_enabled ) {
			$saved = $this->ticker_repository->save_configuration( $ticker->ID, $current );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		} else {
			$saved = $before;
		}

		foreach ( array( 'enabled', 'components', 'displayConditions', 'content', 'design', 'animation', 'placement' ) as $key ) {
			$previous_value = isset( $before[ $key ] ) ? $before[ $key ] : null;
			$saved_value    = isset( $saved[ $key ] ) ? $saved[ $key ] : null;

			if ( wp_json_encode( $previous_value ) !== wp_json_encode( $saved_value ) ) {
				$changed[] = $key;
			}
		}

		$result = $this->summary( $ticker->ID );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['configuration'] = $saved;
		$result['changed']       = $changed;

		return $result;
	}

	/**
	 * Enables or disables a ticker without changing its publication status.
	 *
	 * @param int  $ticker_id Ticker post ID.
	 * @param bool $enabled   Requested state.
	 * @return array<string,mixed>|WP_Error
	 */
	public function set_enabled( $ticker_id, $enabled ) {
		if ( ! is_bool( $enabled ) ) {
			return new WP_Error(
				'tickerpress_invalid_enabled',
				__( 'Enabled must be true or false.', 'ember-news-ticker' ),
				array( 'status' => 400 )
			);
		}

		$configuration = $this->ticker_repository->get_configuration( absint( $ticker_id ) );

		if ( is_wp_error( $configuration ) ) {
			return $configuration;
		}

		$configuration['enabled'] = $enabled;

		$saved = $this->ticker_repository->save_configuration( absint( $ticker_id ), $configuration );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'id'      => absint( $ticker_id ),
			'enabled' => $enabled,
		);
	}

	/**
	 * Moves a ticker to the Trash.
	 *
	 * A ticker that is already trashed returns success, so a repeated delete
	 * stays idempotent instead of reproducing a failure.
	 *
	 * @param int $ticker_id Ticker post ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function trash_ticker( $ticker_id ) {
		$ticker = $this->get_ticker_post( $ticker_id );

		if ( is_wp_error( $ticker ) ) {
			return $ticker;
		}

		if ( 'trash' === $ticker->post_status ) {
			return array(
				'id'             => (int) $ticker->ID,
				'deleted'        => true,
				'alreadyTrashed' => true,
			);
		}

		$trashed = wp_trash_post( $ticker->ID );

		if ( ! $trashed ) {
			return new WP_Error(
				'tickerpress_trash_failed',
				__( 'The ticker could not be moved to the Trash.', 'ember-news-ticker' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'id'             => (int) $trashed->ID,
			'deleted'        => true,
			'alreadyTrashed' => false,
		);
	}

	/**
	 * Renders a saved or unsaved ticker configuration.
	 *
	 * Passing a configuration renders exactly what was submitted (migrated and
	 * sanitized first) and saves nothing. When a ticker id is also given, the
	 * submitted configuration is merged over that ticker's saved configuration
	 * using the update merge rule, so a partial patch such as a single design
	 * value can be previewed. Passing null renders the saved configuration.
	 *
	 * @param int                       $ticker_id     Ticker post ID, or zero for a preview.
	 * @param array<string,mixed>|null  $configuration Unsaved configuration, or null for the saved one.
	 * @return array<string,mixed>|WP_Error
	 */
	public function render_preview( $ticker_id, $configuration = null ) {
		if ( null === $configuration ) {
			$configuration = $this->ticker_repository->get_configuration( absint( $ticker_id ) );

			if ( is_wp_error( $configuration ) ) {
				return $configuration;
			}
		} else {
			$encoded = is_array( $configuration ) ? wp_json_encode( $configuration ) : false;

			if ( ! is_array( $configuration ) || ! is_string( $encoded ) || strlen( $encoded ) > self::PREVIEW_MAX_BYTES ) {
				return new WP_Error(
					'tickerpress_invalid_preview',
					__( 'Preview configuration is missing or too large.', 'ember-news-ticker' ),
					array( 'status' => 400 )
				);
			}

			if ( absint( $ticker_id ) ) {
				$saved = $this->ticker_repository->get_configuration( absint( $ticker_id ) );

				if ( is_wp_error( $saved ) ) {
					return $saved;
				}

				$configuration = $this->merge_configuration( $saved, $configuration );
			}

			$migrated = Migrator::migrate( $configuration );

			if ( is_wp_error( $migrated ) ) {
				return $migrated;
			}

			$configuration = Sanitizer::sanitize( $migrated );

			if ( is_wp_error( $configuration ) ) {
				return $configuration;
			}
		}

		$markup = \tickerpress()->get_renderer()->render_configuration( absint( $ticker_id ), $configuration, 'preview' );

		return array(
			'tickerId' => absint( $ticker_id ),
			'rendered' => '' !== $markup,
			'markup'   => $markup,
		);
	}

	/**
	 * Merges a configuration patch into a normalized configuration.
	 *
	 * @param array<string,mixed> $current Current configuration.
	 * @param array<string,mixed> $patch   Submitted configuration patch.
	 * @return array<string,mixed>
	 */
	private function merge_configuration( $current, $patch ) {
		foreach ( self::MERGE_GROUPS as $group ) {
			if ( isset( $patch[ $group ] ) && is_array( $patch[ $group ] ) ) {
				$current[ $group ] = array_merge( isset( $current[ $group ] ) && is_array( $current[ $group ] ) ? $current[ $group ] : array(), $patch[ $group ] );
			}
		}

		foreach ( self::REPLACE_KEYS as $key ) {
			if ( array_key_exists( $key, $patch ) ) {
				$current[ $key ] = $patch[ $key ];
			}
		}

		if ( array_key_exists( 'enabled', $patch ) ) {
			$current['enabled'] = (bool) $patch['enabled'];
		}

		return $current;
	}

	/**
	 * Builds the dashboard summary for a ticker post.
	 *
	 * @param \WP_Post $ticker Ticker post.
	 * @return array<string,mixed>
	 */
	private function summarize( $ticker ) {
		$title         = get_the_title( $ticker );
		$status_object = get_post_status_object( $ticker->post_status );
		$configuration = $this->ticker_repository->get_configuration( $ticker->ID );
		$is_readable   = ! is_wp_error( $configuration );

		return array(
			'id'                 => (int) $ticker->ID,
			'title'              => '' !== $title ? $title : __( '(no title)', 'ember-news-ticker' ),
			'status'             => $ticker->post_status,
			'statusLabel'        => $status_object ? $status_object->label : $ticker->post_status,
			'editUrl'            => (string) get_edit_post_link( $ticker->ID, 'raw' ),
			'canDelete'          => current_user_can( 'delete_post', $ticker->ID ),
			'enabled'            => $is_readable && ! empty( $configuration['enabled'] ),
			'automaticPlacement' => $is_readable && ! empty( $configuration['placement']['automaticPlacement'] ),
		);
	}

	/**
	 * Resolves an ID to a ticker post or a 404 error.
	 *
	 * @param int $ticker_id Post ID.
	 * @return \WP_Post|WP_Error
	 */
	private function get_ticker_post( $ticker_id ) {
		$ticker_id = absint( $ticker_id );
		$ticker    = $ticker_id ? get_post( $ticker_id ) : null;

		if ( ! $ticker || Ticker_Post_Type::POST_TYPE !== $ticker->post_type ) {
			return new WP_Error(
				'tickerpress_ticker_not_found',
				__( 'The requested ticker could not be found.', 'ember-news-ticker' ),
				array( 'status' => 404 )
			);
		}

		return $ticker;
	}

	/**
	 * Creates a generic post-insert failure error.
	 *
	 * @return WP_Error
	 */
	private function insert_error() {
		return new WP_Error(
			'tickerpress_create_failed',
			__( 'The ticker could not be created.', 'ember-news-ticker' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Creates a generic post-update failure error.
	 *
	 * @return WP_Error
	 */
	private function update_error() {
		return new WP_Error(
			'tickerpress_update_failed',
			__( 'The ticker could not be updated.', 'ember-news-ticker' ),
			array( 'status' => 500 )
		);
	}
}
