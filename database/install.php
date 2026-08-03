<?php
/**
 * ACEDE — Installation automatisée de la base de données
 *
 * Usage (CLI recommandé) :
 *   C:\wamp64\bin\php\php8.2.26\php.exe database/install.php
 *
 * Étapes :
 *   1. Connexion au serveur MySQL (identifiants du .env)
 *   2. Création de la base `acede_membres` (utf8mb4_unicode_ci)
 *   3. Exécution de schema.sql (structure) puis seed.sql (données)
 *
 * Les fichiers SQL sont découpés proprement instruction par instruction
 * (le découpage respecte les chaînes de caractères et les commentaires).
 */

require_once dirname(__DIR__) . '/config/config.php';

$estCli = (PHP_SAPI === 'cli');
$nl = $estCli ? PHP_EOL : '<br>';

// Sécurité : installation web interdite en production
if (!$estCli && APP_ENV === 'prod' && env('FORCE_INSTALL', '0') !== '1') {
    http_response_code(403);
    exit('Installation désactivée en production. Utilisez le CLI ou FORCE_INSTALL=1 temporairement.');
}

/** Affiche un message d'étape. */
function ligne(string $message): void
{
    global $nl;
    echo $message . $nl;
    if (PHP_SAPI !== 'cli') {
        @ob_flush();
        @flush();
    }
}

/**
 * Découpe un script SQL en instructions individuelles.
 * Gère les chaînes 'simples' / "doubles" (avec échappement \) et les
 * commentaires (-- ligne et /* bloc *​/), afin de ne jamais couper au
 * milieu d'une valeur contenant un point-virgule.
 *
 * @return string[] Instructions SQL prêtes à être exécutées
 */
function decouper_sql(string $sql): array
{
    $instructions = [];
    $courante = '';
    $longueur = strlen($sql);
    $dansChaine = null;   // caractère de la chaîne en cours (' ou ")
    $i = 0;

    while ($i < $longueur) {
        $c = $sql[$i];
        $suivant = $i + 1 < $longueur ? $sql[$i + 1] : '';

        if ($dansChaine !== null) {
            // À l'intérieur d'une chaîne : gérer l'échappement
            if ($c === '\\') {
                $courante .= $c . $suivant;
                $i += 2;
                continue;
            }
            if ($c === $dansChaine) {
                $dansChaine = null;
            }
            $courante .= $c;
            $i++;
            continue;
        }

        // Commentaire de ligne : -- ... (jusqu'au retour à la ligne)
        if ($c === '-' && $suivant === '-') {
            while ($i < $longueur && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }
        // Commentaire de bloc : /* ... */
        if ($c === '/' && $suivant === '*') {
            $fin = strpos($sql, '*/', $i + 2);
            $i = $fin === false ? $longueur : $fin + 2;
            continue;
        }
        // Début de chaîne
        if ($c === "'" || $c === '"') {
            $dansChaine = $c;
            $courante .= $c;
            $i++;
            continue;
        }
        // Fin d'instruction
        if ($c === ';') {
            $instruction = trim($courante);
            if ($instruction !== '') {
                $instructions[] = $instruction;
            }
            $courante = '';
            $i++;
            continue;
        }

        $courante .= $c;
        $i++;
    }

    $instruction = trim($courante);
    if ($instruction !== '') {
        $instructions[] = $instruction;
    }
    return $instructions;
}

/** Exécute toutes les instructions d'un fichier SQL sur la connexion donnée. */
function executer_fichier_sql(PDO $pdo, string $fichier): int
{
    if (!is_readable($fichier)) {
        throw new RuntimeException("Fichier introuvable : $fichier");
    }
    $instructions = decouper_sql((string) file_get_contents($fichier));
    $executees = 0;
    foreach ($instructions as $instruction) {
        $pdo->exec($instruction);
        $executees++;
    }
    return $executees;
}

// ---------------------------------------------------------------------------
// Déroulement de l'installation
// ---------------------------------------------------------------------------
ligne('=========================================');
ligne(' ACEDE — Installation de la base de données');
ligne('=========================================');

try {
    // 1. Connexion au SERVEUR (sans sélectionner de base)
    ligne("1/4  Connexion au serveur MySQL (" . DB_HOST . ':' . DB_PORT . ')...');
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    ligne('     OK — Version serveur : ' . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION));

    // 2. Création de la base
    ligne('2/4  Création de la base `' . DB_NAME . '` (utf8mb4_unicode_ci)...');
    $pdo->exec(
        'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '`
         CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    $pdo->exec('USE `' . str_replace('`', '', DB_NAME) . '`');
    ligne('     OK');

    // 3. Structure
    ligne('3/4  Exécution de schema.sql (structure des tables)...');
    $nb = executer_fichier_sql($pdo, __DIR__ . '/schema.sql');
    ligne("     OK — $nb instructions exécutées");

    // 4. Données initiales
    ligne('4/4  Exécution de seed.sql (données initiales)...');
    $nb = executer_fichier_sql($pdo, __DIR__ . '/seed.sql');
    ligne("     OK — $nb instructions exécutées");

    // Vérification finale
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    ligne('');
    ligne('INSTALLATION TERMINÉE — ' . count($tables) . ' tables créées.');
    ligne('Comptes de démonstration (mot de passe : Acede@2026!) :');
    ligne('  president / sg / admin.tshopo / ops.tshopo / admin.kinshasa / ops.kinshasa');
    ligne('Accès : ' . BASE_URL . '/connexion');
} catch (Throwable $e) {
    ligne('');
    ligne('ERREUR : ' . $e->getMessage());
    ligne('Vérifiez que MySQL de WAMP est démarré (icône verte) et que le fichier .env est correct.');
    exit(1);
}
