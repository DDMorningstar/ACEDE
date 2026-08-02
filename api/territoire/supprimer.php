<?php
/**
 * ACEDE — API : suppression logique d'une entité territoriale
 * POST /api/territoire/supprimer.php  { niveau, id, motif }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();
requirePermission('territoire.gerer');

$niveaux = require __DIR__ . '/_niveaux.php';
$donnees = lire_json_requete();
$niveau = (string) ($donnees['niveau'] ?? '');
$id = (int) ($donnees['id'] ?? 0);
$motif = nettoyer((string) ($donnees['motif'] ?? ''));

if (!isset($niveaux[$niveau]) || $id <= 0) {
    Response::error('Requête invalide.');
}
if ($motif === '') {
    Response::validation(['motif' => 'Le motif de suppression est obligatoire.']);
}
$def = $niveaux[$niveau];

try {
    $pdo = Database::getInstance();

    // Refuser si des entités enfants actives y sont rattachées
    foreach ($niveaux as $autreNiveau => $autreDef) {
        foreach ($autreDef['parents'] as $colonne => $niveauParent) {
            if ($niveauParent !== $niveau) {
                continue;
            }
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM `' . $autreDef['table'] . "` WHERE `$colonne` = :id AND deleted_at IS NULL"
            );
            $stmt->execute([':id' => $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                Response::error('Suppression impossible : des ' . $autreNiveau . ' y sont encore rattaché(e)s.');
            }
        }
    }
    // Les provinces portent aussi des membres et des utilisateurs
    if ($niveau === 'provinces') {
        foreach (['membres', 'utilisateurs'] as $tableLiee) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$tableLiee` WHERE province_id = :id AND deleted_at IS NULL");
            $stmt->execute([':id' => $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                Response::error('Suppression impossible : des ' . $tableLiee . ' sont rattachés à cette province.');
            }
        }
    }

    $stmt = $pdo->prepare(
        'UPDATE `' . $def['table'] . '` SET deleted_at = NOW(), deleted_by = :uid, deletion_reason = :motif
         WHERE id = :id AND deleted_at IS NULL'
    );
    $stmt->execute([':uid' => Auth::id(), ':motif' => mb_substr($motif, 0, 255), ':id' => $id]);
    if ($stmt->rowCount() === 0) {
        Response::notFound('Entité introuvable.');
    }

    Audit::log('territoire', 'suppression', $niveau, $id, null, ['motif' => $motif]);
    Response::success(ucfirst($def['libelle']) . ' supprimé(e).');
} catch (Throwable $e) {
    error_log('[API territoire/supprimer] ' . $e->getMessage());
    Response::serverError('Suppression impossible.');
}
