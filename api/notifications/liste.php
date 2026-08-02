<?php
/**
 * ACEDE — API : notifications de l'utilisateur connecté
 * GET /api/notifications/liste.php
 * Retourne les 10 dernières notifications et le nombre de non lues.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';

try {
    $pdo = Database::getInstance();

    $stmt = $pdo->prepare(
        'SELECT id, titre, message, type, lien, lue_le,
                DATE_FORMAT(created_at, "%d/%m/%Y %H:%i") AS date
         FROM notifications
         WHERE utilisateur_id = :uid
         ORDER BY id DESC
         LIMIT 10'
    );
    $stmt->execute([':uid' => Auth::id()]);
    $notifications = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :uid AND lue_le IS NULL'
    );
    $stmt->execute([':uid' => Auth::id()]);

    Response::success('Notifications chargées', [
        'notifications' => $notifications,
        'non_lues' => (int) $stmt->fetchColumn(),
    ]);
} catch (Throwable $e) {
    error_log('[API notifications/liste] ' . $e->getMessage());
    Response::serverError('Impossible de charger les notifications.');
}
