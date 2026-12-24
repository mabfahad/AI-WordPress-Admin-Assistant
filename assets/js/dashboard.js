/**
 * AI Admin Assistant: AI dashboard and the widget on the WordPress Dashboard.
 *
 * All text is added with textContent, because it can come from log files.
 * "Explain" and the question field hand their question to the assistant panel.
 *
 * @package AIAdminAssistant
 */
( function () {
	'use strict';

	const config = window.AIAdminAssistantDashboard;
	const apiFetch = window.wp?.apiFetch;

	/**
	 * Most requests in a row while old log entries are still being read.
	 */
	const MAX_READS = 20;

	if ( ! config || ! apiFetch ) {
		return;
	}

	const i18n = config.i18n;

	function element( tag, className, text ) {
		const node = document.createElement( tag );

		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text ) {
			node.textContent = text;
		}

		return node;
	}

	function formatDate( iso, options ) {
		return new Date( iso ).toLocaleString( document.documentElement.lang || undefined, options );
	}

	function ask( message ) {
		document.dispatchEvent( new window.CustomEvent( 'ai-admin-assistant:ask', { detail: { message } } ) );
	}

	function init( root ) {
		const find = ( name ) => root.querySelector( '[data-aiaa-' + name + ']' );
		const cards = find( 'cards' );
		const items = find( 'items' );
		const message = find( 'message' );
		const updated = find( 'updated' );
		const refresh = find( 'refresh' );
		const showHidden = find( 'show-hidden' );
		const brief = find( 'brief' );
		const rewrite = find( 'rewrite' );
		const form = find( 'ask' );
		const limit = Number( root.dataset.aiaaLimit ) || Infinity;
		// The panel can be switched off per screen with a filter.
		const canAsk = config.configured && !! document.getElementById( 'ai-admin-assistant-panel' );

		function renderCard( card ) {
			const item = element( 'li', 'aiaa-dashboard__card aiaa-dashboard__card--' + card.level );
			const box = element( card.url ? 'a' : 'div' );

			if ( card.url ) {
				box.href = card.url;
			}

			box.append(
				element( 'span', 'aiaa-dashboard__label', card.label ),
				element( 'strong', 'aiaa-dashboard__value', card.value ),
				element( 'span', 'aiaa-dashboard__detail', card.detail )
			);
			item.appendChild( box );

			return item;
		}

		function renderItem( data ) {
			const item = element( 'li', 'aiaa-dashboard__item' );
			const text = element( 'div', 'aiaa-dashboard__text' );
			const detail = [ data.detail ];
			const actions = element( 'div', 'aiaa-dashboard__actions' );

			if ( data.time ) {
				detail.push( i18n.lastSeen.replace( '%s', () => formatDate( data.time, { dateStyle: 'medium', timeStyle: 'short' } ) ) );
			}

			text.append(
				element( 'strong', '', data.title ),
				element( 'span', 'aiaa-dashboard__detail', detail.filter( Boolean ).join( ' · ' ) )
			);

			if ( canAsk ) {
				const explain = element( 'button', 'button', i18n.explain );
				explain.type = 'button';
				explain.setAttribute( 'aria-label', i18n.explainLabel.replace( '%s', () => data.title ) );
				explain.addEventListener( 'click', () => ask( data.prompt ) );
				actions.appendChild( explain );
			}

			if ( data.url ) {
				const open = element( 'a', 'button', i18n.open );
				open.href = data.url;
				open.setAttribute( 'aria-label', i18n.openLabel.replace( '%s', () => data.title ) );
				actions.appendChild( open );
			}

			const hide = element( 'button', 'button-link', i18n.hide );
			hide.type = 'button';
			hide.setAttribute( 'aria-label', i18n.hideLabel.replace( '%s', () => data.title ) );
			hide.addEventListener( 'click', () => change( hide, { method: 'POST', data: { id: data.id } } ) );
			actions.appendChild( hide );

			item.append(
				element( 'span', 'aiaa-dashboard__level aiaa-dashboard__level--' + data.level, i18n[ data.level ] ),
				text,
				actions
			);

			return item;
		}

		function render( data ) {
			cards?.replaceChildren( ...data.cards.map( renderCard ) );
			items.replaceChildren( ...data.items.slice( 0, limit ).map( renderItem ) );

			const more = data.items.length - limit;

			if ( data.reading ) {
				message.textContent = i18n.reading;
			} else if ( ! data.items.length ) {
				message.textContent = i18n.allGood;
			} else {
				message.textContent = more > 0 ? i18n.more.replace( '%s', more ) : '';
			}

			message.hidden = ! message.textContent;
			showHidden.hidden = ! data.hidden;
			showHidden.textContent = i18n.showHidden.replace( '%s', data.hidden );

			if ( updated ) {
				updated.textContent = i18n.updated.replace( '%s', () => formatDate( data.updated, { timeStyle: 'short' } ) );
			}
		}

		function fail() {
			message.hidden = false;
			message.textContent = i18n.error;

			if ( updated ) {
				updated.textContent = '';
			}
		}

		async function change( button, request ) {
			button.disabled = true;

			try {
				render( await apiFetch( { path: config.path + '/hidden', ...request } ) );
				items.querySelector( 'button, a' )?.focus();
			} catch ( error ) {
				button.disabled = false;
				fail();
			}
		}

		async function load( force ) {
			if ( refresh ) {
				refresh.disabled = true;
			}
			if ( updated ) {
				updated.textContent = i18n.checking;
			}

			try {
				// A very large log is read in steps, one per request.
				for ( let reads = 0, data; reads < MAX_READS && ( ! data || data.reading ); reads++ ) {
					data = await apiFetch( { path: config.path + ( force ? '?refresh=true' : '' ) } );
					render( data );
				}
			} catch ( error ) {
				fail();
			}

			if ( refresh ) {
				refresh.disabled = false;
			}
		}

		async function loadBrief( force ) {
			if ( ! brief ) {
				return;
			}

			rewrite.disabled = true;
			brief.textContent = i18n.writing;

			try {
				brief.textContent = ( await apiFetch( { path: config.path + '/brief', method: 'POST', data: { refresh: force } } ) ).text;
			} catch ( error ) {
				brief.textContent = error?.message || i18n.error;
			}

			rewrite.disabled = false;
		}

		refresh?.addEventListener( 'click', () => load( true ) );
		rewrite?.addEventListener( 'click', () => loadBrief( true ) );
		showHidden.addEventListener( 'click', () => change( showHidden, { method: 'DELETE' } ).then( () => {
			showHidden.disabled = false;
		} ) );
		form?.addEventListener( 'submit', ( event ) => {
			const input = form.querySelector( 'input' );
			const question = input.value.trim();
			event.preventDefault();

			if ( question ) {
				input.value = '';
				ask( question );
			}
		} );

		// The brief is written from the figures, so they come first.
		load( false ).then( () => loadBrief( false ) );
	}

	function start() {
		document.querySelectorAll( '[data-aiaa-dashboard]' ).forEach( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
