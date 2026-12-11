# morf Download Chart

> Fait partie de [morf-wordpress-snippets](../README.fr.md). English : [README.md](README.md)

Shortcode `[mf_dl_graph]` : un graphique public des téléchargements d'un logiciel, par version, avec trois anneaux (type de paquet, pays, plateforme). Compagnon de [download-stats](../download-stats), qui fournit les données.

## Pourquoi

[download-stats](../download-stats) est un tableau de bord privé : il est plein de tableaux, et son détail (origine des téléchargements, exports) est réservé au propriétaire du site. Pour le public, sur une page de téléchargement ou de présentation, je voulais quelque chose qui montre d'un coup d'œil que le logiciel est utilisé, sans tableaux, sans rien de privé, et qui suive le thème (clair ou sombre). Ce graphique est cela : un seul bloc, sans JavaScript, sans bibliothèque.

## Ce que fait le snippet

- **Barres** : téléchargements cumulés par version (GitHub), de la plus ancienne à la plus récente. Les préversions sont comprises par défaut ; masquez-les avec `exclude`.
- **Trois anneaux** : par type de paquet (`.exe`, `.zip`, `.deb`, `AppImage`), par pays (Flathub), par plateforme (Windows ou Linux, tous canaux confondus).
- Le bloc entier peut renvoyer vers une page de détail (par exemple votre page [download-stats](../download-stats)).
- Libellés en français ou en anglais.
- Du SVG simple qui prend la couleur de texte de votre thème : il fonctionne en mode clair comme en mode sombre. Aucun script, aucune requête externe depuis le navigateur du visiteur.

## Utilisation

```
[mf_dl_graph]
```

```
[mf_dl_graph lang="en" url="/stats-telechargements/" exclude="beta,rc,dev" title="Téléchargements par version"]
```

| Paramètre | Rôle | Défaut |
| --- | --- | --- |
| `lang` | `fr` ou `en` (libellés et format des nombres) | `fr` |
| `url` | Page ouverte au clic sur le graphique, relative au site. Vide = pas cliquable | `MF_DL_PUBLIC_PAGE` (vide) |
| `exclude` | Mots séparés par des virgules : les versions dont le nom en contient un sont masquées, ainsi que les fichiers du site qui en contiennent un. Exemple : `beta,rc,dev` pour ne garder que les versions stables | vide (tout est affiché) |
| `title` | Titre du bloc | titre traduit par défaut |
| `note` | Ligne facultative affichée en dernier dans le bas du bloc, par exemple une précision sur la manière dont les chiffres sont recueillis | vide |

Pour régler le lien une fois pour tout le site, définissez-le avant le snippet, par exemple dans `wp-config.php` :

```php
define('MF_DL_PUBLIC_PAGE', '/stats-telechargements/');
```

## Remarques

- **Le graphique a besoin de [download-stats](../download-stats)**, actif et configuré, avec au moins `MF_DL_GITHUB` : les barres viennent des releases GitHub. Sans cela, le shortcode n'affiche rien. L'anneau des pays demande `MF_DL_FLATHUB` ; l'anneau des plateformes ajoute les journaux du site et le Microsoft Store quand ils sont configurés.
- Chiffres cumulés depuis la publication : ce sont des estimations basses, car les plateformes tierces ne sont pas comptées. Le bas du bloc le dit, une phrase par ligne, et sa première phrase suit `exclude` : « versions stables » si aucune préversion n'est affichée, « toutes versions (bêtas et candidates comprises) » si rien n'est exclu, « versions sélectionnées » sinon.
- Les couleurs des barres et des anneaux sont fixées dans le code (`#4e79a7` et une palette de 8). Modifiez-les là.
- Les anneaux gardent 8 entrées au plus : les 7 plus grandes, puis « Autres ».

## Installation

Installez d'abord [download-stats](../download-stats), puis utilisez celui-ci **au choix** :

- **En extension** : placez `morf-download-chart.php` dans son propre dossier, `wp-content/plugins/morf-download-chart/morf-download-chart.php`, et activez-la.
- **En snippet** (avec [Code Snippets](https://wordpress.org/plugins/code-snippets/) par exemple) : collez le code. Code Snippets retire lui-même la balise d'ouverture `<?php` à l'enregistrement (il peut afficher un avertissement, sans conséquence).

## Prérequis

- [download-stats](../download-stats) actif, avec un dépôt GitHub renseigné.
- PHP 8.1 ou plus, WordPress 5.3 ou plus. L'extension PHP `intl` est facultative (noms de pays au lieu des codes).

## Désinstallation

Désactivez ou supprimez le snippet ou l'extension. Rien n'est stocké en base.

## Licence

[GPL-3.0-only](../LICENSE) © 2026 Frédéric Biron (morfredus)
