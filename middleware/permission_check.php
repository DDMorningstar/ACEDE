<?php
/**
 * ACEDE — Middleware de vérification des permissions
 *
 * Fournit :
 *   requirePermission('module.action') : stoppe si permission absente
 *   requireOnePermission([...])        : au moins une des permissions
 *   provinceAutorisee()                : restriction provinciale de session
 *
 * IMPORTANT : la province autorisée provient TOUJOURS de la session
 * (Auth::provinceAutorisee()), jamais d'un paramètre envoyé par le client.
 */

/**
 * Exige une permission précise. Termine la requête si elle manque :
 * réponse JSON 403 pour les API, page 403 simple pour les pages web.
 */
function requirePermission(string $permission): void
{
    if (Auth::peut($permission)) {
        return;
    }
    Audit::log('securite', 'acces_refuse', 'permission', $permission);
    if (defined('ACEDE_API')) {
        Response::forbidden();
    }
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Accès refusé</title></head>'
        . '<body style="font-family:sans-serif;text-align:center;padding-top:10vh">'
        . '<h1>403 — Accès refusé</h1>'
        . '<p>Vous n\'avez pas la permission d\'accéder à cette page.</p>'
        . '<p><a href="' . e(route('dashboard')) . '">Retour au tableau de bord</a></p>'
        . '</body></html>';
    exit;
}

/** Exige au moins une des permissions données. */
function requireOnePermission(array $permissions): void
{
    foreach ($permissions as $p) {
        if (Auth::peut($p)) {
            return;
        }
    }
    requirePermission($permissions[0] ?? '');
}

/**
 * Identifiant de la province autorisée pour le filtrage des requêtes SQL.
 * null  = portée nationale (aucune restriction)
 * int   = restriction stricte à cette province (0 si compte mal configuré)
 */
function provinceAutorisee(): ?int
{
    return Auth::provinceAutorisee();
}

/**
 * Charge un membre (non supprimé) en vérifiant la portée de l'utilisateur :
 *   - provincial : le membre doit appartenir à sa province
 *   - OPS : le membre doit en plus avoir été créé par lui
 * Retourne null si introuvable ou hors portée.
 */
function charger_membre_autorise(PDO $pdo, int $membreId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM membres WHERE id = :id AND deleted_at IS NULL');
    $stmt->execute([':id' => $membreId]);
    $membre = $stmt->fetch();
    if (!$membre) {
        return null;
    }
    $province = provinceAutorisee();
    if ($province !== null && (int) $membre['province_id'] !== $province) {
        return null;
    }
    if (Auth::aRole('ops_provincial') && (int) $membre['created_by'] !== Auth::id()) {
        return null;
    }
    // Comptes de niveau 3 ou 4 : membre enregistré dans leur entité
    $entite = Auth::entite();
    if ($entite !== null && (int) ($membre['enr_' . $entite['type'] . '_id'] ?? 0) !== (int) $entite['id']) {
        return null;
    }
    return $membre;
}

/**
 * Restriction SQL des membres à l'entité du compte (niveau 3 ou 4).
 * Retourne [fragment commençant par « AND », paramètres] ; vide pour les
 * comptes nationaux et provinciaux (la province est filtrée à part).
 *
 * @param string $alias alias SQL de la table membres
 * @return array{0: string, 1: array}
 */
function filtre_entite_membres(string $alias = 'm', string $parametre = ':entite_portee'): array
{
    $entite = Auth::entite();
    if ($entite === null) {
        return ['', []];
    }
    $colonnes = ['ville' => 'enr_ville_id', 'territoire' => 'enr_territoire_id', 'commune' => 'enr_commune_id',
                 'secteur' => 'enr_secteur_id', 'chefferie' => 'enr_chefferie_id'];
    if (!isset($colonnes[$entite['type']]) || !preg_match('/^[a-z]+$/', $alias) || !preg_match('/^:[a-z_]+$/', $parametre)) {
        return [' AND 1 = 0', []];
    }
    return [' AND ' . $alias . '.' . $colonnes[$entite['type']] . ' = ' . $parametre, [$parametre => (int) $entite['id']]];
}
