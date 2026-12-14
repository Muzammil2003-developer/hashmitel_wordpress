import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Notice, TabPanel } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { plus, upload } from '@wordpress/icons';

import SettingsTab from './tabs/SettingsTab';
import TickersTab from './tabs/TickersTab';
import FreeVsProTab from './tabs/FreeVsProTab';
import { StatusBadge } from './components/StatusBadge';
import { getTabUrl } from './urls';

const DASHBOARD_TABS = [ 'tickers', 'settings', 'free-vs-pro' ];

const normalizeTab = ( tab, proActive ) =>
	DASHBOARD_TABS.includes( tab ) && ( tab !== 'free-vs-pro' || ! proActive )
		? tab
		: 'tickers';

function DisplayStatus( { restPath, revision } ) {
	const [ count, setCount ] = useState( null );
	const [ hasError, setHasError ] = useState( false );

	useEffect( () => {
		const controller = new AbortController();
		apiFetch( { path: `${ restPath }/usage`, signal: controller.signal } )
			.then( ( result ) => {
				if ( ! controller.signal.aborted ) {
					setCount( result.count );
					setHasError( false );
				}
			} )
			.catch( () => {
				if ( ! controller.signal.aborted ) {
					setHasError( true );
				}
			} );
		return () => controller.abort();
	}, [ restPath, revision ] );

	let status;
	if ( hasError ) {
		status = __(
			'Ticker display status is unavailable.',
			'ember-news-ticker'
		);
	} else if ( count === null ) {
		status = __( 'Checking ticker display…', 'ember-news-ticker' );
	} else {
		const label = count
			? sprintf(
					/* translators: %s: Number of displayed tickers. */
					_n(
						'Your site currently displays %s ticker.',
						'Your site currently displays %s tickers.',
						count,
						'ember-news-ticker'
					),
					count.toLocaleString()
				)
			: __(
					'Your site currently displays no tickers.',
					'ember-news-ticker'
				);
		status = (
			<StatusBadge
				badge={ {
					tone: count ? 'active' : 'inactive',
					label,
					description: __(
						'Counts automatic placements and published embeds. Visibility can vary by page or device.',
						'ember-news-ticker'
					),
				} }
			/>
		);
	}

	return (
		<div className="tickerpress-display-status" role="status">
			{ status }
		</div>
	);
}

