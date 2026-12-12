<?php
/**
 * ACEDE — API : export CSV du rapport « effectifs par province »
 * GET /api/rapports/exporter.php
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.exporter');

try {
    $pdo = Database::getInstance();

    if (Auth::entite() !== null) {
        Response::forbidden('Les rapports provinciaux ne sont pas accessibles aux comptes de ville, territoire ou commune.');
    }
    $provinceSession = provinceAutorisee();
    $filtreProvince = $provinceSession !== null ? ' AND p.id = :province' : '';

    $stmt = $pdo->prepare(
        "SELECT p.nom AS province,
                COUNT(m.id) AS total,
                SUM(m.sexe = 'M') AS hommes,
                SUM(m.sexe = 'F') AS femmes,
                SUM(m.statut = 'actif') AS actifs,
                SUM(m.statut = 'en_cours') AS en_cours,
                SUM(m.statut = 'suspendu') AS suspendus,
                SUM(m.statut = 'radie') AS radies,
                SUM(m.statut = 'decede') AS decedes
         FROM provinces p
         LEFT JOIN membres m ON m.province_id = p.id AND m.deleted_at IS NULL
         WHERE p.deleted_at IS NULL $filtreProvince
         GROUP BY p.id, p.nom
         ORDER BY p.nom"
    );
    if ($provinceSession !== null) {
        $stmt->bindValue(':province', $provinceSession, PDO::PARAM_INT);
    }
    $stmt->execute();

    Audit::log('rapports', 'export', 'rapport', 'effectifs_par_province');

    exporter_csv(
        'rapport_effectifs_acede_' . date('Ymd_His') . '.csv',
        ['Province', 'Total membres', 'Hommes', 'Femmes', 'Actifs', 'En cours', 'Suspendus', 'Radiés', 'Décédés'],
        $stmt->fetchAll(PDO::FETCH_NUM)
    );
} catch (Throwable $e) {
    error_log('[API rapports/exporter] ' . $e->getMessage());
    Response::serverError('Export impossible.');
}
