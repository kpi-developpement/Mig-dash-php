# MIG Dashboard — version PHP

Suivi des CR (Migration, P1, BTE/BTW, WSF), primes (Conducteur, Chef d'équipe, Responsable de zone), données Zouheir et Power BI.

- **PHP 7.4 ou plus, sans framework ni Composer.**
- **HTML, CSS et JavaScript simples** : rien à compiler.
- **Même base MySQL** que l'ancienne version Python : mêmes tables, mêmes comptes, mêmes mots de passe.

## Installer

Il faut PHP 7.4+ avec les extensions `pdo_mysql`, `mbstring`, `zip`, `xmlreader`, `dom` et `zlib`, MySQL 8, et Apache (`mod_rewrite`, `AllowOverride All`) ou nginx.

1. Copier `.env.example` en `.env`, puis remplir la base et `JWT_SECRET`.
2. Lancer l'installation. Elle crée seulement ce qui manque ; les données existantes ne sont pas modifiées.

   ```bash
   php bin/installer.php
   ```

3. Faire pointer le site sur le dossier **`public`** ; le reste du projet ne doit pas être visible du web. Exemple nginx : [`docs/nginx.conf.example`](docs/nginx.conf.example).

Pour essayer sans serveur web, puis ouvrir <http://127.0.0.1:8080> :

```bash
php -d upload_max_filesize=100M -d post_max_size=110M -d memory_limit=1G -S 127.0.0.1:8080 -t public public/router.php
```

Avec XAMPP ou WAMP, le dossier complet peut être posé dans `htdocs` : le `.htaccess` renvoie vers `public` et bloque le reste.

## Remplacer l'ancienne application

1. Sauvegarder la base :

   ```bash
   mysqldump -u root -p --single-transaction kyntus_mig_dashboard > sauvegarde.sql
   ```

2. Mettre dans `.env` la même base et, si possible, le même `JWT_SECRET` que l'ancienne application.
3. Comparer un mois connu sur les trois primes et les quatre rapports.
4. Arrêter l'ancienne application, puis mettre celle-ci à la même adresse. Les adresses `/api/...` utilisées par Power BI ou Excel restent identiques.

Les deux versions peuvent lire la même base pendant la comparaison. Éviter d'importer dans les deux en même temps.

## Gel automatique

À partir du 10 du mois (sauf le samedi), le mois précédent est figé à l'ouverture de l'application. Pour ne pas dépendre d'une visite, planifier aussi :

```bash
15 6 * * * php /var/www/mig-dash-php/bin/gel_automatique.php
```

Un mois défigé à la main n'est jamais refigé. Réglages : `AUTO_FREEZE_*` dans `.env`.

## Où modifier quoi

| Besoin | Fichier |
|---|---|
| Barèmes par défaut, figement | `src/services/parametres.php` |
| Calcul des primes | `src/services/prime.php`, `chef.php`, `zone.php`, `indicateurs.php` |
| Rapports MIG, P1, BTE, WSF | `src/services/rapports.php` |
| Reconnaissance et import des fichiers | `src/services/sources.php`, `import.php`, `sources_libres.php` |
| Exports Excel | `src/services/exports.php` |
| Départements, zones, chargés d'affaires | `src/departements.php` |
| Droits et connexion | `src/auth.php`, `src/routes/comptes.php` |
| Adresses de l'API | `src/routes/*.php` |
| Pages à l'écran | `public/assets/js/pages/*.js` |
| Styles | `public/assets/css/*.css` |
| Tables MySQL | [`sql/schema.sql`](sql/schema.sql), [documentation](docs/BASE_DE_DONNEES_MYSQL.md) |

Pour les arrondis, utiliser `arrondi()` et non `round()` : `round()` de PHP ne donne pas toujours le même résultat que l'ancienne version, ce qui change des primes.

## En cas de problème

| Message | Cause |
|---|---|
| « JWT_SECRET absent ou trop court » | Remplir `.env` |
| Page affichée mais erreur 404 sur `/api/` | `mod_rewrite` ou `AllowOverride All` manquant |
| « authentication method unknown to the client » | PHP 7.4 sans OpenSSL : activer l'extension, ou créer le compte MySQL avec `mysql_native_password` |
| Fichier refusé car trop gros | `public/.user.ini` ou `public/.htaccess`, puis `MAX_UPLOAD_MB` |
| Toujours renvoyé à la connexion | En-tête `Authorization` retiré par le serveur ou un proxy |

Les erreurs techniques sont écrites dans le journal d'erreurs PHP du serveur, jamais affichées à l'écran.
