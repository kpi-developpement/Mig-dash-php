# Base de données MySQL — MIG Dashboard

MySQL 8, `utf8mb4`, moteur InnoDB. 21 tables fixes, plus une table `zdyn_<slot>` par fichier libre importé.
Le détail de chaque colonne (type, clés, commentaire) est dans [`sql/schema.sql`](../sql/schema.sql).

L'application PHP utilise **les mêmes tables et les mêmes données** que l'ancienne version Python, sans migration.

## 1. Tables par rôle

| Domaine | Table | Contenu |
|---|---|---|
| Comptes | `users` | Identifiant, mot de passe bcrypt, rôle, actif |
| | `custom_roles` | Rôles créés par l'administrateur |
| | `role_delegations` | Rôles créés pouvant gérer des comptes |
| | `user_departements` | Départements autorisés du compte |
| | `user_modules` | Onglets autorisés du compte |
| | `user_permissions` | Droits fins : `parametres:<page>`, `figer:<page>` |
| Imports | `import_log` | Un enregistrement par import, réussi ou non |
| Rapports | `mig_cr`, `p1_cr`, `bte_cr`, `wsf_cr` | Une ligne par rendez-vous, dédupliquée par `uk_key` |
| Primes | `zouhir_data` | **Table centrale** : toutes les sources des trois primes |
| | `prime_parametres` | Barèmes modifiés |
| | `prime_parametres_historique` | Avant / après de chaque modification |
| | `mois_figes` | Mois figés par page (`prime`, `chef`, `zone`) |
| | `resultats_figes` | Résultats conservés des mois figés |
| Fichiers libres | `custom_sources` | Registre des fichiers libres |
| | `zdyn_<slot>` | Lignes d'un fichier libre, hors calculs |
| Partage | `zouhir_public_sources` | Sources publiées sans clé et colonnes autorisées |
| | `powerbi_config` | Configuration Power BI, une seule ligne (`id = 1`) |
| Inutilisées | `conducteur_data` | Ancien import Conducteur, désactivé |
| | `zouhir_api_keys` | Anciennes clés API V4.5 |

Les deux tables inutilisées peuvent contenir de l'historique : ne pas les supprimer sans sauvegarde.

## 2. Relations

```text
users ──< user_departements, user_modules, user_permissions   (supprimés avec le compte)
users ──< import_log, custom_roles, custom_sources, prime_parametres(_historique),
          mois_figes, zouhir_public_sources, zouhir_api_keys, powerbi_config
import_log ──< mig_cr, p1_cr, bte_cr, wsf_cr, zouhir_data, conducteur_data   (last_import_id)
mois_figes ──< resultats_figes                                (supprimés avec le mois figé)
```

Deux liens ne sont **pas** protégés par une clé étrangère : `users.role` → `custom_roles.name`, et `custom_sources.table_name` → table `zdyn_…`.

## 3. Règles que le schéma ne montre pas

- **Mois** : toujours `AAAA-MM` (`2026-06`). Les fichiers écrivent `2026-M6` ; la conversion se fait à l'import.
- **Dates techniques** (`created_at`, `imported_at`…) : en UTC, remplies par l'application et non par MySQL.
- **Rapports (`*_cr`)** : une clé `uk_key` déjà présente est mise à jour (`ON DUPLICATE KEY UPDATE`), sans toucher à `first_seen_at`.
- **`zouhir_data`** : un import remplace uniquement les mois présents dans le fichier, pour cette source, dans une seule transaction.
- **Aucune ligne = pas de restriction** pour `user_departements` et `user_modules`.
- **Barèmes** : une valeur absente de `prime_parametres` prend la valeur par défaut du code. Les pondérations d'une page totalisent 100 %.
- **Mois figé** (`mois_figes.actif = 1`) : barèmes gelés, imports de ce mois refusés, résultats relus depuis `resultats_figes`. Défiger met `actif` à 0.
- **Gel automatique** : le 10, pour le mois précédent, jamais un samedi. Un mois ayant déjà une ligne, même défigée, n'est pas regelé.
- **JSON** : MySQL réordonne les clés des objets. Ne pas compter sur l'ordre des colonnes dans `row_data`.

### Sources dans `zouhir_data.source_slot`

| Usage | Valeurs |
|---|---|
| Fichiers historiques (9) | `vol_racc`, `comparaison_mainteneurs_ftth`, `gem_nok_tcd`, `delais_audit_ftth`, `delais_1er_rdv_tcd`, `taux_5_racc_nok`, `taux_5_racc_ok`, `taux_racc_graphe`, `new_tcd_report` |
| Prime (2) | `prime_p1_p2`, `prime_gem_nok` |
| Complémentaires (4) | `penalites`, `fraude_pto`, `taux_declenche`, `absence_technicien` |
| Stockage seul (1) | `taux_de_report` |

## 4. Requêtes utiles (lecture seule)

```sql
-- Mois disponibles et nombre de lignes par source
SELECT source_slot, period, COUNT(*) AS lignes, MAX(imported_at) AS dernier_import
FROM zouhir_data GROUP BY source_slot, period ORDER BY source_slot, period DESC;

-- Derniers imports en erreur
SELECT imported_at, report_type, file_name, error
FROM import_log WHERE error IS NOT NULL ORDER BY id DESC LIMIT 20;

-- Pénalités d'un mois par département (montant brut, tel qu'écrit dans le fichier)
SELECT departement, row_data->>'$."PENALITE"' AS type, row_data->>'$."MONTANT"' AS montant
FROM zouhir_data WHERE source_slot = 'penalites' AND period = '2026-10';

-- Mois actuellement figés
SELECT m.page, m.period, m.fige_le, COALESCE(u.username, 'automatique') AS fige_par
FROM mois_figes m LEFT JOIN users u ON u.id = m.fige_par
WHERE m.actif = 1 ORDER BY m.period DESC, m.page;
```

## 5. Installer et sauvegarder

Base neuve :

```bash
mysql -u root -p -e "CREATE DATABASE mig_dashboard CHARACTER SET utf8mb4"
```

```bash
mysql -u root -p mig_dashboard < sql/schema.sql
```

Sauvegarde de la base existante, à faire avant toute bascule :

```bash
mysqldump -h SERVEUR -u UTILISATEUR -p --single-transaction --routines NOM_BASE > sauvegarde.sql
```

Le compte MySQL de l'application a besoin de `SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, REFERENCES` : `CREATE` et `DROP` servent aux tables `zdyn_…`.
