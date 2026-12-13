-- ============================================================================
-- ACEDE — Gestion nationale des membres (République démocratique du Congo)
-- PHASE 1 — Schéma de base de données
-- Moteur : InnoDB | Jeu de caractères : utf8mb4_unicode_ci | MySQL 8+
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- 1. SÉCURITÉ / UTILISATEURS / RBAC
-- ============================================================================

DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `portee` ENUM('national','provincial') NOT NULL DEFAULT 'provincial' COMMENT 'Étendue des données visibles par ce rôle',
  `est_systeme` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Rôle système non supprimable',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `permissions`;
CREATE TABLE `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(80) NOT NULL COMMENT 'Format module.action, ex: membres.creer',
  `module` VARCHAR(50) NOT NULL,
  `libelle` VARCHAR(150) NOT NULL,
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_permissions_code` (`code`),
  KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `utilisateurs`;
CREATE TABLE `utilisateurs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NULL,
  `mot_de_passe` VARCHAR(255) NOT NULL COMMENT 'Hash bcrypt (password_hash)',
  `nom` VARCHAR(80) NOT NULL,
  `postnom` VARCHAR(80) NULL,
  `prenom` VARCHAR(80) NULL,
  `telephone` VARCHAR(30) NULL,
  `photo` VARCHAR(255) NULL,
  `province_id` INT UNSIGNED NULL COMMENT 'Province de rattachement (NULL = niveau national)',
  `membre_id` INT UNSIGNED NULL COMMENT 'Lien éventuel vers la fiche membre',
  `actif` TINYINT(1) NOT NULL DEFAULT 1,
  `est_bloque` TINYINT(1) NOT NULL DEFAULT 0,
  `bloque_jusqua` DATETIME NULL COMMENT 'Verrouillage temporaire après échecs de connexion',
  `doit_changer_mdp` TINYINT(1) NOT NULL DEFAULT 0,
  `derniere_connexion_le` DATETIME NULL,
  `derniere_connexion_ip` VARCHAR(45) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_utilisateurs_username` (`username`),
  UNIQUE KEY `uk_utilisateurs_email` (`email`),
  KEY `idx_utilisateurs_province` (`province_id`),
  KEY `idx_utilisateurs_nom` (`nom`,`prenom`),
  CONSTRAINT `fk_utilisateurs_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `utilisateur_roles`;
CREATE TABLE `utilisateur_roles` (
  `utilisateur_id` INT UNSIGNED NOT NULL,
  `role_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`utilisateur_id`,`role_id`),
  CONSTRAINT `fk_ur_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sessions_utilisateurs`;
CREATE TABLE `sessions_utilisateurs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `utilisateur_id` INT UNSIGNED NOT NULL,
  `session_php` VARCHAR(128) NOT NULL COMMENT 'Identifiant de session PHP',
  `ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `appareil` VARCHAR(50) NULL,
  `navigateur` VARCHAR(50) NULL,
  `systeme` VARCHAR(50) NULL,
  `connecte_le` DATETIME NOT NULL,
  `derniere_activite_le` DATETIME NULL,
  `deconnecte_le` DATETIME NULL,
  `statut` ENUM('active','expiree','deconnectee') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `idx_su_utilisateur` (`utilisateur_id`),
  KEY `idx_su_session` (`session_php`),
  CONSTRAINT `fk_su_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `tentatives_connexion`;
CREATE TABLE `tentatives_connexion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `succes` TINYINT(1) NOT NULL DEFAULT 0,
  `motif` VARCHAR(100) NULL COMMENT 'Raison de l échec (mot de passe, compte bloqué...)',
  `cree_le` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tc_username_date` (`username`,`cree_le`),
  KEY `idx_tc_ip_date` (`ip`,`cree_le`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `appareils_utilisateurs`;
CREATE TABLE `appareils_utilisateurs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `utilisateur_id` INT UNSIGNED NOT NULL,
  `empreinte` VARCHAR(64) NOT NULL COMMENT 'Empreinte (hash IP + user-agent)',
  `appareil` VARCHAR(50) NULL,
  `navigateur` VARCHAR(50) NULL,
  `systeme` VARCHAR(50) NULL,
  `ip_premiere` VARCHAR(45) NULL,
  `premiere_connexion_le` DATETIME NULL,
  `derniere_connexion_le` DATETIME NULL,
  `est_fiable` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_au_utilisateur_empreinte` (`utilisateur_id`,`empreinte`),
  CONSTRAINT `fk_au_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. HIÉRARCHIE TERRITORIALE DE LA RDC
