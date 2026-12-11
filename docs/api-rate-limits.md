# Limitation du trafic Concierway

## Départ sur dev

Avant cette modification, Symfony limitait le contact public à six requêtes
par heure, les parcours publics de compte à douze par quinze minutes et le
back-office à cinq tentatives de connexion par quinze minutes. Nginx,
l’authentification Android et les lectures et écritures métier ne disposaient
pas de quotas dédiés. Android pouvait laisser en attente une écriture en 429,
mais continuait le lot et ignorait le délai annoncé.

## Quotas par défaut

| Niveau | Débit ou fenêtre | Rafale ou limite | Variables |
| --- | --- | --- | --- |
| Nginx par IP | 40/s | 60 | `CW_NGINX_IP_RATE`, `CW_NGINX_IP_BURST` |
| Nginx API entière | 25/s | 40 | `CW_NGINX_GLOBAL_RATE`, `CW_NGINX_GLOBAL_BURST` |
| Symfony par utilisateur | 10/s | 40 | `API_USER_PER_SECOND`, `API_USER_BURST` |
| Symfony par conciergerie | 20/s | 80 | `API_AGENCY_PER_SECOND`, `API_AGENCY_BURST` |
| Connexion Android par paire identifiant/IP | 15 min | 5 tentatives non suivies d’un succès | `API_LOGIN_ATTEMPTS` |
| Connexions par IP | 15 min | 50 | `API_LOGIN_PER_IP` |
| Rafraîchissement par session | 1 min | 10 | `API_REFRESH_PER_SESSION` |
| Rafraîchissement par IP | 1 min | 60 | `API_REFRESH_PER_IP` |

Les parcours publics existants gardent leurs propres compteurs. Le lien web
de confirmation ou de récupération reçoit aussi la limite publique, avec
un compteur par IP réservé à ce parcours.

Symfony utilise un cache fichier et des verrous `flock` partagés entre les
workers du même conteneur PHP. Conserver un volume `var/` commun et la même
instance PHP-FPM sur l’hôte. Un déploiement sur plusieurs hôtes nécessitera
un stockage et un verrou distribués. Les compteurs métier utilisent les IDs
internes. Le JWT peut être renouvelé sans réinitialiser le quota.
Le compteur de session utilise une empreinte HMAC du refresh token stable
réutilisé par la configuration Gesdinet actuelle. Si la rotation des refresh
tokens est ajoutée, utiliser un identifiant persistant de famille de session.

Un rejet renvoie HTTP 429, un corps `{"code":"rate_limited"}` et
`Retry-After` en secondes. Le rejet Symfony intervient avant le subscriber
des écritures hors ligne. Nginx répond sans attendre de place dans une file
et journalise le statut, le verdict du limiteur et la durée, sans URI,
adresse IP, identifiant ni corps. Android espace ensuite les appels du
worker de synchronisation de 140 ms, met le lot en pause au premier 429 et
préserve les délais et UUID des écritures.

## Ajustement et déploiement sur le workshop

Depuis le dépôt, avec le fichier d’environnement du workshop et après revue
des éventuels changements d’infrastructure locale, exécuter les commandes
ci-dessous sur l’hôte autorisé. Conserver les volumes de données.

```sh
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml build api gateway
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml up -d api gateway
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml exec -T gateway nginx -t
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml exec -T --user www-data api php bin/console debug:event-dispatcher kernel.request | grep ApiTrafficLimiter
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml exec -T --user www-data api php bin/console --env=prod cache:warmup
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml exec -T --user www-data api php bin/console --env=prod doctrine:schema:validate
```

Utiliser `APP_ENV=prod` et `APP_DEBUG=0` pour la validation de la configuration
de production. Le conteneur PHP compilé et les proxies Doctrine sont générés
dans `APP_BUILD_DIR`, hors du volume `var/`. Une recréation de l’API repart
avec le code de l’image. Les pools de cache, les journaux et les verrous
restent dans le volume. La liste des listeners doit inclure
`ApiTrafficLimiter::protectEntryPoints()` à la priorité 10 et
`ApiTrafficLimiter::protectBusiness()` à la priorité 7.
Aucune migration n’est ajoutée. Si `var/` contient encore
des fichiers créés en root, demander à l’opérateur de remettre la propriété
au compte de service dans le volume API, puis reprendre les commandes
en `www-data`. La commande de réparation ponctuelle, à lancer par
l’opérateur sur le workshop, est la suivante.

```sh
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml run --rm --no-deps --user root api sh -c 'mkdir -p var/cache var/log var/lock && chown -R www-data:www-data var'
```

Modifier les variables dans l’environnement Compose et recréer les services
concernés. Nginx substitue uniquement les variables préfixées `CW_`.
Le mode workshop conserve son accès LAN. Derrière Caddy, renseigner
`CW_NGINX_TRUSTED_PROXY` avec l’adresse interne exacte du proxy. Le proxy doit
écraser l’en-tête du client, par exemple avec
`header_up X-Forwarded-For {remote_host}` dans son bloc `reverse_proxy` lorsque
Caddy reçoit directement l’adresse réelle. Nginx transmet ensuite à PHP
une adresse source calculée et efface l’en-tête d’origine.

Pour éviter l’accès direct depuis Internet, ajouter
`-f docker/workshop/compose.private-ingress.yaml` et configurer
`CONCIERWAY_INGRESS_NETWORK` sur le réseau privé partagé avec Caddy.
L’override retire le port publié du gateway. Vérifier la configuration finale
avec `docker compose … config` et vérifier que seul Caddy publie les ports HTTP(S).
Regarder les compteurs avec les protections actives avant d’ajuster les débits.

## Vérification et benchmark

`php tests/management_api_smoke.php` couvre les quotas sous SQLite et, avec
une base de test PostgreSQL jetable, les accès concurrents de plusieurs
processus PHP. La recette Nginx locale utilise la configuration versionnée
et un FastCGI factice.

```powershell
pwsh -File tests/nginx_rate_smoke.ps1 -NginxDirectory <nginx> -PhpCgi <php-cgi.exe>
```

Conserver le plafond CPU/mémoire du générateur du homelab. Dans le runner,
traiter 429 comme une limitation attendue et vérifier la présence de
`Retry-After`, tout en comptant les autres erreurs séparément. Éviter les essais
de charge sur les données commerciales. Le résumé du format JSONL déjà utilisé
sur le homelab distingue 200, 429 et autres statuts.

```sh
php tests/summarize_load_report.php /opt/homelab/chatgpt-agent/reports/concierway-load-test-rate-limited.jsonl
```
