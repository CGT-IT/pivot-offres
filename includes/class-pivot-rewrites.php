<?php
/**
 * Règles de réécriture et résolution des URL.
 *
 * Deux familles d'URL :
 *  - les pages de listing, à l'adresse choisie par l'administrateur, avec un
 *    chemin propre à chaque langue ;
 *  - les fiches détail : /details/CODEPIVOT&type=IDTYPE.
 *
 * Les anciennes adresses de fiche, sous le chemin d'une page de listing
 * (/agenda/CODEPIVOT&type=IDTYPE), sont redirigées vers /details/. Les autres
 * formes d'une même fiche (sans le type, ?type=, barre oblique finale, code en
 * minuscules) sont redirigées vers son adresse canonique.
 *
 * @package Pivot_Offres
 */

defined( 'ABSPATH' ) || exit;

class Pivot_Rewrites {

	/** @var Pivot_Rewrites|null */
	private static $instance = null;

	/** @var array|null Contexte de la requête courante. */
	private $context = null;

	/**
	 * @return Pivot_Rewrites
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_rules' ), 20 );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'parse_request', array( $this, 'parse_detail_request' ), 5 );
		add_action( 'wp', array( $this, 'resolve_context' ) );
		add_filter( 'redirect_canonical', array( $this, 'keep_detail_url' ) );
		add_action( 'template_redirect', array( $this, 'redirect_detail_variant' ), 1 );
		add_action( 'admin_init', array( $this, 'maybe_flush' ) );
	}

	/**
	 * Chemins à déclarer, toutes langues confondues.
	 *
	 * Un chemin non préfixé est enregistré pour chaque langue, plus une
	 * variante préfixée par le code de langue. Cette redondance rend le plugin
	 * indifférent au mode d'URL choisi par WPML ou Polylang.
	 *
	 * @return array
	 */
	private function routes() {
		$routes = array();
		$langs  = Pivot_I18n::languages();

		// Pages de listing.
		foreach ( Pivot_Listings::active() as $listing ) {
			$by_slug = array();

			foreach ( $langs as $lang ) {
				$slug = Pivot_Listings::slug( $listing, $lang );
				if ( $slug ) {
					$by_slug[ $slug ][] = $lang;
				}
			}

			foreach ( $by_slug as $slug => $slug_langs ) {
				$suffix = 1 === count( $slug_langs ) ? '&pivot_lang=' . $slug_langs[0] : '';

				$routes[] = array(
					'regex' => '^' . preg_quote( $slug, '#' ) . '/?$',
					'query' => 'index.php?pivot_listing=' . rawurlencode( $listing['id'] ) . $suffix,
				);

				$routes[] = array(
					'regex' => '^' . preg_quote( $slug, '#' ) . '/page/([0-9]{1,6})/?$',
					'query' => 'index.php?pivot_listing=' . rawurlencode( $listing['id'] ) . '&pivot_page=$matches[1]' . $suffix,
				);

				foreach ( $slug_langs as $lang ) {
					$routes[] = array(
						'regex' => '^' . $lang . '/' . preg_quote( $slug, '#' ) . '/?$',
						'query' => 'index.php?pivot_listing=' . rawurlencode( $listing['id'] ) . '&pivot_lang=' . $lang,
					);

					$routes[] = array(
						'regex' => '^' . $lang . '/' . preg_quote( $slug, '#' ) . '/page/([0-9]{1,6})/?$',
						'query' => 'index.php?pivot_listing=' . rawurlencode( $listing['id'] ) . '&pivot_page=$matches[1]&pivot_lang=' . $lang,
					);
				}
			}
		}

		// Fiches détail, avec et sans préfixe de langue. La forme avec &type=
		// ne passe pas par ces règles : voir parse_detail_request().
		$routes[] = array(
			'regex' => '^details/([^/&]+)/?$',
			'query' => 'index.php?pivot_detail=$matches[1]',
		);

		foreach ( $langs as $lang ) {
			$routes[] = array(
				'regex' => '^' . $lang . '/details/([^/&]+)/?$',
				'query' => 'index.php?pivot_detail=$matches[1]&pivot_lang=' . $lang,
			);
		}

		return $routes;
	}

	/**
	 * Déclare les règles auprès de WordPress.
	 */
	public function register_rules() {
		foreach ( $this->routes() as $route ) {
			add_rewrite_rule( $route['regex'], $route['query'], 'top' );
		}
	}

