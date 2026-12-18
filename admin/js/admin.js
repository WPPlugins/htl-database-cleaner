/**
 * HTL Database & Media Cleaner — admin screens.
 *
 * Progressive enhancement only: every form also works without JavaScript.
 * This script adds selection helpers, the preview window, a confirmation
 * guard and a busy state that prevents double submits.
 */
( function () {
	'use strict';

	var config = window.htldbcAdmin || {};
	var i18n = config.i18n || {};

	function each( list, callback ) {
		Array.prototype.forEach.call( list, callback );
	}

	function speak( message ) {
		if ( message && window.wp && window.wp.a11y && window.wp.a11y.speak ) {
			window.wp.a11y.speak( message, 'polite' );
		}
	}

	function format( template, value ) {
		return String( template || '' ).replace( '%s', value );
	}

	/* Selection ----------------------------------------------------------- */

	function setupSelectForm( form ) {
		var boxes = form.querySelectorAll( 'input[type="checkbox"][name$="[]"]' );
		var submit = form.querySelector( '[data-htldbc-submit]' );
		var toggleAll = form.querySelector( '[data-htldbc-toggle-all]' );
		var labelKey = submit ? submit.getAttribute( 'data-htldbc-label' ) : '';
		var template = labelKey && i18n[ labelKey ] ? i18n[ labelKey ] : i18n.selected;

		function enabledBoxes() {
			return Array.prototype.filter.call( boxes, function ( box ) {
				return ! box.disabled;
			} );
		}

		function update() {
			var checked = enabledBoxes().filter( function ( box ) {
				return box.checked;
			} ).length;

			if ( submit ) {
				submit.disabled = 0 === checked;
				if ( template ) {
					submit.textContent = format( template, checked );
				}
			}

			if ( toggleAll ) {
				toggleAll.checked = checked > 0 && checked === enabledBoxes().length;
				toggleAll.indeterminate = checked > 0 && checked < enabledBoxes().length;
			}
		}

		each( form.querySelectorAll( '[data-htldbc-select]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				var mode = button.getAttribute( 'data-htldbc-select' );

				enabledBoxes().forEach( function ( box ) {
					if ( 'all' === mode ) {
						box.checked = true;
					} else if ( 'none' === mode ) {
						box.checked = false;
					} else {
						box.checked = 'safe' === box.getAttribute( 'data-risk' );
					}
				} );

				update();
			} );
		} );

		if ( toggleAll ) {
			toggleAll.addEventListener( 'change', function () {
				enabledBoxes().forEach( function ( box ) {
					box.checked = toggleAll.checked;
				} );
				update();
			} );
		}

		each( boxes, function ( box ) {
			box.addEventListener( 'change', update );
		} );

		update();
	}

	/* Preview window ------------------------------------------------------ */

	function setupPreview() {
		var modal = document.querySelector( '[data-htldbc-modal]' );
		var lastTrigger = null;

		if ( ! modal || 'function' !== typeof modal.showModal || ! window.fetch ) {
			return; // Links keep working: they open the review screen.
		}

		var title = modal.querySelector( '.htldbc-modal__title' );
		var body = modal.querySelector( '[data-htldbc-modal-body]' );

		function message( text ) {
			var p = document.createElement( 'p' );
			p.className = 'htldbc-preview__empty';
			p.textContent = text;
			body.innerHTML = '';
			body.appendChild( p );
		}

		each( modal.querySelectorAll( '[data-htldbc-close]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				modal.close();
			} );
		} );

		modal.addEventListener( 'click', function ( event ) {
			if ( event.target === modal ) {
				modal.close();
			}
		} );

		modal.addEventListener( 'close', function () {
			if ( lastTrigger ) {
				lastTrigger.focus();
			}
		} );

		each( document.querySelectorAll( '[data-htldbc-preview]' ), function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				var data = new window.FormData();

				event.preventDefault();
				lastTrigger = link;

				title.textContent = link.closest( 'tr' ) ? link.closest( 'tr' ).querySelector( '.htldbc-clutter__label' ).textContent : '';
				message( i18n.loading );
				modal.showModal();

				data.append( 'action', 'htldbc_preview' );
				data.append( 'nonce', config.nonce || '' );
				data.append( 'item', link.getAttribute( 'data-htldbc-preview' ) );

				window.fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: data
				} ).then( function ( response ) {
					return response.json();
				} ).then( function ( json ) {
					if ( json && json.success && json.data && 'string' === typeof json.data.html ) {
						title.textContent = json.data.title;
						body.innerHTML = json.data.html; // Rendered and escaped by WordPress on the server.
						speak( title.textContent );
					} else {
						message( json && json.data && json.data.message ? json.data.message : i18n.error );
					}
				} ).catch( function () {
					message( i18n.error );
				} );
			} );
		} );
	}

	/* Confirmation and busy state ----------------------------------------- */

	function setupConfirm( form ) {
		var box = form.querySelector( '[data-htldbc-confirm]' );
		var button = form.querySelector( '[data-htldbc-delete]' );

		if ( ! box || ! button ) {
			return;
		}

		function update() {
			button.disabled = ! box.checked;
		}

		box.addEventListener( 'change', update );
		update();
	}

	function setupBusy( form ) {
		form.addEventListener( 'submit', function ( event ) {
			var button = form.querySelector( 'button[type="submit"]' );
			var spinner;

			if ( form.getAttribute( 'aria-busy' ) === 'true' ) {
				event.preventDefault();
				return;
			}

			form.setAttribute( 'aria-busy', 'true' );

			if ( button ) {
				// Disable after the browser has collected the form data.
				window.setTimeout( function () {
					button.disabled = true;
					button.textContent = '';
					spinner = document.createElement( 'span' );
					spinner.className = 'htldbc-spinner';
					spinner.setAttribute( 'aria-hidden', 'true' );
					button.appendChild( spinner );
					button.appendChild( document.createTextNode( ' ' + ( i18n.working || '' ) ) );
				}, 0 );
			}

			speak( i18n.working );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var result = document.getElementById( 'htldbc-result' );

		each( document.querySelectorAll( '[data-htldbc-select-form]' ), setupSelectForm );
		each( document.querySelectorAll( '[data-htldbc-confirm-form]' ), setupConfirm );
		each( document.querySelectorAll( '[data-htldbc-busy]' ), setupBusy );

		// A long scan continues by itself, one step per request.
		each( document.querySelectorAll( '[data-htldbc-autosubmit]' ), function ( form ) {
			window.setTimeout( function () {
				if ( 'function' === typeof form.requestSubmit ) {
					form.requestSubmit();
				} else {
					form.submit();
				}
			}, 400 );
		} );
		setupPreview();

		if ( result ) {
			result.focus( { preventScroll: true } );
		}
	} );
}() );
