# Écritures synchronisées

Les routes métier existantes conservent leur comportement pour les clients
qui n’envoient pas `Idempotency-Key`. Après authentification, `GET /api/me`
annonce la prise en charge du protocole par `X-Offline-Write-Version: 1`.
Appliquer les migrations Doctrine avant de servir cette version de l’API.

| Méthode et route | Opération |
| --- | --- |
| `POST /api/appartements` | Création d’un appartement |
| `PATCH /api/appartements/{id}` | Modification |
| `DELETE /api/appartements/{id}` | Suppression |
| `POST /api/locations` | Création d’une location et du locataire éventuel |
| `PATCH /api/locations/{id}` | Modification des dates |
| `DELETE /api/locations/{id}` | Suppression |
| `POST /api/location_services` | Ajout d’une prestation |
| `POST /api/location_services/{id}/realiser` | Réalisation |
| `POST /api/location_services/{id}/annuler` | Annulation |
| `POST /api/services` | Création d’un service du catalogue |
| `PATCH /api/services/{id}` | Modification ou désactivation |

Envoyer un UUID v4 stable dans `Idempotency-Key`. Pour une route portant un
identifiant, envoyer aussi `X-Base-Revision`, la révision positive lue dans
`revision`. Lors d’une reprise, renvoyer le même corps et les mêmes en-têtes
de synchronisation.

Les écritures réussies renvoient le statut métier et un reçu JSON
`{"id": 42, "revision": 3}`. Une suppression réussie renvoie 204.
`Idempotency-Replayed` indique si le serveur a relu un reçu existant.
Les reçus sont isolés par utilisateur et conciergerie. Une transaction couvre
la réservation de clé et les effets métier. Pour un rejet définitif, le serveur
annule les effets avant de retenir la clé et le statut. Il n’enregistre pas le
corps de la requête ni les données personnelles dans les reçus.

Un chevauchement de location renvoie `409 rental_overlap`. Le résultat est
rejoué à clé identique. Pour corriger une création, Android conserve les
informations locales, soumet des dates corrigées avec une nouvelle clé et
garde les opérations dépendantes liées à la création.

Une clé réutilisée avec un corps, une route ou une révision différents produit
409 `idempotency_key_reused`. Une révision obsolète produit
409 `stale_revision` et, pour une nouvelle divergence, un `conflictId`.
Les erreurs temporaires permettent une retransmission à clé identique.

## Conflits

- `GET /api/offline-conflicts?after=0` renvoie `items` et le curseur
  `next`. Réutiliser ce curseur tant qu’il est fourni. Le serveur applique
  les droits métier à chaque ressource avant d’inclure son conflit.
- `POST /api/offline-conflicts/{id}/dismiss` clôt le conflit en conservant
  l’état serveur. Une deuxième résolution renvoie 409.
- Pour appliquer une proposition, renvoyer l’écriture sur sa route métier
  avec une nouvelle clé, la révision actuelle et `X-Resolve-Conflict`.
  La résolution et l’écriture réussissent dans la même transaction.
  Les protections contre les chevauchements et les transitions non valides
  restent actives.
- La liste inclut les conflits résolus de l’auteur autorisé. Quand une
  résolution a modifié la ressource, `resolvedRevision` donne la base que
  peuvent utiliser ses opérations dépendantes.
- La comparaison partagée contient les dates d’une location ou le statut
  d’une prestation lorsque ces champs sont pertinents. Elle inclut aussi le
  nom et le stock de kits d’un appartement, ainsi que les champs administrables
  du catalogue. Les valeurs sont des instantanés à la détection. Android relit
  la ressource avant de soumettre une proposition corrigée. Android garde aussi
  sa copie initiale locale. Les codes d’accès et les données de locataire
  sont exclus des comparaisons partagées. Si la ressource devient inaccessible,
  seul l’auteur voit un résultat `target_unavailable` sans données métier.

## Vérification

Sur une base temporaire, exécuter `php tests/management_api_smoke.php`.
Par défaut le scénario utilise PDO SQLite. Avec
`CONCIERGERIE_SMOKE_POSTGRES_URL` pointant sur une base PostgreSQL vide et
jetable, le même script vérifie aussi les courses avec deux processus PHP.
La configuration Symfony de test ajoute le suffixe `_test` au nom de la base.
Le script refuse une base PostgreSQL qui contient des tables.

Pour une recette depuis Android, utiliser deux comptes fictifs ayant accès au
même appartement, et un deuxième compte rattaché à une autre conciergerie.
Synchroniser une première fois, activer le mode avion, créer puis éditer une
location, ajouter une prestation, fermer et rouvrir l’application. Reconnecter
le premier appareil et contrôler le journal depuis le statut sur l’accueil.
Pour tester une divergence, enregistrer des dates compatibles sur le
deuxième appareil pendant que le premier est hors ligne, puis reconnecter
le premier. Vérifier la comparaison et tenter une résolution depuis les deux
comptes autorisés. Contrôler que le compte de l’autre conciergerie ne reçoit
pas le conflit.
