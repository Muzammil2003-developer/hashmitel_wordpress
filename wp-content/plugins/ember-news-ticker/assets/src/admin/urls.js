/**
 * Builds an upsell URL with campaign tags, preserving other query parameters.
 * Use content to identify the placement, such as "add-content-rss".
 *
 * @param {Object} options          Destination and UTM values.
 * @param {string} options.url      Optional destination URL.
 * @param {string} options.source   Optional campaign source.
 * @param {string} options.medium   Optional campaign medium.
 * @param {string} options.campaign Optional campaign name.
 * @param {string} options.content  Link placement or variant.
 * @param {string} options.term     Optional campaign term.
 * @return {string} Tagged URL.
 */
export function getUpsellUrl( {
	url = 'https://emberwp.com/plugins/ember-news-ticker/#pricing',
	source = 'ember-news-ticker',
	medium = 'plugin',
	campaign = 'pro-upgrade',
	content,
	term,
} = {} ) {
	const destination = new URL( url );
	const parameters = { source, medium, campaign, content, term };

	Object.entries( parameters ).forEach( ( [ key, value ] ) => {
		if ( typeof value === 'string' && value.trim() ) {
			destination.searchParams.set( `utm_${ key }`, value.trim() );
		}
	} );

	return destination.toString();
}

export function getTabUrl( config, tab ) {
	const url = new URL( config.dashboardUrl );

	if ( tab !== 'tickers' ) {
		url.searchParams.set( 'tab', tab );
	}

	return url.toString();
}

export function getPageUrl( config, page ) {
	const url = new URL( config.dashboardUrl );

	if ( page > 1 ) {
		url.searchParams.set( 'tickerpress_page', page );
	}

	return url.toString();
}