	/**
	 * Variables de requête reconnues.
	 *
	 * @param array $vars Variables existantes.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'pivot_listing';
		$vars[] = 'pivot_detail';
		$vars[] = 'pivot_page';
		$vars[] = 'pivot_lang';

		return $vars;
	}

	/**
	 * Intercepte /details/CODE&type=ID avant l'analyse standard.
	 *
	 * L'esperluette dans un chemin n'est pas une syntaxe d'URL valide : le
	 * segment arrive tel quel et doit être découpé à la main. Seul le code sert
	 * à retrouver l'offre ; le type qui le suit n'est pas lu.
	 *
	 * @param WP $wp Objet requête.
	 */
	public function parse_detail_request( $wp ) {
		$request = isset( $wp->request ) ? (string) $wp->request : '';

		if ( '' === $request ) {
			$uri     = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
			$request = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		}

		// Coupe court avant tout le reste. Ce filtre tourne sur chaque requête
		// publique du site, et la détection du préfixe de langue ci-dessous
		// interroge l'extension de traduction puis compile une expression
		// régulière — un travail inutile sur l'immense majorité des pages, qui
		// n'ont rien à voir avec les fiches. Le test porte sur la
		// présence du segment n'importe où, pour laisser passer /nl/details/…
		// dont le préfixe n'a pas encore été retiré.
		if ( false === stripos( $request, 'details/' ) ) {
			$this->redirect_legacy_detail( $request );
			return;
		}

		$lang = '';

		// Retire un éventuel préfixe de langue.
		if ( preg_match( '#^(' . implode( '|', Pivot_I18n::languages() ) . ')/(.*)$#i', $request, $prefix_match ) ) {
			$lang    = strtolower( $prefix_match[1] );
			$request = $prefix_match[2];
		}

		if ( 0 !== stripos( $request, 'details/' ) ) {
			return;
		}

		$rest = rawurldecode( substr( $request, strlen( 'details/' ) ) );
		$code = trim( (string) preg_split( '/[&?]/', $rest )[0], '/' );

		if ( ! pivot_is_code( $code ) ) {
			return;
		}

		$wp->query_vars['pivot_detail'] = strtoupper( $code );

		if ( $lang ) {
			$wp->query_vars['pivot_lang'] = $lang;
		}

		// Ce n'est pas une page WordPress : on neutralise l'analyse normale.
		unset( $wp->query_vars['error'], $wp->query_vars['pagename'], $wp->query_vars['name'] );
	}

	/**
	 * Redirige une ancienne adresse de fiche vers /details/, en 301.
	 *
	 * L'ancien plugin servait aussi les fiches sous le chemin de chaque page
	 * de listing : /agenda/CODE&type=9, /nl/hebergements/CODE&type=2,
	 * /les-produits/les-cuisiner/CODE&type=262. Ces adresses restent dans les
	 * textes, les favoris et les moteurs de recherche.
	 *
	 * N'importe quel chemin est accepté, pas seulement ceux des pages de
	 * listing actuelles : une page renommée ou non reprise garde ses anciennes
	 * adresses. La signature CODE&type=N, elle, n'appartient qu'aux fiches de
	 * l'ancien plugin. Un code inconnu de PIVOT finit en 404 sur /details/.
	 *
	 * @param string $request Chemin demandé, sans barres obliques autour.
	 */
	private function redirect_legacy_detail( $request ) {
		if ( false === strpos( $request, '&type=' ) || ! pivot_settings( 'legacy_redirect', 1 ) ) {
			return;
		}

		$pattern = '#^(?:(' . implode( '|', Pivot_I18n::languages() ) . ')/)?.+/([^/&]+)&type=([0-9]+)/?$#i';

		if ( ! preg_match( $pattern, rawurldecode( $request ), $match ) || ! pivot_is_code( $match[2] ) ) {
			return;
		}

		$lang = $match[1] ? strtolower( $match[1] ) : Pivot_I18n::current();

		if ( wp_safe_redirect( self::detail_url( $match[2], (int) $match[3], $lang ), 301, 'PIVOT Offres' ) ) {
			exit;
		}
	}

