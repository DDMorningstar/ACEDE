<?php
/**
 * ACEDE — API : journal des cotisations encaissées
 * GET ?annee=&q=&province_id=&membre_id=&page=&annulees=1
 */
require __DIR__ . '/_entete.php';
requirePermission('cotisations.voir');

try {
    $pdo = Database::getInstance();
    $pg = pagination_params(25, 100);
    [$conditions, $params] = cotisation_portee();
    if (!empty($_GET['annee'])) {
        $conditions[] = 'c.annee = :annee';
        $params[':annee'] = cotisation_annee($_GET['annee']);
    }
    if (!empty($_GET['membre_id'])) {
        $conditions[] = 'c.membre_id = :membre_id';
        $params[':membre_id'] = (int) $_GET['membre_id'];
    }
    if (empty($_GET['annulees'])) {
        $conditions[] = 'c.annule_le IS NULL';
    }
    $q = nettoyer((string) ($_GET['q'] ?? ''));
    if ($q !== '') {
        $conditions[] = '(m.nom LIKE :q1 OR m.postnom LIKE :q2 OR m.prenom LIKE :q3 OR m.numero_national LIKE :q4 OR c.numero_recu LIKE :q5)';
        foreach ([':q1', ':q2', ':q3', ':q4', ':q5'] as $k) {
            $params[$k] = '%' . $q . '%';
        }
    }
    $where = implode(' AND ', $conditions);
    $from = "FROM cotisations c
             INNER JOIN membres m ON m.id = c.membre_id
             LEFT JOIN provinces p ON p.id = c.province_id
             LEFT JOIN utilisateurs u ON u.id = c.created_by
             WHERE $where";

    $stmt = $pdo->prepare("SELECT COUNT(*) $from");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT c.id, c.numero_recu, c.membre_id, c.annee, c.mois, c.montant, c.devise, c.mode, c.reference,
                DATE_FORMAT(c.date_paiement, '%d/%m/%Y') AS date_paiement, c.observation,
                c.annule_le, c.motif_annulation, u.username AS encaisse_par,
                m.numero_national, m.nom, m.postnom, m.prenom, p.nom AS province
         $from ORDER BY c.date_paiement DESC, c.id DESC LIMIT :limite OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limite', $pg['par_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pg['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $lignes = $stmt->fetchAll();
    $modes = cotisation_modes();
    foreach ($lignes as &$l) {
        $l['mode_libelle'] = $modes[$l['mode']] ?? $l['mode'];
    }
    unset($l);
    Response::success('Paiements', $lignes, [
        'page' => $pg['page'], 'pages' => (int) ceil($total / $pg['par_page']), 'total' => $total,
        'peut_encaisser' => Auth::peut('cotisations.encaisser'),
    ]);
} catch (Throwable $e) {
    error_log('[API cotisations/paiements] ' . $e->getMessage());
    Response::serverError('Journal des cotisations indisponible.');
}
