<?php
/**
 * « Ajouter à mon agenda » : fichier .ics, Google Agenda, Outlook.com.
 *
 * Un seul point d'entrée, qui ne prend que le code de l'offre :
 *
 *     /?pivot_calendar=CODE&pivot_to=ics|google|outlook&pivot_lang=fr
 *
 *  - ics : le fichier iCalendar, une entrée par période à venir ;
 *  - google, outlook : redirection vers le formulaire de création
 *    d'événement du service, prérempli avec la période en cours ou la
 *    prochaine.
 *
 * L'agenda d'une page de listing a son propre point d'entrée, en POST :
 *
 *     /?pivot_calendar_listing=ID&pivot_lang=fr   (champ codes facultatif)
 *
 * Ses entrées sont préparées à la publication de l'index, à partir des
 * fiches neutres (clé ev) : l'export ne rappelle pas PIVOT.
 *
 * Une vignette n'a donc besoin que du code pour porter le bouton : il
 * fonctionne dans le HTML figé des index comme dans les vignettes que le
 * navigateur dessine, sans rien ajouter à l'index. Une chaîne de requête
 * plutôt qu'une règle de réécriture : rien à rafraîchir dans les permaliens,
 * et le préfixe de langue de l'extension de traduction n'y joue aucun rôle.
 *
 * @package Pivot_Offres
 */

defined( 'ABSPATH' ) || exit;

class Pivot_Calendar {

	/** Variable de requête qui porte le code de l'offre. */
	const QUERY_VAR = 'pivot_calendar';

	/** Variable de requête qui porte la destination. */
	const TARGET_VAR = 'pivot_to';

	/** Destinations reconnues. */
	const TARGETS = array( 'ics', 'google', 'outlook' );

	/** Icône par défaut des boutons : un calendrier, en SVG. */
	const ICON = '<svg class="pivot-calendar-icon" aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M12 14v5M9.5 16.5h5"/></svg>';

	/** Variable de requête qui porte l'identifiant d'une page de listing. */
	const LISTING_VAR = 'pivot_calendar_listing';

	/** Groupe du cache privé où sont rangés les agendas des pages. */
	const CACHE_GROUP = 'calendar';

	/** Nombre d'entrées au plus par événement. */
	const MAX_EVENTS = 50;

	/** Nombre d'entrées au plus dans l'agenda d'une page. */
	const MAX_LISTING_EVENTS = 2000;

	/** Champs de l'objet date gardés dans la fiche neutre, tels que PIVOT les écrit. */
	const RAW_FIELDS = array( 'datedeb', 'datefin', 'daterange', 'houv1', 'hferm1', 'houv2', 'hferm2', 'detailouv' );

	/** Durée donnée à un événement dont seule l'heure de début est connue. */
	const DEFAULT_DURATION = HOUR_IN_SECONDS;

	/** @var Pivot_Calendar|null */
	private static $instance = null;

	/**
	 * @return Pivot_Calendar
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		// Après Pivot_Rewrites::parse_detail_request (5) : la requête est
		// servie ici, sans requête principale ni gabarit.
		add_action( 'parse_request', array( $this, 'serve' ), 6 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Variables de requête reconnues.
	 *
	 * @param array $vars Variables existantes.
	 * @return array
	 */
	public function register_query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::TARGET_VAR;
		$vars[] = self::LISTING_VAR;

