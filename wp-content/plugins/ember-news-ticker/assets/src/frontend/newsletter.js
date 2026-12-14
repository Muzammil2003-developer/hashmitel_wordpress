import { __ } from '@wordpress/i18n';

document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches?.( '[data-tickerpress-signup]' ) ) {
		return;
	}

	event.preventDefault();
	const button = form.querySelector( 'button[type="submit"]' );
	if ( button.disabled ) {
		return;
	}

	const status = form.querySelector( '[role="status"]' );
	const { email, website } = form.elements;
	const data = { email: email.value.trim(), website: website.value };
	button.disabled = true;
	status.textContent = __( 'Signing up…', 'ember-news-ticker' );
	try {
		const nonceResponse = await window.fetch( form.action, {
			credentials: 'omit',
			cache: 'no-store',
		} );
		const challenge = await nonceResponse.json();
		if ( ! nonceResponse.ok ) {
			throw new Error( challenge.message );
		}

		const response = await window.fetch( form.action, {
			method: 'POST',
			credentials: 'omit',
			headers: {
				'Content-Type': 'application/json',
				'X-TickerPress-Nonce': challenge.nonce,
			},
			body: JSON.stringify( data ),
		} );
		const result = await response.json();
		if ( ! response.ok ) {
			throw new Error( result.message );
		}

		if ( email.value.trim() === data.email ) {
			form.reset();
		}
		status.textContent = result.message;
	} catch ( error ) {
		status.textContent =
			error.message ||
			__(
				'Signup could not be completed. Please try again.',
				'ember-news-ticker'
			);
	} finally {
		button.disabled = false;
	}
} );
