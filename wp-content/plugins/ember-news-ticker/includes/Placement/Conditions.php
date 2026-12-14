<?php
/** Free page include/exclude condition evaluation. */
namespace TickerPress\Placement;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Conditions {
	public function matches( $conditions ) {
		$includes = array(); $excluded = false;
		foreach ( (array) $conditions as $condition ) {
			if ( ! is_array( $condition ) || 'everywhere' === ( $condition['location'] ?? '' ) ) { $match = true; }
			else { $match = $this->matches_rule( $condition ); }
			if ( 'exclude' === ( $condition['type'] ?? '' ) && $match ) { $excluded = true; }
			if ( 'include' === ( $condition['type'] ?? '' ) ) { $includes[] = $match; }
		}
		return ! $excluded && ! empty( $includes ) && in_array( true, $includes, true );
	}
	private function matches_rule( $condition ) {
		$general = (array) ( $condition['generalPages'] ?? array() );
		$general_match = ( is_front_page() && in_array( 'front-page', $general, true ) ) || ( is_home() && in_array( 'blog-page', $general, true ) ) || ( is_single() && in_array( 'single-post', $general, true ) ) || ( is_page() && in_array( 'single-page', $general, true ) ) || ( is_search() && in_array( 'search', $general, true ) ) || ( is_404() && in_array( '404', $general, true ) ) || ( is_category() && in_array( 'category-archive', $general, true ) ) || ( is_tag() && in_array( 'tag-archive', $general, true ) ) || ( is_date() && in_array( 'date-archive', $general, true ) ) || ( is_author() && in_array( 'author-archive', $general, true ) );
		$specific = (array) ( $condition['specificPages'] ?? array() );
		$content_match = is_singular() && in_array( get_queried_object_id(), array_map( 'absint', (array) ( $specific['contentIds'] ?? array() ) ), true );
		$term_match = false;
		foreach ( (array) ( $specific['terms'] ?? array() ) as $rule ) {
			$taxonomy = $rule['taxonomy'] ?? '';
			$ids = array_map( 'absint', (array) ( $rule['ids'] ?? array() ) );
			$queried = get_queried_object();
			$is_term_archive = is_tax( $taxonomy ) || ( 'category' === $taxonomy && is_category() ) || ( 'post_tag' === $taxonomy && is_tag() );
			if ( 'archive' === ( $rule['match'] ?? '' ) && $is_term_archive && $queried && isset( $queried->term_id ) && in_array( (int) $queried->term_id, $ids, true ) ) { $term_match = true; }
			if ( 'has-term' === ( $rule['match'] ?? '' ) && is_singular() && has_term( $ids, $taxonomy, get_queried_object_id() ) ) { $term_match = true; }
		}
		return $general_match || $content_match || $term_match;
	}
}
