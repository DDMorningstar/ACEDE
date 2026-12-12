<?php
/**
 * ACEDE — API : situation complète d'une province
 * GET /api/provinces/detail.php?id=N
 *
 * National : toute province. Provincial : uniquement sa propre province
 * (l'identifiant demandé est ignoré au profit de celui de la session).
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/analyse_provinces.php';

requirePermission('rapports.voir');

if (Auth::entite() !== null) {
    Response::forbidden('La situation de la province est réservée aux comptes nationaux et provinciaux.');
}
$provinceSession = provinceAutorisee();
$id = $provinceSession ?? (int) ($_GET['id'] ?? 0);
if ($provinceSession !== null && isset($_GET['id']) && (int) $_GET['id'] !== $provinceSession) {
    Response::forbidden('Vous ne pouvez consulter que votre province.');
}
if ($id <= 0) {
    Response::error('Province non précisée.');
}

try {
    $pdo = Database::getInstance();

    $indicateurs = analyse_indicateurs_provinces($pdo, $id);
    if (!isset($indicateurs[$id])) {
        Response::notFound('Province introuvable.');
    }
    $kpi = $indicateurs[$id];

    $lignes = function (string $sql, array $params = []) use ($pdo): array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    };

    // Délai moyen de validation nationale (jours)
    $delai = $lignes(
        'SELECT ROUND(AVG(DATEDIFF(a.valide_national_le, COALESCE(a.soumis_le, a.created_at))), 1) AS jours
         FROM adhesions a
         WHERE a.deleted_at IS NULL AND a.province_id = :p AND a.valide_national_le IS NOT NULL',
        [':p' => $id]
    );
    $kpi['delai_validation_jours'] = $delai[0]['jours'] !== null ? (float) $delai[0]['jours'] : null;

    // Évolution des adhésions sur 12 mois
    $parMois = [];
    foreach ($lignes(
        "SELECT DATE_FORMAT(a.created_at, '%Y-%m') AS mois, COUNT(*) AS nb
         FROM adhesions a
         WHERE a.deleted_at IS NULL AND a.province_id = :p
           AND a.created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 11 MONTH)
         GROUP BY mois",
        [':p' => $id]
    ) as $l) {
        $parMois[$l['mois']] = (int) $l['nb'];
    }
    $moisFr = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $evolution = ['labels' => [], 'valeurs' => []];
    for ($i = 11; $i >= 0; $i--) {
        $t = strtotime(date('Y-m-01') . " -$i month");
        $evolution['labels'][] = $moisFr[(int) date('n', $t) - 1] . ' ' . date('y', $t);
        $evolution['valeurs'][] = $parMois[date('Y-m', $t)] ?? 0;
    }

    // Circuit des dossiers (par statut)
    $pipeline = $lignes(
        'SELECT s.code, s.libelle, s.couleur, COUNT(a.id) AS nb
         FROM statuts_adhesion s
         LEFT JOIN adhesions a ON a.statut_id = s.id AND a.deleted_at IS NULL AND a.province_id = :p
         GROUP BY s.id, s.code, s.libelle, s.couleur, s.ordre_affichage
         ORDER BY s.ordre_affichage'
    , [':p' => $id]);

    // Profil des membres
    $tranches = $lignes(
        "SELECT CASE
                  WHEN m.date_naissance IS NULL THEN 'Non renseigné'
                  WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 25 THEN '18-24 ans'
                  WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 35 THEN '25-34 ans'
                  WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 45 THEN '35-44 ans'
                  WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 60 THEN '45-59 ans'
                  ELSE '60 ans et +' END AS tranche,
                COUNT(*) AS nb
         FROM membres m WHERE m.deleted_at IS NULL AND m.province_id = :p
         GROUP BY tranche",
        [':p' => $id]
    );
    $ordreTranches = ['18-24 ans', '25-34 ans', '35-44 ans', '45-59 ans', '60 ans et +', 'Non renseigné'];
    usort($tranches, fn ($x, $y) => array_search($x['tranche'], $ordreTranches, true) <=> array_search($y['tranche'], $ordreTranches, true));
    $categories = [];
    try {
        foreach ($lignes(
            'SELECT m.categorie, COUNT(*) AS nb FROM membres m
             WHERE m.deleted_at IS NULL AND m.province_id = :p GROUP BY m.categorie',
            [':p' => $id]
        ) as $l) {
            $categories[] = ['libelle' => libelle_categorie_membre($l['categorie']), 'nb' => (int) $l['nb']];
        }
    } catch (Throwable $e) {
        $categories = [];
    }
    $statutsMembres = $lignes(
        'SELECT m.statut, COUNT(*) AS nb FROM membres m
         WHERE m.deleted_at IS NULL AND m.province_id = :p GROUP BY m.statut ORDER BY nb DESC',
        [':p' => $id]
    );

    // Implantation : communes de résidence
    $communes = $lignes(
        "SELECT COALESCE(c.nom, v.nom, 'Non renseignée') AS lieu, COUNT(DISTINCT ma.membre_id) AS nb
         FROM membres m
         INNER JOIN membre_adresses ma ON ma.membre_id = m.id AND ma.deleted_at IS NULL AND ma.est_principale = 1
         LEFT JOIN communes c ON c.id = ma.commune_id
         LEFT JOIN villes v ON v.id = ma.ville_id
         WHERE m.deleted_at IS NULL AND m.province_id = :p
         GROUP BY lieu ORDER BY nb DESC LIMIT 12",
        [':p' => $id]
    );

    // Origines des membres enregistrés ici, et originaires d'ici enregistrés ailleurs
    $origines = $lignes(
        "SELECT COALESCE(po.nom, 'Non renseignée') AS province, COUNT(*) AS nb
         FROM membres m
         LEFT JOIN membre_origines mo ON mo.membre_id = m.id
         LEFT JOIN provinces po ON po.id = mo.province_id
         WHERE m.deleted_at IS NULL AND m.province_id = :p
         GROUP BY province ORDER BY MIN(mo.province_id IS NULL), nb DESC LIMIT 12",
        [':p' => $id]
    );
    $diaspora = $lignes(
        'SELECT pe.nom AS province, COUNT(*) AS nb
         FROM membre_origines mo
         INNER JOIN membres m ON m.id = mo.membre_id AND m.deleted_at IS NULL
         INNER JOIN provinces pe ON pe.id = m.province_id
         WHERE mo.province_id = :p1 AND m.province_id <> :p2
         GROUP BY pe.nom ORDER BY nb DESC LIMIT 12',
        [':p1' => $id, ':p2' => $id]
    );

    // Structures de la province et leurs membres affectés
    $structures = $lignes(
        'SELECT s.id, s.nom, s.code, t.nom AS type, s.est_active,
                (SELECT COUNT(*) FROM affectations_politiques ap
                  WHERE ap.structure_id = s.id AND ap.deleted_at IS NULL
                    AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())) AS affectes
         FROM structures_parti s
         LEFT JOIN types_structures t ON t.id = s.type_structure_id
         WHERE s.deleted_at IS NULL AND s.province_id = :p
         ORDER BY s.nom',
        [':p' => $id]
    );

    // Agents de la province et leur activité
    $agents = $lignes(
        "SELECT u.id, u.username, TRIM(CONCAT(u.nom, ' ', COALESCE(u.prenom, ''))) AS nom,
                u.actif, u.est_bloque,
                DATE_FORMAT(u.derniere_connexion_le, '%d/%m/%Y %H:%i') AS derniere_connexion,
                (SELECT GROUP_CONCAT(r.nom SEPARATOR ', ') FROM utilisateur_roles ur
                  INNER JOIN roles r ON r.id = ur.role_id WHERE ur.utilisateur_id = u.id) AS roles,
                (SELECT COUNT(*) FROM adhesions a WHERE a.created_by = u.id AND a.deleted_at IS NULL) AS dossiers_saisis,
                (SELECT COUNT(*) FROM adhesions a WHERE a.created_by = u.id AND a.deleted_at IS NULL
                   AND a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS dossiers_30j
         FROM utilisateurs u
         WHERE u.deleted_at IS NULL AND u.province_id = :p
         ORDER BY dossiers_30j DESC, dossiers_saisis DESC",
        [':p' => $id]
    );

    // Dossiers en attente depuis plus de N jours
    $codesAttente = analyse_liste_sql(ANALYSE_STATUTS_ATTENTE);
    $retards = $lignes(
        "SELECT a.id, a.numero_dossier, a.membre_id, s.libelle AS statut, s.couleur,
                TRIM(CONCAT(m.nom, ' ', COALESCE(m.postnom, ''), ' ', COALESCE(m.prenom, ''))) AS membre,
                DATEDIFF(NOW(), COALESCE(a.soumis_le, a.created_at)) AS jours
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         INNER JOIN membres m ON m.id = a.membre_id
         WHERE a.deleted_at IS NULL AND a.province_id = :p AND s.code IN ($codesAttente)
           AND COALESCE(a.soumis_le, a.created_at) < DATE_SUB(NOW(), INTERVAL " . ANALYSE_SEUIL_RETARD_JOURS . " DAY)
         ORDER BY jours DESC LIMIT 15",
        [':p' => $id]
    );

    // Dernières adhésions
    $dernieres = $lignes(
        "SELECT a.numero_dossier, a.membre_id, s.libelle AS statut, s.couleur,
                TRIM(CONCAT(m.nom, ' ', COALESCE(m.postnom, ''), ' ', COALESCE(m.prenom, ''))) AS membre,
                DATE_FORMAT(a.created_at, '%d/%m/%Y') AS date
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         INNER JOIN membres m ON m.id = a.membre_id
         WHERE a.deleted_at IS NULL AND a.province_id = :p
         ORDER BY a.created_at DESC LIMIT 8",
        [':p' => $id]
    );

    // Rang national (comptes nationaux uniquement)
    $rang = null;
    if (Auth::estNational()) {
        $classement = analyse_indicateurs_provinces($pdo);
        usort($classement, fn ($x, $y) => $y['membres'] <=> $x['membres']);
        foreach ($classement as $i => $p) {
            if ($p['id'] === $id) {
                $rang = ['position' => $i + 1, 'sur' => count($classement),
                         'part_nationale' => array_sum(array_column($classement, 'membres')) > 0
                            ? round(100 * $kpi['membres'] / array_sum(array_column($classement, 'membres')), 1) : 0];
                break;
            }
        }
    }

    Response::success('Situation de la province chargée', [
        'province' => ['id' => $id, 'nom' => $kpi['nom']],
        'kpi' => $kpi,
        'rang' => $rang,
        'evolution' => $evolution,
        'pipeline' => $pipeline,
        'profil' => [
            'sexe' => ['hommes' => $kpi['hommes'], 'femmes' => $kpi['femmes']],
            'tranches' => $tranches,
            'categories' => $categories,
            'statuts' => $statutsMembres,
        ],
        'communes' => $communes,
        'origines' => $origines,
        'diaspora' => $diaspora,
        'structures' => $structures,
        'agents' => $agents,
        'retards' => $retards,
        'dernieres' => $dernieres,
        'seuil_retard_jours' => ANALYSE_SEUIL_RETARD_JOURS,
        'genere_le' => date('d/m/Y H:i'),
    ]);
} catch (Throwable $e) {
    error_log('[API provinces/detail] ' . $e->getMessage());
    Response::serverError('Impossible de charger la situation de la province.');
}
