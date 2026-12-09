<?php
/**
 * ACEDE — API : direction nationale et bureaux provinciaux
 * GET /api/provinces/direction.php
 *
 * Réservé aux comptes nationaux. La direction nationale n'est pas une
 * province : ce sont les membres affectés aux structures nationales
 * (province_id NULL), chacun gardant sa propre province d'enregistrement.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

requirePermission('rapports.voir');
if (!Auth::estNational()) {
    Response::forbidden('La direction nationale est consultable au niveau national uniquement.');
}

try {
    $pdo = Database::getInstance();
    $enCours = '(ap.date_fin IS NULL OR ap.date_fin >= CURDATE())';

    $structures = $pdo->query(
        "SELECT s.id, s.nom, s.code, t.nom AS type, s.est_active,
                (SELECT COUNT(*) FROM affectations_politiques ap
                  WHERE ap.structure_id = s.id AND ap.deleted_at IS NULL AND $enCours) AS membres
         FROM structures_parti s
         LEFT JOIN types_structures t ON t.id = s.type_structure_id
         WHERE s.deleted_at IS NULL AND s.province_id IS NULL
         ORDER BY t.niveau_hierarchique, s.nom"
    )->fetchAll();

    $composition = affectations_lister($pdo, "s.province_id IS NULL AND s.deleted_at IS NULL AND $enCours", []);

    // Postes nationaux à titulaire unique sans titulaire
    $vacants = $pdo->query(
        "SELECT f.id, f.code, f.nom FROM fonctions_politiques f
         WHERE f.niveau = 'national'
           AND NOT EXISTS (SELECT 1 FROM affectations_politiques ap
                           INNER JOIN structures_parti s ON s.id = ap.structure_id AND s.deleted_at IS NULL AND s.province_id IS NULL
                           WHERE ap.fonction_id = f.id AND ap.deleted_at IS NULL AND $enCours)
         ORDER BY f.rang"
    )->fetchAll();
    $vacants = array_values(array_filter($vacants, fn ($f) => fonction_titulaire_unique($f['code'], $f['nom'])));

    // Bureaux provinciaux : fédération et postes clés par province
    $bureaux = [];
    foreach ($pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom') as $p) {
        $bureaux[(int) $p['id']] = ['id' => (int) $p['id'], 'province' => $p['nom'], 'structures' => 0,
                                    'membres' => 0, 'postes' => []];
    }
    foreach ($pdo->query('SELECT province_id, COUNT(*) AS nb FROM structures_parti
                          WHERE deleted_at IS NULL AND province_id IS NOT NULL GROUP BY province_id') as $l) {
        if (isset($bureaux[(int) $l['province_id']])) {
            $bureaux[(int) $l['province_id']]['structures'] = (int) $l['nb'];
        }
    }
    foreach ($pdo->query('SELECT province_id, COUNT(*) AS nb FROM membres
                          WHERE deleted_at IS NULL AND province_id IS NOT NULL GROUP BY province_id') as $l) {
        if (isset($bureaux[(int) $l['province_id']])) {
            $bureaux[(int) $l['province_id']]['membres'] = (int) $l['nb'];
        }
    }
    $postesCles = $pdo->query(
        "SELECT id, code, nom FROM fonctions_politiques
         WHERE niveau = 'provincial' ORDER BY rang"
    )->fetchAll();
    $postesCles = array_values(array_filter($postesCles, fn ($f) => fonction_titulaire_unique($f['code'], $f['nom'])));
    $titulaires = [];
    foreach ($pdo->query(
        "SELECT s.province_id, ap.fonction_id, ap.membre_id,
                TRIM(CONCAT(m.nom, ' ', COALESCE(m.prenom, ''))) AS membre
         FROM affectations_politiques ap
         INNER JOIN structures_parti s ON s.id = ap.structure_id AND s.deleted_at IS NULL AND s.province_id IS NOT NULL
         INNER JOIN membres m ON m.id = ap.membre_id AND m.deleted_at IS NULL
         INNER JOIN fonctions_politiques f ON f.id = ap.fonction_id AND f.niveau = 'provincial'
         WHERE ap.deleted_at IS NULL AND $enCours"
    ) as $t) {
        $titulaires[(int) $t['province_id']][(int) $t['fonction_id']] = ['membre_id' => (int) $t['membre_id'], 'membre' => $t['membre']];
    }
    foreach ($bureaux as $id => &$b) {
        foreach ($postesCles as $f) {
            $b['postes'][] = ['fonction' => $f['nom'], 'titulaire' => $titulaires[$id][(int) $f['id']] ?? null];
        }
        $b['complet'] = count(array_filter($b['postes'], fn ($x) => $x['titulaire'] === null)) === 0;
    }
    unset($b);

    $historique = affectations_lister($pdo, "s.province_id IS NULL AND ap.date_fin IS NOT NULL AND ap.date_fin < CURDATE()", []);

    Response::success('Direction nationale chargée', [
        'structures' => $structures,
        'composition' => $composition,
        'vacants' => $vacants,
        'postes_cles_provinciaux' => array_column($postesCles, 'nom'),
        'bureaux' => array_values($bureaux),
        'historique' => array_slice($historique, 0, 15),
        'peut_gerer' => Auth::peut('membres.modifier'),
    ]);
} catch (Throwable $e) {
    error_log('[API provinces/direction] ' . $e->getMessage());
    Response::serverError('Impossible de charger la direction nationale.');
}
