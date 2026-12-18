<?php
/**
 * ACEDE — API : liste paginée des dossiers d'adhésion
 * GET /api/adhesions/liste.php?q=&statut=&page=
 *
 * Portée : nationale (tout), provinciale (sa province), OPS (ses dossiers).
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requireOnePermission(['membres.creer', 'membres.valider']);

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();

    $conditions = ['a.deleted_at IS NULL'];
    $params = [];

    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'a.province_id = :province';
        $params[':province'] = $provinceSession;
    }
    [$filtreEntite, $paramsEntite] = filtre_entite_membres('m');
    if ($filtreEntite !== '') {
        $conditions[] = substr($filtreEntite, 5);
        $params += $paramsEntite;
    }
    if (Auth::aRole('ops_provincial')) {
        $conditions[] = 'a.created_by = :ops_id';
        $params[':ops_id'] = Auth::id();
    }

    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(a.numero_dossier LIKE :q1 OR m.nom LIKE :q2 OR m.postnom LIKE :q3 OR m.prenom LIKE :q4)';
        foreach ([':q1', ':q2', ':q3', ':q4'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    if (!empty($_GET['statut'])) {
        $conditions[] = 's.code = :statut';
        $params[':statut'] = (string) $_GET['statut'];
    }
    $where = implode(' AND ', $conditions);

    $sqlBase = 'FROM adhesions a
                INNER JOIN membres m ON m.id = a.membre_id
                INNER JOIN statuts_adhesion s ON s.id = a.statut_id
                LEFT JOIN provinces p ON p.id = a.province_id
                WHERE ' . $where;

    $stmt = $pdo->prepare("SELECT COUNT(*) $sqlBase");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT a.id, a.numero_dossier, a.membre_id, a.source,
                m.nom, m.postnom, m.prenom, m.sexe,
                p.nom AS province,
                s.code AS statut_code, s.libelle AS statut, s.couleur AS statut_couleur,
                a.motif_rejet,
                DATE_FORMAT(a.created_at, '%d/%m/%Y %H:%i') AS cree_le
         $sqlBase
         ORDER BY a.created_at DESC
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();

    Response::success('Liste chargée', $stmt->fetchAll(), [
        'page'  => $pg['page'],
        'pages' => (int) ceil($total / $pg['par_page']),
        'total' => $total,
    ]);
} catch (Throwable $e) {
    error_log('[API adhesions/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les dossiers.');
}
