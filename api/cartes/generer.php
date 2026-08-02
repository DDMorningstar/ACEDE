<?php
/**
 * ACEDE — API : génération de cartes de membre
 * POST /api/cartes/generer.php  { membre_ids: [1, 2, ...] }
 *
 * Conditions : membre actif, numéro national attribué, aucune carte active.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('cartes.generer');

$donnees = lire_json_requete();
$membreIds = array_filter(array_map('intval', (array) ($donnees['membre_ids'] ?? [])));
if (empty($membreIds)) {
    Response::error('Aucun membre sélectionné.');
}
if (count($membreIds) > 200) {
    Response::error('Maximum 200 cartes par lot.');
}

try {
    $pdo = Database::getInstance();

    $validite = max(1, (int) param_systeme('validite_carte_annees', 5));
    $modeleId = $pdo->query(
        'SELECT id FROM modeles_cartes WHERE est_actif = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1'
    )->fetchColumn() ?: null;

    $generees = [];
    $ignores = [];

    $pdo->beginTransaction();
    foreach ($membreIds as $membreId) {
        $membre = charger_membre_autorise($pdo, $membreId);
        if (!$membre || $membre['statut'] !== 'actif' || empty($membre['numero_national'])) {
            $ignores[] = $membreId;
            continue;
        }
        // Déjà une carte active ?
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM cartes_membres
             WHERE membre_id = :id AND deleted_at IS NULL
               AND statut IN ('generee','imprimee','delivree') AND date_expiration >= CURDATE()"
        );
        $stmt->execute([':id' => $membreId]);
        if ((int) $stmt->fetchColumn() > 0) {
            $ignores[] = $membreId;
            continue;
        }

        $numeroCarte = generer_numero($pdo, 'cartes_membres', 'numero_carte', 'ACEDE-CM');
        $jeton = bin2hex(random_bytes(16));

        $stmt = $pdo->prepare(
            'INSERT INTO cartes_membres
             (membre_id, modele_id, numero_carte, jeton_qr, date_emission, date_expiration, statut, created_by)
             VALUES (:mid, :modele, :numero, :jeton, CURDATE(), DATE_ADD(CURDATE(), INTERVAL :validite YEAR),
                     \'generee\', :uid)'
        );
        $stmt->execute([
            ':mid' => $membreId,
            ':modele' => $modeleId,
            ':numero' => $numeroCarte,
            ':jeton' => $jeton,
            ':validite' => $validite,
            ':uid' => Auth::id(),
        ]);
        $generees[] = ['membre_id' => $membreId, 'carte_id' => (int) $pdo->lastInsertId(), 'numero_carte' => $numeroCarte];
    }
    $pdo->commit();

    Audit::log('cartes', 'generation', 'carte', null, null, [
        'generees' => count($generees), 'ignores' => $ignores,
    ]);

    if (empty($generees)) {
        Response::error('Aucune carte générée : les membres sélectionnés ne sont pas éligibles ou ont déjà une carte active.');
    }

    $message = count($generees) . ' carte(s) générée(s) avec succès.';
    if ($ignores) {
        $message .= ' ' . count($ignores) . ' membre(s) ignoré(s) (non éligible(s) ou carte déjà active).';
    }
    Response::success($message, ['cartes' => $generees]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API cartes/generer] ' . $e->getMessage());
    Response::serverError('Génération des cartes impossible.');
}
