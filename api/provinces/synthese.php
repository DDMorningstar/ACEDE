<?php
/**
 * ACEDE — API : synthèse nationale par province
 * GET /api/provinces/synthese.php
 *
 * Réservé aux comptes à portée nationale : un indicateur par province
 * (effectifs, dossiers, retards, cartes, structures, agents) + totaux.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/analyse_provinces.php';

requirePermission('rapports.voir');
if (!Auth::estNational()) {
    Response::forbidden('La vue nationale est réservée aux comptes à portée nationale.');
}

try {
    $provinces = analyse_indicateurs_provinces(Database::getInstance());
    Response::success('Synthèse chargée', [
        'provinces' => array_values($provinces),
        'totaux' => analyse_totaux($provinces),
        'seuil_retard_jours' => ANALYSE_SEUIL_RETARD_JOURS,
        'genere_le' => date('d/m/Y H:i'),
    ]);
} catch (Throwable $e) {
    error_log('[API provinces/synthese] ' . $e->getMessage());
    Response::serverError('Impossible de charger la synthèse des provinces.');
}
