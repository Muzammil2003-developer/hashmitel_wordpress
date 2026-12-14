import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import HelpTooltip from '../HelpTooltip';

/**
 * Maps a ticker's list fields to its Placement cell content.
 *
 * Placement is a separate fact from status: a draft can be set to automatic,
 * and an active ticker can be manual. Both states are plain text; manual uses
 * the inactive foreground token because the ticker needs a shortcode, block,
 * or widget before it appears anywhere. Each state carries the tooltip copy
 * that explains what it means in the list.
 *
 * @param {Object}  ticker                    Ticker list item.
 * @param {boolean} ticker.automaticPlacement Whether it renders automatically.
 * @param {string}  ticker.editUrl            Ticker editor URL.
 * @return {{tone: string, label: string, ariaLabel: string, tooltip: string, tooltipLabel: string, changeUrl: string}} Placement cell content.
 */
export function getPlacement( { automaticPlacement, editUrl } ) {
	const isAutomatic = Boolean( automaticPlacement );
	const url = editUrl || '';

	return {
		tone: isAutomatic ? 'automatic' : 'manual',
		label: isAutomatic
			? __( 'Automatic', 'ember-news-ticker' )
			: __( 'Manual', 'ember-news-ticker' ),
		ariaLabel: isAutomatic
			? __( 'Placement: automatic', 'ember-news-ticker' )
			: __( 'Placement: manual', 'ember-news-ticker' ),
		tooltip: isAutomatic
			? __(
					'Automatic placement shows this ticker on your site without any code.',
					'ember-news-ticker'
				)
			: __(
					'Manual placement shows this ticker only where you put its shortcode, Gutenberg block, or Elementor widget.',
					'ember-news-ticker'
				),
		// Deliberately different from the cell's aria-label so a screen reader
		// announces the state first and then the help button by its own name.
		tooltipLabel: isAutomatic
			? __( 'About automatic placement', 'ember-news-ticker' )
			: __( 'About manual placement', 'ember-news-ticker' ),
		// The editor opens the Placement panel when its hash names that tab.
		changeUrl: url ? `${ url }#placement` : '',
	};
}

/**
 * Renders the ticker list Placement cell: the placement text, an info icon
 * explaining the two states, and a link that opens the ticker editor at its
 * Placement controls.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.ticker Ticker list item.
 */
export function PlacementCell( { ticker } ) {
	const placement = getPlacement( ticker );

	return (
		<td
			data-colname={ __( 'Placement', 'ember-news-ticker' ) }
			aria-label={ placement.ariaLabel }
		>
			<div className="tickerpress-placement-control">
				<HelpTooltip
					text={ placement.tooltip }
					label={ placement.tooltipLabel }
				/>
				<span
					className={ `tickerpress-placement is-${ placement.tone }` }
				>
					{ placement.label }
				</span>
				{ placement.changeUrl && (
					<Button
						variant="link"
						size="compact"
						className="tickerpress-table__action-link"
						href={ placement.changeUrl }
					>
						{ __( 'Change', 'ember-news-ticker' ) }
					</Button>
				) }
			</div>
		</td>
	);
}
