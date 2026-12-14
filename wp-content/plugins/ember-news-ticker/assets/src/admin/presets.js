import { __ } from '@wordpress/i18n';

export const PRESET_SCHEMA_VERSION = 1;
const presetFiles = require.context( './presets', false, /\.json$/ );
export const PRESETS = presetFiles
	.keys()
	.map( ( file ) => {
		const preset = presetFiles( file );
		return preset.default || preset;
	} )
	.filter(
		( preset ) =>
			preset.schemaVersion === PRESET_SCHEMA_VERSION &&
			typeof preset.id === 'string' &&
			Array.isArray( preset.content ) &&
			preset.content.every(
				( component ) =>
					component &&
					typeof component === 'object' &&
					typeof component.type === 'string' &&
					typeof component.enabled === 'boolean'
			) &&
			preset.settings &&
			typeof preset.settings === 'object'
	);
const extensionPresets = [];
export function registerPreset( preset ) {
	if (
		! preset ||
		preset.schemaVersion !== PRESET_SCHEMA_VERSION ||
		typeof preset.id !== 'string' ||
		! /^[a-z][a-z0-9-]{0,63}$/.test( preset.id ) ||
		! Array.isArray( preset.content ) ||
		! preset.settings ||
		PRESETS.some( ( current ) => current.id === preset.id ) ||
		extensionPresets.some( ( current ) => current.id === preset.id )
	) {
		return false;
	}
	extensionPresets.push( preset );
	return true;
}
export function getPresets() {
	return [ ...PRESETS, ...extensionPresets ];
}

// These previews mirror presets registered by the Pro add-on under the same IDs.
const PRO_PRESET_PREVIEWS = [
	{
		id: 'pro-promo-feature',
		name: __( 'Promo feature', 'ember-news-ticker' ),
		description: __(
			'Highlight an offer with an image and callout.',
			'ember-news-ticker'
		),
		requiredFeatures: [ 'promo' ],
		settings: {
			content: {
				label: __( 'Featured', 'ember-news-ticker' ),
				labelShape: 'pill',
			},
			design: {
				backgroundColor: '#14213d',
				textColor: '#ffffff',
				labelBackgroundColor: '#fca311',
				labelTextColor: '#14213d',
				borderRadius: 8,
			},
		},
	},
	{
		id: 'pro-product-offers',
		name: __( 'Product offers', 'ember-news-ticker' ),
		description: __(
			'Show in-stock WooCommerce products and prices.',
			'ember-news-ticker'
		),
		requiredFeatures: [ 'woocommerce' ],
		settings: {
			content: {
				label: __( 'Offers', 'ember-news-ticker' ),
				labelShape: 'chevron',
			},
			design: {
				backgroundColor: '#102a43',
				textColor: '#ffffff',
				labelBackgroundColor: '#f0b429',
				labelTextColor: '#102a43',
				borderRadius: 0,
			},
		},
	},
];

export function getPresetsForPicker( proActive ) {
	const presets = getPresets();
	if ( proActive ) {
		return presets;
	}

	const registeredIds = new Set( presets.map( ( preset ) => preset.id ) );
	return [
		...presets,
		...PRO_PRESET_PREVIEWS.filter(
			( preview ) => ! registeredIds.has( preview.id )
		),
	];
}

window.tickerpressEditorPresets = {
	apiVersion: PRESET_SCHEMA_VERSION,
	register: registerPreset,
	getAll: getPresets,
};

const PRO_COMPONENT_FEATURES = {
	promo: 'promo',
	query: 'wordpressContent',
	rss: 'rss',
	woocommerce: 'woocommerce',
};

export function getPresetRequiredFeatures( preset ) {
	const componentFeatures = ( preset.content || [] )
		.map( ( item ) => PRO_COMPONENT_FEATURES[ item.type ] )
		.filter( Boolean );
	const declaredFeatures = Array.isArray( preset.requiredFeatures )
		? preset.requiredFeatures.filter(
				( feature ) =>
					typeof feature === 'string' &&
					/^[a-z][a-zA-Z0-9]{0,31}$/.test( feature )
		  )
		: [];

	const design = preset.settings?.design;
	if ( design?.backgroundGradientEnabled || design?.labelGradientEnabled ) {
		componentFeatures.push( 'backgroundGradients' );
	}

	return [ ...new Set( [ ...componentFeatures, ...declaredFeatures ] ) ];
}

export function canApplyPreset( preset, proFeatures ) {
	return getPresetRequiredFeatures( preset ).every(
		( feature ) => proFeatures[ feature ] === true
	);
}

