# Préparation du livrable Concierway

## Installation en développement

1. Installer les dépendances avec `composer install --no-scripts` si la
   configuration locale est encore absente.
2. Préparer une base PostgreSQL de développement et les clés JWT de cet
   environnement. Copier les variables pertinentes de [l’exemple](environment.example)
   dans le fichier local `.env` ignoré par Git. Utiliser un secret Symfony
   aléatoire et des clés distinctes de toute autre installation.
3. Vérifier la connexion, puis lancer `php bin/console doctrine:migrations:migrate`
   sur la base de développement. Les migrations sont prévues pour PostgreSQL.
4. Lancer `php -S 127.0.0.1:8000 -t public` pour ouvrir le
   site local. Le panel est sous `/admin`.
5. Créer le premier compte avec
   `php bin/console concierway:admin:create exploitant@example.test`.
   Utiliser un terminal interactif. Le mot de passe est demandé avec saisie masquée.
6. Pour tester la réception des messages, faire pointer `MAILER_DSN` vers
   Mailpit ou un transport de test et utiliser des adresses fictives.
   Sans expéditeur configuré, les demandes sont enregistrées et aucun message
   n’est expédié. Un échec du transport laisse les demandes consultables et les
   liens peuvent être redemandés.

## Exploitation et inscriptions

Le panel utilise une session indépendante de l’API JWT et un compte
`PlatformAdmin`. Le tableau affiche des volumes agrégés et n’ouvre pas les
fiches de locataires ni les codes d’accès des logements.

Une conciergerie a un seul code d’inscription actif. Une génération crée
24 caractères hexadécimaux aléatoires. Le code peut être choisi, remplacé ou
révoqué par l’exploitant. Les codes historiques restent utilisables. Quand
plusieurs conciergeries partageaient déjà le même code, la migration révoque
ce code ambigu pour toutes les structures concernées. L’exploitant doit alors
générer de nouveaux codes. Les utilisateurs déjà inscrits restent inscrits.

Les types commerciaux sont `STANDARD`, `TRIAL`, `FOUNDER` et
`INTERNAL`. L’état opérationnel peut être actif, en régularisation ou suspendu.
Le quota inclut les comptes concierges vérifiés, ainsi que les inscriptions
concierges en attente depuis moins de 24 heures. Les propriétaires sont exclus.
Une réservation expirée peut être confirmée quand une place est disponible.
Réduire le quota bloque les nouvelles inscriptions au-delà de la capacité
sans retirer les places existantes. La première conciergerie partenaire doit
être créée manuellement avec le type `FOUNDER`, qui force un tarif nul et
aucune échéance d’essai. Laisser le quota vide pour une capacité sans limite.

Le panel distingue revenu mensuel contractuel et encaissements saisis.
Une période payée, un retard et une régularisation ne suspendent pas
automatiquement l’accès. La suspension administrative bloque les connexions,
les renouvellements JWT, les appels métier déjà authentifiés et les
inscriptions. Un appareil hors ligne conserve sa fenêtre d’accès locale.
Les écritures non synchronisées restent dans la base chiffrée et reprennent
après réactivation et authentification du même compte.

Les comptes déjà présents sont considérés comme vérifiés à la migration pour
préserver les environnements de développement. Toute nouvelle inscription
exige une confirmation. Une base de production neuve ne contient aucun compte
préapprouvé. Les liens de confirmation et de changement d’adresse expirent
après 24 heures, les liens de récupération après 30 minutes. Une confirmation
s’effectue avec un formulaire POST. Les tickets stockent uniquement le hachage
du jeton. Lors d’un changement d’adresse, l’adresse précédente reste active
jusqu’à la confirmation et reçoit un avis. Un changement de mot de passe rend
inutilisables les précédents JWT et refresh tokens.

## Configuration avant hébergement

- Renseigner les hôtes optionnels du site, de l’API et de l’administration.
  Laisser les valeurs vides pour un développement sur un hôte unique. Servir
  les ressources statiques avec la racine publique Symfony sur chaque hôte.
- Utiliser HTTPS, des cookies propres à chaque hôte et des paramètres de proxy
  de confiance adaptés à l’hébergeur. Configurer CORS pour les origines utiles.
- Configurer le transport SMTP et les adresses réelles par environnement.
  Préparer SPF, DKIM et DMARC avec le prestataire retenu. Masquer les URL de
  `/compte/action/` dans les journaux HTTP et désactiver le debug et le profiler
  sur un environnement public. Ne jamais journaliser les corps d’authentification.
- Utiliser une base PostgreSQL neuve indépendante, conserver des sauvegardes
  et un contrôle d’accès aux secrets. Pour plusieurs instances, utiliser un
  stockage partagé pour les sessions et les limites de débit.
- Tester les migrations, le parcours Android sur deux appareils et les emails
  de bout en bout avec le DNS et le SMTP de recette avant ouverture.

## Informations légales à compléter

L’identité et les coordonnées de l’éditeur, l’hébergeur, le responsable du
traitement, les finalités et bases légales, les destinataires, les durées
de conservation, les modalités d’exercice des droits, les conditions
d’utilisation et les conditions commerciales doivent être validés avant
publication. Les routes correspondantes sont préparées. Activer
`CONCIERWAY_INDEXABLE=1` après validation éditoriale et technique.

## Tests reproductibles

`php tests/management_api_smoke.php` utilise une base SQLite jetable par
défaut. Avec `CONCIERGERIE_SMOKE_POSTGRES_URL` vers une base PostgreSQL de test
vide, il exécute aussi les migrations de mise à niveau et les scénarios
concurrents. Sous Windows, activer PDO SQLite et renseigner le chemin local
d’`OPENSSL_CONF` si PHP en a besoin pour les clés fictives.

Dans le dépôt Android, lancer
`gradlew :app:testDebugUnitTest :app:connectedDebugAndroidTest`. Pour une
recette manuelle, créer deux comptes fictifs d’une même conciergerie et un
compte fictif d’une conciergerie distincte. Préparer des données de démonstration
avant d’activer le mode avion, faire des changements depuis les deux appareils
puis vérifier la reprise et la résolution depuis l’état de synchronisation.
