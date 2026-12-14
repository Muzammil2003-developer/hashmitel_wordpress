<?php
/**
 * Shared ticker item resolution and frontend markup.
 *
 * @package TickerPress
 */

namespace TickerPress\Rendering;

use TickerPress\Data\Sanitizer;
use TickerPress\Extras\Renderer as Extras_Renderer;
use TickerPress\Icons\Label_Icon_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves ordered component items and renders one scoped ticker instance.
 */
final class Renderer {

	/** @var int Number of rendered instances in this request. */
	private static $instance_count = 0;

	/**
	 * Renders a public, enabled ticker post.
	 *
	 * @param int $ticker_id Ticker post ID.
	 * @return string
	 */
	public function render_ticker( $ticker_id ) {
		$ticker = get_post( absint( $ticker_id ) );
		if ( ! $ticker || 'tickerpress_ticker' !== $ticker->post_type || 'publish' !== $ticker->post_status ) {
			return '';
		}

		$configuration = \tickerpress()->get_ticker_repository()->get_configuration( $ticker->ID );
		if ( is_wp_error( $configuration ) || empty( $configuration['enabled'] ) ) {
			return '';
		}

		return $this->render_configuration( $ticker->ID, $configuration );
	}

	/**
	 * Resolves and renders a normalized configuration.
	 *
	 * @param int                  $ticker_id    Ticker ID, or zero for a preview.
	 * @param array<string,mixed>   $configuration Normalized configuration.
	 * @param string               $instance_key Optional stable instance suffix.
	 * @return string
	 */
	public function render_configuration( $ticker_id, $configuration, $instance_key = '' ) {
		if ( empty( $configuration['enabled'] ) ) {
			return '';
		}
		$items = array();
		if ( ! empty( $configuration['components'] ) && is_array( $configuration['components'] ) ) {
			$resolved = absint( $ticker_id ) && 'preview' !== $instance_key ? \tickerpress()->get_ticker_cache()->get_items( $ticker_id, $configuration['components'] ) : \tickerpress()->get_component_registry()->resolve_all( $configuration['components'], array( 'ticker_id' => absint( $ticker_id ) ) );
			$items = is_wp_error( $resolved ) ? array() : $resolved;
		}
		$markup = $this->render_items( $ticker_id, $configuration, $items, $instance_key );
		if ( '' === $markup && ! empty( $configuration['components'] ) && absint( $ticker_id ) && ! empty( $configuration['content']['liveRefresh'] ) && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			Asset_Loader::enqueue();
			do_action( 'tickerpress_ticker_rendered', absint( $ticker_id ), $configuration );
			return sprintf(
				'<span hidden data-tickerpress-refresh-placeholder data-ticker-id="%1$d" data-refresh-interval="%2$d"></span>',
				absint( $ticker_id ),
				absint( isset( $configuration['content']['refreshInterval'] ) ? $configuration['content']['refreshInterval'] : 300 )
			);
		}
		return $markup;
	}

	/**
	 * Renders previously resolved items using ticker-wide settings.
	 *
	 * @param int                  $ticker_id    Ticker ID.
	 * @param array<string,mixed>   $configuration Normalized configuration.
	 * @param array<int,Item>       $items         Ordered ticker items.
	 * @param string               $instance_key  Optional instance suffix.
	 * @return string
	 */
	public function render_items( $ticker_id, $configuration, $items, $instance_key = '' ) {
		$items = array_values( array_filter( $items, static function ( $item ) { return $item instanceof Item && ! $item->is_empty(); } ) );
		$preview = 'preview' === $instance_key;
		$extras = empty( $configuration['extras'] ) ? '' : Extras_Renderer::render( $configuration['extras'], $ticker_id, $preview );
		if ( empty( $items ) && '' === $extras ) {
			return '';
		}
		if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			Asset_Loader::enqueue();
		}

