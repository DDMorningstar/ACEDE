<?php
/**
 * ACEDE — API : suppression logique d'une structure du parti
 * POST /api/structures/supprimer.php  { id, motif }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('structures.gerer');

$donnees = lire_json_requete();
$id = (int) ($donnees['id'] ?? 0);
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

if ($id <= 0) {
    Response::error('Identifiant manquant.');
}
if ($motif === '') {
    Response::validation(['motif' => 'Le motif de suppression est obligatoire.']);
}

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare('SELECT * FROM structures_parti WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $id]);
    $structure = $stmt->fetch();
    if (!$structure) {
        Response::notFound('Structure introuvable.');
    }
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null && (int) $structure['province_id'] !== $provinceSession) {
        Response::forbidden();
    }

    // Blocages : sous-structures actives ou affectations politiques en cours
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM structures_parti WHERE parent_id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $id]);
    if ((int) $stmt->fetchColumn() > 0) {
        Response::error('Suppression impossible : cette structure possède des sous-structures actives.');
    }
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM affectations_politiques
         WHERE structure_id = :id AND est_active = 1 AND deleted_at IS NULL'
    );
    $stmt->execute([':id' => $id]);
    if ((int) $stmt->fetchColumn() > 0) {
        Response::error('Suppression impossible : des affectations politiques actives y sont rattachées.');
    }

    $stmt = $pdo->prepare(
        'UPDATE structures_parti SET deleted_at = NOW(), deleted_by = :uid, deletion_reason = :motif WHERE id = :id'
    );
    $stmt->execute([':uid' => Auth::id(), ':motif' => mb_substr($motif, 0, 255), ':id' => $id]);

    Audit::log('structures', 'suppression', 'structure', $id, null, ['motif' => $motif]);
    Response::success('Structure supprimée.');
} catch (Throwable $e) {
    error_log('[API structures/supprimer] ' . $e->getMessage());
    Response::serverError('Suppression impossible.');
}
