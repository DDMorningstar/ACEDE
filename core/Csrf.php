<?php
/**
 * ACEDE — Protection CSRF
 *
 * - Jeton stocké en session, généré à la demande
 * - Vérification pour les formulaires (champ _csrf) ET les appels AJAX
 *   (en-tête X-CSRF-Token envoyé automatiquement par assets/js/app.js)
 */
class Csrf
{
    private const CLE_SESSION = 'csrf_token';

    /** Retourne le jeton CSRF courant (le crée si nécessaire). */
    public static function token(): string
    {
        if (empty($_SESSION[self::CLE_SESSION])) {
            $_SESSION[self::CLE_SESSION] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CLE_SESSION];
    }

    /** Champ caché à insérer dans les formulaires HTML. */
    public static function champ(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /** Compare un jeton fourni au jeton en session (comparaison à temps constant). */
    public static function verifier(?string $jeton): bool
    {
        return !empty($jeton)
            && !empty($_SESSION[self::CLE_SESSION])
            && hash_equals($_SESSION[self::CLE_SESSION], $jeton);
    }

    /**
     * Valide la requête courante : cherche le jeton dans l'en-tête
     * X-CSRF-Token, puis dans le champ POST _csrf. Termine avec une
     * réponse 403 JSON si le jeton est absent ou invalide.
     */
    public static function validerRequete(): void
    {
        $jeton = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? null);
        if (!self::verifier($jeton)) {
            Response::json(false, 'Jeton de sécurité invalide. Veuillez recharger la page.', null, null, ['code' => 'CSRF_INVALIDE'], 403);
        }
    }
}
