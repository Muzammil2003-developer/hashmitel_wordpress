import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	DropdownMenu,
	MenuItem,
	Modal,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { copy, moreVertical } from '@wordpress/icons';

import { PlacementCell } from '../components/Placement';
import { StatusBadgeCell } from '../components/StatusBadge';
import { getPageUrl } from '../urls';

const PER_PAGE = 20;

export default function TickersTab( { config, onUsageChange } ) {
	const [ page, setPage ] = useState( Number( config.initialPage ) || 1 );
	const [ response, setResponse ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ deletingId, setDeletingId ] = useState( null );
	const [ confirmingId, setConfirmingId ] = useState( null );
	const [ exportingTicker, setExportingTicker ] = useState( null );
	const [ isExporting, setIsExporting ] = useState( false );
	const [ updatingId, setUpdatingId ] = useState( null );
	const confirmingTicker = response?.items.find(
		( ticker ) => ticker.id === confirmingId
	);

	const loadTickers = useCallback( async () => {
		setIsLoading( true );
		setError( '' );

		try {
			const result = await apiFetch( {
				path: `${ config.restPath }?page=${ page }&per_page=${ PER_PAGE }`,
			} );

			setResponse( result );
		} catch ( requestError ) {
			setError(
				requestError.message ||
					__(
						'Ember News Ticker could not load the ticker list.',
						'ember-news-ticker'
					)
			);
		} finally {
			setIsLoading( false );
		}
	}, [ page, config.restPath ] );

	useEffect( () => {
		loadTickers();
	}, [ loadTickers ] );

	useEffect( () => {
		const handlePopState = () => {
			const requestedPage = Number(
				new URL( window.location.href ).searchParams.get(
					'tickerpress_page'
				)
			);
			setPage( requestedPage > 0 ? requestedPage : 1 );
		};

		window.addEventListener( 'popstate', handlePopState );
		return () => window.removeEventListener( 'popstate', handlePopState );
	}, [] );

	const changePage = ( nextPage ) => {
		setPage( nextPage );
		window.history.pushState( {}, '', getPageUrl( config, nextPage ) );
	};

	const trashTicker = async ( ticker ) => {
		setDeletingId( ticker.id );
		setError( '' );

		try {
			await apiFetch( {
				path: `${ config.restPath }/${ ticker.id }`,
				method: 'DELETE',
			} );
			onUsageChange();

			if ( response.items.length === 1 && page > 1 ) {
				changePage( page - 1 );
			} else {
				await loadTickers();
			}
		} catch ( requestError ) {
			setError(
				requestError.message ||
					__(
						'Ember News Ticker could not move the ticker to the Trash.',
						'ember-news-ticker'
					)
			);
		} finally {
			setDeletingId( null );
			setConfirmingId( null );
		}
	};

	const exportTicker = async () => {
		setIsExporting( true );
		setError( '' );
		try {
			const data = await apiFetch( {
				path: `${ config.restPath }/${ exportingTicker.id }/export`,
			} );
			const url = window.URL.createObjectURL(
				new window.Blob( [ JSON.stringify( data, null, 2 ) ], {
					type: 'application/json',
				} )
			);
			const link = document.createElement( 'a' );
			link.href = url;
			const filename = exportingTicker.title
				.toLowerCase()
				.replace( /[^a-z0-9]+/g, '-' )
				.replace( /^-+|-+$/g, '' );
			link.download = `tickerpress-${
				filename || `ticker-${ exportingTicker.id }`
			}.json`;
			link.click();
			window.setTimeout( () => window.URL.revokeObjectURL( url ), 0 );
			setExportingTicker( null );
		} catch ( requestError ) {
			setError(
				requestError.message ||
					__( 'Ticker export failed.', 'ember-news-ticker' )
			);
		} finally {
			setIsExporting( false );
		}
	};
	const duplicateTicker = async ( ticker ) => {
		setUpdatingId( ticker.id );
		setError( '' );
		try {
			const result = await apiFetch( {
				path: `${ config.restPath }/${ ticker.id }/duplicate`,
				method: 'POST',
			} );
			window.location.href = result.editUrl;
		} catch ( requestError ) {
			setError(
				requestError.message ||
					__( 'Ticker could not be duplicated.', 'ember-news-ticker' )
			);
			setUpdatingId( null );
		}
	};
	const toggleTicker = async ( ticker ) => {
		setUpdatingId( ticker.id );
		setError( '' );
		try {
			await apiFetch( {
				path: `${ config.restPath }/${ ticker.id }/enabled`,
				method: 'POST',
				data: { enabled: ! ticker.enabled },
			} );
			onUsageChange();
			await loadTickers();
		} catch ( requestError ) {
			setError(
				requestError.message ||
					__( 'Ticker state could not be changed.', 'ember-news-ticker' )
			);
		} finally {
			setUpdatingId( null );
		}
	};

	return (
		<section
			className="tickerpress-tickers"
			aria-label={ __( 'Tickers', 'ember-news-ticker' ) }
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			{ isLoading && ! response && (
				<div className="tickerpress-loading" role="status">
					<Spinner />
					<span>{ __( 'Loading tickers…', 'ember-news-ticker' ) }</span>
				</div>
			) }

			{ ! isLoading && response?.items.length === 0 && (
				<Card className="tickerpress-empty-state">
					<CardBody size="large">
						<h3>
							{ __( 'Create your first ticker', 'ember-news-ticker' ) }
						</h3>
						<p>
							{ __(
								'Add headlines, announcements, or promotions and display them anywhere on your site.',
								'ember-news-ticker'
							) }
						</p>
					</CardBody>
				</Card>
			) }

			{ response?.items.length > 0 && (
				<>
					<TickerTable
						items={ response.items }
						isLoading={ isLoading }
						deletingId={ deletingId }
						onRequestTrash={ setConfirmingId }
						onRequestExport={ setExportingTicker }
						onDuplicate={ duplicateTicker }
						onToggle={ toggleTicker }
						updatingId={ updatingId }
					/>

					{ response.totalPages > 1 && (
						<Pagination
							page={ page }
							totalPages={ response.totalPages }
							isLoading={ isLoading }
							onChange={ changePage }
						/>
					) }
				</>
			) }

			{ confirmingTicker && (
				<Modal
					title={ __( 'Move ticker to Trash?', 'ember-news-ticker' ) }
					size="small"
					isDismissible={ ! deletingId }
					onRequestClose={ () => {
						if ( ! deletingId ) {
							setConfirmingId( null );
						}
					} }
				>
					<p>
						{ __(
							'You can restore it later from the Trash.',
							'ember-news-ticker'
						) }
					</p>
					<div className="tickerpress-modal-actions">
						<Button
							variant="primary"
							isDestructive
							isBusy={ deletingId === confirmingTicker.id }
							disabled={ Boolean( deletingId ) }
							accessibleWhenDisabled
							onClick={ () => trashTicker( confirmingTicker ) }
						>
							{ __( 'Move to Trash', 'ember-news-ticker' ) }
						</Button>
						<Button
							variant="tertiary"
							disabled={ Boolean( deletingId ) }
							accessibleWhenDisabled
							onClick={ () => setConfirmingId( null ) }
						>
							{ __( 'Cancel', 'ember-news-ticker' ) }
						</Button>
					</div>
				</Modal>
			) }
			{ exportingTicker && (
				<Modal
					title={ __( 'Export ticker', 'ember-news-ticker' ) }
					size="small"
					onRequestClose={ () => setExportingTicker( null ) }
				>
					<p>
						<strong>{ exportingTicker.title }</strong>
					</p>
					<p>
						{ __(
							'Download this ticker’s content and settings as a JSON file. The file can be imported on another site.',
							'ember-news-ticker'
						) }
					</p>
					<div className="tickerpress-modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setExportingTicker( null ) }
						>
							{ __( 'Cancel', 'ember-news-ticker' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ isExporting }
							disabled={ isExporting }
							onClick={ exportTicker }
						>
							{ __( 'Export ticker', 'ember-news-ticker' ) }
						</Button>
					</div>
				</Modal>
			) }
		</section>
	);
}

function Shortcode( { tickerId } ) {
	const [ isCopied, setIsCopied ] = useState( false );
	const shortcode = `[tickerpress id="${ tickerId }"]`;

	const handleCopy = async () => {
		try {
			await navigator.clipboard.writeText( shortcode );
			setIsCopied( true );
			window.setTimeout( () => setIsCopied( false ), 2000 );
		} catch {
			// The button remains available if the browser blocks clipboard access.
		}
	};

	return (
		<div className="tickerpress-shortcode-control">
			<code className="tickerpress-shortcode">{ shortcode }</code>
			<Button
				className="tickerpress-copy-shortcode"
				variant="tertiary"
				size="compact"
				icon={ copy }
				iconSize={ 18 }
				label={
					isCopied
						? __( 'Copied', 'ember-news-ticker' )
						: __( 'Copy shortcode', 'ember-news-ticker' )
				}
				showTooltip
				onClick={ handleCopy }
			/>
		</div>
	);
}

function TickerTable( {
	items,
	isLoading,
	deletingId,
	onRequestTrash,
	onRequestExport,
	onDuplicate,
	onToggle,
	updatingId,
} ) {
	return (
		<div
			className={ `tickerpress-table-wrap${ isLoading ? ' is-loading' : '' }` }
		>
			<table className="tickerpress-table">
				<thead>
					<tr>
						<th scope="col">{ __( 'Ticker', 'ember-news-ticker' ) }</th>
						<th
							scope="col"
							className="tickerpress-column-shortcode"
						>
							{ __( 'Shortcode', 'ember-news-ticker' ) }
						</th>
						<th scope="col" className="tickerpress-column-status">
							{ __( 'Status', 'ember-news-ticker' ) }
						</th>
						<th
							scope="col"
							className="tickerpress-column-placement"
							title={ __(
								'Automatic shows the ticker on your site by itself; manual shows it only where you place its shortcode, block, or widget.',
								'ember-news-ticker'
							) }
						>
							{ __( 'Placement', 'ember-news-ticker' ) }
						</th>
						<th scope="col" className="tickerpress-column-actions">
							{ __( 'Actions', 'ember-news-ticker' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ items.map( ( ticker ) => (
						<tr key={ ticker.id }>
							<td data-colname={ __( 'Ticker', 'ember-news-ticker' ) }>
								<strong>
									<Button
										variant="link"
										className="tickerpress-table__title"
										href={ ticker.editUrl }
									>
										{ ticker.title }
									</Button>
								</strong>
							</td>
							<td
								data-colname={ __(
									'Shortcode',
									'ember-news-ticker'
								) }
							>
								<Shortcode tickerId={ ticker.id } />
							</td>
							<StatusBadgeCell ticker={ ticker } />
							<PlacementCell ticker={ ticker } />
							<td data-colname={ __( 'Actions', 'ember-news-ticker' ) }>
								<div className="tickerpress-table__actions">
									<Button
										variant="link"
										size="compact"
										className="tickerpress-table__action-link"
										href={ ticker.editUrl }
									>
										{ __( 'Edit', 'ember-news-ticker' ) }
									</Button>
									<Button
										variant="link"
										size="compact"
										className="tickerpress-table__action-link"
										disabled={ updatingId === ticker.id }
										onClick={ () => onToggle( ticker ) }
									>
										{ ticker.enabled
											? __( 'Disable', 'ember-news-ticker' )
											: __( 'Enable', 'ember-news-ticker' ) }
									</Button>
									<DropdownMenu
										icon={ moreVertical }
										noIcons
										label={ sprintf(
											/* translators: %s: Ticker title. */
											__( 'More actions for %s', 'ember-news-ticker' ),
											ticker.title
										) }
										toggleProps={ {
											size: 'compact',
											disabled: updatingId === ticker.id || deletingId === ticker.id,
										} }
									>
										{ ( { onClose } ) => (
											<>
												<MenuItem
													onClick={ () => {
														onClose();
														onDuplicate( ticker );
													} }
												>
													{ __( 'Duplicate', 'ember-news-ticker' ) }
												</MenuItem>
												<MenuItem
													onClick={ () => {
														onClose();
														onRequestExport( ticker );
													} }
												>
													{ __( 'Export ticker', 'ember-news-ticker' ) }
												</MenuItem>
												{ ticker.canDelete && (
													<MenuItem
														isDestructive
														onClick={ () => {
															onClose();
														onRequestTrash( ticker.id );
													} }
													>
														{ __( 'Move to Trash', 'ember-news-ticker' ) }
													</MenuItem>
												) }
											</>
										) }
									</DropdownMenu>
								</div>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

function Pagination( { page, totalPages, isLoading, onChange } ) {
	return (
		<div
			className="tickerpress-pagination"
			aria-label={ __( 'Ticker list pagination', 'ember-news-ticker' ) }
		>
			<Button
				variant="secondary"
				disabled={ page <= 1 || isLoading }
				accessibleWhenDisabled
				onClick={ () => onChange( page - 1 ) }
			>
				{ __( 'Previous', 'ember-news-ticker' ) }
			</Button>
			<span>
				{ sprintf(
					/* translators: 1: Current page, 2: Total pages. */
					__( 'Page %1$s of %2$s', 'ember-news-ticker' ),
					page,
					totalPages
				) }
			</span>
			<Button
				variant="secondary"
				disabled={ page >= totalPages || isLoading }
				accessibleWhenDisabled
				onClick={ () => onChange( page + 1 ) }
			>
				{ __( 'Next', 'ember-news-ticker' ) }
			</Button>
		</div>
	);
}
