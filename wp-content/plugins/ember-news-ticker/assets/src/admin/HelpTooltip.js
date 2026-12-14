import { Icon, Tooltip } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { help } from '@wordpress/icons';

/**
 * Renders an info icon whose tooltip explains a control.
 *
 * The button is deliberately a non-submitting button so it cannot act as a
 * keyboard trap, and its accessible name defaults to a generic label. Pass
 * `label` when the surrounding control already announces a more specific name,
 * so a screen reader does not hear the same phrase twice.
 *
 * @param {Object} props       Component props.
 * @param {string} props.text  Tooltip copy.
 * @param {string} props.label Accessible name for the icon button.
 */
export default function HelpTooltip( { text, label } ) {
	return (
		<Tooltip
			className="tickerpress-help-tooltip__popover"
			placement="top"
			text={ text }
		>
			<button
				className="tickerpress-help-tooltip"
				type="button"
				aria-label={
					label || __( 'More information', 'ember-news-ticker' )
				}
			>
				<Icon icon={ help } size={ 18 } />
			</button>
		</Tooltip>
	);
}