export default function DashboardApp( { config } ) {
	const proActive = config.proActive === true || config.proAvailable === true;
	const [ activeTab, setActiveTab ] = useState(
		normalizeTab( config.initialTab, proActive )
	);
	const [ tabPanelRevision, setTabPanelRevision ] = useState( 0 );
	const [ usageRevision, setUsageRevision ] = useState( 0 );
	const [ isImportOpen, setImportOpen ] = useState( false );
	const importInput = useRef( null );
	const [ importState, setImportState ] = useState( {
		busy: false,
		error: '',
		imported: null,
	} );
	const closeImport = () => {
		setImportOpen( false );
		setImportState( { busy: false, error: '', imported: null } );
	};
	const importTicker = async () => {
		const file = importInput.current?.files?.[ 0 ];
		if ( ! file ) {
			setImportState( {
				busy: false,
				error: __( 'Choose a ticker JSON file first.', 'ember-news-ticker' ),
			} );
			return;
		}
		if ( file.size > 2000000 ) {
			setImportState( {
				busy: false,
				error: __(
					'Ticker files must be 2 MB or smaller.',
					'ember-news-ticker'
				),
			} );
			return;
		}
		setImportState( { busy: true, error: '' } );
		try {
			const payload = JSON.parse( await file.text() );
			const result = await apiFetch( {
				path: '/tickerpress/v1/tickers/import',
				method: 'POST',
				data: { ticker: payload },
			} );
			setImportState( { busy: false, error: '', imported: result } );
		} catch ( error ) {
			setImportState( {
				busy: false,
				error:
					error.message ||
					__( 'Ticker import failed.', 'ember-news-ticker' ),
			} );
		}
	};

	const selectTab = ( tab ) => {
		if ( tab === activeTab ) {
			return;
		}

		setActiveTab( tab );
		window.history.pushState( {}, '', getTabUrl( config, tab ) );
	};

	useEffect( () => {
		const handlePopState = () => {
			const tab = new URL( window.location.href ).searchParams.get(
				'tab'
			);
			setActiveTab( normalizeTab( tab, proActive ) );
			setTabPanelRevision( ( revision ) => revision + 1 );
		};

		window.addEventListener( 'popstate', handlePopState );
		return () => window.removeEventListener( 'popstate', handlePopState );
	}, [] );

	return (
		<div className="wrap tickerpress-dashboard">
			<header className="tickerpress-dashboard__header">
				<h1>{ __( 'Ember News Ticker', 'ember-news-ticker' ) }</h1>
				{ activeTab === 'tickers' && (
					<div className="tickerpress-dashboard__header-actions">
						<Button
							variant="secondary"
							icon={ upload }
							iconSize={ 16 }
							onClick={ () => setImportOpen( true ) }
							__next40pxDefaultSize
						>
							{ __( 'Import ticker', 'ember-news-ticker' ) }
						</Button>
						<Button
							variant="primary"
							href={ config.newTickerUrl }
							icon={ plus }
							iconSize={ 16 }
							__next40pxDefaultSize
						>
							{ __( 'Create ticker', 'ember-news-ticker' ) }
						</Button>
					</div>
				) }
			</header>
			<div className="tickerpress-dashboard__body">
				<TabPanel
					key={ tabPanelRevision }
					className="tickerpress-tabs"
					activeClass="is-active"
					initialTabName={ activeTab }
					onSelect={ selectTab }
					tabs={ [
						{
							name: 'tickers',
							title: __( 'Tickers', 'ember-news-ticker' ),
						},
						{
							name: 'settings',
							title: __( 'Settings', 'ember-news-ticker' ),
						},
						...( proActive
							? []
							: [
									{
										name: 'free-vs-pro',
										title: __(
											'Free vs Pro',
											'ember-news-ticker'
										),
									},
								] ),
					] }
				>
					{ ( tab ) => (
						<div className="tickerpress-dashboard__content">
							{ tab.name === 'settings' && (
								<SettingsTab config={ config } />
							) }
							{ tab.name === 'free-vs-pro' && <FreeVsProTab /> }
							{ tab.name === 'tickers' && (
								<TickersTab
									config={ config }
									onUsageChange={ () =>
										setUsageRevision(
											( revision ) => revision + 1
										)
									}
								/>
							) }
						</div>
					) }
				</TabPanel>
				<DisplayStatus
					restPath={ config.restPath }
					revision={ usageRevision }
				/>
			</div>
			{ isImportOpen && (
				<Modal
					title={ __( 'Import ticker', 'ember-news-ticker' ) }
					size="small"
					onRequestClose={ closeImport }
				>
					{ importState.error && (
						<Notice status="error" isDismissible={ false }>
							{ importState.error }
						</Notice>
					) }
					{ importState.imported && (
						<Notice status="warning" isDismissible={ false }>
							{ ( importState.imported.warnings || [] ).map(
								( warning ) => (
									<p key={ warning }>{ warning }</p>
								)
							) }
							<Button
								variant="link"
								onClick={ () => {
									window.location.href =
										importState.imported.editUrl;
								} }
							>
								{ __(
									'Review imported ticker',
									'ember-news-ticker'
								) }
							</Button>
						</Notice>
					) }
					<p>
						{ __(
							'Choose a Ember News Ticker ticker JSON file. Imported tickers are created as drafts for review.',
							'ember-news-ticker'
						) }
					</p>
					<div className="tickerpress-import-file">
						<label htmlFor="tickerpress-import-file">
							{ __( 'Ticker file', 'ember-news-ticker' ) }
						</label>
						<input
							ref={ importInput }
							id="tickerpress-import-file"
							type="file"
							accept=".json,application/json"
						/>
					</div>
					<div className="tickerpress-modal-actions">
						<Button variant="tertiary" onClick={ closeImport }>
							{ __( 'Cancel', 'ember-news-ticker' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ importState.busy }
							disabled={
								importState.busy ||
								Boolean( importState.imported )
							}
							onClick={ importTicker }
						>
							{ __( 'Import as draft', 'ember-news-ticker' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
