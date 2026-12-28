-- =====================================================================
-- MIG Dashboard — schéma MySQL 8 (identique à backend/models.py, V4.22)
--
-- Base NEUVE uniquement. Sur la base existante, les tables sont déjà là :
-- IF NOT EXISTS les laisse intactes, sans rien modifier.
-- Toutes les dates techniques (created_at, imported_at…) sont en UTC.
-- Le compte admin n'est pas créé ici (voir docs/GUIDE_MIGRATION_PHP.md).
-- =====================================================================
SET NAMES utf8mb4;

-- Comptes de connexion
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(64) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,  -- bcrypt, préfixe $2b$ (lisible par password_verify)
  `role` VARCHAR(32) NOT NULL,  -- admin, manager, viewer ou custom_roles.name (pas de clé étrangère)
  `active` TINYINT(1) NOT NULL,
  `must_change_password` TINYINT(1) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ix_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Journal de tous les imports
CREATE TABLE IF NOT EXISTS `import_log` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT,
  `report_type` VARCHAR(64) NOT NULL,  -- mig, p1, bte, wsf, zouhir:<slot>
  `file_name` VARCHAR(255) NOT NULL,
  `nb_rows_source` INT NOT NULL,
  `nb_rows_new` INT NOT NULL,
  `nb_rows_updated` INT NOT NULL,  -- lignes mises à jour ou remplacées
  `imported_at` DATETIME NOT NULL,
  `error` TEXT,  -- NULL = import réussi
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mois figés par page
CREATE TABLE IF NOT EXISTS `mois_figes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `page` VARCHAR(16) NOT NULL,  -- prime, chef, zone
  `period` VARCHAR(7) NOT NULL,  -- AAAA-MM
  `parametres` JSON NOT NULL,  -- copie des barèmes au figement
  `actif` TINYINT(1) NOT NULL,  -- 0 = défigé
  `fige_par` INT,  -- NULL = gel automatique
  `fige_le` DATETIME NOT NULL,
  `defige_par` INT,
  `defige_le` DATETIME,
  `motif` TEXT,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`fige_par`) REFERENCES `users` (`id`),
  FOREIGN KEY (`defige_par`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rôles créés par l'admin (en plus de admin / manager / viewer, définis dans le code)
CREATE TABLE IF NOT EXISTS `custom_roles` (
  `name` VARCHAR(32) NOT NULL,
  `label` VARCHAR(64) NOT NULL,
  `uses_departements` TINYINT(1) NOT NULL,  -- 1 = comptes limités à des départements
  `can_upload` TINYINT(1) NOT NULL,
  `created_by` INT,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`name`),
  FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rôles créés autorisés à gérer des comptes dans leur périmètre
CREATE TABLE IF NOT EXISTS `role_delegations` (
  `role_name` VARCHAR(32) NOT NULL,
  `can_manage_accounts` TINYINT(1) NOT NULL,
  PRIMARY KEY (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Départements autorisés par compte (aucune ligne = tous)
CREATE TABLE IF NOT EXISTS `user_departements` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `departement` INT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_departement` (`user_id`, `departement`),
  KEY `ix_user_departements_user_id` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Onglets autorisés par compte (aucune ligne = tous ceux du rôle)
