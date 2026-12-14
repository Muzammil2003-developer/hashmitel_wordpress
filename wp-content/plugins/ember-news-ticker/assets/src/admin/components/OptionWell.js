import { __ } from '@wordpress/i18n';

export default function OptionWell( { title, isPro = false, children } ) {
	return (
		<section className="tickerpress-editor__well" aria-label={ title }>
			<div className="tickerpress-editor__section-heading">
				<h2 className="tickerpress-editor__section-title">
					{ title }
					{ isPro && (
						<span className="tickerpress-content-type-label__pro">
							{ __( 'Pro', 'ember-news-ticker' ) }
						</span>
					) }
				</h2>
			</div>
			{ children }
		</section>
	);
}
