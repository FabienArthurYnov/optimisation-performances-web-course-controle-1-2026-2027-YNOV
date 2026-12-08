# Document d'analyse

## Pourquoi les performances sont importantes ?

Les performances web influencent directement la capacité du site à attirer et convertir des visiteurs. Une page lente augmente le taux de rebond, réduit le nombre de produits consultés et dégrade le taux de conversion. Une mauvaise valeur du LCP peut aussi défavoriser le référencement naturel.

Pour cette boutique, cela représente une perte potentielle directe de chiffre d'affaires : les visiteurs peuvent quitter la page avant même de voir les guitares. Les problèmes sont particulièrement sensibles sur un VPS limité à 2 coeurs et 2 Go de RAM, avec des utilisateurs potentiellement éloignés du serveur situé au Canada.

## Hypothèse des problématiques

- La page charge les données avec une succession de requêtes : les 21 galaxies sont d'abord récupérées, puis chaque modèle, les associations `modeles_files`, puis chaque fichier Directus. Le contrôleur suit donc un schéma N+1.
- Cette logique peut provoquer plusieurs centaines de requêtes SQL : une requête pour les galaxies, 21 requêtes de modèles, 21 requêtes d'associations et jusqu'à 164 requêtes de fichiers.
- Sur l'environnement Docker local, une première mesure a donné un temps de chargement de 39,291 secondes pour une réponse HTML de 66 489 octets.
- Le dossier `app/assets/img` contient 230 fichiers pour 961 727 957 octets, soit environ 917 Mo au total.
- Les balises `<img>` ne possèdent ni lazy-loading, ni `srcset`, ni dimensions `width` et `height`. Les images sources peuvent être plusieurs mégaoctets alors qu'elles sont affichées dans des zones plus petites.
- Toutes les sections du carousel sont rendues en même temps, sans pagination ni chargement progressif.
- Aucun cache HTTP ou applicatif n'était initialement actif pour cette page.

## Mesures et tests

Mesures réalisées sur les conteneurs locaux :

- Les conteneurs `optimization-php` et `postgres` sont démarrés avec Docker Compose.
- `/carousel` répond avec un code HTTP 200, mais le chargement initial nécessite 39,291 secondes.
- La base contient 21 galaxies, 28 modèles, 164 associations `modeles_files` et 229 fichiers dans `directus_files`.
- Le profil Symfony confirme une première requête sur `galaxy`, puis des requêtes successives sur `modeles`, `modeles_files` et `directus_files`.
- Le dossier d'images représente environ 917 Mo alors que la base référence 229 fichiers.

### Outils

- **Symfony Web Profiler** : nombre de requêtes SQL, durée des requêtes, temps de rendu Twig et temps total.
- **Chrome DevTools, Performance et Network** : TTFB, FCP, LCP, CLS, nombre de requêtes, taille transférée et temps de chargement des images.
- **Lighthouse** : Core Web Vitals, formats d'image, lazy-loading et opportunités de redimensionnement.
- **curl** : mesure du code HTTP, du temps total, du TTFB et de la taille du HTML.
- **PostgreSQL** : `EXPLAIN (ANALYZE, BUFFERS)` pour mesurer la requête regroupée et `pg_stat_statements` pour identifier les requêtes les plus fréquentes.
- **Tests de charge** : k6, JMeter ou ApacheBench pour tester plusieurs utilisateurs simultanés.

## Solutions

### Modifications réalisées

- J'ai remplacé les recherches successives du contrôleur par une requête SQL unique regroupant `galaxy`, `modeles`, `modeles_files` et `directus_files`. Les données sont ensuite structurées une seule fois pour construire le carousel.
- J'ai ajouté une migration Doctrine contenant les indexes nécessaires :
  - `idx_galaxy_modele` sur `galaxy.modele`;
  - `idx_modeles_files_modeles_id` sur `modeles_files.modeles_id`;
  - `idx_modeles_files_directus_files_id` sur `modeles_files.directus_files_id`.
