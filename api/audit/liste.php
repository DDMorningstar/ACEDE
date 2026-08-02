<?php
/**
 * ACEDE — API : consultation du journal d'audit
 * GET /api/audit/liste.php?q=&module=&action=&date_debut=&date_fin=&page=
 * Les comptes provinciaux ne voient que les entrées de leur province.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('audit.voir');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params(30);

    $conditions = ['1=1'];
    $params = [];

    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'j.province_id = :province';
        $params[':province'] = $provinceSession;
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(j.username LIKE :q1 OR j.objet_id LIKE :q2 OR j.type_objet LIKE :q3)';
        foreach ([':q1', ':q2', ':q3'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    if (!empty($_GET['module'])) {
        $conditions[] = 'j.module = :module';
        $params[':module'] = (string) $_GET['module'];
    }
    if (!empty($_GET['action'])) {
        $conditions[] = 'j.action = :action';
        $params[':action'] = (string) $_GET['action'];
    }
    if (!empty($_GET['date_debut']) && strtotime((string) $_GET['date_debut'])) {
        $conditions[] = 'j.cree_le >= :debut';
        $params[':debut'] = date('Y-m-d 00:00:00', strtotime((string) $_GET['date_debut']));
    }
    if (!empty($_GET['date_fin']) && strtotime((string) $_GET['date_fin'])) {
        $conditions[] = 'j.cree_le <= :fin';
        $params[':fin'] = date('Y-m-d 23:59:59', strtotime((string) $_GET['date_fin']));
    }
    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM journaux_audit j WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT j.id, j.username, j.role_code, j.module, j.action, j.type_objet, j.objet_id,
                j.ancienne_valeur, j.nouvelle_valeur, j.ip, j.appareil, j.navigateur,
                p.nom AS province_nom,
                DATE_FORMAT(j.cree_le, '%d/%m/%Y %H:%i:%s') AS date
         FROM journaux_audit j
         LEFT JOIN provinces p ON p.id = j.province_id
         WHERE $where
         ORDER BY j.id DESC
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();

    // Référentiels de filtres (modules et actions présents dans le journal)
    $modules = $pdo->query('SELECT DISTINCT module FROM journaux_audit ORDER BY module')->fetchAll(PDO::FETCH_COLUMN);
    $actions = $pdo->query('SELECT DISTINCT action FROM journaux_audit ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

    Response::success('Journal chargé', $stmt->fetchAll(), [
        'page' => $pg['page'],
        'pages' => (int) ceil($total / $pg['par_page']),
        'total' => $total,
        'modules' => $modules,
        'actions' => $actions,
    ]);
} catch (Throwable $e) {
    error_log('[API audit/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger le journal d\'audit.');
}
