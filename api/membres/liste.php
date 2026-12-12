<?php
/**
 * ACEDE — API : liste paginée des membres
 * GET /api/membres/liste.php?q=&statut=&sexe=&province_id=&page=&par_page=
 *
 * Portée appliquée côté serveur (session) :
 *   - national : toutes les provinces (filtre province_id facultatif)
 *   - admin provincial : sa province uniquement
 *   - OPS : uniquement ses propres enregistrements
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.voir');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();

    $conditions = ['m.deleted_at IS NULL'];
    $params = [];

    // --- Portée (session uniquement) ---
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'm.province_id = :province_session';
        $params[':province_session'] = $provinceSession;
    } elseif (($_GET['province_id'] ?? '') === 'aucune') {
        // Membres non rattachés à une province (outil de mise en ordre national)
        $conditions[] = 'm.province_id IS NULL';
    } elseif (!empty($_GET['province_id'])) {
        // Filtre facultatif offert aux comptes nationaux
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

    // --- Filtres utilisateur ---
    // NB : émulation PDO désactivée => un même paramètre nommé ne peut pas
    // être réutilisé, d'où les marqueurs :q1..:q6.
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3
                          OR m.numero_national LIKE :q4 OR m.numero_provincial LIKE :q5
                          OR EXISTS (SELECT 1 FROM membre_contacts mc
                                     WHERE mc.membre_id = m.id AND mc.deleted_at IS NULL AND mc.valeur LIKE :q6))';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5', ':q6'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    $statutsValides = ['en_cours', 'actif', 'suspendu', 'radie', 'decede', 'archive'];
    if (!empty($_GET['statut']) && in_array($_GET['statut'], $statutsValides, true)) {
        $conditions[] = 'm.statut = :statut';
        $params[':statut'] = $_GET['statut'];
    }
    if (!empty($_GET['sexe']) && in_array($_GET['sexe'], ['M', 'F'], true)) {
        $conditions[] = 'm.sexe = :sexe';
        $params[':sexe'] = $_GET['sexe'];
    }

    $where = implode(' AND ', $conditions);

    // --- Total ---
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM membres m WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    // --- Page de données ---
    $sql = "SELECT m.id, m.numero_national, m.numero_provincial,
                   m.nom, m.postnom, m.prenom, m.sexe, m.date_naissance, m.statut, m.categorie, m.photo,
                   p.nom AS province,
                   (SELECT mc.valeur FROM membre_contacts mc
                    WHERE mc.membre_id = m.id AND mc.type = 'telephone' AND mc.deleted_at IS NULL
                    ORDER BY mc.est_principal DESC, mc.id ASC LIMIT 1) AS telephone,
                   DATE_FORMAT(m.created_at, '%d/%m/%Y') AS date_enregistrement
            FROM membres m
            LEFT JOIN provinces p ON p.id = m.province_id
            WHERE $where
            ORDER BY m.created_at DESC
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
    error_log('[API membres/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger la liste des membres.');
}
