/**
 * AI Admin Assistant: settings screen.
 *
 * "Test connection" sends one short request with a provider's saved key and model.
 */
( function () {
	'use strict';

	const config = window.AIAdminAssistantSettings || {};

	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '.aiaa-test__button' );

		if ( ! button || button.disabled ) {
			return;
		}

		const result = button.parentElement.querySelector( '.aiaa-test__result' );

		button.disabled = true;
		result.className = 'aiaa-test__result';
		result.textContent = config.i18n.testing;

		try {
			const response = await window.wp.apiFetch( {
				path: config.path,
				method: 'POST',
				data: { provider: button.dataset.provider },
			} );

			result.classList.add( 'is-success' );
			result.textContent = response.message;
		} catch ( error ) {
			result.classList.add( 'is-error' );
			result.textContent = ( error && error.message ) || config.i18n.error;
		} finally {
			button.disabled = false;
		}
	} );
}() );
