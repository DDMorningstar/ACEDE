<?php
/**
 * ACEDE — API : suppression logique d'un membre
 * POST /api/membres/supprimer.php  { id, motif }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('membres.supprimer');

$donnees = lire_json_requete();
$id = (int) ($donnees['id'] ?? 0);
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

if ($id <= 0) {
    Response::error('Identifiant du membre manquant.');
}
if ($motif === '') {
    Response::validation(['motif' => 'Le motif de suppression est obligatoire.']);
}

try {
    $pdo = Database::getInstance();
    $membre = charger_membre_autorise($pdo, $id);
    if (!$membre) {
        Response::notFound('Membre introuvable ou hors de votre portée.');
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'UPDATE membres SET deleted_at = NOW(), deleted_by = :uid, deletion_reason = :motif WHERE id = :id'
    );
    $stmt->execute([':uid' => Auth::id(), ':motif' => mb_substr($motif, 0, 255), ':id' => $id]);

    // Clore aussi les dossiers d'adhésion ouverts du membre
    $stmt = $pdo->prepare(
        'UPDATE adhesions SET deleted_at = NOW(), deleted_by = :uid, deletion_reason = :motif
         WHERE membre_id = :id AND deleted_at IS NULL'
    );
    $stmt->execute([':uid' => Auth::id(), ':motif' => 'Suppression du membre : ' . mb_substr($motif, 0, 200), ':id' => $id]);

    $pdo->commit();

    Audit::log('membres', 'suppression', 'membre', $id, null, ['motif' => $motif]);
    Response::success('Membre supprimé (suppression logique).');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[API membres/supprimer] ' . $e->getMessage());
    Response::serverError('Impossible de supprimer le membre.');
}