-- Pays > Provinces > (Villes > Communes > Quartiers > Avenues)
--                  > (Territoires > Secteurs/Chefferies > Groupements > Villages > Avenues)
-- ============================================================================

DROP TABLE IF EXISTS `pays`;
CREATE TABLE `pays` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` CHAR(3) NOT NULL COMMENT 'Code ISO alpha-3',
  `nom` VARCHAR(100) NOT NULL,
  `nationalite` VARCHAR(80) NULL,
  `indicatif` VARCHAR(8) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pays_code` (`code`),
  UNIQUE KEY `uk_pays_nom` (`nom`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `provinces`;
CREATE TABLE `provinces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pays_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(5) NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `chef_lieu` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_provinces_code` (`code`),
  UNIQUE KEY `uk_provinces_nom` (`pays_id`,`nom`),
  CONSTRAINT `fk_provinces_pays` FOREIGN KEY (`pays_id`) REFERENCES `pays`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `villes`;
CREATE TABLE `villes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `province_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_villes` (`province_id`,`nom`),
  CONSTRAINT `fk_villes_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `territoires`;
CREATE TABLE `territoires` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `province_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_territoires` (`province_id`,`nom`),
  CONSTRAINT `fk_territoires_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `communes`;
CREATE TABLE `communes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `province_id` INT UNSIGNED NULL,
  `ville_id` INT UNSIGNED NULL COMMENT 'Rattachement optionnel (communes urbaines)',
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_communes_province` (`province_id`,`nom`),
  CONSTRAINT `fk_communes_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_communes_ville` FOREIGN KEY (`ville_id`) REFERENCES `villes`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `secteurs`;
CREATE TABLE `secteurs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `territoire_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_secteurs` (`territoire_id`,`nom`),
  CONSTRAINT `fk_secteurs_territoire` FOREIGN KEY (`territoire_id`) REFERENCES `territoires`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `chefferies`;
CREATE TABLE `chefferies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `territoire_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_chefferies` (`territoire_id`,`nom`),
  CONSTRAINT `fk_chefferies_territoire` FOREIGN KEY (`territoire_id`) REFERENCES `territoires`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `groupements`;
CREATE TABLE `groupements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `secteur_id` INT UNSIGNED NULL,
  `chefferie_id` INT UNSIGNED NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_groupements_secteur` (`secteur_id`),
  KEY `idx_groupements_chefferie` (`chefferie_id`),
  CONSTRAINT `fk_groupements_secteur` FOREIGN KEY (`secteur_id`) REFERENCES `secteurs`(`id`),
  CONSTRAINT `fk_groupements_chefferie` FOREIGN KEY (`chefferie_id`) REFERENCES `chefferies`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `quartiers`;
CREATE TABLE `quartiers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `commune_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_quartiers` (`commune_id`,`nom`),
  CONSTRAINT `fk_quartiers_commune` FOREIGN KEY (`commune_id`) REFERENCES `communes`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `villages`;
CREATE TABLE `villages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `groupement_id` INT UNSIGNED NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_villages` (`groupement_id`,`nom`),
  CONSTRAINT `fk_villages_groupement` FOREIGN KEY (`groupement_id`) REFERENCES `groupements`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `avenues`;
CREATE TABLE `avenues` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `quartier_id` INT UNSIGNED NULL,
  `village_id` INT UNSIGNED NULL,
  `nom` VARCHAR(150) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_avenues_quartier` (`quartier_id`),
  KEY `idx_avenues_village` (`village_id`),
  CONSTRAINT `fk_avenues_quartier` FOREIGN KEY (`quartier_id`) REFERENCES `quartiers`(`id`),
  CONSTRAINT `fk_avenues_village` FOREIGN KEY (`village_id`) REFERENCES `villages`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. STRUCTURES DU PARTI ET FONCTIONS POLITIQUES
-- ============================================================================

DROP TABLE IF EXISTS `types_structures`;
CREATE TABLE `types_structures` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `nom` VARCHAR(100) NOT NULL,
  `niveau_hierarchique` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 = national, plus grand = plus local',
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_types_structures_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `structures_parti`;
CREATE TABLE `structures_parti` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type_structure_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NULL COMMENT 'Structure parente (hiérarchie)',
  `code` VARCHAR(30) NULL,
  `nom` VARCHAR(150) NOT NULL,
  `province_id` INT UNSIGNED NULL,
  `ville_id` INT UNSIGNED NULL,
  `territoire_id` INT UNSIGNED NULL,
  `adresse` VARCHAR(255) NULL,
  `est_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_structures_code` (`code`),
  KEY `idx_structures_type` (`type_structure_id`),
  KEY `idx_structures_parent` (`parent_id`),
  KEY `idx_structures_province` (`province_id`),
  CONSTRAINT `fk_structures_type` FOREIGN KEY (`type_structure_id`) REFERENCES `types_structures`(`id`),
  CONSTRAINT `fk_structures_parent` FOREIGN KEY (`parent_id`) REFERENCES `structures_parti`(`id`),
  CONSTRAINT `fk_structures_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_structures_ville` FOREIGN KEY (`ville_id`) REFERENCES `villes`(`id`),
  CONSTRAINT `fk_structures_territoire` FOREIGN KEY (`territoire_id`) REFERENCES `territoires`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `fonctions_politiques`;
CREATE TABLE `fonctions_politiques` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `nom` VARCHAR(120) NOT NULL,
  `niveau` ENUM('national','provincial','local') NOT NULL DEFAULT 'local',
  `rang` SMALLINT UNSIGNED NOT NULL DEFAULT 99 COMMENT 'Ordre protocolaire (1 = plus élevé)',
  `description` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fonctions_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `affectations_politiques`;
CREATE TABLE `affectations_politiques` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `structure_id` INT UNSIGNED NOT NULL,
  `fonction_id` INT UNSIGNED NOT NULL,
  `date_debut` DATE NOT NULL,
  `date_fin` DATE NULL,
  `est_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ap_membre` (`membre_id`),
  KEY `idx_ap_structure` (`structure_id`),
  CONSTRAINT `fk_ap_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`),
  CONSTRAINT `fk_ap_structure` FOREIGN KEY (`structure_id`) REFERENCES `structures_parti`(`id`),
  CONSTRAINT `fk_ap_fonction` FOREIGN KEY (`fonction_id`) REFERENCES `fonctions_politiques`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. MEMBRES
-- ============================================================================

DROP TABLE IF EXISTS `membres`;
CREATE TABLE `membres` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero_national` VARCHAR(30) NULL COMMENT 'Attribué à la validation nationale, ex: ACEDE-00001',
  `numero_provincial` VARCHAR(30) NULL COMMENT 'Attribué à la validation provinciale',
  `nom` VARCHAR(80) NOT NULL,
  `postnom` VARCHAR(80) NULL,
  `prenom` VARCHAR(80) NULL,
  `sexe` ENUM('M','F') NOT NULL,
  `date_naissance` DATE NULL,
  `lieu_naissance` VARCHAR(150) NULL,
  `pays_naissance_id` INT UNSIGNED NULL,
  `etat_civil` ENUM('celibataire','marie','veuf','divorce') NULL,
  `nombre_enfants` TINYINT UNSIGNED NULL DEFAULT 0,
  `nationalite` VARCHAR(80) NOT NULL DEFAULT 'Congolaise',
  `pays_id` INT UNSIGNED NULL COMMENT 'Pays de nationalité',
  `photo` VARCHAR(255) NULL,
  `signature` VARCHAR(255) NULL,
  `statut_vital` ENUM('vivant','decede') NOT NULL DEFAULT 'vivant',
  `groupe_sanguin` ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NULL,
  `signe_particulier` VARCHAR(255) NULL,
  `province_id` INT UNSIGNED NULL COMMENT 'Province d enregistrement (rattachement)',
  `categorie` ENUM('effectif','cadre','fondateur','honneur','autorite_morale') NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre',
  `statut` ENUM('en_cours','actif','suspendu','radie','decede','archive') NOT NULL DEFAULT 'en_cours',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_membres_numero_national` (`numero_national`),
  KEY `idx_membres_numero_provincial` (`numero_provincial`),
  KEY `idx_membres_identite` (`nom`,`postnom`,`prenom`,`date_naissance`),
  KEY `idx_membres_province` (`province_id`),
  KEY `idx_membres_statut` (`statut`),
  KEY `idx_membres_categorie` (`categorie`),
  KEY `idx_membres_created_by` (`created_by`),
  CONSTRAINT `fk_membres_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_membres_pays` FOREIGN KEY (`pays_id`) REFERENCES `pays`(`id`),
  CONSTRAINT `fk_membres_pays_naissance` FOREIGN KEY (`pays_naissance_id`) REFERENCES `pays`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_origines`;
CREATE TABLE `membre_origines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `pays_id` INT UNSIGNED NULL,
  `province_id` INT UNSIGNED NULL,
  `territoire_id` INT UNSIGNED NULL,
  `secteur_id` INT UNSIGNED NULL,
  `chefferie_id` INT UNSIGNED NULL,
  `groupement_id` INT UNSIGNED NULL,
  `village_id` INT UNSIGNED NULL,
  `precision_texte` VARCHAR(255) NULL COMMENT 'Complément libre si non répertorié',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mo_membre` (`membre_id`),
  CONSTRAINT `fk_mo_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mo_pays` FOREIGN KEY (`pays_id`) REFERENCES `pays`(`id`),
  CONSTRAINT `fk_mo_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_mo_territoire` FOREIGN KEY (`territoire_id`) REFERENCES `territoires`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_adresses`;
CREATE TABLE `membre_adresses` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `type` ENUM('residence','travail','autre') NOT NULL DEFAULT 'residence',
  `province_id` INT UNSIGNED NULL,
  `ville_id` INT UNSIGNED NULL,
  `commune_id` INT UNSIGNED NULL,
  `quartier_id` INT UNSIGNED NULL,
  `territoire_id` INT UNSIGNED NULL,
  `secteur_id` INT UNSIGNED NULL,
  `chefferie_id` INT UNSIGNED NULL,
  `groupement_id` INT UNSIGNED NULL,
  `village_id` INT UNSIGNED NULL,
  `avenue_texte` VARCHAR(150) NULL,
  `numero` VARCHAR(20) NULL,
  `reference` VARCHAR(255) NULL COMMENT 'Point de repère',
  `est_principale` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ma_membre` (`membre_id`),
  CONSTRAINT `fk_ma_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ma_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_ma_secteur` FOREIGN KEY (`secteur_id`) REFERENCES `secteurs`(`id`),
  CONSTRAINT `fk_ma_chefferie` FOREIGN KEY (`chefferie_id`) REFERENCES `chefferies`(`id`),
  CONSTRAINT `fk_ma_groupement` FOREIGN KEY (`groupement_id`) REFERENCES `groupements`(`id`),
  CONSTRAINT `fk_ma_village` FOREIGN KEY (`village_id`) REFERENCES `villages`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_contacts`;
CREATE TABLE `membre_contacts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `type` ENUM('telephone','whatsapp','email','facebook','twitter','autre') NOT NULL DEFAULT 'telephone',
  `valeur` VARCHAR(150) NOT NULL,
  `est_principal` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mc_membre` (`membre_id`),
  KEY `idx_mc_valeur` (`valeur`),
  CONSTRAINT `fk_mc_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_professions`;
CREATE TABLE `membre_professions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `profession` VARCHAR(150) NOT NULL,
  `employeur` VARCHAR(150) NULL,
  `secteur_activite` VARCHAR(100) NULL,
  `date_debut` DATE NULL,
  `date_fin` DATE NULL,
  `est_actuelle` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mp_membre` (`membre_id`),
  CONSTRAINT `fk_mp_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_etudes`;
CREATE TABLE `membre_etudes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `niveau` ENUM('certificat_etudes_primaires','d4','diplome_etat','graduat','licence','master','doctorat','autre','primaire','secondaire') NOT NULL,
  `etablissement` VARCHAR(150) NULL,
  `filiere` VARCHAR(150) NULL,
  `annee_obtention` YEAR NULL,
  `diplome` VARCHAR(150) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_me_membre` (`membre_id`),
  CONSTRAINT `fk_me_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_documents`;
CREATE TABLE `membre_documents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `type` ENUM('photo','signature','carte_identite','passeport','permis_conduire','carte_electeur','autre') NOT NULL,
  `libelle` VARCHAR(150) NULL,
  `chemin_fichier` VARCHAR(255) NOT NULL,
  `nom_original` VARCHAR(255) NULL,
  `taille_octets` INT UNSIGNED NULL,
  `type_mime` VARCHAR(100) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_md_membre` (`membre_id`),
  CONSTRAINT `fk_md_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `membre_parrains`;
CREATE TABLE `membre_parrains` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `parrain_membre_id` INT UNSIGNED NULL COMMENT 'Parrain déjà membre du parti',
  `nom_parrain` VARCHAR(150) NULL COMMENT 'Si le parrain n est pas encore membre',
  `telephone_parrain` VARCHAR(30) NULL,
  `lien` VARCHAR(100) NULL COMMENT 'Lien avec le membre (famille, ami, collègue...)',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mpar_membre` (`membre_id`),
  KEY `idx_mpar_parrain` (`parrain_membre_id`),
  CONSTRAINT `fk_mpar_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mpar_parrain` FOREIGN KEY (`parrain_membre_id`) REFERENCES `membres`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. ADHÉSIONS ET WORKFLOW DE VALIDATION
-- ============================================================================

DROP TABLE IF EXISTS `statuts_adhesion`;
CREATE TABLE `statuts_adhesion` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL,
  `libelle` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `couleur` VARCHAR(20) NULL COMMENT 'Couleur du badge dans l interface',
  `ordre_affichage` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `est_initial` TINYINT(1) NOT NULL DEFAULT 0,
  `est_final` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_statuts_adhesion_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `adhesions`;
CREATE TABLE `adhesions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `numero_dossier` VARCHAR(30) NOT NULL,
  `statut_id` INT UNSIGNED NOT NULL,
  `province_id` INT UNSIGNED NOT NULL COMMENT 'Province de traitement du dossier',
  `structure_id` INT UNSIGNED NULL,
  `date_adhesion` DATE NULL,
  `soumis_par` INT UNSIGNED NULL,
  `soumis_le` DATETIME NULL,
  `verifie_par` INT UNSIGNED NULL,
  `verifie_le` DATETIME NULL,
  `valide_provincial_par` INT UNSIGNED NULL,
  `valide_provincial_le` DATETIME NULL,
  `valide_national_par` INT UNSIGNED NULL,
  `valide_national_le` DATETIME NULL,
  `rejete_par` INT UNSIGNED NULL,
  `rejete_le` DATETIME NULL,
  `motif_rejet` TEXT NULL,
  `commentaire` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_adhesions_numero_dossier` (`numero_dossier`),
  KEY `idx_adhesions_membre` (`membre_id`),
  KEY `idx_adhesions_statut` (`statut_id`),
  KEY `idx_adhesions_province` (`province_id`),
  KEY `idx_adhesions_created` (`created_at`),
  CONSTRAINT `fk_adhesions_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`),
  CONSTRAINT `fk_adhesions_statut` FOREIGN KEY (`statut_id`) REFERENCES `statuts_adhesion`(`id`),
  CONSTRAINT `fk_adhesions_province` FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`),
  CONSTRAINT `fk_adhesions_structure` FOREIGN KEY (`structure_id`) REFERENCES `structures_parti`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `historique_statuts_adhesion`;
