import apiFetch from '@wordpress/api-fetch';
import {
	BaseControl,
	Button,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useId, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';

/**
 * Searchable multi-select backed by the permission-checked content endpoint.
 *
 * @param {Object}   props           - Picker properties.
 * @param {string}   props.label     - Visible field label.
 * @param {number[]} props.value     - Selected content IDs.
 * @param {Function} props.onChange  - Selection callback.
 * @param {string}   props.kind      - Posts or taxonomy terms.
 * @param {string}   props.postType  - Associated post type.
 * @param {string}   props.taxonomy  - Taxonomy slug for term selection.
 * @param {boolean}  props.isVisible - Whether the containing editor section is open.
 */
export default function ContentPicker( {
	label,
	value = [],
	onChange,
	kind = 'posts',
	postType = 'post',
	taxonomy = '',
	isVisible = true,
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ labels, setLabels ] = useState( {} );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ error, setError ] = useState( '' );
	const selectedIds = useMemo(
		() => ( Array.isArray( value ) ? value.map( Number ) : [] ),
		[ value ]
	);
	const selectedIdsKey = selectedIds.join( ',' );
	const controlId = `tickerpress-content-picker-${ useId() }`;
	const route = kind === 'terms' ? 'terms' : 'posts';
	const basePath = `/tickerpress/v1/content/${ route }?post_type=${ encodeURIComponent( postType ) }`;
	const path =
		kind === 'terms'
			? `${ basePath }&taxonomy=${ encodeURIComponent( taxonomy ) }`
			: basePath;

	useEffect( () => {
		if ( ! isVisible ) {
			return undefined;
		}
		let active = true;
		const timer = window.setTimeout(
			async () => {
				setIsLoading( true );
				setError( '' );
				try {
					const params = search.trim()
						? `&search=${ encodeURIComponent( search.trim() ) }`
						: '';
					const found = await apiFetch( {
						path: `${ path }${ params }`,
					} );
					if ( active ) {
						setResults( found );
					}
				} catch ( requestError ) {
					if ( active ) {
						setError(
							requestError.message ||
								__( 'Could not load choices.', 'ember-news-ticker' )
						);
					}
				} finally {
					if ( active ) {
						setIsLoading( false );
					}
				}
			},
			search ? 250 : 0
		);
		return () => {
			active = false;
			window.clearTimeout( timer );
		};
	}, [ isVisible, path, search ] );

	useEffect( () => {
		if ( ! isVisible || ! selectedIdsKey ) {
			return;
		}
		let active = true;
		const chunks = [];
		const currentIds = selectedIdsKey.split( ',' ).map( Number );
		for ( let index = 0; index < currentIds.length; index += 100 ) {
			chunks.push( currentIds.slice( index, index + 100 ) );
		}
		Promise.all(
			chunks.map( ( chunk ) =>
				apiFetch( {
					path: `${ path }&include=${ encodeURIComponent( chunk.join( ',' ) ) }`,
				} )
			)
		)
			.then( ( batches ) => {
				if ( active ) {
					const selected = batches.flat();
					setLabels( ( current ) => ( {
						...current,
						...Object.fromEntries(
							selected.map( ( option ) => [
								option.id,
								option.label,
							] )
						),
					} ) );
				}
			} )
			.catch( () => {} );
		return () => {
			active = false;
		};
	}, [ isVisible, path, selectedIdsKey ] );

	const select = ( option ) => {
		setLabels( ( current ) => ( {
			...current,
			[ option.id ]: option.label,
		} ) );
		if ( ! selectedIds.includes( option.id ) ) {
			onChange( [ ...selectedIds, option.id ] );
		}
	};
	const remove = ( id ) =>
		onChange( selectedIds.filter( ( selectedId ) => selectedId !== id ) );

	return (
		<BaseControl
			id={ controlId }
			label={ label }
			className="tickerpress-content-picker"
		>
			{ selectedIds.length > 0 && (
				<ul
					className="tickerpress-content-picker__selected"
					aria-label={ label }
				>
					{ selectedIds.map( ( id ) => (
						<li key={ id }>
							<span>
								{ labels[ id ] ||
									/* translators: %d: content ID. */
									sprintf(
										/* translators: %d: content ID. */
										__(
											'Unavailable item (#%d)',
											'ember-news-ticker'
										),
										id
									) }
							</span>
							<Button
								icon={ closeSmall }
								label={ sprintf(
									/* translators: %s: selected item title. */
									__( 'Remove %s', 'ember-news-ticker' ),
									labels[ id ] || id
								) }
								onClick={ () => remove( id ) }
							/>
						</li>
					) ) }
				</ul>
			) }
			<TextControl
				label={
					kind === 'terms'
						? __( 'Search terms', 'ember-news-ticker' )
						: __( 'Search content', 'ember-news-ticker' )
				}
				hideLabelFromVision
				value={ search }
				onChange={ setSearch }
			/>
			{ isLoading && <Spinner /> }
			{ error && (
				<p className="tickerpress-content-picker__error" role="alert">
					{ error }
				</p>
			) }
			{ ! isLoading && ! error && results.length > 0 && (
				<ul className="tickerpress-content-picker__results">
					{ results
						.filter(
							( option ) => ! selectedIds.includes( option.id )
						)
						.map( ( option ) => (
							<li key={ option.id }>
								<Button
									variant="tertiary"
									onClick={ () => select( option ) }
								>
									{ option.label }
								</Button>
							</li>
						) ) }
				</ul>
			) }
			{ ! isLoading && ! error && search && results.length === 0 && (
				<p>{ __( 'No matching results.', 'ember-news-ticker' ) }</p>
			) }
		</BaseControl>
	);
}
