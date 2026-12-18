<?php
/**
 * ACEDE — API : import du référentiel géographique RDC (groupements,
 * quartiers, villages) par province.
 *
 * GET  /api/territoire/importer_referentiel.php            → état par province
 * POST /api/territoire/importer_referentiel.php
 *   { fichier: "tshopo.json.gz", mode: "apercu" | "importer" }
 *
 * « apercu » exécute tout l'import dans une transaction puis l'annule : les
 * chiffres renvoyés sont exactement ceux qu'un import réel produirait.
 * Réservé aux comptes nationaux ayant territoire.gerer.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('territoire.gerer');
if (!Auth::estNational()) {
    Response::forbidden('Import réservé à l\'administration nationale.');
}

$dossier = ROOT_PATH . '/database/referentiel';
$index = json_decode((string) @file_get_contents($dossier . '/index.json'), true);
if (!is_array($index) || empty($index['provinces'])) {
    Response::serverError('Paquet du référentiel introuvable sur le serveur.');
}
$parFichier = [];
foreach ($index['provinces'] as $p) {
    $parFichier[$p['fichier']] = $p;
}

$pdo = Database::getInstance();

// ---------------------------------------------------------------------------
// État : provinces du paquet, dernier import, effectifs en base
// ---------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    try {
        $derniers = [];
        $stmt = $pdo->query(
            'SELECT r.fichier, r.importe_le, r.statistiques, u.username
               FROM referentiel_imports r
               LEFT JOIN utilisateurs u ON u.id = r.importe_par
              WHERE r.id IN (SELECT MAX(id) FROM referentiel_imports GROUP BY fichier)'
        );
        foreach ($stmt->fetchAll() as $r) {
            $derniers[$r['fichier']] = [
                'le'    => $r['importe_le'],
                'par'   => $r['username'],
                'stats' => json_decode((string) $r['statistiques'], true),
            ];
        }
        $totaux = $pdo->query(
            'SELECT (SELECT COUNT(*) FROM groupements WHERE deleted_at IS NULL) AS groupements,
                    (SELECT COUNT(*) FROM quartiers WHERE deleted_at IS NULL) AS quartiers,
                    (SELECT COUNT(*) FROM villages WHERE deleted_at IS NULL) AS villages,
                    (SELECT COUNT(*) FROM villages WHERE latitude IS NOT NULL) AS villages_gps'
        )->fetch();
        $lignes = [];
        foreach ($index['provinces'] as $p) {
            $p['dernier_import'] = $derniers[$p['fichier']] ?? null;
            $lignes[] = $p;
        }
        Response::success('État du référentiel', [
            'source'    => $index['source'] ?? '',
            'provinces' => $lignes,
            'totaux'    => $totaux,
        ]);
    } catch (Throwable $e) {
        error_log('[REFERENTIEL] ' . $e->getMessage());
        Response::serverError('Lecture de l\'état impossible (migration appliquée ?).');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$donnees = lire_json_requete();
$fichier = (string) ($donnees['fichier'] ?? '');
$mode = (string) ($donnees['mode'] ?? 'apercu');
if (!isset($parFichier[$fichier]) || !in_array($mode, ['apercu', 'importer'], true)) {
    Response::error('Province ou mode inconnu.');
}

$paquet = json_decode((string) @gzdecode((string) @file_get_contents($dossier . '/' . basename($fichier))), true);
if (!is_array($paquet) || empty($paquet['entites'])) {
    Response::serverError('Fichier de province illisible.');
}

@set_time_limit(300);

$stats = [
    'entites_trouvees' => 0, 'entites_introuvables' => [],
    'groupements_crees' => 0, 'groupements_existants' => 0,
    'quartiers_crees' => 0, 'quartiers_existants' => 0,
    'villages_crees' => 0, 'villages_existants' => 0,
];

try {
    $stmt = $pdo->prepare('SELECT id FROM provinces WHERE nom = ? LIMIT 1');
    $stmt->execute([$paquet['province']]);
    $provinceId = (int) $stmt->fetchColumn();
    if (!$provinceId) {
        Response::error('Province « ' . $paquet['province'] . ' » introuvable dans ACEDE.');
    }

    $utilisateur = Auth::id();
    $rqTerritoire = $pdo->prepare('SELECT id FROM territoires WHERE province_id = ? AND nom = ? AND deleted_at IS NULL LIMIT 1');
    $rqCommune = $pdo->prepare('SELECT id FROM communes WHERE province_id = ? AND nom = ? AND deleted_at IS NULL LIMIT 1');
    $rqSecteur = $pdo->prepare('SELECT id FROM secteurs WHERE territoire_id = ? AND nom = ? AND deleted_at IS NULL LIMIT 1');
    $rqChefferie = $pdo->prepare('SELECT id FROM chefferies WHERE territoire_id = ? AND nom = ? AND deleted_at IS NULL LIMIT 1');

    $compter = $pdo->prepare('SELECT COUNT(*) FROM villages WHERE groupement_id = ?');

    $pdo->beginTransaction();

    foreach ($paquet['entites'] as $e) {
        // 1. Entité parente ACEDE (commune, secteur ou chefferie)
        $parentId = 0;
        if ($e['table'] === 'communes') {
            $rqCommune->execute([$provinceId, $e['nom']]);
            $parentId = (int) $rqCommune->fetchColumn();
        } elseif (in_array($e['table'], ['secteurs', 'chefferies'], true) && $e['parent_table'] === 'territoires') {
            $rqTerritoire->execute([$provinceId, $e['parent_nom']]);
            $territoireId = (int) $rqTerritoire->fetchColumn();
            if ($territoireId) {
                $rq = $e['table'] === 'secteurs' ? $rqSecteur : $rqChefferie;
                $rq->execute([$territoireId, $e['nom']]);
                $parentId = (int) $rq->fetchColumn();
            }
        }
        if (!$parentId) {
            $stats['entites_introuvables'][] = ($e['parent_nom'] ? $e['parent_nom'] . ' / ' : '') . $e['nom'];
            continue;
        }
        $stats['entites_trouvees']++;

        foreach ($e['enfants'] as $enfant) {
            $nom = mb_substr((string) $enfant['nom'], 0, 100);
            $code = (int) $enfant['ref'];

            // 2a. Quartier sous une commune (clé unique commune + nom)
            if ($enfant['cible'] === 'quartiers') {
                $ins = $pdo->prepare(
                    'INSERT INTO quartiers (commune_id, nom, code_source, created_by) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE code_source = COALESCE(code_source, VALUES(code_source))'
                );
                $ins->execute([$parentId, $nom, $code, $utilisateur]);
                $ins->rowCount() === 1 ? $stats['quartiers_crees']++ : $stats['quartiers_existants']++;
                continue;
            }

            // 2b. Groupement sous un secteur ou une chefferie (pas de clé unique sur le nom)
            $colonne = $e['table'] === 'secteurs' ? 'secteur_id' : 'chefferie_id';
            $rq = $pdo->prepare(
                "SELECT id FROM groupements
                  WHERE deleted_at IS NULL AND (code_source = ? OR (`$colonne` = ? AND nom = ?))
                  ORDER BY code_source = ? DESC LIMIT 1"
            );
            $rq->execute([$code, $parentId, $nom, $code]);
            $groupementId = (int) $rq->fetchColumn();
            if ($groupementId) {
                $pdo->prepare('UPDATE groupements SET code_source = COALESCE(code_source, ?) WHERE id = ?')
                    ->execute([$code, $groupementId]);
                $stats['groupements_existants']++;
            } else {
                $pdo->prepare("INSERT INTO groupements (`$colonne`, nom, code_source, created_by) VALUES (?, ?, ?, ?)")
                    ->execute([$parentId, $nom, $code, $utilisateur]);
                $groupementId = (int) $pdo->lastInsertId();
                $stats['groupements_crees']++;
            }

            // 3. Villages du groupement, par lots (clés uniques : groupement + nom, code_source)
            $compter->execute([$groupementId]);
            $avant = (int) $compter->fetchColumn();
            foreach (array_chunk($enfant['villages'] ?? [], 400) as $lot) {
                $valeurs = [];
                $params = [];
                foreach ($lot as [$codeVillage, $nomVillage, $lat, $lng]) {
                    $valeurs[] = '(?, ?, ?, ?, ?, ?)';
                    array_push($params, $groupementId, mb_substr((string) $nomVillage, 0, 100), (int) $codeVillage,
                        $lat === null ? null : (float) $lat, $lng === null ? null : (float) $lng, $utilisateur);
                }
                $ins = $pdo->prepare(
                    'INSERT INTO villages (groupement_id, nom, code_source, latitude, longitude, created_by)
                     VALUES ' . implode(',', $valeurs) . '
                     ON DUPLICATE KEY UPDATE
                       code_source = COALESCE(code_source, VALUES(code_source)),
                       latitude = COALESCE(latitude, VALUES(latitude)),
                       longitude = COALESCE(longitude, VALUES(longitude))'
                );
                $ins->execute($params);
            }
            $compter->execute([$groupementId]);
            $crees = (int) $compter->fetchColumn() - $avant;
            $stats['villages_crees'] += $crees;
            $stats['villages_existants'] += count($enfant['villages'] ?? []) - $crees;
        }
    }

    if ($mode === 'apercu') {
        $pdo->rollBack();
        Response::success('Aperçu : rien n\'a été enregistré.', ['mode' => 'apercu', 'province' => $paquet['province'], 'stats' => $stats]);
    }

    $pdo->prepare('INSERT INTO referentiel_imports (fichier, province_id, statistiques, importe_par) VALUES (?, ?, ?, ?)')
        ->execute([$fichier, $provinceId, json_encode($stats, JSON_UNESCAPED_UNICODE), $utilisateur]);
    $pdo->commit();

    Audit::log('territoire', 'import_referentiel', 'provinces', $provinceId, null, [
        'fichier' => $fichier,
        'groupements_crees' => $stats['groupements_crees'],
        'quartiers_crees' => $stats['quartiers_crees'],
        'villages_crees' => $stats['villages_crees'],
    ]);
    Response::success('Import terminé pour ' . $paquet['province'] . '.', ['mode' => 'importer', 'province' => $paquet['province'], 'stats' => $stats]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[REFERENTIEL] ' . $fichier . ' : ' . $e->getMessage());
    Response::serverError('Import interrompu, rien n\'a été enregistré : ' . $e->getMessage());
}
