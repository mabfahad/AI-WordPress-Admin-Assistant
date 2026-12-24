/**
 * AI Admin Assistant: slide-over panel on admin screens.
 *
 * Opened from the toolbar item or the command palette. The chat inside is
 * run by admin.js; this only shows and hides it. It stays open across page
 * loads in the same tab, so links in answers can be followed.
 *
 * @package AIAdminAssistant
 */

( function () {
	'use strict';

	const OPEN_KEY = 'aiAdminAssistant:panelOpen';

	function init() {
		const panel = document.getElementById( 'ai-admin-assistant-panel' );

		if ( ! panel ) {
			return;
		}

		const toggle = document.querySelector( '#wp-admin-bar-ai-admin-assistant > .ab-item' );
		const close = panel.querySelector( '.ai-admin-assistant__panel-close' );

		function remember( open ) {
			try {
				window.sessionStorage.setItem( OPEN_KEY, open ? '1' : '' );
			} catch ( e ) {
				// Storage disabled: the panel just starts closed.
			}
		}

		function show( focus = true ) {
			panel.hidden = false;
			document.body.classList.add( 'ai-admin-assistant-panel-open' );
			toggle?.setAttribute( 'aria-expanded', 'true' );
			remember( true );

			const messages = panel.querySelector( '.ai-admin-assistant__messages' );

			if ( messages ) {
				messages.scrollTop = messages.scrollHeight;
			}

			if ( focus ) {
				( panel.querySelector( 'textarea:not([disabled])' ) || close )?.focus();
			}
		}

		function hide() {
			panel.hidden = true;
			document.body.classList.remove( 'ai-admin-assistant-panel-open' );
			toggle?.setAttribute( 'aria-expanded', 'false' );
			remember( false );
			toggle?.focus();
		}

		if ( toggle ) {
			toggle.setAttribute( 'aria-controls', panel.id );
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.addEventListener( 'click', ( event ) => {
				// Ctrl/Cmd-click still opens the full screen in a new tab.
				if ( event.metaKey || event.ctrlKey || event.shiftKey ) {
					return;
				}

				event.preventDefault();

				if ( panel.hidden ) {
					show();
				} else {
					hide();
				}
			} );
		}

		close?.addEventListener( 'click', hide );

		// The dashboard asks a question: admin.js sends it, this shows the answer.
		document.addEventListener( 'ai-admin-assistant:ask', () => show() );

		panel.addEventListener( 'keydown', ( event ) => {
			if ( 'Escape' === event.key ) {
				event.stopPropagation();
				hide();
			}
		} );

		// "Ask the AI assistant" in the WordPress command palette (Ctrl/Cmd+K).
		const commands = window.wp?.data?.dispatch?.( 'core/commands' );

		if ( commands?.registerCommand ) {
			commands.registerCommand( {
				name: 'ai-admin-assistant/open',
				label: window.AIAdminAssistantPanel?.command || 'Ask the AI assistant',
				callback: ( { close: closePalette } ) => {
					closePalette();
					show();
				},
			} );
		}

		try {
			if ( window.sessionStorage.getItem( OPEN_KEY ) ) {
				show( false );
			}
		} catch ( e ) {
			// Storage disabled.
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
