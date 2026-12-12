<?php
/**
 * ACEDE — API : création / modification d'un utilisateur
 * POST /api/utilisateurs/enregistrer.php
 *   { id?, username, email?, nom, postnom?, prenom?, telephone?,
 *     province_id?, role_ids: [..], mot_de_passe? (création), actif }
 */
define('ACEDE_API', true);
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Méthode non autorisée', 405);
}
Csrf::validerRequete();

$d = lire_json_requete();
$id = (int) ($d['id'] ?? 0);
requirePermission($id > 0 ? 'utilisateurs.modifier' : 'utilisateurs.creer');
if (Auth::entite() !== null) {
    Response::forbidden('La gestion des comptes est réservée aux niveaux national et provincial.');
}

$erreurs = valider_requis($d, ['username' => 'Nom d\'utilisateur', 'nom' => 'Nom']);

$username = strtolower(nettoyer((string) ($d['username'] ?? '')));
if ($username !== '' && !preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
    $erreurs['username'] = 'Le nom d\'utilisateur doit contenir 3 à 60 caractères (lettres, chiffres, . _ -).';
}
$email = nettoyer((string) ($d['email'] ?? ''));
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erreurs['email'] = 'Adresse e-mail invalide.';
}
$roleIds = array_filter(array_map('intval', (array) ($d['role_ids'] ?? [])));
if (empty($roleIds)) {
    $erreurs['role_ids'] = 'Sélectionnez au moins un rôle.';
}
$motDePasse = (string) ($d['mot_de_passe'] ?? '');
if ($id === 0) {
    if (strlen($motDePasse) < 8
        || !preg_match('/[A-Z]/', $motDePasse)
        || !preg_match('/[a-z]/', $motDePasse)
        || !preg_match('/\d/', $motDePasse)) {
        $erreurs['mot_de_passe'] = 'Mot de passe : 8 caractères minimum avec majuscule, minuscule et chiffre.';
    }
}
if (!empty($erreurs)) {
    Response::validation($erreurs);
}