CREATE TABLE IF NOT EXISTS `user_modules` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `module` VARCHAR(32) NOT NULL,  -- mig, p1, bte, wsf, zouhir, prime, chef, zone, powerbi, admin
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_module` (`user_id`, `module`),
  KEY `ix_user_modules_user_id` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Droits fins par compte : parametres:<page>, figer:<page>
CREATE TABLE IF NOT EXISTS `user_permissions` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `permission` VARCHAR(64) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_permission` (`user_id`, `permission`),
  KEY `ix_user_permissions_user_id` (`user_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rapport Migration
CREATE TABLE IF NOT EXISTS `mig_cr` (
  `charge` VARCHAR(128),
  `code_departement` INT,
  `statut_cr` VARCHAR(64),
  `sttt_tecnow` VARCHAR(64),
  `type_commande_mkt` VARCHAR(64),
  `date_rdv_racc` DATETIME,
  `id` INT NOT NULL AUTO_INCREMENT,
  `uk_key` VARCHAR(128) NOT NULL,  -- clé de déduplication (Idnt Fyt, sinon colonne de repli)
  `raw_extra` JSON,  -- autres colonnes du fichier
  `first_seen_at` DATETIME NOT NULL,
  `last_updated_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_mig_cr_charge` (`charge`),
  KEY `ix_mig_cr_code_departement` (`code_departement`),
  KEY `ix_mig_cr_date_rdv_racc` (`date_rdv_racc`),
  KEY `ix_mig_cr_last_updated_at` (`last_updated_at`),
  KEY `ix_mig_cr_statut_cr` (`statut_cr`),
  KEY `ix_mig_cr_type_commande_mkt` (`type_commande_mkt`),
  UNIQUE KEY `ix_mig_cr_uk_key` (`uk_key`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rapport P1
CREATE TABLE IF NOT EXISTS `p1_cr` (
  `charge` VARCHAR(128),
  `code_postal` VARCHAR(16),
  `departement` INT,
  `statut` VARCHAR(64),
  `debut_fenetre_arrivee` DATETIME,
  `debut_planifie` DATETIME,
  `id` INT NOT NULL AUTO_INCREMENT,
  `uk_key` VARCHAR(128) NOT NULL,  -- clé de déduplication (Idnt Fyt, sinon colonne de repli)
  `raw_extra` JSON,  -- autres colonnes du fichier
  `first_seen_at` DATETIME NOT NULL,
  `last_updated_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_p1_cr_charge` (`charge`),
  KEY `ix_p1_cr_debut_fenetre_arrivee` (`debut_fenetre_arrivee`),
  KEY `ix_p1_cr_debut_planifie` (`debut_planifie`),
  KEY `ix_p1_cr_departement` (`departement`),
  KEY `ix_p1_cr_last_updated_at` (`last_updated_at`),
  KEY `ix_p1_cr_statut` (`statut`),
  UNIQUE KEY `ix_p1_cr_uk_key` (`uk_key`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rapport BTE / BTW
CREATE TABLE IF NOT EXISTS `bte_cr` (
  `bte_wsf` VARCHAR(16),
  `code_departement` INT,
  `statut_rdv_tecnow` VARCHAR(64),
  `semaine_validation` VARCHAR(16),
  `date_validation` DATETIME,
  `id` INT NOT NULL AUTO_INCREMENT,
  `uk_key` VARCHAR(128) NOT NULL,  -- clé de déduplication (Idnt Fyt, sinon colonne de repli)
  `raw_extra` JSON,  -- autres colonnes du fichier
  `first_seen_at` DATETIME NOT NULL,
  `last_updated_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_bte_cr_bte_wsf` (`bte_wsf`),
  KEY `ix_bte_cr_code_departement` (`code_departement`),
  KEY `ix_bte_cr_date_validation` (`date_validation`),
  KEY `ix_bte_cr_last_updated_at` (`last_updated_at`),
  KEY `ix_bte_cr_semaine_validation` (`semaine_validation`),
  KEY `ix_bte_cr_statut_rdv_tecnow` (`statut_rdv_tecnow`),
  UNIQUE KEY `ix_bte_cr_uk_key` (`uk_key`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rapport WSF
CREATE TABLE IF NOT EXISTS `wsf_cr` (
  `charge` VARCHAR(128),
  `departement` INT,
  `type_entreprise` VARCHAR(32),
  `statut_wo` VARCHAR(32),
  `statut_rdv` VARCHAR(32),
  `taux_declenchement_gem` INT,  -- valeur brute du fichier
  `semaine` INT,
  `date_debut_plnn` DATETIME,
  `id` INT NOT NULL AUTO_INCREMENT,
  `uk_key` VARCHAR(128) NOT NULL,  -- clé de déduplication (Idnt Fyt, sinon colonne de repli)
  `raw_extra` JSON,  -- autres colonnes du fichier
  `first_seen_at` DATETIME NOT NULL,
  `last_updated_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_wsf_cr_charge` (`charge`),
  KEY `ix_wsf_cr_date_debut_plnn` (`date_debut_plnn`),
  KEY `ix_wsf_cr_departement` (`departement`),
  KEY `ix_wsf_cr_last_updated_at` (`last_updated_at`),
  KEY `ix_wsf_cr_semaine` (`semaine`),
  KEY `ix_wsf_cr_statut_rdv` (`statut_rdv`),
  KEY `ix_wsf_cr_statut_wo` (`statut_wo`),
  KEY `ix_wsf_cr_type_entreprise` (`type_entreprise`),
  UNIQUE KEY `ix_wsf_cr_uk_key` (`uk_key`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Données Zouheir : une ligne par ligne de fichier (source de toutes les primes)
CREATE TABLE IF NOT EXISTS `zouhir_data` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `source_slot` VARCHAR(64) NOT NULL,  -- ex. vol_racc, penalites
  `period` VARCHAR(7),  -- AAAA-MM
  `departement` INT,
  `row_data` JSON NOT NULL,  -- ligne complète du fichier {colonne: valeur}, cellules vides absentes
  `imported_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_zouhir_data_departement` (`departement`),
  KEY `ix_zouhir_data_imported_at` (`imported_at`),
  KEY `ix_zouhir_data_period` (`period`),
  KEY `ix_zouhir_data_source_slot` (`source_slot`),
  KEY `ix_zouhir_slot_dept` (`source_slot`, `departement`),
  KEY `ix_zouhir_slot_period` (`source_slot`, `period`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Publication API sans clé, par source
CREATE TABLE IF NOT EXISTS `zouhir_public_sources` (
  `source_slot` VARCHAR(64) NOT NULL,
  `enabled` TINYINT(1) NOT NULL,
  `allowed_columns` JSON NOT NULL,  -- liste blanche des colonnes publiques
  `updated_by` INT,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`source_slot`),
  FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- HISTORIQUE V4.5 : plus utilisée par le code
CREATE TABLE IF NOT EXISTS `zouhir_api_keys` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(120) NOT NULL,
  `source_slot` VARCHAR(64) NOT NULL,
  `token_hash` VARCHAR(64) NOT NULL,  -- SHA-256 de la clé
  `token_prefix` VARCHAR(16) NOT NULL,
  `allowed_columns` JSON NOT NULL,
  `allowed_period` VARCHAR(7),
  `allowed_departement` INT,
  `created_by` INT,
  `created_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `revoked_at` DATETIME,
  `last_used_at` DATETIME,
  PRIMARY KEY (`id`),
  KEY `ix_zouhir_api_keys_source_slot` (`source_slot`),
  UNIQUE KEY `ix_zouhir_api_keys_token_hash` (`token_hash`),
  FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- HISTORIQUE : import désactivé, plus lue par les rapports
CREATE TABLE IF NOT EXISTS `conducteur_data` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `report_slot` VARCHAR(32) NOT NULL,
  `departement` INT,
  `date_metier` DATETIME,
  `row_data` JSON NOT NULL,
  `imported_at` DATETIME NOT NULL,
  `last_import_id` INT,
  PRIMARY KEY (`id`),
  KEY `ix_cond_slot_dept` (`report_slot`, `departement`),
  KEY `ix_conducteur_data_date_metier` (`date_metier`),
  KEY `ix_conducteur_data_departement` (`departement`),
  KEY `ix_conducteur_data_imported_at` (`imported_at`),
  KEY `ix_conducteur_data_report_slot` (`report_slot`),
  FOREIGN KEY (`last_import_id`) REFERENCES `import_log` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Registre des fichiers libres (chacun a sa propre table zdyn_<slot>)
CREATE TABLE IF NOT EXISTS `custom_sources` (
  `slot` VARCHAR(64) NOT NULL,
  `label` VARCHAR(160) NOT NULL,
  `table_name` VARCHAR(64) NOT NULL,  -- zdyn_<slot>
  `columns` JSON NOT NULL,  -- liste ordonnée des colonnes du fichier
  `period_col` VARCHAR(190),  -- colonne du fichier donnant le mois
  `dept_col` VARCHAR(190),  -- colonne du fichier donnant le département
  `created_by` INT,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`slot`),
  UNIQUE KEY `table_name` (`table_name`),
  FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Barèmes modifiés (absence de ligne = valeur par défaut du code)
CREATE TABLE IF NOT EXISTS `prime_parametres` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `page` VARCHAR(16) NOT NULL,  -- prime, chef, zone
  `cle` VARCHAR(64) NOT NULL,  -- ex. r1.PLP.A, gem, plafond
  `valeurs` JSON NOT NULL,  -- {min, max, ponderation, bonus_max, valeur}
  `updated_by` INT,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_prime_parametre` (`page`, `cle`),
  FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historique des modifications de barèmes
CREATE TABLE IF NOT EXISTS `prime_parametres_historique` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `page` VARCHAR(16) NOT NULL,
  `cle` VARCHAR(64) NOT NULL,
  `avant` JSON,
  `apres` JSON,
  `user_id` INT,
  `at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_prime_parametres_historique_page` (`page`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Résultats conservés d'un mois figé
CREATE TABLE IF NOT EXISTS `resultats_figes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `mois_fige_id` INT NOT NULL,
  `selection` VARCHAR(255) NOT NULL,  -- « tous » ou liste triée : départements, R<date>/S<date> pour les samedis
  `data` JSON NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resultat_fige` (`mois_fige_id`, `selection`),
  KEY `ix_resultats_figes_mois_fige_id` (`mois_fige_id`),
  FOREIGN KEY (`mois_fige_id`) REFERENCES `mois_figes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Configuration Power BI (une seule ligne, id = 1)
CREATE TABLE IF NOT EXISTS `powerbi_config` (
  `id` INT NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `embed_url` TEXT,
  `enabled` TINYINT(1) NOT NULL,
  `updated_by` INT,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
