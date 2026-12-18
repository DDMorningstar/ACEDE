<?php
/**
 * ACEDE — API : référentiel territorial complet d'une province, pour la
 * saisie hors ligne (listes déroulantes du formulaire d'adhésion).
 * GET /api/territoire/hors_ligne.php?province_id=N
 *
 * Format compact : chaque niveau est une liste de [id, nom, parent_id]
 * (villes/territoires : parent = province ; communes : [id, nom, ville_id] ;
 * groupements : [id, nom, secteur_id, chefferie_id]).
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.creer');

$provinceId = (int) ($_GET['province_id'] ?? 0);
if ($provinceId <= 0) {
    Response::error('Province manquante.');
}

try {
    $pdo = Database::getInstance();
    $lignes = function (string $sql) use ($pdo, $provinceId): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':p' => $provinceId]);
        return $stmt->fetchAll(PDO::FETCH_NUM);
    };
    $nom = $pdo->prepare('SELECT nom FROM provinces WHERE id = ? AND deleted_at IS NULL');
    $nom->execute([$provinceId]);
    $nomProvince = $nom->fetchColumn();
    if ($nomProvince === false) {
        Response::notFound('Province introuvable.');
    }
    $paquet = [
        'province_id' => $provinceId,
        'province'    => $nomProvince,
        'genere_le'   => date('c'),
        'villes'      => $lignes('SELECT id, nom FROM villes WHERE province_id = :p AND deleted_at IS NULL ORDER BY nom'),
        'communes'    => $lignes('SELECT id, nom, ville_id FROM communes WHERE province_id = :p AND deleted_at IS NULL ORDER BY nom'),
        'quartiers'   => $lignes('SELECT q.id, q.nom, q.commune_id FROM quartiers q INNER JOIN communes c ON c.id = q.commune_id
                                  WHERE c.province_id = :p AND q.deleted_at IS NULL ORDER BY q.nom'),
        'territoires' => $lignes('SELECT id, nom FROM territoires WHERE province_id = :p AND deleted_at IS NULL ORDER BY nom'),
        'secteurs'    => $lignes('SELECT s.id, s.nom, s.territoire_id FROM secteurs s INNER JOIN territoires t ON t.id = s.territoire_id
                                  WHERE t.province_id = :p AND s.deleted_at IS NULL ORDER BY s.nom'),
        'chefferies'  => $lignes('SELECT c.id, c.nom, c.territoire_id FROM chefferies c INNER JOIN territoires t ON t.id = c.territoire_id
                                  WHERE t.province_id = :p AND c.deleted_at IS NULL ORDER BY c.nom'),
        'groupements' => $lignes('SELECT g.id, g.nom, g.secteur_id, g.chefferie_id FROM groupements g
                                  LEFT JOIN secteurs s ON s.id = g.secteur_id
                                  LEFT JOIN chefferies c ON c.id = g.chefferie_id
                                  INNER JOIN territoires t ON t.id = COALESCE(s.territoire_id, c.territoire_id)
                                  WHERE t.province_id = :p AND g.deleted_at IS NULL ORDER BY g.nom'),
        'villages'    => $lignes('SELECT v.id, v.nom, v.groupement_id FROM villages v
                                  INNER JOIN groupements g ON g.id = v.groupement_id
                                  LEFT JOIN secteurs s ON s.id = g.secteur_id
                                  LEFT JOIN chefferies c ON c.id = g.chefferie_id
                                  INNER JOIN territoires t ON t.id = COALESCE(s.territoire_id, c.territoire_id)
                                  WHERE t.province_id = :p AND v.deleted_at IS NULL ORDER BY v.nom'),
    ];
    header('Cache-Control: private, max-age=3600');
    Response::success('Référentiel hors ligne', $paquet);
} catch (Throwable $e) {
    error_log('[API territoire/hors_ligne] ' . $e->getMessage());
    Response::serverError('Référentiel indisponible.');
}
