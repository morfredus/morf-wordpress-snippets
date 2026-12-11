# morf Download Stats

> Fait partie de [morf-wordpress-snippets](../README.fr.md). English : [README.md](README.md)

Shortcode `[mf_dl_stats]` : statistiques de téléchargement d'un logiciel, réunies depuis les endroits où il est distribué (votre site, les releases GitHub, Flathub, le Microsoft Store) et affichées sur une seule page WordPress. Résumé hebdomadaire par e-mail et export CSV inclus.

## Pourquoi

Je distribue une application de bureau gratuite par plusieurs canaux, et le logiciel lui-même n'envoie aucune statistique. Chaque canal ne donne qu'une partie du tableau, chez lui et à sa façon :

- les journaux de mon site comptent toutes les requêtes, robots et reprises de téléchargement compris ;
- GitHub ne fournit que des compteurs cumulés par fichier, jamais « les téléchargements de la semaine » ;
- Flathub et le Microsoft Store ont chacun leur tableau de bord, avec quelques jours de retard.

Je voulais une seule page qui répond à « est-ce que quelqu'un le télécharge, et d'où ? » sans ouvrir quatre onglets, des chiffres honnêtes (robots écartés, un seul comptage par visiteur, fichier et jour), et un e-mail chaque semaine pour ne pas dépendre de ma mémoire. Ce snippet est cette page.

## Ce que fait le snippet

- **Site** : lit les journaux Apache (format `combined`, `.gz` accepté) et compte les téléchargements réussis des fichiers situés sous `MF_DL_PATH`. Les robots sont écartés (user-agent) et un visiteur compte une fois par fichier et par jour. Les adresses IP ne servent qu'à retirer les doublons : elles ne sont ni stockées ni affichées.
- **GitHub** : lit les compteurs de téléchargement des paquets installables (`.exe`, `.zip`, `.deb`, `AppImage`) par version. GitHub ne donne que des compteurs cumulés : le snippet garde un relevé par jour et affiche l'écart entre deux relevés comme « nouveaux téléchargements ».
- **Flathub** : installations par jour et par pays.
- **Dépôt GitHub** (même réglage `MF_DL_GITHUB`) : forks et étoiles avec leur variation sur 30 jours, via l'API publique. Avec un jeton facultatif, aussi les **clones** (administrateurs uniquement) : clones et visiteurs uniques par jour sur les 7 derniers jours, tendance, tableau par jour. Les clones viennent surtout de développeurs et d'intégration continue, ce ne sont pas des téléchargements, et GitHub n'en garde que 14 jours : le snippet en relève donc un par jour.
- **Microsoft Store** : acquisitions par jour sur les 12 derniers mois (API d'analyse de l'Espace partenaires).
- **Vue d'ensemble** : 7 derniers jours par canal comparés aux 7 jours précédents, et une répartition Windows / Linux approximative.
- **Administrateurs uniquement** : l'origine des téléchargements (domaines référents, 15 premiers), un bouton **Actualiser**, un **export CSV**, un **résumé par e-mail** à la demande, et une alerte quand le secret Microsoft va expirer.
- **Résumé hebdomadaire par e-mail** à l'adresse de l'administrateur du site, le lundi à 8 h (WP-Cron), et un relevé GitHub quotidien même si personne n'ouvre la page.

Chaque source est **désactivée tant que son réglage est vide**. N'utilisez que celles dont vous avez besoin.

## Réglages

En haut du fichier, dans le bloc `Configuration`. Chaque valeur peut aussi être définie dans `wp-config.php` avec `define()`, avant l'exécution du snippet, ce qui garde vos valeurs hors du code lors d'une mise à jour.

| Réglage | Rôle | Exemple |
| --- | --- | --- |
| `MF_DL_NAME` | Nom du logiciel (titres, e-mails) | `'Mon logiciel'` |
| `MF_DL_LOGS` | Fichiers de journaux Apache (glob), `.gz` accepté. Vide = source site désactivée | `'/home/utilisateur/logs/mon-site.fr*'` |
| `MF_DL_PATH` | Dossier de votre site qui héberge les fichiers | `'/telechargements/'` |
| `MF_DL_EXT` | L'unique extension comptée dans les journaux | `'exe'` |
| `MF_DL_GITHUB` | Dépôt GitHub. Vide = désactivé | `'proprietaire/depot'` |
| `MF_DL_FLATHUB` | Identifiant de l'application sur Flathub. Vide = désactivé | `'org.exemple.MonLogiciel'` |
| `MF_DL_STORE` | Identifiant de l'application sur le Microsoft Store. Vide = désactivé | `'9ABCDEF12345'` |
| `MF_DL_PAGE` | Page qui porte le shortcode, pour le lien de l'e-mail. Vide = pas de lien | `'/stats-telechargements/'` |

Le Microsoft Store demande aussi des identifiants d'une application Microsoft Entra liée à l'Espace partenaires. Ils vont dans `wp-config.php`, **jamais dans le snippet** :

