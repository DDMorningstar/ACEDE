<?php
/**
 * ACEDE — API : organigramme d'une structure du parti
 * GET /api/affectations/organigramme.php?structure_id=N
 *
 * Tous les postes applicables à la structure (selon son niveau), dans l'ordre
 * protocolaire, avec leur(s) titulaire(s) en cours, puis l'historique.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

requireOnePermission(['structures.voir', 'membres.voir']);

$structureId = (int) ($_GET['structure_id'] ?? 0);

try {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare(
        'SELECT s.id, s.nom, s.code, s.province_id, s.est_active, p.nom AS province, t.nom AS type,
                COALESCE(t.niveau_hierarchique, 9) AS niveau_hierarchique, sp.nom AS parent
         FROM structures_parti s
         LEFT JOIN provinces p ON p.id = s.province_id
         LEFT JOIN types_structures t ON t.id = s.type_structure_id
         LEFT JOIN structures_parti sp ON sp.id = s.parent_id
         WHERE s.id = :id AND s.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $structureId]);
    $structure = $stmt->fetch();
    $provinceSession = provinceAutorisee();
    if (!$structure || ($provinceSession !== null && (int) $structure['province_id'] !== $provinceSession)) {
        Response::notFound('Structure introuvable ou hors de votre portée.');
    }

    $provinceStructure = $structure['province_id'] !== null ? (int) $structure['province_id'] : null;
    $niveau = niveau_fonction_structure($provinceStructure, (int) $structure['niveau_hierarchique']);
    // Une fédération peut aussi accueillir des fonctions locales, et inversement
    $niveauxAcceptes = $niveau === 'national' ? ['national'] : ['provincial', 'local'];

    $marqueurs = implode(',', array_fill(0, count($niveauxAcceptes), '?'));
    $stmt = $pdo->prepare("SELECT id, code, nom, niveau, rang FROM fonctions_politiques
                           WHERE niveau IN ($marqueurs)
                           ORDER BY niveau = ? DESC, rang, nom");
    $stmt->execute(array_merge($niveauxAcceptes, [$niveau]));
    $fonctions = $stmt->fetchAll();

    $titulaires = [];
    foreach (affectations_lister($pdo, 'ap.structure_id = :s AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())',
                                 [':s' => $structureId]) as $a) {
        $titulaires[(int) $a['fonction_id']][] = [
            'affectation_id' => (int) $a['id'], 'membre_id' => (int) $a['membre_id'], 'membre' => $a['membre'],
            'numero' => $a['numero_national'], 'province' => $a['province_membre'], 'depuis' => $a['debut'],
            'a_photo' => $a['a_photo'],
        ];
    }

    $postes = [];
    foreach ($fonctions as $f) {
        $postes[] = [
            'fonction_id' => (int) $f['id'],
            'fonction' => $f['nom'],
            'niveau' => $f['niveau'],
            'principal' => $f['niveau'] === $niveau,
            'unique' => fonction_titulaire_unique($f['code'], $f['nom']),
            'titulaires' => $titulaires[(int) $f['id']] ?? [],
        ];
    }

    $historique = affectations_lister($pdo, 'ap.structure_id = :s AND ap.date_fin IS NOT NULL AND ap.date_fin < CURDATE()',
                                      [':s' => $structureId]);

    $peutGerer = Auth::peut('membres.modifier') && affectation_structure_autorisee($pdo, $structureId) !== null;

    Response::success('Organigramme chargé', [
        'structure' => $structure + ['niveau_fonctions' => $niveau, 'nationale' => $provinceStructure === null],
        'postes' => $postes,
        'historique' => array_slice($historique, 0, 30),
        'peut_gerer' => $peutGerer,
    ]);
} catch (Throwable $e) {
    error_log('[API affectations/organigramme] ' . $e->getMessage());
    Response::serverError('Impossible de charger l\'organigramme.');
}