- J'ai ajouté un cache Symfony d'une heure pour les données du carousel et un cache HTML pour chaque page.
- Docker Compose démarre Symfony en mode production avec `APP_ENV=prod` et `APP_DEBUG=0`.
- J'ai limité la première vue à 6 galaxies avec un lien « Afficher plus ».
- J'ai ajouté `loading="lazy"` aux images secondaires, `fetchpriority="high"` à la première image principale et `decoding="async"` aux images.
- J'ai ajouté les attributs `width` et `height` à partir des dimensions enregistrées dans `directus_files`.
- J'ai généré des variantes WebP de 640 px et 1200 px avec `app/bin/optimize-images.php`.
- J'ai utilisé `picture`, `source` et `srcset` dans le template.
- Apache sert les fichiers statiques compilés directement après `asset-map:compile`.
- J'ai corrigé Docker Compose et `DATABASE_URL` pour utiliser directement la base `guitareboissieres`.
- J'ai ajouté les modules GD JPEG, GD WebP et `intl` dans le Dockerfile.

Après exécution locale avec `EXPLAIN (ANALYZE, BUFFERS)`, la requête regroupée prend environ 0,77 ms.

Les 292 variantes WebP produites représentent environ 11 Mo, contre environ 917 Mo pour les images sources.

### Problèmes rencontrés pendant les tests

- PostgreSQL était initialement créé sous le nom `db`, alors que Symfony cherchait `guitareboissieres`.
- Le dump SQL faisait référence au rôle `user`, absent sur une nouvelle base.
- Le template utilisait des noms digestés avant que les assets soient compilés en production.
- Le serveur PHP intégré était monothread et bloquait les ressources statiques.
- Symfony affichait un avertissement pour l'extension `intl`.

## Conclusion

L'application répond avec une requête de données regroupée au lieu du chargement N+1 initial. Les mesures locales restent variables : les tests répétés donnent généralement une réponse HTML entre 4 et 6 secondes. Les assets individuels sont nettement plus rapides.

Le rapport Lighthouse réalisé sur `http://127.0.0.1:8888/carousel?page=3` est positif :

- Performance : 92;
- Accessibilité : 90;
- Bonnes pratiques : 96;
- SEO : 91;
- FCP : 0,3 s;
- LCP : 0,6 s;
- CLS : 0,004;
- TBT : 0 ms.

La principale faiblesse restante dans ce rapport est le TTFB : Lighthouse a mesuré un temps de réponse du document initial de 4,980 s. Cela limite également le Speed Index, mesuré à 3,2 s.

J'ai pu valider :

- un code HTTP 200 sur `/carousel`;
- une syntaxe Twig correcte;
- un conteneur Symfony correctement injecté;
- trois indexes PostgreSQL actifs;
- une requête SQL regroupée exécutée en moins d'une milliseconde;
- 292 variantes WebP disponibles;
- une première page limitée à 6 galaxies;
- Apache actif sur le port 8888.

Les prochaines mesures devront être faites sur le VPS réel, avec Lighthouse et un test de charge. Le serveur HTTP peut aussi bénéficier d'une compression supplémentaire, d'un CDN et d'un cache partagé Redis si l'application est déployée sur plusieurs instances.

À plus long terme, je mettrais en place une surveillance APM/RUM pour mesurer le TTFB, le LCP, le CLS et les taux de conversion. PostgreSQL pourrait être surveillé avec `pg_stat_statements`, le cache Symfony pourrait évoluer vers Redis si plusieurs instances devaient partager le même cache, et les images pourraient être transformées automatiquement à l'import. Avec davantage de trafic, l'application pourrait être placée derrière un reverse proxy ou derrière plusieurs instances PHP avec un load balancer.

## Lancer l'application optimisée

Depuis la racine du projet :

```bash
docker compose up -d --build
psql postgres://postgres:password@localhost/postgres -f app/var/db.sql
docker compose exec optimization-php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec optimization-php php -d memory_limit=-1 bin/optimize-images.php
docker compose exec optimization-php php bin/console asset-map:compile --env=prod --no-debug
```

Puis ouvrir `http://127.0.0.1:8888/carousel`.

Vérification :

```bash
docker compose ps
docker compose exec optimization-php php bin/console lint:twig templates
docker compose exec optimization-php php bin/console lint:container
```
