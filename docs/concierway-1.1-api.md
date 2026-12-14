# API Concierway 1.1

Les opérations ci-dessous complètent les routes d’Android 1.0.2. Les clients
authentifiés envoient le JWT habituel. Le serveur lit l’identifiant de
conciergerie dans le compte courant. Les réponses privées portent
`Cache-Control: no-store`.

| Méthode et route | Autorisation | Réponse |
| --- | --- | --- |
| `POST /api/proprietaires` | Concierge actif de la conciergerie | `201 {"id":42,"revision":1}` |
| `POST /api/proprietaires/42/invitation` | Concierge actif habilité de la même conciergerie | `202 {"accepted":true}` |
| `POST /api/account-links/activate` | Public, limité par IP et adresse | `202 {"accepted":true}` |
| `GET /api/conciergerie/me` | Concierge ou propriétaire actif | Conciergerie et compte courant |
| `GET /api/conciergerie/me/contacts?page=1` | Concierge ou propriétaire actif | `{"concierges":[],"proprietaires":[],"hasMore":false}` |

## Précréation et activation

- Le corps de précréation contient `nom`, `prenom`, `email` et éventuellement
  `telephone`. Exemple fictif : `{"nom":"Moreau","prenom":"Camille","email":"camille@example.test"}`.
- Une saisie invalide retourne 422 `invalid_owner`. Un échec de réservation de
  l’adresse retourne 409 `owner_email_unavailable`, sans indiquer à quel compte
  ni à quelle conciergerie l’adresse appartient.
- La création utilise le protocole existant `Idempotency-Key` avec un UUID v4
  stable. En cas de perte de réponse, renvoyer le même corps. Un nouveau corps
  exige une nouvelle clé. L’activation conserve le même identifiant propriétaire
  et ses appartements. La précréation ne déclenche aucun email.
- La demande publique contient `{"email":"camille@example.test"}` et conserve
  la même réponse pour toute adresse ou compte non éligible. Le lien du circuit
  `/compte/action/{token}` expire après 30 minutes. Après confirmation du mot de
  passe, le token et les autres liens d’activation émis pour ce profil ne sont
  plus utilisables. Le compte ne reçoit pas de session automatiquement.
- L’invitation manuelle ne prend aucun corps. Une cible hors périmètre, inexistante
  ou déjà active retourne 404. Un concierge non habilité reçoit 403. Les invitations
  sont limitées par concierge et par cible, avec 429 en cas de dépassement.

## Annuaire

- `/me` renvoie `id`, `nom`, `email`, `telephone`, puis `compte` avec
  `id`, `nom`, `prenom`, `type` et `peutInviter`.
- Une page contient jusqu’à 100 entrées de chaque section, ordonnées par identifiant.
  Les contacts ont `id`, `nom`, `prenom`, `email`, `telephone` et `statut`
  (`ACTIVE` ou `PENDING`). Les propriétaires incluent `nombreAppartements`
  et `activable`. Les valeurs de contact absentes sont nulles.
- L’annuaire diffusé aux propriétaires contient uniquement les concierges actifs.
  Les coordonnées des concierges et de la structure sont des champs professionnels
  distincts. Le contact d’un propriétaire est réservé aux concierges de son agence.
  Le modèle ne possède pas de relation de concierge référent.
- Le serveur ne renvoie ni l’identifiant de connexion d’un autre concierge, ni des
  champs d’authentification, des notes commerciales ou des codes de synchronisation.
  Le client remplace sa copie chiffrée uniquement après réception de toutes les pages
  et écarte la copie si l’accès est refusé.

## Publication des coordonnées

`GET /api/me/professional-contact` et `PATCH /api/me/professional-contact`
sont réservés au concierge authentifié et concernent son seul compte. Ils
renvoient 200 avec `{"professionalEmail":null,"professionalPhone":null}`
lorsqu’aucune coordonnée n’est publiée. Les réponses portent
`Cache-Control: no-store`.

Le PATCH accepte uniquement ces deux champs, sous forme de chaînes. Un champ
omis conserve sa valeur. Une chaîne vide ou composée d’espaces retire la
coordonnée. Un corps invalide ou un champ inconnu renvoie 400
`invalid_professional_contact`. Une valeur invalide renvoie 422
`invalid_professional_email` ou `invalid_professional_phone`. Un
propriétaire reçoit 403. Les coordonnées du compte ne sont copiées que sur
action explicite dans Android. Les concierges et propriétaires de la même
agence voient les coordonnées professionnelles publiées dans l’annuaire selon
le périmètre habituel. Le téléphone accepte entre 3 et 20 chiffres, avec un
préfixe `+` facultatif et des séparateurs usuels.

Le back-office peut publier ou retirer les coordonnées générales dans la fiche
agence. Les formulaires d’attribution et de révocation sont réservés au rôle
`ROLE_PLATFORM_ADMIN`, avec un jeton CSRF propre au concierge et à l’action.
Le journal existant `commercial_event` enregistre l’agence, l’administrateur,
le concierge ciblé, l’ancienne et la nouvelle valeur de l’habilitation.

## Habilitations et mise en service

L’habilitation individuelle d’invitation est indépendante du rôle métier. Les
comptes existants conservent leurs droits métier et ne reçoivent aucune habilitation
supplémentaire. L’administrateur global reste géré par son fournisseur et son pare-feu.

Le futur référent doit être désigné explicitement par la conciergerie et validé
par l’administration de plateforme. Prévoir ensuite un enregistrement audité de
cette désignation et des habilitations par agence, avec révocation explicite.
La facturation, les exports, les opérations RGPD et la résiliation n’ont aucun
effet dans cette version.

Appliquer d’abord la migration Doctrine additive avec l’API précédente en service,
puis déployer l’API 1.1 et vérifier ses anciens contrats depuis Android 1.0.2.
Distribuer Android 1.1 après ces vérifications.
