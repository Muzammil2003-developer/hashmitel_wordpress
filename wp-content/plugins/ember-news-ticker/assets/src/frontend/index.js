import Swiper from 'swiper';
import {
	A11y,
	Autoplay,
	EffectFade,
	Keyboard,
	Navigation,
} from 'swiper/modules';
import './animations';
import './newsletter';
import '../styles/frontend.scss';

const initialized = new WeakMap();
const reducedMotion = window.matchMedia( '(prefers-reduced-motion: reduce)' );

function initializeContinuous( ticker ) {
	const track = ticker.querySelector( '.tickerpress__track' );
	const viewport = ticker.querySelector( '.tickerpress__viewport' ) || ticker;
	const template = track?.querySelector( '.tickerpress__sequence' );
	if ( ! track || ! template || ticker.dataset.itemCount === '1' ) {
		return;
	}
	// Clone the server-rendered sequence until the track fills the viewport
	// with one spare copy, so the seamless loop never shows a gap.
	// PHP cannot know the viewport width, so this must happen here.
	const MAX_REPETITIONS = 30;
	const fill = () => {
		const sequenceWidth = template.getBoundingClientRect().width;
		const viewportWidth = viewport.clientWidth;
		if ( sequenceWidth <= 0 || viewportWidth <= 0 ) {
			return;
		}
		const required = Math.min(
			MAX_REPETITIONS,
			Math.max( 2, Math.ceil( viewportWidth / sequenceWidth ) + 1 )
		);
		const clones = track.querySelectorAll( '[data-tickerpress-clone]' );
		const originals =
			track.querySelectorAll( '.tickerpress__sequence' ).length -
			clones.length;
		clones.forEach( ( clone, cloneIndex ) => {
			if ( originals + cloneIndex >= required ) {
				clone.remove();
			}
		} );
		const current = track.querySelectorAll(
			'.tickerpress__sequence'
		).length;
		for ( let index = current; index < required; index++ ) {
			const clone = template.cloneNode( true );
			clone.setAttribute( 'aria-hidden', 'true' );
			clone.setAttribute( 'data-tickerpress-clone', 'true' );
			clone.removeAttribute( 'id' );
			clone
				.querySelectorAll( '[id]' )
				.forEach( ( node ) => node.removeAttribute( 'id' ) );
			clone
				.querySelectorAll( 'a' )
				.forEach( ( link ) => link.setAttribute( 'tabindex', '-1' ) );
			track.appendChild( clone );
		}
		const speed = Math.max( 1, Number( ticker.dataset.scrollSpeed ) || 60 );
		track.style.setProperty(
			'--tickerpress-distance',
			`${ sequenceWidth }px`
		);
		track.style.setProperty(
			'--tickerpress-duration',
			`${ sequenceWidth / speed }s`
		);
	};
	fill();
	const observer = new window.ResizeObserver( fill );
	observer.observe( template );
	observer.observe( viewport );
	if ( document.fonts?.ready ) {
		document.fonts.ready.then( fill ).catch( () => {} );
	}
	initialized.set( ticker, { observer } );
}

function initializeSlider( ticker ) {
	const viewport = ticker.querySelector( '.tickerpress__viewport--slider' );
	const slides = ticker.querySelectorAll( '.tickerpress__slide' );
	if ( ! viewport || slides.length < 2 ) {
		return;
	}
	if ( ticker.dataset.direction === 'right' ) {
		viewport.setAttribute( 'dir', 'rtl' );
	}
	const effect = ticker.dataset.animation === 'slide' ? 'slide' : 'fade';
	const duration = Math.max(
		100,
		Number( ticker.dataset.transitionDuration ) || 500
	);
	const itemDelay =
		Math.max( 1, Number( ticker.dataset.timePerItem ) || 5 ) * 1000;
	const extendedMode = ! [ 'slide', 'fade' ].includes(
		ticker.dataset.animation
	);
	const shouldAutoplay = ! reducedMotion.matches;
	const isPreview = Boolean( ticker.closest( '[data-tickerpress-preview]' ) );
	const swiper = new Swiper( viewport, {
		modules: [ A11y, Autoplay, EffectFade, Keyboard, Navigation ],
		wrapperClass: 'tickerpress__slides',
		slideClass: 'tickerpress__slide',
		effect,
		fadeEffect: { crossFade: true },
		loop: true,
		slidesPerView: 1,
		speed: duration,
		autoplay: {
			enabled: true,
			delay: extendedMode
				? Math.max( itemDelay, duration + 1000 )
				: itemDelay,
			disableOnInteraction: false,
			pauseOnMouseEnter: ticker.dataset.pauseOnHover === 'true',
		},
		allowTouchMove: ! isPreview,
		keyboard: { enabled: ! isPreview, onlyInViewport: true },
		a11y: { enabled: true },
		navigation: {
			prevEl: ticker.querySelector( '[data-tickerpress-prev]' ),
			nextEl: ticker.querySelector( '[data-tickerpress-next]' ),
		},
		preventInteractionOnTransition: false,
	} );
	if ( ! shouldAutoplay ) {
		swiper.autoplay?.stop();
	}

	const stopOnFocus = () => swiper.autoplay?.stop();
	const resumeOnBlur = ( event ) => {
		if (
			! ticker.contains( event.relatedTarget ) &&
			! reducedMotion.matches &&
			! ticker.matches( ':hover' )
		) {
			swiper.autoplay?.start();
		}
	};
	ticker.addEventListener( 'focusin', stopOnFocus );
	ticker.addEventListener( 'focusout', resumeOnBlur );
	initialized.set( ticker, {
		swiper,
		cleanup: () => {
			ticker.removeEventListener( 'focusin', stopOnFocus );
			ticker.removeEventListener( 'focusout', resumeOnBlur );
		},
	} );
}