export function getPresetText( preset, field ) {
	if ( preset.id === 'latest-posts' ) {
		return field === 'name'
			? __( 'Latest posts', 'ember-news-ticker' )
			: __( 'Display your five newest posts.', 'ember-news-ticker' );
	}
	if ( preset.id === 'breaking-news' ) {
		return field === 'name'
			? __( 'Breaking news', 'ember-news-ticker' )
			: __(
					'A bold, high-contrast ticker for urgent updates.',
					'ember-news-ticker'
				);
	}
	if ( preset.id === 'site-announcements' ) {
		return field === 'name'
			? __( 'Site announcements', 'ember-news-ticker' )
			: __( 'A calm bar for updates you write yourself.', 'ember-news-ticker' );
	}
	if ( preset.id === 'editorial-digest' ) {
		return field === 'name'
			? __( 'Editorial digest', 'ember-news-ticker' )
			: __( 'A refined strip for your latest stories.', 'ember-news-ticker' );
	}
	if ( preset.id === 'promo-spotlight' ) {
		return field === 'name'
			? __( 'Promo spotlight', 'ember-news-ticker' )
			: __( 'Feature an offer with a Promo component.', 'ember-news-ticker' );
	}
	if ( preset.id === 'page-highlights' ) {
		return field === 'name'
			? __( 'Page highlights', 'ember-news-ticker' )
			: __( 'Showcase pages with WordPress content.', 'ember-news-ticker' );
	}
	if ( preset.id === 'shop-deals' ) {
		return field === 'name'
			? __( 'Shop deals', 'ember-news-ticker' )
			: __(
					'A playful store bar for shipping, arrivals, and sale announcements.',
					'ember-news-ticker'
			  );
	}

	return preset[ field ] || '';
}

const SETTING_GROUPS = {
	content: [
		'showLabel',
		'hideLabelOnMobile',
		'label',
		'labelIcon',
		'labelShape',
		'newTab',
		'liveRefresh',
		'refreshInterval',
		'separator',
	],
	design: [
		'backgroundColor',
		'backgroundGradientEnabled',
		'backgroundGradientColor',
		'backgroundGradientAngle',
		'textColor',
		'linkColor',
		'linkHoverColor',
		'separatorColor',
		'labelBackgroundColor',
		'labelGradientEnabled',
		'labelGradientColor',
		'labelGradientAngle',
		'labelTextColor',
		'navigationEnabled',
		'navigationStyle',
		'navigationBackgroundColor',
		'navigationColor',
		'buttonBackgroundColor',
		'buttonTextColor',
		'buttonHoverBackgroundColor',
		'buttonHoverTextColor',
		'fontSize',
		'labelFontSize',
		'headingFontSize',
		'textTransform',
		'labelTextTransform',
		'minHeight',
		'borderRadius',
		'itemGap',
	],
	animation: [
		'animation',
		'direction',
		'scrollSpeed',
		'timePerItem',
		'transitionDuration',
		'pauseOnHover',
	],
};

const OMITTED_CONTENT_FIELDS = new Set( [
	'id',
	'imageId',
	'imageUrl',
	'feedUrl',
	'url',
] );

const pick = ( source, keys ) =>
	keys.reduce( ( values, key ) => {
		if ( Object.prototype.hasOwnProperty.call( source, key ) ) {
			values[ key ] = source[ key ];
		}
		return values;
	}, {} );

const sanitizeContent = ( item ) =>
	Object.entries( item ).reduce( ( content, [ key, value ] ) => {
		if ( ! OMITTED_CONTENT_FIELDS.has( key ) ) {
			content[ key ] = value;
		}
		return content;
	}, {} );

export function createPresetExport( options, items ) {
	return {
		schemaVersion: PRESET_SCHEMA_VERSION,
		id: 'replace-with-preset-id',
		name: 'Replace with preset name',
		description: 'Replace with preset description.',
		content: items.map( sanitizeContent ),
		settings: Object.entries( SETTING_GROUPS ).reduce(
			( groups, [ group, keys ] ) => {
				groups[ group ] = pick( options, keys );
				return groups;
			},
			{}
		),
	};
}

export function getPresetOptions( preset ) {
	return Object.values( preset.settings || {} ).reduce(
		( options, group ) => ( { ...options, ...group } ),
		{}
	);
}

export function createPresetItems( preset ) {
	const timestamp = Date.now();
	return ( preset.content || [] ).map( ( item, index ) => ( {
		...item,
		id: `preset-${ preset.id }-${ timestamp }-${ index + 1 }`,
	} ) );
}
