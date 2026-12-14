import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

const WEEKDAYS = [
	[ 'mon', __( 'Mon', 'ember-news-ticker' ) ],
	[ 'tue', __( 'Tue', 'ember-news-ticker' ) ],
	[ 'wed', __( 'Wed', 'ember-news-ticker' ) ],
	[ 'thu', __( 'Thu', 'ember-news-ticker' ) ],
	[ 'fri', __( 'Fri', 'ember-news-ticker' ) ],
	[ 'sat', __( 'Sat', 'ember-news-ticker' ) ],
	[ 'sun', __( 'Sun', 'ember-news-ticker' ) ],
];

function DateBound( { label, clearLabel, value, onChange, disabled } ) {
	return (
		<div>
			<TextControl
				type="datetime-local"
				label={ label }
				value={ value }
				onChange={ onChange }
				disabled={ disabled }
			/>
			{ value && ! disabled && (
				<Button variant="tertiary" onClick={ () => onChange( '' ) }>
					{ clearLabel }
				</Button>
			) }
		</div>
	);
}

export default function ScheduleControls( {
	options,
	updateOption,
	available,
	weekdaysAvailable,
	siteTimezone,
} ) {
	const {
		scheduleType,
		scheduleStart,
		scheduleEnd,
		scheduleDays = [],
	} = options;
	const toggleDay = ( day ) =>
		updateOption( 'scheduleDays' )(
			scheduleDays.includes( day )
				? scheduleDays.filter( ( selected ) => selected !== day )
				: [ ...scheduleDays, day ]
		);
	const timezoneHelp = sprintf(
		/* translators: %s: WordPress site timezone. */
		__( 'Uses the site timezone (%s).', 'ember-news-ticker' ),
		siteTimezone
	);

	return (
		<>
			<SelectControl
				label={ __( 'Schedule type', 'ember-news-ticker' ) }
				value={ scheduleType }
				options={ [
					{
						label: __( 'Always show', 'ember-news-ticker' ),
						value: 'always',
					},
					{
						label: __( 'Date range', 'ember-news-ticker' ),
						value: 'date-range',
					},
					{
						label: __( 'Days of the week', 'ember-news-ticker' ),
						value: 'days-of-week',
						disabled: ! weekdaysAvailable,
					},
				] }
				help={ __(
					'Applies to automatic placement.',
					'ember-news-ticker'
				) }
				disabled={ ! available }
				onChange={ updateOption( 'scheduleType' ) }
			/>
			{ scheduleType === 'date-range' && (
				<>
					<p>{ timezoneHelp }</p>
					<div className="tickerpress-editor__control-grid">
						<DateBound
							label={ __(
								'Start date and time',
								'ember-news-ticker'
							) }
							clearLabel={ __(
								'Clear start',
								'ember-news-ticker'
							) }
							value={ scheduleStart }
							onChange={ updateOption( 'scheduleStart' ) }
							disabled={ ! available }
						/>
						<DateBound
							label={ __(
								'End date and time',
								'ember-news-ticker'
							) }
							clearLabel={ __(
								'Clear end',
								'ember-news-ticker'
							) }
							value={ scheduleEnd }
							onChange={ updateOption( 'scheduleEnd' ) }
							disabled={ ! available }
						/>
					</div>
					{ scheduleStart &&
						scheduleEnd &&
						scheduleEnd < scheduleStart && (
							<Notice status="error" isDismissible={ false }>
								{ __(
									'The end must be on or after the start.',
									'ember-news-ticker'
								) }
							</Notice>
						) }
				</>
			) }
			{ scheduleType === 'days-of-week' && (
				<>
					<fieldset className="tickerpress-schedule-days">
						<legend>
							{ __( 'Show on', 'ember-news-ticker' ) }
						</legend>
						{ WEEKDAYS.map( ( [ day, label ] ) => (
							<Button
								key={ day }
								variant={
									scheduleDays.includes( day )
										? 'primary'
										: 'secondary'
								}
								aria-pressed={ scheduleDays.includes( day ) }
								disabled={ ! available || ! weekdaysAvailable }
								onClick={ () => toggleDay( day ) }
							>
								{ label }
							</Button>
						) ) }
					</fieldset>
					<p>
						{ __(
							'Leave all days unselected to show every day.',
							'ember-news-ticker'
						) }{ ' ' }
						{ timezoneHelp }
					</p>
				</>
			) }
		</>
	);
}
