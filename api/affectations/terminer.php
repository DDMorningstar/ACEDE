<?php
/**
 * ACEDE — API : mettre fin à une affectation (fin de mandat, démission…)
 * POST /api/affectations/terminer.php { id, date_fin?, motif? }
 *
 * L'affectation est conservée (historique des fonctions) avec sa date de fin.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/affectations.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.modifier');

$d = lire_json_requete();
$id = (int) ($d['id'] ?? 0);
$motif = mb_substr(nettoyer((string) ($d['motif'] ?? '')), 0, 255);
$hier = date('Y-m-d', strtotime('-1 day'));
$dateFin = trim((string) ($d['date_fin'] ?? '')) ?: $hier;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFin) || strtotime($dateFin) === false) {
    Response::validation(['date_fin' => 'Date de fin invalide.']);
}

try {
    $pdo = Database::getInstance();
    $stmt = $pdo->prepare(
        'SELECT ap.*, f.nom AS fonction FROM affectations_politiques ap
         INNER JOIN fonctions_politiques f ON f.id = ap.fonction_id
         WHERE ap.id = :id AND ap.deleted_at IS NULL'
    );
    $stmt->execute([':id' => $id]);
    $affectation = $stmt->fetch();
    if (!$affectation || !charger_membre_autorise($pdo, (int) $affectation['membre_id'])) {
        Response::notFound('Affectation introuvable.');
    }
    $structure = affectation_structure_autorisee($pdo, (int) $affectation['structure_id']);
    if (!$structure) {
        Response::forbidden('Vous ne pouvez pas modifier les affectations de cette structure.');
    }
    if ($affectation['date_fin'] !== null && $affectation['date_fin'] < date('Y-m-d')) {
        Response::validation(['id' => 'Cette affectation est déjà terminée.']);
    }
    // Une fonction terminée l'est au plus tard hier (sinon elle compterait encore aujourd'hui).
    // Ouverte aujourd'hui puis terminée : c'est une erreur de saisie, l'affectation est annulée.
    $dateFin = min($dateFin, $hier);
    if ($dateFin < $affectation['date_debut']) {
        $stmt = $pdo->prepare(
            "UPDATE affectations_politiques SET deleted_at = NOW(), deleted_by = :u, est_active = 0,
                    deletion_reason = 'Affectation annulée le jour de sa création'
             WHERE id = :id"
        );
        $stmt->execute([':u' => Auth::id(), ':id' => $id]);
        Audit::log('structures', 'annulation_affectation', 'affectation', $id, null, ['motif' => $motif]);
        Response::success('Affectation annulée : ' . $affectation['fonction'] . ' — ' . $structure['nom'] . '.');
    }

    $stmt = $pdo->prepare('UPDATE affectations_politiques SET date_fin = :fin, est_active = 0 WHERE id = :id');
    $stmt->execute([':fin' => $dateFin, ':id' => $id]);

    Audit::log('structures', 'fin_affectation', 'affectation', $id,
        ['date_fin' => $affectation['date_fin']], ['date_fin' => $dateFin, 'motif' => $motif]);
    Response::success('Fin de fonction enregistrée : ' . $affectation['fonction'] . ' — ' . $structure['nom'] . '.');
} catch (Throwable $e) {
    error_log('[API affectations/terminer] ' . $e->getMessage());
    Response::serverError('Opération impossible.');
}