```php
define('MF_MS_TENANT', '...');
define('MF_MS_CLIENT_ID', '...');
define('MF_MS_SECRET', '...');
define('MF_MS_SECRET_EXPIRES', '2027-01-31'); // facultatif : alerte 30 jours avant
```

## Utilisation

Placez le shortcode dans une page :

```
[mf_dl_stats]
```

Par défaut, seuls les administrateurs la voient. Pour une page publique :

```
[mf_dl_stats public="1" exclude="beta,rc" days="90"]
```

| Paramètre | Rôle | Défaut |
| --- | --- | --- |
| `public` | `1` = visible de tous (sans origines, sans export, sans bouton d'actualisation) | `0` |
| `exclude` | Mots séparés par des virgules : les fichiers ou versions dont le nom en contient un sont masqués | aucun |
| `days` | Limite les tableaux aux N derniers jours | tout |
| `group` | Lignes de détail : `day`, `month` ou `none` | `day` (privé), `month` (public) |
| `sources` | Sections affichées : `site,github,flathub,store` | toutes |
| `overview` | `0` masque la vue d'ensemble et la répartition par plateforme | `1` |

Pour afficher un graphique sur une page publique, ajoutez [download-chart](../download-chart).

## Remarques

- Les textes sont en français. Modifiez les chaînes dans le code pour une autre langue.
- Les résultats sont mis en cache une heure. Les administrateurs peuvent forcer l'actualisation avec le bouton de la page.
- L'historique GitHub commence au premier relevé : les « nouveaux téléchargements » apparaissent à partir du deuxième, et seules les 100 premières releases sont lues.
- Les paquets sont reconnus par leur extension (`.exe`, `.zip`, `.deb`, `AppImage`). Modifiez le motif dans `mf_dl_github()` pour d'autres formats.
- Une requête dans les journaux ne prouve pas qu'un téléchargement est allé au bout, et plusieurs personnes derrière une même adresse comptent pour une dans la journée. Prenez les chiffres comme des ordres de grandeur, et gardez en tête que les canaux ne mesurent pas la même chose : ils sont montrés côte à côte, pas additionnés.
- Le snippet lit des journaux de serveur, qui contiennent des adresses IP. Elles sont traitées en mémoire et seuls des totaux agrégés sont conservés. Vérifiez ce que votre situation exige (information des visiteurs, durée de conservation des journaux).

## Installation

Utilisez-le **au choix** :

- **En extension** : placez `morf-download-stats.php` dans son propre dossier, `wp-content/plugins/morf-download-stats/morf-download-stats.php`, et activez-la.
- **En snippet** (avec [Code Snippets](https://wordpress.org/plugins/code-snippets/) par exemple) : collez le code. Code Snippets retire lui-même la balise d'ouverture `<?php` à l'enregistrement (il peut afficher un avertissement, sans conséquence). Faites-le s'exécuter partout, pas seulement sur le site public : l'e-mail et l'export CSV en dépendent.

Renseignez ensuite les réglages, créez une page avec le shortcode et ouvrez-la connecté en administrateur.

## Prérequis

- PHP 8.1 ou plus, WordPress 5.3 ou plus.
- Pour la source site : PHP doit pouvoir lire les fichiers de journaux Apache (tous les hébergeurs ne le permettent pas) et l'extension `zlib` doit être disponible. Les autres sources fonctionnent sans.
- Facultatif : l'extension PHP `intl`, pour afficher les noms de pays au lieu des codes.
- WP-Cron (ou une vraie tâche cron qui l'appelle) pour l'e-mail et le relevé GitHub quotidien.

Les clones demandent un jeton GitHub (GitHub ne donne le trafic d'un dépôt qu'à ceux qui y ont accès). Créez un jeton **fine-grained** limité à ce dépôt, avec la permission **Administration : Read-only** (Metadata s'ajoute d'office) ; un jeton classique de portée `repo` marche aussi, mais il est bien plus large. Définissez-le dans `wp-config.php`, **jamais dans le snippet** ; sans lui, forks et étoiles fonctionnent et les clones ne sont simplement pas relevés :

```php
define('MF_GH_TOKEN', 'github_pat_...'); // facultatif : trafic du dépôt (clones)
```

## Désinstallation

Désactivez ou supprimez le snippet ou l'extension, puis nettoyez ce qu'il laisse :

- les tâches planifiées : `wp_clear_scheduled_hook('mf_dl_collect');` et `wp_clear_scheduled_hook('mf_dl_digest');`
- l'historique GitHub, si vous ne voulez pas le garder : `delete_option('mf_dl_github_hist');` (il ne se reconstruit pas : GitHub ne donne que des compteurs cumulés)
- l'historique des forks, étoiles et clones : `delete_option('mf_dl_repo_hist');` et `delete_option('mf_dl_clones');`
- les caches expirent d'eux-mêmes au bout d'une heure.

## Licence

[GPL-3.0-only](../LICENSE) © 2026 Frédéric Biron (morfredus)
