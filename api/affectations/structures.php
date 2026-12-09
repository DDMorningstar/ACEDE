<?php
/**
 * ACEDE — API : structures du parti pour le module Affectations
 * GET /api/affectations/structures.php
 *
 * Structures visibles par l'utilisateur (national : toutes ; provincial :
 * celles de sa province), avec l'état des postes : pourvus / à pourvoir.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

requireOnePermission(['structures.voir', 'membres.voir']);

try {
    $pdo = Database::getInstance();
    $provinceSession = provinceAutorisee();

    $sql = 'SELECT s.id, s.nom, s.code, s.parent_id, s.province_id, s.est_active,
                   p.nom AS province, t.nom AS type, COALESCE(t.niveau_hierarchique, 9) AS niveau_hierarchique
            FROM structures_parti s
            LEFT JOIN provinces p ON p.id = s.province_id
            LEFT JOIN types_structures t ON t.id = s.type_structure_id
            WHERE s.deleted_at IS NULL';
    $params = [];
    if ($provinceSession !== null) {
        $sql .= ' AND s.province_id = :p';
        $params[':p'] = $provinceSession;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY s.province_id IS NOT NULL, p.nom, niveau_hierarchique, s.nom');
    $stmt->execute($params);
    $structures = $stmt->fetchAll();

    // Postes à titulaire unique par niveau de fonction
    $postesParNiveau = [];
    foreach ($pdo->query('SELECT id, code, nom, niveau FROM fonctions_politiques') as $f) {
        if (fonction_titulaire_unique($f['code'], $f['nom'])) {
            $postesParNiveau[$f['niveau']][(int) $f['id']] = true;
        }
    }

    // Affectations en cours par structure
    $occupes = [];
    $effectifs = [];
    foreach ($pdo->query(
        'SELECT ap.structure_id, ap.fonction_id FROM affectations_politiques ap
         INNER JOIN membres m ON m.id = ap.membre_id AND m.deleted_at IS NULL
         WHERE ap.deleted_at IS NULL AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())'
    ) as $a) {
        $sid = (int) $a['structure_id'];
        $occupes[$sid][(int) $a['fonction_id']] = true;
        $effectifs[$sid] = ($effectifs[$sid] ?? 0) + 1;
    }

    foreach ($structures as &$s) {
        $niveau = niveau_fonction_structure($s['province_id'] !== null ? (int) $s['province_id'] : null, (int) $s['niveau_hierarchique']);
        $postes = $postesParNiveau[$niveau] ?? [];
        $pourvus = count(array_intersect_key($postes, $occupes[(int) $s['id']] ?? []));
        $s['niveau_fonctions'] = $niveau;
        $s['postes'] = count($postes);
        $s['postes_pourvus'] = $pourvus;
        $s['effectif'] = $effectifs[(int) $s['id']] ?? 0;
        $s['nationale'] = $s['province_id'] === null;
    }
    unset($s);

    Response::success('Structures chargées', [
        'structures' => $structures,
        'peut_gerer' => Auth::peut('membres.modifier'),
    ]);
} catch (Throwable $e) {
    error_log('[API affectations/structures] ' . $e->getMessage());
    Response::serverError('Impossible de charger les structures.');
}
