<?php
/**
 * Current saved ticker configuration schema and defaults.
 *
 * @package TickerPress
 */

namespace TickerPress\Data;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines the Free-owned configuration format shared by PHP and the editor.
 */
final class Schema {

	/**
	 * Current configuration format version.
	 *
	 * @var int
	 */
	const VERSION = 2;

	/**
	 * Returns an empty ticker configuration with current defaults.
	 *
	 * Post title and publication status remain in the WordPress post record.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'schemaVersion'   => self::VERSION,
			'enabled'         => true,
			// Entries use { id, type, enabled, settings } and remain in display order.
			'components'      => array(),
			'extras'          => array(),
			'content'          => array(
				'showLabel'         => true,
				'hideLabelOnMobile' => false,
				'label'             => 'Latest',
				'labelIcon'         => 'none',
				'labelShape'        => 'none',
				'newTab'            => false,
				'liveRefresh'       => false,
				'refreshInterval'   => 300,
				'separator'         => 'dot',
			),
			'design'           => array(
				'backgroundColor'           => '#0c1a46',
				'backgroundGradientEnabled' => false,
				'backgroundGradientColor'   => '#245bff',
				'backgroundGradientAngle'   => 90,
				'textColor'                 => '#ffffff',
				'linkColor'                 => '#ffffff',
				'linkHoverColor'            => '#72aee6',
				'separatorColor'            => '#ffffff',
				'labelBackgroundColor'      => '#245bff',
				'labelGradientEnabled'      => false,
				'labelGradientColor'        => '#0c1a46',
				'labelGradientAngle'        => 90,
				'labelTextColor'            => '#ffffff',
				'navigationEnabled'          => true,
				'navigationStyle'            => 'normal',
				'navigationBackgroundColor' => '#ffffff',
				'navigationColor'            => '#245bff',
				'buttonBackgroundColor'      => '',
				'buttonTextColor'            => '',
				'buttonHoverBackgroundColor' => '',
				'buttonHoverTextColor'       => '',
				'fontSize'                   => 'small',
				'labelFontSize'              => 'medium',
				'headingFontSize'            => 'large',
				'textTransform'              => 'none',
				'labelTextTransform'         => 'none',
				'minHeight'                  => 48,
				'borderRadius'               => 0,
				'itemGap'                    => 'large',
			),
			'animation'        => array(
				'animation'          => 'continuous',
				'direction'          => 'left',
				'scrollSpeed'        => 60,
				'timePerItem'        => 5,
				'transitionDuration' => 500,
				'pauseOnHover'       => true,
			),
			'placement'        => array(
				'automaticPlacement' => false,
				'placement'          => 'top',
				'selector'           => '',
				'selectorPosition'   => 'before',
				'positioning'        => 'fixed',
				'reserveSpace'       => true,
				'showCloseButton'    => false,
				'scheduleType'       => 'always',
				'scheduleStart'      => '',
				'scheduleEnd'        => '',
				'scheduleDays'       => array(),
				'deviceTargets'      => array( 'desktop', 'tablet', 'mobile' ),
			),
			'displayConditions' => array(
				array(
					'id'            => 'condition-1',
					'type'          => 'include',
					'location'      => 'everywhere',
					'generalPages'  => array(),
					'specificPages' => array(
						'contentIds' => array(),
						'terms'      => array(),
					),
					'legacySpecificPages' => '',
				),
			),
		);
	}

	/**
	 * Returns the three sample Simple text components used by a fresh ticker.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function sample_components() {
		$component_defaults = self::component_defaults()['simple'];
		$messages = array(
			__( 'Welcome to our site!', 'ember-news-ticker' ),
			__( 'News and updates coming soon.', 'ember-news-ticker' ),
			__( 'Thanks for stopping by!', 'ember-news-ticker' ),
		);
		$components = array();

		foreach ( $messages as $message ) {
			$components[] = array(
				'id'       => wp_generate_uuid4(),
				'type'     => 'simple',
				'enabled'  => true,
				'settings' => array_merge( $component_defaults, array( 'text' => $message ) ),
			);
		}

		return $components;
	}

	/**
	 * Returns default settings for each component type currently exposed in the editor.
	 *
	 * The component instances' stable type and instance IDs are stored separately
	 * from these settings in the configuration's `components` list.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function component_defaults() {
		return array(
			'simple'          => array(
				'text'      => '',
				'linkMode'  => 'none',
				'url'       => '',
				'linkLabel' => '',
			),
			'promo'           => array(
				'heading'  => '',
				'text'     => '',
				'imageId'  => 0,
				'imageUrl' => '',
				'imageAlt' => '',
			),
			'wordpress-posts' => array(
				'mode'        => 'automatic',
				'count'       => 5,
				'order'       => 'newest',
				'offset'      => 0,
				'image'       => false,
				'date'        => false,
				'category'    => false,
				'selectedIds' => array(),
				'categoryIds' => array(),
				'tagIds'      => array(),
			),
			'query'           => array(
				'mode'        => 'automatic',
				'count'       => 5,
				'order'       => 'newest',
				'offset'      => 0,
				'postType'    => 'post',
				'termTaxonomy' => 'category',
				'image'       => false,
				'date'        => false,
				'category'    => false,
				'selectedIds' => array(),
				'termFilters' => array(),
			),
			'wysiwyg'         => array( 'text' => '' ),
			'html'            => array( 'text' => '' ),
			'shortcode'       => array( 'text' => '' ),
			'rss'             => array(
				'feedUrl'  => '',
				'count'    => 5,
				'image'    => false,
				'date'     => false,
				'category' => false,
			),
			'woocommerce'     => array(
				'mode'              => 'automatic',
				'count'             => 5,
				'order'             => 'newest',
				'offset'            => 0,
				'productCollection' => 'all',
				'showPrice'         => true,
				'image'             => false,
				'selectedIds'       => array(),
				'categoryIds'       => array(),
			),
		);
	}

}
