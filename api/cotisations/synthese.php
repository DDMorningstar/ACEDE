<?php
/**
 * ACEDE — API : synthèse des cotisations par province (supervision nationale)
 * GET ?annee=  — national : toutes les provinces ; sinon sa seule province.
 */
require __DIR__ . '/_entete.php';
requirePermission('cotisations.voir');

try {
    $pdo = Database::getInstance();
    $annee = cotisation_annee($_GET['annee'] ?? null);
    unset($_GET['province_id']); // la synthèse couvre toute la portée
    [$conditions, $params] = cotisation_portee();
    $conditions[] = cotisation_sql_membres_concernes();
    $where = implode(' AND ', $conditions);
    $du = cotisation_sql_du();
    $params[':annee'] = $annee;
    $stmt = $pdo->prepare(
        "SELECT x.province_id, x.province, x.devise, COUNT(*) AS membres,
                SUM(x.du > 0 AND x.paye >= x.du) AS a_jour,
                SUM(x.du > 0 AND x.paye > 0 AND x.paye < x.du) AS partiel,
                SUM(x.du > 0 AND x.paye = 0) AS impaye,
                SUM(x.du) AS du, SUM(x.paye) AS paye
         FROM (SELECT m.province_id, COALESCE(p.nom, 'Sans province') AS province,
                      COALESCE(t.devise, 'CDF') AS devise, $du AS du,
                      COALESCE((SELECT SUM(c.montant) FROM cotisations c
                                WHERE c.membre_id = m.id AND c.annee = :annee AND c.annule_le IS NULL), 0) AS paye
               FROM membres m
               LEFT JOIN provinces p ON p.id = m.province_id
               LEFT JOIN cotisation_tarifs t ON t.categorie = m.categorie
               WHERE $where) x
         GROUP BY x.province_id, x.province, x.devise
         ORDER BY x.province"
    );
    $stmt->execute($params);
    Response::success('Synthèse des cotisations', $stmt->fetchAll(), ['annee' => $annee]);
} catch (Throwable $e) {
    error_log('[API cotisations/synthese] ' . $e->getMessage());
    Response::serverError('Synthèse indisponible.');
}
