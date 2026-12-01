<?php
/**
 * Boutons de la barre d'administration sur les pages publiques.
 *
 * Fiche détail : « Rafraîchir l'offre » retire l'offre du cache et recharge la
 * page, qui la redemande à PIVOT. C'est le recours quand une modification faite
 * dans PIVOT n'est pas encore visible : traduction ajoutée, photo remplacée,
 * offre modifiée depuis la dernière mise à jour de nuit.
 *
 * Page de listing : « Reconstruire l'index » refait l'index de la page, comme
 * le bouton de l'écran d'édition, sans quitter la page. Les vignettes en
 * viennent : c'est le recours quand une offre manque à la liste, y est en trop
 * ou y montre une vignette ancienne. Avec JavaScript, la reconstruction se fait
 * par lots, avec sa progression dans le bouton, puis la page se recharge ; sans
 * lui, le lien fait un premier lot et la suite part en tâche de fond.
 *
 * Dans les deux cas, l'index actuel reste servi aux visiteurs jusqu'à ce que
 * le nouveau le remplace.
 *
 * @package Pivot_Offres
 */

defined( 'ABSPATH' ) || exit;

class Pivot_Admin_Bar {

	const ARG         = 'pivot_refresh';
	const ARG_REBUILD = 'pivot_rebuild';

	/** @var Pivot_Admin_Bar|null */
	private static $instance = null;

	/**
	 * @return Pivot_Admin_Bar
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Après resolve_context (priorité 10), avant que Pivot_Templates::prepare()
		// (priorité 20) ne charge l'offre depuis le cache qu'on va vider.
		add_action( 'wp', array( $this, 'maybe_refresh' ), 15 );
		add_action( 'wp', array( $this, 'maybe_rebuild' ), 15 );
		add_action( 'admin_bar_menu', array( $this, 'node' ), 80 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Code de l'offre affichée, si la page est une fiche détail.
	 *
	 * @return string
	 */
	private static function current_code() {
		$context = Pivot_Rewrites::instance()->context();

		return $context && 'detail' === $context['kind'] ? (string) $context['code'] : '';
	}

	/**
	 * Configuration de la page de listing affichée, s'il s'agit d'une page de
	 * listing et que l'utilisateur peut la reconstruire.
	 *
	 * @return array|null
	 */
	private static function current_listing() {
		$context = Pivot_Rewrites::instance()->context();

		if ( ! $context || 'listing' !== $context['kind'] || ! current_user_can( pivot_listing_capability() ) ) {
			return null;
		}

		return $context['listing'];
	}

	/**
	 * Une reconstruction de l'index est-elle en cours pour cette page ?
	 *
	 * @param string $listing_id Identifiant.
	 * @return bool
	 */
	private static function is_running( $listing_id ) {
		$state = Pivot_Index_Builder::progress( $listing_id );

		return is_array( $state ) && ! empty( $state['token'] ) && empty( $state['done'] );
	}

