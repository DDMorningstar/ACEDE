<?php
/**
 * ACEDE — API : liste des structures du parti
 * GET /api/structures/liste.php?q=&type_id=&page=
 * Retourne aussi les référentiels (types de structures, structures parentes).
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('structures.voir');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();

    $conditions = ['s.deleted_at IS NULL'];
    $params = [];

    // Portée provinciale : structures de la province ou structures nationales
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = '(s.province_id = :province OR s.province_id IS NULL)';
        $params[':province'] = $provinceSession;
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(s.nom LIKE :q1 OR s.code LIKE :q2)';
        $params[':q1'] = '%' . $q . '%';
        $params[':q2'] = '%' . $q . '%';
    }
    if (!empty($_GET['type_id'])) {
        $conditions[] = 's.type_structure_id = :type_id';
        $params[':type_id'] = (int) $_GET['type_id'];
    }
    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM structures_parti s WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT s.id, s.code, s.nom, s.adresse, s.est_active,
                s.type_structure_id, s.parent_id, s.province_id,
                t.nom AS type_nom, t.niveau_hierarchique,
                parent.nom AS parent_nom,
                p.nom AS province_nom,
                (SELECT COUNT(*) FROM structures_parti e
                 WHERE e.parent_id = s.id AND e.deleted_at IS NULL) AS nb_enfants
         FROM structures_parti s
         INNER JOIN types_structures t ON t.id = s.type_structure_id
         LEFT JOIN structures_parti parent ON parent.id = s.parent_id
         LEFT JOIN provinces p ON p.id = s.province_id
         WHERE $where
         ORDER BY t.niveau_hierarchique, s.nom
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $lignes = $stmt->fetchAll();

    // Référentiels pour les formulaires
    $types = $pdo->query(
        'SELECT id, code, nom, niveau_hierarchique FROM types_structures ORDER BY niveau_hierarchique'
    )->fetchAll();
    $parentsPotentiels = $pdo->query(
        'SELECT s.id, s.nom, t.niveau_hierarchique
         FROM structures_parti s
         INNER JOIN types_structures t ON t.id = s.type_structure_id
         WHERE s.deleted_at IS NULL AND s.est_active = 1
         ORDER BY t.niveau_hierarchique, s.nom'
    )->fetchAll();

    Response::success('Structures chargées', $lignes, [
        'page' => $pg['page'],
        'pages' => (int) ceil($total / $pg['par_page']),
        'total' => $total,
        'types' => $types,
        'parents' => $parentsPotentiels,
    ]);
} catch (Throwable $e) {
    error_log('[API structures/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les structures.');
}
