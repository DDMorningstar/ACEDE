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
        // Limitation des essais sur la fenêtre LOCKOUT_MINUTES :
        //  - par IP, tous comptes confondus (anti-essais en masse) ;
        //  - par compte depuis cette IP (MAX_LOGIN_ATTEMPTS) : un tiers ne
        //    peut plus bloquer un compte pour tout le monde en 5 essais ;
        //  - par compte toutes IP confondues, seuil plus haut (attaque distribuée).
        $stmt = $pdo->prepare(
            'SELECT
                SUM(username = :u1)                AS echecs_compte,
                SUM(username = :u2 AND ip <=> :ip1) AS echecs_compte_ip
             FROM tentatives_connexion
             WHERE succes = 0 AND username = :u3
               AND cree_le > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)'
        );
        $stmt->execute([':u1' => $username, ':u2' => $username, ':u3' => $username, ':ip1' => $ip, ':minutes' => LOCKOUT_MINUTES]);
        $compteurs = $stmt->fetch() ?: [];

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM tentatives_connexion
             WHERE succes = 0 AND ip <=> :ip
               AND cree_le > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)'
        );
        $stmt->execute([':ip' => $ip, ':minutes' => LOCKOUT_MINUTES]);
        $echecsIp = (int) $stmt->fetchColumn();

        if ($echecsIp >= MAX_LOGIN_ATTEMPTS_IP) {
            self::enregistrerTentative($username, false, 'ip_limitee');
            return [
                'success' => false,
                'message' => sprintf('Trop de tentatives depuis cet appareil. Réessayez dans %d minutes.', LOCKOUT_MINUTES),
            ];
        }

        if ((int) ($compteurs['echecs_compte_ip'] ?? 0) >= MAX_LOGIN_ATTEMPTS
            || (int) ($compteurs['echecs_compte'] ?? 0) >= MAX_LOGIN_ATTEMPTS * 10) {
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
            'entite'          => self::lireEntite($utilisateur),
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

        // Le compte et ses droits sont relus en base à chaque requête : un
        // blocage, une désactivation ou un changement de rôle prend effet
        // immédiatement, sans attendre la déconnexion de l'utilisateur.
        if (!self::rafraichirDepuisBase()) {
            self::deconnecter('revocation');
            return false;
        }

        $_SESSION['derniere_activite'] = time();
        return true;
    }

    /**
     * Relit l'état du compte, de la session et des droits.
     * Retourne false si l'accès doit être retiré.
     */
    private static function rafraichirDepuisBase(): bool
    {
        try {
            $pdo = Database::getInstance();
            $id = (int) $_SESSION['utilisateur']['id'];

            $stmt = $pdo->prepare(
                'SELECT * FROM utilisateurs
                 WHERE id = :id AND deleted_at IS NULL LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $compte = $stmt->fetch();
            if (!$compte || !(int) $compte['actif'] || (int) $compte['est_bloque']
                || (!empty($compte['bloque_jusqua']) && strtotime($compte['bloque_jusqua']) > time())) {
                return false;
            }

            if (!empty($_SESSION['session_bd_id'])) {
                $stmt = $pdo->prepare('SELECT statut FROM sessions_utilisateurs WHERE id = :id');
                $stmt->execute([':id' => $_SESSION['session_bd_id']]);
                $statut = $stmt->fetchColumn();
                if ($statut !== false && $statut !== 'active') {
                    return false;
                }
            }

            $stmt = $pdo->prepare(
                'SELECT r.code, r.nom, r.portee FROM roles r
                 INNER JOIN utilisateur_roles ur ON ur.role_id = r.id
                 WHERE ur.utilisateur_id = :id AND r.deleted_at IS NULL'
            );
            $stmt->execute([':id' => $id]);
            $roles = $stmt->fetchAll();
            if (!$roles) {
                return false;
            }

            $stmt = $pdo->prepare(
                'SELECT DISTINCT p.code FROM permissions p
                 INNER JOIN role_permissions rp ON rp.permission_id = p.id
                 INNER JOIN utilisateur_roles ur ON ur.role_id = rp.role_id
                 WHERE ur.utilisateur_id = :id'
            );
            $stmt->execute([':id' => $id]);

            $_SESSION['utilisateur']['roles'] = array_column($roles, 'code');
            $_SESSION['utilisateur']['role_principal'] = $roles[0]['code'];
            $_SESSION['utilisateur']['role_libelle'] = $roles[0]['nom'];
            $_SESSION['utilisateur']['portee_nationale'] = in_array('national', array_column($roles, 'portee'), true);
            $_SESSION['utilisateur']['permissions'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $_SESSION['utilisateur']['province_id'] = $compte['province_id'] !== null ? (int) $compte['province_id'] : null;
            $_SESSION['utilisateur']['entite'] = self::lireEntite($compte);
            return true;
        } catch (Throwable $e) {
            // Base indisponible : on refuse l'accès plutôt que d'utiliser des droits périmés
            error_log('[AUTH] Vérification du compte impossible : ' . $e->getMessage());
            return false;
        }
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
    /**
     * Entité de rattachement d'un compte (niveau 3 ou 4) à partir de sa ligne
     * en base, avec son nom. null = compte national ou province entière.
     * Tolère l'absence des colonnes (migration pas encore appliquée).
     */
    private static function lireEntite(array $utilisateur): ?array
    {
        $type = $utilisateur['entite_type'] ?? null;
        $id = (int) ($utilisateur['entite_id'] ?? 0);
        $tables = ['ville' => 'villes', 'territoire' => 'territoires', 'commune' => 'communes',
                   'secteur' => 'secteurs', 'chefferie' => 'chefferies'];
        if (!isset($tables[$type]) || $id <= 0 || empty($utilisateur['province_id'])) {
            return null;
        }
        $stmt = Database::getInstance()->prepare('SELECT nom FROM `' . $tables[$type] . '` WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $nom = $stmt->fetchColumn();
        return [
            'type'   => $type,
            'id'     => $id,
            'nom'    => $nom !== false ? (string) $nom : '',
            'niveau' => in_array($type, ['ville', 'territoire'], true) ? 3 : 4,
        ];
    }

    /** Entité de rattachement du compte connecté (niveau 3 ou 4), ou null. */
    public static function entite(): ?array
    {
        return $_SESSION['utilisateur']['entite'] ?? null;
    }

    /** Niveau d'administration : 1 national, 2 province, 3 ville/territoire, 4 commune/secteur/chefferie. */
    public static function niveau(): int
    {
        if (self::estNational()) {
            return 1;
        }
        return self::entite()['niveau'] ?? 2;
    }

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
                Audit::log('auth', ['expiration' => 'session_expiree', 'revocation' => 'acces_revoque'][$motif] ?? 'deconnexion', 'utilisateur', self::id());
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
