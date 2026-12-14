import Swiper from 'swiper';
import { A11y, Autoplay, EffectFade } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/effect-fade';

/**
 * Creates a Swiper instance for the editor preview.
 *
 * This module is imported only by the ticker CPT editor entry point.
 *
 * @param {HTMLElement} element Preview container.
 * @param {Object}      options Swiper configuration.
 * @return {Swiper} Configured Swiper instance.
 */
export function createEditorSwiper( element, options ) {
	return new Swiper( element, {
		modules: [ A11y, Autoplay, EffectFade ],
		...options,
	} );
}
