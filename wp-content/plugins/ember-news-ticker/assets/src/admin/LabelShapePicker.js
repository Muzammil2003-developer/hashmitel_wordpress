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

const SHAPES = [
	{ id: 'none', label: __( 'None', 'ember-news-ticker' ) },
	{ id: 'chevron', label: __( 'Chevron', 'ember-news-ticker' ) },
	{ id: 'arrow', label: __( 'Arrow', 'ember-news-ticker' ) },
	{ id: 'slant-down', label: __( 'Slant down', 'ember-news-ticker' ) },
	{ id: 'pill', label: __( 'Pill', 'ember-news-ticker' ) },
	{ id: 'slant-up', label: __( 'Slant up', 'ember-news-ticker' ) },
];

export default function LabelShapePicker( { value, onChange } ) {
	const selectedShape =
		SHAPES.find( ( shape ) => shape.id === value ) || SHAPES[ 0 ];

	return (
		<BaseControl
			className="tickerpress-label-shape-picker"
			id="tickerpress-label-shape"
			label={ __( 'Label shape', 'ember-news-ticker' ) }
		>
			<Dropdown
				className="tickerpress-label-shape-picker__dropdown"
				contentClassName="tickerpress-label-shape-picker__menu"
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						id="tickerpress-label-shape"
						className="tickerpress-label-shape-picker__toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-haspopup="menu"
					>
						<span className="tickerpress-label-shape-picker__selection">
							<ShapePreview shape={ selectedShape.id } />
							<span>{ selectedShape.label }</span>
						</span>
						<Icon
							className="tickerpress-label-shape-picker__chevron"
							icon={ chevronDown }
						/>
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<MenuGroup>
						{ SHAPES.map( ( shape ) => (
							<MenuItem
								key={ shape.id }
								className="tickerpress-label-shape-picker__option"
								role="menuitemradio"
								isSelected={ value === shape.id }
								onClick={ () => {
									onChange( shape.id );
									onClose();
								} }
							>
								<ShapePreview shape={ shape.id } />
								<span>{ shape.label }</span>
							</MenuItem>
						) ) }
					</MenuGroup>
				) }
			/>
		</BaseControl>
	);
}

function ShapePreview( { shape } ) {
	return (
		<span
			className={ `tickerpress-label-shape-picker__preview is-${ shape }` }
			aria-hidden="true"
		/>
	);
}
