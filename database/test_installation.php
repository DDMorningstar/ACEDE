<?php
/**
 * ACEDE — Test d'installation (CLI)
 *
 * Usage : C:\wamp64\bin\php\php8.2.26\php.exe database/test_installation.php
 *
 * Vérifie que la base est correctement installée et que l'authentification
 * fonctionne (connexion réussie, permissions chargées, échec contrôlé).
 */

if (PHP_SAPI !== 'cli') {
    die("Ce script doit être exécuté en ligne de commande.\n");
}

require_once dirname(__DIR__) . '/config/config.php';

// Session nécessaire pour tester Auth en CLI
session_start();

$echecs = 0;

/** Affiche le résultat d'une assertion de test. */
function test(string $libelle, bool $ok): void
{
    global $echecs;
    echo($ok ? '[OK]    ' : '[ÉCHEC] ') . $libelle . PHP_EOL;
    if (!$ok) {
        $echecs++;
    }
}

echo "=== Test d'installation ACEDE ===" . PHP_EOL . PHP_EOL;

try {
    $pdo = Database::getInstance();

    // 1. Tables présentes
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    test('Base accessible, ' . count($tables) . ' tables trouvées (attendu >= 40)', count($tables) >= 40);

    // 2. Données initiales
    $attendus = [
        'pays'            => 10,
        'provinces'       => 26,
        'roles'           => 4,
        'permissions'     => 26,
        'utilisateurs'    => 6,
        'statuts_adhesion'=> 14,
        'types_structures'=> 5,
    ];
    foreach ($attendus as $table => $nombre) {
        $total = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        test("Table $table : $total lignes (attendu $nombre)", $total === $nombre);
    }

    // 3. Connexion avec un mot de passe erroné (doit échouer proprement)
    $resultat = Auth::tenterConnexion('admin.tshopo', 'MauvaisMotDePasse');
    test('Connexion refusée avec un mauvais mot de passe', $resultat['success'] === false);

    // 4. Connexion réussie (admin provincial Tshopo)
    $resultat = Auth::tenterConnexion('admin.tshopo', 'Acede@2026!');
    test('Connexion réussie pour admin.tshopo', $resultat['success'] === true);

    if ($resultat['success']) {
        $u = Auth::utilisateur();
        test('Province de session = Tshopo (id 25)', ($u['province_id'] ?? null) === 25);
        test('Rôle admin_provincial chargé', Auth::aRole('admin_provincial'));
        test('Permissions chargées (' . count($u['permissions']) . ')', count($u['permissions']) === 17);
        test('Peut valider les membres (membres.valider)', Auth::peut('membres.valider'));
        test('Ne peut PAS modifier les paramètres (parametres.modifier)', !Auth::peut('parametres.modifier'));
        test('Restriction provinciale active (provinceAutorisee = 25)', Auth::provinceAutorisee() === 25);
    }

    // 5. Connexion du Président-fondateur : portée nationale, tout permis
    $resultat = Auth::tenterConnexion('president', 'Acede@2026!');
    test('Connexion réussie pour president', $resultat['success'] === true);
    if ($resultat['success']) {
        test('Portée nationale (aucune restriction de province)', Auth::provinceAutorisee() === null);
        test('Possède les 26 permissions', count(Auth::utilisateur()['permissions']) === 26);
    }

    // 6. Traçabilité
    $nbAudit = (int) $pdo->query('SELECT COUNT(*) FROM journaux_audit')->fetchColumn();
    test("Journal d'audit alimenté ($nbAudit entrées)", $nbAudit >= 2);
    $nbTentatives = (int) $pdo->query('SELECT COUNT(*) FROM tentatives_connexion')->fetchColumn();
    test("Tentatives de connexion tracées ($nbTentatives)", $nbTentatives >= 3);
    $nbSessions = (int) $pdo->query('SELECT COUNT(*) FROM sessions_utilisateurs')->fetchColumn();
    test("Sessions utilisateurs tracées ($nbSessions)", $nbSessions >= 2);

    echo PHP_EOL . ($echecs === 0
        ? 'TOUS LES TESTS SONT PASSÉS.'
        : "$echecs test(s) en échec.") . PHP_EOL;
    exit($echecs === 0 ? 0 : 1);
} catch (Throwable $e) {
    echo PHP_EOL . 'ERREUR FATALE : ' . $e->getMessage() . PHP_EOL;
    exit(1);
}
