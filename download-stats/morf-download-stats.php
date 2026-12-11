<?php
/**
 * Plugin Name: morf Download Stats
 * Plugin URI:  https://github.com/morfredus/morf-wordpress-snippets/tree/main/download-stats
 * Description: Shortcode [mf_dl_stats] : statistiques de téléchargement d'un logiciel (journaux du site, GitHub, Flathub, Microsoft Store), forks, étoiles et clones du dépôt GitHub, résumé hebdomadaire par e-mail, export CSV.
 * Version:     1.1.0
 * Author:      morfredus
 * Author URI:  https://morfredus.fr
 * License:     GPL-3.0-only
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Utilisable comme extension (dans son propre dossier : wp-content/plugins/<nom>/<nom>.php) ou comme snippet
 * (Code Snippets : coller le code ; il retire lui-même la balise d'ouverture <?php à l'enregistrement).
 *
 * Toutes les sources sont désactivées tant que leur réglage est vide : renseignez ce dont vous avez besoin
 * dans le bloc « Configuration » ci-dessous.
 *
 * Shortcode : [mf_dl_stats] (réservé aux administrateurs) ou [mf_dl_stats public="1"] (visible de tous).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ================= Configuration =================
// Chaque valeur peut être redéfinie dans wp-config.php (define) avant ce snippet ; sinon la valeur par défaut ci-dessous s'applique.
// Une valeur vide ('') désactive la source correspondante : tout est vide par défaut, renseignez ce qui vous sert.
defined( 'MF_DL_NAME' ) || define( 'MF_DL_NAME', 'Mon logiciel' );                 // nom du logiciel (titres, e-mails)
defined( 'MF_DL_LOGS' ) || define( 'MF_DL_LOGS', '' );                             // journaux Apache (glob), par exemple '/home/utilisateur/logs/votre-site.fr*' ; format « combined », .gz accepté
defined( 'MF_DL_PATH' ) || define( 'MF_DL_PATH', '/telechargements/' );            // dossier du site qui héberge les fichiers
defined( 'MF_DL_EXT' ) || define( 'MF_DL_EXT', 'exe' );                           // extension comptée dans les journaux (une seule)
defined( 'MF_DL_GITHUB' ) || define( 'MF_DL_GITHUB', '' );                           // dépôt GitHub « propriétaire/nom »
defined( 'MF_DL_FLATHUB' ) || define( 'MF_DL_FLATHUB', '' );                          // identifiant de l'application sur Flathub (par exemple 'org.exemple.MonLogiciel')
defined( 'MF_DL_STORE' ) || define( 'MF_DL_STORE', '' );                            // identifiant Microsoft Store (+ MF_MS_TENANT, MF_MS_CLIENT_ID, MF_MS_SECRET dans wp-config.php)
// Facultatif : MF_GH_TOKEN (à définir dans wp-config.php, jamais ici) = jeton GitHub (fine-grained, limité au dépôt, permission Administration en lecture seule), nécessaire pour relever les clones (forks et étoiles n'ont pas besoin de jeton).
defined( 'MF_DL_PAGE' ) || define( 'MF_DL_PAGE', '' );                             // page qui porte le shortcode (lien du résumé e-mail), par exemple '/stats-telechargements/'

// Domaine du site (sert à repérer les référents internes et à nommer la carte du site).
function mf_dl_host() {
	return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
}

// ================= Collecte =================

// ---- Site : journaux Apache (format combined) de l'hébergeur ----

// Ligne de journal -> [ip, jour Y-m-d, fichier, référent|null, user-agent|null], ou null si ce n'est pas un téléchargement réussi d'un fichier de MF_DL_PATH.
function mf_dl_parse_line( $l ) {
	static $re;
	$re = $re ? $re : '#(\S+) \S+ \S+ \[(\d\d/\w{3}/\d{4}):[^\]]*\] "GET ' . preg_quote( MF_DL_PATH, '#' ) . '([^ ?"]+\.' . preg_quote( MF_DL_EXT, '#' ) . ')[^"]*" (?:200|206) \S+(?: "([^"]*)" "([^"]*)")?#';
	if ( ! preg_match( $re, $l, $m ) ) {
		return null;
	}
	return array( $m[1], gmdate( 'Y-m-d', strtotime( str_replace( '/', ' ', $m[2] ) ) ), $m[3], $m[4] ?? null, $m[5] ?? null );
}

// Référent -> libellé agrégé (domaine ; chemin conservé pour le site lui-même), sans paramètres ni identifiant.
function mf_dl_ref( $ref ) {
	$u = ( null === $ref || '' === $ref || '-' === $ref ) ? array() : (array) wp_parse_url( $ref );
	$h = preg_replace( '/^www\./', '', strtolower( $u['host'] ?? '' ) );
	if ( '' === $h ) {
		return 'Accès direct ou inconnu';
	}
	return mf_dl_host() === $h ? substr( $h . rtrim( $u['path'] ?? '', '/' ), 0, 80 ) : $h;
}

// Téléchargements du site : robots écartés (user-agent), un seul comptage par IP + fichier + jour (reprises 206 comprises).
// L'IP ne sert qu'à dédoublonner : elle n'est ni stockée ni affichée.
function mf_dl_site() {
	if ( MF_DL_LOGS === '' ) {
		return null;
	}
	$c = get_transient( 'mf_dl_site2' );
	if ( false !== $c ) {
		return $c;
	}
	$bot  = '/bot|crawl|spider|slurp|bing|yandex|baidu|duckduck|semrush|ahrefs|mj12|petalbot|bytespider|facebookexternalhit|preview|monitor|uptime|python-requests|python-urllib|go-http-client|libwww|scrapy|headless|java\//i';
	$d    = array();
	$r    = array();
	$seen = array();
	$meta = array(
		'raw'  => 0,
		'bots' => 0,
		'dups' => 0,
	);
	foreach ( (array) glob( MF_DL_LOGS ) as $f ) {
		if ( ! ( $h = gzopen( $f, 'r' ) ) ) {
			continue;        // lit .gz et fichiers texte
		}
		while ( ( $l = gzgets( $h ) ) !== false ) {
			if ( ! ( $p = mf_dl_parse_line( $l ) ) ) {
				continue;
			}
			[$ip, $day, $file, $ref, $ua] = $p;
			++$meta['raw'];
			if ( null !== $ua && ( '' === $ua || '-' === $ua || preg_match( $bot, $ua ) ) ) {
				++$meta['bots'];
				continue; }
			if ( isset( $seen[ $ip . '|' . $file . '|' . $day ] ) ) {
				++$meta['dups'];
				continue; }
			$seen[ $ip . '|' . $file . '|' . $day ] = 1;
			$d[ $day ][ $file ]                     = ( $d[ $day ][ $file ] ?? 0 ) + 1;
			$lab                                    = mf_dl_ref( $ref );
			$r[ $day ][ $lab ][ $file ]             = ( $r[ $day ][ $lab ][ $file ] ?? 0 ) + 1;
		}
		gzclose( $h );
	}
	krsort( $d );
	$c = array(
		't'    => time(),
		'd'    => $d,
		'r'    => $r,
		'meta' => $meta,
	);
	set_transient( 'mf_dl_site2', $c, HOUR_IN_SECONDS );
	return $c;
}

// ---- GitHub : compteurs cumulés des paquets installables, par version ----
// Chaque collecte réussie ajoute un relevé du jour dans l'option mf_dl_github_hist : l'écart entre deux relevés.
// donne les nouveaux téléchargements (GitHub ne fournit que des compteurs cumulés).
// ponytail: une seule page de 100 releases ; passer à la pagination si le dépôt dépasse 100 releases.
function mf_dl_github() {
	if ( MF_DL_GITHUB === '' ) {
		return null;
	}
	$c = get_transient( 'mf_dl_gh' );
	if ( false !== $c ) {
		return $c;
	}
	$res = wp_remote_get(
		'https://api.github.com/repos/' . MF_DL_GITHUB . '/releases?per_page=100',
		array(
			'timeout' => 15,
			'headers' => array(
				'User-Agent' => mf_dl_host(),
				'Accept'     => 'application/vnd.github+json',
			),
		)
	);
	if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) !== 200 ) {
		return null;   // échec : rien en cache
	}
	$rows = array();
	foreach ( (array) json_decode( wp_remote_retrieve_body( $res ), true ) as $rel ) {
		foreach ( $rel['assets'] ?? array() as $as ) {
			// ni .asc, ni .zsync, ni SHA256SUMS, ni PDF : seulement les paquets installables.
			if ( preg_match( '/\.(exe|zip|deb|AppImage)$/', $as['name'], $m ) ) {
				$rows[ $rel['tag_name'] ][ $m[1] ] = ( $rows[ $rel['tag_name'] ][ $m[1] ] ?? 0 ) + (int) $as['download_count'];
			}
		}
	}
	$c = array(
		't'    => time(),
		'rows' => $rows,
	);
	set_transient( 'mf_dl_gh', $c, HOUR_IN_SECONDS );
	$hist                       = get_option( 'mf_dl_github_hist', array() );
	$hist[ wp_date( 'Y-m-d' ) ] = $rows;            // un relevé par jour (le dernier du jour l'emporte)
	ksort( $hist );
	update_option( 'mf_dl_github_hist', array_slice( $hist, -400, null, true ), false );   // 400 jours max
	return $c;
}

// ---- Dépôt GitHub : forks, étoiles et clones (communauté, pas des téléchargements) ----
// Forks et étoiles : API publique, un relevé par jour dans l'option mf_dl_repo_hist.
// Clones : GitHub n'en garde que 14 jours et exige un jeton (MF_GH_TOKEN dans wp-config.php) ;
// chaque collecte fusionne les jours reçus dans l'option mf_dl_clones [date => [clones, visiteurs uniques]].
function mf_dl_repo() {
	if ( MF_DL_GITHUB === '' ) {
		return null;
	}
	$c = get_transient( 'mf_dl_repo' );
	if ( false !== $c ) {
		return $c;
	}
	$h     = array(
		'User-Agent' => mf_dl_host(),
		'Accept'     => 'application/vnd.github+json',
	);
	$token = defined( 'MF_GH_TOKEN' ) && '' !== MF_GH_TOKEN;
	if ( $token ) {
		$h['Authorization'] = 'Bearer ' . MF_GH_TOKEN;
	}
	$res = wp_remote_get(
		'https://api.github.com/repos/' . MF_DL_GITHUB,
		array(
			'timeout' => 15,
			'headers' => $h,
		)
	);
	if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) !== 200 ) {
		return null;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! isset( $j['forks_count'] ) ) {
		return null;
	}
	$hist                       = get_option( 'mf_dl_repo_hist', array() );
	$hist[ wp_date( 'Y-m-d' ) ] = array(
		'forks' => (int) $j['forks_count'],
		'stars' => (int) ( $j['stargazers_count'] ?? 0 ),
	);
	ksort( $hist );
	$hist = array_slice( $hist, -400, null, true );
	update_option( 'mf_dl_repo_hist', $hist, false );
	$clones = get_option( 'mf_dl_clones', array() );
	$err    = '';
	if ( $token ) {
		$r2 = wp_remote_get(
			'https://api.github.com/repos/' . MF_DL_GITHUB . '/traffic/clones',
			array(
				'timeout' => 15,
				'headers' => $h,
			)
		);
		if ( ! is_wp_error( $r2 ) && wp_remote_retrieve_response_code( $r2 ) === 200 ) {
			foreach ( json_decode( wp_remote_retrieve_body( $r2 ), true )['clones'] ?? array() as $row ) {
				$clones[ substr( $row['timestamp'], 0, 10 ) ] = array( (int) $row['count'], (int) $row['uniques'] );   // le relevé le plus récent d'un jour l'emporte (jour en cours incomplet)
			}
			ksort( $clones );
			$clones = array_slice( $clones, -400, null, true );
			update_option( 'mf_dl_clones', $clones, false );
		} else {
			$err = is_wp_error( $r2 ) ? $r2->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $r2 ) . ' (le jeton doit avoir la permission Administration en lecture seule sur le dépôt)';
		}
	}
	$c = array(
		't'      => time(),
		'forks'  => (int) $j['forks_count'],
		'stars'  => (int) ( $j['stargazers_count'] ?? 0 ),
		'hist'   => $hist,
		'clones' => $clones,
		'token'  => $token,
		'err'    => $err,
	);
	set_transient( 'mf_dl_repo', $c, HOUR_IN_SECONDS );
	return $c;
}

// Variation d'un compteur (forks ou étoiles) sur les $days derniers jours : null tant qu'un seul relevé existe dans la période.
function mf_dl_repo_diff( $hist, $key, $days ) {
	$min = gmdate( 'Y-m-d', strtotime( '-' . $days . ' days' ) );
	foreach ( $hist as $d => $v ) {
		if ( $d >= $min ) {
			return array_key_last( $hist ) === $d ? null : (int) end( $hist )[ $key ] - (int) $v[ $key ];
		}
	}
	return null;
}

// Série [date => n] d'un indice des clones (0 = clones, 1 = visiteurs uniques).
function mf_dl_clones_ser( $clones, $i ) {
	return array_map(
		function ( $v ) use ( $i ) {
			return $v[ $i ];
		},
		$clones
	);
}

// Nouveaux téléchargements GitHub = écart entre deux relevés consécutifs (attribué à la date du relevé le plus récent).
// Retourne [par période [période => [ext => n]], par version [tag => n]].
function mf_dl_gh_deltas( $hist, $skip, $min, $month ) {
	ksort( $hist );
	$byk   = array();
	$bytag = array();
	$prev  = null;
	foreach ( $hist as $d => $rows ) {
		if ( null !== $prev && ( ! $min || $d >= $min ) ) {
			foreach ( $rows as $tag => $exts ) {
				if ( $skip( $tag ) ) {
					continue;
				}
				foreach ( $exts as $ext => $n ) {
					$delta             = max( 0, $n - ( $prev[ $tag ][ $ext ] ?? 0 ) );   // version absente du relevé précédent : tout est nouveau
					$k                 = $month ? substr( $d, 0, 7 ) : $d;
					$byk[ $k ][ $ext ] = ( $byk[ $k ][ $ext ] ?? 0 ) + $delta;
					$bytag[ $tag ]     = ( $bytag[ $tag ] ?? 0 ) + $delta;
				}
			}
		}
		$prev = $rows;
	}
	krsort( $byk );
	arsort( $bytag );
	return array( $byk, $bytag );
}

// ---- Flathub : installations par jour (et par pays) ----
function mf_dl_flathub() {
	if ( MF_DL_FLATHUB === '' ) {
		return null;
	}
	$c = get_transient( 'mf_dl_fh' );
	if ( false !== $c ) {
		return $c;
	}
	$res = wp_remote_get( 'https://flathub.org/api/v2/stats/' . rawurlencode( MF_DL_FLATHUB ), array( 'timeout' => 15 ) );
	if ( is_wp_error( $res ) || wp_remote_retrieve_response_code( $res ) !== 200 ) {
		return null;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! isset( $j['installs_per_day'] ) ) {
		return null;
	}
	ksort( $j['installs_per_day'] );
	// distributions volontairement ignorées.
	$c = array(
		't'         => time(),
		'total'     => (int) ( $j['installs_total'] ?? 0 ),
		'days'      => $j['installs_per_day'],
		'countries' => $j['installs_per_country'] ?? array(),
	);
	set_transient( 'mf_dl_fh', $c, HOUR_IN_SECONDS );
	return $c;
}

// ---- Microsoft Store : acquisitions par jour (API analytics de l'Espace partenaires, 12 derniers mois) ----
// Identifiants Microsoft Entra à définir dans wp-config.php (jamais dans le snippet) : MF_MS_TENANT, MF_MS_CLIENT_ID, MF_MS_SECRET.
// Option : MF_MS_SECRET_EXPIRES ('AAAA-MM-JJ') pour être prévenu 30 jours avant l'expiration du secret.
// ponytail: une seule page de résultats (top=10000, largement assez pour 365 jours) ; pas de pagination.
function mf_dl_msstore() {
	if ( MF_DL_STORE === '' || ! defined( 'MF_MS_TENANT' ) || ! defined( 'MF_MS_CLIENT_ID' ) || ! defined( 'MF_MS_SECRET' ) ) {
		return 'config';
	}
	$c = get_transient( 'mf_dl_ms' );
	if ( false !== $c ) {
		return $c;
	}
	$tok = wp_remote_post(
		'https://login.microsoftonline.com/' . rawurlencode( MF_MS_TENANT ) . '/oauth2/token',
		array(
			'timeout' => 15,
			'body'    => array(
				'grant_type'    => 'client_credentials',
				'client_id'     => MF_MS_CLIENT_ID,
				'client_secret' => MF_MS_SECRET,
				'resource'      => 'https://manage.devcenter.microsoft.com',
			),
		)
	);
	if ( is_wp_error( $tok ) ) {
		$GLOBALS['mf_dl_ms_err'] = 'jeton : ' . $tok->get_error_message();
		return null; }
	$tj = json_decode( wp_remote_retrieve_body( $tok ), true );
	if ( wp_remote_retrieve_response_code( $tok ) !== 200 || empty( $tj['access_token'] ) ) {
		$GLOBALS['mf_dl_ms_err'] = 'jeton HTTP ' . wp_remote_retrieve_response_code( $tok ) . ' : ' . substr( $tj['error_description'] ?? '', 0, 250 );
		return null;
	}
	$at  = $tj['access_token'];
	$res = wp_remote_get(
		add_query_arg(
			array(
				'applicationId'    => MF_DL_STORE,
				'startDate'        => gmdate( 'm/d/Y', strtotime( '-365 days' ) ),
				'endDate'          => gmdate( 'm/d/Y' ),
				'aggregationLevel' => 'day',
				'top'              => 10000,
			),
			'https://manage.devcenter.microsoft.com/v1.0/my/analytics/appacquisitions'
		),
		array(
			'timeout' => 20,
			'headers' => array( 'Authorization' => 'Bearer ' . $at ),
		)
	);
	if ( is_wp_error( $res ) ) {
		$GLOBALS['mf_dl_ms_err'] = 'API : ' . $res->get_error_message();
		return null; }
	if ( wp_remote_retrieve_response_code( $res ) !== 200 ) {
		$GLOBALS['mf_dl_ms_err'] = 'API HTTP ' . wp_remote_retrieve_response_code( $res ) . ' : ' . substr( wp_strip_all_tags( wp_remote_retrieve_body( $res ) ), 0, 250 );
		return null;
	}
	$days = array();
	foreach ( json_decode( wp_remote_retrieve_body( $res ), true )['Value'] ?? array() as $row ) {
		$d = substr( $row['date'] ?? '', 0, 10 );
		if ( $d ) {
			$days[ $d ] = ( $days[ $d ] ?? 0 ) + (int) ( $row['acquisitionQuantity'] ?? 0 );
		}
	}
	ksort( $days );
	$c = array(
		't'    => time(),
		'days' => $days,
	);
	set_transient( 'mf_dl_ms', $c, HOUR_IN_SECONDS );
	return $c;
}

// Alerte si le secret client Microsoft expire dans moins de 30 jours (ou a expiré). Sans MF_MS_SECRET_EXPIRES, pas d'alerte.
function mf_dl_secret_warning() {
	if ( MF_DL_STORE === '' || ! defined( 'MF_MS_SECRET' ) || ! defined( 'MF_MS_SECRET_EXPIRES' ) ) {
		return '';
	}
	$exp  = MF_MS_SECRET_EXPIRES;
	$left = (int) floor( ( strtotime( $exp ) - time() ) / DAY_IN_SECONDS );
	if ( $left > 30 ) {
		return '';
	}
	return ( $left < 0 ? 'Le secret client Microsoft a expiré le ' . $exp : 'Le secret client Microsoft expire le ' . $exp . ' (dans ' . max( 0, $left ) . ' jours)' )
		. ' : créer un nouveau secret dans Entra (Certificats et secrets) et remplacer MF_MS_SECRET dans wp-config.php.';
}

// ================= Séries, tendances, résumé =================

// Séries quotidiennes [date => nombre] par canal ; $skip masque des fichiers ou des versions.
function mf_dl_series( $skip = null ) {
	$skip = $skip ? $skip : function () {
		return false;
	};
	$s    = array(
		'site'    => array(),
		'github'  => array(),
		'flathub' => array(),
		'store'   => array(),
	);
	foreach ( ( mf_dl_site()['d'] ?? array() ) as $d => $files ) {
		foreach ( $files as $name => $n ) {
			if ( ! $skip( $name ) ) {
				$s['site'][ $d ] = ( $s['site'][ $d ] ?? 0 ) + $n;
			}
		}
	}
	if ( mf_dl_github() ) {
		foreach ( mf_dl_gh_deltas( get_option( 'mf_dl_github_hist', array() ), $skip, '', false )[0] as $d => $exts ) {
			$s['github'][ $d ] = array_sum( $exts );
		}
	}
	if ( $f = mf_dl_flathub() ) {
		$s['flathub'] = $f['days'];
	}
	$m = mf_dl_msstore();
	if ( is_array( $m ) ) {
		$s['store'] = $m['days'];
	}
	return $s;
}

// Somme des $n jours qui se terminent à $end (inclus).
function mf_dl_window( $ser, $end, $n ) {
	$t = 0;
	for ( $i = 0; $i < $n; $i++ ) {
		$t += $ser[ gmdate( 'Y-m-d', strtotime( $end . ' -' . $i . ' day' ) ) ] ?? 0;
	}
	return $t;
}

function mf_dl_trend_txt( $last, $prev ) {
	if ( 0 === $last && 0 === $prev ) {
		return 'aucun mouvement';
	}
	if ( 0 === $prev ) {
		return '▲ nouveau';
	}
	$p = (int) round( ( $last - $prev ) * 100 / $prev );
	return ( $p > 0 ? '▲ +' . $p . ' %' : ( $p < 0 ? '▼ ' . $p . ' %' : '= stable' ) ) . ' vs 7 j précédents';
}

// 7 derniers jours par canal et comparaison avec les 7 jours précédents.
// Flathub et Microsoft Store ont quelques jours de retard : la fenêtre se termine à leur dernier jour connu.
function mf_dl_overview( $skip = null, $only = array( 'site', 'github', 'flathub', 'store' ) ) {
	$ser   = mf_dl_series( $skip );
	$today = wp_date( 'Y-m-d' );
	$lab   = array(
		'site'    => 'Site ' . mf_dl_host(),
		'github'  => 'GitHub (nouveaux)',
		'flathub' => 'Flathub',
		'store'   => 'Microsoft Store',
	);
	$ok    = array(
		'site'    => MF_DL_LOGS !== '',
		'github'  => MF_DL_GITHUB !== '' && count( get_option( 'mf_dl_github_hist', array() ) ) >= 2,
		'flathub' => ! empty( $ser['flathub'] ),
		'store'   => ! empty( $ser['store'] ),
	);
	$rows  = array();
	foreach ( $lab as $k => $label ) {
		if ( ! in_array( $k, $only, true ) || ! $ok[ $k ] ) {
			continue;
		}
		$end    = ( 'flathub' === $k || 'store' === $k ) ? array_key_last( $ser[ $k ] ) : $today;
		$last   = mf_dl_window( $ser[ $k ], $end, 7 );
		$prev   = mf_dl_window( $ser[ $k ], gmdate( 'Y-m-d', strtotime( $end . ' -7 day' ) ), 7 );
		$rows[] = array(
			'label' => $label,
			'last'  => $last,
			'prev'  => $prev,
			'end'   => $end,
			'trend' => mf_dl_trend_txt( $last, $prev ),
		);
	}
	return array( $rows, $ser );
}

// Résumé en HTML (tableaux, styles en ligne pour les messageries).
function mf_dl_digest_html() {
	[$rows] = mf_dl_overview();
	$td     = 'padding:8px 12px;border-bottom:1px solid #ddd;';
	$th     = 'padding:8px 12px;background:#f3f3f3;text-align:left;font-size:12px;text-transform:uppercase;color:#666;';
	$h      = '<div style="font-family:Arial,sans-serif;color:#222;max-width:600px"><h2 style="font-size:18px;margin:0 0 12px">' . esc_html( MF_DL_NAME ) . ' : les 7 derniers jours</h2>'
		. '<table style="border-collapse:collapse;width:100%;font-size:14px"><tr><th style="' . $th . '">Canal</th><th style="' . $th . 'text-align:right">7 jours</th><th style="' . $th . '">Tendance</th></tr>';
	foreach ( $rows as $r ) {
		$h .= '<tr><td style="' . $td . '">' . esc_html( $r['label'] ) . ( $r['end'] < wp_date( 'Y-m-d' ) ? '<br><small style="color:#888">données au ' . esc_html( wp_date( 'd/m', strtotime( $r['end'] ) ) ) . '</small>' : '' ) . '</td>'
			. '<td style="' . $td . 'text-align:right;font-size:18px"><b>' . (int) $r['last'] . '</b></td><td style="' . $td . 'color:#555">' . esc_html( $r['trend'] ) . '</td></tr>';
	}
	$h .= '</table>';
	if ( $g = mf_dl_github() ) {   // cumul GitHub (les « nouveaux » n'existent qu'à partir du 2e relevé)
		$sum = array();
		foreach ( $g['rows'] as $exts ) {
			foreach ( $exts as $ext => $n ) {
				$sum[ $ext ] = ( $sum[ $ext ] ?? 0 ) + $n;
			}
		}
		$h .= '<h3 style="font-size:14px;margin:20px 0 6px">GitHub : cumul des paquets installables</h3><table style="border-collapse:collapse;width:100%;font-size:14px"><tr>';
		foreach ( array( '.exe', '.zip', '.deb', 'AppImage', 'Total' ) as $c ) {
			$h .= '<th style="' . $th . 'text-align:right">' . $c . '</th>';
		}
		$h .= '</tr><tr>';
		foreach ( array( $sum['exe'] ?? 0, $sum['zip'] ?? 0, $sum['deb'] ?? 0, $sum['AppImage'] ?? 0, array_sum( $sum ) ) as $n ) {
			$h .= '<td style="' . $td . 'text-align:right">' . (int) $n . '</td>';
		}
		$h .= '</tr></table>' . ( count( get_option( 'mf_dl_github_hist', array() ) ) < 2 ? '<p style="font-size:12px;color:#888">Les nouveaux téléchargements GitHub seront disponibles dès le prochain relevé.</p>' : '' );
	}
	if ( $rp = mf_dl_repo() ) {   // forks, étoiles et clones : communauté, pas des téléchargements
		$line = array();
		foreach ( array(
			'forks' => 'forks',
			'stars' => 'étoiles',
		) as $k => $lab ) {
			$dd     = mf_dl_repo_diff( $rp['hist'], $k, 7 );
			$line[] = (int) $rp[ $k ] . ' ' . $lab . ( $dd ? ' (' . sprintf( '%+d', $dd ) . ' sur 7 j)' : '' );
		}
		if ( $rp['clones'] ) {
			$end    = array_key_last( $rp['clones'] );
			$line[] = mf_dl_window( mf_dl_clones_ser( $rp['clones'], 0 ), $end, 7 ) . ' clones sur 7 j (' . mf_dl_window( mf_dl_clones_ser( $rp['clones'], 1 ), $end, 7 ) . ' uniques par jour, cumulés)';
		}
		$h .= '<p style="font-size:13px;color:#555;margin:16px 0 0">Dépôt GitHub : ' . esc_html( implode( ' · ', $line ) ) . '</p>';
	}
	$w = array();
	if ( MF_DL_STORE !== '' && defined( 'MF_MS_SECRET' ) && mf_dl_msstore() === null ) {
		$w[] = 'Microsoft Store indisponible (' . ( $GLOBALS['mf_dl_ms_err'] ?? 'erreur inconnue' ) . ')';
	}
	if ( $x = mf_dl_secret_warning() ) {
		$w[] = $x;
	}
	foreach ( $w as $x ) {
		$h .= '<p style="border:1px solid #b26a00;color:#b26a00;border-radius:6px;padding:8px 12px;font-size:13px">⚠ ' . esc_html( $x ) . '</p>';
	}
	return $h . ( MF_DL_PAGE !== '' ? '<p style="margin-top:20px"><a href="' . esc_url( home_url( MF_DL_PAGE ) ) . '">Ouvrir le détail</a></p>' : '' ) . '</div>';
}

// ---- Tâches planifiées (WP-Cron) ----
// ponytail: les événements restent planifiés si le snippet est supprimé ; les retirer avec wp_clear_scheduled_hook('mf_dl_collect') et ('mf_dl_digest').
add_action(
	'init',
	function () {
		// Relevé GitHub quotidien même si personne ne regarde la page (sinon l'historique aurait des trous).
		if ( ! wp_next_scheduled( 'mf_dl_collect' ) ) {
			wp_schedule_event( time(), 'daily', 'mf_dl_collect' );
		}
		// Résumé par e-mail chaque lundi à 8 h.
		if ( ! wp_next_scheduled( 'mf_dl_digest' ) ) {
			wp_schedule_event( strtotime( 'next monday 08:00' ), 'weekly', 'mf_dl_digest' );
		}
	}
);
add_action(
	'mf_dl_collect',
	function () {
		delete_transient( 'mf_dl_gh' );
		mf_dl_github();
		delete_transient( 'mf_dl_repo' );
		mf_dl_repo();
	}
);
add_action(
	'mf_dl_digest',
	function () {
		foreach ( array( 'mf_dl_site2', 'mf_dl_gh', 'mf_dl_repo', 'mf_dl_fh', 'mf_dl_ms' ) as $k ) {
			delete_transient( $k );
		}
		wp_mail( get_option( 'admin_email' ), 'Téléchargements ' . MF_DL_NAME . ' : résumé de la semaine', mf_dl_digest_html(), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
);

// ---- Export CSV (administrateurs, lien avec jeton de sécurité) ----
add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_GET['mf_csv'] ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'mf_csv' ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="telechargements-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$o = fopen( 'php://output', 'w' );
		fwrite( $o, "\xEF\xBB\xBF" );   // BOM : Excel lit correctement l'UTF-8
		$put = function ( $row ) use ( $o ) {
			fputcsv( $o, $row, ';', '"', '' );
		};
		$put( array( 'source', 'date', 'detail', 'nombre' ) );
		foreach ( ( mf_dl_site()['d'] ?? array() ) as $d => $files ) {
			foreach ( $files as $n => $v ) {
				$put( array( 'site', $d, $n, $v ) );
			}
		}
		if ( $g = mf_dl_github() ) {
			foreach ( $g['rows'] as $tag => $exts ) {
				foreach ( $exts as $ext => $n ) {
					$put( array( 'github-cumul', wp_date( 'Y-m-d', $g['t'] ), $tag . ' ' . $ext, $n ) );
				}
			}
			foreach ( mf_dl_gh_deltas(
				get_option( 'mf_dl_github_hist', array() ),
				function () {
					return false; },
				'',
				false
			)[0] as $d => $exts ) {
				foreach ( $exts as $ext => $n ) {
					$put( array( 'github-nouveaux', $d, $ext, $n ) );
				}
			}
		}
		if ( $f = mf_dl_flathub() ) {
			foreach ( $f['days'] as $d => $n ) {
				$put( array( 'flathub', $d, 'installations', $n ) );
			}
		}
		$m = mf_dl_msstore();
		if ( is_array( $m ) ) {
			foreach ( $m['days'] as $d => $n ) {
				$put( array( 'microsoft-store', $d, 'acquisitions', $n ) );
			}
		}
		if ( $rp = mf_dl_repo() ) {
			foreach ( $rp['hist'] as $d => $v ) {
				$put( array( 'github-depot', $d, 'forks', $v['forks'] ) );
				$put( array( 'github-depot', $d, 'etoiles', $v['stars'] ) );
			}
			foreach ( $rp['clones'] as $d => $v ) {
				$put( array( 'github-depot', $d, 'clones', $v[0] ) );
				$put( array( 'github-depot', $d, 'clones-uniques', $v[1] ) );
			}
		}
		exit;
	}
);

// ================= Présentation =================

function mf_dl_css() {
	return '<style>
.mf-dl{--b:rgba(128,128,128,.28);--m:rgba(128,128,128,.95);font-variant-numeric:tabular-nums}
.mf-dl .mf-card{border:1px solid var(--b);border-radius:12px;padding:1.25rem 1.5rem;margin:0 0 1.5rem}
.mf-dl .mf-hd{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:.4rem 1rem;margin-bottom:1rem}
.mf-dl h2{margin:0;font-size:1.35rem}
.mf-dl h3{margin:1.4rem 0 .5rem;font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:var(--m)}
.mf-dl .mf-meta{font-size:.82rem;color:var(--m)}
.mf-dl .mf-meta a{margin-left:.6rem}
.mf-dl .mf-badge{display:inline-block;padding:0 .5rem;border-radius:99px;font-size:.72rem;margin-left:.4rem;border:1px solid}
.mf-dl .fresh{color:#2e7d32}.mf-dl .cache{color:#b26a00}
.mf-dl .mf-kpis{display:flex;flex-wrap:wrap;gap:.75rem}
.mf-dl .mf-kpi{flex:1 1 150px;border:1px solid var(--b);border-radius:10px;padding:.7rem 1rem}
.mf-dl .mf-kpi b{display:block;font-size:1.8rem;line-height:1.15}
.mf-dl .mf-kpi span{font-size:.8rem;color:var(--m)}
.mf-dl .mf-kpi em{display:block;font-style:normal;font-size:.78rem;margin-top:.3rem;color:var(--m)}
.mf-dl .mf-tw{overflow-x:auto}
.mf-dl table{width:100%;border-collapse:collapse;font-size:.92rem;margin:0}
.mf-dl th,.mf-dl td{padding:.45rem .7rem;border:0;border-bottom:1px solid var(--b);text-align:left}
.mf-dl th{font-size:.74rem;text-transform:uppercase;letter-spacing:.05em;color:var(--m);font-weight:600}
.mf-dl .n{text-align:right}
.mf-dl tbody tr:nth-child(even){background:rgba(128,128,128,.07)}
.mf-dl tfoot td{font-weight:700;border-top:2px solid var(--b);border-bottom:0}
.mf-dl .mf-note{font-size:.82rem;color:var(--m);margin:.6rem 0 0}
.mf-dl .mf-spark{display:block;width:100%;height:56px;margin-top:1rem;color:#3b6fb6}
.mf-dl .mf-warn{border:1px solid #b26a00;color:#b26a00;border-radius:10px;padding:.7rem 1rem;margin:0 0 1.5rem;font-size:.9rem}
.mf-dl details{margin-top:1.4rem}
.mf-dl summary{cursor:pointer;font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:var(--m);font-weight:600;margin-bottom:.6rem}
</style>';
}

function mf_dl_card( $title, $meta, $body ) {
	return '<section class="mf-card"><div class="mf-hd"><h2>' . esc_html( $title ) . '</h2>' . $meta . '</div>' . $body . '</section>';
}

// Date de dernière collecte + état (frais = moins de 5 min, sinon issu du cache).
function mf_dl_meta( $t, $admin ) {
	$age = time() - $t;
	$m   = '<span class="mf-meta">Dernière collecte : ' . esc_html( wp_date( 'd/m/Y H:i', $t ) ) . ' (' . ( $age < 60 ? 'à l’instant' : 'il y a ' . esc_html( human_time_diff( $t ) ) ) . ')'
		. '<span class="mf-badge ' . ( $age < 300 ? 'fresh">frais' : 'cache">cache' ) . '</span>';
	if ( $admin ) {
		$m .= '<a href="' . esc_url( add_query_arg( 'mf_refresh', 1 ) ) . '">Actualiser</a>';
	}
	return $m . '</span>';
}

// $k = liste de [valeur, libellé, sous-texte facultatif].
function mf_dl_kpis( $k ) {
	$o = '<div class="mf-kpis">';
	foreach ( $k as $x ) {
		$o .= '<div class="mf-kpi"><b>' . ( is_numeric( $x[0] ) ? number_format_i18n( $x[0] ) : esc_html( $x[0] ) ) . '</b><span>' . esc_html( $x[1] ) . '</span>'
			. ( isset( $x[2] ) ? '<em>' . esc_html( $x[2] ) . '</em>' : '' ) . '</div>';
	}
	return $o . '</div>';
}

function mf_dl_table( $head, $rows, $foot = null, $txt = 1 ) {
	// $txt = nombre de colonnes texte (alignées à gauche)
	$cell = function ( $c, $i, $tag ) use ( $txt ) {
		return '<' . $tag . ( $i >= $txt ? ' class="n"' : '' ) . '>' . ( is_int( $c ) ? number_format_i18n( $c ) : esc_html( $c ) ) . '</' . $tag . '>';
	};
	$o    = '<div class="mf-tw"><table><thead><tr>';
	foreach ( $head as $i => $c ) {
		$o .= $cell( $c, $i, 'th' );
	}
	$o .= '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$o .= '<tr>';
		foreach ( array_values( $r ) as $i => $c ) {
			$o .= $cell( $c, $i, 'td' );
		}
		$o .= '</tr>';
	}
	$o .= '</tbody>';
	if ( $foot ) {
		$o .= '<tfoot><tr>';
		foreach ( $foot as $i => $c ) {
			$o .= $cell( $c, $i, 'td' );
		}
		$o .= '</tr></tfoot>';
	}
	return $o . '</table></div>';
}

// Mini-graphique en barres des $n derniers jours (SVG, sans bibliothèque).
function mf_dl_spark( $ser, $end, $n = 30 ) {
	$vals = array();
	for ( $i = $n - 1; $i >= 0; $i-- ) {
		$d          = gmdate( 'Y-m-d', strtotime( $end . ' -' . $i . ' day' ) );
		$vals[ $d ] = (int) ( $ser[ $d ] ?? 0 );
	}
	$max = max( max( $vals ), 1 );
	$w   = 300 / $n;
	$o   = '<svg class="mf-spark" viewBox="0 0 300 44" preserveAspectRatio="none" role="img" aria-label="Évolution sur ' . $n . ' jours">';
	$i   = 0;
	foreach ( $vals as $d => $v ) {
		$h  = $v ? max( 2, round( $v / $max * 40 ) ) : 1;
		$o .= '<rect x="' . round( $i * $w + 0.5, 1 ) . '" y="' . ( 42 - $h ) . '" width="' . round( $w - 1, 1 ) . '" height="' . $h . '" fill="currentColor" opacity="' . ( $v ? '.8' : '.2' ) . '"><title>' . esc_html( $d ) . ' : ' . $v . '</title></rect>';
		++$i;
	}
	return $o . '</svg><p class="mf-note">' . $n . ' derniers jours (au ' . esc_html( wp_date( 'd/m', strtotime( $end ) ) ) . '), maximum ' . $max . ' par jour.</p>';
}

// ================= Shortcode =================

add_shortcode(
	'mf_dl_stats',
	function ( $atts ) {
		// Paramètres : public="1" (visible de tous), exclude="Dev_Test,Beta" (fichiers ou versions masqués),
		// days="30" (période), group="day|month|none" (détail ; défaut : day en privé, month en public),
		// sources="site,github,flathub,store" (sections affichées ; défaut : toutes), overview="0" (masque la vue d'ensemble et la répartition)
		$a      = shortcode_atts(
			array(
				'public'   => 0,
				'exclude'  => '',
				'days'     => 0,
				'group'    => '',
				'sources'  => 'site,github,flathub,store',
				'overview' => 1,
			),
			$atts
		);
		$public = (bool) $a['public'];
		$admin  = current_user_can( 'manage_options' );
		if ( ! $public && ! $admin ) {
			return '';   // sinon admin seulement
		}
		if ( $admin && isset( $_GET['mf_refresh'] ) ) {   // bouton « Actualiser » : vide le cache (admin seulement, sans danger)
			foreach ( array( 'mf_dl_site2', 'mf_dl_gh', 'mf_dl_repo', 'mf_dl_fh', 'mf_dl_ms' ) as $k ) {
				delete_transient( $k );
			}
		}
		$group = in_array( $a['group'], array( 'day', 'month', 'none' ), true ) ? $a['group'] : ( $public ? 'month' : 'day' );
		$ex    = array_filter( array_map( 'trim', explode( ',', $a['exclude'] ) ) );
		$days  = (int) $a['days'];
		$min   = $days > 0 ? gmdate( 'Y-m-d', strtotime( '-' . $days . ' days' ) ) : '';
		$per   = $days > 0 ? ' sur ' . $days . ' j' : '';
		$src   = array_map( 'trim', explode( ',', $a['sources'] ) );
		$on    = array(
			'site'    => MF_DL_LOGS,
			'github'  => MF_DL_GITHUB,
			'flathub' => MF_DL_FLATHUB,
			'store'   => MF_DL_STORE,
		);
		$src   = array_values(
			array_filter(
				$src,
				function ( $k ) use ( $on ) {
					return ( $on[ $k ] ?? '' ) !== '';
				}
			)
		);   // sources désactivées (constante vide)
		$skip  = function ( $name ) use ( $ex ) {
			foreach ( $ex as $x ) {
				if ( stripos( $name, $x ) !== false ) {
					return true;
				}
			}
			return false;
		};
		$today = wp_date( 'Y-m-d' );
		$out   = '';
		$plat  = array(
			'Windows' => array(),
			'Linux'   => array(),
		);   // alimenté par chaque section pour la répartition finale

		// ---- Alerte d'expiration du secret Microsoft (admin) ----
		if ( $admin && ( $w = mf_dl_secret_warning() ) ) {
			$out .= '<div class="mf-warn">⚠ ' . esc_html( $w ) . '</div>';
		}

		// ---- Résumé envoyé à la demande (admin) ----
		if ( $admin && isset( $_GET['mf_digest'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'mf_digest' ) ) {
			$sent = wp_mail( get_option( 'admin_email' ), 'Téléchargements ' . MF_DL_NAME . ' : résumé', mf_dl_digest_html(), array( 'Content-Type: text/html; charset=UTF-8' ) );
			$out .= '<div class="mf-warn">' . ( $sent ? 'Résumé remis au serveur de messagerie pour l’adresse de l’administrateur du site (vérifier aussi les courriers indésirables).' : 'Échec : le serveur de messagerie a refusé le message.' ) . '</div>';
		}

		// ---- Vue d'ensemble ----
		if ( $a['overview'] ) {
			[$ov] = mf_dl_overview( $skip, $src );
			$k    = array();
			foreach ( $ov as $r ) {
				$k[] = array( $r['last'], $r['label'] . ' · 7 jours' . ( $r['end'] < $today ? ' (au ' . wp_date( 'd/m', strtotime( $r['end'] ) ) . ')' : '' ), $r['trend'] );
			}
			$meta = '';
			if ( $admin ) {
				$meta = '<span class="mf-meta"><a href="' . esc_url( wp_nonce_url( add_query_arg( 'mf_csv', 1 ), 'mf_csv' ) ) . '">Exporter en CSV</a>'
					. '<a href="' . esc_url( wp_nonce_url( add_query_arg( 'mf_digest', 1 ), 'mf_digest' ) ) . '">Envoyer le résumé par e-mail</a></span>';
			}
			$out .= mf_dl_card( 'Vue d’ensemble', $meta, mf_dl_kpis( $k ) . '<p class="mf-note">Les canaux mesurent des choses différentes (téléchargements, installations, acquisitions) et ne s’additionnent pas. Flathub et Microsoft Store ont quelques jours de retard.</p>' );
		}

		// ---- Site (journaux du serveur) ----
		if ( in_array( 'site', $src, true ) ) {
			$c    = mf_dl_site();
			$tot  = array();
			$rows = array();
			$sser = array();
			foreach ( $c['d'] as $d => $files ) {
				foreach ( $files as $name => $n ) {
					if ( $skip( $name ) ) {
						continue;
					}
					$sser[ $d ] = ( $sser[ $d ] ?? 0 ) + $n;
					if ( $min && $d < $min ) {
						continue;
					}
					$tot[ $name ]        = ( $tot[ $name ] ?? 0 ) + $n;
					$k                   = 'month' === $group ? substr( $d, 0, 7 ) : $d;
					$rows[ $k ][ $name ] = ( $rows[ $k ][ $name ] ?? 0 ) + $n;
				}
			}
			arsort( $tot );
			$plat['Windows']['Site'] = array_sum( $tot );
			$body                    = mf_dl_kpis( array( array( array_sum( $tot ), 'téléchargements' . $per ) ) ) . mf_dl_spark( $sser, $today );
			$body                   .= '<h3>Par fichier</h3>' . mf_dl_table( array( 'Fichier', 'Téléchargements' ), array_map( null, array_keys( $tot ), array_values( $tot ) ), array( 'Total', array_sum( $tot ) ) );
			if ( 'none' !== $group ) {
				$r = array();
				foreach ( $rows as $k => $files ) {
					foreach ( $files as $name => $n ) {
						$r[] = array( $k, $name, $n );
					}
				}
				$body .= '<h3>' . ( 'month' === $group ? 'Par mois' : 'Par jour' ) . '</h3>' . mf_dl_table( array( 'month' === $group ? 'Mois' : 'Date', 'Fichier', 'Téléchargements' ), $r, null, 2 );
				if ( ! $public ) {   // origine des téléchargements (référents), agrégée par domaine
					$refs = array();
					foreach ( $c['r'] as $d => $labs ) {
						if ( $min && $d < $min ) {
							continue;
						}
						foreach ( $labs as $lab => $files ) {
							foreach ( $files as $name => $n ) {
								if ( ! $skip( $name ) ) {
																$refs[ $lab ] = ( $refs[ $lab ] ?? 0 ) + $n;
								}
							}
						}
					}
					arsort( $refs );
					$rt = array_sum( $refs );
					$r  = array();
					foreach ( array_slice( $refs, 0, 15, true ) as $lab => $n ) {
						$r[] = array( $lab, $n, number_format_i18n( $n * 100 / max( 1, $rt ), 1 ) . ' %' );
					}
					$body .= '<details><summary>D’où viennent les téléchargements (' . count( $refs ) . ' origines)</summary>' . mf_dl_table( array( 'Origine', 'Téléchargements', 'Part' ), $r )
						. '<p class="mf-note">Page ou site d’origine du lien, agrégé par domaine (15 premiers).</p></details>';
				}
			}
			$body .= '<p class="mf-note">Source : journaux du serveur. Robots écartés ; un seul comptage par visiteur, fichier et jour (les reprises de téléchargement ne sont plus comptées en double).'
				. ( $admin ? ' Filtrage sur toute la période : ' . (int) $c['meta']['raw'] . ' requêtes brutes, ' . (int) $c['meta']['bots'] . ' robots et ' . (int) $c['meta']['dups'] . ' doublons écartés.' : '' ) . '</p>';
			$out  .= mf_dl_card( 'Site ' . mf_dl_host(), mf_dl_meta( $c['t'], $admin ), $body );
		}

		// ---- GitHub (cumul par version + nouveaux téléchargements entre relevés) ----
		if ( in_array( 'github', $src, true ) ) {
			$g = mf_dl_github();
			if ( null === $g ) {
				$out .= mf_dl_card( 'GitHub', '', '<p class="mf-note">Données GitHub indisponibles pour le moment.</p>' );
			} else {
				$cols = array(
					'exe'      => 'Installateur .exe',
					'zip'      => 'Portable .zip',
					'deb'      => '.deb',
					'AppImage' => 'AppImage',
				);
				$tab  = array();
				$sum  = array();
				foreach ( $g['rows'] as $tag => $exts ) {
					if ( $skip( $tag ) ) {
						continue;
					}
					foreach ( $exts as $ext => $n ) {
						$tab[ $tag ][ $ext ] = $n;
						$sum[ $ext ]         = ( $sum[ $ext ] ?? 0 ) + $n;
					}
				}
				$plat['Windows']['GitHub'] = ( $sum['exe'] ?? 0 ) + ( $sum['zip'] ?? 0 );
				$plat['Linux']['GitHub']   = ( $sum['deb'] ?? 0 ) + ( $sum['AppImage'] ?? 0 );
				$hist                      = get_option( 'mf_dl_github_hist', array() );
				[$delta, $bytag]           = mf_dl_gh_deltas( $hist, $skip, $min, 'month' === $group );
				$new                       = array_sum( $bytag );
				$kpis                      = array( array( array_sum( $sum ), 'téléchargements cumulés' ) );
				if ( count( $hist ) >= 2 ) {
					$kpis[] = array( $new, 'nouveaux' . ( $per ? $per : ' depuis le premier relevé' ) );
					// part de la dernière version stable parmi les nouveaux téléchargements.
					$stable = array_filter(
						array_keys( $g['rows'] ),
						function ( $t ) {
							return strpos( $t, '-' ) === false;
						}
					);
					usort(
						$stable,
						function ( $x, $y ) {
							return version_compare( ltrim( $y, 'v' ), ltrim( $x, 'v' ) );
						}
					);
					if ( $stable && $new > 0 ) {
						$kpis[] = array( number_format_i18n( ( $bytag[ $stable[0] ] ?? 0 ) * 100 / $new, 0 ) . ' %', 'des nouveaux téléchargements : ' . $stable[0] . ' (dernière stable)' );
					}
				}
				$body = mf_dl_kpis( $kpis );
				if ( count( $hist ) >= 2 ) {
					$body .= mf_dl_spark( array_map( 'array_sum', mf_dl_gh_deltas( $hist, $skip, '', false )[0] ), $today );
				}

				if ( 'none' !== $group ) {
					$body .= '<h3>Nouveaux téléchargements (écart entre relevés)</h3>';
					if ( count( $hist ) < 2 ) {
						$body .= '<p class="mf-note">Historique en cours de constitution (premier relevé le ' . esc_html( wp_date( 'd/m/Y', strtotime( array_key_first( $hist ) ) ) ) . '). Les nouveaux téléchargements apparaîtront dès le relevé suivant.</p>';
					} else {
						$r = array();
						foreach ( $delta as $k => $v ) {
							$row = array( $k );
							foreach ( $cols as $ext => $label ) {
								$row[] = (int) ( $v[ $ext ] ?? 0 );
							}
							$row[] = array_sum( $v );
							$r[]   = $row;
						}
						$body .= mf_dl_table( array_merge( array( 'month' === $group ? 'Mois' : 'Relevé du' ), array_values( $cols ), array( 'Total' ) ), $r );
						$body .= '<p class="mf-note">Un relevé par jour : les téléchargements sont attribués à la date du relevé qui les constate.</p>';
						$r     = array();
						foreach ( array_slice( $bytag, 0, 8, true ) as $tag => $n ) {
							$r[] = array( $tag, $n, number_format_i18n( $n * 100 / max( 1, $new ), 1 ) . ' %' );
						}
						$body .= '<h3>Versions téléchargées récemment</h3>' . mf_dl_table( array( 'Version', 'Nouveaux téléchargements', 'Part' ), $r );
					}
					$r = array();
					foreach ( $tab as $tag => $v ) {
						$row = array( $tag );
						foreach ( $cols as $ext => $label ) {
							$row[] = (int) ( $v[ $ext ] ?? 0 );
						}
						$row[] = array_sum( $v );
						$r[]   = $row;
					}
					$foot = array( 'Total' );
					foreach ( $cols as $ext => $label ) {
						$foot[] = (int) ( $sum[ $ext ] ?? 0 );
					}
					$foot[] = array_sum( $sum );
					$body  .= '<h3>Cumul par version</h3>' . mf_dl_table( array_merge( array( 'Version' ), array_values( $cols ), array( 'Total' ) ), $r, $foot );
				}
				$body .= '<p class="mf-note">Paquets installables uniquement (sans sommes de contrôle, signatures ni fichiers de synchronisation).</p>';
				$out  .= mf_dl_card( 'GitHub', mf_dl_meta( $g['t'], $admin ), $body );
			}
		}

		// ---- Dépôt GitHub (forks, étoiles, clones) ----
		$rp = in_array( 'github', $src, true ) ? mf_dl_repo() : null;
		if ( in_array( 'github', $src, true ) && ! $rp && $admin ) {
			$out .= mf_dl_card( 'Dépôt GitHub', '', '<p class="mf-note">Forks, étoiles et clones indisponibles pour le moment (API GitHub).</p>' );
		}
		if ( $rp ) {
			$k = array();
			foreach ( array(
				'forks' => 'forks',
				'stars' => 'étoiles',
			) as $key => $lab ) {
				$dd  = mf_dl_repo_diff( $rp['hist'], $key, 30 );
				$k[] = array( $rp[ $key ], $lab, null === $dd ? null : sprintf( '%+d sur 30 j', $dd ) );
			}
			$body = '';
			if ( $admin && $rp['clones'] ) {   // les clones ne sont jamais montrés dans la version publique
				$end  = array_key_last( $rp['clones'] );
				$cl   = mf_dl_clones_ser( $rp['clones'], 0 );
				$un   = mf_dl_clones_ser( $rp['clones'], 1 );
				$last = mf_dl_window( $cl, $end, 7 );
				$prev = mf_dl_window( $cl, gmdate( 'Y-m-d', strtotime( $end . ' -7 day' ) ), 7 );
				$k[]  = array( $last, 'clones · 7 jours (au ' . wp_date( 'd/m', strtotime( $end ) ) . ')', count( $cl ) >= 14 ? mf_dl_trend_txt( $last, $prev ) : null );
				$k[]  = array( mf_dl_window( $un, $end, 7 ), 'visiteurs uniques par jour · 7 jours', 'somme des jours' );
				$body = mf_dl_kpis( $k ) . mf_dl_spark( $cl, $end );
				if ( 'none' !== $group ) {
					$r = array();
					foreach ( array_reverse( $rp['clones'], true ) as $d => $v ) {
						$r[] = array( $d, $v[0], $v[1] );
					}
					$body .= '<details><summary>Clones par jour (' . count( $r ) . ' jours)</summary>' . mf_dl_table( array( 'Jour', 'Clones', 'Uniques' ), $r ) . '</details>';
				}
			} else {
				$body = mf_dl_kpis( $k );
			}
			if ( $admin && ! $rp['token'] ) {
				$body .= '<p class="mf-note">Clones non relevés : définir MF_GH_TOKEN dans wp-config.php (jeton GitHub avec la permission Administration en lecture seule sur le dépôt).</p>';
			} elseif ( $admin && '' !== $rp['err'] ) {
				$body .= '<p class="mf-note">Clones indisponibles : ' . esc_html( $rp['err'] ) . '</p>';
			}
			$body .= '<p class="mf-note">Forks et étoiles : API publique de GitHub. Les clones viennent surtout de développeurs et d’intégration continue : ce ne sont pas des téléchargements. GitHub ne garde que 14 jours de clones, d’où le relevé quotidien.</p>';
			$out  .= mf_dl_card( 'Dépôt GitHub', mf_dl_meta( $rp['t'], $admin ), $body );
		}

		// ---- Flathub (installations par jour et par pays) ----
		if ( in_array( 'flathub', $src, true ) ) {
			$f = mf_dl_flathub();
			if ( null === $f ) {
				$out .= mf_dl_card( 'Flathub', '', '<p class="mf-note">Données Flathub indisponibles pour le moment.</p>' );
			} else {
				$rows = array();
				foreach ( $f['days'] as $d => $n ) {
					if ( $min && $d < $min ) {
						continue;
					}
					$k          = 'month' === $group ? substr( $d, 0, 7 ) : $d;
					$rows[ $k ] = ( $rows[ $k ] ?? 0 ) + $n;
				}
				krsort( $rows );
				$plat['Linux']['Flathub'] = $min ? array_sum( $rows ) : $f['total'];
				$body                     = mf_dl_kpis( array( array( $min ? array_sum( $rows ) : $f['total'], 'installations' . $per ), array( array_sum( array_slice( $f['days'], -7 ) ), '7 derniers jours' ) ) )
					. mf_dl_spark( $f['days'], array_key_last( $f['days'] ) );
				if ( 'none' !== $group ) {
					$body .= '<h3>' . ( 'month' === $group ? 'Par mois' : 'Par jour' ) . '</h3>'
						. mf_dl_table( array( 'month' === $group ? 'Mois' : 'Jour', 'Installations' ), array_map( null, array_keys( $rows ), array_values( $rows ) ) );
					if ( ! empty( $f['countries'] ) ) {   // tableau dépliable, cumul non filtré par days
						$cc = $f['countries'];
						arsort( $cc );
						$ct = array_sum( $cc );
						$r  = array();
						foreach ( $cc as $code => $n ) {
							if ( ! $n ) {
								continue;
							}
							$name = class_exists( 'Locale' ) ? Locale::getDisplayRegion( '-' . $code, 'fr' ) : $code;
							$r[]  = array( $name ? $name : $code, (int) $n, number_format_i18n( $n * 100 / $ct, 1 ) . ' %' );
						}
						$body .= '<details><summary>Installations par pays (' . count( $r ) . ' pays)</summary>' . mf_dl_table( array( 'Pays', 'Installations', 'Part' ), $r )
							. '<p class="mf-note">Cumul depuis la publication, non filtré par période.</p></details>';
					}
				}
				$out .= mf_dl_card( 'Flathub', mf_dl_meta( $f['t'], $admin ), $body );
			}
		}

		// ---- Microsoft Store (acquisitions par jour) ----
		if ( in_array( 'store', $src, true ) ) {
			$m = mf_dl_msstore();
			if ( 'config' === $m ) {
				if ( $admin ) {
					$out .= mf_dl_card( 'Microsoft Store', '', '<p class="mf-note">Non configuré : définir MF_MS_TENANT, MF_MS_CLIENT_ID et MF_MS_SECRET dans wp-config.php (application Microsoft Entra liée à l’Espace partenaires, rôle Responsable).</p>' );
				}
			} elseif ( null === $m ) {
				$out .= mf_dl_card(
					'Microsoft Store',
					'',
					'<p class="mf-note">Données Microsoft Store indisponibles pour le moment.'
					. ( $admin && ! empty( $GLOBALS['mf_dl_ms_err'] ) ? '<br>Détail (admin) : ' . esc_html( $GLOBALS['mf_dl_ms_err'] ) : '' ) . '</p>'
				);
			} else {
				$rows = array();
				foreach ( $m['days'] as $d => $n ) {
					if ( $min && $d < $min ) {
						continue;
					}
					$k          = 'month' === $group ? substr( $d, 0, 7 ) : $d;
					$rows[ $k ] = ( $rows[ $k ] ?? 0 ) + $n;
				}
				krsort( $rows );
				$plat['Windows']['Microsoft Store'] = array_sum( $rows );
				$body                               = mf_dl_kpis( array( array( array_sum( $rows ), 'acquisitions' . ( $per ? $per : ' sur 12 mois' ) ), array( array_sum( array_slice( $m['days'], -7 ) ), '7 derniers jours' ) ) );
				if ( $m['days'] ) {
					$body .= mf_dl_spark( $m['days'], array_key_last( $m['days'] ) );
				}
				if ( 'none' !== $group ) {
					$body .= '<h3>' . ( 'month' === $group ? 'Par mois' : 'Par jour' ) . '</h3>'
						. mf_dl_table( array( 'month' === $group ? 'Mois' : 'Jour', 'Acquisitions' ), array_map( null, array_keys( $rows ), array_values( $rows ) ) );
				}
				$out .= mf_dl_card( 'Microsoft Store', mf_dl_meta( $m['t'], $admin ), $body );
			}
		}

		// ---- Répartition Windows / Linux (ordres de grandeur) ----
		if ( $a['overview'] && 'none' !== $group ) {
			$all = array_sum( array_map( 'array_sum', $plat ) );
			if ( $all > 0 ) {
				$r = array();
				foreach ( $plat as $os => $chan ) {
					if ( ! $chan ) {
						continue;
					}
					$det = array();
					foreach ( $chan as $name => $n ) {
						$det[] = $name . ' ' . number_format_i18n( $n );
					}
					$r[] = array( $os, implode( ' · ', $det ), array_sum( $chan ), number_format_i18n( array_sum( $chan ) * 100 / $all, 1 ) . ' %' );
				}
				$out .= mf_dl_card(
					'Répartition Windows / Linux',
					'',
					mf_dl_table( array( 'Plateforme', 'Détail par canal', 'Total', 'Part' ), $r, null, 2 )
					. '<p class="mf-note">Ordres de grandeur : les canaux n’ont ni la même mesure ni la même période (journaux du site, cumul GitHub, installations Flathub, acquisitions Microsoft Store).</p>'
				);
			}
		}
		return mf_dl_css() . '<div class="mf-dl">' . $out . '</div>';
	}
);
