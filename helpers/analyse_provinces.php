<?php
/**
 * ACEDE — Indicateurs d'analyse par province
 *
 * Fonctions partagées par /api/provinces/synthese (vue nationale) et
 * /api/provinces/detail (fiche d'une province). Chaque indicateur est
 * calculé par une requête groupée par province : la vue nationale reste
 * rapide quel que soit le nombre de provinces.
 */

/** Statuts de dossier considérés comme « en attente de traitement ». */
const ANALYSE_STATUTS_ATTENTE = ['soumis', 'en_verification', 'corrige', 'valide_provincial', 'attente_validation_nationale'];

/** Statuts de dossier encore entre les mains de l'opérateur. */
const ANALYSE_STATUTS_SAISIE = ['brouillon', 'incomplet', 'retourne_correction'];

/** Nombre de jours au-delà duquel un dossier en attente est signalé. */
const ANALYSE_SEUIL_RETARD_JOURS = 7;

function analyse_liste_sql(array $valeurs): string
{
    return implode(',', array_map(fn ($v) => "'" . preg_replace('/[^a-z_]/', '', $v) . "'", $valeurs));
}

/**
 * Indicateurs clés par province.
 * @param int|null $provinceId null = toutes les provinces
 * @return array<int, array<string, int|string|null>> indexé par id de province
 */
