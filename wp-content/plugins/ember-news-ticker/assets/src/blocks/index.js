import apiFetch from '@wordpress/api-fetch';
import { useBlockProps } from '@wordpress/block-editor';
import { SelectControl, Spinner } from '@wordpress/components';
import { createElement, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

function EditTicker( { attributes, setAttributes } ) {
	const blockProps = useBlockProps( {
		className: 'tickerpress-block-editor',
	} );
	const [ tickers, setTickers ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	useEffect( () => {
		let active = true;
		apiFetch( { path: '/tickerpress/v1/tickers?per_page=100' } )
			.then( ( response ) => {
				if ( active ) {
					setTickers( response.items || [] );
				}
			} )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [] );
	return createElement(
		'div',
		blockProps,
		loading && createElement( Spinner ),
		createElement( SelectControl, {
			label: __( 'Select a ticker', 'ember-news-ticker' ),
			value: attributes.tickerId,
			options: [
				{ label: __( 'Choose…', 'ember-news-ticker' ), value: 0 },
				...tickers.map( ( ticker ) => ( {
					label: ticker.title,
					value: ticker.id,
				} ) ),
			],
			onChange: ( value ) =>
				setAttributes( { tickerId: Number( value ) } ),
		} ),
		attributes.tickerId &&
			createElement(
				'p',
				null,
				__(
					'The saved ticker will render here on the frontend.',
					'ember-news-ticker'
				)
			)
	);
}

window.wp.blocks.registerBlockType( 'tickerpress/ticker', {
	edit: EditTicker,
	save: () => null,
} );
