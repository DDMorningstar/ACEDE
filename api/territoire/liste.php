<?php
/**
 * ACEDE — API : liste paginée d'un niveau du découpage territorial
 * GET /api/territoire/liste.php?niveau=villes&parent=province_id&parent_id=5&q=&page=
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('territoire.voir');

$niveaux = require __DIR__ . '/_niveaux.php';
$niveau = (string) ($_GET['niveau'] ?? '');
if (!isset($niveaux[$niveau])) {
    Response::error('Niveau territorial inconnu.');
}
$def = $niveaux[$niveau];

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();

    $table = $def['table'];
    $conditions = ["t.deleted_at IS NULL"];
    $params = [];

    $parent = (string) ($_GET['parent'] ?? '');
    if ($parent !== '' && array_key_exists($parent, $def['parents'])) {
        $conditions[] = "t.`$parent` = :parent_id";
        $params[':parent_id'] = (int) ($_GET['parent_id'] ?? 0);
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = 't.nom LIKE :q';
        $params[':q'] = '%' . $q . '%';
    }
    $where = implode(' AND ', $conditions);

    // Jointures pour afficher le nom des parents
    $selectionsParents = [];
    $jointures = [];
    $i = 0;
    foreach ($def['parents'] as $colonne => $niveauParent) {
        $alias = 'p' . (++$i);
        $tableParent = $niveaux[$niveauParent]['table'];
        $selectionsParents[] = "$alias.nom AS `{$colonne}_nom`";
        $jointures[] = "LEFT JOIN `$tableParent` $alias ON $alias.id = t.`$colonne`";
    }
    $selectParents = $selectionsParents ? ', ' . implode(', ', $selectionsParents) : '';
    $joins = implode(' ', $jointures);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table` t WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $colonnes = implode(', ', array_map(fn ($c) => "t.`$c`", $def['colonnes']));
    $sql = "SELECT t.id, $colonnes $selectParents,
                   DATE_FORMAT(t.created_at, '%d/%m/%Y') AS cree_le
            FROM `$table` t $joins
            WHERE $where
            ORDER BY t.nom
            LIMIT :limite OFFSET :offset";
    $stmt = $pdo->prepare($sql);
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
    error_log('[API territoire/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger le découpage territorial.');
}
