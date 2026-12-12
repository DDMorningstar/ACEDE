<?php
/**
 * ACEDE — API : liste des membres validés (cartes disponibles)
 * GET /api/cartes/liste.php?q=&page=
 *
 * Plus de génération manuelle : tout membre actif avec N° national apparaît ici.
 * Une fiche cartes_membres est assurée à la volée si absente.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

requirePermission('cartes.generer');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params();
    $provinceSession = provinceAutorisee();
    $q = nettoyer((string) ($_GET['q'] ?? ''));

    $conditions = [
        'm.deleted_at IS NULL',
        "m.statut = 'actif'",
        'm.numero_national IS NOT NULL',
    ];
    $params = [];
    if ($provinceSession !== null) {
        $conditions[] = 'm.province_id = :province';
        $params[':province'] = $provinceSession;
    }
    [$filtreEntite, $paramsEntite] = filtre_entite_membres('m');
    if ($filtreEntite !== '') {
        $conditions[] = substr($filtreEntite, 5);
        $params += $paramsEntite;
    }
    if ($q !== '') {
        $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3
                          OR m.numero_national LIKE :q4 OR c.numero_carte LIKE :q5)';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $marqueur) {
            $params[$marqueur] = '%' . $q . '%';
        }
    }
    $where = implode(' AND ', $conditions);

    $sqlBase = "FROM membres m
                LEFT JOIN provinces p ON p.id = m.province_id
                LEFT JOIN cartes_membres c ON c.membre_id = m.id AND c.deleted_at IS NULL
                    AND c.statut IN ('generee','imprimee','delivree')
                    AND c.id = (
                        SELECT MAX(c2.id) FROM cartes_membres c2
                        WHERE c2.membre_id = m.id AND c2.deleted_at IS NULL
                          AND c2.statut IN ('generee','imprimee','delivree')
                    )
                WHERE $where";

    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT m.id) $sqlBase");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT m.id AS membre_id, m.numero_national, m.nom, m.postnom, m.prenom, m.sexe, m.photo,
                p.nom AS province,
                c.id AS carte_id, c.numero_carte, c.statut AS statut_carte,
                DATE_FORMAT(c.date_emission, '%d/%m/%Y') AS emission,
                DATE_FORMAT(c.date_expiration, '%d/%m/%Y') AS expiration
         $sqlBase
         ORDER BY m.nom, m.postnom
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $cle => $valeur) {
        $stmt->bindValue($cle, $valeur);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $lignes = $stmt->fetchAll();

    // Assurer une carte pour chaque membre sans enregistrement (volumes de page)
    foreach ($lignes as &$ligne) {
        if (empty($ligne['carte_id'])) {
            try {
                $carte = assurer_carte_membre($pdo, (int) $ligne['membre_id']);
                $ligne['carte_id'] = (int) $carte['id'];
                $ligne['numero_carte'] = $carte['numero_carte'];
                $ligne['statut_carte'] = $carte['statut'];
                $ligne['emission'] = format_date_fr($carte['date_emission']);
                $ligne['expiration'] = format_date_fr($carte['date_expiration']);
            } catch (Throwable $e) {
                error_log('[API cartes/liste assurer] ' . $e->getMessage());
            }
        }
        $ligne['numero_court'] = numero_membre_court($ligne['numero_national'] ?? null);
    }
    unset($ligne);

    Response::success('Cartes chargées', $lignes, [
        'page' => $pg['page'],
        'pages' => (int) ceil($total / max(1, $pg['par_page'])),
        'total' => $total,
    ]);
} catch (Throwable $e) {
    error_log('[API cartes/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les cartes.');
}
