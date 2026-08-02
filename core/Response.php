<?php
/**
 * ACEDE — Réponses JSON uniformes pour l'API AJAX
 *
 * Format standard : { success, message, data, errors, meta }
 */
class Response
{
    /**
     * Envoie une réponse JSON et termine le script.
     *
     * @param bool        $success Succès ou échec de l'opération
     * @param string      $message Message lisible (en français)
     * @param mixed       $data    Données utiles (objet/tableau/null)
     * @param array|null  $errors  Erreurs de validation champ par champ
     * @param array|null  $meta    Métadonnées (pagination, totaux...)
     * @param int         $http    Code HTTP
     */
    public static function json(bool $success, string $message = '', $data = null, ?array $errors = null, ?array $meta = null, int $http = 200): void
    {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
            'errors'  => $errors,
            'meta'    => $meta,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Réponse de succès (HTTP 200 par défaut). */
    public static function success(string $message = 'Opération réussie', $data = null, ?array $meta = null, int $http = 200): void
    {
        self::json(true, $message, $data, null, $meta, $http);
    }

    /** Réponse d'erreur générique (HTTP 400 par défaut). */
    public static function error(string $message = 'Une erreur est survenue', int $http = 400, ?array $errors = null): void
    {
        self::json(false, $message, null, $errors, null, $http);
    }

    /** Erreurs de validation de formulaire (HTTP 422). */
    public static function validation(array $errors, string $message = 'Certains champs sont invalides'): void
    {
        self::json(false, $message, null, $errors, null, 422);
    }

    /** Non authentifié (HTTP 401) — session absente ou expirée. */
    public static function unauthorized(string $message = 'Session expirée ou non authentifiée'): void
    {
        self::json(false, $message, null, null, ['code' => 'SESSION_EXPIREE'], 401);
    }

    /** Accès refusé (HTTP 403) — permission manquante. */
    public static function forbidden(string $message = 'Vous n\'avez pas la permission d\'effectuer cette action'): void
    {
        self::json(false, $message, null, null, null, 403);
    }

    /** Ressource introuvable (HTTP 404). */
    public static function notFound(string $message = 'Ressource introuvable'): void
    {
        self::json(false, $message, null, null, null, 404);
    }

    /** Erreur serveur (HTTP 500) — le détail est journalisé, pas exposé. */
    public static function serverError(string $message = 'Erreur interne du serveur'): void
    {
        self::json(false, $message, null, null, null, 500);
    }
}
