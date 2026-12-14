import { __ } from '@wordpress/i18n';
import SimpleControls from './SimpleControls';

const definitions = new Map();
const listeners = new Set();

/**
 * Registers or replaces a content type definition.
 *
 * Extensions may replace only the matching Free upsell placeholder, identified
 * by the same stable ID and Pro feature key.
 *
 * @param {Object} definition Content-type metadata and optional React controls.
 * @return {boolean} Whether the definition was accepted.
 */
export function registerContentType( definition ) {
	if (
		! definition ||
		typeof definition.id !== 'string' ||
		! /^[a-z][a-z0-9_-]{0,63}$/.test( definition.id ) ||
		typeof definition.label !== 'string' ||
		typeof definition.description !== 'string' ||
		( definition.Controls !== undefined &&
			typeof definition.Controls !== 'function' ) ||
		( definition.Preview !== undefined &&
			typeof definition.Preview !== 'function' ) ||
		( definition.summary !== undefined &&
			typeof definition.summary !== 'function' )
	) {
		return false;
	}

	const current = definitions.get( definition.id );
	if ( current ) {
		const isProReplacement =
			current.isPro === true &&
			definition.isPro === true &&
			current.proFeature === definition.proFeature &&
			definition.extension === true;
		if ( ! isProReplacement ) {
			return false;
		}
	}

	definitions.set( definition.id, { ...definition } );
	listeners.forEach( ( listener ) => listener() );
	return true;
}

/**
 * Returns registered content types in registration order.
 *
 * @return {Array<Object>} Content-type definitions.
 */
export function getContentTypes() {
	return Array.from( definitions.values() );
}

/**
 * Gets one content type by its stable ID.
 *
 * @param {string} id Stable content type ID.
 * @return {Object|undefined} Matching definition.
 */
export function getContentType( id ) {
	return definitions.get( id );
}

/**
 * Subscribes to registry changes.
 *
 * @param {Function} listener Change listener.
 * @return {Function} Unsubscribe callback.
 */
export function subscribeContentTypes( listener ) {
	listeners.add( listener );
	return () => {
		listeners.delete( listener );
	};
}

const coreDefinitions = [
	{
		id: 'simple',
		Controls: SimpleControls,
		label: __( 'Simple text', 'ember-news-ticker' ),
		description: __( 'One message with an optional link.', 'ember-news-ticker' ),
	},
	{
		id: 'promo',
		label: __( 'Promo', 'ember-news-ticker' ),
		description: __(
			'An image with a heading and supporting content.',
			'ember-news-ticker'
		),
		isPro: true,
		proFeature: 'promo',
	},
	{
		id: 'wordpress-posts',
		label: __( 'WordPress posts', 'ember-news-ticker' ),
		description: __(
			'Latest or handpicked posts from your site.',
			'ember-news-ticker'
		),
	},
	{
		id: 'query',
		label: __( 'WordPress content', 'ember-news-ticker' ),
		description: __(
			'Latest or handpicked content from any post type.',
			'ember-news-ticker'
		),
		isPro: true,
		proFeature: 'wordpressContent',
	},
	{
		id: 'wysiwyg',
		label: __( 'WYSIWYG', 'ember-news-ticker' ),
		description: __( 'Formatted text and links.', 'ember-news-ticker' ),
	},
	{
		id: 'html',
		label: __( 'HTML', 'ember-news-ticker' ),
		description: __(
			'One item containing your custom markup.',
			'ember-news-ticker'
		),
	},
	{
		id: 'shortcode',
		label: __( 'Shortcode', 'ember-news-ticker' ),
		description: __(
			'Display another shortcode as one item.',
			'ember-news-ticker'
		),
	},
	{
		id: 'rss',
		label: __( 'RSS feed', 'ember-news-ticker' ),
		description: __(
			'Headlines and links from an RSS feed, with optional images, dates, and categories.',
			'ember-news-ticker'
		),
		isPro: true,
		proFeature: 'rss',
	},
	{
		id: 'woocommerce',
		label: __( 'WooCommerce products', 'ember-news-ticker' ),
		description: __(
			'Product offers with optional prices and images. Out-of-stock products are always excluded.',
			'ember-news-ticker'
		),
		isPro: true,
		proFeature: 'woocommerce',
	},
];

coreDefinitions.forEach( registerContentType );

/**
 * Adds design controls without replacing a component's content implementation.
 *
 * @param {string}   id       Component type ID.
 * @param {Function} Controls React design controls receiving item and update.
 * @return {boolean} Whether the controls were accepted.
 */
export function registerDesignControls( id, Controls ) {
	const current = definitions.get( id );
	if (
		! current ||
		current.DesignControls ||
		typeof Controls !== 'function'
	) {
		return false;
	}
	definitions.set( id, { ...current, DesignControls: Controls } );
	listeners.forEach( ( listener ) => listener() );
	return true;
}

// Public versioned bridge for compatible add-on editor bundles.
window.tickerpressEditorContentTypes = {
	apiVersion: 1,
	register: registerContentType,
	registerDesignControls,
	getAll: getContentTypes,
	get: getContentType,
	subscribe: subscribeContentTypes,
};
