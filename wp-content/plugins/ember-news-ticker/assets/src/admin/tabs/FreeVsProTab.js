import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { getUpsellUrl } from '../urls';

const FEATURE_GROUPS = [
	{
		name: __( 'Content components', 'ember-news-ticker' ),
		features: [
			{
				name: __( 'Simple text', 'ember-news-ticker' ),
				description: __(
					'A message with an optional link.',
					'ember-news-ticker'
				),
				free: true,
			},
			{
				name: __( 'WordPress posts', 'ember-news-ticker' ),
				description: __(
					'Automatically selected or handpicked posts.',
					'ember-news-ticker'
				),
				free: true,
			},
			{
				name: __( 'WYSIWYG', 'ember-news-ticker' ),
				description: __( 'Formatted text and links.', 'ember-news-ticker' ),
				free: true,
			},
			{
				name: __( 'HTML', 'ember-news-ticker' ),
				description: __( 'Custom markup as one item.', 'ember-news-ticker' ),
				free: true,
			},
			{
				name: __( 'Shortcode', 'ember-news-ticker' ),
				description: __(
					'Another shortcode as one item.',
					'ember-news-ticker'
				),
				free: true,
			},
			{
				name: __( 'Promo', 'ember-news-ticker' ),
				description: __(
					'An image, heading, and supporting content.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'WordPress content', 'ember-news-ticker' ),
				description: __(
					'Automatically selected or handpicked content from a post type.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'RSS feed', 'ember-news-ticker' ),
				description: __( 'Headlines from an RSS feed.', 'ember-news-ticker' ),
			},
			{
				name: __( 'WooCommerce products', 'ember-news-ticker' ),
				description: __(
					'Product offers with optional prices and images.',
					'ember-news-ticker'
				),
			},
		],
	},
	{
		name: __( 'Design and presets', 'ember-news-ticker' ),
		features: [
			{
				name: __( 'Background gradients', 'ember-news-ticker' ),
				description: __(
					'Set separate gradients for the ticker bar and label.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'Individual component colors', 'ember-news-ticker' ),
				description: __(
					'Custom text, link, and link-hover colors for each component.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'Starter presets', 'ember-news-ticker' ),
				description: __(
					'Ready-made ticker designs and content setups.',
					'ember-news-ticker'
				),
				free: true,
			},
			{
				name: __( 'Pro presets', 'ember-news-ticker' ),
				description: __(
					'Additional ready-made designs and content setups.',
					'ember-news-ticker'
				),
			},
		],
	},
	{
		name: __( 'Placement and refresh', 'ember-news-ticker' ),
		features: [
			{
				name: __( 'Page display conditions', 'ember-news-ticker' ),
				description: __(
					'Include or exclude automatic tickers on specific pages.',
					'ember-news-ticker'
				),
				free: true,
			},
			{
				name: __( 'Scheduled placement', 'ember-news-ticker' ),
				description: __(
					'Show automatic tickers during a date range or on selected weekdays.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'Device targeting', 'ember-news-ticker' ),
				description: __(
					'Choose desktop, tablet, and mobile for automatic placement.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'CSS-selector placement', 'ember-news-ticker' ),
				description: __(
					'Place a ticker relative to a matching element on the page.',
					'ember-news-ticker'
				),
			},
			{
				name: __( 'Live content refresh', 'ember-news-ticker' ),
				description: __(
					'Update automatically sourced content without reloading the page.',
					'ember-news-ticker'
				),
			},
		],
	},
];

export default function FreeVsProTab() {
	return (
		<section
			className="tickerpress-comparison"
			aria-label={ __( 'Free vs Pro', 'ember-news-ticker' ) }
		>
			<div className="tickerpress-comparison__intro">
				<p>
					{ __(
						'Pro includes everything in Free, plus more content sources, individual component colors, presets, and placement controls.',
						'ember-news-ticker'
					) }
				</p>
			</div>
			<div className="tickerpress-comparison__table-wrap">
				<table className="tickerpress-comparison__table">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Features', 'ember-news-ticker' ) }
							</th>
							<th scope="col">{ __( 'Free', 'ember-news-ticker' ) }</th>
							<th scope="col">{ __( 'Pro', 'ember-news-ticker' ) }</th>
						</tr>
					</thead>
					{ FEATURE_GROUPS.map( ( group ) => (
						<tbody key={ group.name }>
							<tr className="tickerpress-comparison__group-row">
								<th scope="rowgroup" colSpan={ 3 }>
									{ group.name }
								</th>
							</tr>
							{ group.features.map( ( feature ) => (
								<tr key={ feature.name }>
									<th scope="row">
										<span className="tickerpress-comparison__feature-name">
											{ feature.name }
										</span>
										<span className="tickerpress-comparison__feature-description">
											{ feature.description }
										</span>
									</th>
									<td>
										{ feature.free
											? __( 'Included', 'ember-news-ticker' )
											: '—' }
									</td>
									<td>{ __( 'Included', 'ember-news-ticker' ) }</td>
								</tr>
							) ) }
						</tbody>
					) ) }
				</table>
			</div>
			<div className="tickerpress-comparison__actions">
				<Button
					variant="primary"
					href={ getUpsellUrl( { content: 'free-vs-pro-tab' } ) }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ __( 'Explore Pro', 'ember-news-ticker' ) }
				</Button>
			</div>
		</section>
	);
}
