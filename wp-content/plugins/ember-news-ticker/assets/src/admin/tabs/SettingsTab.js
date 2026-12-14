import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, ToggleControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import NewsletterConnections from '../components/NewsletterConnections';

function UsageTrackingCard( { usage } ) {
	const [ enabled, setEnabled ] = useState( usage.enabled === true );
	const [ busy, setBusy ] = useState( false );

	const updateConsent = async ( nextEnabled ) => {
		setBusy( true );

		try {
			const result = await apiFetch( {
				path: usage.path,
				method: 'POST',
				data: { enabled: nextEnabled },
			} );

			setEnabled( result.enabled === true );
		} catch {
			// The card shows only the switch, so a failed request leaves it as
			// it was rather than growing an error surface of its own.
		} finally {
			setBusy( false );
		}
	};

	return (
		<section
			className="tickerpress-settings-card"
			aria-labelledby="tickerpress-usage-tracking-heading"
		>
			<div className="tickerpress-settings-card__section-heading">
				<h2 id="tickerpress-usage-tracking-heading">
					{ __( 'Usage tracking', 'ember-news-ticker' ) }
				</h2>
			</div>
			<ToggleControl
				label={ __(
					'Share anonymous usage data so that we can improve the plugin',
					'ember-news-ticker'
				) }
				checked={ enabled }
				disabled={ busy }
				onChange={ updateConsent }
				__nextHasNoMarginBottom
			/>
		</section>
	);
}

export default function SettingsTab( { config } ) {
	const [ state, setState ] = useState( {
		busy: false,
		message: '',
		error: false,
	} );
	const clearCache = async () => {
		setState( { busy: true, message: '', error: false } );
		try {
			await apiFetch( { path: config.settingsPath, method: 'POST' } );
			setState( {
				busy: false,
				message: __(
					'Ticker content cache cleared.',
					'ember-news-ticker'
				),
				error: false,
			} );
		} catch ( error ) {
			setState( {
				busy: false,
				message:
					error.message ||
					__(
						'Ticker content cache could not be cleared.',
						'ember-news-ticker'
					),
				error: true,
			} );
		}
	};
	const usage = config.usageTracking;
	const [ providers, setProviders ] = useState(
		config.newsletter?.providers || {}
	);

	return (
		<div className="tickerpress-settings-cards">
			<section
				className="tickerpress-settings-card"
				aria-labelledby="tickerpress-content-cache-heading"
			>
				<div className="tickerpress-settings-card__section-heading">
					<h2 id="tickerpress-content-cache-heading">
						{ __( 'Content cache', 'ember-news-ticker' ) }
					</h2>
					<p>
						{ __(
							'Ember News Ticker will refresh cached ticker content when it changes or the cache expires. Use this action if content appears out of date.',
							'ember-news-ticker'
						) }
					</p>
				</div>
				{ ! config.canClearCache && (
					<p>
						{ __(
							'Only administrators can clear cached ticker content.',
							'ember-news-ticker'
						) }
					</p>
				) }
				{ state.message && (
					<Notice
						status={ state.error ? 'error' : 'success' }
						isDismissible
						onRemove={ () =>
							setState( {
								busy: false,
								message: '',
								error: false,
							} )
						}
					>
						{ state.message }
					</Notice>
				) }
				{ config.canClearCache && (
					<Button
						variant="secondary"
						isBusy={ state.busy }
						disabled={ state.busy }
						onClick={ clearCache }
					>
						{ __(
							'Clear cached ticker content',
							'ember-news-ticker'
						) }
					</Button>
				) }
			</section>
			{ config.newsletter?.path && (
				<section
					className="tickerpress-settings-card"
					aria-labelledby="tickerpress-newsletter-heading"
				>
					<div className="tickerpress-settings-card__section-heading">
						<h2 id="tickerpress-newsletter-heading">
							{ __(
								'Email service connections',
								'ember-news-ticker'
							) }
						</h2>
						<p>
							{ __(
								'Connect a service to collect newsletter signups from your tickers.',
								'ember-news-ticker'
							) }
						</p>
					</div>
					<NewsletterConnections
						path={ config.newsletter.path }
						providers={ providers }
						onChange={ setProviders }
					/>
				</section>
			) }
			{ usage && usage.canManage === true && (
				<UsageTrackingCard usage={ usage } />
			) }
		</div>
	);
}
