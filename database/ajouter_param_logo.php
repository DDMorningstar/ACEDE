<?php
/**
 * Ajoute le paramètre système « logo_parti » s'il n'existe pas encore.
 * Usage : php database/ajouter_param_logo.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();
$stmt = $pdo->prepare(
    "INSERT INTO parametres_systeme (cle, valeur, type, groupe, libelle, description)
     SELECT 'logo_parti', NULL, 'texte', 'apparence', 'Logo du parti',
            'Image utilisée comme logo, favicon et image de partage (Open Graph)'
     WHERE NOT EXISTS (SELECT 1 FROM parametres_systeme WHERE cle = 'logo_parti')"
);
$stmt->execute();
echo $stmt->rowCount() ? "OK   : paramètre logo_parti ajouté\n" : "SKIP : paramètre déjà présent\n";
