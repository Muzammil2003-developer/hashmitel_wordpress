import { Tooltip } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Maps a ticker's list fields to the badge it should show.
 *
 * The badge reports only whether the ticker appears on the site, never where:
 * the Placement column owns automatic versus manual. Red always means "not
 * displayed on the site"; the label explains why.
 *
 * @param {Object}  ticker             Ticker list item.
 * @param {string}  ticker.status      WordPress post status.
 * @param {string}  ticker.statusLabel Localized post status label.
 * @param {boolean} ticker.enabled     Whether the ticker is turned on.
 * @return {{tone: string, label: string, description: string, ariaLabel: string}} Badge content.
 */
export function getStatusBadge( { status, statusLabel, enabled } ) {
	let badge;

	if ( 'publish' !== status ) {
		badge = {
			tone: 'inactive',
			label: statusLabel || status,
			description: __(
				'Not published: nothing is displayed.',
				'ember-news-ticker'
			),
		};
	} else if ( ! enabled ) {
		badge = {
			tone: 'inactive',
			label: __( 'Disabled', 'ember-news-ticker' ),
			description: __(
				'Turned off: nothing is displayed.',
				'ember-news-ticker'
			),
		};
	} else {
		badge = {
			tone: 'active',
			label: __( 'Active', 'ember-news-ticker' ),
			description: __( 'Displayed on your site.', 'ember-news-ticker' ),
		};
	}

	return {
		...badge,
		ariaLabel: sprintf(
			/* translators: 1: Badge label, 2: Reason the ticker is or is not displayed. */
			__( 'Status: %1$s. %2$s', 'ember-news-ticker' ),
			badge.label,
			badge.description
		),
	};
}

/**
 * Displays a ticker's display status as a coloured dot plus a label.
 *
 * @param {Object} props       Component props.
 * @param {Object} props.badge Result of `getStatusBadge()`.
 */
export function StatusBadge( { badge } ) {
	return (
		<Tooltip placement="top" text={ badge.description }>
			<span
				className={ `tickerpress-status-badge is-${ badge.tone }` }
				tabIndex={ 0 }
			>
				<span
					className="tickerpress-status-badge__dot"
					aria-hidden="true"
				/>
				{ badge.label }
			</span>
		</Tooltip>
	);
}

/**
 * Renders the ticker list Status cell.
 *
 * The cell carries the full sentence so screen readers receive the reason the
 * ticker is or is not displayed, not only the badge label.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.ticker Ticker list item.
 */
export function StatusBadgeCell( { ticker } ) {
	const badge = getStatusBadge( ticker );

	return (
		<td
			data-colname={ __( 'Status', 'ember-news-ticker' ) }
			aria-label={ badge.ariaLabel }
		>
			<StatusBadge badge={ badge } />
		</td>
	);
}