CREATE TABLE `historique_statuts_adhesion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `adhesion_id` INT UNSIGNED NOT NULL,
  `ancien_statut_id` INT UNSIGNED NULL,
  `nouveau_statut_id` INT UNSIGNED NOT NULL,
  `commentaire` TEXT NULL,
  `modifie_par` INT UNSIGNED NULL,
  `modifie_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hsa_adhesion` (`adhesion_id`),
  CONSTRAINT `fk_hsa_adhesion` FOREIGN KEY (`adhesion_id`) REFERENCES `adhesions`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hsa_ancien` FOREIGN KEY (`ancien_statut_id`) REFERENCES `statuts_adhesion`(`id`),
  CONSTRAINT `fk_hsa_nouveau` FOREIGN KEY (`nouveau_statut_id`) REFERENCES `statuts_adhesion`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `doublons_detectes`;
CREATE TABLE `doublons_detectes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL COMMENT 'Nouveau dossier analysé',
  `membre_suspect_id` INT UNSIGNED NOT NULL COMMENT 'Membre existant potentiellement identique',
  `score` DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT 'Score de similarité 0-100',
  `criteres` JSON NULL COMMENT 'Critères ayant déclenché la détection',
  `statut` ENUM('a_traiter','confirme','ecarte') NOT NULL DEFAULT 'a_traiter',
  `traite_par` INT UNSIGNED NULL,
  `traite_le` DATETIME NULL,
  `commentaire` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dd_membre` (`membre_id`),
  KEY `idx_dd_suspect` (`membre_suspect_id`),
  KEY `idx_dd_statut` (`statut`),
  CONSTRAINT `fk_dd_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dd_suspect` FOREIGN KEY (`membre_suspect_id`) REFERENCES `membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. CARTES DE MEMBRE
-- ============================================================================

DROP TABLE IF EXISTS `modeles_cartes`;
CREATE TABLE `modeles_cartes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nom` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `recto_config` JSON NULL COMMENT 'Configuration graphique du recto (CR80)',
  `verso_config` JSON NULL COMMENT 'Configuration graphique du verso (CR80)',
  `est_actif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `cartes_membres`;
