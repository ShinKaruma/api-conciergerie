# Ressources graphiques à commander

Cette liste précise les livrables techniques. Les styles web actuels se
remplacent via les variables dans `public/web/concierway.css`. Le site utilise
des emplacements libellés, des captures Android et le nom en texte.

| Élément | Usage et emplacement | Ratio et dimensions recommandées | Format et variantes | Destination |
| --- | --- | --- | --- | --- |
| Logo horizontal | En-tête web et documents produit | Environ 4:1, plan de travail 800 × 200 px | SVG transparent, deux variantes lisibles sur fond clair et sombre | `public/web/brand/logo-horizontal.svg` |
| Logo compact | Navigation mobile et zones étroites | 1:1, 256 × 256 px | SVG transparent, versions claire et sombre | `public/web/brand/logo-compact.svg` |
| Icône Android adaptative | Lanceur Android | Plan de 108 × 108 dp avec éléments essentiels centrés dans 66 × 66 dp | Couches premier plan, fond et monochrome. Premier plan transparent, fond opaque | Android `app/src/main/res/drawable/`, déclaration dans `mipmap-anydpi-v26/` |
| Favicon | Onglets et favoris | 1:1, 16, 32 et 48 px | SVG et ICO. Vérifier la lisibilité à petite taille | `public/web/brand/favicon.svg`, `public/favicon.ico` |
| Illustration principale | Zone visuelle d’accueil | 5:4, 1500 × 1200 px, composition recadrable | SVG ou WebP, prévoir les fonds clairs et sombres selon la composition | `public/web/brand/hero.webp` |
| Illustrations de fonctionnalités | Cartes de présentation | 4:3, 800 × 600 px par visuel | SVG ou WebP, transparence si nécessaire | `public/web/brand/features/` |
| Partage Open Graph | Aperçus de liens | 1,91:1, 1200 × 630 px | PNG ou JPEG opaque, texte important centré, léger | `public/web/brand/og.png` |
| Logo des emails | En-tête des emails transactionnels | Environ 3:1, 600 × 200 px, rendu à 200 × 67 px | PNG transparent, variantes testées en mode clair et sombre | `public/web/brand/mail-logo.png` |
| Écran de lancement Android | Éventuel écran de démarrage système | Dessin carré avec zone sûre Android, source vectorielle | Fond uni, variantes jour et nuit, définition compatible avec l’API SplashScreen | Android `app/src/main/res/drawable/` et thèmes `values*/` |

Conserver les exports sources séparément des ressources optimisées. Prévoir des
alternatives textuelles pour les visuels informatifs. Les captures Android vont
dans `public/web/screens/` avec un nom replaçable par écran. Employer
uniquement des comptes et des données fictifs. La galerie actuelle contient
sept captures de l’émulateur, dont la fiche location avec ses prestations.
