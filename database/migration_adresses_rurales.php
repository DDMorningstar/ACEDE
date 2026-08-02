<?php
/**
 * Migration : ajout des colonnes du milieu rural à membre_adresses
 * (secteur, chefferie, groupement, village) avec clés étrangères.
 * Usage : php database/migration_adresses_rurales.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();

$colonnes = [
    'secteur_id'    => ['apres' => 'territoire_id', 'ref' => 'secteurs'],
    'chefferie_id'  => ['apres' => 'secteur_id',    'ref' => 'chefferies'],
    'groupement_id' => ['apres' => 'chefferie_id',  'ref' => 'groupements'],
    'village_id'    => ['apres' => 'groupement_id', 'ref' => 'villages'],
];

foreach ($colonnes as $colonne => $def) {
    $existe = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'membre_adresses' AND COLUMN_NAME = '$colonne'"
    )->fetchColumn();

    if ($existe) {
        echo "SKIP : colonne $colonne déjà présente\n";
        continue;
    }

    $pdo->exec("ALTER TABLE `membre_adresses` ADD COLUMN `$colonne` INT UNSIGNED NULL AFTER `{$def['apres']}`");
    $pdo->exec("ALTER TABLE `membre_adresses`
                ADD CONSTRAINT `fk_ma_" . str_replace('_id', '', $colonne) . "`
                FOREIGN KEY (`$colonne`) REFERENCES `{$def['ref']}`(`id`)");
    echo "OK   : colonne $colonne ajoutée (FK -> {$def['ref']}.id)\n";
}

echo "Migration terminée.\n";
