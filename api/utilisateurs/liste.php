<?php
/**
 * ACEDE — API : liste des utilisateurs
 * GET /api/utilisateurs/liste.php?q=&role=&actif=&page=
 * Les comptes provinciaux ne voient que les utilisateurs de leur province.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('utilisateurs.voir');
if (Auth::entite() !== null) {
    Response::forbidden('La gestion des comptes est réservée aux niveaux national et provincial.');
}

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();

    $conditions = ['u.deleted_at IS NULL'];
    $params = [];

    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $conditions[] = 'u.province_id = :province';
        $params[':province'] = $provinceSession;
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(u.username LIKE :q1 OR u.nom LIKE :q2 OR u.postnom LIKE :q3
                          OR u.prenom LIKE :q4 OR u.email LIKE :q5)';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    if (!empty($_GET['role'])) {
        $conditions[] = 'EXISTS (SELECT 1 FROM utilisateur_roles ur2
                                 INNER JOIN roles r2 ON r2.id = ur2.role_id
                                 WHERE ur2.utilisateur_id = u.id AND r2.code = :role)';
        $params[':role'] = (string) $_GET['role'];
    }
    if (isset($_GET['actif']) && $_GET['actif'] !== '') {
        $conditions[] = 'u.actif = :actif';
        $params[':actif'] = (int) (bool) $_GET['actif'];
    }
    $where = implode(' AND ', $conditions);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs u WHERE $where");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT u.id, u.username, u.email, u.nom, u.postnom, u.prenom, u.telephone,
                u.province_id, u.actif, u.est_bloque, u.doit_changer_mdp,
                DATE_FORMAT(u.derniere_connexion_le, '%d/%m/%Y %H:%i') AS derniere_connexion,
                p.nom AS province_nom, u.entite_type, u.entite_id,
                MAX(COALESCE(ev.nom, et.nom, ec.nom, es.nom, ech.nom)) AS entite_nom,
                MAX(COALESCE(es.territoire_id, ech.territoire_id)) AS entite_territoire_id,
                GROUP_CONCAT(r.code) AS roles_codes,
                GROUP_CONCAT(r.nom SEPARATOR ' · ') AS roles_noms
         FROM utilisateurs u
         LEFT JOIN provinces p ON p.id = u.province_id
         LEFT JOIN villes ev ON u.entite_type = 'ville' AND ev.id = u.entite_id
         LEFT JOIN territoires et ON u.entite_type = 'territoire' AND et.id = u.entite_id
         LEFT JOIN communes ec ON u.entite_type = 'commune' AND ec.id = u.entite_id
         LEFT JOIN secteurs es ON u.entite_type = 'secteur' AND es.id = u.entite_id
         LEFT JOIN chefferies ech ON u.entite_type = 'chefferie' AND ech.id = u.entite_id
         LEFT JOIN utilisateur_roles ur ON ur.utilisateur_id = u.id
         LEFT JOIN roles r ON r.id = ur.role_id AND r.deleted_at IS NULL
         WHERE $where
         GROUP BY u.id
         ORDER BY u.created_at DESC
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();

    // Référentiel des rôles pour les formulaires
    $roles = $pdo->query(
        'SELECT id, code, nom, portee FROM roles WHERE deleted_at IS NULL ORDER BY id'
    )->fetchAll();

    Response::success('Utilisateurs chargés', $stmt->fetchAll(), [
        'page' => $pg['page'],
        'pages' => (int) ceil($total / $pg['par_page']),
        'total' => $total,
        'roles' => $roles,
    ]);
} catch (Throwable $e) {
    error_log('[API utilisateurs/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les utilisateurs.');
}
