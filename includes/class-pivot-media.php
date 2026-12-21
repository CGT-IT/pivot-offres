<?php
/**
 * Photos PIVOT introuvables.
 *
 * Une photo supprimée dans PIVOT peut rester liée à l'offre. Le service
 * d'images répond alors par une erreur 500 (« [EPI007] Error reading image »)
 * et la galerie de la fiche affiche un cadre vide ; un code de média inconnu,
 * lui, donne une icône générique d'image au lieu de la photo. Les visiteurs
 * comme les moteurs voyaient ces cadres vides (audit SEO, point 9.1.10 :
 * 40 pages, presque toutes des fiches).
 *
 * Deux niveaux :
 *
 * - dans le navigateur, assets/js/pivot-images.js retire toute image du
 *   plugin qui ne se charge pas (galerie, vignettes, bulle de carte), sur
 *   toutes les pages, cache de page compris ;
 * - sur le serveur, les photos d'une fiche affichée sont vérifiées en tâche
 *   de fond, une fois par photo et par mois. Une photo introuvable sort de
 *   la galerie, de l'image de partage et du JSON-LD, la vignette des listes
 *   prend la photo suivante, et la fiche est vidée du cache de page.
 *
 * @package Pivot_Offres
 */

defined( 'ABSPATH' ) || exit;

final class Pivot_Media {

	/** Groupe de cache des résultats de vérification. */
	const GROUP = 'media';

	/** Tâche planifiée qui vérifie les photos d'une fiche. */
	const HOOK = 'pivot_check_media';

	/** Photo trouvée : revérifiée au bout d'un mois. */
	const TTL_OK = 30 * DAY_IN_SECONDS;

	/** Photo introuvable : revérifiée au bout d'une semaine, au cas où elle serait rétablie. */
	const TTL_BROKEN = 7 * DAY_IN_SECONDS;

	/** Taille demandée pour la vérification : la plus légère des miniatures. */
	const THUMB = 'THB_MW';

	/** Photos vérifiées au plus par tâche : une fiche en a rarement plus. */
	const BATCH = 20;

	/** Code qui n'existe pas : sa réponse est l'icône générique de PIVOT. */
	const PROBE_CODE = 'ZZZ-00-0000-0000';

	/** @var Pivot_Media|null */
	private static $instance = null;

	/** @var array Codes à vérifier, relevés pendant la requête : code d'offre => codes de média. */
	private $pending = array();

	/**
	 * Instance unique.
	 *
	 * @return Pivot_Media
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( self::HOOK, array( __CLASS__, 'check' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'schedule' ) );
	}

	/**
	 * Une photo est-elle connue comme introuvable ?
	 *
	 * Ne fait aucun appel : seul le résultat d'une vérification passée compte.
	 * Une photo jamais vérifiée est réputée présente.
	 *
	 * @param string $code Code du média.
	 * @return bool
	 */
	public static function is_broken( $code ) {
		$code = (string) $code;

		return '' !== $code && 'broken' === Pivot_Cache::get( self::GROUP, $code );
	}

	/**
	 * Retire d'une liste de médias ceux qui sont connus comme introuvables, et
	 * met les autres en file de vérification.
	 *
	 * @param array  $media      Médias (code, …).
	 * @param string $offer_code Code de l'offre, pour vider sa fiche du cache de page.
	 * @param int    $type       Type de l'offre.
	 * @return array
	 */
	public static function usable( $media, $offer_code = '', $type = 0 ) {
		$out     = array();
		$unknown = array();

		foreach ( (array) $media as $item ) {
			$code = (string) pivot_get( $item, 'code', '' );

			if ( '' === $code ) {
				continue;
			}

			$status = Pivot_Cache::get( self::GROUP, $code );

			if ( 'broken' === $status ) {
				continue;
			}

			if ( null === $status ) {
				$unknown[] = $code;
			}

			$out[] = $item;
		}

		if ( $unknown && '' !== (string) $offer_code ) {
			self::instance()->queue( (string) $offer_code, (int) $type, $unknown );
		}

		return $out;
	}

	/**
	 * Met des photos en file de vérification.
	 *
	 * @param string $offer_code Code de l'offre.
	 * @param int    $type       Type de l'offre.
	 * @param array  $codes      Codes de média.
	 */
	public function queue( $offer_code, $type, $codes ) {
		if ( ! self::enabled() ) {
			return;
		}

		$key = $offer_code . '|' . (int) $type;

		$this->pending[ $key ] = array_values( array_unique( array_merge( isset( $this->pending[ $key ] ) ? $this->pending[ $key ] : array(), (array) $codes ) ) );
	}