	/**
	 * Détermine ce que la requête courante doit afficher.
	 */
	public function resolve_context() {
		if ( is_admin() ) {
			return;
		}

		$lang = Pivot_I18n::code( get_query_var( 'pivot_lang' ) );

		if ( $lang ) {
			Pivot_I18n::set_current( $lang );
		}

		$detail = get_query_var( 'pivot_detail' );

		if ( $detail ) {
			$this->context = array(
				'kind' => 'detail',
				'code' => strtoupper( $detail ),
				'lang' => Pivot_I18n::current(),
			);
			return;
		}

		$listing_id = get_query_var( 'pivot_listing' );

		if ( ! $listing_id ) {
			return;
		}

		$listing = Pivot_Listings::get( $listing_id );

		if ( $listing && ! empty( $listing['active'] ) ) {
			$this->context = array(
				'kind'    => 'listing',
				'listing' => $listing,
				'page'    => max( 1, (int) get_query_var( 'pivot_page' ) ),
				'lang'    => Pivot_I18n::current(),
			);
		}
	}

	/**
	 * Écarte la redirection de WordPress sur les fiches.
	 *
	 * WordPress ajouterait une barre oblique finale, en 301 :
	 * /details/CODE&type=ID deviendrait /details/CODE&type=ID/. Les fiches
	 * sont redirigées par redirect_detail_variant(), vers leur adresse
	 * canonique.
	 *
	 * @param string|false $redirect_url Redirection calculée par WordPress.
	 * @return string|false
	 */
	public function keep_detail_url( $redirect_url ) {
		if ( $this->context && 'detail' === $this->context['kind'] ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Redirige en 301 une fiche demandée sous une autre forme que son adresse
	 * canonique.
	 *
	 * Une même fiche répondait sous plusieurs adresses : sans le type, le type
	 * en chaîne de requête (?type=), avec une barre oblique finale, le code en
	 * minuscules. La balise canonique ne suffisait pas : Google retenait
	 * souvent une autre forme que celle déclarée. Chaque forme renvoie
	 * désormais vers /details/CODE&type=ID.
	 *
	 * La redirection ne change jamais la langue. Elle n'a pas lieu :
	 *  - quand le plugin ne sait pas donner à la langue en cours une adresse
	 *    distincte de celle de la langue par défaut (Weglot, extension non
	 *    reconnue sans le filtre pivot_language_url) : elle enverrait le
	 *    visiteur vers l'autre langue ;
	 *  - quand le début de l'adresse demandée, avant details/, ne correspond
	 *    pas à celui de l'adresse canonique : il appartient à l'extension de
	 *    traduction, qui a pu réécrire l'adresse reçue. Rediriger risquerait
	 *    une boucle.
	 * La fiche est alors servie telle quelle, avec sa balise canonique.
	 */
	public function redirect_detail_variant() {
		if ( ! $this->context || 'detail' !== $this->context['kind'] ) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}

		// Offre inconnue : la 404 est servie à l'adresse demandée.
		$offer = Pivot_Templates::instance()->current_offer();

		if ( ! $offer ) {
			return;
		}

		$lang      = Pivot_I18n::current();
		$default   = Pivot_I18n::default_lang();
		$code      = (string) pivot_get( $offer, 'code', $this->context['code'] );
		$type      = (int) pivot_get( $offer, 'type', 0 );
		$canonical = self::detail_url( $code, $type, $lang );

		if ( $lang !== $default && self::detail_url( $code, $type, $default ) === $canonical ) {
			return;
		}

		$requested = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$target    = self::variant_target( $requested, $canonical );

		/**
		 * Adresse vers laquelle rediriger une fiche demandée sous une autre forme.
		 *
		 * @param string $target    Adresse canonique, suivie des paramètres de la
		 *                          demande (utm_source…). Chaîne vide : la fiche
		 *                          est servie telle quelle.
		 * @param string $requested Chemin et chaîne de requête demandés.
		 * @param array  $offer     Offre.
		 */
		$target = (string) apply_filters( 'pivot_detail_redirect', $target, $requested, $offer );

		// Jamais de repli vers l'administration, comme le ferait
		// wp_safe_redirect() pour un domaine qu'il ne connaît pas.
		$target = '' === $target ? '' : wp_validate_redirect( $target, '' );

		if ( '' !== $target && wp_redirect( $target, 301, 'PIVOT Offres' ) ) {
			exit;
		}
	}

	/**
	 * Adresse vers laquelle rediriger une demande de fiche.
	 *
	 * Compare la fin du chemin demandé, à partir de /details/, à celle de
	 * l'adresse canonique, et cherche un paramètre type dans la chaîne de
	 * requête. Les autres paramètres de la demande sont reportés sur
	 * l'adresse canonique.
	 *
	 * @param string $requested Chemin et chaîne de requête demandés (REQUEST_URI).
	 * @param string $canonical Adresse canonique complète de la fiche.
	 * @return string Adresse de destination, chaîne vide si la demande est
	 *                déjà canonique ou si l'on ne peut pas en juger.
	 */
	public static function variant_target( $requested, $canonical ) {
		$marker = '/details/';
		$parts  = explode( '?', (string) $requested, 2 );
		$path   = $parts[0];
		$query  = isset( $parts[1] ) ? $parts[1] : '';

		$canonical_parts = explode( '?', (string) $canonical, 2 );
		$canonical_path  = (string) wp_parse_url( $canonical_parts[0], PHP_URL_PATH );
		$canonical_query = isset( $canonical_parts[1] ) ? $canonical_parts[1] : '';

		$at           = strripos( $path, $marker );
		$canonical_at = strripos( $canonical_path, $marker );

		if ( false === $at || false === $canonical_at ) {
			return '';
		}

		// Domaine et préfixe de langue : l'affaire de l'extension de traduction.
		$prefix           = rawurldecode( substr( $path, 0, $at ) );
		$canonical_prefix = rawurldecode( substr( $canonical_path, 0, $canonical_at ) );

		if ( 0 !== strcasecmp( $prefix, $canonical_prefix ) ) {
			return '';
		}

		// Comparaison après décodage : une esperluette transmise en %26 ne
		// relance pas la redirection.
		$same_path = rawurldecode( substr( $path, $at ) ) === rawurldecode( substr( $canonical_path, $canonical_at ) );

		$canonical_keys = array();

		foreach ( explode( '&', $canonical_query ) as $pair ) {
			if ( '' !== $pair ) {
				$canonical_keys[] = strtolower( rawurldecode( explode( '=', $pair, 2 )[0] ) );
			}
		}

		$kept    = array();
		$type_in = false;

		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}

			$key = strtolower( rawurldecode( explode( '=', $pair, 2 )[0] ) );

			if ( 'type' === $key ) {
				$type_in = true;
				continue;
			}

			// Déjà porté par l'adresse canonique : ?lang=nl.
			if ( in_array( $key, $canonical_keys, true ) ) {
				continue;
			}

			$kept[] = $pair;
		}

