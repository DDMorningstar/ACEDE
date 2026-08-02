<?php
/**
 * Migration : rattachement principal des communes à la province
 * (modèle CENI 2023 : les communes urbaines ET rurales dépendent de la
 * province ; la ville devient un rattachement optionnel).
 * - Ajout de communes.province_id (FK provinces)
 * - ville_id rendu optionnel (NULL)
 * - Remplissage de province_id pour les communes existantes via leur ville
 * Usage : php database/migration_communes_province.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();

$existe = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communes' AND COLUMN_NAME = 'province_id'"
)->fetchColumn();

if (!$existe) {
    $pdo->exec('ALTER TABLE `communes` ADD COLUMN `province_id` INT UNSIGNED NULL AFTER `id`');
    $pdo->exec('ALTER TABLE `communes` ADD CONSTRAINT `fk_communes_province`
                FOREIGN KEY (`province_id`) REFERENCES `provinces`(`id`)');
    echo "OK   : colonne province_id ajoutée\n";
} else {
    echo "SKIP : colonne province_id déjà présente\n";
}

$pdo->exec('ALTER TABLE `communes` MODIFY `ville_id` INT UNSIGNED NULL');
echo "OK   : ville_id rendu optionnel\n";

$n = $pdo->exec(
    'UPDATE communes c INNER JOIN villes v ON v.id = c.ville_id
     SET c.province_id = v.province_id
     WHERE c.province_id IS NULL'
);
echo "OK   : $n commune(s) existante(s) rattachée(s) à leur province via leur ville\n";

// Unicité du nom au sein d'une province (remplace l'unicité par ville)
$index = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communes' AND INDEX_NAME = 'uk_communes_province'"
)->fetchColumn();
if (!$index) {
    $pdo->exec('ALTER TABLE `communes` ADD UNIQUE KEY `uk_communes_province` (`province_id`, `nom`)');
    echo "OK   : index unique (province_id, nom) ajouté\n";
} else {
    echo "SKIP : index unique déjà présent\n";
}

echo "Migration terminée.\n";
