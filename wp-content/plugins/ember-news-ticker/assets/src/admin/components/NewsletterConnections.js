import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	ExternalLink,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const API_KEY_URLS = {
	mailchimp: 'https://us1.admin.mailchimp.com/account/api/',
	brevo: 'https://app.brevo.com/settings/keys/api',
	mailerlite: 'https://dashboard.mailerlite.com/integrations/api',
};

export function ConnectionFields( {
	id,
	connection,
	path,
	onChange,
	showProvider = true,
} ) {
	const [ apiKey, setApiKey ] = useState( '' );
	const [ listId, setListId ] = useState( '' );
	const [ lookup, setLookup ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const endpoint = path + '/' + id;
	const destination = {
		mailchimp: {
			label: __( 'Audience', 'ember-news-ticker' ),
			choose: __( 'Choose an audience', 'ember-news-ticker' ),
			load: __( 'Load audiences', 'ember-news-ticker' ),
		},
		brevo: {
			label: __( 'List', 'ember-news-ticker' ),
			choose: __( 'Choose a list', 'ember-news-ticker' ),
			load: __( 'Load lists', 'ember-news-ticker' ),
		},
		mailerlite: {
			label: __( 'Group', 'ember-news-ticker' ),
			choose: __( 'Choose a group', 'ember-news-ticker' ),
			load: __( 'Load groups', 'ember-news-ticker' ),
		},
	}[ id ];

	const loadLists = async ( offset = 0 ) => {
		setBusy( true );
		setNotice( null );

		try {
			const result = await apiFetch( {
				path: endpoint + '/lists',
				method: 'POST',
				data: { apiKey, offset },
			} );
			const lists = offset
				? [ ...lookup.lists, ...result.lists ]
				: result.lists;
			setLookup( { lists, nextOffset: result.nextOffset } );
			if (
				! apiKey.trim() &&
				lists.some(
					( list ) => list.id === String( connection.listId )
				)
			) {
				setListId(
					( current ) => current || String( connection.listId )
				);
			}
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		} finally {
			setBusy( false );
		}
	};

	const update = async ( method ) => {
		setBusy( true );
		setNotice( null );

		try {
			const providers = await apiFetch( {
				path: endpoint,
				method,
				...( method === 'POST' ? { data: { apiKey, listId } } : {} ),
			} );
			setApiKey( '' );
			if ( method === 'DELETE' ) {
				setLookup( null );
				setListId( '' );
			}
			onChange( ( current ) => ( {
				...current,
				[ id ]: providers[ id ],
			} ) );
			setNotice( {
				status: 'success',
				message:
					method === 'POST'
						? __( 'Connection saved.', 'ember-news-ticker' )
						: __( 'Connection disconnected.', 'ember-news-ticker' ),
			} );
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		} finally {
			setBusy( false );
		}
	};

	return (
		<div
			className={
				showProvider
					? 'tickerpress-newsletter-service tickerpress-newsletter-service--panel'
					: 'tickerpress-newsletter-service'
			}
		>
			{ showProvider && <h3>{ connection.label }</h3> }
			{ notice && (
				<Notice status={ notice.status } isDismissible={ false }>
					{ notice.message }
				</Notice>
			) }
			<TextControl
				type="password"
				autoComplete="new-password"
				label={ __( 'API key', 'ember-news-ticker' ) }
				help={
					<>
						<ExternalLink
							href={ API_KEY_URLS[ id ] }
							rel="noopener noreferrer"
						>
							{ sprintf(
								/* translators: %s: Email service name. */
								__(
									'Create a %s API key',
									'ember-news-ticker'
								),
								connection.label
							) }
						</ExternalLink>
						{ connection.connected && (
							<>
								<br />
								{ __(
									'Leave blank to keep the saved key.',
									'ember-news-ticker'
								) }
							</>
						) }
					</>
				}
				value={ apiKey }
				disabled={ busy }
				maxLength={ id === 'mailerlite' ? 4096 : 256 }
				__nextHasNoMarginBottom
				onChange={ ( key ) => {
					setApiKey( key );
					setLookup( null );
					setListId( '' );
					setNotice( null );
				} }
			/>
			{ id === 'mailerlite' && (
				<p>
					{ __(
						'For confirmation emails, enable Double opt-in for API and integrations in your MailerLite Subscribe settings.',
						'ember-news-ticker'
					) }
				</p>
			) }
			{ lookup?.lists.length > 0 && (
				<SelectControl
					label={ destination.label }
					value={ listId }
					options={ [
						{
							value: '',
							label: destination.choose,
							disabled: true,
						},
						...lookup.lists.map( ( list ) => ( {
							value: list.id,
							label: list.name,
						} ) ),
					] }
					onChange={ setListId }
					disabled={ busy }
					__nextHasNoMarginBottom
				/>
			) }
			{ lookup && ! lookup.lists.length && (
				<p role="status">
					{ __(
						'No subscriber destinations were found for this email service.',
						'ember-news-ticker'
					) }
				</p>
			) }
			{ ! lookup && connection.listName && (
				<p>
					{ sprintf(
						/* translators: %s: Saved list, audience, or group name. */
						__( 'Current destination: %s', 'ember-news-ticker' ),
						connection.listName
					) }
				</p>
			) }
			<div className="tickerpress-newsletter-service__actions">
				{ ! lookup?.lists.length && (
					<Button
						variant="secondary"
						type="button"
						isBusy={ busy }
						disabled={
							busy ||
							( ! connection.connected && ! apiKey.trim() )
						}
						onClick={ () => loadLists() }
					>
						{ destination.load }
					</Button>
				) }
				{ Number.isInteger( lookup?.nextOffset ) && (
					<Button
						variant="secondary"
						type="button"
						isBusy={ busy }
						disabled={ busy }
						onClick={ () => loadLists( lookup.nextOffset ) }
					>
						{ __( 'Load more', 'ember-news-ticker' ) }
					</Button>
				) }
				{ lookup?.lists.length > 0 && (
					<Button
						variant="secondary"
						type="button"
						isBusy={ busy }
						disabled={ busy || ! listId }
						onClick={ () => update( 'POST' ) }
					>
						{ sprintf(
							/* translators: %s: Email service name. */
							__( 'Save %s connection', 'ember-news-ticker' ),
							connection.label
						) }
					</Button>
				) }
				{ connection.connected && (
					<Button
						variant="tertiary"
						type="button"
						isDestructive
						disabled={ busy }
						onClick={ () => update( 'DELETE' ) }
						aria-label={ sprintf(
							/* translators: %s: Email service name. */
							__( 'Disconnect %s', 'ember-news-ticker' ),
							connection.label
						) }
					>
						{ __( 'Disconnect', 'ember-news-ticker' ) }
					</Button>
				) }
			</div>
		</div>
	);
}

export default function NewsletterConnections( { path, providers, onChange } ) {
	return (
		<div className="tickerpress-newsletter-connections">
			{ Object.entries( providers ).map( ( [ id, connection ] ) => (
				<ConnectionFields
					key={ id }
					id={ id }
					connection={ connection }
					path={ path }
					onChange={ onChange }
				/>
			) ) }
		</div>
	);
}
