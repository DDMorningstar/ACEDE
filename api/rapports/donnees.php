<?php
/**
 * ACEDE — API : données agrégées pour le module Rapports
 * GET /api/rapports/donnees.php?annee=2026
 *
 * Retourne : effectifs par province, adhésions mensuelles de l'année,
 * répartitions par statut / sexe / tranche d'âge, statistiques des cartes.
 * Portée provinciale appliquée depuis la session.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('rapports.voir');

try {
    $pdo = Database::getInstance();

    $annee = (int) ($_GET['annee'] ?? date('Y'));
    if ($annee < 2000 || $annee > 2100) {
        $annee = (int) date('Y');
    }

    if (Auth::entite() !== null) {
        Response::forbidden('Les rapports provinciaux ne sont pas accessibles aux comptes de ville, territoire ou commune.');
    }
    $provinceSession = provinceAutorisee();
    $filtreMembres = '';
    $filtreAdhesions = '';
    $params = [];
    if ($provinceSession !== null) {
        $filtreMembres = ' AND m.province_id = :province';
        $filtreAdhesions = ' AND a.province_id = :province';
        $params[':province'] = $provinceSession;
    }

    $executer = function (string $sql, array $extras = []) use ($pdo, $params) {
        $stmt = $pdo->prepare($sql);
        foreach (array_merge($params, $extras) as $cle => $valeur) {
            if (strpos($sql, $cle) !== false) {
                $stmt->bindValue($cle, $valeur);
            }
        }
        $stmt->execute();
        return $stmt->fetchAll();
    };

    // 1. Effectifs par province
    $parProvince = $executer(
        "SELECT p.nom AS province,
                COUNT(m.id) AS total,
                SUM(m.sexe = 'M') AS hommes,
                SUM(m.sexe = 'F') AS femmes,
                SUM(m.statut = 'actif') AS actifs,
                SUM(m.statut = 'en_cours') AS en_cours
         FROM provinces p
         LEFT JOIN membres m ON m.province_id = p.id AND m.deleted_at IS NULL
         WHERE p.deleted_at IS NULL" . ($provinceSession !== null ? ' AND p.id = :province' : '') . "
         GROUP BY p.id, p.nom
         HAVING total > 0 OR " . ($provinceSession !== null ? '1' : '0') . "
         ORDER BY total DESC, p.nom"
    );

    // 2. Adhésions mensuelles de l'année (créées / validées national)
    $lignes = $executer(
        "SELECT MONTH(a.created_at) AS mois, COUNT(*) AS total
         FROM adhesions a
         WHERE a.deleted_at IS NULL AND YEAR(a.created_at) = :annee $filtreAdhesions
         GROUP BY mois",
        [':annee' => $annee]
    );
    $creees = array_fill(1, 12, 0);
    foreach ($lignes as $l) {
        $creees[(int) $l['mois']] = (int) $l['total'];
    }
    $lignes = $executer(
        "SELECT MONTH(a.valide_national_le) AS mois, COUNT(*) AS total
         FROM adhesions a
         WHERE a.deleted_at IS NULL AND YEAR(a.valide_national_le) = :annee $filtreAdhesions
         GROUP BY mois",
        [':annee' => $annee]
    );
    $validees = array_fill(1, 12, 0);
    foreach ($lignes as $l) {
        $validees[(int) $l['mois']] = (int) $l['total'];
    }

    // 3. Membres par statut
    $parStatut = $executer(
        "SELECT m.statut, COUNT(*) AS total FROM membres m
         WHERE m.deleted_at IS NULL $filtreMembres GROUP BY m.statut ORDER BY total DESC"
    );

    // 4. Tranches d'âge
    $parAge = $executer(
        "SELECT CASE
                    WHEN m.date_naissance IS NULL THEN 'Non renseigné'
                    WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 26 THEN '16-25 ans'
                    WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 36 THEN '26-35 ans'
                    WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 46 THEN '36-45 ans'
                    WHEN TIMESTAMPDIFF(YEAR, m.date_naissance, CURDATE()) < 61 THEN '46-60 ans'
                    ELSE 'Plus de 60 ans'
                END AS tranche,
                COUNT(*) AS total
         FROM membres m
         WHERE m.deleted_at IS NULL $filtreMembres
         GROUP BY tranche
         ORDER BY FIELD(tranche, '16-25 ans','26-35 ans','36-45 ans','46-60 ans','Plus de 60 ans','Non renseigné')"
    );

    // 5. Cartes par statut
    $cartes = $executer(
        "SELECT c.statut, COUNT(*) AS total
         FROM cartes_membres c
         INNER JOIN membres m ON m.id = c.membre_id
         WHERE c.deleted_at IS NULL $filtreMembres
         GROUP BY c.statut"
    );

    // 6. Dossiers par statut d'adhésion
    $dossiers = $executer(
        "SELECT s.libelle, s.couleur, COUNT(*) AS total
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         WHERE a.deleted_at IS NULL $filtreAdhesions
         GROUP BY s.id, s.libelle, s.couleur
         ORDER BY s.ordre_affichage"
    );

    Response::success('Rapport chargé', [
        'annee' => $annee,
        'par_province' => $parProvince,
        'adhesions_mensuelles' => [
            'creees' => array_values($creees),
            'validees' => array_values($validees),
        ],
        'par_statut' => $parStatut,
        'par_age' => $parAge,
        'cartes' => $cartes,
        'dossiers' => $dossiers,
    ]);
} catch (Throwable $e) {
    error_log('[API rapports/donnees] ' . $e->getMessage());
    Response::serverError('Impossible de charger le rapport.');
}
