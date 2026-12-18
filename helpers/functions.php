<?php
/**
 * ACEDE — Fonctions utilitaires globales
 */

/**
 * Échappe une valeur pour un affichage HTML sûr.
 * À utiliser systématiquement pour toute sortie de données.
 */
function e($valeur): string
{
    return htmlspecialchars((string) ($valeur ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Nettoie une chaîne saisie par l'utilisateur (espaces, caractères de contrôle). */
function nettoyer(string $valeur): string
{
    $valeur = trim($valeur);
    // Supprimer les caractères de contrôle invisibles (sauf retours à la ligne)
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $valeur) ?? '';
}

/**
 * Lit le corps JSON de la requête (pour les appels AJAX en application/json).
 * Retourne un tableau vide si le corps est absent ou invalide.
 */
function lire_json_requete(): array
{
    $brut = file_get_contents('php://input');
    if ($brut === false || $brut === '') {
        return [];
    }
    $donnees = json_decode($brut, true);
    return is_array($donnees) ? $donnees : [];
}

/**
 * Valide la présence de champs obligatoires dans un tableau de données.
 *
 * @param array $donnees Données reçues
 * @param array $champs  Liste ['champ' => 'Libellé lisible']
 * @return array Erreurs sous la forme ['champ' => 'message'] (vide si OK)
 */
function valider_requis(array $donnees, array $champs): array
{
    $erreurs = [];
    foreach ($champs as $champ => $libelle) {
        if (!isset($donnees[$champ]) || trim((string) $donnees[$champ]) === '') {
            $erreurs[$champ] = 'Le champ « ' . $libelle . ' » est obligatoire.';
        }
    }
    return $erreurs;
}

/**
 * URL d'un fichier statique (CSS/JS) avec sa date de modification en
 * paramètre : chaque déploiement change l'URL, ce qui oblige les
 * navigateurs à recharger le fichier au lieu de garder l'ancien en cache
 * (le serveur autorise 7 jours de cache sur les assets).
 */
function asset_url(string $chemin): string
{
    $chemin = ltrim($chemin, '/');
    $absolu = ROOT_PATH . '/' . $chemin;
    $version = is_file($absolu) ? (string) filemtime($absolu) : '0';
    return BASE_URL . '/' . $chemin . '?v=' . $version;
}

/**
 * Catégories de membre (code stocké en base => libellé affiché).
 * Toute nouvelle catégorie doit aussi être ajoutée à l'ENUM membres.categorie.
 */
function categories_membre(): array
{
    return [
        'sympathisant' => 'Sympathisant',
        'effectif'  => 'Membre effectif',
        'cadre'     => 'Cadre',
        'fondateur' => 'Membre fondateur',
        'honneur'   => 'Membre d\'honneur',
        'autorite_morale' => 'Autorité morale',
    ];
}

/** Libellé d'une catégorie de membre (« Membre effectif » par défaut). */
function libelle_categorie_membre(?string $code): string
{
    $categories = categories_membre();
    return $categories[$code ?? ''] ?? $categories['effectif'];
}

/** Adresse IP réelle du client (gère les proxys courants). */
function client_ip(): ?string
{
    // Par défaut : REMOTE_ADDR, la seule valeur que le client ne peut pas
    // falsifier (sur Hostinger, le serveur y place déjà l'IP réelle).
    // Derrière un proxy de confiance, définir dans .env par exemple
    // TRUSTED_PROXY_HEADER=HTTP_X_FORWARDED_FOR : on prend alors l'adresse
    // la plus à droite, ajoutée par le proxy (celles de gauche sont
    // fournies par le client et ne sont pas fiables).
    $entete = trim((string) env('TRUSTED_PROXY_HEADER', ''));
    if ($entete !== '' && !empty($_SERVER[$entete])) {
        $liste = array_map('trim', explode(',', (string) $_SERVER[$entete]));
        $ip = end($liste);
        if ($ip !== false && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

/**
 * Détecte le type d'appareil, le navigateur et le système d'exploitation
 * à partir du user-agent (détection simple, suffisante pour l'audit).
 *
 * @return array{appareil:string, navigateur:string, systeme:string}
 */
function detecter_appareil(string $userAgent): array
{
    $ua = strtolower($userAgent);

    if (preg_match('/ipad|tablet|kindle|playbook|silk/', $ua)) {
        $appareil = 'Tablette';
    } elseif (preg_match('/mobile|iphone|ipod|android.*mobile|blackberry|opera mini/', $ua)) {
        $appareil = 'Mobile';
    } elseif ($ua === '') {
        $appareil = 'Inconnu';
    } else {
        $appareil = 'Ordinateur';
    }

    if (strpos($ua, 'edg') !== false) {
        $navigateur = 'Edge';
    } elseif (strpos($ua, 'opr') !== false || strpos($ua, 'opera') !== false) {
        $navigateur = 'Opera';
    } elseif (strpos($ua, 'chrome') !== false) {
        $navigateur = 'Chrome';
    } elseif (strpos($ua, 'safari') !== false) {
        $navigateur = 'Safari';
    } elseif (strpos($ua, 'firefox') !== false) {
        $navigateur = 'Firefox';
    } else {
        $navigateur = 'Inconnu';
    }

    if (strpos($ua, 'windows') !== false) {
        $systeme = 'Windows';
    } elseif (strpos($ua, 'android') !== false) {
        $systeme = 'Android';
    } elseif (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false || strpos($ua, 'ios') !== false) {
        $systeme = 'iOS';
    } elseif (strpos($ua, 'mac os') !== false || strpos($ua, 'macintosh') !== false) {
        $systeme = 'macOS';
    } elseif (strpos($ua, 'linux') !== false) {
        $systeme = 'Linux';
    } else {
        $systeme = 'Inconnu';
    }

    return ['appareil' => $appareil, 'navigateur' => $navigateur, 'systeme' => $systeme];
}

/** Formate une date (Y-m-d) en français : 02/08/2026. */
function format_date_fr(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : '—';
}

/** Formate une date-heure en français : 02/08/2026 à 17h30. */
function format_datetime_fr(?string $dateTime): string
{
    if (empty($dateTime)) {
        return '—';
    }
    $ts = strtotime($dateTime);
    return $ts ? date('d/m/Y \à H\hi', $ts) : '—';
}

/** Formate un nombre en français : 12 345. */
function format_nombre_fr($nombre, int $decimales = 0): string
{
    return number_format((float) $nombre, $decimales, ',', ' ');
}

/**
 * Lit un paramètre système depuis la table parametres_systeme
 * (avec petit cache statique pour éviter les requêtes répétées).
 */
function param_systeme(string $cle, $defaut = null)
{
    static $cache = [];
    if (!array_key_exists($cle, $cache)) {
        try {
            $stmt = Database::getInstance()->prepare('SELECT valeur FROM parametres_systeme WHERE cle = :cle');
            $stmt->execute([':cle' => $cle]);
            $valeur = $stmt->fetchColumn();
            $cache[$cle] = $valeur !== false ? $valeur : $defaut;
        } catch (Throwable $e) {
            return $defaut;
        }
    }
    return $cache[$cle];
}

/**
 * Paramètres de pagination lus depuis la requête GET (bornés côté serveur).
 *
 * @return array{page:int, par_page:int, offset:int}
 */
function pagination_params(int $parPageDefaut = 20, int $parPageMax = 100): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $parPage = (int) ($_GET['par_page'] ?? $parPageDefaut);
    $parPage = max(5, min($parPageMax, $parPage));
    return ['page' => $page, 'par_page' => $parPage, 'offset' => ($page - 1) * $parPage];
}

/**
 * Empêche qu'une cellule soit interprétée comme une formule par Excel /
 * LibreOffice (injection CSV) : préfixe d'une apostrophe les valeurs qui
 * commencent par = @ tabulation ou retour chariot, ainsi que + et - sauf
 * pour les nombres et numéros de téléphone (ex. +243 81 000 0001, -12,5).
 */
function csv_neutraliser($valeur)
{
    if (!is_string($valeur) || $valeur === '') {
        return $valeur;
    }
    $premier = $valeur[0];
    if (in_array($premier, ['=', '@', "\t", "\r"], true)) {
        return "'" . $valeur;
    }
    if (($premier === '+' || $premier === '-') && !preg_match('/^[+-][\d\s.,()]*$/', $valeur)) {
        return "'" . $valeur;
    }
    return $valeur;
}

/**
 * Envoie un fichier CSV (UTF-8 avec BOM, séparateur ;) et stoppe le script.
 *
 * @param string   $nomFichier Nom du fichier proposé au téléchargement
 * @param array    $entetes    Ligne d'en-têtes
 * @param iterable $lignes     Lignes de données (tableaux indexés)
 */
function exporter_csv(string $nomFichier, array $entetes, iterable $lignes): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
    header('Cache-Control: no-store');
    $sortie = fopen('php://output', 'w');
    // BOM UTF-8 pour une ouverture correcte dans Excel
    fwrite($sortie, "\xEF\xBB\xBF");
    fputcsv($sortie, $entetes, ';');
    foreach ($lignes as $ligne) {
        fputcsv($sortie, array_map('csv_neutraliser', (array) $ligne), ';');
    }
    fclose($sortie);
    exit;
}

/**
 * Génère un numéro séquentiel unique du type PREFIXE-ANNEE-SEQUENCE en se
 * basant sur le maximum existant dans une colonne (à appeler dans une
 * transaction pour éviter les doublons en cas d'accès concurrents).
 */
function generer_numero(PDO $pdo, string $table, string $colonne, string $prefixe, int $longueurSequence = 6): string
{
    $annee = (string) param_systeme('annee_exercice', date('Y'));
    $motif = $prefixe . '-' . $annee . '-%';
    $stmt = $pdo->prepare(
        "SELECT MAX(CAST(SUBSTRING_INDEX($colonne, '-', -1) AS UNSIGNED))
         FROM $table WHERE $colonne LIKE :motif FOR UPDATE"
    );
    $stmt->execute([':motif' => $motif]);
    $suivant = ((int) $stmt->fetchColumn()) + 1;
    return $prefixe . '-' . $annee . '-' . str_pad((string) $suivant, $longueurSequence, '0', STR_PAD_LEFT);
}

/**
 * N° national membre court et lisible : ACEDE-00001
 * (sigle + séquence, sans RDC ni année).
 */
function generer_numero_national_membre(PDO $pdo): string
{
    $sigle = strtoupper(trim((string) param_systeme('sigle_parti', 'ACEDE')));
    if ($sigle === '') {
        $sigle = 'ACEDE';
    }
    $longueur = (int) param_systeme('longueur_sequence_numero', 5);
    $longueur = max(3, min(6, $longueur));

    $stmt = $pdo->query(
        "SELECT MAX(CAST(SUBSTRING_INDEX(numero_national, '-', -1) AS UNSIGNED))
         FROM membres
         WHERE numero_national IS NOT NULL AND numero_national <> '' AND deleted_at IS NULL
         FOR UPDATE"
    );
    $suivant = ((int) $stmt->fetchColumn()) + 1;

    return $sigle . '-' . str_pad((string) $suivant, $longueur, '0', STR_PAD_LEFT);
}

/**
 * Crée une notification pour un utilisateur (jamais bloquant).
 */
function notifier(?int $utilisateurId, string $titre, ?string $message = null, string $type = 'info', ?string $lien = null): void
{
    if (!$utilisateurId) {
        return;
    }
    try {
        $stmt = Database::getInstance()->prepare(
            'INSERT INTO notifications (utilisateur_id, titre, message, type, lien)
             VALUES (:uid, :titre, :message, :type, :lien)'
        );
        $stmt->execute([
            ':uid' => $utilisateurId,
            ':titre' => mb_substr($titre, 0, 150),
            ':message' => $message,
            ':type' => $type,
            ':lien' => $lien,
        ]);
    } catch (Throwable $e) {
        error_log('[NOTIF] ' . $e->getMessage());
    }
}

/**
 * Construit une URL absolue du projet (chemins propres, compatibles WAMP /ACEDE).
 * Ex. url('membres') → http://localhost/ACEDE/membres
 */
function url(string $chemin = '', array $query = []): string
{
    $chemin = trim($chemin);
    if ($chemin === '' || $chemin === '/') {
        $path = '/tableau-de-bord';
    } else {
        $path = '/' . ltrim($chemin, '/');
        $path = rtrim($path, '/') ?: '/tableau-de-bord';
    }

    $absolu = rtrim(BASE_URL, '/') . $path;
    if ($query !== []) {
        $absolu .= (strpos($absolu, '?') !== false ? '&' : '?') . http_build_query($query);
    }
    return $absolu;
}

/**
 * Résout une route nommée (config/routes.php).
 * Ex. route('membres.imprimer', ['id' => 8])
 */
function route(string $nom, array $params = []): string
{
    static $routes = null;
    if ($routes === null) {
        $fichier = ROOT_PATH . '/config/routes.php';
        $routes = is_file($fichier) ? require $fichier : [];
    }

    if (!isset($routes[$nom])) {
        return url($nom);
    }

    $modele = $routes[$nom];
    $path = $modele;
    foreach ($params as $cle => $valeur) {
        $path = str_replace('{' . $cle . '}', rawurlencode((string) $valeur), $path);
    }
    // Placeholders non fournis → retirés proprement
    $path = preg_replace('#/\{[a-zA-Z_]+\}#', '', $path);
    if (!is_string($path) || $path === '') {
        $path = $modele;
    }

    $query = [];
    foreach ($params as $cle => $valeur) {
        if (strpos($modele, '{' . $cle . '}') === false) {
            $query[$cle] = $valeur;
        }
    }

    return url(ltrim($path, '/'), $query);
}

/** Redirige vers une URL, un chemin propre ou une route nommée, puis stoppe. */
function rediriger(string $cible): void
{
    if (preg_match('#^https?://#i', $cible)) {
        $url = $cible;
    } elseif (isset($cible[0]) && $cible[0] === '/') {
        $url = url(ltrim($cible, '/'));
    } elseif (substr($cible, -4) === '.php' || strpos($cible, '/') !== false) {
        // Compat : anciennes cibles login.php, modules/membres/index.php
        $map = [
            'login.php' => 'login',
            'index.php' => 'dashboard',
            'verifier.php' => 'verifier',
            'modules/membres/index.php' => 'membres',
            'modules/adhesions/index.php' => 'adhesions',
            'modules/adhesions/formulaire.php' => 'adhesions.formulaire',
            'modules/validation/index.php' => 'validation',
            'modules/cartes/index.php' => 'cartes',
            'modules/structures/index.php' => 'structures',
            'modules/territoire/index.php' => 'territoire',
            'modules/utilisateurs/index.php' => 'utilisateurs',
            'modules/rapports/index.php' => 'rapports',
            'modules/audit/index.php' => 'audit',
            'modules/parametres/index.php' => 'parametres',
            'modules/profil/index.php' => 'profil',
        ];
        $cle = ltrim($cible, '/');
        $url = isset($map[$cle]) ? route($map[$cle]) : url($cle);
    } else {
        $url = route($cible);
    }

    header('Location: ' . $url);
    exit;
}

/** Mélange une couleur hexadécimale avec une autre (facteur 0 → couleur, 1 → cible). */
function melanger_couleur(string $hex, string $cibleHex, float $facteur): string
{
    $hex = ltrim($hex, '#');
    $cible = ltrim($cibleHex, '#');
    if (strlen($hex) !== 6 || strlen($cible) !== 6) {
        return '#' . $hex;
    }
    $resultat = '#';
    for ($i = 0; $i < 3; $i++) {
        $a = hexdec(substr($hex, $i * 2, 2));
        $b = hexdec(substr($cible, $i * 2, 2));
        $resultat .= str_pad(dechex((int) round($a + ($b - $a) * $facteur)), 2, '0', STR_PAD_LEFT);
    }
    return $resultat;
}

/** Convertit #RRGGBB en chaîne « r, g, b » (pour rgba / variables Bootstrap). */
function hex_vers_rgb(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) {
        return '0, 51, 160';
    }
    return hexdec(substr($hex, 0, 2)) . ', '
        . hexdec(substr($hex, 2, 2)) . ', '
        . hexdec(substr($hex, 4, 2));
}

/**
 * Couleurs d'apparence (paramètres système), normalisées et validées.
 *
 * @return array{principale:string,secondaire:string,accent:string,primaire_fonce:string,primaire_clair:string,sidebar:string,primaire_rgb:string,accent_rgb:string}
 */
function couleurs_apparence(): array
{
    $valide = fn (?string $c) => is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c);
    $principale = (string) param_systeme('couleur_principale', '#0033a0');
    $secondaire = (string) param_systeme('couleur_secondaire', '#ffd100');
    $accent = (string) param_systeme('couleur_accent', '#ce1126');
    if (!$valide($principale)) { $principale = '#0033a0'; }
    if (!$valide($secondaire)) { $secondaire = '#ffd100'; }
    if (!$valide($accent)) { $accent = '#ce1126'; }
    $principale = strtolower($principale);
    $secondaire = strtolower($secondaire);
    $accent = strtolower($accent);

    return [
        'principale'      => $principale,
        'secondaire'      => $secondaire,
        'accent'          => $accent,
        'primaire_fonce'  => melanger_couleur($principale, '#000000', 0.3),
        'primaire_clair'  => melanger_couleur($principale, '#ffffff', 0.9),
        'sidebar'         => melanger_couleur($principale, '#000000', 0.45),
        'primaire_rgb'    => hex_vers_rgb($principale),
        'accent_rgb'      => hex_vers_rgb($accent),
    ];
}

/**
 * Favicon, apple-touch-icon, Open Graph et meta theme-color
 * (à placer tôt dans le <head>).
 */
function branding_head(?string $titrePage = null): string
{
    $sigle = (string) (param_systeme('sigle_parti', 'ACEDE') ?: 'ACEDE');
    $nomParti = (string) (param_systeme('nom_parti', APP_NAME) ?: APP_NAME);
    $titre = $titrePage !== null ? $titrePage . ' — ' . $sigle : $sigle;
    $couleurs = couleurs_apparence();

    $logo = param_systeme('logo_parti');
    $logoUrl = null;
    if ($logo !== null && is_file(ROOT_PATH . '/' . ltrim($logo, '/'))) {
        $logoUrl = BASE_URL . '/' . ltrim($logo, '/') . '?v=' . filemtime(ROOT_PATH . '/' . ltrim($logo, '/'));
    }
    if ($logoUrl !== null) {
        $html = '<link rel="icon" href="' . e($logoUrl) . '">' . "\n"
            . '    <link rel="apple-touch-icon" href="' . e($logoUrl) . '">' . "\n";
    } else {
        $html = '<link rel="icon" type="image/png" href="' . e(BASE_URL) . '/assets/img/icons/icon-96.png">' . "\n"
            . '    <link rel="apple-touch-icon" href="' . e(BASE_URL) . '/assets/img/icons/icon-192.png">' . "\n";
        $logoUrl = BASE_URL . '/assets/img/icons/icon-192.png';
    }

    $html .= '    <meta property="og:type" content="website">' . "\n"
        . '    <meta property="og:site_name" content="' . e($nomParti) . '">' . "\n"
        . '    <meta property="og:title" content="' . e($titre) . '">' . "\n"
        . '    <meta property="og:image" content="' . e($logoUrl) . '">' . "\n"
        . '    <meta name="theme-color" content="' . e($couleurs['principale']) . '">' . "\n"
        . '    <meta name="acede-couleur-primaire" content="' . e($couleurs['principale']) . '">' . "\n"
        . '    <meta name="acede-couleur-secondaire" content="' . e($couleurs['secondaire']) . '">' . "\n"
        . '    <meta name="acede-couleur-accent" content="' . e($couleurs['accent']) . '">' . "\n";

    return $html;
}

/**
 * Surcharge CSS des couleurs du thème (ACEDE + Bootstrap).
 * À placer APRÈS app.css pour l'emporter sur les valeurs par défaut.
 */
function branding_styles(): string
{
    $c = couleurs_apparence();
    $clairSombre = melanger_couleur($c['principale'], '#000000', 0.75);

    return '<style id="acede-branding">'
        . ':root{'
        . '--acede-primaire:' . e($c['principale']) . ';'
        . '--acede-primaire-fonce:' . e($c['primaire_fonce']) . ';'
        . '--acede-primaire-clair:' . e($c['primaire_clair']) . ';'
        . '--acede-secondaire:' . e($c['secondaire']) . ';'
        . '--acede-accent:' . e($c['accent']) . ';'
        . '--acede-primaire-rgb:' . e($c['primaire_rgb']) . ';'
        . '--acede-accent-rgb:' . e($c['accent_rgb']) . ';'
        . '--surface-sidebar:' . e($c['sidebar']) . ';'
        // Bootstrap 5 — boutons, liens, focus, pagination, etc.
        . '--bs-primary:' . e($c['principale']) . ';'
        . '--bs-primary-rgb:' . e($c['primaire_rgb']) . ';'
        . '--bs-link-color:' . e($c['principale']) . ';'
        . '--bs-link-hover-color:' . e($c['primaire_fonce']) . ';'
        . '--bs-link-color-rgb:' . e($c['primaire_rgb']) . ';'
        . '--bs-focus-ring-color:rgba(' . e($c['primaire_rgb']) . ',.25);'
        . '}'
        . '[data-theme="dark"]{--acede-primaire-clair:' . e($clairSombre) . ';}'
        . '.btn-primary{--bs-btn-bg:' . e($c['principale']) . ';--bs-btn-border-color:' . e($c['principale']) . ';'
        . '--bs-btn-hover-bg:' . e($c['primaire_fonce']) . ';--bs-btn-hover-border-color:' . e($c['primaire_fonce']) . ';'
        . '--bs-btn-active-bg:' . e($c['primaire_fonce']) . ';--bs-btn-active-border-color:' . e($c['primaire_fonce']) . ';'
        . '--bs-btn-disabled-bg:' . e($c['principale']) . ';--bs-btn-disabled-border-color:' . e($c['principale']) . ';}'
        . '.btn-outline-primary{--bs-btn-color:' . e($c['principale']) . ';--bs-btn-border-color:' . e($c['principale']) . ';'
        . '--bs-btn-hover-bg:' . e($c['principale']) . ';--bs-btn-hover-border-color:' . e($c['principale']) . ';'
        . '--bs-btn-active-bg:' . e($c['principale']) . ';--bs-btn-active-border-color:' . e($c['principale']) . ';'
        . '--bs-btn-disabled-color:' . e($c['principale']) . ';--bs-btn-disabled-border-color:' . e($c['principale']) . ';}'
        . '.form-control:focus,.form-select:focus{border-color:' . e($c['principale']) . ';'
        . 'box-shadow:0 0 0 .25rem rgba(' . e($c['primaire_rgb']) . ',.25);}'
        . '.form-check-input:checked{background-color:' . e($c['principale']) . ';border-color:' . e($c['principale']) . ';}'
        . '.form-check-input:focus{border-color:' . e($c['principale']) . ';'
        . 'box-shadow:0 0 0 .25rem rgba(' . e($c['primaire_rgb']) . ',.25);}'
        . '.nav-pills .nav-link.active,.page-item.active .page-link{background-color:' . e($c['principale']) . ';'
        . 'border-color:' . e($c['principale']) . ';}'
        . '.page-link{color:' . e($c['principale']) . ';}'
        . '.page-link:hover{color:' . e($c['primaire_fonce']) . ';}'
        . '.text-primary{color:' . e($c['principale']) . '!important;}'
        . '.bg-primary{background-color:' . e($c['principale']) . '!important;}'
        . '.border-primary{border-color:' . e($c['principale']) . '!important;}'
        . '</style>';
}
