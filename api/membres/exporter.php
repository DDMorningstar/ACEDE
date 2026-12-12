<?php
/**
 * ACEDE — API : export CSV des membres (mêmes filtres que la liste)
 * GET /api/membres/exporter.php?q=&statut=&sexe=&province_id=
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.exporter');

try {
    $pdo = Database::getInstance();

    $conditions = ['m.deleted_at IS NULL'];
    $params = [];

    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'm.province_id = :province_session';
        $params[':province_session'] = $provinceSession;
    } elseif (($_GET['province_id'] ?? '') === 'aucune') {
        $conditions[] = 'm.province_id IS NULL';
    } elseif (!empty($_GET['province_id'])) {
        $conditions[] = 'm.province_id = :province_filtre';
        $params[':province_filtre'] = (int) $_GET['province_id'];
    }
    [$filtreEntite, $paramsEntite] = filtre_entite_membres('m');
    if ($filtreEntite !== '') {
        $conditions[] = substr($filtreEntite, 5);
        $params += $paramsEntite;
    }
    if (Auth::aRole('ops_provincial')) {
        $conditions[] = 'm.created_by = :ops_id';
        $params[':ops_id'] = Auth::id();
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3
                          OR m.numero_national LIKE :q4 OR m.numero_provincial LIKE :q5)';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    if (!empty($_GET['statut']) && in_array($_GET['statut'], ['en_cours', 'actif', 'suspendu', 'radie', 'decede', 'archive'], true)) {
        $conditions[] = 'm.statut = :statut';
        $params[':statut'] = $_GET['statut'];
    }
    if (!empty($_GET['sexe']) && in_array($_GET['sexe'], ['M', 'F'], true)) {
        $conditions[] = 'm.sexe = :sexe';
        $params[':sexe'] = $_GET['sexe'];
    }

    $where = implode(' AND ', $conditions);
    $stmt = $pdo->prepare(
        "SELECT m.numero_national, m.numero_provincial, m.nom, m.postnom, m.prenom,
                IF(m.sexe = 'M', 'Homme', 'Femme') AS sexe,
                m.date_naissance, m.lieu_naissance, m.nationalite, m.etat_civil,
                m.statut, p.nom AS province,
                (SELECT mc.valeur FROM membre_contacts mc
                 WHERE mc.membre_id = m.id AND mc.type = 'telephone' AND mc.deleted_at IS NULL
                 ORDER BY mc.est_principal DESC LIMIT 1) AS telephone,
                DATE_FORMAT(m.created_at, '%d/%m/%Y') AS enregistre_le
         FROM membres m
         LEFT JOIN provinces p ON p.id = m.province_id
         WHERE $where
         ORDER BY m.nom, m.postnom
         LIMIT 20000"
    );
    $stmt->execute($params);

    Audit::log('membres', 'export', 'membre', null, null, ['filtres' => $_GET]);

    exporter_csv(
        'membres_acede_' . date('Ymd_His') . '.csv',
        ['N° national', 'N° provincial', 'Nom', 'Post-nom', 'Prénom', 'Sexe', 'Date de naissance',
         'Lieu de naissance', 'Nationalité', 'État civil', 'Statut', 'Province', 'Téléphone', 'Enregistré le'],
        $stmt->fetchAll(PDO::FETCH_NUM)
    );
} catch (Throwable $e) {
    error_log('[API membres/exporter] ' . $e->getMessage());
    Response::serverError('Export impossible.');
}