		++self::$instance_count;
		$base_id   = absint( $ticker_id ) ? 'tickerpress-' . absint( $ticker_id ) : 'tickerpress-preview';
		$suffix    = '' !== $instance_key ? sanitize_html_class( $instance_key ) : (string) self::$instance_count;
		$instance  = $base_id . '-' . $suffix;
		$content   = isset( $configuration['content'] ) ? $configuration['content'] : array();
		$design    = isset( $configuration['design'] ) ? $configuration['design'] : array();
		$animation = isset( $configuration['animation'] ) ? $configuration['animation'] : array();
		$label     = ! empty( $content['showLabel'] ) ? $this->render_label( $content ) : '';
		$classes   = array(
			'tickerpress',
			'tickerpress--' . sanitize_html_class( isset( $animation['animation'] ) ? $animation['animation'] : 'continuous' ),
			'tickerpress--direction-' . sanitize_html_class( isset( $animation['direction'] ) ? $animation['direction'] : 'left' ),
		);
		$images = $this->background_images( $design );
		foreach ( array_keys( $images ) as $surface ) {
			$classes[] = 'tickerpress--' . $surface . '-background-image';
		}
		$style     = $this->style_attribute( $design, $images ) . ';--tickerpress-transition-duration:' . absint( isset( $animation['transitionDuration'] ) ? $animation['transitionDuration'] : 500 ) . 'ms';
		$new_tab   = ! empty( $content['newTab'] );
		$separator = $this->separator_markup( isset( $content['separator'] ) ? $content['separator'] : 'dot' );
		$live_refresh = ! empty( $content['liveRefresh'] );
		$markup    = sprintf(
			'<div id="%1$s" class="%2$s" style="%3$s" data-tickerpress data-ticker-id="%4$d" data-animation="%5$s" data-direction="%6$s" data-scroll-speed="%7$d" data-time-per-item="%8$d" data-transition-duration="%9$d" data-pause-on-hover="%10$s" data-item-count="%11$d" data-live-refresh="%12$s" data-refresh-interval="%13$d">',
			esc_attr( $instance ),
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $style ),
			absint( $ticker_id ),
			esc_attr( isset( $animation['animation'] ) ? $animation['animation'] : 'continuous' ),
			esc_attr( isset( $animation['direction'] ) ? $animation['direction'] : 'left' ),
			absint( isset( $animation['scrollSpeed'] ) ? $animation['scrollSpeed'] : 60 ),
			absint( isset( $animation['timePerItem'] ) ? $animation['timePerItem'] : 5 ),
			absint( isset( $animation['transitionDuration'] ) ? $animation['transitionDuration'] : 500 ),
			! empty( $animation['pauseOnHover'] ) ? 'true' : 'false',
			count( $items ),
			$live_refresh ? 'true' : 'false',
			absint( isset( $content['refreshInterval'] ) ? $content['refreshInterval'] : 300 )
		);
		$viewport_class = 'tickerpress__viewport';
		if ( 'continuous' !== ( isset( $animation['animation'] ) ? $animation['animation'] : 'continuous' ) ) {
			$viewport_class .= ' tickerpress__viewport--slider swiper';
		}
		if ( '' !== $extras ) {
			$markup .= '<div class="tickerpress__layout">';
		}
		$markup .= '<div class="tickerpress__inner"' . ( $preview ? ' inert' : '' ) . '>' . $label;
		if ( $items ) {
			$markup .= '<div class="' . esc_attr( $viewport_class ) . '">';
			$markup .= $this->render_viewport( $items, $animation, $new_tab, $separator );
			$markup .= '</div>';
			if ( ! empty( $design['navigationEnabled'] ) && count( $items ) > 1 && 'continuous' !== $animation['animation'] ) {
				$markup .= $this->render_navigation( $design['navigationStyle'] );
			}
		}
		$markup .= '</div>';
		if ( '' !== $extras ) {
			$markup .= $extras . '</div>';
		}
		if ( ! empty( $configuration['placement']['automaticPlacement'] ) && ! empty( $configuration['placement']['showCloseButton'] ) ) {
			$markup .= $this->render_close_button( $preview );
		}
		$markup .= '</div>';
		if ( $ticker_id && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			do_action( 'tickerpress_ticker_rendered', absint( $ticker_id ), $configuration );
		}
		return $markup;
	}

	/**
	 * Renders the preview control or an inert template for automatic placements.
	 * The template survives live refresh and stays inert in manual embeds.
	 *
	 * @param bool $preview Whether this is the editor preview.
	 * @return string
	 */
	private function render_close_button( $preview ) {
		$button = sprintf(
			'<button type="button" class="tickerpress__close" aria-label="%1$s"%2$s><span aria-hidden="true">×</span></button>',
			esc_attr__( 'Dismiss ticker', 'ember-news-ticker' ),
			$preview ? ' disabled' : ''
		);
		return $preview ? $button : '<template data-tickerpress-close-template>' . $button . '</template>';
	}

	private function render_viewport( $items, $animation, $new_tab, $separator ) {
		$markup = '';
		if ( 'continuous' === ( isset( $animation['animation'] ) ? $animation['animation'] : 'continuous' ) ) {
			$markup .= '<div class="tickerpress__track">';
			$copies = count( $items ) > 1 ? 2 : 1;
			for ( $copy = 0; $copy < $copies; ++$copy ) {
				$markup .= '<div class="tickerpress__sequence"' . ( $copy ? ' aria-hidden="true"' : '' ) . '>';
				foreach ( $items as $item ) {
					// Every item keeps its trailing separator, including the
					// last one, so the loop joint looks like any other joint.
					$item_markup = $this->render_item( $item, $new_tab, $separator );
					// The visual copy remains clickable, but does not duplicate keyboard stops.
					$markup .= $copy ? preg_replace( '/<a\b/i', '<a tabindex="-1"', $item_markup ) : $item_markup;
				}
				$markup .= '</div>';
			}
			$markup .= '</div>';
		} else {
			$markup .= '<div class="tickerpress__slides swiper-wrapper' . ( 'slide' === $animation['animation'] ? ' is-slide' : ' is-fade' ) . '">';
			foreach ( $items as $item ) {
				$markup .= '<div class="tickerpress__slide swiper-slide">' . $this->render_item( $item, $new_tab, '' ) . '</div>';
			}
			$markup .= '</div>';
		}
		return $markup;
	}

	/**
	 * Renders the ticker label and its approved icon.
	 *
	 * @param array<string,mixed> $content Content settings.
	 * @return string
	 */
	private function render_label( $content ) {
		$classes      = 'tickerpress__label tickerpress__label--' . sanitize_html_class( isset( $content['labelShape'] ) ? $content['labelShape'] : 'none' );
		$wrap_classes = 'tickerpress__label-wrap';
		if ( ! empty( $content['hideLabelOnMobile'] ) ) {
			$wrap_classes .= ' tickerpress__label-wrap--hide-on-mobile';
		}
		$icon = Label_Icon_Registry::render( isset( $content['labelIcon'] ) ? $content['labelIcon'] : 'none' );
		return sprintf(
			'<div class="%1$s"><span class="%2$s">%3$s<span>%4$s</span></span><span class="tickerpress__label-fade" aria-hidden="true"></span></div>',
			esc_attr( $wrap_classes ),
			esc_attr( $classes ),
			$icon,
			esc_html( isset( $content['label'] ) ? $content['label'] : '' )
		);
	}

	/**
	 * Renders one normalized item.
	 *
	 * @param Item $item    Item.
	 * @param bool   $new_tab   Whether links open a new tab.
	 * @param string $separator Separator markup after this item.
	 * @return string
	 */
	private function render_item( $item, $new_tab, $separator = '' ) {
		$values = $item->to_array();
		$content = $values['content'];
		$meta = $values['meta'];
		$link_mode = isset( $meta['link_mode'] ) ? $meta['link_mode'] : ( '' !== $values['url'] ? 'whole' : 'none' );
		$target = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
		if ( '' !== $values['heading'] ) {
			$content = '<h4 class="tickerpress__heading">' . esc_html( $values['heading'] ) . '</h4>' . $content;
		}
		if ( '' !== $values['image_url'] ) {
			$content = '<img class="tickerpress__image" src="' . esc_url( $values['image_url'] ) . '" alt="' . esc_attr( $values['image_alt'] ) . '" loading="lazy" />' . $content;
		}
		if ( '' !== $values['date'] || '' !== $values['term'] || '' !== $values['price'] ) {
			$details = array();
			foreach ( array( 'date', 'term', 'price' ) as $key ) {
				if ( '' !== $values[ $key ] ) {
					$details[] = '<span class="tickerpress__meta tickerpress__meta--' . esc_attr( $key ) . '">' . esc_html( $values[ $key ] ) . '</span>';
				}
			}
			$content .= '<span class="tickerpress__details">' . implode( '', $details ) . '</span>';
		}
		if ( '' !== $values['url'] && 'whole' === $link_mode ) {
			$content = '<a class="tickerpress__link" href="' . esc_url( $values['url'] ) . '"' . $target . '>' . $content . '</a>';
		} elseif ( '' !== $values['url'] && 'label' === $link_mode ) {
			$link_label = isset( $meta['link_label'] ) && '' !== $meta['link_label'] ? $meta['link_label'] : __( 'Learn more', 'ember-news-ticker' );
			$content .= ' <a class="tickerpress__link tickerpress__link--label" href="' . esc_url( $values['url'] ) . '"' . $target . '>' . esc_html( $link_label ) . '</a>';
		} elseif ( '' !== $values['url'] && 'none' === $link_mode ) {
			// Sourced items use their URL as the destination for the complete item.
			$content = '<a class="tickerpress__link" href="' . esc_url( $values['url'] ) . '"' . $target . '>' . $content . '</a>';
		}
		$styles = array();
		foreach ( array( 'text_color' => '--tickerpress-color', 'link_color' => '--tickerpress-link-color', 'link_hover_color' => '--tickerpress-link-hover-color' ) as $key => $variable ) {
			if ( isset( $meta[ $key ] ) && is_string( $meta[ $key ] ) && sanitize_hex_color( $meta[ $key ] ) ) {
				$styles[] = $variable . ':' . sanitize_hex_color( $meta[ $key ] );
			}
		}
		$style = $styles ? ' style="' . esc_attr( implode( ';', $styles ) ) . '"' : '';
		return '<div class="tickerpress__item"' . $style . '>' . $content . $separator . '</div>';
	}

	/**
	 * Creates safe markup for the configured item separator.
	 *
	 * @param string $separator Separator ID.
	 * @return string
	 */
	private function separator_markup( $separator ) {
		if ( 'line' === $separator ) {
			$glyph = '|';
		} elseif ( 'dot' === $separator ) {
			$glyph = '•';
		} else {
			return '';
		}
		return '<span class="tickerpress__separator" aria-hidden="true">' . esc_html( $glyph ) . '</span>';
	}

	/**
	 * Renders optional slide navigation.
	 *
	 * @param string $style Navigation style.
	 * @return string
	 */
	private function render_navigation( $style ) {
		$style = sanitize_html_class( $style );
		return '<div class="tickerpress__navigation is-' . esc_attr( $style ) . '"><button type="button" class="tickerpress__navigation-button" data-tickerpress-prev aria-label="' . esc_attr__( 'Previous item', 'ember-news-ticker' ) . '"><span aria-hidden="true">‹</span></button><button type="button" class="tickerpress__navigation-button" data-tickerpress-next aria-label="' . esc_attr__( 'Next item', 'ember-news-ticker' ) . '"><span aria-hidden="true">›</span></button></div>';
	}

	/**
	 * Gets the background images supplied by add-ons for supported surfaces.
	 *
	 * @param array<string,mixed> $design Saved design settings.
	 * @return array<string,string>
	 */
	private function background_images( $design ) {
		/**
		 * Filters CSS background-image values for the bar and label.
		 *
		 * @param array<string,string> $images Image values keyed by 'bar' or 'label'.
		 * @param array<string,mixed>  $design Normalized ticker design settings.
		 */
		$provided = (array) apply_filters( 'tickerpress_background_images', array(), $design );
		$images   = array();
		foreach ( array( 'bar', 'label' ) as $surface ) {
			$value = $provided[ $surface ] ?? '';
			if ( ! is_string( $value ) || '' === $value || false !== strpos( $value, ';' ) ) {
				continue;
			}
			$declaration = 'background-image:' . $value;
			if ( $declaration === safecss_filter_attr( $declaration ) ) {
				$images[ $surface ] = $value;
			}
		}
		return $images;
	}

	/**
	 * Builds scoped CSS variables from validated design values.
	 *
	 * @param array<string,mixed> $design Design values.
	 * @param array<string,string> $images Background images keyed by surface.
	 * @return string
	 */
	private function style_attribute( $design, $images ) {
		$colors = array(
			'backgroundColor' => '--tickerpress-background',
			'textColor' => '--tickerpress-color',
			'linkColor' => '--tickerpress-link-color',
			'linkHoverColor' => '--tickerpress-link-hover-color',
			'separatorColor' => '--tickerpress-separator-color',
			'labelBackgroundColor' => '--tickerpress-label-background',
			'labelTextColor' => '--tickerpress-label-color',
			'navigationBackgroundColor' => '--tickerpress-navigation-background',
			'navigationColor' => '--tickerpress-navigation-color',
			'buttonBackgroundColor' => '--tickerpress-button-background',
			'buttonTextColor' => '--tickerpress-button-color',
			'buttonHoverBackgroundColor' => '--tickerpress-button-hover-background',
			'buttonHoverTextColor' => '--tickerpress-button-hover-color',
		);
		$styles = array();
		foreach ( $images as $surface => $value ) {
			$styles[] = '--tickerpress-' . $surface . '-background-image:' . $value;
		}
		foreach ( $colors as $key => $variable ) {
			if ( isset( $design[ $key ] ) && sanitize_hex_color( $design[ $key ] ) ) {
				$styles[] = $variable . ':' . sanitize_hex_color( $design[ $key ] );
			}
		}
		$sizes = array( 'small' => '14px', 'medium' => '16px', 'large' => '18px', 'xlarge' => '20px', 'huge' => '24px' );
		foreach ( array( 'fontSize' => '--tickerpress-font-size', 'labelFontSize' => '--tickerpress-label-font-size', 'headingFontSize' => '--tickerpress-heading-font-size' ) as $key => $variable ) {
			$value = isset( $design[ $key ] ) ? $design[ $key ] : 'medium';
			$styles[] = $variable . ':' . ( isset( $sizes[ $value ] ) ? $sizes[ $value ] : '16px' );
		}
		$enums = Sanitizer::group_constraints( 'design' )['enums'];
		foreach ( array( 'textTransform' => '--tickerpress-text-transform', 'labelTextTransform' => '--tickerpress-label-text-transform' ) as $key => $variable ) {
			if ( isset( $design[ $key ] ) && in_array( $design[ $key ], $enums[ $key ], true ) ) {
				$styles[] = $variable . ':' . $design[ $key ];
			}
		}
		$heights = isset( $design['minHeight'] ) ? absint( $design['minHeight'] ) : 48;
		$radii   = isset( $design['borderRadius'] ) ? absint( $design['borderRadius'] ) : 0;
		$gaps    = array( 'small' => '16px', 'medium' => '24px', 'large' => '32px', 'xlarge' => '48px' );
		$item_gap = isset( $design['itemGap'] ) ? $design['itemGap'] : 'large';
		$gap     = isset( $gaps[ $item_gap ] ) ? $gaps[ $item_gap ] : '32px';
		$styles[] = '--tickerpress-min-height:' . $heights . 'px';
		$styles[] = '--tickerpress-border-radius:' . $radii . 'px';
		$styles[] = '--tickerpress-item-gap:' . $gap;
		$styles[] = '--tickerpress-navigation-space:' . ( ! empty( $design['navigationEnabled'] ) ? '88px' : '0px' );
		return implode( ';', $styles );
	}
}