	/**
	 * Adresse complète de la page en cours.
	 *
	 * Complète et non relative : add_query_arg() lirait un chemin sans « ? »
	 * mais avec « = », comme /details/CODE&type=8, comme une chaîne de requête.
	 *
	 * @return string
	 */
	private static function current_url() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = wp_parse_url( home_url() );
		$host = $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		return set_url_scheme( 'http://' . $host . $uri );
	}

	/**
	 * Retire l'offre du cache, puis recharge la fiche sans le paramètre.
	 */
	public function maybe_refresh() {
		if ( ! isset( $_GET[ self::ARG ] ) ) {
			return;
		}

		$code = self::current_code();

		if ( ! $code || ! current_user_can( pivot_listing_capability() ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) );

		if ( ! wp_verify_nonce( $nonce, 'pivot_refresh_offer_' . $code ) ) {
			return;
		}

		// Le type d'offre fait partie de l'adresse des fiches : lu avant d'oublier
		// l'offre, pour retrouver la fiche dans chaque langue.
		$cached = Pivot_Repository::get_offer( $code, array( 'cached_only' => true ) );
		$type   = is_wp_error( $cached ) ? 0 : (int) pivot_get( $cached, 'type', 0 );

		Pivot_Repository::forget_offer( $code );

		$url = remove_query_arg( self::ARG, self::current_url() );

		Pivot_Logger::info(
			sprintf( 'Offre %s retirée du cache depuis la barre d\'administration.', $code ),
			array( 'service' => 'offer', 'endpoint' => 'offer/' . $code, 'cache_status' => 'purge' )
		);

		/**
		 * Une offre vient d'être retirée du cache à la demande.
		 *
		 * Pivot_Page_Cache y vide la fiche du cache de W3 Total Cache ; un
		 * autre cache de page s'y branche de la même façon.
		 *
		 * @param string $code Code PIVOT.
		 * @param string $url  Adresse de la fiche, dans la langue en cours.
		 * @param int    $type Type d'offre, 0 s'il n'est pas connu.
		 */
		do_action( 'pivot_offer_refreshed', $code, $url, $type );

		nocache_headers();
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Lien sans JavaScript : reconstruit l'index de la page de listing dans
	 * un premier lot, laisse la suite à la tâche de fond, puis recharge la page.
	 */
	public function maybe_rebuild() {
		if ( ! isset( $_GET[ self::ARG_REBUILD ] ) ) {
			return;
		}

		$listing = self::current_listing();

		if ( ! $listing ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET[ self::ARG_REBUILD ] ) );

		if ( ! wp_verify_nonce( $nonce, 'pivot_rebuild_listing_' . $listing['id'] ) ) {
			return;
		}

		Pivot_Logger::info(
			sprintf( 'Reconstruction de l\'index de « %s » demandée depuis la barre d\'administration.', $listing['id'] ),
			array( 'service' => 'index', 'cache_status' => 'rebuild', 'context' => array( 'listing' => $listing['id'] ) )
		);

		// Pas de reconstruction neuve par-dessus une autre déjà en cours :
		// Pivot_Index_Builder::run() la poursuit.
		if ( ! self::is_running( $listing['id'] ) ) {
			Pivot_Index_Builder::restart( $listing['id'] );
		}

		// Le résultat n'est pas affiché : la barre montre, au rechargement, si
		// la reconstruction se poursuit ; une erreur est au journal.
		Pivot_Index_Builder::run( $listing['id'], 20 );

		nocache_headers();
		wp_safe_redirect( remove_query_arg( self::ARG_REBUILD, self::current_url() ) );
		exit;
	}

	/**
	 * Ajoute le bouton de la page en cours à la barre d'administration.
	 *
	 * @param WP_Admin_Bar $bar Barre d'administration.
	 */
	public function node( $bar ) {
		$listing = self::current_listing();

		if ( $listing ) {
			$this->listing_node( $bar, $listing );
			return;
		}

		$code = self::current_code();

		if ( ! $code || ! current_user_can( pivot_listing_capability() ) ) {
			return;
		}

		$cached = Pivot_Repository::offer_cached_at( $code );

		$bar->add_node(
			array(
				'id'    => 'pivot-refresh-offer',
				'title' => '<span class="ab-icon dashicons dashicons-update" aria-hidden="true" style="top:2px"></span><span class="ab-label">' . esc_html__( 'Rafraîchir l\'offre', 'pivot-offres' ) . '</span>',
				'href'  => add_query_arg( self::ARG, wp_create_nonce( 'pivot_refresh_offer_' . $code ), self::current_url() ),
				'meta'  => array(
					'title' => $cached
						? sprintf(
							/* translators: 1 : code de l'offre, 2 : durée écoulée (« 3 heures »). */
							__( 'Redemander l\'offre %1$s à PIVOT. Version en cache depuis %2$s.', 'pivot-offres' ),
							$code,
							human_time_diff( $cached )
						)
						/* translators: %s : code de l'offre. */
						: sprintf( __( 'Redemander l\'offre %s à PIVOT.', 'pivot-offres' ), $code ),
				),
			)
		);
	}

	/**
	 * Bouton « Reconstruire l'index » d'une page de listing.
	 *
	 * @param WP_Admin_Bar $bar     Barre d'administration.
	 * @param array        $listing Configuration.
	 */
	private function listing_node( $bar, $listing ) {
		$state   = Pivot_Index_Builder::progress( $listing['id'] );
		$running = self::is_running( $listing['id'] );

		if ( $running ) {
			$tip = sprintf(
				/* translators: 1 : offres traitées, 2 : total. */
				__( 'Reconstruction en cours en arrière-plan : %1$d offres traitées sur %2$d. Cliquez pour la poursuivre ici.', 'pivot-offres' ),
				(int) pivot_get( $state, 'processed', 0 ),
				(int) pivot_get( $state, 'total', 0 )
			);
		} elseif ( ! empty( $listing['index_built'] ) ) {
			$tip = sprintf(
				/* translators: 1 : nombre d'offres, 2 : durée écoulée (« 3 heures »). */
				__( 'Redemander à PIVOT les offres de cette page. Index actuel : %1$d offres, construit il y a %2$s.', 'pivot-offres' ),
				(int) pivot_get( $listing, 'index_count', 0 ),
				human_time_diff( (int) $listing['index_built'] )
			);
		} else {
			$tip = __( 'Redemander à PIVOT les offres de cette page.', 'pivot-offres' );
		}

		$bar->add_node(
			array(
				'id'    => 'pivot-rebuild-index',
				'title' => '<span class="ab-icon dashicons dashicons-update" aria-hidden="true" style="top:2px"></span><span class="ab-label">'
					. esc_html( $running ? __( 'Reconstruction en cours…', 'pivot-offres' ) : __( 'Reconstruire l\'index', 'pivot-offres' ) )
					. '</span>',
				'href'  => add_query_arg( self::ARG_REBUILD, wp_create_nonce( 'pivot_rebuild_listing_' . $listing['id'] ), self::current_url() ),
				'meta'  => array( 'title' => $tip ),
			)
		);
	}

	/**
	 * Script du bouton de reconstruction, sur une page de listing seulement.
	 */
	public function enqueue() {
		if ( ! is_admin_bar_showing() ) {
			return;
		}

		$listing = self::current_listing();

		if ( ! $listing ) {
			return;
		}

		wp_enqueue_script( 'pivot-admin-bar', PIVOT_URL . 'assets/js/pivot-admin-bar.js', array(), PIVOT_VERSION, true );

		wp_localize_script(
			'pivot-admin-bar',
			'pivotAdminBar',
			array(
				'buildUrl' => rest_url( Pivot_Rest::NAMESPACE_V1 . '/build/' . $listing['id'] ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				// Une reconstruction déjà en cours est poursuivie, pas recommencée.
				'running'  => self::is_running( $listing['id'] ) ? 1 : 0,
				// Les libellés de l'écran d'édition, déjà traduits.
				'i18n'     => array(
					'building' => __( 'Reconstruction en cours…', 'pivot-offres' ),
					'progress' => __( '%1$d offres traitées sur %2$d', 'pivot-offres' ),
					/* translators: %d: nombre d'offres. */
					'done'     => __( 'Index reconstruit : %d offres.', 'pivot-offres' ),
					'failed'   => __( 'La reconstruction a échoué.', 'pivot-offres' ),
				),
			)
		);

		wp_add_inline_style(
			'admin-bar',
			'@keyframes pivot-ab-spin{to{transform:rotate(360deg)}}'
			. '#wpadminbar #wp-admin-bar-pivot-rebuild-index.is-busy .ab-icon:before{display:inline-block;animation:pivot-ab-spin 1.2s linear infinite}'
			. '#wpadminbar #wp-admin-bar-pivot-rebuild-index.is-busy > .ab-item{cursor:progress}'
		);
	}
}