CREATE TABLE `cartes_membres` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `membre_id` INT UNSIGNED NOT NULL,
  `modele_id` INT UNSIGNED NULL,
  `numero_carte` VARCHAR(30) NOT NULL,
  `jeton_qr` VARCHAR(64) NOT NULL COMMENT 'Jeton aléatoire unique pour vérification publique par QR Code',
  `date_emission` DATE NOT NULL,
  `date_expiration` DATE NOT NULL,
  `statut` ENUM('generee','imprimee','delivree','annulee','remplacee','expiree') NOT NULL DEFAULT 'generee',
  `remplace_carte_id` INT UNSIGNED NULL COMMENT 'Carte remplacée par celle-ci',
  `motif_annulation` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  `deletion_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cartes_numero` (`numero_carte`),
  UNIQUE KEY `uk_cartes_jeton` (`jeton_qr`),
  KEY `idx_cartes_membre` (`membre_id`),
  KEY `idx_cartes_statut` (`statut`),
  CONSTRAINT `fk_cartes_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`),
  CONSTRAINT `fk_cartes_modele` FOREIGN KEY (`modele_id`) REFERENCES `modeles_cartes`(`id`),
  CONSTRAINT `fk_cartes_remplace` FOREIGN KEY (`remplace_carte_id`) REFERENCES `cartes_membres`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `impressions_cartes`;
