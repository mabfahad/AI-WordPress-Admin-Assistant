/**
 * AI Admin Assistant: settings screen.
 *
 * "Test connection" sends one short request with a provider's saved key and model.
 * A key pasted or typed into a key field is tested the same way before it is saved.
 * Model fields suggest the provider's models, loaded the first time they get focus.
 */
( function () {
	'use strict';

	const config = window.AIAdminAssistantSettings || {};

	async function test( data, result ) {
		result.className = 'aiaa-test__result';
		result.textContent = config.i18n.testing;

		try {
			const response = await window.wp.apiFetch( { path: config.path, method: 'POST', data } );

			return { ok: true, message: response.message };
		} catch ( error ) {
			return { ok: false, message: ( error && error.message ) || config.i18n.error };
		}
	}

	function show( outcome, result ) {
		result.classList.add( outcome.ok ? 'is-success' : 'is-error' );
		result.textContent = outcome.message;
	}

	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '.aiaa-test__button' );

		if ( ! button || button.disabled ) {
			return;
		}

		const result = button.parentElement.querySelector( '.aiaa-test__result' );

		button.disabled = true;
		show( await test( { provider: button.dataset.provider }, result ), result );
		button.disabled = false;
	} );

	// The key each field last tested, so leaving the field does not test it again.
	const tested = new WeakMap();

	async function testKey( field ) {
		const key = field.value.trim();
		const result = field.parentElement.querySelector( '.aiaa-test__result' );

		if ( key === ( tested.get( field ) || '' ) ) {
			return;
		}

		tested.set( field, key );

		if ( ! key ) {
			result.textContent = '';
			return;
		}

		const card = field.closest( '.aiaa-provider' );
		const outcome = await test(
			{ provider: field.dataset.provider, api_key: key, model: card.querySelector( '.aiaa-model' ).value },
			result
		);

		// The key was changed while this one was being tested.
		if ( tested.get( field ) !== key ) {
			return;
		}

		show( outcome, result );

		// Select this provider, unless the selected one already works.
		const selected = document.querySelector( '.aiaa-provider__use input:checked' );

		if ( outcome.ok && ! ( selected && selected.closest( '.aiaa-provider' ).classList.contains( 'is-connected' ) ) ) {
			card.querySelector( '.aiaa-provider__use input' ).checked = true;
		}
	}

	document.addEventListener( 'paste', ( event ) => {
		const field = event.target.closest( '.aiaa-key' );

		if ( field ) {
			// The pasted text is in the field only after this event.
			setTimeout( () => testKey( field ), 0 );
		}
	} );

	document.addEventListener( 'change', ( event ) => {
		const field = event.target.closest( '.aiaa-key' );

		if ( field ) {
			testKey( field );
		}
	} );

	document.addEventListener( 'focusin', async ( event ) => {
		const field = event.target.closest( '.aiaa-model' );

		if ( ! field || field.dataset.loaded ) {
			return;
		}

		field.dataset.loaded = '1';

		try {
			const response = await window.wp.apiFetch( {
				path: config.modelsPath + '?provider=' + encodeURIComponent( field.dataset.provider ),
			} );
			const list = document.getElementById( field.getAttribute( 'list' ) );

			( response.models || [] ).forEach( ( id ) => {
				const option = document.createElement( 'option' );
				option.value = id;
				list.appendChild( option );
			} );
		} catch ( e ) {
			// No key yet or the provider is unreachable: the field still takes any model ID.
		}
	} );
}() );