	/**
	 * Planifie, en fin de requête, la vérification des photos relevées.
	 *
	 * En fin de requête et en tâche de fond : la page n'attend jamais le
	 * service d'images.
	 */
	public function schedule() {
		foreach ( $this->pending as $key => $codes ) {
			list( $offer_code, $type ) = explode( '|', $key );

			$codes = array_slice( $codes, 0, self::BATCH );
			$args  = array( $offer_code, (int) $type, $codes );

			if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
				wp_schedule_single_event( time() + 10, self::HOOK, $args );
			}
		}

		$this->pending = array();
	}

	/**
	 * Vérification active ?
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Permet de couper la vérification des photos sur le serveur.
		 *
		 * Le retrait des images en échec dans le navigateur reste actif.
		 *
		 * @param bool $enabled Vérifier.
		 */
		return (bool) apply_filters( 'pivot_check_media_enabled', true );
	}

	/**
	 * Tâche de fond : vérifie des photos et vide la fiche du cache de page si
	 * l'une d'elles est introuvable.
	 *
	 * @param string $offer_code Code de l'offre.
	 * @param int    $type       Type de l'offre.
	 * @param array  $codes      Codes de média.
	 */
	public static function check( $offer_code, $type, $codes ) {
		$broken = array();

		foreach ( array_slice( (array) $codes, 0, self::BATCH ) as $code ) {
			$code = (string) $code;

			// Déjà vérifiée entre-temps, par une autre fiche qui la partage.
			if ( '' === $code || null !== Pivot_Cache::get( self::GROUP, $code ) ) {
				continue;
			}

			$status = self::probe( $code );

			if ( null === $status ) {
				// Service injoignable : on n'en conclut rien, la prochaine
				// visite de la fiche reprogrammera la vérification.
				continue;
			}

			Pivot_Cache::set( self::GROUP, $code, $status, 'broken' === $status ? self::TTL_BROKEN : self::TTL_OK, false );

			if ( 'broken' === $status ) {
				$broken[] = $code;
			}
		}

		if ( ! $broken ) {
			return;
		}

		Pivot_Logger::info(
			sprintf( 'Offre %1$s : %2$d photo(s) introuvable(s) chez PIVOT, retirée(s) de la fiche (%3$s).', $offer_code, count( $broken ), implode( ', ', $broken ) ),
			array( 'service' => 'media', 'endpoint' => 'img/' . $broken[0] )
		);

		Pivot_Page_Cache::flush_offer( (string) $offer_code, (int) $type );
	}

	/**
	 * Interroge le service d'images.
	 *
	 * @param string $code Code du média.
	 * @return string|null ok, broken, ou null si le service n'a pas répondu.
	 */
	private static function probe( $code ) {
		$response = self::fetch( $code );

		if ( null === $response ) {
			return null;
		}

		if ( $response['code'] >= 500 || 404 === $response['code'] ) {
			return 'broken';
		}

		if ( 200 !== $response['code'] ) {
			return null;
		}

		// Un code inconnu de PIVOT répond 200 avec une icône générique.
		$placeholder = self::placeholder_hash();

		if ( null !== $placeholder && $placeholder === md5( $response['body'] ) ) {
			return 'broken';
		}

		return '' === $response['body'] ? 'broken' : 'ok';
	}

	/**
	 * Empreinte de l'icône générique que PIVOT sert pour un média inconnu.
	 *
	 * Relevée sur un code qui n'existe pas, à la même taille, plutôt que
	 * figée dans le code : elle suit PIVOT si l'icône change.
	 *
	 * @return string|null
	 */
	private static function placeholder_hash() {
		$key    = 'placeholder-' . self::THUMB;
		$cached = Pivot_Cache::get( self::GROUP, $key );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$response = self::fetch( self::PROBE_CODE );

		if ( null === $response || 200 !== $response['code'] || '' === $response['body'] ) {
			return null;
		}

		$hash = md5( $response['body'] );
		Pivot_Cache::set( self::GROUP, $key, $hash, self::TTL_OK );

		return $hash;
	}

	/**
	 * Télécharge une miniature.
	 *
	 * @param string $code Code du média.
	 * @return array|null code et body, null si le service n'a pas répondu.
	 */
	private static function fetch( $code ) {
		$response = wp_remote_get(
			pivot_image_url( $code, self::THUMB ),
			array(
				'timeout'             => 10,
				'redirection'         => 2,
				'limit_response_size' => 2 * MB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
		);
	}

	/**
	 * Charge le script qui retire les images en échec.
	 *
	 * Dans l'en-tête : il doit écouter avant que les images ne se chargent.
	 */
	public static function enqueue_script() {
		wp_enqueue_script( 'pivot-images', PIVOT_URL . 'assets/js/pivot-images.js', array(), PIVOT_VERSION, false );
	}
}
