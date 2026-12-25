# ElecTracker — API

Backend de stockage pour le front ElecTracker. Symfony 7.3, API Platform 4, Doctrine, MySQL / MariaDB.
L'API persiste et relit. Les calculs (solde, prix unitaire, relevé synthétique d'un achat prépayé) restent dans le front.

Chaque utilisateur (compte Google) ne voit et ne modifie que ses propres données : compteurs, achats, relevés, paramètres.
Les identifiants fournis par le client ne sont uniques que par utilisateur.

## Prérequis

PHP ≥ 8.2, Composer, MySQL 8 ou MariaDB, extensions `pdo_mysql`, `intl`, `mbstring`, `ctype`, `iconv`.

## Configuration

```bash
composer install
cp .env .env.local
```

Dans `.env.local` (non versionné) :

```
DATABASE_URL="mysql://electracker:mot-de-passe@127.0.0.1:3306/electracker?serverVersion=8.0&charset=utf8mb4"
APP_SECRET=<openssl rand -hex 16>
GOOGLE_CLIENT_ID=<ID client OAuth Google, type « Application Web »>
ALLOWED_EMAILS=moi@gmail.com,autre@gmail.com
CORS_ALLOW_ORIGIN='^https://electracker\.haythi\.mg$'
SESSION_COOKIE_SECURE=1          # 0 uniquement en développement en HTTP
# DATABASE_SSL_CA=/chemin/ca.pem  # si le serveur SQL impose TLS (vérification du certificat)
```

- `ALLOWED_EMAILS` : seuls ces comptes Google peuvent se connecter. Liste vide = personne.
- Le compte SQL de l'application n'a besoin que de `SELECT, INSERT, UPDATE, DELETE` sur les tables ; `CREATE/ALTER/DROP` seulement pour migrer. Pas de `root`.

## Migration et lancement

```bash
php bin/console doctrine:migrations:migrate --no-interaction
symfony server:start        # ou : php -S 127.0.0.1:8000 -t public
```

La migration `Version20261129000000` remplace le schéma mono-utilisateur ; elle refuse de s'appliquer si `compteur`, `achat` ou `releve` contiennent des données.

## Authentification

Pas de jeton statique. Le front obtient un ID token Google (Google Identity Services) et l'échange :

| Route | Rôle |
|---|---|
| `POST /auth/google` `{"credential": "<id_token>"}` | Vérifie le jeton (signature, audience, email vérifié, liste `ALLOWED_EMAILS`) et ouvre une session : cookie `electracker_session` (`HttpOnly`, `Secure`, `SameSite=Lax`, 30 jours). Seule route publique. |
| `GET /auth/me` | Email de l'utilisateur connecté. |
| `POST /auth/logout` | Invalide la session. |

Le front envoie ses requêtes avec `credentials: 'include'`. Seul le hash du jeton de session est stocké en base. Une requête qui modifie des données avec une `Origin` hors `CORS_ALLOW_ORIGIN` est refusée (403).

## Ressources

Toutes les routes exigent la session. Réponses en `application/ld+json`. Dates en UTC (`2026-11-28T09:00:00.000Z`).

- `/compteurs`, `/achats`, `/releves` : GET (collection, item), POST, PUT, DELETE. Filtre `?compteur=/compteurs/{id}`. Pas de pagination.
- Compteur : `parent` (IRI d'un compteur principal ou `null`) en fait un divisionnaire ; un seul niveau, compteurs postpayés seulement ; omis dans un PUT, il reste inchangé. À l'import : `parentId`.
- `/parametres/1` : GET, PUT (une ligne par utilisateur, créée au premier PUT).
- Ressource d'un autre utilisateur : 404. Rattacher une ressource au compteur d'un autre : 422.
- `id` déjà pris (chez le même utilisateur) : 409. Id du corps différent de l'URL (PUT) : 422.

Les IRI ne portent pas de préfixe : `"compteur": "/compteurs/principal"`.

### Import des données d'un téléphone

`POST /import` (`Content-Type: application/json`, 5 Mo max), rattaché à l'utilisateur connecté, transactionnel et idempotent (un id déjà présent est ignoré, jamais écrasé ; tout est refusé si une ligne est invalide) :

```json
{
  "compteurs": [
    {
      "id": "1732000000000-aaa1111", "nom": "Maison", "mode": "prepaye",
      "achats":  [{"id": "a1", "date": "2026-10-01T08:00:00.000Z", "montantAr": 20000, "creditKwh": 52.5, "prixUnitaireArPerKwh": 380.95}],
      "releves": [{"id": "r1", "date": "2026-10-01T08:00:00.001Z", "creditRestantKwh": 60.5, "fromAchat": true}]
    }
  ],
  "parametres": {"budgetMensuelAr": 80000, "periodeGraphiques": "90", "compteurActifId": "1732000000000-aaa1111", "modePrincipal": "prepaye"}
}
```

Réponse : `{"created": {...}, "skipped": {...}}`. Les paramètres ne sont importés que si l'utilisateur n'en a pas encore enregistré.

## Tests

```bash
php bin/phpunit
```

SQLite (`var/test.db`, recréée à chaque test). Les tests couvrent le contrat, l'isolation entre utilisateurs, l'authentification (faux vérificateur Google) et l'import. Les migrations MySQL ne sont pas exécutées par PHPUnit.

## Déploiement

Voir `Dockerfile` et `docker-compose.yml` : l'API tourne dans un conteneur FrankenPHP (non-root, sans capabilities), exposée par un tunnel `cloudflared`. Les secrets sont dans `.env.prod` sur le serveur, jamais dans l'image.

## Lecture de l'index par IA

`POST /ai/meter-reading` envoie la photo (base64, 3 Mo max) à l'API Claude avec la clé de l'utilisateur, puis la jette.

- `GET/PUT /ai/config` : `enabled`, `apiKey` (`null` ou `""` la supprime), `model`. La clé est chiffrée en base (libsodium, dérivée de `APP_SECRET`) et n'est jamais renvoyée (seuls les 4 derniers caractères).
- `GET /ai/usage` : totaux (mois, depuis le début) et derniers appels avec jetons et coût en USD.
- Chaque appel, réussi ou non, est tracé dans `ai_call`. Le coût est estimé d'après `src/Ai/AiPricing.php` (à tenir à jour avec la grille Anthropic).
- `AI_MAX_CALLS_PER_DAY` (défaut 100) plafonne les lectures par utilisateur et par jour.
- Changer `APP_SECRET` rend les clés enregistrées illisibles : les ressaisir.
- Migration `Version20261130000000` (tables `user_ai_config`, `ai_call`).
