<?php
/**
 * ACEDE — Authentification et gestion de session
 *
 * - Connexion avec limitation de tentatives (verrouillage temporaire)
 * - Chargement des rôles et permissions en session
 * - Régénération de l'identifiant de session à la connexion
 * - Expiration automatique après inactivité
 * - Traçabilité : sessions_utilisateurs, appareils_utilisateurs, audit
 */
class Auth
{
    /**
     * Tente de connecter un utilisateur.
     *
     * @return array {success: bool, message: string}
     */
    public static function tenterConnexion(string $username, string $motDePasse): array
    {
        $pdo = Database::getInstance();
        $username = mb_substr(trim($username), 0, 60);
        $ip = client_ip();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

        // 1. Verrouillage temporaire : trop d'échecs récents pour ce compte ?
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS nb FROM tentatives_connexion
             WHERE username = :username AND succes = 0
               AND cree_le > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)'
        );
        $stmt->execute([':username' => $username, ':minutes' => LOCKOUT_MINUTES]);
        $echecsRecents = (int) $stmt->fetchColumn();

        if ($echecsRecents >= MAX_LOGIN_ATTEMPTS) {
            self::enregistrerTentative($username, false, 'compte_verrouille');
            return [
                'success' => false,
                'message' => sprintf(
                    'Compte temporairement verrouillé après %d tentatives. Réessayez dans %d minutes.',
                    MAX_LOGIN_ATTEMPTS,
                    LOCKOUT_MINUTES
                ),
            ];
        }

        // 2. Recherche de l'utilisateur (non supprimé logiquement)
        $stmt = $pdo->prepare(
            'SELECT * FROM utilisateurs
             WHERE username = :username AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $utilisateur = $stmt->fetch();

        if (!$utilisateur || !password_verify($motDePasse, $utilisateur['mot_de_passe'])) {
            self::enregistrerTentative($username, false, 'identifiants_invalides');
            Audit::log('auth', 'echec_connexion', 'utilisateur', $utilisateur['id'] ?? null, null, ['username' => $username]);
            return ['success' => false, 'message' => 'Nom d\'utilisateur ou mot de passe incorrect.'];
        }

        if (!(int) $utilisateur['actif'] || (int) $utilisateur['est_bloque']) {
            self::enregistrerTentative($username, false, 'compte_inactif_ou_bloque');
            return ['success' => false, 'message' => 'Ce compte est désactivé ou bloqué. Contactez l\'administrateur.'];
        }

        if (!empty($utilisateur['bloque_jusqua']) && strtotime($utilisateur['bloque_jusqua']) > time()) {
            self::enregistrerTentative($username, false, 'verrouillage_administratif');
            return ['success' => false, 'message' => 'Compte verrouillé jusqu\'au ' . format_datetime_fr($utilisateur['bloque_jusqua']) . '.'];
        }

        // 3. Connexion réussie : sécuriser la session (anti-fixation).
        // Ignoré en CLI (scripts d'installation/test) où il n'y a pas de cookie.
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        // 4. Charger les rôles et permissions
        $stmt = $pdo->prepare(
            'SELECT r.code, r.nom, r.portee FROM roles r
             INNER JOIN utilisateur_roles ur ON ur.role_id = r.id
             WHERE ur.utilisateur_id = :id AND r.deleted_at IS NULL'
        );
        $stmt->execute([':id' => $utilisateur['id']]);
        $roles = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT DISTINCT p.code FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             INNER JOIN utilisateur_roles ur ON ur.role_id = rp.role_id
             WHERE ur.utilisateur_id = :id'
        );
        $stmt->execute([':id' => $utilisateur['id']]);
        $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $porteeNationale = false;
        foreach ($roles as $r) {
            if ($r['portee'] === 'national') {
                $porteeNationale = true;
                break;
            }
        }

        // Province de rattachement : lue UNIQUEMENT côté serveur, jamais du client
        $provinceNom = null;
        if (!empty($utilisateur['province_id'])) {
            $stmt = $pdo->prepare('SELECT nom FROM provinces WHERE id = :id');
            $stmt->execute([':id' => $utilisateur['province_id']]);
            $provinceNom = $stmt->fetchColumn() ?: null;
        }

        $_SESSION['utilisateur'] = [
            'id'              => (int) $utilisateur['id'],
            'username'        => $utilisateur['username'],
            'nom_complet'     => trim($utilisateur['nom'] . ' ' . ($utilisateur['postnom'] ?? '') . ' ' . ($utilisateur['prenom'] ?? '')),
            'email'           => $utilisateur['email'],
            'photo'           => $utilisateur['photo'],
            'province_id'     => $utilisateur['province_id'] !== null ? (int) $utilisateur['province_id'] : null,
            'province_nom'    => $provinceNom,
            'roles'           => array_column($roles, 'code'),
            'role_principal'  => $roles[0]['code'] ?? null,
            'role_libelle'    => $roles[0]['nom'] ?? 'Utilisateur',
            'portee_nationale'=> $porteeNationale,
            'permissions'     => $permissions,
        ];
        $_SESSION['derniere_activite'] = time();

        // 5. Traçabilité : dernière connexion, session, appareil, tentative, audit
        $stmt = $pdo->prepare(
            'UPDATE utilisateurs SET derniere_connexion_le = NOW(), derniere_connexion_ip = :ip WHERE id = :id'
        );
        $stmt->execute([':ip' => $ip, ':id' => $utilisateur['id']]);

        $infos = detecter_appareil($ua);
        $stmt = $pdo->prepare(
            'INSERT INTO sessions_utilisateurs
             (utilisateur_id, session_php, ip, user_agent, appareil, navigateur, systeme, connecte_le, derniere_activite_le)
             VALUES (:uid, :sid, :ip, :ua, :appareil, :navigateur, :systeme, NOW(), NOW())'
        );
        $stmt->execute([
            ':uid' => $utilisateur['id'],
            ':sid' => session_id(),
            ':ip' => $ip,
            ':ua' => mb_substr($ua, 0, 500),
            ':appareil' => $infos['appareil'],
            ':navigateur' => $infos['navigateur'],
            ':systeme' => $infos['systeme'],
        ]);
        $_SESSION['session_bd_id'] = (int) $pdo->lastInsertId();

        // Appareil connu ou nouveau (empreinte = hash IP + user-agent)
        $empreinte = hash('sha256', $ip . '|' . $ua);
        $stmt = $pdo->prepare(
            'INSERT INTO appareils_utilisateurs
             (utilisateur_id, empreinte, appareil, navigateur, systeme, ip_premiere, premiere_connexion_le, derniere_connexion_le)
             VALUES (:uid, :empreinte, :appareil, :navigateur, :systeme, :ip, NOW(), NOW())
             ON DUPLICATE KEY UPDATE derniere_connexion_le = NOW()'
        );
        $stmt->execute([
            ':uid' => $utilisateur['id'],
            ':empreinte' => $empreinte,
            ':appareil' => $infos['appareil'],
            ':navigateur' => $infos['navigateur'],
            ':systeme' => $infos['systeme'],
            ':ip' => $ip,
        ]);

        self::enregistrerTentative($username, true, null);
        Audit::log('auth', 'connexion', 'utilisateur', $utilisateur['id']);

        return ['success' => true, 'message' => 'Connexion réussie. Bienvenue !'];
    }

    /**
     * Vérifie que l'utilisateur est connecté et que sa session n'a pas
     * expiré par inactivité. Met à jour l'horodatage d'activité.
     */
    public static function verifier(): bool
    {
        if (empty($_SESSION['utilisateur'])) {
            return false;
        }

        $inactivite = time() - (int) ($_SESSION['derniere_activite'] ?? 0);
        if ($inactivite > SESSION_LIFETIME_MIN * 60) {
            self::deconnecter('expiration');
            return false;
        }

        $_SESSION['derniere_activite'] = time();
        return true;
    }

    /** Données de l'utilisateur connecté (ou null). */
    public static function utilisateur(): ?array
    {
        return $_SESSION['utilisateur'] ?? null;
    }

    /** Identifiant de l'utilisateur connecté (ou null). */
    public static function id(): ?int
    {
        return $_SESSION['utilisateur']['id'] ?? null;
    }

    /** L'utilisateur possède-t-il la permission donnée (ex: membres.creer) ? */
    public static function peut(string $permission): bool
    {
        return in_array($permission, $_SESSION['utilisateur']['permissions'] ?? [], true);
    }

    /** L'utilisateur possède-t-il le rôle donné ? */
    public static function aRole(string $roleCode): bool
    {
        return in_array($roleCode, $_SESSION['utilisateur']['roles'] ?? [], true);
    }

    /** Portée nationale (Président-fondateur, SG) ? */
    public static function estNational(): bool
    {
        return (bool) ($_SESSION['utilisateur']['portee_nationale'] ?? false);
    }

    /**
     * Province autorisée pour le filtrage des données.
     * IMPORTANT : provient toujours de la session (jamais d'un paramètre client).
     * Retourne null pour les rôles à portée nationale (= aucune restriction).
     */
    public static function provinceAutorisee(): ?int
    {
        if (self::estNational()) {
            return null;
        }
        return $_SESSION['utilisateur']['province_id'] ?? 0; // 0 = aucune donnée si mal configuré
    }

    /**
     * Déconnecte l'utilisateur : clôture la session en base, journalise,
     * détruit la session PHP.
     */
    public static function deconnecter(string $motif = 'deconnexion'): void
    {
        if (!empty($_SESSION['utilisateur'])) {
            try {
                if (!empty($_SESSION['session_bd_id'])) {
                    $stmt = Database::getInstance()->prepare(
                        'UPDATE sessions_utilisateurs
                         SET deconnecte_le = NOW(), statut = :statut
                         WHERE id = :id'
                    );
                    $stmt->execute([
                        ':statut' => $motif === 'expiration' ? 'expiree' : 'deconnectee',
                        ':id' => $_SESSION['session_bd_id'],
                    ]);
                }
                Audit::log('auth', $motif === 'expiration' ? 'session_expiree' : 'deconnexion', 'utilisateur', self::id());
            } catch (Throwable $e) {
                error_log('[AUTH] Erreur lors de la déconnexion : ' . $e->getMessage());
            }
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /** Trace une tentative de connexion (réussie ou non). */
    private static function enregistrerTentative(string $username, bool $succes, ?string $motif): void
    {
        try {
            $stmt = Database::getInstance()->prepare(
                'INSERT INTO tentatives_connexion (username, ip, user_agent, succes, motif)
                 VALUES (:username, :ip, :ua, :succes, :motif)'
            );
            $stmt->execute([
                ':username' => $username,
                ':ip' => client_ip(),
                ':ua' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                ':succes' => $succes ? 1 : 0,
                ':motif' => $motif,
            ]);
        } catch (Throwable $e) {
            error_log('[AUTH] Erreur d\'enregistrement de tentative : ' . $e->getMessage());
        }
    }
}
