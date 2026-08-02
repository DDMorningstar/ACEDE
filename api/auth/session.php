<?php
/**
 * ACEDE — API : état de la session courante
 * GET /api/auth/session.php
 * Utilisé par le frontend pour vérifier la session et récupérer
 * les informations non sensibles de l'utilisateur connecté.
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';

if (!Auth::verifier()) {
    Response::unauthorized();
}

$u = Auth::utilisateur();

Response::success('Session active', [
    'id'           => $u['id'],
    'username'     => $u['username'],
    'nom_complet'  => $u['nom_complet'],
    'role'         => $u['role_principal'],
    'role_libelle' => $u['role_libelle'],
    'province'     => $u['province_nom'],
    'national'     => $u['portee_nationale'],
    'permissions'  => $u['permissions'],
    'csrf'         => Csrf::token(),
]);