		return $vars;
	}

	/**
	 * Déclare le script du menu, chargé par button() quand il sert.
	 */
	public function register_assets() {
		wp_register_script( 'pivot-calendar', PIVOT_URL . 'assets/js/pivot-calendar.js', array(), PIVOT_VERSION, true );
	}

	/* ------------------------------------------------------------ bouton */

	/**
	 * Adresse du point d'entrée.
	 *
	 * @param string      $code Code PIVOT.
	 * @param string      $to   ics, google ou outlook.
	 * @param string|null $lang Langue ; par défaut celle de la page.
	 * @return string
	 */
	public static function url( $code, $to = 'ics', $lang = null ) {
		$lang = $lang ? Pivot_I18n::code( $lang ) : Pivot_I18n::current();

		return add_query_arg(
			array(
				self::QUERY_VAR  => rawurlencode( strtoupper( trim( (string) $code ) ) ),
				self::TARGET_VAR => in_array( $to, self::TARGETS, true ) ? $to : 'ics',
				'pivot_lang'     => $lang,
			),
			home_url( '/' )
		);
	}

	/**
	 * Bouton « Ajouter à mon agenda » et son menu.
	 *
	 * Un <details> : il s'ouvre au clic comme au clavier, sans script, ce qui
	 * lui permet de vivre dans le HTML figé d'un index. Le script du menu, s'il
	 * est chargé, ne fait que le refermer (clic ailleurs, Échap, choix fait).
	 *
	 * Le bouton ne vérifie pas que l'offre a des dates : c'est au gabarit de ne
	 * le poser que sur un événement (voir has_dates()).
	 *
	 * @param string $code Code PIVOT.
	 * @param array  $args {
	 *     @type string       $lang  Langue ; par défaut celle de la page.
	 *     @type string       $class Classes ajoutées au bouton (summary), pour
	 *                               prendre l'allure des boutons du thème.
	 *     @type string       $label Libellé du bouton.
	 *     @type string       $name  Nom de l'offre, lu par les lecteurs d'écran
	 *                               à la suite du libellé.
	 *     @type string|false $icon  HTML de l'icône ; false pour ne pas en
	 *                               mettre. Par défaut, un calendrier en SVG.
	 * }
	 * @return string Vide si le code n'est pas un code PIVOT.
	 */
	public static function button( $code, $args = array() ) {
		$code = strtoupper( trim( (string) $code ) );

		if ( ! pivot_is_code( $code ) ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'lang'  => null,
				'class' => 'pivot-button pivot-button-ghost',
				'label' => __( 'Ajouter à mon agenda', 'pivot-offres' ),
				'name'  => '',
				'icon'  => self::ICON,
			)
		);

		$lang = $args['lang'] ? Pivot_I18n::code( $args['lang'] ) : Pivot_I18n::current();

		$links = array(
			'ics'     => array(
				'label' => __( 'Fichier .ics (Apple, Outlook…)', 'pivot-offres' ),
				'url'   => self::url( $code, 'ics', $lang ),
			),
			'google'  => array(
				'label' => __( 'Google Agenda', 'pivot-offres' ),
				'url'   => self::url( $code, 'google', $lang ),
			),
			'outlook' => array(
				'label' => __( 'Outlook.com', 'pivot-offres' ),
				'url'   => self::url( $code, 'outlook', $lang ),
			),
		);

		/**
		 * Entrées du menu « Ajouter à mon agenda ».
		 *
		 * Chaque entrée : label et url. Retirer une clé retire l'entrée.
		 *
		 * @param array  $links Entrées, par clé.
		 * @param string $code  Code PIVOT.
		 * @param string $lang  Langue.
		 */
		$links = (array) apply_filters( 'pivot_calendar_links', $links, $code, $lang );

		if ( ! $links ) {
			return '';
		}

		wp_enqueue_script( 'pivot-calendar' );

		$html  = '<details class="pivot-calendar">';
		$html .= '<summary class="pivot-calendar-toggle ' . esc_attr( trim( (string) $args['class'] ) ) . '">';
		$html .= $args['icon'] ? $args['icon'] . ' ' : '';
		$html .= '<span class="pivot-calendar-label">' . esc_html( $args['label'] ) . '</span>';

		if ( '' !== (string) $args['name'] ) {
			$html .= '<span class="screen-reader-text visually-hidden"> — ' . esc_html( $args['name'] ) . '</span>';
		}

		$html .= '</summary><ul class="pivot-calendar-menu">';

		foreach ( $links as $key => $link ) {
			$url = (string) pivot_get( $link, 'url', '' );

			if ( '' === $url ) {
				continue;
			}

			// Le fichier se télécharge ; les services s'ouvrent à côté, pour
			// que le visiteur garde la fiche.
			$attrs = 'ics' === $key ? ' download' : ' target="_blank"';

			$html .= '<li><a class="pivot-calendar-' . esc_attr( sanitize_html_class( $key ) ) . '" href="' . esc_url( $url ) . '" rel="nofollow noopener"' . $attrs . '>'
				. esc_html( (string) pivot_get( $link, 'label', $key ) ) . '</a></li>';
		}

		$html .= '</ul></details>';

		return $html;
	}

	/**
	 * L'offre a-t-elle des dates à mettre dans un agenda ?
	 *
	 * @param array $offer Offre normalisée.
	 * @return bool
	 */
	public static function has_dates( $offer ) {
		return (bool) Pivot_Fields::event_periods( $offer );
	}

	/* ---------------------------------------------------------- réponse */

	/**
	 * Sert le fichier ou la redirection.
	 *
	 * @param WP $wp Objet requête.
	 */
	public function serve( $wp ) {
		$listing_id = isset( $wp->query_vars[ self::LISTING_VAR ] ) ? (string) $wp->query_vars[ self::LISTING_VAR ] : '';

		if ( empty( $wp->query_vars[ self::QUERY_VAR ] ) && '' === $listing_id ) {
			return;
		}

		// Une réponse qui n'est pas une page : W3 Total Cache ne lit que cette
		// constante, il rangerait sinon le fichier comme une page HTML.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		$lang = self::request_lang( $wp );

		Pivot_I18n::set_current( $lang );

		if ( '' !== $listing_id ) {
			self::serve_listing( sanitize_key( $listing_id ), $lang );
		}

		$code = strtoupper( trim( (string) $wp->query_vars[ self::QUERY_VAR ] ) );
		$to   = isset( $wp->query_vars[ self::TARGET_VAR ] ) ? sanitize_key( $wp->query_vars[ self::TARGET_VAR ] ) : 'ics';
		$to   = '' === $to ? 'ics' : $to;

		if ( ! pivot_is_code( $code ) || ! in_array( $to, self::TARGETS, true ) ) {
			self::fail( __( 'Adresse d\'agenda invalide.', 'pivot-offres' ) );
		}

		// Les phrases des horaires (« Du … au … ») dans la langue demandée.
		$switched = function_exists( 'switch_to_locale' ) && switch_to_locale( Pivot_I18n::locale( $lang ) );

		$offer  = Pivot_Repository::get_offer( $code, array( 'content' => 3 ) );
		$events = ( $offer && ! is_wp_error( $offer ) ) ? self::events( $offer, $lang ) : array();

		if ( ! $events ) {
			self::fail( __( 'Cet événement n\'a pas de date à ajouter à un agenda.', 'pivot-offres' ) );
		}

		if ( 'ics' === $to ) {
			$body = self::ics( $events );

			if ( $switched ) {
				restore_previous_locale();
			}

			self::send_ics( $body, $events[0]['summary'], strtolower( $code ), 'public, max-age=' . HOUR_IN_SECONDS );
		}

		$url = 'google' === $to ? self::google_url( $events[0] ) : self::outlook_url( $events[0] );

		if ( $switched ) {
			restore_previous_locale();
		}

		// Ni wp_redirect ni wp_safe_redirect : la destination est un service
		// extérieur, et wp_redirect retire les sauts de ligne (%0A) qui
		// séparent horaires, texte et adresse de la fiche dans la description.
		// L'adresse est construite ici, entièrement encodée par
		// http_build_query() : elle ne peut pas porter d'en-tête.
		status_header( 302 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Location: ' . $url );
		exit;
	}

	/**
	 * Répond 404, en texte.
	 *
	 * @param string $message Message.
	 */
	private static function fail( $message ) {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		echo $message; // phpcs:ignore WordPress.Security.EscapeOutput -- texte brut (text/plain), écrit par le plugin.
		exit;
	}

	/**
	 * Envoie un fichier iCalendar.
	 *
	 * @param string $body     Contenu.
	 * @param string $name     Nom lisible, d'où vient le nom du fichier.
	 * @param string $fallback Nom du fichier si le nom lisible n'en donne pas.
	 * @param string $cache    En-tête Cache-Control.
	 */
	private static function send_ics( $body, $name, $fallback, $cache ) {
		$filename = pivot_slugify( (string) $name );

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . ( $filename ? $filename : $fallback ) . '.ics"' );
		header( 'Cache-Control: ' . $cache );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Length: ' . strlen( $body ) );

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- fichier iCalendar, échappé par ics().
		exit;
	}

	/**
	 * Langue demandée, ou celle du site si elle n'est pas proposée.
	 *
	 * @param WP $wp Objet requête.
	 * @return string
	 */
	private static function request_lang( $wp ) {
		$lang = Pivot_I18n::normalize( isset( $wp->query_vars['pivot_lang'] ) ? $wp->query_vars['pivot_lang'] : '' );

		return $lang && in_array( $lang, Pivot_I18n::enabled(), true ) ? $lang : Pivot_I18n::default_lang();
	}

	/**
	 * Sert l'agenda d'une page de listing.
	 *
	 * Assemblé à partir des entrées rangées à la publication de l'index
	 * (store_listing()) : aucun appel à PIVOT. Le champ codes, envoyé par le
	 * formulaire, restreint l'agenda aux offres que le visiteur a gardées par
	 * ses filtres ; vide, c'est toute la page. Les périodes terminées au jour
	 * de la demande sont écartées : l'index, lui, peut avoir quelques jours.
	 *
	 * @param string $listing_id Identifiant de la page.
	 * @param string $lang       Langue.
	 */
	private static function serve_listing( $listing_id, $lang ) {
		$listing = Pivot_Listings::get( $listing_id );

		if ( ! $listing || empty( $listing['active'] ) ) {
			self::fail( __( 'Adresse d\'agenda invalide.', 'pivot-offres' ) );
		}

		$data = self::listing_data( $listing_id, $lang );

		if ( null === $data ) {
			// Une page publiée par cette version sans aucun événement porte un
			// compte nul ; sans compte, elle n'a pas encore été republiée.
			if ( is_array( $listing ) && array_key_exists( 'calendar_events', $listing ) && ! (int) $listing['calendar_events'] ) {
				self::fail( __( 'Aucun événement à venir à exporter.', 'pivot-offres' ) );
			}

			self::fail( __( 'L\'agenda de cette page est en préparation. Réessayez dans un instant.', 'pivot-offres' ) );
		}

		$wanted = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- lecture publique, rien n'est modifié.
		$posted = isset( $_POST['codes'] ) ? (string) wp_unslash( $_POST['codes'] ) : '';

		foreach ( explode( ',', $posted ) as $code ) {
			$code = strtoupper( trim( $code ) );

			if ( pivot_is_code( $code ) ) {
				$wanted[ $code ] = true;
			}
		}

		$today  = (int) current_time( 'Ymd' );
		$events = array();

		foreach ( (array) pivot_get( $data, 'events', array() ) as $code => $entries ) {
			if ( $wanted && ! isset( $wanted[ $code ] ) ) {
				continue;
			}

			$kept = 0;

			foreach ( (array) $entries as $event ) {
				if ( (int) pivot_get( $event, 'last_day', 0 ) < $today ) {
					continue;
				}

				$events[] = $event;

				if ( ++$kept >= self::MAX_EVENTS || count( $events ) >= self::MAX_LISTING_EVENTS ) {
					break;
				}
			}

			if ( count( $events ) >= self::MAX_LISTING_EVENTS ) {
				break;
			}
		}

		if ( ! $events ) {
			self::fail( __( 'Aucun événement à venir à exporter.', 'pivot-offres' ) );
		}

		$title = Pivot_Listings::title( $listing, $lang );

		// Une réponse de formulaire : elle ne se garde pas.
		self::send_ics( self::ics( $events, $title ), $title, $listing_id, 'private, no-store' );
	}

	/* ---------------------------------------------------------- données */

	/**
	 * Entrées d'agenda d'une offre.
	 *
	 * Les périodes qui ne sont pas terminées ; si toutes le sont, la dernière,
	 * comme le JSON-LD de la fiche. Les règles de chaque entrée sont celles de
	 * period_events().
	 *
	 * @param array  $offer Offre normalisée.
	 * @param string $lang  Langue.
	 * @return array Liste d'entrées ; vide sans période lisible.
	 */
	public static function events( $offer, $lang ) {
		$periods = self::distinct( Pivot_Fields::event_periods( $offer ) );

		if ( ! $periods ) {
			return array();
		}

		$today = (int) current_time( 'Ymd' );
		$kept  = array();

		foreach ( $periods as $period ) {
			if ( $period['end'] >= $today ) {
				$kept[] = $period;
			}
		}

		if ( ! $kept ) {
			$kept = array( end( $periods ) );
		}

		$code = (string) pivot_get( $offer, 'code', '' );

		return self::period_events(
			array_slice( $kept, 0, self::MAX_EVENTS ),
			array(
				'code'     => $code,
				'summary'  => Pivot_Templates::offer_name( $offer, $lang ),
				'url'      => Pivot_Rewrites::detail_url( $code, (int) pivot_get( $offer, 'type', 0 ), $lang ),
				'location' => self::location( $offer, $lang ),
				'excerpt'  => wp_trim_words( pivot_plain_text( Pivot_Templates::offer_description_html( $offer, $lang ) ), 80, '…' ),
				'lat'      => pivot_get( $offer, 'address.lat' ),
				'lng'      => pivot_get( $offer, 'address.lng' ),
			),
			$offer,
			$lang
		);
	}

	/**
	 * Adresse complète d'un événement, sur une ligne, pour le champ « lieu »
	 * des agendas : « Pouhon Pierre-le-Grand, Rue du Marché 1a, 4900 Spa,
	 * Belgique ».
	 *
	 * Dans l'ordre : le lieu nommé (Pivot_Seo::event_venue()), la rue avec
	 * numéro et boîte, le lieu-dit, le code postal et la localité, le pays.
	 * Sans rue, l'adresse est celle de la salle liée si elle en a une. Le
	 * pays aide les agendas à placer l'adresse sur une carte : beaucoup
	 * d'événements n'ont dans PIVOT que « 4900 Spa ».
	 *
	 * @param array  $offer Offre normalisée.
	 * @param string $lang  Langue.
	 * @return string
	 */
	public static function location( $offer, $lang ) {
		$venue  = Pivot_Seo::event_venue( $offer, $lang );
		$source = $offer;

		if ( ! trim( (string) pivot_get( $offer, 'address.street', '' ) ) && $venue['offer'] && trim( (string) pivot_get( $venue['offer'], 'address.street', '' ) ) ) {
			$source = $venue['offer'];
		}

		$street = trim( (string) pivot_get( $source, 'address.street', '' ) );
		$number = trim( (string) pivot_get( $source, 'address.number', '' ) );
		$box    = trim( (string) pivot_get( $source, 'address.box', '' ) );

		if ( '' !== $street && '' !== $number && '-' !== $number ) {
			$street .= ' ' . $number . ( '' !== $box ? '/' . $box : '' );
		}

		$locality = trim( (string) Pivot_Templates::instance()->offer_locality( $source, $lang ) );
		$country  = Pivot_I18n::pick( pivot_get( $source, 'address.country_labels', array() ), $lang, (string) pivot_get( $source, 'address.country', '' ) );

		$parts = array(
			$venue['name'],
			$street,
			trim( (string) pivot_get( $source, 'address.place', '' ) ),
			trim( pivot_get( $source, 'address.zip', '' ) . ' ' . $locality ),
			trim( (string) $country ),
		);

		$out  = array();
		$seen = array();

		foreach ( $parts as $part ) {
			$key = mb_strtolower( $part );

			// Un lieu-dit qui répète la localité, un lieu nommé comme la rue…
			if ( '' === $part || isset( $seen[ $key ] ) || ( $locality && mb_strtolower( $locality ) === $key ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$out[]        = $part;
		}

		return implode( ', ', $out );
	}

	/**
	 * Entrées d'agenda d'une offre d'un index, depuis sa fiche neutre.
	 *
	 * Toutes les périodes, passées comprises : l'index sert plusieurs jours,
	 * c'est au moment de l'export que les périodes terminées sont écartées.
	 *
	 * @param array  $record Fiche neutre (clé ev, voir compact_periods()).
	 * @param array  $item   Entrée d'index de la langue : nom, adresse, extrait, URL.
	 * @param string $lang   Langue.
	 * @return array
	 */
	public static function listing_events( $record, $item, $lang ) {
		$periods = self::distinct( self::periods_from_record( (array) pivot_get( $record, 'ev', array() ) ) );

		if ( ! $periods ) {
			return array();
		}

		// Adresse complète préparée par build_record() (clé el) ; à défaut,
		// celle de l'entrée d'index.
		$location = trim( (string) pivot_get( $record, array( 'el', $lang ), '' ) );

		if ( '' === $location ) {
			$number   = (string) pivot_get( $item, 'nu', '' );
			$street   = trim( pivot_get( $item, 'r', '' ) . ( '-' !== $number ? ' ' . $number : '' ) );
			$place    = trim( pivot_get( $item, 'z', '' ) . ' ' . pivot_get( $item, 'l', '' ) );
			$location = implode( ', ', array_filter( array( $street, $place ) ) );
		}

		return self::period_events(
			$periods,
			array(
				'code'     => (string) pivot_get( $item, 'c', '' ),
				'summary'  => (string) pivot_get( $item, 'n', '' ),
				'url'      => (string) pivot_get( $item, 'u', '' ),
				'location' => $location,
				'excerpt'  => (string) pivot_get( $item, 'd', '' ),
				'lat'      => pivot_get( $item, 'lat' ),
				'lng'      => pivot_get( $item, 'lng' ),
			),
			$record,
			$lang
		);
	}

	/**
	 * Entrées d'agenda de périodes, une par période.
	 *
	 * Une période d'un jour dont l'heure de début est connue devient un
	 * rendez-vous ; sans heure, ou sur plusieurs jours, une entrée « journée
	 * entière » : une exposition de trois mois, ouverte de 10 à 18 heures, ne
	 * doit pas occuper l'agenda nuit et jour. Ses horaires vont alors dans la
	 * description.
	 *
	 * Le format de l'entrée se range tel quel en JSON : start et end sont
	 * AAAAMMJJTHHMMSSZ (temps universel) pour un rendez-vous, des entiers
	 * AAAAMMJJ pour une journée entière (fin exclue, comme le veut
	 * iCalendar) ; last_day est le dernier jour de la période.
	 *
	 * @param array  $periods Périodes : start, end, open, last_close, object.
	 * @param array  $meta    code, summary, url, location, excerpt, lat, lng.
	 * @param array  $source  Offre, ou fiche neutre d'un index.
	 * @param string $lang    Langue.
	 * @return array
	 */
	private static function period_events( $periods, $meta, $source, $lang ) {
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lat    = pivot_get( $meta, 'lat' );
		$lng    = pivot_get( $meta, 'lng' );
		$events = array();

		foreach ( $periods as $period ) {
			$schedule = empty( $period['object'] ) ? '' : Pivot_Fields::render_dates( $period['object'], $lang );
			$start    = null;
			$end      = null;

			if ( $period['start'] === $period['end'] ) {
				$start = self::moment( $period['start'], $period['open'] );
			}

			if ( $start ) {
				$end = self::moment( $period['start'], $period['last_close'] );

				// Une soirée qui finit après minuit : la fermeture est le lendemain.
				if ( $end && $end <= $start ) {
					$end = $end->modify( '+1 day' );
				}

				if ( ! $end ) {
					$end = $start->modify( '+' . (int) self::DEFAULT_DURATION . ' seconds' );
				}
			}

			$event = array(
				'uid'         => sprintf( '%s-%d-%d@%s', $meta['code'], $period['start'], $period['end'], $host ? $host : 'pivot' ),
				'code'        => $meta['code'],
				'summary'     => $meta['summary'],
				'location'    => $meta['location'],
				'url'         => $meta['url'],
				'lat'         => null !== $lat && '' !== $lat ? (float) $lat : null,
				'lng'         => null !== $lng && '' !== $lng ? (float) $lng : null,
				'all_day'     => ! $start,
				'start'       => $start ? self::utc( $start ) : (int) $period['start'],
				'end'         => $start ? self::utc( $end ) : (int) ( new DateTimeImmutable( pivot_date_iso( $period['end'] ) ) )->modify( '+1 day' )->format( 'Ymd' ),
				'last_day'    => (int) $period['end'],
				'description' => implode( "\n\n", array_filter( array( $schedule, $meta['excerpt'], $meta['url'] ) ) ),
			);

			/**
			 * Entrée d'agenda d'une période d'événement.
			 *
			 * Pour retoucher le titre, la description ou le lieu. start et end
			 * sont AAAAMMJJTHHMMSSZ (temps universel) pour un rendez-vous, des
			 * entiers AAAAMMJJ pour une journée entière (fin exclue).
			 *
			 * Pour l'agenda d'une page de listing, le filtre passe à la
			 * publication de l'index, et reçoit la fiche neutre de l'offre au
			 * lieu de l'offre.
			 *
			 * @param array  $event  Entrée.
			 * @param array  $source Offre, ou fiche neutre d'un index.
			 * @param array  $period Période : start, end, open, last_close.
			 * @param string $lang   Langue.
			 */
			$event = apply_filters( 'pivot_calendar_event', $event, $source, $period, $lang );

			if ( $event ) {
				$events[] = $event;
			}
		}

		return $events;
	}

	/**
	 * Écarte les périodes en double (même jour, mêmes heures).
	 *
	 * @param array $periods Périodes.
	 * @return array
	 */
	private static function distinct( $periods ) {
		$out  = array();
		$seen = array();

		foreach ( (array) $periods as $period ) {
			$key = $period['start'] . '|' . $period['end'] . '|' . $period['open'] . '|' . $period['last_close'];

			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = $period;
			}
		}

		return $out;
	}

	/**
	 * Périodes d'une offre, à garder dans sa fiche neutre (clé ev).
	 *
	 * Les dates lues, et les textes de l'objet date tels que PIVOT les écrit :
	 * de quoi refaire, à la publication de l'index, l'entrée d'agenda et la
	 * phrase des horaires dans chaque langue, sans l'offre.
	 *
	 * @param array $offer Offre normalisée.
	 * @return array Liste de array( 's' => AAAAMMJJ, 'e' => AAAAMMJJ, 'raw' => champs ).
	 */
	public static function compact_periods( $offer ) {
		$out = array();

		foreach ( Pivot_Fields::event_periods( $offer ) as $period ) {
			$raw = array();

			foreach ( self::RAW_FIELDS as $suffix ) {
				$value = pivot_get( $period['object'], array( 'by_urn', 'urn:fld:date:' . $suffix, 0, 'value' ), '' );

				if ( is_string( $value ) && '' !== trim( $value ) ) {
					$raw[ $suffix ] = trim( $value );
				}
			}

			$out[] = array(
				's'   => (int) $period['start'],
				'e'   => (int) $period['end'],
				'raw' => $raw,
			);
		}

		return $out;
	}

	/**
	 * Périodes rebâties depuis la clé ev d'une fiche neutre.
	 *
	 * L'objet date est refait avec ses seuls champs bruts : assez pour
	 * Pivot_Fields::render_dates().
	 *
	 * @param array $compact Valeur de compact_periods().
	 * @return array Périodes au format de Pivot_Fields::event_periods().
	 */
	private static function periods_from_record( $compact ) {
		$periods = array();

		foreach ( (array) $compact as $entry ) {
			$start = (int) pivot_get( $entry, 's', 0 );
			$end   = (int) pivot_get( $entry, 'e', 0 );

			if ( ! $start || ! $end ) {
				continue;
			}

			$raw    = (array) pivot_get( $entry, 'raw', array() );
			$by_urn = array();

			foreach ( $raw as $suffix => $value ) {
				$by_urn[ 'urn:fld:date:' . $suffix ] = array(
					array(
						'urn'   => 'urn:fld:date:' . $suffix,
						'value' => (string) $value,
					),
				);
			}

			$close = (string) pivot_get( $raw, 'hferm1', '' );
			$late  = (string) pivot_get( $raw, 'hferm2', '' );

			$periods[] = array(
				'start'      => $start,
				'end'        => $end,
				'open'       => (string) pivot_get( $raw, 'houv1', '' ),
				'close'      => $close,
				'last_close' => '' !== $late ? $late : $close,
				'object'     => array(
					'urn'    => 'urn:obj:date',
					'by_urn' => $by_urn,
				),
			);
		}

		return $periods;
	}

	/* ------------------------------------------------- agenda d'une page */

	/**
	 * Range l'agenda d'une page dans une langue, à la publication de l'index.
	 *
	 * @param string $listing_id Identifiant de la page.
	 * @param string $lang       Langue.
	 * @param array  $events     Entrées, par code d'offre, dans l'ordre de l'index.
	 */
	public static function store_listing( $listing_id, $lang, $events ) {
		Pivot_Cache::set(
			self::CACHE_GROUP,
			$listing_id . '|' . $lang,
			array(
				'generated' => time(),
				'events'    => $events,
			),
			// Pas d'expiration : réécrit à chaque publication, effacé avec l'index.
			0,
			false
		);
	}

	/**
	 * Agenda rangé d'une page.
	 *
	 * @param string $listing_id Identifiant de la page.
	 * @param string $lang       Langue.
	 * @return array|null Null si la page n'a pas encore été publiée avec son agenda.
	 */
	public static function listing_data( $listing_id, $lang ) {
		$data = Pivot_Cache::get( self::CACHE_GROUP, $listing_id . '|' . $lang );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Efface l'agenda rangé d'une page, toutes langues.
	 *
	 * @param string $listing_id Identifiant de la page.
	 */
	public static function forget_listing( $listing_id ) {
		foreach ( Pivot_I18n::all_known() as $lang ) {
			Pivot_Cache::delete( self::CACHE_GROUP, $listing_id . '|' . $lang );
		}
	}

	/**
	 * Formulaire « Exporter dans mon agenda » d'une page de listing.
	 *
	 * Un formulaire POST : la liste des offres gardées par les filtres, que
	 * pivot-listing.js tient à jour dans le champ codes, n'a pas de limite de
	 * longueur, et les robots ne soumettent pas de formulaire. Sans script, ou
	 * sans filtre, le champ reste vide : c'est toute la page.
	 *
	 * @param array|string $listing Page de listing, ou son identifiant.
	 * @param array        $args {
	 *     @type string       $lang  Langue ; par défaut celle de la page.
	 *     @type string       $class Classes du bouton.
	 *     @type string       $label Libellé du bouton.
	 *     @type string|false $icon  HTML de l'icône ; false pour aucune.
	 * }
	 * @return string Vide si la page n'a pas d'événement.
	 */
	public static function listing_button( $listing, $args = array() ) {
		$listing = is_array( $listing ) ? $listing : Pivot_Listings::get( (string) $listing );
		$count   = (int) pivot_get( $listing, 'calendar_events', 0 );

		if ( ! $listing || ! $count ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'lang'  => null,
				'class' => 'pivot-button pivot-button-ghost',
				'label' => __( 'Exporter dans mon agenda (.ics)', 'pivot-offres' ),
				'icon'  => self::ICON,
			)
		);

		$lang = $args['lang'] ? Pivot_I18n::code( $args['lang'] ) : Pivot_I18n::current();
		$url  = add_query_arg(
			array(
				self::LISTING_VAR => rawurlencode( (string) pivot_get( $listing, 'id', '' ) ),
				'pivot_lang'      => $lang,
			),
			home_url( '/' )
		);

		$html  = '<form class="pivot-calendar-export" method="post" action="' . esc_url( $url ) . '" data-pivot-calendar-export>';
		$html .= '<input type="hidden" name="codes" value="" />';
		$html .= '<button type="submit" class="' . esc_attr( trim( (string) $args['class'] ) ) . '">';
		$html .= $args['icon'] ? $args['icon'] . ' ' : '';
		$html .= '<span class="pivot-calendar-label">' . esc_html( $args['label'] ) . '</span>';
		$html .= ' <span class="pivot-calendar-count">(<span data-pivot-calendar-count>' . (int) $count . '</span>)</span>';
		$html .= '</button></form>';

		return $html;
	}

	/**
	 * Date AAAAMMJJ et heure PIVOT (« 13:00 », « 13h00 ») en un instant.
	 *
	 * @param int    $date Date.
	 * @param string $time Heure.
	 * @return DateTimeImmutable|null Null sans heure lisible.
	 */
	private static function moment( $date, $time ) {
		if ( ! preg_match( '/^(\d{1,2})\s*[:hH.]\s*(\d{2})/', (string) $time, $matches ) || (int) $matches[1] > 24 || (int) $matches[2] > 59 ) {
			return null;
		}

		/** Ce filtre est documenté dans includes/class-pivot-seo.php. */
		$zone = (string) apply_filters( 'pivot_timezone', 'Europe/Brussels' );

		try {
			return new DateTimeImmutable( sprintf( '%s %02d:%02d:00', pivot_date_iso( $date ), (int) $matches[1], (int) $matches[2] ), new DateTimeZone( $zone ) );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/* ----------------------------------------------------------- formats */

	/**
	 * Fichier iCalendar (RFC 5545).
	 *
	 * Les heures sont écrites en temps universel : pas de bloc VTIMEZONE à
	 * fournir, et chaque agenda les ramène à l'heure de son propriétaire.
	 *
	 * @param array  $events Entrées, comme period_events() les rend.
	 * @param string $name   Nom de l'agenda, que certains logiciels proposent
	 *                       pour le calendrier importé ; vide pour une fiche.
	 * @return string
	 */
	public static function ics( $events, $name = '' ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//' . self::text( $host ? $host : get_bloginfo( 'name' ) ) . '//PIVOT Offres ' . PIVOT_VERSION . '//FR',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
		);

		if ( '' !== (string) $name ) {
			$lines[] = 'X-WR-CALNAME:' . self::text( $name );
		}

		$stamp = gmdate( 'Ymd\THis\Z' );

		foreach ( $events as $event ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . self::text( $event['uid'] );
			$lines[] = 'DTSTAMP:' . $stamp;

			if ( $event['all_day'] ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . (int) $event['start'];
				$lines[] = 'DTEND;VALUE=DATE:' . (int) $event['end'];
			} else {
				$lines[] = 'DTSTART:' . self::stamp( $event['start'] );
				$lines[] = 'DTEND:' . self::stamp( $event['end'] );
			}

			$lines[] = 'SUMMARY:' . self::text( $event['summary'] );

			if ( '' !== (string) $event['description'] ) {
				$lines[] = 'DESCRIPTION:' . self::text( $event['description'] );
			}

			if ( '' !== (string) $event['location'] ) {
				$lines[] = 'LOCATION:' . self::text( $event['location'] );
			}

			if ( null !== $event['lat'] && null !== $event['lng'] ) {
				$lines[] = sprintf( 'GEO:%.6F;%.6F', $event['lat'], $event['lng'] );
			}

			if ( '' !== (string) $event['url'] ) {
				$lines[] = 'URL:' . $event['url'];
			}

			// Une journée entière — une exposition de trois mois — ne rend pas
			// son propriétaire indisponible ; un rendez-vous, si.
			$lines[] = 'TRANSP:' . ( $event['all_day'] ? 'TRANSPARENT' : 'OPAQUE' );
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Formulaire prérempli de Google Agenda.
	 *
	 * @param array $event Entrée.
	 * @return string
	 */
	public static function google_url( $event ) {
		if ( $event['all_day'] ) {
			$dates = $event['start'] . '/' . $event['end'];
		} else {
			$dates = self::stamp( $event['start'] ) . '/' . self::stamp( $event['end'] );
		}

		return 'https://calendar.google.com/calendar/render?' . http_build_query(
			array(
				'action'   => 'TEMPLATE',
				'text'     => $event['summary'],
				'dates'    => $dates,
				'details'  => self::short( $event['description'] ),
				'location' => $event['location'],
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Formulaire prérempli d'Outlook.com.
	 *
	 * @param array $event Entrée.
	 * @return string
	 */
	public static function outlook_url( $event ) {
		if ( $event['all_day'] ) {
			$start = pivot_date_iso( $event['start'] );
			$end   = pivot_date_iso( $event['end'] );
		} else {
			$start = self::iso( $event['start'] );
			$end   = self::iso( $event['end'] );
		}

		return 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query(
			array(
				'path'     => '/calendar/action/compose',
				'rru'      => 'addevent',
				'subject'  => $event['summary'],
				'startdt'  => $start,
				'enddt'    => $end,
				'allday'   => $event['all_day'] ? 'true' : 'false',
				'body'     => self::short( $event['description'] ),
				'location' => $event['location'],
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Instant en temps universel, au format iCalendar.
	 *
	 * @param DateTimeImmutable $moment Instant.
	 * @return string 20261229T120000Z.
	 */
	private static function utc( $moment ) {
		return $moment->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/**
	 * Instant d'une entrée, au format iCalendar en temps universel.
	 *
	 * Une entrée retouchée par le filtre pivot_calendar_event peut porter un
	 * DateTimeInterface : il est converti ; une chaîne passe telle quelle.
	 *
	 * @param string|DateTimeInterface $value Instant.
	 * @return string 20261229T120000Z.
	 */
	private static function stamp( $value ) {
		if ( $value instanceof DateTimeInterface ) {
			return self::utc( DateTimeImmutable::createFromInterface( $value ) );
		}

		return (string) $value;
	}

	/**
	 * Instant d'une entrée, au format ISO 8601 qu'attend Outlook.com.
	 *
	 * @param string|DateTimeInterface $value Instant.
	 * @return string 2026-12-29T12:00:00Z.
	 */
	private static function iso( $value ) {
		$moment = DateTimeImmutable::createFromFormat( 'Ymd\THis\Z', self::stamp( $value ), new DateTimeZone( 'UTC' ) );

		return $moment ? $moment->format( 'Y-m-d\TH:i:s\Z' ) : '';
	}

	/**
	 * Description raccourcie pour une adresse : les navigateurs et les
	 * services refusent les adresses de plusieurs milliers de caractères.
	 *
	 * @param string $text Description.
	 * @return string
	 */
	private static function short( $text ) {
		$text = (string) $text;

		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > 1000 ) {
			return rtrim( mb_substr( $text, 0, 999, 'UTF-8' ) ) . '…';
		}

		return $text;
	}

	/**
	 * Échappe un texte iCalendar.
	 *
	 * @param string $text Texte.
	 * @return string
	 */
	private static function text( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );

		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $text );
	}

	/**
	 * Plie une ligne à 75 octets, sans couper un caractère UTF-8.
	 *
	 * Les lignes suivantes commencent par une espace, qui compte dans leurs
	 * 75 octets.
	 *
	 * @param string $line Ligne.
	 * @return string
	 */
	private static function fold( $line ) {
		$out   = '';
		$limit = 75;

		while ( strlen( $line ) > $limit ) {
			$cut = $limit;

			// Recule tant que l'octet suivant la coupure est un octet de
			// continuation (10xxxxxx) : il appartient au caractère précédent.
			while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				$cut--;
			}

			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = (string) substr( $line, $cut );
			$limit = 74;
		}

		return $out . $line;
	}
}
