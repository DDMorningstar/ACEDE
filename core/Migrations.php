<?php
/**
 * ACEDE — Migrations automatiques du schéma
 *
 * Exécutées une seule fois par version, au premier chargement d'une page
 * après un déploiement : plus besoin de passer par phpMyAdmin ou SSH.
 *
 * - Chaque étape est idempotente (vérifie l'état avant d'agir).
 * - La version appliquée est mémorisée dans storage/schema_version.
 * - Un verrou de fichier évite deux exécutions simultanées.
 * - En cas d'erreur, rien n'est mémorisé : la migration sera retentée à la
 *   requête suivante, et l'erreur est écrite dans logs/php_errors.log.
 *
 * Pour ajouter une migration : ajouter une méthode privée, l'appeler dans
 * appliquer() et changer VERSION.
 */
final class Migrations
{
    private const VERSION = '2026-12-18-cotisations';

    public static function executer(): void
    {
        $marqueur = STORAGE_PATH . '/schema_version';
        if (is_file($marqueur) && trim((string) @file_get_contents($marqueur)) === self::VERSION) {
            return;
        }

        $verrou = @fopen(STORAGE_PATH . '/schema.lock', 'c');
        if ($verrou && !flock($verrou, LOCK_EX | LOCK_NB)) {
            fclose($verrou);
            return; // une autre requête applique déjà les migrations
        }

        try {
            self::appliquer(Database::getInstance());
            if (@file_put_contents($marqueur, self::VERSION) === false) {
                error_log('[MIGRATIONS] storage/ non inscriptible : les vérifications seront refaites à chaque requête.');
            }
        } catch (Throwable $e) {
            error_log('[MIGRATIONS] Échec : ' . $e->getMessage());
        } finally {
            if ($verrou) {
                flock($verrou, LOCK_UN);
                fclose($verrou);
            }
        }
    }

    private static function appliquer(PDO $pdo): void
    {
        self::categorieMembre($pdo);
        self::originesDepuisAdressesRurales($pdo);
        self::fonctionsGeneriques($pdo);
        self::retirerPseudoProvinceDirection($pdo);
        self::niveauxAdministration($pdo);
        self::categorieAutoriteMorale($pdo);
        self::adhesionPublique($pdo);
        self::referentielLocalites($pdo);
        self::cotisations($pdo);
    }

