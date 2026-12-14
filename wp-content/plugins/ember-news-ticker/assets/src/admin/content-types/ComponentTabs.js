import { Button, ColorIndicator, TabPanel } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { getUpsellUrl } from '../urls';

export default function ComponentTabs( {
	item,
	update,
	DesignControls,
	isVisible,
	renderContent,
} ) {
	return (
		<TabPanel
			className="tickerpress-editor__tabs"
			activeClass="is-active"
			initialTabName="content"
			tabs={ [
				{ name: 'content', title: __( 'Content', 'ember-news-ticker' ) },
				{ name: 'design', title: __( 'Design', 'ember-news-ticker' ) },
			] }
		>
			{ ( tab ) =>
				tab.name === 'design' ? (
					<div className="tickerpress-editor__tab-content">
						{ DesignControls && (
							<DesignControls item={ item } update={ update } />
						) }
						{ ! DesignControls && (
							<>
								<div className="tickerpress-editor__color-grid">
									{ [
										[
											'textColor',
											__( 'Text', 'ember-news-ticker' ),
										],
										[
											'linkColor',
											__( 'Link', 'ember-news-ticker' ),
										],
										[
											'linkHoverColor',
											__( 'Link hover', 'ember-news-ticker' ),
										],
									].map( ( [ key, label ] ) => (
										<fieldset
											key={ key }
											className="tickerpress-editor__color-field"
											disabled
										>
											<legend>{ label }</legend>
											<Button
												disabled
												className="tickerpress-editor__color-dropdown-toggle"
											>
												<ColorIndicator
													colorValue={
														item.colors?.[ key ]
													}
												/>
												<span className="tickerpress-editor__color-dropdown-value">
													{ item.colors?.[ key ] ||
														__(
															'Inherit',
															'ember-news-ticker'
														) }
												</span>
											</Button>
										</fieldset>
									) ) }
								</div>
								<p>
									{ __(
										'Individual color options are a Pro feature.',
										'ember-news-ticker'
									) }{ ' ' }
									<a
										href={ getUpsellUrl( {
											content: `${ item.type }-individual-colors`,
										} ) }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __(
											'Upgrade to Pro',
											'ember-news-ticker'
										) }
									</a>
								</p>
							</>
						) }
					</div>
				) : (
					<div className="tickerpress-editor__tab-content">
						{ renderContent( isVisible ) }
					</div>
				)
			}
		</TabPanel>
	);
}
