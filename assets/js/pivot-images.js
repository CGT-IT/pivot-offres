/**
 * Retire les photos PIVOT qui ne se chargent pas.
 *
 * Une photo supprimée dans PIVOT peut rester liée à l'offre : le service
 * d'images répond par une erreur, et le navigateur affichait un cadre vide.
 * Le serveur retire ces photos dès qu'il les sait introuvables
 * (Pivot_Media), mais seulement après une vérification en tâche de fond ;
 * d'ici là, et derrière un cache de page, c'est ce script qui les retire.
 *
 * L'événement error ne remonte pas dans le document : il est écouté en
 * phase de capture, dès l'en-tête de la page. Les images déjà en échec
 * avant que le script ne s'exécute sont relevées au chargement.
 */
( function () {
	'use strict';

	// Les images du plugin, et ce qu'il faut retirer avec chacune.
	var SELECTOR = '.pivot-gallery-item img, .pivot-card-media img, .pivot-map-popup-media img';

	function galleryItem( figure ) {
		var gallery = figure.parentNode;
		var wasPrimary = figure.classList.contains( 'is-primary' );

		figure.parentNode.removeChild( figure );

		if ( ! gallery ) {
			return;
		}

		var next = gallery.querySelector( '.pivot-gallery-item' );

		if ( ! next ) {
			gallery.parentNode && gallery.parentNode.removeChild( gallery );
			return;
		}

		// La première photo restante prend la grande place, en grande taille.
		if ( wasPrimary ) {
			next.classList.add( 'is-primary' );

			var nextImg = next.querySelector( 'img' );

			if ( nextImg && nextImg.src.indexOf( ';thumb=THB_MW' ) !== -1 ) {
				nextImg.src = nextImg.src.replace( ';thumb=THB_MW', ';thumb=THB_LW' );
				nextImg.setAttribute( 'width', '480' );
				nextImg.setAttribute( 'height', '270' );
			}

			nextImg && nextImg.setAttribute( 'loading', 'eager' );
		}
	}

	function cardMedia( media ) {
		var card = media.parentNode;
		var body = card ? card.querySelector( '.pivot-card-body' ) : null;

		// Les pastilles de fermeture vivent dans le cadre de la photo : elles
		// passent en tête du corps, comme sur une vignette sans photo.
		if ( body ) {
			var badges = media.querySelectorAll( ':scope > :not(a)' );

			for ( var i = badges.length - 1; i >= 0; i-- ) {
				body.insertBefore( badges[ i ], body.firstChild );
			}
		}

		media.parentNode && media.parentNode.removeChild( media );
	}

	function drop( img ) {
		if ( ! img || ! img.matches || ! img.matches( SELECTOR ) || ! img.isConnected ) {
			return;
		}

		var figure = img.closest( '.pivot-gallery-item' );

		if ( figure ) {
			galleryItem( figure );
			return;
		}

		var media = img.closest( '.pivot-card-media' );

		if ( media ) {
			cardMedia( media );
			return;
		}

		var popup = img.closest( '.pivot-map-popup-media' );

		if ( popup && popup.parentNode ) {
			popup.parentNode.removeChild( popup );
		}
	}

	document.addEventListener( 'error', function ( event ) {
		drop( event.target );
	}, true );

	function sweep() {
		var images = document.querySelectorAll( SELECTOR );

		for ( var i = 0; i < images.length; i++ ) {
			// Filet de sécurité : une image déjà terminée sans pixel a échoué
			// avant que l'écouteur ne soit en place.
			if ( images[ i ].complete && images[ i ].currentSrc && 0 === images[ i ].naturalWidth ) {
				drop( images[ i ] );
			}
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', sweep );
	} else {
		sweep();
	}
}() );
