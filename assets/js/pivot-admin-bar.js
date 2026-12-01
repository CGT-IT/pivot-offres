/**
 * Bouton « Reconstruire l'index » de la barre d'administration, sur une page
 * de listing.
 *
 * Enchaîne les lots de la route REST pivot/v1/build, comme l'écran d'édition,
 * en montrant la progression dans le bouton, puis recharge la page. L'index
 * actuel reste servi aux visiteurs pendant ce temps (paramètre « keep »).
 *
 * Sans ce script, le lien du bouton fait le travail côté serveur
 * (Pivot_Admin_Bar::maybe_rebuild).
 */
( function () {
	'use strict';

	var settings = window.pivotAdminBar;

	// Une tâche planifiée peut tenir la page quelques secondes : on attend.
	var LOCK_DELAY = 3000;
	var LOCK_TRIES = 20;

	if ( ! settings || ! window.fetch ) {
		return;
	}

	function format( text, values ) {
		return values.reduce( function ( out, value, i ) {
			return out.replace( '%' + ( i + 1 ) + '$d', value ).replace( '%d', value );
		}, text );
	}

	function init() {
		var node = document.getElementById( 'wp-admin-bar-pivot-rebuild-index' );
		var link = node && node.querySelector( '.ab-item' );
		var label = node && node.querySelector( '.ab-label' );
		var busy = false;

		if ( ! link ) {
			return;
		}

		function say( text ) {
			if ( label ) {
				label.textContent = text;
			}
		}

		function fail( message ) {
			busy = false;
			node.classList.remove( 'is-busy' );
			say( settings.i18n.failed );

			if ( message ) {
				link.title = message;
			}
		}

		function step( restart, tries ) {
			window
				.fetch( settings.buildUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': settings.nonce
					},
					body: JSON.stringify( { restart: restart, keep: true } )
				} )
				.then( function ( response ) {
					return response.json().then(
						function ( data ) {
							return { status: response.status, data: data };
						},
						function () {
							return { status: response.status, data: {} };
						}
					);
				} )
				.then( function ( result ) {
					var data = result.data || {};

					if ( 409 === result.status && tries < LOCK_TRIES ) {
						// Reprise de l'état laissé par la tâche planifiée, sans recommencer.
						window.setTimeout( function () {
							step( false, tries + 1 );
						}, LOCK_DELAY );
						return;
					}

					if ( result.status < 200 || result.status >= 300 ) {
						fail( data.message || 'HTTP ' + result.status );
						return;
					}

					if ( ! data.done ) {
						say( format( settings.i18n.progress, [ data.processed, data.total || data.processed ] ) );
						step( false, 0 );
						return;
					}

					say( format( settings.i18n.done, [ data.processed ] ) );

					window.setTimeout( function () {
						window.location.reload();
					}, 600 );
				} )
				.catch( function ( error ) {
					fail( error && error.message );
				} );
		}

		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();

			if ( busy ) {
				return;
			}

			busy = true;
			node.classList.add( 'is-busy' );
			say( settings.i18n.building );

			step( ! settings.running, 0 );

			// Un second clic après un échec repart de zéro.
			settings.running = 0;
		} );
	}

	// La barre d'administration s'imprime en fin de wp_footer (priorité 1000),
	// après les scripts de pied de page : on attend qu'elle soit là.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
