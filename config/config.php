<?php
/**
 * ACEDE — Configuration générale de l'application
 *
 * - Charge le fichier .env (parser maison, sans dépendance)
 * - Définit les constantes globales (chemins, URL, environnement)
 * - Configure la gestion des erreurs et la session PHP sécurisée
 * - Enregistre l'autoloader des classes du noyau (/core)
 */

// ---------------------------------------------------------------------------
// Chemins de base
// ---------------------------------------------------------------------------
define('ROOT_PATH', dirname(__DIR__));
define('CORE_PATH', ROOT_PATH . '/core');
define('HELPERS_PATH', ROOT_PATH . '/helpers');
define('MIDDLEWARE_PATH', ROOT_PATH . '/middleware');
define('TEMPLATES_PATH', ROOT_PATH . '/templates');
define('UPLOADS_PATH', ROOT_PATH . '/uploads');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('LOGS_PATH', ROOT_PATH . '/logs');

// ---------------------------------------------------------------------------
// Chargement du fichier .env (parser maison très simple : CLE=VALEUR)
// ---------------------------------------------------------------------------
if (!function_exists('env')) {
    /**
     * Retourne une variable d'environnement chargée depuis .env
     * @param string $cle     Nom de la variable
     * @param mixed  $defaut  Valeur par défaut si absente
     */
    function env(string $cle, $defaut = null)
    {
        static $vars = null;
        if ($vars === null) {
            $vars = [];
            $fichier = ROOT_PATH . '/.env';
            if (is_readable($fichier)) {
                foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
                    $ligne = trim($ligne);
                    // Ignorer les commentaires et les lignes sans "="
                    if ($ligne === '' || $ligne[0] === '#' || strpos($ligne, '=') === false) {
                        continue;
                    }
                    [$nom, $valeur] = explode('=', $ligne, 2);
                    $valeur = trim($valeur);
                    // Retirer les guillemets éventuels autour de la valeur
                    if (strlen($valeur) >= 2 && ($valeur[0] === '"' || $valeur[0] === "'") && substr($valeur, -1) === $valeur[0]) {
                        $valeur = substr($valeur, 1, -1);
                    }
                    $vars[trim($nom)] = $valeur;
                }
            }
        }
        return array_key_exists($cle, $vars) ? $vars[$cle] : $defaut;
    }
}

// ---------------------------------------------------------------------------
// Constantes applicatives
// ---------------------------------------------------------------------------
define('APP_ENV', env('APP_ENV', 'prod'));                       // dev | prod
define('APP_NAME', 'ACEDE Membres');

define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'acede_membres'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));

define('SESSION_LIFETIME_MIN', (int) env('SESSION_LIFETIME', 30)); // minutes d'inactivité
define('MAX_LOGIN_ATTEMPTS', (int) env('MAX_LOGIN_ATTEMPTS', 5));
define('LOCKOUT_MINUTES', (int) env('LOCKOUT_MINUTES', 15));
define('MAX_LOGIN_ATTEMPTS_IP', (int) env('MAX_LOGIN_ATTEMPTS_IP', 30)); // échecs par IP, tous comptes

/**
 * Détermine l'URL de base de l'application pour la requête courante.
 *
 * - En HTTP : suit l'hôte réellement utilisé (localhost, IP LAN, nom DNS)
 *   afin que les redirections et les appels AJAX restent sur le même appareil.
 * - APP_URL=auto (défaut) : détection automatique.
 * - APP_URL=https://domaine.tld/ACEDE + APP_FORCE_URL=1 : URL figée
 *   (utile derrière un reverse-proxy de production).
 * - En CLI : utilise APP_URL si c'est une URL absolue, sinon localhost.
 */
function detecter_base_url(): string
{
    $configure = trim((string) env('APP_URL', 'auto'));
    $estAuto = ($configure === '' || strcasecmp($configure, 'auto') === 0);
    $force = in_array(strtolower((string) env('APP_FORCE_URL', '0')), ['1', 'true', 'oui', 'yes'], true);

    // URL figée uniquement si explicitement demandée
    if (!$estAuto && $force && preg_match('#^https?://#i', $configure)) {
        return rtrim($configure, '/');
    }

    // Pas d'hôte HTTP (vrai CLI sans simulation) → APP_URL absolue ou localhost
    if (empty($_SERVER['HTTP_HOST'])) {
        if (!$estAuto && preg_match('#^https?://#i', $configure)) {
            return rtrim($configure, '/');
        }
        return 'http://localhost/ACEDE';
    }

    $host = (string) $_SERVER['HTTP_HOST'];
    // Anti Host-header injection : hostname, IPv4 ou IPv6 entre crochets + port optionnel
    if (!preg_match('/^([a-zA-Z0-9.-]+|\[[0-9a-fA-F:]+\])(:\d+)?$/', $host)) {
        $host = 'localhost';
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $https ? 'https' : 'http';

    // Chemin d'installation (ex. /ACEDE) via DOCUMENT_ROOT, sinon SCRIPT_NAME
    $basePath = '';
    $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $rootPath = realpath(ROOT_PATH);
    if ($docRoot && $rootPath) {
        $docNorm = strtolower(str_replace('\\', '/', $docRoot));
        $rootNorm = strtolower(str_replace('\\', '/', $rootPath));
        if (strpos($rootNorm, $docNorm) === 0) {
            $basePath = substr(str_replace('\\', '/', $rootPath), strlen(str_replace('\\', '/', $docRoot)));
        }
    }
    if ($basePath === '' || $basePath === false) {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (preg_match('#^(.*?)/(?:api|modules|templates|assets|pwa|database)/#', $script, $m)
            || preg_match('#^(.*?)/(?:index|login|verifier)\.php$#', $script, $m)) {
            $basePath = $m[1];
        }
    }
    $basePath = rtrim((string) $basePath, '/');

    return $scheme . '://' . $host . $basePath;
}

define('BASE_URL', detecter_base_url());

// ---------------------------------------------------------------------------
// Fuseau horaire et gestion des erreurs selon l'environnement
// ---------------------------------------------------------------------------
date_default_timezone_set('Africa/Kinshasa');
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'dev' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', LOGS_PATH . '/php_errors.log');

// ---------------------------------------------------------------------------
// Autoloader des classes du noyau (/core) : Database, Auth, Response...
// ---------------------------------------------------------------------------
spl_autoload_register(function (string $classe): void {
    $fichier = CORE_PATH . '/' . $classe . '.php';
    if (is_file($fichier)) {
        require_once $fichier;
    }
});

// Fonctions utilitaires globales
require_once HELPERS_PATH . '/functions.php';

// Mise à jour automatique du schéma après un déploiement (une fois par version)
if (PHP_SAPI !== 'cli') {
    Migrations::executer();
}

// ---------------------------------------------------------------------------
// Session PHP sécurisée (cookies httponly + samesite, pas en mode CLI)
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    // Chemin du cookie = chemin d'installation (ex. /ACEDE) pour rester
    // valide que l'on accède via localhost ou via l'IP du réseau local.
    $cheminCookie = parse_url(BASE_URL, PHP_URL_PATH) ?: '/';
    if ($cheminCookie === '' || $cheminCookie[0] !== '/') {
        $cheminCookie = '/';
    }
    session_set_cookie_params([
        'lifetime' => 0,                 // cookie de session (expire à la fermeture)
        'path'     => $cheminCookie,
        'domain'   => '',                // hôte courant uniquement (localhost OU IP)
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('ACEDE_SESSION');
    session_start();
}
