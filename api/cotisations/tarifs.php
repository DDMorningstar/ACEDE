<?php
/**
 * ACEDE — API : tarifs de cotisation par catégorie de membre
 * GET  : liste (cotisations.voir)
 * POST : { tarifs: [{categorie, montant, devise, periodicite}] } — national (cotisations.tarifs)
 */
require __DIR__ . '/_entete.php';

$pdo = Database::getInstance();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Csrf::validerRequete();
    requirePermission('cotisations.tarifs');
    if (!Auth::estNational()) {
        Response::forbidden('Les montants sont fixés par l\'administration nationale.');
    }
    $tarifs = lire_json_requete()['tarifs'] ?? [];
    if (!is_array($tarifs) || !$tarifs) {
        Response::error('Aucun tarif reçu.');
    }
    $categories = categories_membre();
    $periodicites = cotisation_periodicites();
    $avant = $pdo->query('SELECT categorie, montant, devise, periodicite FROM cotisation_tarifs')->fetchAll();
    $stmt = $pdo->prepare(
        'INSERT INTO cotisation_tarifs (categorie, montant, devise, periodicite, updated_by) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE montant = VALUES(montant), devise = VALUES(devise),
                                 periodicite = VALUES(periodicite), updated_by = VALUES(updated_by)'
    );
    foreach ($tarifs as $t) {
        $categorie = (string) ($t['categorie'] ?? '');
        $montant = round((float) ($t['montant'] ?? -1), 2);
        $devise = strtoupper((string) ($t['devise'] ?? ''));
        $periodicite = (string) ($t['periodicite'] ?? '');
        if (!isset($categories[$categorie]) || $montant < 0 || $montant > 100000000
            || !in_array($devise, cotisation_devises(), true) || !isset($periodicites[$periodicite])) {
            Response::validation(['tarifs' => 'Tarif invalide pour « ' . ($categories[$categorie] ?? $categorie) . ' ».']);
        }
        $stmt->execute([$categorie, $montant, $devise, $periodicite, Auth::id()]);
    }
    Audit::log('cotisations', 'tarifs', 'cotisation_tarifs', null, $avant, $tarifs);
    Response::success('Montants des cotisations enregistrés.');
}

requirePermission('cotisations.voir');
try {
    $lignes = [];
    $existants = [];
    foreach ($pdo->query('SELECT * FROM cotisation_tarifs')->fetchAll() as $t) {
        $existants[$t['categorie']] = $t;
    }
    foreach (categories_membre() as $code => $libelle) {
        $t = $existants[$code] ?? ['montant' => 0, 'devise' => 'CDF', 'periodicite' => 'annuelle', 'updated_at' => null];
        $lignes[] = [
            'categorie' => $code, 'libelle' => $libelle, 'montant' => (float) $t['montant'],
            'devise' => $t['devise'], 'periodicite' => $t['periodicite'],
            'du_annuel' => (float) $t['montant'] * cotisation_periodicites()[$t['periodicite']],
            'updated_at' => $t['updated_at'],
        ];
    }
    Response::success('Tarifs', $lignes, ['modifiable' => Auth::peut('cotisations.tarifs') && Auth::estNational()]);
} catch (Throwable $e) {
    error_log('[API cotisations/tarifs] ' . $e->getMessage());
    Response::serverError('Tarifs indisponibles.');
}
