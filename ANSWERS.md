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

- J'ai remplacé les recherches successives dans les repositories par une requête SQL unique regroupant `galaxy`, `modeles`, `modeles_files` et `directus_files`. Le contrôleur rassemble ensuite les lignes dans le tableau utilisé par le template. Cette modification supprime le chargement N+1 observé dans les logs Symfony.
- J'ai ajouté une migration Doctrine avec trois indexes :
  - `idx_galaxy_modele` sur `galaxy.modele`;
  - `idx_modeles_files_modeles_id` sur `modeles_files.modeles_id`;
  - `idx_modeles_files_directus_files_id` sur `modeles_files.directus_files_id`.
- J'ai ajouté un cache Symfony d'une heure pour les données du carousel. La réponse HTTP est publique, avec un cache navigateur de 5 minutes et un cache partagé de 1 heure. Un ETag est calculé à partir du contenu HTML.
- J'ai configuré Docker Compose pour démarrer Symfony en mode production avec `APP_ENV=prod` et `APP_DEBUG=0`.
- J'ai ajouté `loading="lazy"` aux images secondaires, `fetchpriority="high"` à la première image principale et `decoding="async"` aux images du carousel.
- J'ai ajouté les attributs `width` et `height` à partir des dimensions enregistrées dans `directus_files`. Cela réserve l'espace nécessaire pendant le chargement et limite le décalage de mise en page.
- J'ai généré des variantes WebP de 640 px et 1200 px pour les images du dossier `app/assets/img`. Le script `app/bin/optimize-images.php` permet de les régénérer après un ajout ou une modification d'image.
- J'ai utilisé `picture`, `source` et `srcset` dans le template afin de charger une taille adaptée à l'écran. Les fichiers JPG originaux ne sont plus utilisés pour les images du carousel.
- J'ai ajouté un fichier `.htaccess` avec du cache long terme pour les images WebP, JPEG et PNG.
- J'ai ajouté les modules GD JPEG et WebP dans le Dockerfile. Apache écoute sur le port 80 interne du conteneur, publié sur le port 8888 par Docker Compose.
- J'ai remplacé l'ancien serveur PHP intégré monothread par Apache. Les requêtes Symfony passent par `public/index.php` et les fichiers statiques peuvent être servis directement par Apache.
- J'ai corrigé Docker Compose pour créer directement PostgreSQL sous le nom `guitareboissieres` et fourni explicitement `DATABASE_URL`.
- J'ai ajouté le rôle PostgreSQL `user` au dump SQL pour supprimer les erreurs `role "user" does not exist` lors de l'import.
- J'ai installé l'extension PHP `intl`, afin de retirer l'avertissement rencontré au chargement de Symfony.
- J'ai ajouté une pagination initiale de 6 galaxies par page, avec un lien « Afficher plus ». Cela évite de rendre les 21 sections et leurs images dès la première demande.
- J'ai ajouté un cache HTML de chaque page, en complément du cache des données du carousel.
- J'ai ajouté la compilation des assets avec `asset-map:compile`. Les fichiers WebP sont maintenant accessibles sous `/assets/img/optimized/...` avec leur digest.

La requête regroupée récupère uniquement l'identifiant, le titre, la description, les noms de fichiers et leurs dimensions. Après exécution locale avec `EXPLAIN (ANALYZE, BUFFERS)`, elle prend environ 0,77 ms.

Les 292 variantes WebP produites représentent environ 11 Mo, contre environ 917 Mo pour l'ensemble des images sources présentes dans `app/assets/img`.

### Problèmes rencontrés pendant les tests

- La première configuration Docker créait PostgreSQL sous le nom `db`, alors que Symfony cherchait `guitareboissieres`. Cela provoquait des erreurs 500 `database "guitareboissieres" does not exist`. Docker Compose et `DATABASE_URL` ont été corrigés.
- Le dump SQL référence le propriétaire `user`, qui n'existait pas dans le conteneur PostgreSQL. Le dump crée maintenant ce rôle s'il est absent.
- Le template générait auparavant des noms digestés qui n'étaient pas compilés en environnement de production. `asset-map:compile` est maintenant une étape obligatoire et les images sont servies sous `/assets/img/optimized`.
- Le serveur PHP intégré était monothread et bloquait les ressources statiques pendant les requêtes lentes. Il a été remplacé par Apache.
- Symfony affichait un avertissement pour l'extension PHP `intl`. Cette extension est maintenant installée dans le Dockerfile.

## Conclusion

L'application répond désormais avec une requête de données regroupée au lieu de plusieurs dizaines de recherches successives. Dans l'environnement Docker local, j'ai comparé les temps avec `curl` :

- avant modification : 39,291 secondes;
- première page optimisée avec Apache : environ 3,936 secondes;
- page 2 optimisée avec Apache : environ 3,917 secondes;
- chargement chaud observé : environ 5,611 secondes;
- une variante WebP compilée : environ 54 ms.

Ces temps restent plus élevés que les objectifs attendus pour une page de boutique dans cet environnement. Une partie du retard est liée à l'hôte Docker, au démarrage des processus Symfony et à l'absence d'une CDN locale. Il faut maintenant mesurer sur le VPS réel avec Lighthouse, Chrome DevTools et plusieurs utilisateurs simultanés.

Après les modifications, j'ai pu valider :

- un code HTTP 200 sur `/carousel`;
- une syntaxe Twig correcte;
- un conteneur Symfony correctement injecté;
- trois indexes PostgreSQL actifs;
- une requête SQL regroupée exécutée en moins d'une milliseconde;
- 292 variantes WebP disponibles.
- une première page limitée à 6 galaxies;
- une image WebP servie séparément en environ 54 ms;
- les erreurs SQL de base absentes après une importation propre;
- Apache démarré sur le port 8888.

Il reste une optimisation importante : les images sont encore présentes dans le même dossier que l'application. Sur un environnement réel, un CDN ou un stockage objet avec `Cache-Control` permettrait de retirer la bande passante des assets du serveur PHP/Apache.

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

L'application est disponible à l'adresse :

```text
http://127.0.0.1:8888/carousel
```

Pour vérifier l'application :

```bash
docker compose ps
docker compose exec optimization-php php bin/console lint:twig templates
docker compose exec optimization-php php bin/console lint:container
docker compose exec optimization-php php bin/console cache:clear --env=prod --no-debug
```

Pour vider uniquement le cache applicatif :

```bash
docker compose exec optimization-php php bin/console cache:pool:clear cache.app
```

Le script de génération des images peut être relancé après l'ajout ou la modification des fichiers sources :

```bash
docker compose exec optimization-php php -d memory_limit=-1 bin/optimize-images.php
```
