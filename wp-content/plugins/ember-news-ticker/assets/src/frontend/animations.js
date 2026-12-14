/**
 * Motion preference updates are applied without reloading the page.
 */
const motionPreference = window.matchMedia(
	'(prefers-reduced-motion: reduce)'
);

motionPreference.addEventListener?.( 'change', ( event ) => {
	document.querySelectorAll( '[data-tickerpress]' ).forEach( ( ticker ) => {
		const swiper = ticker.querySelector(
			'.tickerpress__viewport--slider'
		)?.swiper;
		if ( ! swiper?.autoplay ) {
			return;
		}
		if ( event.matches ) {
			swiper.autoplay.stop();
		} else if ( ! ticker.contains( ticker.ownerDocument.activeElement ) ) {
			swiper.params.speed = Math.max(
				100,
				Number( ticker.dataset.transitionDuration ) || 500
			);
			swiper.autoplay.start();
		}
	} );
} );
