<?php
/**
 * Pages de listing et fiches dans le plan du site de Yoast SEO.
 *
 * Yoast désactive le plan du site du cœur, wp-sitemap.xml, et publie le sien,
 * sitemap_index.xml : le fournisseur de class-pivot-sitemap.php n'y paraissait
 * plus, et les fiches manquaient au plan du site. Celui-ci ajoute à l'index de
 * Yoast deux plans, pivot-listings-sitemap.xml et pivot-offers-sitemap.xml
 * (pivot-offers-sitemap2.xml, etc. au-delà du nombre d'adresses par plan),
 * avec les mêmes adresses.
 *
 * Fichier chargé seulement par Pivot_Sitemap_Urls::yoast_providers(), une
 * fois l'interface de Yoast connue.
 *
 * @package Pivot_Offres
 */

defined( 'ABSPATH' ) || exit;

class Pivot_Sitemap_Yoast implements WPSEO_Sitemap_Provider {

	/** Types de plan Yoast et sous-types d'adresses correspondants. */
	const TYPES = array(
		'pivot-listings' => 'listings',
		'pivot-offers'   => 'offers',
	);

	/**
	 * Le type de plan demandé est-il le nôtre ?
	 *
	 * @param string $type Type, tiré de l'adresse : pivot-offers pour pivot-offers-sitemap2.xml.
	 * @return bool
	 */
	public function handles_type( $type ) {
		return isset( self::TYPES[ $type ] );
	}

	/**
	 * Entrées de l'index sitemap_index.xml.
	 *
	 * @param int $max_entries Adresses par plan.
	 * @return array Entrées array( loc, lastmod ).
	 */
	public function get_index_links( $max_entries ) {
		$max   = max( 1, (int) $max_entries );
		$links = array();

		foreach ( self::TYPES as $type => $subtype ) {
			$urls  = Pivot_Sitemap_Urls::get( $subtype );
			$pages = (int) ceil( count( $urls ) / $max );

			for ( $page = 1; $page <= $pages; $page++ ) {
				// Comme pour les contenus de Yoast : la première page n'a pas
				// de numéro, les suivantes commencent à 2.
				$links[] = array(
					'loc'     => WPSEO_Sitemaps_Router::get_base_url( $type . '-sitemap' . ( 1 === $page ? '' : $page ) . '.xml' ),
					'lastmod' => self::last_modified( array_slice( $urls, ( $page - 1 ) * $max, $max ) ),
				);
			}
		}

		return $links;
	}

	/**
	 * Adresses d'une page de plan.
	 *
	 * @param string $type         pivot-listings ou pivot-offers.
	 * @param int    $max_entries  Adresses par plan.
	 * @param int    $current_page Page, à partir de 1.
	 * @return array Entrées array( loc, mod ).
	 * @throws OutOfBoundsException Page au-delà de la dernière : Yoast répond 404.
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		$max   = max( 1, (int) $max_entries );
		$page  = max( 1, (int) $current_page );
		$urls  = $this->handles_type( $type ) ? Pivot_Sitemap_Urls::get( self::TYPES[ $type ] ) : array();
		$slice = array_slice( $urls, ( $page - 1 ) * $max, $max );

		if ( ! $slice ) {
			throw new OutOfBoundsException( 'Invalid sitemap page requested' );
		}

		$links = array();

		foreach ( $slice as $entry ) {
			$link = array( 'loc' => $entry['loc'] );

			if ( ! empty( $entry['lastmod'] ) ) {
				$link['mod'] = $entry['lastmod'];
			}

			$links[] = $link;
		}

		return $links;
	}

	/**
	 * Date de modification la plus récente d'une série d'adresses.
	 *
	 * @param array $entries Entrées array( loc, lastmod ).
	 * @return string|false Date ISO, ou false si aucune n'est connue.
	 */
	private static function last_modified( $entries ) {
		$latest = false;

		foreach ( $entries as $entry ) {
			if ( empty( $entry['lastmod'] ) ) {
				continue;
			}

			if ( false === $latest || strtotime( $entry['lastmod'] ) > strtotime( $latest ) ) {
				$latest = $entry['lastmod'];
			}
		}

		return $latest;
	}
}
