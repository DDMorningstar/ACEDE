<?php
/**
 * Ajoute la catégorie du membre (membres.categorie).
 * Usage : php database/migration_categorie_membre.php
 *
 * Sans accès SSH (phpMyAdmin Hostinger), exécuter directement :
 *
 *   ALTER TABLE `membres`
 *     ADD COLUMN `categorie` ENUM('effectif','cadre','fondateur','honneur')
 *       NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre' AFTER `province_id`,
 *     ADD KEY `idx_membres_categorie` (`categorie`);
 *
 * Les membres existants reçoivent la catégorie « Membre effectif ».
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();

$existe = $pdo->query("SHOW COLUMNS FROM `membres` LIKE 'categorie'")->fetch();
if ($existe) {
    echo "Déjà fait : la colonne membres.categorie existe.\n";
    exit(0);
}

$pdo->exec(
    "ALTER TABLE `membres`
       ADD COLUMN `categorie` ENUM('effectif','cadre','fondateur','honneur')
         NOT NULL DEFAULT 'effectif' COMMENT 'Catégorie du membre' AFTER `province_id`,
       ADD KEY `idx_membres_categorie` (`categorie`)"
);
echo "OK : colonne membres.categorie ajoutée (défaut : effectif).\n";