CREATE TABLE `impressions_cartes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `carte_id` INT UNSIGNED NOT NULL,
  `lot` VARCHAR(30) NULL COMMENT 'Numéro de lot d impression',
  `nombre_copies` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `imprime_par` INT UNSIGNED NULL,
  `imprime_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ic_carte` (`carte_id`),
  CONSTRAINT `fk_ic_carte` FOREIGN KEY (`carte_id`) REFERENCES `cartes_membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `remises_cartes`;
CREATE TABLE `remises_cartes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `carte_id` INT UNSIGNED NOT NULL,
  `remis_par` INT UNSIGNED NULL,
  `remis_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `recu_par_nom` VARCHAR(150) NULL COMMENT 'Nom de la personne ayant réceptionné la carte',
  `piece_presentee` VARCHAR(100) NULL,
  `observation` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rc_carte` (`carte_id`),
  CONSTRAINT `fk_rc_carte` FOREIGN KEY (`carte_id`) REFERENCES `cartes_membres`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `verifications_cartes`;
CREATE TABLE `verifications_cartes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `carte_id` INT UNSIGNED NULL,
  `jeton_saisi` VARCHAR(64) NOT NULL,
  `resultat` ENUM('valide','invalide','expiree','annulee') NOT NULL,
  `ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `verifie_le` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vc_carte` (`carte_id`),
  KEY `idx_vc_jeton` (`jeton_saisi`),
  CONSTRAINT `fk_vc_carte` FOREIGN KEY (`carte_id`) REFERENCES `cartes_membres`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. SYSTÈME : AUDIT, PARAMÈTRES, NOTIFICATIONS
