import { createRoot } from '@wordpress/element';

import DashboardApp from './DashboardApp';
import './dashboard.scss';

const rootElement = document.getElementById( 'tickerpress-dashboard-root' );

if ( rootElement ) {
	createRoot( rootElement ).render(
		<DashboardApp config={ window.tickerpressDashboard } />
	);
}
