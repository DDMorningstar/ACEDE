<?php
/**
 * ACEDE — API : déconnexion
 * POST /api/auth/logout.php
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}

Csrf::validerRequete();

Auth::deconnecter();

Response::success('Vous avez été déconnecté avec succès.', [
    'redirect' => BASE_URL . '/login.php',
]);
