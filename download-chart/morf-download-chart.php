<?php
/**
 * Plugin Name: morf Download Chart
 * Plugin URI:  https://github.com/morfredus/morf-wordpress-snippets/tree/main/download-chart
 * Description: Shortcode [mf_dl_graph] : graphique public des téléchargements par version, avec anneaux par type de paquet, pays et plateforme. Nécessite morf Download Stats.
 * Version:     1.0.2
 * Author:      morfredus
 * Author URI:  https://morfredus.fr
 * License:     GPL-3.0-only
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Utilisable comme extension (dans son propre dossier : wp-content/plugins/<nom>/<nom>.php) ou comme snippet
 * (Code Snippets : coller le code ; il retire lui-même la balise d'ouverture <?php à l'enregistrement).
 *
 * Dépend de « morf Download Stats » (download-stats), qui fournit les données : sans lui, le shortcode n'affiche rien.
 *
 * Shortcode : [mf_dl_graph] ou [mf_dl_graph lang="en" exclude="beta,rc,dev" url="/stats-telechargements/" title="..." note="..."]
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Page ouverte au clic sur le graphique (redéfinissable dans wp-config.php avant le snippet, ou par le paramètre url du shortcode).
// Vide par défaut : le graphique n'est pas cliquable tant qu'aucune page de détail n'est publiée.
defined( 'MF_DL_PUBLIC_PAGE' ) || define( 'MF_DL_PUBLIC_PAGE', '' );

// Libellés par langue (paramètre lang="fr" ou lang="en" du shortcode).
function mf_gr_t( $lang ) {
	$t = array(
		'fr' => array(
			'title'    => 'Téléchargements par version',
			'more'     => 'Voir le détail →',
			'pkg'      => 'Par type de paquet (GitHub)',
			'ctry'     => 'Par pays (Flathub)',
			'plat'     => 'Par plateforme',
			'other'    => 'Autres',
			'exe'      => 'Installateur .exe',
			'zip'      => 'Portable .zip',
			'deb'      => 'Paquet .deb',
			'AppImage' => 'AppImage',
			'sc_all'    => 'Cumul depuis la publication, toutes versions (bêtas et candidates comprises).',
			'sc_stable' => 'Cumul depuis la publication, versions stables.',
			'sc_sel'    => 'Cumul depuis la publication, versions sélectionnées.',
			'asof'      => 'Données au %s.',
			'orders'    => 'Les canaux ne mesurent pas la même chose : ordres de grandeur.',
			'low'       => 'Estimation basse : les plateformes tierces ne sont pas comptées.',
		),
		'en' => array(
			'title'    => 'Downloads by version',
			'more'     => 'See details →',
			'pkg'      => 'By package type (GitHub)',
			'ctry'     => 'By country (Flathub)',
			'plat'     => 'By platform',
			'other'    => 'Other',
			'exe'      => 'Installer (.exe)',
			'zip'      => 'Portable (.zip)',
			'deb'      => '.deb package',
			'AppImage' => 'AppImage',
			'sc_all'    => 'Cumulative since release, all versions (betas and release candidates included).',
			'sc_stable' => 'Cumulative since release, stable versions.',
			'sc_sel'    => 'Cumulative since release, selected versions.',
			'asof'      => 'Data as of %s.',
			'orders'    => 'Channels do not measure the same thing: orders of magnitude.',
			'low'       => 'Low estimate: third-party platforms are not counted.',
		),
	);
	return $t[ $lang ] ?? $t['fr'];
}

// Nombre et pourcentage selon la langue (espace fine avant « % » en français, virgule décimale).
function mf_gr_n( $n, $lang, $dec = 0 ) {
	return 'en' === $lang ? number_format( $n, $dec, '.', ',' ) : number_format( $n, $dec, ',', "\u{202F}" );
}
function mf_gr_pct( $p, $lang ) {
	return mf_gr_n( $p, $lang, $p < 10 ? 1 : 0 ) . ( 'en' === $lang ? '%' : "\u{202F}%" );
}

// Anneau SVG + légende. $items = [libellé => valeur] ; 8 entrées au plus (une couleur chacune) : au-delà, les 7 premières puis « Autres ».
function mf_gr_donut( $title, $items, $lang, $other ) {
	$pal   = array( '#4e79a7', '#f28e2b', '#59a14f', '#e15759', '#76b7b2', '#b07aa1', '#edc948', '#9c755f' );
	$items = array_filter( $items );
	arsort( $items );
	if ( count( $items ) > 8 ) {
		$rest  = array_sum( array_slice( $items, 7, null, true ) );
		$items = array_slice( $items, 0, 7, true ) + array( $other => $rest );
	}
	$tot = array_sum( $items );
	if ( $tot <= 0 ) {
		return '';
	}
	$svg = '<svg viewBox="0 0 42 42" width="110" height="110" role="img" aria-label="' . esc_attr( $title ) . '" style="flex:none;transform:rotate(-90deg)">';
	$leg = '<ul style="list-style:none;margin:0;padding:0;font-size:.8rem;line-height:1.55">';
	$acc = 0;
	$i   = 0;
	foreach ( $items as $label => $v ) {
		$p    = $v * 100 / $tot;
		$c    = $pal[ $i % 8 ];
		$svg .= '<circle cx="21" cy="21" r="15.9155" fill="none" stroke="' . $c . '" stroke-width="6" stroke-dasharray="' . round( $p, 3 ) . ' ' . round( 100 - $p, 3 ) . '" stroke-dashoffset="' . round( -$acc, 3 ) . '"><title>' . esc_html( $label ) . ' : ' . mf_gr_n( $v, $lang ) . '</title></circle>';
		$leg .= '<li><span style="display:inline-block;width:.6rem;height:.6rem;border-radius:50%;background:' . $c . ';margin-right:.4rem"></span>' . esc_html( $label ) . ' <span style="opacity:.65">(' . mf_gr_pct( $p, $lang ) . ')</span></li>';
		$acc += $p;
		++$i;
	}
	return '<div class="mf-gr-card"><h4>' . esc_html( $title ) . '</h4><div style="display:flex;align-items:center;gap:1rem">' . $svg . '</svg>' . $leg . '</ul></div></div>';
}

add_shortcode(
	'mf_dl_graph',
	function ( $atts ) {
		if ( ! function_exists( 'mf_dl_github' ) ) {
			return '';   // morf Download Stats absent
		}
		// exclude : masque les versions GitHub dont le nom contient l'un des mots, et les fichiers du site (journaux) dont le nom le contient ; les fichiers GitHub individuels ne sont pas filtrés (comptés par extension).
		$a          = shortcode_atts(
			array(
				'url'     => MF_DL_PUBLIC_PAGE,
				'exclude' => '',
				'title'   => '',
				'lang'    => 'fr',
				'note'    => '',
			),
			$atts
		);
		$lang       = 'en' === $a['lang'] ? 'en' : 'fr';
		$tr         = mf_gr_t( $lang );
		$a['title'] = '' !== $a['title'] ? $a['title'] : $tr['title'];
		$ex         = array_filter( array_map( 'trim', explode( ',', $a['exclude'] ) ) );
		$skip       = function ( $n ) use ( $ex ) {
			foreach ( $ex as $x ) {
				if ( stripos( $n, $x ) !== false ) {
					return true;
				}
			}
			return false;
		};
		$g          = mf_dl_github();
		if ( ! $g ) {
			return '';
		}

		// Versions (GitHub, cumul), de la plus ancienne à la plus récente ; types de paquets.
		$ver   = array();
		$types = array();
		foreach ( $g['rows'] as $tag => $exts ) {
			if ( $skip( $tag ) ) {
				continue;
			}
			$ver[ $tag ] = array_sum( $exts );
			foreach ( $exts as $ext => $n ) {
				$types[ $ext ] = ( $types[ $ext ] ?? 0 ) + $n;
			}
		}
		if ( ! $ver ) {
			return '';
		}
		uksort(
			$ver,
			function ( $x, $y ) {
				return version_compare( ltrim( $x, 'v' ), ltrim( $y, 'v' ) );
			}
		);

		// Portée annoncée en pied : versions stables si aucune préversion (tag avec « - ») n'est affichée, toutes si rien n'est exclu, sinon « sélectionnées ».
		$pre   = array_filter(
			array_keys( $ver ),
			function ( $t ) {
				return false !== strpos( $t, '-' );
			}
		);
		$scope = ! $pre ? $tr['sc_stable'] : ( $ex ? $tr['sc_sel'] : $tr['sc_all'] );

		// Barres : échelle arrondie, 4 graduations, étiquettes de version espacées si elles sont nombreuses.
		$n   = count( $ver );
		$max = max( 1, max( $ver ) );   // évite log10(0) si toutes les versions sont à zéro
		$raw = $max / 4;
		$m   = pow( 10, floor( log10( $raw ) ) );
		foreach ( array( 1, 2, 2.5, 3, 4, 5, 6, 8, 10 ) as $k ) {
			if ( $raw <= $k * $m ) {
				break;
			}
		}
		$top  = max( 4, (int) round( $k * $m * 4 ) );   // graduations arrondies, 4 intervalles (au moins 4 : un compteur est entier)
		$ch_w = 800;
		$ch_h = 240;
		$ch_l = 46;
		$ch_b = 34;
		$ch_t = 14;
		$pw   = $ch_w - $ch_l - 8;
		$ph   = $ch_h - $ch_b - $ch_t;
		$bw   = $pw / $n;
		$svg  = '<svg viewBox="0 0 ' . $ch_w . ' ' . $ch_h . '" style="width:100%;height:auto;display:block" role="img" aria-label="' . esc_attr( $a['title'] ) . '">';
		for ( $i = 0; $i <= 4; $i++ ) {
			$y    = $ch_t + $ph - $ph * $i / 4;
			$svg .= '<line x1="' . $ch_l . '" x2="' . ( $ch_w - 8 ) . '" y1="' . round( $y, 1 ) . '" y2="' . round( $y, 1 ) . '" stroke="currentColor" stroke-opacity=".12"/>'
				. '<text x="' . ( $ch_l - 8 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" font-size="12" fill="currentColor" fill-opacity=".6">' . mf_gr_n( $top * $i / 4, $lang ) . '</text>';
		}
		$maxlen = max( array_map( 'strlen', array_keys( $ver ) ) );
		$step   = max( 1, (int) ceil( $maxlen * 7.5 / $bw ) );   // une étiquette sur $step, selon sa longueur (versions bêta plus longues)
		$i      = 0;
		foreach ( $ver as $tag => $v ) {
			$h    = $v ? max( 2, $ph * $v / $top ) : 0;
			$x    = $ch_l + $i * $bw + $bw * 0.2;
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $ch_t + $ph - $h, 1 ) . '" width="' . round( $bw * 0.6, 1 ) . '" height="' . round( $h, 1 ) . '" rx="2" fill="#4e79a7"><title>' . esc_html( $tag ) . ' : ' . mf_gr_n( $v, $lang ) . '</title></rect>';
			if ( 0 === $i % $step && $x + $maxlen * 7.5 / 2 <= $ch_w - 4 ) {   // étiquette espacée, jamais coupée par le bord droit
				$svg .= '<text x="' . round( $x + $bw * 0.3, 1 ) . '" y="' . ( $ch_h - 12 ) . '" text-anchor="middle" font-size="12" fill="currentColor" fill-opacity=".6">' . esc_html( $tag ) . '</text>';
			}
			$i++;
		}
		$svg .= '</svg>';

		// Anneaux : types de paquets, pays (Flathub), plateformes.
		$f         = function_exists( 'mf_dl_flathub' ) ? mf_dl_flathub() : null;
		$countries = array();
		foreach ( ( $f['countries'] ?? array() ) as $code => $c ) {
			$countries[ ( class_exists( 'Locale' ) ? Locale::getDisplayRegion( '-' . $code, $lang ) : '' ) ?: $code ] = (int) $c;
		}
		$site = 0;
		foreach ( ( function_exists( 'mf_dl_site' ) ? ( mf_dl_site()['d'] ?? array() ) : array() ) as $files ) {
			foreach ( $files as $name => $c ) {
				if ( ! $skip( $name ) ) {
								$site += $c;
				}
			}
		}
		$ms    = function_exists( 'mf_dl_msstore' ) ? mf_dl_msstore() : null;
		$store = is_array( $ms ) ? array_sum( $ms['days'] ) : 0;
		$plat  = array(
			'Windows' => $site + ( $types['exe'] ?? 0 ) + ( $types['zip'] ?? 0 ) + $store,
			'Linux'   => ( $types['deb'] ?? 0 ) + ( $types['AppImage'] ?? 0 ) + (int) ( $f['total'] ?? 0 ),
		);
		$pk    = array();
		foreach ( $types as $ext => $c ) {
			$pk[ $tr[ $ext ] ?? $ext ] = $c;
		}

		$css = '<style>
.mf-gr{display:block;border:1px solid rgba(128,128,128,.28);border-radius:12px;padding:1.1rem 1.3rem;color:inherit!important;text-decoration:none!important;transition:box-shadow .2s;margin:1.5rem 0}
a.mf-gr:hover{box-shadow:0 4px 18px rgba(0,0,0,.12)}
.mf-gr .mf-gr-hd{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:.3rem 1rem;margin-bottom:.6rem}
.mf-gr h3{margin:0;font-size:1.1rem}.mf-gr h4{margin:0 0 .6rem;font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;opacity:.65;font-weight:600}
.mf-gr .mf-gr-more{font-size:.85rem;opacity:.75}
.mf-gr .mf-gr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:1rem;margin-top:1rem}
.mf-gr .mf-gr-card{border:1px solid rgba(128,128,128,.22);border-radius:10px;padding:.8rem 1rem}
.mf-gr .mf-gr-note,.mf-gr .mf-gr-foot{font-size:.75rem;opacity:.6;margin:.5rem 0 0;text-align:center}
</style>';
		$tag = '' !== $a['url'] ? 'a' : 'div';
		$out = $css . '<' . $tag . ' class="mf-gr"' . ( 'a' === $tag ? ' href="' . esc_url( home_url( $a['url'] ) ) . '"' : '' ) . '>'
		. '<div class="mf-gr-hd"><h3>' . esc_html( $a['title'] ) . '</h3>' . ( 'a' === $tag ? '<span class="mf-gr-more">' . esc_html( $tr['more'] ) . '</span>' : '' ) . '</div>'
		. $svg . '<div class="mf-gr-grid">'
		. mf_gr_donut( $tr['pkg'], $pk, $lang, $tr['other'] )
		. mf_gr_donut( $tr['ctry'], $countries, $lang, $tr['other'] )
		. mf_gr_donut( $tr['plat'], $plat, $lang, $tr['other'] )
		. '</div><p class="mf-gr-foot">' . esc_html( $scope . ' ' . sprintf( $tr['asof'], 'en' === $lang ? gmdate( 'M j, Y', $g['t'] ) : wp_date( 'd/m/Y', $g['t'] ) ) ) . '<br>' . esc_html( $tr['orders'] ) . '<br>' . esc_html( $tr['low'] ) . '</p>'
		. ( '' !== $a['note'] ? '<p class="mf-gr-foot">' . esc_html( $a['note'] ) . '</p>' : '' )
		. '</' . $tag . '>';
		return $out;
	}
);
