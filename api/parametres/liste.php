<?php
/**
 * ACEDE — API : liste des paramètres système (groupés)
 * GET /api/parametres/liste.php
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('parametres.voir');

try {
    $pdo = Database::getInstance();
    $parametres = $pdo->query(
        'SELECT id, cle, valeur, type, groupe, libelle, description, modifiable
         FROM parametres_systeme
         ORDER BY groupe, id'
    )->fetchAll();

    // Regroupement par groupe fonctionnel
    $groupes = [];
    foreach ($parametres as $p) {
        $groupes[$p['groupe']][] = $p;
    }

    Response::success('Paramètres chargés', $groupes);
} catch (Throwable $e) {
    error_log('[API parametres/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les paramètres.');
}