		if ( $same_path && ! $type_in ) {
			return '';
		}

		if ( ! $kept ) {
			return $canonical;
		}

		return $canonical . ( '' === $canonical_query ? '?' : '&' ) . implode( '&', $kept );
	}

	/**
	 * Contexte courant, null hors des pages du plugin.
	 *
	 * @return array|null
	 */
	public function context() {
		return $this->context;
	}

	/**
	 * URL d'une fiche détail : /details/CODE&type=ID.
	 *
	 * @param string      $code Code PIVOT.
	 * @param int         $type Type d'offre ; omis de l'URL s'il est inconnu.
	 * @param string|null $lang Langue.
	 * @return string
	 */
	public static function detail_url( $code, $type = 0, $lang = null ) {
		$lang = $lang ? $lang : Pivot_I18n::current();
		$code = strtoupper( trim( (string) $code ) );
		$url  = Pivot_I18n::url( 'details/' . rawurlencode( $code ), $lang );

		// Le type se colle au code, sans barre oblique finale. Une chaîne de
		// requête ajoutée par l'extension de traduction (?lang=nl) reste après.
		$parts = explode( '?', $url, 2 );
		$url   = untrailingslashit( $parts[0] ) . ( $type ? '&type=' . (int) $type : '' );

		return isset( $parts[1] ) ? $url . '?' . $parts[1] : $url;
	}

	/**
	 * Demande un rafraîchissement des permaliens.
	 */
	public function schedule_flush() {
		update_option( 'pivot_flush_rewrites', 1, false );
	}

	/**
	 * Applique le rafraîchissement demandé.
	 */
	public function maybe_flush() {
		if ( ! get_option( 'pivot_flush_rewrites' ) ) {
			return;
		}

		delete_option( 'pivot_flush_rewrites' );
		$this->register_rules();
		flush_rewrite_rules( false );
	}
}
