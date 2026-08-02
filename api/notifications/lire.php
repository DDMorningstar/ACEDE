<?php
/**
 * ACEDE — API : marquer les notifications comme lues
 * POST /api/notifications/lire.php  { id? }  (sans id : tout marquer lu)
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$donnees = lire_json_requete();
$id = (int) ($donnees['id'] ?? 0);

try {
    $pdo = Database::getInstance();

    if ($id > 0) {
        $stmt = $pdo->prepare(
            'UPDATE notifications SET lue_le = NOW()
             WHERE id = :id AND utilisateur_id = :uid AND lue_le IS NULL'
        );
        $stmt->execute([':id' => $id, ':uid' => Auth::id()]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE notifications SET lue_le = NOW()
             WHERE utilisateur_id = :uid AND lue_le IS NULL'
        );
        $stmt->execute([':uid' => Auth::id()]);
    }

    Response::success('Notifications marquées comme lues.');
} catch (Throwable $e) {
    error_log('[API notifications/lire] ' . $e->getMessage());
    Response::serverError('Opération impossible.');
}
