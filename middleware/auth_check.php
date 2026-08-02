<?php
/**
 * ACEDE — Middleware de vérification d'authentification
 *
 * À inclure en tête de chaque page protégée ou endpoint API :
 *   - Pour une API : définir ACEDE_API avant l'inclusion → réponse JSON 401
 *   - Pour une page : redirection vers la page de connexion
 *
 * Prérequis : config/config.php déjà chargé (session démarrée).
 */

if (!Auth::verifier()) {
    if (defined('ACEDE_API')) {
        Response::unauthorized();
    }
    rediriger('login.php');
}
