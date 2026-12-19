# API AfroDreamz Event Manager

API REST privée pour suivre les **événements** où l'on expose (coûts, ventes, rentabilité) et les **commandes clients**
(prises sur un stand ou en ligne). Construite avec Symfony 8.1 et API Platform 5.

> Les exemples de réponses de ce document ont été capturés sur l'API réelle (environnement de test).
> La documentation interactive (Swagger) est disponible en dev sur **`/api/docs`** ; elle est désactivée en production.

## Sommaire

1. [Démarrage rapide](#1-démarrage-rapide)
2. [Conventions](#2-conventions)
3. [Authentification](#3-authentification)
4. [Collections, pagination, filtres](#4-collections-pagination-filtres)
5. [Ressource Événement](#5-ressource-événement--apievenements)
6. [Ressource Commande](#6-ressource-commande--apicommandes)
7. [Erreurs](#7-erreurs)
8. [Limites connues](#8-limites-connues)

---

## 1. Démarrage rapide

```bash
# 1. Obtenir un token (compte créé au préalable avec : php bin/console app:user:create <email>)
curl -X POST http://127.0.0.1:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email": "moi@exemple.fr", "password": "••••••••••••"}'
# → {"token": "eyJ0eXAiOiJKV1QiLCJhbGci…"}

# 2. Appeler l'API avec ce token
curl http://127.0.0.1:8000/api/evenements -H "Authorization: Bearer <token>"
```

> **PowerShell** : `curl` y est un alias d'`Invoke-WebRequest`. Utiliser **`curl.exe`**.

---

## 2. Conventions

| Sujet | Règle |
|---|---|
| URL de base | `/api` (en local : `http://127.0.0.1:8000/api`) |
| Format de réponse | **JSON-LD** par défaut (`Accept: application/ld+json`), ou JSON simple (`Accept: application/json`, sans les clés `@…`) |
| Création | `POST` avec `Content-Type: application/ld+json` (ou `application/json`) |
| Modification | `PATCH` **uniquement**, avec `Content-Type: application/merge-patch+json`. Pas de `PUT` (405) |
| Identifiants | Chaque ressource a un **IRI** (`@id`), ex. `/api/evenements/3`. Les **relations** s'envoient et se reçoivent sous forme d'IRI |
| Dates | Format **`"Y-m-d"`** strict (`"2026-06-13"`), sans heure ni fuseau. Les dates impossibles (`"2026-02-30"`) sont refusées (422) |
| Heures | Format **`"H:i"`** strict (`"09:30"`, 24 h), sans secondes ni fuseau. Les heures impossibles (`"25:00"`, `"24:00"`) sont refusées (422) |
| Horodatages | `createdAt` / `updatedAt` en ISO 8601 (`"2026-11-29T13:29:38+01:00"`), en lecture seule |
| Montants | **Chaînes** décimales, jamais de nombre JSON : `"150.00"`. Format accepté : `^\d{1,8}(\.\d{1,2})?$` → positif ou nul, 2 décimales max, point décimal, maximum `99999999.99`. Toujours renvoyés avec 2 décimales (`"79.9"` → `"79.90"`) |
| Valeurs nulles | **Omises des réponses** : un champ vide (`email`, `montant`, `evenement`…) n'apparaît pas dans le JSON. Côté client, une clé absente = `null` |
| Champs calculés | `chiffreAffaires`, `marge` (événement) et `dateCommande` (commande de stand) sont calculés par l'API. Les envoyer n'a aucun effet |
| Champs inconnus | Ignorés, sauf `id` dans le corps d'une création (400) |
| Texte | Les champs texte obligatoires sont nettoyés (espaces de début/fin supprimés) |

---

## 3. Authentification

L'API est entièrement privée : **toutes les routes exigent un JWT**, sauf `POST /api/login` et la documentation.
Il n'y a pas d'inscription par l'API : les comptes sont créés en ligne de commande (`php bin/console app:user:create <email>`).
Tous les comptes voient les mêmes données.

### `POST /api/login`

```json
{ "email": "moi@exemple.fr", "password": "••••••••••••" }
```

| Réponse | Corps |
|---|---|
| `200` | `{"token": "eyJ0eXAiOiJKV1QiLCJhbGci…"}` |
| `401` | `{"code": 401, "message": "Invalid credentials."}` |
| `400` | Corps JSON absent ou invalide |
| `429` | 5 échecs en 15 minutes pour cet email et cette IP : connexion bloquée, même avec le bon mot de passe |

- L'email est insensible à la casse et aux espaces (`" Moi@Exemple.FR "` fonctionne).
- Le token est valable **1 heure** (durée par défaut de LexikJWTAuthenticationBundle). Il n'y a pas de rafraîchissement :
  à expiration, l'API répond `401` et il faut se reconnecter.

### Utiliser le token

```
Authorization: Bearer <token>
```

| Cas | Réponse |
|---|---|
| Pas de token | `401` `{"code": 401, "message": "JWT Token not found"}` |
| Token invalide ou expiré | `401` |
| Compte supprimé depuis l'émission du token | `401` |

---

## 4. Collections, pagination, filtres

### Format d'une collection

```json
{
  "@context": "/api/contexts/Evenement",
  "@id": "/api/evenements",
  "@type": "Collection",
  "totalItems": 12,
  "member": [ { "@id": "/api/evenements/1", "@type": "Evenement", "...": "..." } ],
  "view": {
    "@id": "/api/evenements?page=1",
    "@type": "PartialCollectionView",
    "first": "/api/evenements?page=1",
    "last": "/api/evenements?page=1",
    "next": "…"
  },
  "search": { "@type": "IriTemplate", "template": "/api/evenements{?titre,ville,…}", "mapping": [ "…" ] }
}
```

- `member` : les éléments de la page ; `totalItems` : le nombre total (toutes pages confondues).
- `view` : liens de navigation (`first`, `last`, `previous`, `next`) quand il y a plusieurs pages.
- `search` : description des filtres disponibles (générée automatiquement).

### Pagination

| Paramètre | Défaut | Règle |
|---|---|---|
| `page` | `1` | |
| `itemsPerPage` | `30` | Maximum `100` |

### Filtres

Les filtres se combinent (ET logique). Les filtres « contient » sont insensibles à la casse.
Les filtres propres à chaque ressource sont décrits dans les sections 5 et 6.

---

## 5. Ressource Événement — `/api/evenements`

Un événement (marché, salon, festival…) où l'on tient un stand : coûts engagés, ventes réalisées, rentabilité.

### Opérations

| Méthode | URL | Description | Succès |
|---|---|---|---|
| `GET` | `/api/evenements` | Liste paginée, triée par `dateDebut` décroissante | `200` |
| `GET` | `/api/evenements/{id}` | Détail | `200` |
| `POST` | `/api/evenements` | Création | `201` |
| `PATCH` | `/api/evenements/{id}` | Modification partielle (merge-patch) | `200` |
| `DELETE` | `/api/evenements/{id}` | Suppression **avec ses commandes** | `204` |

### Champs

| Champ | Type | Accès | Règle |
|---|---|---|---|
| `id` | entier | lecture | |
| `titre` | chaîne ≤ 255 | lecture/écriture | **obligatoire** |
| `description` | texte ≤ 10 000 | lecture/écriture | facultatif (notes : emplacement, météo…) |
| `dateDebut` | date | lecture/écriture | **obligatoire** |
| `dateFin` | date | lecture/écriture | **obligatoire**, `≥ dateDebut` |
| `heureDebut` | heure | lecture/écriture | facultative — heure de début, le premier jour |
| `heureFin` | heure | lecture/écriture | facultative — heure de fin, le dernier jour ; `> heureDebut` si l'événement dure un seul jour |
| `organisateurNom` | chaîne ≤ 255 | lecture/écriture | **obligatoire** |
| `organisateurContact` | chaîne ≤ 255 | lecture/écriture | facultatif |
| `lieu` | chaîne ≤ 255 | lecture/écriture | **obligatoire** |
| `ville` | chaîne ≤ 255 | lecture/écriture | **obligatoire** |
| `prix` | montant | lecture/écriture | **obligatoire** — prix demandé par l'organisateur pour participer (un coût) |
| `coutRepas` | montant | lecture/écriture | **obligatoire** (`"0"` si aucun) |
| `coutDeplacement` | montant | lecture/écriture | **obligatoire** |
| `coutHebergement` | montant | lecture/écriture | **obligatoire** |
| `paiementCb` | montant | lecture/écriture | **obligatoire** — ventes encaissées par carte |
| `paiementEspeces` | montant | lecture/écriture | **obligatoire** — ventes encaissées en espèces |
| `chiffreAffaires` | montant | **lecture seule** | **calculé** : `paiementCb + paiementEspeces` |
| `marge` | montant (peut être négatif) | **lecture seule** | **calculée** : `chiffreAffaires − (prix + coutRepas + coutDeplacement + coutHebergement)` |
| `statut` | énumération | lecture/écriture | `prevu` (défaut), `termine`, `annule` |
| `createdAt` / `updatedAt` | horodatage | lecture seule | automatiques |

### Règles de gestion

- **Chiffre d'affaires** : toujours recalculé à partir des deux paiements ; un `chiffreAffaires` envoyé est ignoré.
  Le total CB + espèces ne peut pas dépasser `99999999.99` (violation sur `paiementEspeces`).
- **Marge** : calculée à chaque lecture, en arithmétique décimale exacte (pas d'arrondi flottant), jamais stockée.
- **Dates** : `dateFin` doit être postérieure ou égale à `dateDebut` (un événement d'un jour : les deux égales).
- **Heures** : facultatives et indépendantes l'une de l'autre. `heureDebut` porte sur le premier jour, `heureFin` sur le
  dernier : sur un événement d'un seul jour, `heureFin` doit être strictement après `heureDebut` (violation sur `heureFin`) ;
  sur plusieurs jours, aucune contrainte entre elles. Envoyer `null` retire une heure.
- **Clôture automatique** : chaque jour, la commande `php bin/console app:evenements:cloturer` passe en `termine` les
  événements encore `prevu` dont `dateFin` est antérieure à aujourd'hui (fuseau Europe/Paris). Les événements `annule`
  ne sont pas touchés ; un événement clôturé reste modifiable (ex. le passer en `annule`).
- **Changer `dateDebut`** met automatiquement à jour la `dateCommande` des commandes prises sur ce stand.
- **Supprimer un événement** supprime ses commandes de stand. Les commandes en ligne ne sont pas concernées.

### Filtres et tris (`GET /api/evenements`)

| Paramètre | Effet | Exemple |
|---|---|---|
| `titre` | contient | `?titre=afro` |
| `ville` | contient | `?ville=lyon` |
| `organisateurNom` | contient | `?organisateurNom=kanaga` |
| `statut` | égal | `?statut=termine` |
| `dateDebut[after]`, `[before]`, `[strictly_after]`, `[strictly_before]` | bornes sur la date de début (incluses / exclues) | `?dateDebut[after]=2025-01-01&dateDebut[before]=2025-12-31` |
| `order[dateDebut]` | tri `asc` / `desc` | `?order[dateDebut]=asc` |
| `order[chiffreAffaires]` | tri `asc` / `desc` | `?order[chiffreAffaires]=desc` |

### Exemple : création

`POST /api/evenements`

```json
{
  "titre": "Festival Afro",
  "description": "Stand n°12, plein soleil",
  "dateDebut": "2026-06-13",
  "dateFin": "2026-06-14",
  "heureDebut": "10:00",
  "heureFin": "18:30",
  "organisateurNom": "Asso Kanaga",
  "organisateurContact": "contact@kanaga.fr",
  "lieu": "Parc de la Tête d'Or",
  "ville": "Lyon",
  "prix": "150.00",
  "coutRepas": "30.50",
  "coutDeplacement": "45.00",
  "coutHebergement": "0.00",
  "paiementCb": "620.00",
  "paiementEspeces": "200.00"
}
```

Réponse `201` :

```json
{
  "@context": "/api/contexts/Evenement",
  "@id": "/api/evenements/1",
  "@type": "Evenement",
  "id": 1,
  "titre": "Festival Afro",
  "description": "Stand n°12, plein soleil",
  "dateDebut": "2026-06-13",
  "dateFin": "2026-06-14",
  "heureDebut": "10:00",
  "heureFin": "18:30",
  "organisateurNom": "Asso Kanaga",
  "organisateurContact": "contact@kanaga.fr",
  "lieu": "Parc de la Tête d'Or",
  "ville": "Lyon",
  "prix": "150.00",
  "coutRepas": "30.50",
  "coutDeplacement": "45.00",
  "coutHebergement": "0.00",
  "paiementCb": "620.00",
  "paiementEspeces": "200.00",
  "chiffreAffaires": "820.00",
  "statut": "prevu",
  "createdAt": "2026-11-29T13:29:38+01:00",
  "updatedAt": "2026-11-29T13:29:38+01:00",
  "marge": "594.50"
}
```

### Exemple : clôturer un événement

`PATCH /api/evenements/1` — `Content-Type: application/merge-patch+json`

```json
{ "statut": "termine", "paiementEspeces": "380.00" }
```

Seuls les champs envoyés changent. Ici, le chiffre d'affaires est recalculé avec le `paiementCb` déjà enregistré
(`620.00 + 380.00 = 1000.00`) et la marge passe à `774.50`.

---

## 6. Ressource Commande — `/api/commandes`

Une commande client à préparer et expédier. Elle est passée **soit sur un stand** (canal `evenement`), **soit en ligne**
(site, réseaux sociaux…).

### Opérations

| Méthode | URL | Description | Succès |
|---|---|---|---|
| `GET` | `/api/commandes` | Liste paginée, triée par deadline la plus proche | `200` |
| `GET` | `/api/commandes/{id}` | Détail | `200` |
| `POST` | `/api/commandes` | Création | `201` |
| `PATCH` | `/api/commandes/{id}` | Modification partielle (merge-patch) | `200` |
| `DELETE` | `/api/commandes/{id}` | Suppression | `204` |

### Champs

| Champ | Type | Accès | Règle |
|---|---|---|---|
| `id` | entier | lecture | |
| `canal` | énumération | lecture/écriture | `evenement` (défaut), `site`, `instagram`, `facebook`, `tiktok`, `whatsapp`, `autre` |
| `evenement` | IRI | lecture/écriture | voir *Règles selon le canal* |
| `dateCommande` | date | lecture/écriture | voir *Règles selon le canal* |
| `montant` | montant | lecture/écriture | voir *Règles selon le canal* |
| `statut` | énumération | lecture/écriture | `passee` (défaut), `faite`, `envoyee`, `recue` |
| `clientNom` | chaîne ≤ 255 | lecture/écriture | **obligatoire** — destinataire |
| `article` | chaîne ≤ 255 | lecture/écriture | **obligatoire** |
| `description` | texte ≤ 10 000 | lecture/écriture | facultatif (taille, couleur, personnalisation…) |
| `adresse` | chaîne ≤ 500 | lecture/écriture | **obligatoire** — adresse de livraison |
| `telephone` | chaîne ≤ 30 | lecture/écriture | **obligatoire** — chiffres, espaces, `+ . ( ) -`, au moins 6 chiffres |
| `email` | chaîne ≤ 180 | lecture/écriture | facultatif, adresse email valide |
| `dateEnvoi` | date | lecture/écriture | facultatif, sauf statut `envoyee` / `recue` |
| `numeroSuivi` | chaîne ≤ 100 | lecture/écriture | facultatif — numéro de suivi du colis, format libre |
| `deadline` | date | lecture/écriture | facultatif — date limite d'envoi promise au client |
| `createdAt` / `updatedAt` | horodatage | lecture seule | automatiques |

### Règles selon le canal

| | Canal `evenement` (stand) | Canaux en ligne |
|---|---|---|
| `evenement` | **obligatoire** | **interdit** (doit être absent ou `null`) |
| `dateCommande` | **calculée** = `dateDebut` de l'événement. La valeur envoyée est **ignorée** ; elle suit l'événement si sa date change | **obligatoire** |
| `montant` | facultatif — la vente est déjà comptée dans le chiffre d'affaires de l'événement | **obligatoire** (`"0"` si offert) |

> Pour calculer le **chiffre d'affaires en ligne**, additionner le `montant` des commandes dont le `canal` n'est pas
> `evenement`. Ne pas y ajouter les commandes de stand, déjà incluses dans le CA de leur événement.

### Cycle de vie et dates

```
passee ──► faite ──► envoyee ──► recue
```

- Le statut est libre (pas d'ordre imposé par l'API), mais une commande **`envoyee` ou `recue` doit avoir une `dateEnvoi`**.
- `dateEnvoi` et `deadline` ne peuvent pas être **antérieures à `dateCommande`** (le jour même est accepté).

### Filtres et tris (`GET /api/commandes`)

| Paramètre | Effet | Exemple |
|---|---|---|
| `clientNom` | contient | `?clientNom=diallo` |
| `statut` | égal | `?statut=envoyee` |
| `canal` | égal | `?canal=instagram` |
| `evenement` | commandes d'un événement (**IRI**) | `?evenement=/api/evenements/3` |
| `order[deadline]` | tri `asc` / `desc` | `?order[deadline]=asc` |
| `order[dateCommande]` | tri `asc` / `desc` | `?order[dateCommande]=desc` |

Tri par défaut : `deadline` croissante, **les commandes sans deadline en dernier**, puis par `id`.

### Exemple : commande prise sur un stand

`POST /api/commandes`

```json
{
  "canal": "evenement",
  "evenement": "/api/evenements/1",
  "clientNom": "Aïssatou Diallo",
  "article": "Robe wax taille M",
  "description": "Motif bleu/orange",
  "adresse": "12 rue des Lilas, 75019 Paris",
  "telephone": "06 12 34 56 78",
  "email": "aissatou@example.com",
  "deadline": "2026-06-30"
}
```

Réponse `201` — `dateCommande` reprend le début de l'événement, `montant` et `dateEnvoi` (vides) sont omis :

```json
{
  "@context": "/api/contexts/Commande",
  "@id": "/api/commandes/1",
  "@type": "Commande",
  "id": 1,
  "canal": "evenement",
  "evenement": "/api/evenements/1",
  "dateCommande": "2026-06-13",
  "statut": "passee",
  "clientNom": "Aïssatou Diallo",
  "article": "Robe wax taille M",
  "description": "Motif bleu/orange",
  "adresse": "12 rue des Lilas, 75019 Paris",
  "telephone": "06 12 34 56 78",
  "email": "aissatou@example.com",
  "deadline": "2026-06-30",
  "createdAt": "2026-11-29T13:29:39+01:00",
  "updatedAt": "2026-11-29T13:29:39+01:00"
}
```

### Exemple : commande en ligne

`POST /api/commandes`

```json
{
  "canal": "instagram",
  "dateCommande": "2026-11-03",
  "montant": "79.00",
  "clientNom": "Paul Ngoma",
  "article": "Chemise wax L",
  "adresse": "22 rue de Brest, 35000 Rennes",
  "telephone": "07 21 43 65 87"
}
```

Réponse `201` — pas de clé `evenement` (vide, donc omise) :

```json
{
  "@context": "/api/contexts/Commande",
  "@id": "/api/commandes/2",
  "@type": "Commande",
  "id": 2,
  "canal": "instagram",
  "dateCommande": "2026-11-03",
  "statut": "passee",
  "clientNom": "Paul Ngoma",
  "article": "Chemise wax L",
  "adresse": "22 rue de Brest, 35000 Rennes",
  "telephone": "07 21 43 65 87",
  "montant": "79.00",
  "createdAt": "2026-11-29T13:29:39+01:00",
  "updatedAt": "2026-11-29T13:29:39+01:00"
}
```

### Exemple : expédier une commande

`PATCH /api/commandes/1` — `Content-Type: application/merge-patch+json`

```json
{ "statut": "envoyee", "dateEnvoi": "2026-06-20", "numeroSuivi": "6A12345678901" }
```

### Exemple : transformer une commande de stand en commande en ligne

Il faut retirer l'événement **et** fournir les champs obligatoires en ligne, dans la même requête :

```json
{ "canal": "site", "evenement": null, "dateCommande": "2026-11-01", "montant": "45.00" }
```

---

## 7. Erreurs

Les erreurs suivent le format **RFC 7807** (`Content-Type: application/problem+json`), sauf celles de l'authentification.

| Code | Quand | Exemple de `detail` |
|---|---|---|
| `400` | Corps illisible, `id` envoyé à la création, **IRI d'un événement inexistant** | `Item not found for "/api/evenements/999".` |
| `401` | Token absent, invalide ou expiré ; identifiants de connexion faux | `JWT Token not found` |
| `404` | Ressource inexistante | `Not Found` |
| `405` | Méthode non supportée (`PUT`) | |
| `415` | `PATCH` sans `Content-Type: application/merge-patch+json` | `The content-type "application/ld+json" is not supported. Supported MIME types are "application/merge-patch+json".` |
| `422` | Données invalides (validation) | voir ci-dessous |

### Erreur de validation (`422`)

Toutes les violations sont renvoyées en une fois, chacune rattachée à son champ par `propertyPath` :

```json
{
  "@context": "/api/contexts/ConstraintViolation",
  "@type": "ConstraintViolation",
  "status": 422,
  "title": "An error occurred",
  "detail": "evenement: Une commande en ligne ne doit pas être liée à un événement.\nmontant: Le montant est obligatoire pour une commande en ligne (0 si offert).",
  "violations": [
    {
      "propertyPath": "evenement",
      "message": "Une commande en ligne ne doit pas être liée à un événement.",
      "code": null
    },
    {
      "propertyPath": "montant",
      "message": "Le montant est obligatoire pour une commande en ligne (0 si offert).",
      "code": null
    }
  ]
}
```

Cas courants donnant une `422` : champ obligatoire manquant ou vide, montant mal formé (`"12,50"`, `"-5"`, nombre JSON),
date impossible ou mal formée, valeur d'énumération inconnue (`"canal": "pigeon"`), règle métier non respectée.
Aucune donnée n'est enregistrée quand la requête est refusée.

**Côté client** : afficher chaque `message` sous le champ désigné par `propertyPath` ; à défaut, afficher `detail`.

---

## 8. Limites connues

- **Messages en anglais** : les messages des contraintes standard de Symfony restent en anglais
  (`"This value should not be blank."`), faute de composant de traduction installé. Les messages propres au métier sont
  en français. Le front valide les mêmes règles en amont, en français.
- **Pas de rafraîchissement de token** : se reconnecter après expiration (1 h).
- **Pas de `PUT`** : utiliser `PATCH` (merge-patch).
- **Valeurs nulles omises** dans les réponses (voir [Conventions](#2-conventions)).
- **Documentation interactive** (`/api/docs`) et point d'entrée (`/api`) désactivés en production.
