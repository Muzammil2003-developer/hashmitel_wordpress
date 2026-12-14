<?php
/**
 * Estimates site-wide ticker usage from saved placements.
 *
 * @package TickerPress
 */

namespace TickerPress\Placement;

use TickerPress\Post_Types\Ticker_Post_Type;
use TickerPress\Rendering\Item;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Placement_Usage {
	private const CACHE_KEY = 'tickerpress_embed_usage';
	private const BATCH_SIZE = 100;
	private const SHORTCODE_MARKER = '[tickerpress';
	private const BLOCK_MARKER = 'wp:tickerpress/ticker';
	private const ELEMENTOR_MARKER = 'tickerpress-ticker';

	public function register_hooks() {
		add_action( 'transition_post_status', array( $this, 'invalidate_on_status_change' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'invalidate_on_post_update' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'invalidate_on_post_delete' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'invalidate_on_meta_change' ), 10, 3 );
		}
	}

	/**
	 * Gets the IDs of published, enabled tickers with a detectable placement.
	 *
	 * @return int[]|null Null if saved placements could not be scanned.
	 */
	public function get_used_ids() {
		$plugin        = \tickerpress();
		$repository    = $plugin->get_ticker_repository();
		$features      = (array) apply_filters( 'tickerpress_editor_pro_features', array() );
		$positions     = array( 'top', 'bottom' );
		$tickers       = array();
		$automatic     = array();
		$seen_rules    = array();
		$covered       = array();

		if ( ! empty( $features['selectorPlacement'] ) ) {
			$positions[] = 'selector';
		}

		$posts = get_posts(
			array(
				'post_type'      => Ticker_Post_Type::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );

		foreach ( $posts as $post ) {
			$config = $repository->get_configuration( $post->ID );
			if ( is_wp_error( $config ) || empty( $config['enabled'] ) ) {
				continue;
			}

			$tickers[ $post->ID ] = $config;
			$placement = $config['placement'];
			$position  = $placement['placement'];
			if ( empty( $placement['automaticPlacement'] ) || isset( $covered[ $position ] ) || ! in_array( $position, $positions, true ) || ( 'selector' === $position && empty( $placement['selector'] ) ) ) {
				continue;
			}

			$conditions = $config['displayConditions'];
			$includes   = array_filter( $conditions, static function ( $rule ) {
				return 'include' === $rule['type'] && (
					'everywhere' === $rule['location'] || ! empty( $rule['generalPages'] ) ||
					! empty( $rule['specificPages']['contentIds'] ) || ! empty( $rule['specificPages']['terms'] )
				);
			} );
			$excludes   = array_filter( $conditions, static function ( $rule ) {
				return 'exclude' === $rule['type'];
			} );
			if ( ! $includes || in_array( 'everywhere', array_column( $excludes, 'location' ), true ) || ! apply_filters( 'tickerpress_automatic_ticker_eligible', true, $post->ID, $config ) ) {
				continue;
			}

			// Higher IDs win when the same rules match, even when the winner is empty.
			$matching_rules = array_map(
				static function ( $rule ) {
					unset( $rule['id'], $rule['legacySpecificPages'] );
					return $rule;
				},
				$conditions
			);
			$key = wp_json_encode( $matching_rules );
			if ( isset( $seen_rules[ $position ][ $key ] ) ) {
				continue;
			}
			$seen_rules[ $position ][ $key ] = true;
			if ( ! $excludes && in_array( 'everywhere', array_column( $includes, 'location' ), true ) ) {
				$covered[ $position ] = true;
			}

			$devices = array( 'desktop', 'tablet', 'mobile' );
			$targets = apply_filters( 'tickerpress_automatic_placement_devices', $devices, $post->ID, $config );
			if ( ! is_array( $targets ) || array_intersect( $devices, $targets ) ) {
				$automatic[ $post->ID ] = true;
			}
		}

		if ( ! $tickers ) {
			return array();
		}

		$embeds = $this->get_embed_ids();
		if ( null === $embeds ) {
			return null;
		}

		$ids = array();
		foreach ( array_keys( $automatic + $embeds ) as $id ) {
			if ( isset( $tickers[ $id ] ) && $this->has_content( $id, $tickers[ $id ]['components'] ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Uses resolved items when available. Uncached dynamic sources can depend
	 * on frontend context and should never run just to populate this badge.
	 */
	private function has_content( $id, $components ) {
		$plugin = \tickerpress();
		$items  = $plugin->get_ticker_cache()->get_cached_items( $id );

		if ( null === $items ) {
			foreach ( $components as $component ) {
				$type = $component['type'];
				if ( empty( $component['enabled'] ) || ! $plugin->get_component_registry()->get( $type ) ) {
					continue;
				}
				if ( ! in_array( $type, array( 'simple', 'html', 'wysiwyg' ), true ) ) {
					return true;
				}
				$resolved = $plugin->get_component_registry()->resolve( $type, $component['settings'], array( 'ticker_id' => $id ) );
				if ( is_array( $resolved ) ) {
					$items = array_merge( $items ?? array(), $resolved );
				}
			}
		}

		foreach ( $items ?? array() as $item ) {
			if ( $item instanceof Item && ! $item->is_empty() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Caches a set of embed IDs independently of the ticker configuration.
	 */
	private function get_embed_ids() {
		$types = get_post_types( array( 'publicly_queryable' => true ) );
		$types = array_values( array_unique( array_merge( $types, array( 'page', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'elementor_library' ) ) ) );
		sort( $types );
		$elementor = did_action( 'elementor/loaded' ) > 0;
		$signature = array( $types, $elementor );
		$cached    = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && $signature === ( $cached['signature'] ?? null ) && isset( $cached['ids'] ) ) {
			return $cached['ids'];
		}

		$ids = array();
		if ( ! $this->scan_content( $types, false, $ids ) || ( $elementor && ! $this->scan_content( $types, true, $ids ) ) ) {
			return null;
		}
		set_transient( self::CACHE_KEY, array( 'signature' => $signature, 'ids' => $ids ), 5 * MINUTE_IN_SECONDS );
		return $ids;
	}

	/**
	 * Reads only rows containing known markers, in bounded batches. Parse the
	 * actual shortcode, block attributes or widget settings to extract IDs.
	 */
	private function scan_content( $types, $elementor, &$ids ) {
		global $wpdb;

		$type_slots = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$markers    = array( '%' . self::SHORTCODE_MARKER . '%', '%' . ( $elementor ? self::ELEMENTOR_MARKER : self::BLOCK_MARKER ) . '%' );
		$cursor     = 0;
		do {
			if ( $elementor ) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The post type slots are generated placeholders.
				$query = $wpdb->prepare(
					"SELECT m.meta_id AS cursor_id, m.meta_value AS content
					FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
					WHERE m.meta_id > %d AND m.meta_key = '_elementor_data'
					AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($type_slots)
					AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)
					ORDER BY m.meta_id ASC LIMIT %d",
					array_merge( array( $cursor ), $types, $markers, array( self::BATCH_SIZE ) )
				);
			} else {
				$query = $wpdb->prepare(
					"SELECT ID AS cursor_id, post_content AS content
					FROM {$wpdb->posts}
					WHERE ID > %d AND post_status = 'publish' AND post_password = '' AND post_type IN ($type_slots)
					AND (post_content LIKE %s OR post_content LIKE %s)
					ORDER BY ID ASC LIMIT %d",
					array_merge( array( $cursor ), $types, $markers, array( self::BATCH_SIZE ) )
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared above.
			$rows = $wpdb->get_results( $query );
			if ( $wpdb->last_error ) {
				return false;
			}
			foreach ( $rows as $row ) {
				$cursor = (int) $row->cursor_id;
				if ( $elementor ) {
					$this->collect_widgets( (array) json_decode( $row->content, true ), $ids );
				} else {
					$this->collect_blocks( parse_blocks( $row->content ), $ids );
				}
			}
		} while ( count( $rows ) === self::BATCH_SIZE );

		return true;
	}

	private function collect_blocks( $blocks, &$ids ) {
		foreach ( $blocks as $block ) {
			if ( 'tickerpress/ticker' === $block['blockName'] ) {
				$this->remember_id( $block['attrs']['tickerId'] ?? 0, $ids );
			} else {
				$this->collect_shortcodes( $block['innerHTML'], $ids );
			}
			$this->collect_blocks( $block['innerBlocks'], $ids );
		}
	}

	private function collect_widgets( $elements, &$ids ) {
		foreach ( $elements as $element ) {
			$widget   = $element['widgetType'] ?? '';
			$settings = $element['settings'] ?? array();
			if ( 'tickerpress-ticker' === $widget ) {
				$this->remember_id( $settings['ticker_id'] ?? 0, $ids );
			} elseif ( 'shortcode' === $widget || 'text-editor' === $widget ) {
				$this->collect_shortcodes( $settings['shortcode'] ?? $settings['editor'] ?? '', $ids );
			}
			$this->collect_widgets( (array) ( $element['elements'] ?? array() ), $ids );
		}
	}

	private function collect_shortcodes( $content, &$ids ) {
		if ( ! is_string( $content ) || false === strpos( $content, self::SHORTCODE_MARKER ) ) {
			return;
		}
		$content = preg_replace( '/<!--.*?-->/s', '', $content );
		preg_match_all( '/' . get_shortcode_regex( array( 'tickerpress' ) ) . '/s', $content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}
			$attributes = shortcode_parse_atts( $match[3] );
			$this->remember_id( $attributes['id'] ?? 0, $ids );
		}
	}

	private function remember_id( $value, &$ids ) {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		if ( $id ) {
			$ids[ $id ] = true;
		}
	}

	public function invalidate_on_status_change( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
			$this->invalidate_if_embedded( $post );
		}
	}

	public function invalidate_on_post_update( $id, $after, $before ) {
		if ( $after->post_content !== $before->post_content || $after->post_password !== $before->post_password || $after->post_type !== $before->post_type ) {
			$this->invalidate_on_post_delete( $id, $before );
			$this->invalidate_on_post_delete( $id, $after );
		}
	}

	public function invalidate_on_post_delete( $id, $post ) {
		if ( 'publish' === $post->post_status ) {
			$this->invalidate_if_embedded( $post );
		}
	}

	private function invalidate_if_embedded( $post ) {
		if (
			false !== strpos( $post->post_content, self::SHORTCODE_MARKER ) ||
			false !== strpos( $post->post_content, self::BLOCK_MARKER ) ||
			( did_action( 'elementor/loaded' ) && metadata_exists( 'post', $post->ID, '_elementor_data' ) )
		) {
			delete_transient( self::CACHE_KEY );
		}
	}

	public function invalidate_on_meta_change( $meta_id, $post_id, $key ) {
		if ( '_elementor_data' === $key && 'publish' === get_post_status( $post_id ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}
}
