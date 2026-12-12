<?php
/**
 * ACEDE — API : actions sur une carte de membre
 * POST /api/cartes/action.php
 *   { carte_id, action: imprimer|delivrer|annuler|remplacer, ... }
 *
 *   imprimer  : generee|imprimee -> imprimee (+ journal d'impression)
 *   delivrer  : imprimee -> delivree (+ remise : recu_par_nom, piece_presentee)
 *   annuler   : generee|imprimee|delivree -> annulee (motif requis)
 *   remplacer : carte active -> remplacee + génération d'un duplicata
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$donnees = lire_json_requete();
$carteId = (int) ($donnees['carte_id'] ?? 0);
$action = (string) ($donnees['action'] ?? '');

$permissions = [
    'imprimer' => 'cartes.imprimer',
    'delivrer' => 'cartes.delivrer',
    'annuler' => 'cartes.annuler',
    'remplacer' => 'cartes.remplacer',
];
if ($carteId <= 0 || !isset($permissions[$action])) {
    Response::error('Requête invalide.');
}
requirePermission($permissions[$action]);

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare(
        'SELECT c.*, m.province_id, m.id AS membre_id
         FROM cartes_membres c
         INNER JOIN membres m ON m.id = c.membre_id
         WHERE c.id = :id AND c.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $carteId]);
    $carte = $stmt->fetch();
    if (!$carte) {
        Response::notFound('Carte introuvable.');
    }
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $carte['province_id'] !== $provinceSession) {
        Response::forbidden();
    }
    if (Auth::entite() !== null && !charger_membre_autorise($pdo, (int) $carte['membre_id'])) {
        Response::forbidden();
    }

    $pdo->beginTransaction();

    switch ($action) {
        case 'imprimer':
            if (!in_array($carte['statut'], ['generee', 'imprimee'], true)) {
                $pdo->rollBack();
                Response::error('Seule une carte générée peut être imprimée.');
            }
            $stmt = $pdo->prepare("UPDATE cartes_membres SET statut = 'imprimee' WHERE id = :id");
            $stmt->execute([':id' => $carteId]);
            $stmt = $pdo->prepare(
                'INSERT INTO impressions_cartes (carte_id, lot, nombre_copies, imprime_par)
                 VALUES (:cid, :lot, 1, :uid)'
            );
            $stmt->execute([
                ':cid' => $carteId,
                ':lot' => nettoyer((string) ($donnees['lot'] ?? '')) ?: null,
                ':uid' => Auth::id(),
            ]);
            $message = 'Carte marquée comme imprimée.';
            break;

        case 'delivrer':
            if ($carte['statut'] !== 'imprimee') {
                $pdo->rollBack();
                Response::error('Seule une carte imprimée peut être délivrée.');
            }
            $recuPar = nettoyer((string) ($donnees['recu_par_nom'] ?? ''));
            if ($recuPar === '') {
                $pdo->rollBack();
                Response::validation(['recu_par_nom' => 'Le nom du réceptionnaire est obligatoire.']);
            }
            $stmt = $pdo->prepare("UPDATE cartes_membres SET statut = 'delivree' WHERE id = :id");
            $stmt->execute([':id' => $carteId]);
            $stmt = $pdo->prepare(
                'INSERT INTO remises_cartes (carte_id, remis_par, recu_par_nom, piece_presentee, observation)
                 VALUES (:cid, :uid, :recu, :piece, :obs)'
            );
            $stmt->execute([
                ':cid' => $carteId,
                ':uid' => Auth::id(),
                ':recu' => mb_substr($recuPar, 0, 150),
                ':piece' => nettoyer((string) ($donnees['piece_presentee'] ?? '')) ?: null,
                ':obs' => nettoyer((string) ($donnees['observation'] ?? '')) ?: null,
            ]);
            $message = 'Carte délivrée.';
            break;

        case 'annuler':
            if (!in_array($carte['statut'], ['generee', 'imprimee', 'delivree'], true)) {
                $pdo->rollBack();
                Response::error('Cette carte ne peut pas être annulée.');
            }
            $motif = nettoyer((string) ($donnees['motif'] ?? ''));
            if ($motif === '') {
                $pdo->rollBack();
                Response::validation(['motif' => 'Le motif d\'annulation est obligatoire.']);
            }
            $stmt = $pdo->prepare(
                "UPDATE cartes_membres SET statut = 'annulee', motif_annulation = :motif WHERE id = :id"
            );
            $stmt->execute([':motif' => mb_substr($motif, 0, 255), ':id' => $carteId]);
            $message = 'Carte annulée.';
            break;

        case 'remplacer':
            if (!in_array($carte['statut'], ['generee', 'imprimee', 'delivree'], true)) {
                $pdo->rollBack();
                Response::error('Seule une carte active peut être remplacée.');
            }
            $motif = nettoyer((string) ($donnees['motif'] ?? '')) ?: 'Duplicata';
            $stmt = $pdo->prepare(
                "UPDATE cartes_membres SET statut = 'remplacee', motif_annulation = :motif WHERE id = :id"
            );
            $stmt->execute([':motif' => mb_substr($motif, 0, 255), ':id' => $carteId]);

            $validite = max(1, (int) param_systeme('validite_carte_annees', 5));
            $numeroCarte = generer_numero($pdo, 'cartes_membres', 'numero_carte', 'ACEDE-CM');
            $stmt = $pdo->prepare(
                'INSERT INTO cartes_membres
                 (membre_id, modele_id, numero_carte, jeton_qr, date_emission, date_expiration,
                  statut, remplace_carte_id, created_by)
                 VALUES (:mid, :modele, :numero, :jeton, CURDATE(),
                         DATE_ADD(CURDATE(), INTERVAL :validite YEAR), \'generee\', :ancienne, :uid)'
            );
            $stmt->execute([
                ':mid' => $carte['membre_id'],
                ':modele' => $carte['modele_id'],
                ':numero' => $numeroCarte,
                ':jeton' => bin2hex(random_bytes(16)),
                ':validite' => $validite,
                ':ancienne' => $carteId,
                ':uid' => Auth::id(),
            ]);
            $message = 'Carte remplacée. Nouveau numéro : ' . $numeroCarte;
            break;
    }

    $pdo->commit();
    Audit::log('cartes', $action, 'carte', $carteId, ['statut' => $carte['statut']], $donnees);
    Response::success($message);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API cartes/action] ' . $e->getMessage());
    Response::serverError('Action impossible sur cette carte.');
}
