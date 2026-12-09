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
    private const VERSION = '2026-12-09-direction';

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
}
