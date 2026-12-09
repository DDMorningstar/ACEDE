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
    $pdo = Database::getInstance();
    $provinces = analyse_indicateurs_provinces($pdo);
    $totaux = analyse_totaux($provinces);
    // Membres rattachés à aucune province : invisibles des comptes provinciaux
    $totaux['sans_province'] = (int) $pdo->query(
        'SELECT COUNT(*) FROM membres WHERE deleted_at IS NULL AND province_id IS NULL'
    )->fetchColumn();
    // dont membres de la direction nationale (affectés à une structure nationale)
    $totaux['sans_province_direction'] = (int) $pdo->query(
        "SELECT COUNT(DISTINCT m.id) FROM membres m
         INNER JOIN affectations_politiques ap ON ap.membre_id = m.id AND ap.deleted_at IS NULL
           AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())
         INNER JOIN structures_parti s ON s.id = ap.structure_id AND s.deleted_at IS NULL AND s.province_id IS NULL
         WHERE m.deleted_at IS NULL AND m.province_id IS NULL"
    )->fetchColumn();
    Response::success('Synthèse chargée', [
        'provinces' => array_values($provinces),
        'totaux' => $totaux,
        'peut_rattacher' => Auth::peut('membres.modifier'),
        'provinces_liste' => array_map(fn ($p) => ['id' => $p['id'], 'nom' => $p['nom']], array_values($provinces)),
        'seuil_retard_jours' => ANALYSE_SEUIL_RETARD_JOURS,
        'genere_le' => date('d/m/Y H:i'),
    ]);
} catch (Throwable $e) {
    error_log('[API provinces/synthese] ' . $e->getMessage());
    Response::serverError('Impossible de charger la synthèse des provinces.');
}
