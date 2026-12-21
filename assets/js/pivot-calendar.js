/**
 * Menu « Ajouter à mon agenda » (Pivot_Calendar::button()).
 *
 * Le menu est un <details> : il s'ouvre et se ferme sans ce script. Celui-ci
 * ne fait que le refermer quand le visiteur clique ailleurs, appuie sur Échap
 * ou a choisi son agenda, et n'en laisse qu'un ouvert à la fois. Les écoutes
 * sont posées sur le document : elles valent aussi pour les vignettes que
 * pivot-listing.js dessine après coup.
 */
( function () {
	'use strict';

	function openMenus() {
		return document.querySelectorAll( 'details.pivot-calendar[open]' );
	}

	function closeAll( except ) {
		Array.prototype.forEach.call( openMenus(), function ( menu ) {
			if ( menu !== except ) {
				menu.removeAttribute( 'open' );
			}
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var menu   = target && target.closest ? target.closest( 'details.pivot-calendar' ) : null;

		closeAll( menu );

		// Un choix fait : le menu se referme, le lien suit son cours.
		if ( menu && target.closest( '.pivot-calendar-menu a' ) ) {
			window.setTimeout( function () {
				menu.removeAttribute( 'open' );
			}, 0 );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' !== event.key ) {
			return;
		}

		Array.prototype.forEach.call( openMenus(), function ( menu ) {
			var hadFocus = menu.contains( document.activeElement );

			menu.removeAttribute( 'open' );

			if ( hadFocus ) {
				menu.querySelector( 'summary' ).focus();
			}
		} );
	} );
}() );
