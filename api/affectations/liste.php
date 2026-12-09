<?php
/**
 * ACEDE — API : affectations d'un membre (fonctions occupées dans le parti)
 * GET /api/affectations/liste.php?membre_id=N
 *
 * Retourne aussi, si l'utilisateur peut gérer les affectations, les
 * structures et fonctions qu'il est autorisé à attribuer.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

requirePermission('membres.voir');

$membreId = (int) ($_GET['membre_id'] ?? 0);

try {
    $pdo = Database::getInstance();
    if (!charger_membre_autorise($pdo, $membreId)) {
        Response::notFound('Membre introuvable ou hors de votre portée.');
    }

    $affectations = affectations_lister($pdo, 'ap.membre_id = :m', [':m' => $membreId]);

    $options = null;
    if (Auth::peut('membres.modifier')) {
        $provinceSession = provinceAutorisee();
        $sql = 'SELECT s.id, s.nom, s.province_id, p.nom AS province, t.nom AS type
                FROM structures_parti s
                LEFT JOIN provinces p ON p.id = s.province_id
                LEFT JOIN types_structures t ON t.id = s.type_structure_id
                WHERE s.deleted_at IS NULL AND s.est_active = 1';
        $params = [];
        if ($provinceSession !== null) {
            $sql .= ' AND s.province_id = :p';
            $params[':p'] = $provinceSession;
        }
        $stmt = $pdo->prepare($sql . ' ORDER BY s.province_id IS NOT NULL, p.nom, t.niveau_hierarchique, s.nom');
        $stmt->execute($params);
        $structures = $stmt->fetchAll();
        foreach ($structures as &$s) {
            $s['nationale'] = $s['province_id'] === null;
        }
        unset($s);
        $fonctions = $pdo->query('SELECT id, nom, niveau FROM fonctions_politiques ORDER BY rang, nom')->fetchAll();
        if ($provinceSession !== null) {
            $fonctions = array_values(array_filter($fonctions, fn ($f) => $f['niveau'] !== 'national'));
        }
        $options = ['structures' => $structures, 'fonctions' => $fonctions];
    }

    Response::success('Affectations chargées', [
        'affectations' => $affectations,
        'options' => $options,
    ]);
} catch (Throwable $e) {
    error_log('[API affectations/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les affectations.');
}
