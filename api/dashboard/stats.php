<?php
/**
 * ACEDE — API : statistiques du tableau de bord
 * GET /api/dashboard/stats.php
 *
 * Le contenu est adapté au rôle, avec filtrage appliqué CÔTÉ SERVEUR
 * à partir de la session (jamais d'un paramètre client) :
 *   - portée nationale (Président-fondateur, SG) : toutes les données
 *   - admin provincial : données de sa province uniquement
 *   - OPS provincial   : uniquement les dossiers qu'il a lui-même créés
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.voir');

try {
    $pdo = Database::getInstance();

    // ------------------------------------------------------------------
    // Construction des filtres de portée (depuis la SESSION uniquement)
    // ------------------------------------------------------------------
    $provinceId = provinceAutorisee();          // null = national
    $estOps     = Auth::aRole('ops_provincial'); // OPS : limité à ses propres saisies

    $filtreMembres  = '';  // s'applique aux requêtes sur membres m
    $filtreAdhesions = ''; // s'applique aux requêtes sur adhesions a
    $params = [];

    if ($provinceId !== null) {
        $filtreMembres   .= ' AND m.province_id = :province_id';
        $filtreAdhesions .= ' AND a.province_id = :province_id';
        $params[':province_id'] = $provinceId;
    }
    // Comptes de niveau 3 ou 4 : membres enregistrés dans leur entité
    [$filtreEntiteM, $paramsEntiteM] = filtre_entite_membres('m', ':entite_m');
    if ($filtreEntiteM !== '') {
        [$filtreEntiteA, $paramsEntiteA] = filtre_entite_membres('me', ':entite_a');
        $filtreMembres   .= $filtreEntiteM;
        $filtreAdhesions .= ' AND a.membre_id IN (SELECT me.id FROM membres me WHERE 1 = 1' . $filtreEntiteA . ')';
        $params += $paramsEntiteM + $paramsEntiteA;
    }
    if ($estOps) {
        $filtreMembres   .= ' AND m.created_by = :ops_id';
        $filtreAdhesions .= ' AND a.created_by = :ops_id';
        $params[':ops_id'] = Auth::id();
    }

    /**
     * Petite fonction locale : exécute un COUNT avec les filtres de portée.
     */
    $compter = function (string $sql) use ($pdo, $params): int {
        $stmt = $pdo->prepare($sql);
        // Ne lier que les paramètres réellement présents dans la requête
        foreach ($params as $cle => $valeur) {
            if (strpos($sql, $cle) !== false) {
                $stmt->bindValue($cle, $valeur, PDO::PARAM_INT);
            }
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    };

    // ------------------------------------------------------------------
    // 1. Cartes statistiques
    // ------------------------------------------------------------------
    $cartesStats = [
        'total_membres' => $compter(
            "SELECT COUNT(*) FROM membres m WHERE m.deleted_at IS NULL $filtreMembres"
        ),
        'membres_actifs' => $compter(
            "SELECT COUNT(*) FROM membres m WHERE m.deleted_at IS NULL AND m.statut = 'actif' $filtreMembres"
        ),
        'adhesions_jour' => $compter(
            "SELECT COUNT(*) FROM adhesions a WHERE a.deleted_at IS NULL AND DATE(a.created_at) = CURDATE() $filtreAdhesions"
        ),
        'adhesions_mois' => $compter(
            "SELECT COUNT(*) FROM adhesions a WHERE a.deleted_at IS NULL
             AND YEAR(a.created_at) = YEAR(CURDATE()) AND MONTH(a.created_at) = MONTH(CURDATE()) $filtreAdhesions"
        ),
        'dossiers_attente' => $compter(
            "SELECT COUNT(*) FROM adhesions a
             INNER JOIN statuts_adhesion s ON s.id = a.statut_id
             WHERE a.deleted_at IS NULL
             AND s.code IN ('soumis','en_verification','corrige','valide_provincial','attente_validation_nationale')
             $filtreAdhesions"
        ),
        'dossiers_rejetes' => $compter(
            "SELECT COUNT(*) FROM adhesions a
             INNER JOIN statuts_adhesion s ON s.id = a.statut_id
             WHERE a.deleted_at IS NULL AND s.code = 'rejete' $filtreAdhesions"
        ),
        'cartes_a_imprimer' => $compter(
            "SELECT COUNT(*) FROM cartes_membres c
             INNER JOIN membres m ON m.id = c.membre_id
             WHERE c.deleted_at IS NULL AND c.statut = 'generee' $filtreMembres"
        ),
        'cartes_delivrees' => $compter(
            "SELECT COUNT(*) FROM cartes_membres c
             INNER JOIN membres m ON m.id = c.membre_id
             WHERE c.deleted_at IS NULL AND c.statut = 'delivree' $filtreMembres"
        ),
    ];

    // ------------------------------------------------------------------
    // 2. Évolution mensuelle des adhésions (12 derniers mois)
    // ------------------------------------------------------------------
    $sql = "SELECT DATE_FORMAT(a.created_at, '%Y-%m') AS mois, COUNT(*) AS total
            FROM adhesions a
            WHERE a.deleted_at IS NULL
              AND a.created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 11 MONTH)
              $filtreAdhesions
            GROUP BY mois ORDER BY mois";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $cle => $valeur) {
        if (strpos($sql, $cle) !== false) {
            $stmt->bindValue($cle, $valeur, PDO::PARAM_INT);
        }
    }
    $stmt->execute();
    $parMoisBrut = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // Compléter les 12 mois (y compris ceux sans adhésion) avec libellés FR
    $moisFr = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
    $evolution = ['labels' => [], 'valeurs' => []];
    for ($i = 11; $i >= 0; $i--) {
        $ts = strtotime(date('Y-m-01') . " -$i months");
        $cle = date('Y-m', $ts);
        $evolution['labels'][] = $moisFr[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
        $evolution['valeurs'][] = (int) ($parMoisBrut[$cle] ?? 0);
    }

    // ------------------------------------------------------------------
    // 3. Membres par province (top 10) — pertinent surtout au national
    // ------------------------------------------------------------------
    $sql = "SELECT p.nom, COUNT(m.id) AS total
            FROM membres m
            INNER JOIN provinces p ON p.id = m.province_id
            WHERE m.deleted_at IS NULL $filtreMembres
            GROUP BY p.id, p.nom
            ORDER BY total DESC, p.nom ASC
            LIMIT 10";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $cle => $valeur) {
        if (strpos($sql, $cle) !== false) {
            $stmt->bindValue($cle, $valeur, PDO::PARAM_INT);
        }
    }
    $stmt->execute();
    $parProvince = ['labels' => [], 'valeurs' => []];
    foreach ($stmt->fetchAll() as $ligne) {
        $parProvince['labels'][] = $ligne['nom'];
        $parProvince['valeurs'][] = (int) $ligne['total'];
    }

    // ------------------------------------------------------------------
    // 4. Répartition par sexe
    // ------------------------------------------------------------------
    $sql = "SELECT m.sexe, COUNT(*) AS total FROM membres m
            WHERE m.deleted_at IS NULL $filtreMembres GROUP BY m.sexe";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $cle => $valeur) {
        if (strpos($sql, $cle) !== false) {
            $stmt->bindValue($cle, $valeur, PDO::PARAM_INT);
        }
    }
    $stmt->execute();
    $parSexe = ['hommes' => 0, 'femmes' => 0];
    foreach ($stmt->fetchAll() as $ligne) {
        if ($ligne['sexe'] === 'M') {
            $parSexe['hommes'] = (int) $ligne['total'];
        } elseif ($ligne['sexe'] === 'F') {
            $parSexe['femmes'] = (int) $ligne['total'];
        }
    }

    // ------------------------------------------------------------------
    // 5. Dix dernières adhésions
    // ------------------------------------------------------------------
    $sql = "SELECT a.numero_dossier,
                   m.nom, m.postnom, m.prenom, m.sexe,
                   p.nom AS province,
                   s.libelle AS statut, s.couleur AS statut_couleur,
                   DATE_FORMAT(a.created_at, '%d/%m/%Y %H:%i') AS date_creation
            FROM adhesions a
            INNER JOIN membres m ON m.id = a.membre_id
            INNER JOIN provinces p ON p.id = a.province_id
            INNER JOIN statuts_adhesion s ON s.id = a.statut_id
            WHERE a.deleted_at IS NULL $filtreAdhesions
            ORDER BY a.created_at DESC
            LIMIT 10";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $cle => $valeur) {
        if (strpos($sql, $cle) !== false) {
            $stmt->bindValue($cle, $valeur, PDO::PARAM_INT);
        }
    }
    $stmt->execute();
    $dernieresAdhesions = $stmt->fetchAll();

    // ------------------------------------------------------------------
    // Réponse
    // ------------------------------------------------------------------
    Response::success('Statistiques chargées', [
        'cartes'              => $cartesStats,
        'evolution_mensuelle' => $evolution,
        'par_province'        => $parProvince,
        'par_sexe'            => $parSexe,
        'dernieres_adhesions' => $dernieresAdhesions,
        'portee'              => [
            'nationale' => Auth::estNational(),
            'province'  => Auth::utilisateur()['province_nom'],
            'ops'       => $estOps,
        ],
    ]);
} catch (Throwable $e) {
    error_log('[API dashboard/stats] ' . $e->getMessage());
    Response::serverError('Impossible de charger les statistiques.');
}
