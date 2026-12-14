import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ConnectionFields } from './components/NewsletterConnections';
import OptionWell from './components/OptionWell';
import { getUpsellUrl } from './urls';

function ExtraField( { name, field, settings, onChange, siteTimezone } ) {
	if (
		Object.entries( field.when || {} ).some(
			( [ key, values ] ) =>
				! [].concat( values ).includes( settings[ key ] )
		)
	) {
		return null;
	}

	const value = settings[ name ] ?? field.default;

	if ( field.type === 'boolean' ) {
		return (
			<ToggleControl
				label={ field.label }
				checked={ value }
				onChange={ onChange }
				__nextHasNoMarginBottom
			/>
		);
	}
	if ( field.type === 'select' ) {
		return (
			<SelectControl
				label={ field.label }
				value={ value }
				options={ Object.entries( field.options ).map(
					( [ id, label ] ) => ( {
						value: id,
						label,
					} )
				) }
				onChange={ onChange }
				__nextHasNoMarginBottom
			/>
		);
	}
	return (
		<TextControl
			label={ field.label }
			type={ field.type }
			value={ value }
			min={ field.minimum }
			max={ field.maximum }
			maxLength={ field.maxLength }
			help={
				field.type === 'datetime-local' && siteTimezone
					? sprintf(
							/* translators: %s: WordPress site timezone. */
							__( 'Site timezone: %s', 'ember-news-ticker' ),
							siteTimezone
						)
					: undefined
			}
			onChange={ onChange }
			__nextHasNoMarginBottom
			onBlur={ () => {
				if ( field.type === 'number' ) {
					onChange(
						Math.min(
							field.maximum,
							Math.max(
								field.minimum,
								Math.round( Number( value ) ) || field.default
							)
						)
					);
				}
			} }
		/>
	);
}

function EmailConnection( {
	provider,
	newsletter,
	providers,
	onProvidersChange,
} ) {
	const [ expanded, setExpanded ] = useState( false );
	const connection = providers[ provider ];

	return (
		<>
			{ ! connection?.connected && ! expanded && (
				<div>
					{ __(
						'Connect the selected service before publishing the signup form.',
						'ember-news-ticker'
					) }
				</div>
			) }
			{ newsletter.path && connection ? (
				<div>
					<Button
						variant="link"
						type="button"
						aria-expanded={ expanded }
						onClick={ () => setExpanded( ! expanded ) }
					>
						{ expanded
							? __(
									'Hide email connection settings',
									'ember-news-ticker'
								)
							: __(
									'Manage email service connection',
									'ember-news-ticker'
								) }
					</Button>
				</div>
			) : (
				<div>
					{ __(
						'A site administrator can manage email connections in Settings.',
						'ember-news-ticker'
					) }
				</div>
			) }
			{ expanded && newsletter.path && connection && (
				<ConnectionFields
					id={ provider }
					connection={ connection }
					path={ newsletter.path }
					onChange={ onProvidersChange }
					showProvider={ false }
				/>
			) }
		</>
	);
}

export default function ExtrasOptions( {
	extras,
	onChange,
	types,
	newsletter,
	providers,
	onProvidersChange,
	proActive,
	siteTimezone,
} ) {
	const update = ( extra, changes ) => {
		if ( extras.some( ( item ) => item.type === extra.type ) ) {
			onChange(
				extras.map( ( item ) =>
					item.type === extra.type ? { ...extra, ...changes } : item
				)
			);
		} else {
			onChange( [ ...extras, { ...extra, ...changes } ] );
		}
	};

	return (
		<>
			{ Object.entries( types ).map( ( [ type, definition ] ) => {
				const extra = extras.find( ( item ) => item.type === type ) || {
					type,
					enabled: false,
					settings: Object.fromEntries(
						Object.entries( definition.fields ).map(
							( [ name, field ] ) => [ name, field.default ]
						)
					),
				};

				return (
					<OptionWell
						key={ type }
						title={ definition.label }
						isPro={ definition.pro && ! proActive }
					>
						{ definition.available && (
							<ToggleControl
								label={ __( 'Enabled', 'ember-news-ticker' ) }
								checked={ extra.enabled }
								onChange={ ( enabled ) =>
									update( extra, { enabled } )
								}
								__nextHasNoMarginBottom
							/>
						) }
						{ definition.available && extra.enabled && (
							<>
								{ Object.entries( definition.fields ).map(
									( [ name, field ] ) => (
										<ExtraField
											key={ name }
											name={ name }
											field={ field }
											settings={ extra.settings }
											siteTimezone={ siteTimezone }
											onChange={ ( value ) =>
												update( extra, {
													settings: {
														...extra.settings,
														[ name ]: value,
													},
												} )
											}
										/>
									)
								) }
								{ type === 'email-signup' && (
									<EmailConnection
										key={ extra.settings.provider }
										provider={ extra.settings.provider }
										newsletter={ newsletter }
										providers={ providers }
										onProvidersChange={ onProvidersChange }
									/>
								) }
							</>
						) }
						{ ! definition.available && (
							<div>
								<p>{ definition.description }</p>
								{ proActive ? (
									<p>
										{ __(
											'Activate a compatible version of Ember News Ticker Pro to use this extra.',
											'ember-news-ticker'
										) }
									</p>
								) : (
									<Button
										variant="secondary"
										href={ getUpsellUrl( {
											content: 'add-extra-' + type,
										} ) }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __(
											'Upgrade to Pro',
											'ember-news-ticker'
										) }
									</Button>
								) }
							</div>
						) }
					</OptionWell>
				);
			} ) }
		</>
	);
}