function initializeTicker( ticker ) {
	const placement = ticker.parentElement;
	if ( placement?.matches( '.tickerpress-automatic' ) ) {
		const template = ticker.querySelector(
			':scope > template[data-tickerpress-close-template]'
		);
		if ( template ) {
			const button = template.content.firstElementChild.cloneNode( true );
			button.addEventListener( 'click', () => {
				placement.remove();
				updateReservedSpace();
			} );
			template.replaceWith( button );
		}
	}
	if ( initialized.has( ticker ) ) {
		return;
	}
	if ( ticker.dataset.animation === 'continuous' ) {
		initializeContinuous( ticker );
	} else {
		initializeSlider( ticker );
	}
}

function destroyTicker( ticker ) {
	const instance = initialized.get( ticker );
	if ( ! instance ) {
		return;
	}
	instance.cleanup?.();
	instance.observer?.disconnect();
	instance.swiper?.destroy( true, true );
	initialized.delete( ticker );
}

function initializeTickers( root = document ) {
	if ( root.matches?.( '[data-tickerpress]' ) ) {
		initializeTicker( root );
	}
	root.querySelectorAll?.( '[data-tickerpress]' ).forEach( initializeTicker );
}

let initialBodyPadding = null;
function updateReservedSpace() {
	const body = document.body;
	if ( ! body ) {
		return;
	}
	if ( initialBodyPadding === null ) {
		const computed = window.getComputedStyle( body );
		initialBodyPadding = {
			top: body.style.paddingTop,
			bottom: body.style.paddingBottom,
			computedTop: computed.paddingTop,
			computedBottom: computed.paddingBottom,
		};
	}
	const top = document.querySelector(
		'.tickerpress-automatic--top.is-fixed.has-reserved-space'
	);
	const bottom = document.querySelector(
		'.tickerpress-automatic--bottom.is-fixed.has-reserved-space'
	);
	const topHeight = top?.getBoundingClientRect().height || 0;
	const bottomHeight = bottom?.getBoundingClientRect().height || 0;
	body.style.paddingTop = topHeight
		? `calc(${ initialBodyPadding.computedTop } + ${ topHeight }px)`
		: initialBodyPadding.top;
	body.style.paddingBottom = bottomHeight
		? `calc(${ initialBodyPadding.computedBottom } + ${ bottomHeight }px)`
		: initialBodyPadding.bottom;
}

const reservedSpaceObserver = new window.ResizeObserver( updateReservedSpace );

function updateDeviceVisibility() {
	const width = window.innerWidth;
	let device = 'desktop';
	if ( width <= 600 ) {
		device = 'mobile';
	} else if ( width <= 1024 ) {
		device = 'tablet';
	}
	document
		.querySelectorAll( '.tickerpress-automatic[data-tickerpress-devices]' )
		.forEach( ( placement ) => {
			const allowed = (
				placement.dataset.tickerpressDevices || ''
			).split( ',' );
			placement.style.display = allowed.includes( device ) ? '' : 'none';
		} );
	reservedSpaceObserver.disconnect();
	document
		.querySelectorAll(
			'.tickerpress-automatic.is-fixed.has-reserved-space'
		)
		.forEach( ( placement ) => reservedSpaceObserver.observe( placement ) );
	updateReservedSpace();
}

window.addEventListener( 'resize', updateDeviceVisibility, { passive: true } );
document.addEventListener( 'DOMContentLoaded', updateDeviceVisibility );
if ( document.readyState !== 'loading' ) {
	updateDeviceVisibility();
}

document.addEventListener( 'DOMContentLoaded', () => initializeTickers() );
if ( document.readyState !== 'loading' ) {
	initializeTickers();
}

const mutationObserver = new window.MutationObserver( ( records ) => {
	for ( const record of records ) {
		for ( const node of record.removedNodes ) {
			if ( node.nodeType === window.Node.ELEMENT_NODE ) {
				if (
					node.matches( '.tickerpress-automatic' ) ||
					node.querySelector?.( '.tickerpress-automatic' )
				) {
					updateDeviceVisibility();
				}
				if ( node.matches( '[data-tickerpress]' ) ) {
					destroyTicker( node );
				}
				node.querySelectorAll?.( '[data-tickerpress]' ).forEach(
					destroyTicker
				);
			}
		}
		for ( const node of record.addedNodes ) {
			if ( node.nodeType === window.Node.ELEMENT_NODE ) {
				initializeTickers( node );
				if (
					node.matches( '.tickerpress-automatic' ) ||
					node.querySelector?.( '.tickerpress-automatic' )
				) {
					updateDeviceVisibility();
				}
			}
		}
	}
} );
mutationObserver.observe( document.documentElement, {
	childList: true,
	subtree: true,
} );
