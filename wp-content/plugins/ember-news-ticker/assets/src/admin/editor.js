import { createRoot } from '@wordpress/element';

import EditorApp from './EditorApp';
import './editor.scss';

const publishBox = document.getElementById( 'submitdiv' );
const featureSuggestion = document.getElementById( 'tickerpress-feature-suggestion' );

if ( publishBox && featureSuggestion ) {
	publishBox.after( featureSuggestion );
	featureSuggestion.hidden = false;
}

const rootElement = document.getElementById( 'tickerpress-editor-root' );

if ( rootElement ) {
	createRoot( rootElement ).render(
		<EditorApp config={ window.tickerpressEditor || {} } />
	);
}