try {
    $pdo = Database::getInstance();

    // Rôles demandés : vérifier leur existence et déterminer la portée
    $marqueurs = implode(',', array_fill(0, count($roleIds), '?'));
    $stmt = $pdo->prepare("SELECT id, code, portee FROM roles WHERE id IN ($marqueurs) AND deleted_at IS NULL");
    $stmt->execute(array_values($roleIds));
    $roles = $stmt->fetchAll();
    if (count($roles) !== count($roleIds)) {
        Response::validation(['role_ids' => 'Un des rôles sélectionnés est inconnu.']);
    }
    $porteeNationale = in_array('national', array_column($roles, 'portee'), true);

    // Seuls les comptes à portée nationale peuvent attribuer des rôles nationaux
    if ($porteeNationale && !Auth::estNational()) {
        Response::forbidden('Vous ne pouvez pas attribuer un rôle à portée nationale.');
    }

    // Province : obligatoire pour les rôles provinciaux, imposée par la session
    $provinceId = (int) ($d['province_id'] ?? 0) ?: null;
    $provinceSession = provinceAutorisee();
    if ($provinceSession !== null) {
        $provinceId = $provinceSession;
    }
    if (!$porteeNationale && !$provinceId) {
        Response::validation(['province_id' => 'La province est obligatoire pour un rôle provincial.']);
    }
    if ($porteeNationale) {
        $provinceId = null;
    }

    // Entité de rattachement (niveau 3 : ville/territoire ; niveau 4 : commune/secteur/chefferie)
    $entiteType = (string) ($d['entite_type'] ?? '');
    $entiteId = (int) ($d['entite_id'] ?? 0);
    $requetesEntite = [
        'ville'      => 'SELECT province_id FROM villes WHERE id = :id AND deleted_at IS NULL',
        'territoire' => 'SELECT province_id FROM territoires WHERE id = :id AND deleted_at IS NULL',
        'commune'    => 'SELECT province_id FROM communes WHERE id = :id AND deleted_at IS NULL',
        'secteur'    => 'SELECT t.province_id FROM secteurs s INNER JOIN territoires t ON t.id = s.territoire_id WHERE s.id = :id AND s.deleted_at IS NULL',
        'chefferie'  => 'SELECT t.province_id FROM chefferies c INNER JOIN territoires t ON t.id = c.territoire_id WHERE c.id = :id AND c.deleted_at IS NULL',
    ];
    if ($porteeNationale || $entiteType === '' || $entiteId <= 0) {
        $entiteType = null;
        $entiteId = null;
    } elseif (!isset($requetesEntite[$entiteType])) {
        Response::validation(['entite_type' => 'Niveau de rattachement inconnu.']);
    } else {
        $stmt = $pdo->prepare($requetesEntite[$entiteType]);
        $stmt->execute([':id' => $entiteId]);
        if ((int) $stmt->fetchColumn() !== (int) $provinceId) {
            Response::validation(['entite_id' => 'Cette entité n\'appartient pas à la province du compte.']);
        }
    }

    $valeurs = [
        ':username' => $username,
        ':email' => $email ?: null,
        ':nom' => mb_substr(nettoyer((string) $d['nom']), 0, 80),
        ':postnom' => mb_substr(nettoyer((string) ($d['postnom'] ?? '')), 0, 80) ?: null,
        ':prenom' => mb_substr(nettoyer((string) ($d['prenom'] ?? '')), 0, 80) ?: null,
        ':telephone' => mb_substr(nettoyer((string) ($d['telephone'] ?? '')), 0, 30) ?: null,
        ':province' => $provinceId,
        ':actif' => !empty($d['actif']) ? 1 : 0,
    ];

    $pdo->beginTransaction();

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM utilisateurs WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $id]);
        $existant = $stmt->fetch();
        if (!$existant) {
            $pdo->rollBack();
            Response::notFound('Utilisateur introuvable.');
        }
        if ($provinceSession !== null && (int) $existant['province_id'] !== $provinceSession) {
            $pdo->rollBack();
            Response::forbidden();
        }
        // Interdire de se désactiver soi-même
        if ($id === Auth::id() && empty($d['actif'])) {
            $pdo->rollBack();
            Response::error('Vous ne pouvez pas désactiver votre propre compte.');
        }

        $stmt = $pdo->prepare(
            'UPDATE utilisateurs
             SET username = :username, email = :email, nom = :nom, postnom = :postnom,
                 prenom = :prenom, telephone = :telephone, province_id = :province, actif = :actif
             WHERE id = :id'
        );
        $stmt->execute(array_merge($valeurs, [':id' => $id]));
        $stmt = $pdo->prepare('UPDATE utilisateurs SET entite_type = :t, entite_id = :e WHERE id = :id');
        $stmt->execute([':t' => $entiteType, ':e' => $entiteId, ':id' => $id]);

        // Rôles : remplacement complet
        $stmt = $pdo->prepare('DELETE FROM utilisateur_roles WHERE utilisateur_id = :id');
        $stmt->execute([':id' => $id]);
        $stmt = $pdo->prepare(
            'INSERT INTO utilisateur_roles (utilisateur_id, role_id, created_by) VALUES (:uid, :rid, :par)'
        );
        foreach ($roleIds as $roleId) {
            $stmt->execute([':uid' => $id, ':rid' => $roleId, ':par' => Auth::id()]);
        }

        $pdo->commit();
        Audit::log('utilisateurs', 'modification', 'utilisateur', $id,
            ['username' => $existant['username']], ['username' => $username, 'roles' => $roleIds]);
        Response::success('Utilisateur modifié avec succès.');
    }

    // --- Création ---
    $stmt = $pdo->prepare(
        'INSERT INTO utilisateurs
         (username, email, mot_de_passe, nom, postnom, prenom, telephone, province_id,
          actif, doit_changer_mdp, created_by)
         VALUES (:username, :email, :mdp, :nom, :postnom, :prenom, :telephone, :province,
                 :actif, 1, :par)'
    );
    $stmt->execute(array_merge($valeurs, [
        ':mdp' => password_hash($motDePasse, PASSWORD_BCRYPT),
        ':par' => Auth::id(),
    ]));
    $nouvelId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare('UPDATE utilisateurs SET entite_type = :t, entite_id = :e WHERE id = :id');
    $stmt->execute([':t' => $entiteType, ':e' => $entiteId, ':id' => $nouvelId]);

    $stmt = $pdo->prepare(
        'INSERT INTO utilisateur_roles (utilisateur_id, role_id, created_by) VALUES (:uid, :rid, :par)'
    );
    foreach ($roleIds as $roleId) {
        $stmt->execute([':uid' => $nouvelId, ':rid' => $roleId, ':par' => Auth::id()]);
    }

    $pdo->commit();
    Audit::log('utilisateurs', 'creation', 'utilisateur', $nouvelId, null,
        ['username' => $username, 'roles' => $roleIds]);
    Response::success(
        'Utilisateur créé avec succès. Il devra changer son mot de passe à la première connexion.',
        ['id' => $nouvelId]
    );
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((int) $e->getCode() === 23000 || str_contains($e->getMessage(), 'Duplicate')) {
        Response::error('Ce nom d\'utilisateur ou cet e-mail est déjà utilisé.');
    }
    error_log('[API utilisateurs/enregistrer] ' . $e->getMessage());
    Response::serverError('Enregistrement impossible.');
}
