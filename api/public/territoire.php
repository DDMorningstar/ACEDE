<?php
/**
 * ACEDE — API PUBLIQUE : référentiel territorial pour la page d'adhésion
 * GET /api/public/territoire.php?niveau=villes|communes|territoires|secteurs|chefferies|quartiers|groupements_secteur|groupements_chefferie|villages&parent_id=N
 *
 * Lecture seule, sans connexion, limitée aux noms d'entités administratives
 * (données publiques). Aucune donnée de membre.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';

$niveaux = [
    'villes'      => ['villes', 'province_id'],
    'territoires' => ['territoires', 'province_id'],
    'communes'    => ['communes', 'province_id'],
    'communes_ville' => ['communes', 'ville_id'],
    'secteurs'    => ['secteurs', 'territoire_id'],
    'chefferies'  => ['chefferies', 'territoire_id'],
    'quartiers'   => ['quartiers', 'commune_id'],
    'groupements_secteur'   => ['groupements', 'secteur_id'],
    'groupements_chefferie' => ['groupements', 'chefferie_id'],
    'villages'    => ['villages', 'groupement_id'],
];
$niveau = (string) ($_GET['niveau'] ?? '');
$parentId = (int) ($_GET['parent_id'] ?? 0);
if (!isset($niveaux[$niveau]) || $parentId <= 0) {
    Response::error('Paramètres invalides.', 400);
}

try {
    [$table, $colonne] = $niveaux[$niveau];
    $stmt = Database::getInstance()->prepare(
        "SELECT id, nom FROM `$table` WHERE `$colonne` = :p AND deleted_at IS NULL ORDER BY nom LIMIT 500"
    );
    $stmt->execute([':p' => $parentId]);
    header('Cache-Control: public, max-age=3600');
    Response::success('OK', $stmt->fetchAll());
} catch (Throwable $e) {
    error_log('[API public/territoire] ' . $e->getMessage());
    Response::serverError('Référentiel indisponible.');
}
