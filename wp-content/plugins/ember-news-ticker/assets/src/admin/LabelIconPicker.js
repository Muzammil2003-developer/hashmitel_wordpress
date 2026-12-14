import {
	BaseControl,
	Button,
	Dropdown,
	Icon,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { chevronDown } from '@wordpress/icons';
import { __ } from '@wordpress/i18n';

import LabelIcon, { getLabelIcon } from './LabelIcon';

export default function LabelIconPicker( { icons, value, onChange } ) {
	const selectedIcon = getLabelIcon( icons, value ) || icons[ 0 ];

	return (
		<BaseControl
			className="tickerpress-label-icon-picker"
			id="tickerpress-label-icon"
			label={ __( 'Label icon', 'ember-news-ticker' ) }
		>
			<Dropdown
				className="tickerpress-label-icon-picker__dropdown"
				contentClassName="tickerpress-label-icon-picker__menu"
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						id="tickerpress-label-icon"
						className="tickerpress-label-icon-picker__toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-haspopup="menu"
					>
						<span className="tickerpress-label-icon-picker__selection">
							<LabelIcon icon={ selectedIcon } />
							<span>{ selectedIcon?.label }</span>
						</span>
						<Icon
							className="tickerpress-label-icon-picker__chevron"
							icon={ chevronDown }
						/>
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<MenuGroup>
						{ icons.map( ( icon ) => (
							<MenuItem
								key={ icon.id }
								className="tickerpress-label-icon-picker__option"
								role="menuitemradio"
								isSelected={ value === icon.id }
								onClick={ () => {
									onChange( icon.id );
									onClose();
								} }
							>
								<LabelIcon icon={ icon } />
								<span>{ icon.label }</span>
							</MenuItem>
						) ) }
					</MenuGroup>
				) }
			/>
		</BaseControl>
	);
}