function analyse_indicateurs_provinces(PDO $pdo, ?int $provinceId = null): array
{
    $filtreP = $provinceId !== null ? ' AND p.id = ' . (int) $provinceId : '';
    $filtreM = $provinceId !== null ? ' AND m.province_id = ' . (int) $provinceId : '';
    $filtreA = $provinceId !== null ? ' AND a.province_id = ' . (int) $provinceId : '';
    $filtreS = $provinceId !== null ? ' AND s.province_id = ' . (int) $provinceId : '';
    $filtreU = $provinceId !== null ? ' AND u.province_id = ' . (int) $provinceId : '';
    $attente = analyse_liste_sql(ANALYSE_STATUTS_ATTENTE);
    $saisie = analyse_liste_sql(ANALYSE_STATUTS_SAISIE);
    $seuil = ANALYSE_SEUIL_RETARD_JOURS;

    $provinces = [];
    foreach ($pdo->query("SELECT p.id, p.nom FROM provinces p WHERE p.deleted_at IS NULL $filtreP ORDER BY p.nom") as $p) {
        $provinces[(int) $p['id']] = [
            'id' => (int) $p['id'], 'nom' => $p['nom'],
            'membres' => 0, 'actifs' => 0, 'suspendus' => 0, 'hommes' => 0, 'femmes' => 0,
            'nouveaux_30j' => 0, 'dossiers_attente' => 0, 'dossiers_retard' => 0, 'dossiers_saisie' => 0,
            'dossiers_rejetes' => 0, 'valides_nationaux' => 0, 'dossiers_total' => 0,
            'cartes_delivrees' => 0, 'cartes_a_remettre' => 0, 'actifs_sans_carte' => 0,
            'structures' => 0, 'agents' => 0, 'agents_actifs_30j' => 0,
            'derniere_adhesion' => null,
        ];
    }
    if (!$provinces) {
        return [];
    }

    $fusionner = function (string $sql) use ($pdo, &$provinces): void {
        foreach ($pdo->query($sql) as $ligne) {
            $id = (int) $ligne['province_id'];
            if (!isset($provinces[$id])) {
                continue;
            }
            foreach ($ligne as $cle => $valeur) {
                if ($cle !== 'province_id' && array_key_exists($cle, $provinces[$id])) {
                    $provinces[$id][$cle] = $cle === 'derniere_adhesion' ? $valeur : (int) $valeur;
                }
            }
        }
    };

    // Membres
    $fusionner(
        "SELECT m.province_id,
                COUNT(*) AS membres,
                SUM(m.statut = 'actif') AS actifs,
                SUM(m.statut = 'suspendu') AS suspendus,
                SUM(m.sexe = 'M') AS hommes,
                SUM(m.sexe = 'F') AS femmes,
                SUM(m.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS nouveaux_30j
         FROM membres m
         WHERE m.deleted_at IS NULL $filtreM
         GROUP BY m.province_id"
    );

    // Dossiers d'adhésion
    $fusionner(
        "SELECT a.province_id,
                COUNT(*) AS dossiers_total,
                SUM(s.code IN ($attente)) AS dossiers_attente,
                SUM(s.code IN ($attente) AND COALESCE(a.soumis_le, a.created_at) < DATE_SUB(NOW(), INTERVAL $seuil DAY)) AS dossiers_retard,
                SUM(s.code IN ($saisie)) AS dossiers_saisie,
                SUM(s.code = 'rejete') AS dossiers_rejetes,
                SUM(s.code = 'valide_national') AS valides_nationaux,
                MAX(a.created_at) AS derniere_adhesion
         FROM adhesions a
         INNER JOIN statuts_adhesion s ON s.id = a.statut_id
         WHERE a.deleted_at IS NULL $filtreA
         GROUP BY a.province_id"
    );

    // Cartes
    $fusionner(
        "SELECT m.province_id,
                SUM(c.statut = 'delivree') AS cartes_delivrees,
                SUM(c.statut IN ('generee','imprimee')) AS cartes_a_remettre
         FROM cartes_membres c
         INNER JOIN membres m ON m.id = c.membre_id AND m.deleted_at IS NULL
         WHERE c.deleted_at IS NULL $filtreM
         GROUP BY m.province_id"
    );
    $fusionner(
        "SELECT m.province_id, COUNT(*) AS actifs_sans_carte
         FROM membres m
         WHERE m.deleted_at IS NULL AND m.statut = 'actif' $filtreM
           AND NOT EXISTS (SELECT 1 FROM cartes_membres c WHERE c.membre_id = m.id AND c.deleted_at IS NULL
                           AND c.statut IN ('generee','imprimee','delivree'))
         GROUP BY m.province_id"
    );

    // Structures et agents
    $fusionner(
        "SELECT s.province_id, COUNT(*) AS structures
         FROM structures_parti s WHERE s.deleted_at IS NULL $filtreS GROUP BY s.province_id"
    );
    $fusionner(
        "SELECT u.province_id,
                COUNT(*) AS agents,
                SUM(u.derniere_connexion_le >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS agents_actifs_30j
         FROM utilisateurs u
         WHERE u.deleted_at IS NULL AND u.actif = 1 AND u.province_id IS NOT NULL $filtreU
         GROUP BY u.province_id"
    );

    foreach ($provinces as &$p) {
        $traites = $p['valides_nationaux'] + $p['dossiers_rejetes'];
        $p['taux_validation'] = $traites > 0 ? round(100 * $p['valides_nationaux'] / $traites) : null;
        $p['taux_carte'] = $p['actifs'] > 0 ? round(100 * $p['cartes_delivrees'] / $p['actifs']) : null;
    }
    unset($p);

    return $provinces;
}

/** Somme nationale des indicateurs numériques. */
function analyse_totaux(array $provinces): array
{
    $totaux = [];
    foreach ($provinces as $p) {
        foreach ($p as $cle => $valeur) {
            if (is_int($valeur) && $cle !== 'id') {
                $totaux[$cle] = ($totaux[$cle] ?? 0) + $valeur;
            }
        }
    }
    $traites = ($totaux['valides_nationaux'] ?? 0) + ($totaux['dossiers_rejetes'] ?? 0);
    $totaux['taux_validation'] = $traites > 0 ? round(100 * $totaux['valides_nationaux'] / $traites) : null;
    $totaux['taux_carte'] = !empty($totaux['actifs']) ? round(100 * $totaux['cartes_delivrees'] / $totaux['actifs']) : null;
    $totaux['provinces_actives'] = count(array_filter($provinces, fn ($p) => $p['membres'] > 0));
    return $totaux;
}
