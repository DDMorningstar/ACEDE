<?php
/**
 * Met à jour l'ENUM des niveaux d'études (CEP, D4, Diplôme d'État…).
 * Usage : php database/migration_niveaux_etudes.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();
$pdo->exec(
    "ALTER TABLE `membre_etudes`
     MODIFY COLUMN `niveau` ENUM(
       'certificat_etudes_primaires','d4','diplome_etat',
       'graduat','licence','master','doctorat','autre',
       'primaire','secondaire'
     ) NOT NULL"
);
echo "OK : ENUM niveaux d'études mis à jour.\n";
