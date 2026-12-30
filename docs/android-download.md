# Contrat de distribution Android

`GET /api/app/version` est public et accepte les requêtes sans JWT. Il renvoie
HTTP 200 avec les huit champs décrits ci-dessous. La réponse ne doit pas être
servie depuis un cache.

| Champ | Type | Sens |
| --- | --- | --- |
| `versionName` | chaîne | Version de l’APK |
| `versionCode` | entier positif | Numéro de version Android |
| `minSdk` | entier positif | Niveau d’API Android minimum |
| `releasedAt` | chaîne `AAAA-MM-JJ` | Date de publication |
| `downloadUrl` | chemin relatif au domaine | Fichier APK versionné |
| `sha256` | chaîne hexadécimale minuscule | SHA-256 du fichier complet |
| `sizeBytes` | entier positif | Taille exacte en octets |
| `mandatory` | booléen | Réservé à la future politique de mise à jour |

Une version indisponible renvoie HTTP 503 avec
`{"code":"android_release_unavailable"}`. Un dépassement de quota renvoie
HTTP 429 avec `Retry-After`.
`GET /telechargement/android` redirige temporairement vers le fichier de la
version active ou renvoie HTTP 404 lorsque le fichier manque.
`GET /telechargement` affiche le même manifeste ou le message d’indisponibilité.

## Configurer le workshop

Créer un répertoire hôte lisible par les conteneurs et réservé aux
publications. Le chemin par défaut est `docker/workshop/downloads`. Pour
un répertoire distinct, renseigner dans `docker/workshop/.env` le chemin
absolu `CONCIERWAY_DISTRIBUTION_HOST_DIR`. Le même répertoire est monté
en lecture seule dans PHP et Nginx.

```sh
mkdir -p docker/workshop/downloads
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml up -d --build --force-recreate --no-deps api gateway
docker compose --env-file docker/workshop/.env -f docker/workshop/compose.yaml exec -T gateway nginx -t
```

L’origine Nginx sert les fichiers versionnés directement, prend en charge les
plages d’octets et autorise un cache immuable d’un an. Le manifeste ne peut pas
être téléchargé directement. Conserver les anciens fichiers nécessaires aux
téléchargements en cours et ne jamais remplacer le contenu d’une URL versionnée.

Le quota de métadonnées s’ajoute à ceux de l’API sans utiliser le quota
utilisateur de Symfony. Le transfert de l’APK a ses propres limites par IP.

| Variable du workshop | Valeur par défaut |
| --- | --- |
| `CW_NGINX_VERSION_RATE` et `CW_NGINX_VERSION_BURST` | 60 req/min et 5 en rafale |
| `CW_NGINX_DOWNLOAD_RATE` et `CW_NGINX_DOWNLOAD_BURST` | 30 req/min et 6 en rafale |
| `CW_NGINX_DOWNLOAD_CONNECTIONS` | 2 téléchargements simultanés par IP |
| `CW_NGINX_DOWNLOAD_BANDWIDTH` | `2m` par requête. `0` désactive le plafond de débit |

Derrière Caddy, garder le gateway sur le réseau privé et définir
`CW_NGINX_TRUSTED_PROXY` sur l’IP exacte de Caddy. Derrière Cloudflare,
utiliser un tunnel Cloudflare ou authentifier le lien Cloudflare vers l’origine.
Caddy peut alors reconstruire `X-Forwarded-For` depuis `CF-Connecting-IP`.
Ne transmettre l’IP déclarée par Cloudflare que sur cette liaison authentifiée.
Faire arriver `/downloads/` sur le même gateway pour le site officiel et
pour l’hôte de l’API si leurs domaines diffèrent. Si le CDN met en cache les APK,
conserver des protections au niveau du CDN, car les hits n’atteignent pas Nginx.
[Confiance des en-têtes Cloudflare](https://developers.cloudflare.com/fundamentals/reference/http-headers/#trust-visitor-ip-headers)

## Publier une version

Construire l’APK release depuis `dev` avec la clé de distribution existante
et transférer le fichier signé dans un répertoire de dépôt hors publication.
Le SHA-256 du certificat est public et doit provenir de la référence
approuvée, indépendamment de l’APK à publier. Avant de publier, vérifier
l’empreinte du fichier transféré par rapport à celle du build et tester
l’installation par-dessus la version stable sur un appareil de recette.

### Publication Docker (recommandée)

Construire une fois l’image d’outils sur l’hôte Docker, depuis la racine du
dépôt. Le Dockerfile est lu sur stdin, sans envoyer le dépôt comme contexte
de build. Les paquets Android et Java restent à l’intérieur de l’image.

```sh
sudo docker build -t concierway-android-publisher:1 - < tools/android-publisher.Dockerfile
sudo docker run --rm --network none --entrypoint sh concierway-android-publisher:1 \
    -c 'python3 --version; apksigner --version; aapt2 version'
```

Pour chaque version, appeler le wrapper avec l’APK déposée hors du répertoire
public, le répertoire de distribution réel et le certificat approuvé :

```sh
sudo bash tools/publish_android_release_docker.sh \
    /chemin/de/depot/app-release.apk /chemin/de/distribution \
    --certificate-sha256 EMPREINTE_PUBLIQUE_APPROUVEE
```

Le wrapper utilise uniquement l’image locale. Il monte le script de
publication et l’APK en lecture seule et le répertoire de distribution en
écriture. Le conteneur est éphémère, sans réseau ni port exposé, et son
système de fichiers est en lecture seule en dehors de la distribution et
d’un répertoire temporaire en mémoire. Aucun redémarrage de l’API ou du
gateway n’est nécessaire. Le wrapper peut être testé sur un poste Linux, sans
Docker, avec `python3 tests/android_release_docker_smoke.py`.

### Publication native (alternative)

Si Python 3.11+ et les outils `apksigner` et `aapt2` sont déjà installés :

```sh
python3 tools/publish_android_release.py /chemin/de/depot/app-release.apk docker/workshop/downloads --certificate-sha256 EMPREINTE_PUBLIQUE_APPROUVEE
```

Utiliser le répertoire réel configuré dans Compose si le chemin par défaut
a été remplacé. Dans les deux méthodes, le même script Python contrôle
le paquet Android, la signature, le type de build et la progression du code
de version. Il vérifie et copie l’APK
dans un répertoire de préparation local avant de renommer le fichier puis
le manifeste. Aucune reconstruction n’est nécessaire pour les publications
suivantes. Une interruption brutale peut laisser le répertoire vide
`.publishing`. Confirmer qu’aucune publication ne tourne avant de le retirer.

```sh
curl -fsS https://api-conciergerie.home.arpa/api/app/version
curl -fsSI https://api-conciergerie.home.arpa/telechargement/android
```

Vérifier le lien final, sa taille, le SHA-256 du fichier téléchargé et une
requête partielle avec `Range: bytes=0-1023`. Le prochain APK doit garder
le même identifiant et le même certificat, avec un code de version supérieur.
