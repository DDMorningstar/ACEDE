<?php
/**
 * ACEDE — API : situation de cotisation des membres pour une année
 * GET ?annee=2026&statut=a_jour|partiel|impaye|exempte&q=&province_id=&page=
 * Renvoie la liste paginée et les totaux de la portée du compte.
 */
require __DIR__ . '/_entete.php';
requirePermission('cotisations.voir');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params(25, 100);
    $annee = cotisation_annee($_GET['annee'] ?? null);
    [$conditions, $params] = cotisation_portee();
    $conditions[] = cotisation_sql_membres_concernes();

    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3 OR m.numero_national LIKE :q4)';
        foreach ([':q1', ':q2', ':q3', ':q4'] as $k) {
            $params[$k] = '%' . $q . '%';
        }
    }
    $categorie = (string) ($_GET['categorie'] ?? '');
    if ($categorie !== '' && isset(categories_membre()[$categorie])) {
        $conditions[] = 'm.categorie = :categorie';
        $params[':categorie'] = $categorie;
    }
    $where = implode(' AND ', $conditions);
    $du = cotisation_sql_du();

    // Table dérivée : dû et payé par membre pour l'année
    $base = "SELECT m.id, m.numero_national, m.nom, m.postnom, m.prenom, m.categorie, m.statut, m.photo,
                    p.nom AS province, COALESCE(t.devise, 'CDF') AS devise,
                    $du AS du,
                    COALESCE((SELECT SUM(c.montant) FROM cotisations c
                              WHERE c.membre_id = m.id AND c.annee = :annee AND c.annule_le IS NULL), 0) AS paye
             FROM membres m
             LEFT JOIN provinces p ON p.id = m.province_id
             LEFT JOIN cotisation_tarifs t ON t.categorie = m.categorie
             WHERE $where";
    $params[':annee'] = $annee;
    $statutExpr = "CASE WHEN x.du <= 0 THEN 'exempte' WHEN x.paye >= x.du THEN 'a_jour'
                        WHEN x.paye > 0 THEN 'partiel' ELSE 'impaye' END";

    // Totaux de la portée
    $stmt = $pdo->prepare(
        "SELECT $statutExpr AS statut_cotisation, COUNT(*) AS nb, SUM(x.du) AS du, SUM(x.paye) AS paye, x.devise
         FROM ($base) x GROUP BY statut_cotisation, x.devise"
    );
    $stmt->execute($params);
    $totaux = ['a_jour' => 0, 'partiel' => 0, 'impaye' => 0, 'exempte' => 0, 'montants' => []];
    foreach ($stmt->fetchAll() as $r) {
        $totaux[$r['statut_cotisation']] += (int) $r['nb'];
        $totaux['montants'][$r['devise']]['du'] = ($totaux['montants'][$r['devise']]['du'] ?? 0) + (float) $r['du'];
        $totaux['montants'][$r['devise']]['paye'] = ($totaux['montants'][$r['devise']]['paye'] ?? 0) + (float) $r['paye'];
    }

    $filtreStatut = '';
    $statut = (string) ($_GET['statut'] ?? '');
    if (in_array($statut, ['a_jour', 'partiel', 'impaye', 'exempte'], true)) {
        $filtreStatut = "WHERE $statutExpr = :statut_cot";
        $params[':statut_cot'] = $statut;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM ($base) x $filtreStatut");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT x.*, $statutExpr AS statut_cotisation, GREATEST(x.du - x.paye, 0) AS reste
         FROM ($base) x $filtreStatut
         ORDER BY x.nom, x.postnom, x.prenom
         LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $lignes = $stmt->fetchAll();
    foreach ($lignes as &$l) {
        $l['categorie_libelle'] = libelle_categorie_membre($l['categorie']);
    }
    unset($l);

    Response::success('Situation des cotisations', $lignes, [
        'page' => $pg['page'], 'pages' => (int) ceil($total / $pg['par_page']), 'total' => $total,
        'annee' => $annee, 'totaux' => $totaux,
    ]);
} catch (Throwable $e) {
    error_log('[API cotisations/situation] ' . $e->getMessage());
    Response::serverError('Situation des cotisations indisponible.');
}