-- ============================================================================

DROP TABLE IF EXISTS `journaux_audit`;
CREATE TABLE `journaux_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `utilisateur_id` INT UNSIGNED NULL,
  `username` VARCHAR(60) NULL,
  `role_code` VARCHAR(50) NULL,
  `province_id` INT UNSIGNED NULL,
  `module` VARCHAR(50) NOT NULL,
  `action` VARCHAR(50) NOT NULL,
  `type_objet` VARCHAR(50) NULL,
  `objet_id` VARCHAR(30) NULL,
  `ancienne_valeur` JSON NULL,
  `nouvelle_valeur` JSON NULL,
  `ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(500) NULL,
  `appareil` VARCHAR(50) NULL,
  `navigateur` VARCHAR(50) NULL,
  `cree_le` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ja_utilisateur` (`utilisateur_id`),
  KEY `idx_ja_module_action` (`module`,`action`),
  KEY `idx_ja_date` (`cree_le`),
  KEY `idx_ja_objet` (`type_objet`,`objet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `parametres_systeme`;
CREATE TABLE `parametres_systeme` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cle` VARCHAR(80) NOT NULL,
  `valeur` TEXT NULL,
  `type` ENUM('texte','nombre','booleen','json','couleur') NOT NULL DEFAULT 'texte',
  `groupe` VARCHAR(50) NOT NULL DEFAULT 'general',
  `libelle` VARCHAR(150) NULL,
  `description` VARCHAR(255) NULL,
  `modifiable` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_parametres_cle` (`cle`),
  KEY `idx_parametres_groupe` (`groupe`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `utilisateur_id` INT UNSIGNED NOT NULL,
  `titre` VARCHAR(150) NOT NULL,
  `message` TEXT NULL,
  `type` ENUM('info','succes','avertissement','erreur') NOT NULL DEFAULT 'info',
  `lien` VARCHAR(255) NULL,
  `lue_le` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_utilisateur` (`utilisateur_id`,`lue_le`),
  CONSTRAINT `fk_notif_utilisateur` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
