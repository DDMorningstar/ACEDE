<?php
/**
 * ACEDE — API : options (id, nom) d'un niveau territorial pour les listes
 * déroulantes en cascade.
 * GET /api/territoire/options.php?niveau=villes&parent=province_id&parent_id=5
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requireOnePermission(['territoire.voir', 'membres.creer', 'membres.voir']);

$niveaux = require __DIR__ . '/_niveaux.php';
$niveau = (string) ($_GET['niveau'] ?? '');
if (!isset($niveaux[$niveau])) {
    Response::error('Niveau territorial inconnu.');
}
$def = $niveaux[$niveau];

try {
    $pdo = Database::getInstance();
    $conditions = ['deleted_at IS NULL'];
    $params = [];

    // Filtre parent éventuel (colonne strictement issue de la définition)
    $parent = (string) ($_GET['parent'] ?? '');
    if ($parent !== '' && array_key_exists($parent, $def['parents'])) {
        $conditions[] = "`$parent` = :parent_id";
        $params[':parent_id'] = (int) ($_GET['parent_id'] ?? 0);
    }

    $sql = 'SELECT id, nom FROM `' . $def['table'] . '`
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY nom LIMIT 1000';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    Response::success('Options chargées', $stmt->fetchAll());
} catch (Throwable $e) {
    error_log('[API territoire/options] ' . $e->getMessage());
    Response::serverError('Impossible de charger les options.');
}
