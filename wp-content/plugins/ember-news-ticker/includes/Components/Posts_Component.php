<?php
/**
 * Free WordPress post query and handpicked component.
 *
 * @package TickerPress
 */

namespace TickerPress\Components;

use TickerPress\Data\Schema;
use TickerPress\Rendering\Item;
use WP_Error;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Posts_Component implements Component {
	public function get_id() { return 'wordpress-posts'; }
	public function get_label() { return __( 'WordPress posts', 'ember-news-ticker' ); }
	public function get_defaults() { $defaults = Schema::component_defaults(); return $defaults['wordpress-posts']; }
	public function sanitize_settings( $settings ) { return Component_Settings::sanitize( $this->get_id(), $settings ); }

	public function resolve( $settings, $context = array() ) {
		if ( 'handpicked' === $settings['mode'] && empty( $settings['selectedIds'] ) ) {
			return array();
		}

		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( 'handpicked' === $settings['mode'] ) {
			// Selection order is intentional; do not apply query count or offset.
			$args['post__in'] = $settings['selectedIds'];
			$args['orderby']  = 'post__in';
			$args['posts_per_page'] = count( $settings['selectedIds'] );
		} else {
			$order = array(
				'newest'       => array( 'date', 'DESC' ),
				'oldest'       => array( 'date', 'ASC' ),
				'alphabetical' => array( 'title', 'ASC' ),
				'random'       => array( 'rand', '' ),
			);
			list( $orderby, $direction ) = $order[ $settings['order'] ];
			$args['posts_per_page'] = $settings['count'];
			$args['offset']         = $settings['offset'];
			$args['orderby']        = $orderby;
			if ( '' !== $direction ) {
				$args['order'] = $direction;
			}

			$tax_query = array( 'relation' => 'AND' );
			if ( ! empty( $settings['categoryIds'] ) ) {
				$tax_query[] = array(
					'taxonomy'         => 'category',
					'field'            => 'term_id',
					'terms'            => $settings['categoryIds'],
					'include_children' => true,
				);
			}
			if ( ! empty( $settings['tagIds'] ) ) {
				$tax_query[] = array(
					'taxonomy' => 'post_tag',
					'field'    => 'term_id',
					'terms'    => $settings['tagIds'],
				);
			}
			if ( count( $tax_query ) > 1 ) {
				$args['tax_query'] = $tax_query;
			}
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			// Enforce the public post boundary even if another query filter alters results.
			if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
				continue;
			}

			$title = get_the_title( $post );
			if ( '' === trim( $title ) ) {
				continue;
			}
			$values = array(
				'content' => esc_html( $title ),
				'url'     => get_permalink( $post ),
			);
			if ( $settings['image'] && has_post_thumbnail( $post ) ) {
				$image_url = get_the_post_thumbnail_url( $post, 'thumbnail' );
				if ( $image_url ) {
					$values['image_url'] = $image_url;
					$values['image_alt'] = get_post_meta( get_post_thumbnail_id( $post ), '_wp_attachment_image_alt', true );
				}
			}
			if ( $settings['date'] ) {
				$values['date'] = get_the_date( '', $post );
			}
			if ( $settings['category'] ) {
				$terms = get_the_terms( $post, 'category' );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					$values['term'] = $terms[0]->name;
				}
			}

			$item = Item::create( $values );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$items[] = $item;
		}

		return $items;
	}
}
