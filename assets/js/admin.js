/**
 * AI Assistant chat screen.
 *
 * Replies are Markdown. They are rendered by building DOM nodes with
 * textContent, never innerHTML, so model output cannot inject markup.
 *
 * @package AIAdminAssistant
 */
( function () {
	'use strict';

	const config = window.AIAdminAssistant;

	if ( ! config ) {
		return;
	}

	const i18n = config.i18n || {};

	/**
	 * Return a link URL if it is safe to open, else null.
	 *
	 * @param {string} href Link target from the model.
	 * @return {string|null} Absolute URL or null.
	 */
	function safeUrl( href ) {
		try {
			const url = new URL( href, window.location.href );
			return [ 'http:', 'https:' ].includes( url.protocol ) ? url.href : null;
		} catch ( e ) {
			return null;
		}
	}

	/**
	 * Append inline Markdown (code, bold, italic, links) to a parent node.
	 *
	 * @param {HTMLElement} parent Parent element.
	 * @param {string}      text   Inline Markdown.
	 */
	function renderInline( parent, text ) {
		const pattern = /(`[^`]+`)|(\*\*[^*]+\*\*)|(\[[^\]]+\]\([^)\s]+\))|(\*[^*\s][^*]*\*)/g;
		let last = 0;
		let match;

		while ( ( match = pattern.exec( text ) ) !== null ) {
			if ( match.index > last ) {
				parent.appendChild( document.createTextNode( text.slice( last, match.index ) ) );
			}

			const token = match[ 0 ];
			let node;

			if ( match[ 1 ] ) {
				node = document.createElement( 'code' );
				node.textContent = token.slice( 1, -1 );
			} else if ( match[ 2 ] ) {
				node = document.createElement( 'strong' );
				renderInline( node, token.slice( 2, -2 ) );
			} else if ( match[ 3 ] ) {
				const parts = /^\[([^\]]+)\]\(([^)\s]+)\)$/.exec( token );
				const href = parts ? safeUrl( parts[ 2 ] ) : null;

				if ( href ) {
					node = document.createElement( 'a' );
					node.href = href;
					node.textContent = parts[ 1 ];

					if ( new URL( href ).origin !== window.location.origin ) {
						node.target = '_blank';
						node.rel = 'noopener noreferrer';
					}
				} else {
					node = document.createTextNode( parts ? parts[ 1 ] : token );
				}
			} else {
				node = document.createElement( 'em' );
				node.textContent = token.slice( 1, -1 );
			}

			parent.appendChild( node );
			last = match.index + token.length;
		}

		if ( last < text.length ) {
			parent.appendChild( document.createTextNode( text.slice( last ) ) );
		}
	}

	/**
	 * Render Markdown blocks (headings, lists, code fences, tables, paragraphs).
	 *
	 * @param {string} markdown Markdown text.
	 * @return {DocumentFragment} Rendered nodes.
	 */
	function renderMarkdown( markdown ) {
		const fragment = document.createDocumentFragment();
		const lines = String( markdown ).replace( /\r\n/g, '\n' ).split( '\n' );
		let i = 0;

		while ( i < lines.length ) {
			const line = lines[ i ];

			if ( /^```/.test( line ) ) {
				const pre = document.createElement( 'pre' );
				const code = document.createElement( 'code' );
				const body = [];

				i++;
				while ( i < lines.length && ! /^```/.test( lines[ i ] ) ) {
					body.push( lines[ i ] );
					i++;
				}
				i++;

				code.textContent = body.join( '\n' );
				pre.appendChild( code );
				fragment.appendChild( pre );
				continue;
			}

			const heading = /^(#{1,6})\s+(.*)$/.exec( line );

			if ( heading ) {
				// Page already has h1; keep reply headings small.
				const level = Math.min( 6, heading[ 1 ].length + 2 );
				const h = document.createElement( 'h' + level );
				renderInline( h, heading[ 2 ] );
				fragment.appendChild( h );
				i++;
				continue;
			}

			if ( /^\s*([-*+]|\d+[.)])\s+/.test( line ) ) {
				const ordered = /^\s*\d+[.)]\s+/.test( line );
				const list = document.createElement( ordered ? 'ol' : 'ul' );

				while ( i < lines.length && /^\s*([-*+]|\d+[.)])\s+/.test( lines[ i ] ) ) {
					const item = document.createElement( 'li' );
					renderInline( item, lines[ i ].replace( /^\s*([-*+]|\d+[.)])\s+/, '' ) );
					list.appendChild( item );
					i++;
				}

				fragment.appendChild( list );
				continue;
			}

			if ( /^\s*\|.*\|\s*$/.test( line ) ) {
				const rows = [];

				while ( i < lines.length && /^\s*\|.*\|\s*$/.test( lines[ i ] ) ) {
					rows.push( lines[ i ] );
					i++;
				}

				fragment.appendChild( renderTable( rows ) );
				continue;
			}

			if ( '' === line.trim() ) {
				i++;
				continue;
			}

			const paragraph = document.createElement( 'p' );
			const text = [];

			while (
				i < lines.length &&
				'' !== lines[ i ].trim() &&
				! /^(```|#{1,6}\s|\s*([-*+]|\d+[.)])\s+|\s*\|)/.test( lines[ i ] )
			) {
				text.push( lines[ i ] );
				i++;
			}

			text.forEach( ( part, index ) => {
				if ( index > 0 ) {
					paragraph.appendChild( document.createElement( 'br' ) );
				}
				renderInline( paragraph, part );
			} );

			fragment.appendChild( paragraph );
		}

		return fragment;
	}

	/**
	 * Render a Markdown table.
	 *
	 * @param {string[]} rows Table lines.
	 * @return {HTMLTableElement} Table.
	 */
	function renderTable( rows ) {
		const table = document.createElement( 'table' );
		table.className = 'widefat striped';

		const cells = ( row ) => row.trim().replace( /^\||\|$/g, '' ).split( '|' ).map( ( c ) => c.trim() );
		const isDivider = ( row ) => /^\s*\|?\s*:?-{2,}/.test( row );
		const thead = document.createElement( 'thead' );
		const tbody = document.createElement( 'tbody' );

		rows.forEach( ( row, index ) => {
			if ( isDivider( row ) ) {
				return;
			}

			const header = 0 === index && rows.length > 1 && isDivider( rows[ 1 ] );
			const tr = document.createElement( 'tr' );

			cells( row ).forEach( ( value ) => {
				const cell = document.createElement( header ? 'th' : 'td' );
				renderInline( cell, value );
				tr.appendChild( cell );
			} );

			( header ? thead : tbody ).appendChild( tr );
		} );

		if ( thead.children.length ) {
			table.appendChild( thead );
		}
		table.appendChild( tbody );

		return table;
	}

	document.addEventListener( 'DOMContentLoaded', () => {
		const form = document.getElementById( 'ai-admin-assistant-form' );
		const input = document.getElementById( 'ai-admin-assistant-input' );
		const messages = document.getElementById( 'ai-admin-assistant-messages' );
		const clear = document.getElementById( 'ai-admin-assistant-clear' );
		const stop = document.getElementById( 'ai-admin-assistant-stop' );
		const recent = document.getElementById( 'ai-admin-assistant-recent' );
		const idKey = config.storageKey + ':conversation';
		const inPanel = !! form?.closest( '.ai-admin-assistant--panel' );

		if ( ! form || ! input || ! messages ) {
			return;
		}

		const submit = form.querySelector( 'button[type="submit"]' );
		const welcome = messages.innerHTML;
		let history = loadHistory();
		let conversationId = Number( window.sessionStorage.getItem( idKey ) ) || 0;
		let busy = false;
		let controller = null;

		history.forEach( ( entry ) => addMessage( entry.role, entry.content, entry.tools ) );
		refreshRecent();

		function loadHistory() {
			try {
				const stored = JSON.parse( window.sessionStorage.getItem( config.storageKey ) || '[]' );
				return Array.isArray( stored ) ? stored : [];
			} catch ( e ) {
				return [];
			}
		}

		function saveHistory() {
			try {
				window.sessionStorage.setItem( config.storageKey, JSON.stringify( history.slice( -50 ) ) );
				window.sessionStorage.setItem( idKey, String( conversationId ) );
			} catch ( e ) {
				// Storage full or disabled: the conversation still works for this page view.
			}
		}

		/**
		 * Add a message bubble.
		 *
		 * @param {string}   role    user, assistant or error.
		 * @param {string}   content Message text.
		 * @param {Array}    tools   Tool calls for the reply: objects { name, arguments, error },
		 *                           or plain names from conversations saved by 1.0.
		 * @return {HTMLElement} Message element.
		 */
		function addMessage( role, content, tools ) {
			const wrapper = document.createElement( 'div' );
			wrapper.className = 'ai-admin-assistant__message ai-admin-assistant__message--' + role;

			const label = document.createElement( 'strong' );
			label.textContent = 'user' === role ? i18n.you : i18n.assistant;
			wrapper.appendChild( label );

			const body = document.createElement( 'div' );
			body.className = 'ai-admin-assistant__content';

			if ( 'assistant' === role ) {
				body.appendChild( renderMarkdown( content ) );
				body.querySelectorAll( 'table' ).forEach( ( table ) => {
					const button = actionButton( i18n.downloadCsv, () => downloadCsv( table ) );
					button.classList.add( 'ai-admin-assistant__csv' );
					table.after( button );
				} );
			} else {
				const p = document.createElement( 'p' );
				p.textContent = content;
				body.appendChild( p );
			}

			wrapper.appendChild( body );

			if ( Array.isArray( tools ) && tools.length ) {
				wrapper.appendChild( renderToolCalls( tools ) );
			}

			if ( 'assistant' === role && content ) {
				wrapper.appendChild( actionButton( i18n.copy, () => copyText( content, wrapper ) ) );
			}

			messages.appendChild( wrapper );
			messages.scrollTop = messages.scrollHeight;

			return wrapper;
		}

		function renderToolCalls( calls ) {
			const details = document.createElement( 'details' );
			details.className = 'ai-admin-assistant__tools';

			const summary = document.createElement( 'summary' );
			const names = calls.map( ( call ) => ( 'string' === typeof call ? call : call.name ) );
			summary.textContent = i18n.toolsUsed + ' ' + [ ...new Set( names ) ].join( ', ' );
			details.appendChild( summary );

			const list = document.createElement( 'ul' );

			calls.forEach( ( call ) => {
				const item = document.createElement( 'li' );
				const code = document.createElement( 'code' );
				code.textContent = describeCall( call );
				item.appendChild( code );

				if ( call && call.error ) {
					item.append( ' ' + i18n.toolFailed );
				}

				list.appendChild( item );
			} );

			details.appendChild( list );

			return details;
		}

		function describeCall( call ) {
			if ( 'string' === typeof call ) {
				return call + '()';
			}

			const args = Object.entries( call.arguments || {} )
				.map( ( [ key, value ] ) => key + ': ' + JSON.stringify( value ) )
				.join( ', ' );
			const text = call.name + '(' + args + ')';

			return text.length > 200 ? text.slice( 0, 199 ) + '…' : text;
		}

		function actionButton( label, onClick ) {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'button-link ai-admin-assistant__action';
			button.textContent = label;
			button.addEventListener( 'click', onClick );

			return button;
		}

		/**
		 * Save a rendered table as a CSV file.
		 *
		 * @param {HTMLTableElement} table Table.
		 */
		function downloadCsv( table ) {
			const quote = ( text ) => {
				// Stop spreadsheet apps from running cell text as a formula; plain numbers stay as they are.
				const formula = /^[=+\-@\t\r]/.test( text ) && ! /^[-+]?\d[\d.,]*%?$/.test( text );
				const value = formula ? "'" + text : text;

				return '"' + value.replace( /"/g, '""' ) + '"';
			};
			const csv = Array.from( table.rows )
				.map( ( row ) => Array.from( row.cells ).map( ( cell ) => quote( cell.textContent.trim() ) ).join( ',' ) )
				.join( '\r\n' );
			// The byte order mark lets Excel detect UTF-8.
			const url = URL.createObjectURL( new Blob( [ '\ufeff' + csv ], { type: 'text/csv;charset=utf-8' } ) );
			const link = document.createElement( 'a' );

			link.href = url;
			link.download = 'ai-assistant-' + new Date().toISOString().slice( 0, 10 ) + '.csv';
			document.body.appendChild( link );
			link.click();
			link.remove();
			URL.revokeObjectURL( url );
		}

		async function copyText( text, wrapper ) {
			const button = wrapper.querySelector( ':scope > .ai-admin-assistant__action' );

			try {
				await window.navigator.clipboard.writeText( text );
			} catch ( e ) {
				// The Clipboard API needs HTTPS; fall back for plain-HTTP admin screens.
				const area = document.createElement( 'textarea' );
				area.value = text;
				area.setAttribute( 'readonly', '' );
				area.style.position = 'fixed';
				area.style.opacity = '0';
				document.body.appendChild( area );
				area.select();
				document.execCommand( 'copy' );
				area.remove();
			}

			button.textContent = i18n.copied;
			window.setTimeout( () => {
				button.textContent = i18n.copy;
			}, 2000 );
		}

		/**
		 * Read the chat reply: progress lines then the answer when streamed,
		 * or a single JSON body (errors before the stream starts, or a proxy
		 * that rewrote the response).
		 *
		 * @param {Response} response   Fetch response.
		 * @param {Function} onProgress Called with each tool name as it starts.
		 * @return {Promise<Object>} Reply data.
		 */
		async function readReply( response, onProgress ) {
			const type = response.headers.get( 'Content-Type' ) || '';

			if ( ! type.includes( 'ndjson' ) || ! response.body ) {
				const data = await response.json().catch( () => ( {} ) );

				if ( ! response.ok ) {
					throw new Error( data.message || i18n.error );
				}

				return data;
			}

			const reader = response.body.getReader();
			const decoder = new window.TextDecoder();
			let buffer = '';

			for ( ;; ) {
				const { value, done } = await reader.read();
				buffer += decoder.decode( value || new Uint8Array(), { stream: ! done } );

				const lines = buffer.split( '\n' );
				buffer = done ? '' : lines.pop();

				for ( const line of lines ) {
					if ( ! line.trim() ) {
						continue;
					}

					let event;

					try {
						event = JSON.parse( line );
					} catch ( e ) {
						continue; // Stray output, such as a PHP notice, is skipped.
					}

					if ( 'tool' === event.type ) {
						onProgress( String( event.name || '' ) );
					} else if ( 'done' === event.type ) {
						return event;
					} else if ( 'error' === event.type ) {
						throw new Error( event.message || i18n.error );
					}
				}

				if ( done ) {
					throw new Error( i18n.error );
				}
			}
		}

		function setBusy( value ) {
			busy = value;
			submit.disabled = value;
			form.setAttribute( 'aria-busy', value ? 'true' : 'false' );

			if ( stop ) {
				stop.hidden = ! value;
			}
		}

		async function send( text ) {
			const message = ( 'string' === typeof text ? text : input.value ).trim();

			if ( ! message || busy ) {
				return;
			}

			// The endpoint accepts up to 50 earlier messages; recent ones matter most.
			const previous = history.slice( -40 ).map( ( entry ) => ( { role: entry.role, content: entry.content } ) );

			const question = addMessage( 'user', message );
			history.push( { role: 'user', content: message } );
			saveHistory();

			input.value = '';
			setBusy( true );

			const pending = addMessage( 'assistant', i18n.thinking );
			pending.classList.add( 'ai-admin-assistant__message--pending' );
			pending.querySelector( '.ai-admin-assistant__action' )?.remove();

			controller = new window.AbortController();

			try {
				const response = await window.fetch( config.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						Accept: 'application/x-ndjson, application/json',
						'X-WP-Nonce': config.nonce,
					},
					body: JSON.stringify( {
						message,
						stream: true,
						history: previous,
						conversation_id: conversationId,
						// In the panel, tell the assistant which screen the question comes from.
						screen: inPanel ? ( document.title + ' — ' + window.location.pathname + window.location.search ).slice( 0, 500 ) : '',
					} ),
					signal: controller.signal,
				} );

				const data = await readReply( response, ( name ) => {
					pending.querySelector( '.ai-admin-assistant__content' ).textContent = i18n.lookingUp.replace(
						'%s',
						name.replace( /^get_/, '' ).replace( /_/g, ' ' )
					);
				} );

				pending.remove();
				const calls = data.tool_calls || data.tools_used || [];

				addMessage( 'assistant', data.message || '', calls );
				history.push( { role: 'assistant', content: data.message || '', tools: calls } );
				conversationId = Number( data.conversation_id ) || 0;
				saveHistory();
				refreshRecent();
			} catch ( error ) {
				pending.remove();
				// Drop the unanswered question so the next request has a valid history.
				history.pop();
				saveHistory();

				const aborted = 'AbortError' === error.name;
				const notice = addMessage( 'error', aborted ? i18n.stopped : error.message || i18n.error );

				notice.appendChild(
					actionButton( i18n.retry, () => {
						notice.remove();
						question.remove();
						send( message );
					} )
				);
			} finally {
				controller = null;
				setBusy( false );
				input.focus();
			}
		}

		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			send();
		} );

		input.addEventListener( 'keydown', ( event ) => {
			if ( 'Enter' === event.key && ! event.shiftKey && ! event.isComposing ) {
				event.preventDefault();
				send();
			}
		} );

		// A question from the dashboard starts a conversation of its own.
		document.addEventListener( 'ai-admin-assistant:ask', ( event ) => {
			const question = String( event.detail?.message || '' );

			if ( busy ) {
				input.value = question; // Ready to send after the current answer.
				return;
			}

			if ( config.saveConversations ) {
				startNew();
			}

			send( question );
		} );

		if ( stop ) {
			// Stops waiting for the reply; the request may still finish on the server.
			stop.addEventListener( 'click', () => controller?.abort() );
		}

		// Example questions: delegated, because "New conversation" re-renders them.
		messages.addEventListener( 'click', ( event ) => {
			const suggestion = event.target.closest( '.ai-admin-assistant__suggestion' );

			if ( ! suggestion || suggestion.disabled || busy ) {
				return;
			}

			input.value = suggestion.dataset.prompt || suggestion.textContent.trim();
			send();
		} );

		function startNew() {
			history = [];
			conversationId = 0;
			saveHistory();
			messages.innerHTML = welcome; // Server-rendered markup captured at load.
			markCurrent();
		}

		if ( clear ) {
			clear.addEventListener( 'click', () => {
				if ( busy ) {
					return;
				}

				// Saved conversations stay in the list, so only ask when nothing is saved.
				if ( history.length && ! config.saveConversations && ! window.confirm( i18n.confirmClear ) ) {
					return;
				}

				startNew();
				input.focus();
			} );
		}

		async function api( url, method = 'GET' ) {
			const response = await window.fetch( url, {
				method,
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': config.nonce },
			} );
			const data = await response.json().catch( () => ( {} ) );

			if ( ! response.ok ) {
				throw new Error( data.message || i18n.error );
			}

			return data;
		}

		function markCurrent() {
			recent?.querySelectorAll( 'li' ).forEach( ( item ) => {
				item.setAttribute( 'aria-current', Number( item.dataset.id ) === conversationId ? 'true' : 'false' );
			} );
		}

		async function refreshRecent() {
			if ( ! recent || ! config.saveConversations ) {
				return;
			}

			let list = [];

			try {
				list = await api( config.conversationsUrl );
			} catch ( e ) {
				return; // The chat still works without the list.
			}

			recent.replaceChildren(
				...list.map( ( conversation ) => {
					const item = document.createElement( 'li' );
					const title = conversation.title || i18n.untitled;
					item.dataset.id = conversation.id;

					const open = document.createElement( 'button' );
					open.type = 'button';
					open.className = 'ai-admin-assistant__recent-open';
					const name = document.createElement( 'span' );
					name.textContent = title;
					const date = document.createElement( 'small' );
					date.textContent = new Date( conversation.updated_at.replace( ' ', 'T' ) + 'Z' ).toLocaleString( undefined, {
						dateStyle: 'medium',
						timeStyle: 'short',
					} );
					open.append( name, date );
					open.addEventListener( 'click', () => openConversation( conversation.id ) );

					const remove = document.createElement( 'button' );
					remove.type = 'button';
					remove.className = 'ai-admin-assistant__recent-delete';
					remove.setAttribute( 'aria-label', i18n.deleteLabel.replace( '%s', title ) );
					remove.textContent = '×';
					remove.addEventListener( 'click', () => deleteConversation( conversation.id ) );

					item.append( open, remove );
					return item;
				} )
			);

			markCurrent();
		}

		async function openConversation( id ) {
			if ( busy || id === conversationId ) {
				return;
			}

			try {
				const conversation = await api( config.conversationsUrl + '/' + id );

				history = Array.isArray( conversation.messages ) ? conversation.messages : [];
				conversationId = id;
				saveHistory();
				messages.replaceChildren();
				history.forEach( ( entry ) => addMessage( entry.role, entry.content, entry.tools ) );
				markCurrent();
				input.focus();
			} catch ( error ) {
				addMessage( 'error', i18n.loadError );
			}
		}

		async function deleteConversation( id ) {
			if ( busy || ! window.confirm( i18n.confirmDelete ) ) {
				return;
			}

			try {
				await api( config.conversationsUrl + '/' + id, 'DELETE' );
			} catch ( error ) {
				addMessage( 'error', error.message );
				return;
			}

			if ( id === conversationId ) {
				startNew();
			}

			refreshRecent();
		}
	} );
}() );
