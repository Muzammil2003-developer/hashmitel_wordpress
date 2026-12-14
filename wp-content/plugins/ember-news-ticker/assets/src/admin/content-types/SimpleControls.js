import {
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function SimpleControls( { item, update } ) {
	return (
		<>
			<TextareaControl
				label={ __( 'Text', 'ember-news-ticker' ) }
				value={ item.text }
				onChange={ ( text ) => update( { text } ) }
			/>
			<SelectControl
				label={ __( 'Link', 'ember-news-ticker' ) }
				value={ item.linkMode }
				onChange={ ( linkMode ) => update( { linkMode } ) }
				options={ [
					{
						value: 'none',
						label: __( 'No link', 'ember-news-ticker' ),
					},
					{
						value: 'whole',
						label: __( 'Link the whole message', 'ember-news-ticker' ),
					},
					{
						value: 'label',
						label: __(
							'Add a link after the message',
							'ember-news-ticker'
						),
					},
				] }
			/>
			{ item.linkMode !== 'none' && (
				<TextControl
					type="url"
					label={ __( 'Link URL', 'ember-news-ticker' ) }
					value={ item.url }
					onChange={ ( url ) => update( { url } ) }
				/>
			) }
			{ item.linkMode === 'label' && (
				<TextControl
					label={ __( 'Link text', 'ember-news-ticker' ) }
					value={ item.linkLabel }
					onChange={ ( linkLabel ) => update( { linkLabel } ) }
				/>
			) }
		</>
	);
}
