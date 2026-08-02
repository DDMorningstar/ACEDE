<?php
/**
 * ACEDE — API : cartes de membre
 * GET /api/cartes/liste.php?mode=cartes|eligibles&q=&statut=&page=
 *
 *   mode=cartes     : liste paginée des cartes émises (avec filtres)
 *   mode=eligibles  : membres actifs avec numéro national SANS carte active
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('cartes.generer');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();
    $mode = ($_GET['mode'] ?? 'cartes') === 'eligibles' ? 'eligibles' : 'cartes';

    $provinceSession = provinceAutorisee();
    $q = nettoyer((string) ($_GET['q'] ?? ''));

    if ($mode === 'eligibles') {
        $conditions = [
            'm.deleted_at IS NULL',
            "m.statut = 'actif'",
            'm.numero_national IS NOT NULL',
            "NOT EXISTS (SELECT 1 FROM cartes_membres c
                         WHERE c.membre_id = m.id AND c.deleted_at IS NULL
                           AND c.statut IN ('generee','imprimee','delivree')
                           AND c.date_expiration >= CURDATE())",
        ];
        $params = [];
        if ($provinceSession !== null) {
            $conditions[] = 'm.province_id = :province';
            $params[':province'] = $provinceSession;
        }
        if ($q !== '') {
            $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3 OR m.numero_national LIKE :q4)';
            foreach ([':q1', ':q2', ':q3', ':q4'] as $marqueur) {
                $params[$marqueur] = '%' . $q . '%';
            }
        }
        $where = implode(' AND ', $conditions);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM membres m WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT m.id, m.numero_national, m.nom, m.postnom, m.prenom, m.sexe,
                    p.nom AS province
             FROM membres m
             LEFT JOIN provinces p ON p.id = m.province_id
             WHERE $where
             ORDER BY m.nom, m.postnom
             LIMIT :limite OFFSET :offset"
        );
        foreach ($params as $cle => $valeur) {
            $stmt->bindValue($cle, $valeur);
        }
        $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
        $stmt->execute();

        Response::success('Membres éligibles chargés', $stmt->fetchAll(), [
            'page' => $pg['page'], 'pages' => (int) ceil($total / $pg['par_page']), 'total' => $total,
        ]);
    }

    // --- mode=cartes ---
    $conditions = ['c.deleted_at IS NULL'];
    $params = [];
    if ($provinceSession !== null) {
        $conditions[] = 'm.province_id = :province';
        $params[':province'] = $provinceSession;
    }
    if ($q !== '') {
        $conditions[] = '(c.numero_carte LIKE :q1 OR m.nom LIKE :q2 OR m.postnom LIKE :q3
                          OR m.prenom LIKE :q4 OR m.numero_national LIKE :q5)';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    $statutsValides = ['generee', 'imprimee', 'delivree', 'annulee', 'remplacee', 'expiree'];
    if (!empty($_GET['statut']) && in_array($_GET['statut'], $statutsValides, true)) {
        $conditions[] = 'c.statut = :statut';
        $params[':statut'] = $_GET['statut'];
    }
    $where = implode(' AND ', $conditions);

    $sqlBase = 'FROM cartes_membres c
                INNER JOIN membres m ON m.id = c.membre_id
                LEFT JOIN provinces p ON p.id = m.province_id
                WHERE ' . $where;

    $stmt = $pdo->prepare("SELECT COUNT(*) $sqlBase");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT c.id, c.numero_carte, c.statut, c.motif_annulation,
                DATE_FORMAT(c.date_emission, '%d/%m/%Y') AS emission,
                DATE_FORMAT(c.date_expiration, '%d/%m/%Y') AS expiration,
                (c.date_expiration < CURDATE()) AS est_expiree,
                m.id AS membre_id, m.numero_national, m.nom, m.postnom, m.prenom,
                p.nom AS province
         $sqlBase
         ORDER BY c.created_at DESC
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();

    Response::success('Cartes chargées', $stmt->fetchAll(), [
        'page' => $pg['page'], 'pages' => (int) ceil($total / $pg['par_page']), 'total' => $total,
    ]);
} catch (Throwable $e) {
    error_log('[API cartes/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les cartes.');
}