    /**
     * Référentiel géographique RDC (243Comunity, CC BY 4.0) : code d'origine
     * des groupements, quartiers et villages, position GPS des villages et
     * suivi des imports par province.
     */
    private static function referentielLocalites(PDO $pdo): void
    {
        foreach (['groupements', 'quartiers', 'villages'] as $table) {
            if (!self::colonneExiste($pdo, $table, 'code_source')) {
                $pdo->exec(
                    "ALTER TABLE `$table`
                       ADD COLUMN `code_source` INT UNSIGNED NULL
                         COMMENT 'Identifiant dans le référentiel géographique RDC (243Comunity)',
                       ADD UNIQUE KEY `uk_{$table}_code_source` (`code_source`)"
                );
            }
        }
        if (!self::colonneExiste($pdo, 'villages', 'latitude')) {
            $pdo->exec(
                "ALTER TABLE `villages`
                   ADD COLUMN `latitude` DECIMAL(9,6) NULL COMMENT 'WGS 84',
                   ADD COLUMN `longitude` DECIMAL(9,6) NULL COMMENT 'WGS 84'"
            );
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `referentiel_imports` (
               `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
               `fichier` VARCHAR(60) NOT NULL,
               `province_id` INT UNSIGNED NULL,
               `statistiques` TEXT NULL,
               `importe_par` INT UNSIGNED NULL,
               `importe_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
               PRIMARY KEY (`id`),
               KEY `idx_ri_fichier` (`fichier`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
               COMMENT='Imports du référentiel géographique RDC, par province'"
        );
    }

    /** Ajoute la catégorie « Autorité morale » à membres.categorie. */
    private static function categorieAutoriteMorale(PDO $pdo): void
    {
        $stmt = $pdo->prepare(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'membres' AND COLUMN_NAME = 'categorie'"
        );
        $stmt->execute();
        $type = (string) $stmt->fetchColumn();
        if ($type === '' || strpos($type, "'autorite_morale'") !== false) {
            return;
        }
        $pdo->exec(
            "ALTER TABLE `membres`
               MODIFY COLUMN `categorie` ENUM('effectif','cadre','fondateur','honneur','autorite_morale')
                 NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre'"
        );
    }

    /**
     * Administration à 4 niveaux : lieu d'enregistrement des membres
     * (ville → commune, ou territoire → secteur/chefferie) et entité de
     * rattachement des comptes (niveau 3 : ville/territoire ; niveau 4 :
     * commune/secteur/chefferie).
     */
    private static function niveauxAdministration(PDO $pdo): void
    {
        $colonnesMembres = [
            'enr_milieu'        => "ENUM('urbain','rural') NULL COMMENT 'Milieu du lieu d''enregistrement'",
            'enr_ville_id'      => "INT UNSIGNED NULL COMMENT 'Lieu d''enregistrement : ville'",
            'enr_commune_id'    => "INT UNSIGNED NULL COMMENT 'Lieu d''enregistrement : commune'",
            'enr_territoire_id' => "INT UNSIGNED NULL COMMENT 'Lieu d''enregistrement : territoire'",
            'enr_secteur_id'    => "INT UNSIGNED NULL COMMENT 'Lieu d''enregistrement : secteur'",
            'enr_chefferie_id'  => "INT UNSIGNED NULL COMMENT 'Lieu d''enregistrement : chefferie'",
        ];
        foreach ($colonnesMembres as $colonne => $definition) {
            if (!self::colonneExiste($pdo, 'membres', $colonne)) {
                $pdo->exec("ALTER TABLE `membres` ADD COLUMN `$colonne` $definition, ADD KEY `idx_membres_$colonne` (`$colonne`)");
            }
        }

        if (!self::colonneExiste($pdo, 'utilisateurs', 'entite_type')) {
            $pdo->exec(
                "ALTER TABLE `utilisateurs`
                   ADD COLUMN `entite_type` ENUM('ville','territoire','commune','secteur','chefferie') NULL
                     COMMENT 'Niveau 3 (ville/territoire) ou 4 (commune/secteur/chefferie) ; NULL = province entière',
                   ADD COLUMN `entite_id` INT UNSIGNED NULL,
                   ADD KEY `idx_utilisateurs_entite` (`entite_type`, `entite_id`)"
            );
        }

        // Rôle d'administration d'une entité (ville, territoire, commune, secteur, chefferie)
        $pdo->exec(
            "INSERT INTO roles (code, nom, description, portee, est_systeme)
             SELECT 'admin_entite', 'Administrateur d''entité (ville, territoire, commune, secteur)',
                    'Gestion des membres, validations et cartes de son entité uniquement', 'provincial', 1
             FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'admin_entite')"
        );
        // Mêmes droits qu'un administrateur provincial, sans les comptes, paramètres,
        // territoire, structures (gestion) ni journal d'audit
        $pdo->exec(
            "INSERT IGNORE INTO role_permissions (role_id, permission_id)
             SELECT (SELECT id FROM roles WHERE code = 'admin_entite'), rp.permission_id
             FROM role_permissions rp
             INNER JOIN roles r ON r.id = rp.role_id AND r.code = 'admin_provincial'
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code NOT LIKE 'utilisateurs.%' AND p.code NOT LIKE 'parametres.%'
               AND p.code NOT IN ('territoire.gerer', 'structures.gerer', 'audit.voir')"
        );
    }

    /**
     * « Direction nationale » avait été créée comme une province pour regrouper
     * la direction centrale. Elle est remplacée par les affectations aux
     * structures nationales : on la retire (suppression douce) uniquement si
     * aucune donnée n'y est rattachée.
     */
    private static function retirerPseudoProvinceDirection(PDO $pdo): void
    {
        $stmt = $pdo->query(
            "SELECT id FROM provinces WHERE deleted_at IS NULL AND nom = 'Direction nationale' LIMIT 1"
        );
        $id = $stmt->fetchColumn();
        if ($id === false) {
            return;
        }
        $id = (int) $id;
        $references = [
            'membres' => 'province_id', 'utilisateurs' => 'province_id', 'structures_parti' => 'province_id',
            'adhesions' => 'province_id', 'membre_adresses' => 'province_id', 'membre_origines' => 'province_id',
            'villes' => 'province_id', 'territoires' => 'province_id', 'communes' => 'province_id',
        ];
        foreach ($references as $table => $colonne) {
            $verif = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$colonne` = :id");
            $verif->execute([':id' => $id]);
            if ((int) $verif->fetchColumn() > 0) {
                error_log("[MIGRATIONS] « Direction nationale » conservée : des données de $table y sont rattachées.");
                return;
            }
        }
        $maj = $pdo->prepare("UPDATE provinces SET deleted_at = NOW() WHERE id = :id");
        $maj->execute([':id' => $id]);
    }

    /**
     * Fonctions de simple membre d'une structure (plusieurs titulaires possibles),
     * pour affecter les membres de la direction nationale et des bureaux fédéraux.
     */
    private static function fonctionsGeneriques(PDO $pdo): void
    {
        $pdo->exec(
            "INSERT IGNORE INTO fonctions_politiques (code, nom, niveau, rang, description) VALUES
             ('membre_comite_national', 'Membre du Comité national', 'national', 9, 'Membre de la direction nationale sans poste particulier'),
             ('membre_bureau_federal', 'Membre du bureau fédéral', 'provincial', 19, 'Membre du bureau d\'une fédération provinciale')"
        );
    }

    private static function colonneExiste(PDO $pdo, string $table, string $colonne): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute([':t' => $table, ':c' => $colonne]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** membres.categorie : effectif (défaut), cadre, fondateur, honneur. */
    private static function categorieMembre(PDO $pdo): void
    {
        if (self::colonneExiste($pdo, 'membres', 'categorie')) {
            return;
        }
        $pdo->exec(
            "ALTER TABLE `membres`
               ADD COLUMN `categorie` ENUM('effectif','cadre','fondateur','honneur')
                 NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre' AFTER `province_id`,
               ADD KEY `idx_membres_categorie` (`categorie`)"
        );
    }

    /**
     * Les champs territoire / secteur / chefferie / groupement / village
     * décrivaient en réalité l'origine du membre. Pour les membres sans
     * origine enregistrée, on reprend ces valeurs depuis leur adresse.
     */
    private static function originesDepuisAdressesRurales(PDO $pdo): void
    {
        $pdo->exec(
            "INSERT INTO membre_origines
               (membre_id, pays_id, province_id, territoire_id, secteur_id, chefferie_id,
                groupement_id, village_id, created_by)
             SELECT ma.membre_id, 1, t.province_id, ma.territoire_id, ma.secteur_id, ma.chefferie_id,
                    ma.groupement_id, ma.village_id, ma.created_by
             FROM membre_adresses ma
             INNER JOIN territoires t ON t.id = ma.territoire_id
             WHERE ma.deleted_at IS NULL
               AND ma.territoire_id IS NOT NULL
               AND ma.id = (SELECT MIN(ma2.id) FROM membre_adresses ma2
                            WHERE ma2.membre_id = ma.membre_id AND ma2.deleted_at IS NULL
                              AND ma2.territoire_id IS NOT NULL)
               AND NOT EXISTS (SELECT 1 FROM membre_origines mo WHERE mo.membre_id = ma.membre_id)"
        );
    }

    /**
     * Adhésion publique en ligne : catégorie « Sympathisant », origine et
     * consentement des dossiers, journal anti-abus des demandes publiques.
     */
    private static function adhesionPublique(PDO $pdo): void
    {
        $stmt = $pdo->query(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'membres' AND COLUMN_NAME = 'categorie'"
        );
        $type = (string) $stmt->fetchColumn();
        if ($type !== '' && strpos($type, 'sympathisant') === false) {
            $pdo->exec(
                "ALTER TABLE `membres` MODIFY COLUMN `categorie`
                   ENUM('sympathisant','effectif','cadre','fondateur','honneur','autorite_morale')
                   NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre'"
            );
        }
        if (!self::colonneExiste($pdo, 'adhesions', 'source')) {
            $pdo->exec(
                "ALTER TABLE `adhesions`
                   ADD COLUMN `source` ENUM('agent','en_ligne') NOT NULL DEFAULT 'agent'
                     COMMENT 'Saisi par un agent ou demandé en ligne par le membre',
                   ADD COLUMN `consentement_le` DATETIME NULL
                     COMMENT 'Acceptation des statuts et du traitement des données',
                   ADD KEY `idx_adhesions_source` (`source`)"
            );
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `demandes_publiques` (
               `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
               `ip` VARCHAR(45) NULL,
               `telephone` VARCHAR(30) NULL,
               `adhesion_id` INT UNSIGNED NULL,
               `cree_le` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
               PRIMARY KEY (`id`),
               KEY `idx_dp_ip` (`ip`, `cree_le`),
               KEY `idx_dp_tel` (`telephone`, `cree_le`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
               COMMENT='Journal des demandes d adhésion en ligne (limitation des abus)'"
        );
    }

    /**
     * Cotisations : tarif par catégorie de membre (fixé au national),
     * paiements encaissés par chaque entité, droits par rôle.
     */
    private static function cotisations(PDO $pdo): void
    {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `cotisation_tarifs` (
               `categorie` VARCHAR(30) NOT NULL,
               `montant` DECIMAL(12,2) NOT NULL DEFAULT 0,
               `devise` CHAR(3) NOT NULL DEFAULT 'CDF',
               `periodicite` ENUM('mensuelle','trimestrielle','annuelle') NOT NULL DEFAULT 'annuelle',
               `updated_by` INT UNSIGNED NULL,
               `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
               PRIMARY KEY (`categorie`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
               COMMENT='Montant de la cotisation par catégorie de membre'"
        );
        $pdo->exec(
            "INSERT IGNORE INTO cotisation_tarifs (categorie) VALUES
               ('sympathisant'),('effectif'),('cadre'),('fondateur'),('honneur'),('autorite_morale')"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `cotisations` (
               `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
               `numero_recu` VARCHAR(30) NOT NULL,
               `membre_id` INT UNSIGNED NOT NULL,
               `province_id` INT UNSIGNED NULL,
               `annee` SMALLINT UNSIGNED NOT NULL,
               `mois` TINYINT UNSIGNED NULL COMMENT 'Mois couvert (cotisation mensuelle)',
               `montant` DECIMAL(12,2) NOT NULL,
               `devise` CHAR(3) NOT NULL DEFAULT 'CDF',
               `mode` ENUM('especes','mobile_money','virement','autre') NOT NULL DEFAULT 'especes',
               `reference` VARCHAR(100) NULL COMMENT 'Référence Mobile Money / virement',
               `date_paiement` DATE NOT NULL,
               `observation` VARCHAR(255) NULL,
               `created_by` INT UNSIGNED NULL,
               `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
               `annule_le` DATETIME NULL,
               `annule_par` INT UNSIGNED NULL,
               `motif_annulation` VARCHAR(255) NULL,
               PRIMARY KEY (`id`),
               UNIQUE KEY `uk_cotisations_recu` (`numero_recu`),
               KEY `idx_cotisations_membre` (`membre_id`, `annee`),
               KEY `idx_cotisations_province` (`province_id`, `annee`),
               CONSTRAINT `fk_cotisations_membre` FOREIGN KEY (`membre_id`) REFERENCES `membres`(`id`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
               COMMENT='Cotisations encaissées (jamais supprimées : annulation tracée)'"
        );
        $pdo->exec(
            "INSERT IGNORE INTO permissions (code, module, libelle) VALUES
               ('cotisations.voir', 'cotisations', 'Consulter les cotisations'),
               ('cotisations.encaisser', 'cotisations', 'Encaisser et annuler des cotisations'),
               ('cotisations.tarifs', 'cotisations', 'Fixer le montant des cotisations par catégorie')"
        );
        // Voir + encaisser : tous les rôles de gestion ; tarifs : rôles nationaux
        $pdo->exec(
            "INSERT IGNORE INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r
             INNER JOIN permissions p ON p.code IN ('cotisations.voir', 'cotisations.encaisser')
             WHERE r.portee = 'national' OR r.code IN ('admin_provincial', 'admin_entite', 'ops_provincial')"
        );
        $pdo->exec(
            "INSERT IGNORE INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r
             INNER JOIN permissions p ON p.code = 'cotisations.tarifs'
             WHERE r.portee = 'national'"
        );
    }
}
