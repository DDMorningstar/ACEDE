<?php
/**
 * Import du référentiel territorial (database/structures.sql) dans la base
 * applicative, SANS recréer les tables :
 *   1. Rejoue structures.sql dans une base temporaire.
 *   2. Mappe les provinces par nom vers les identifiants déjà en production.
 *   3. Insère villes, territoires, communes, secteurs, chefferies dans les
 *      tables existantes en dédupliquant sur (nom, parent).
 * Usage : php database/importer_structures.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$bdTemp = 'acede_import_tmp';
$pdoTmp = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo = Database::getInstance();

// ---------------------------------------------------------------------------
// 1. Rejeu du script fourni dans une base temporaire
// ---------------------------------------------------------------------------
$sql = file_get_contents(__DIR__ . '/structures.sql');
$sql = preg_replace('/CREATE DATABASE IF NOT EXISTS `acede_membres`[^;]*;/', '', $sql);
$sql = str_replace('USE `acede_membres`;', '', $sql);

$pdoTmp->exec("DROP DATABASE IF EXISTS `$bdTemp`");
$pdoTmp->exec("CREATE DATABASE `$bdTemp` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdoTmp->exec("USE `$bdTemp`");

foreach (array_filter(array_map('trim', preg_split('/;\s*[\r\n]/', $sql))) as $instruction) {
    $lignes = array_filter(explode("\n", $instruction), fn($l) => !preg_match('/^\s*--/', $l));
    $instruction = trim(implode("\n", $lignes));
    if ($instruction === '' || preg_match('/^SELECT\b/i', $instruction)) {
        continue;
    }
    $pdoTmp->exec($instruction);
}
echo "OK   : structures.sql rejoué dans $bdTemp\n";

// ---------------------------------------------------------------------------
// 2. Correspondance des provinces par nom
// ---------------------------------------------------------------------------
$normaliser = function (string $nom): string {
    $nom = mb_strtolower(trim($nom));
    $nom = strtr($nom, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ï' => 'i', 'ô' => 'o', 'ç' => 'c', 'à' => 'a', '’' => "'"]);
    return str_replace([' ', '-'], '', $nom);
};

$provincesProd = [];
foreach ($pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL') as $p) {
    $provincesProd[$normaliser($p['nom'])] = (int) $p['id'];
}

$mapProvince = []; // id fichier -> id production
$nonTrouvees = [];
foreach ($pdoTmp->query("SELECT id, nom FROM `$bdTemp`.provinces") as $p) {
    $cle = $normaliser($p['nom']);
    if (isset($provincesProd[$cle])) {
        $mapProvince[(int) $p['id']] = $provincesProd[$cle];
    } else {
        $nonTrouvees[] = $p['nom'];
    }
}
if ($nonTrouvees) {
    echo 'ERREUR : provinces sans correspondance : ' . implode(', ', $nonTrouvees) . "\n";
    $pdoTmp->exec("DROP DATABASE `$bdTemp`");
    exit(1);
}
echo 'OK   : 26 provinces mappées sur les identifiants existants' . "\n";

// ---------------------------------------------------------------------------
// 3. Insertion dédupliquée, en transaction
// ---------------------------------------------------------------------------
$stats = ['villes' => [0, 0], 'territoires' => [0, 0], 'communes' => [0, 0], 'secteurs' => [0, 0], 'chefferies' => [0, 0]];
$pdo->beginTransaction();

try {
    // ---- Villes (parent : province) ----
    $mapVille = [];
    $chercher = $pdo->prepare('SELECT id FROM villes WHERE province_id = :p AND nom = :n AND deleted_at IS NULL');
    $inserer = $pdo->prepare('INSERT INTO villes (province_id, nom) VALUES (:p, :n)');
    foreach ($pdoTmp->query("SELECT id, province_id, nom FROM `$bdTemp`.villes") as $v) {
        $prov = $mapProvince[(int) $v['province_id']];
        $chercher->execute([':p' => $prov, ':n' => $v['nom']]);
        $existant = $chercher->fetchColumn();
        if ($existant) {
            $mapVille[(int) $v['id']] = (int) $existant;
            $stats['villes'][1]++;
        } else {
            $inserer->execute([':p' => $prov, ':n' => $v['nom']]);
            $mapVille[(int) $v['id']] = (int) $pdo->lastInsertId();
            $stats['villes'][0]++;
        }
    }

    // ---- Territoires (parent : province) ----
    $mapTerritoire = [];
    $chercher = $pdo->prepare('SELECT id FROM territoires WHERE province_id = :p AND nom = :n AND deleted_at IS NULL');
    $inserer = $pdo->prepare('INSERT INTO territoires (province_id, nom) VALUES (:p, :n)');
    foreach ($pdoTmp->query("SELECT id, province_id, nom FROM `$bdTemp`.territoires") as $t) {
        $prov = $mapProvince[(int) $t['province_id']];
        $chercher->execute([':p' => $prov, ':n' => $t['nom']]);
        $existant = $chercher->fetchColumn();
        if ($existant) {
            $mapTerritoire[(int) $t['id']] = (int) $existant;
            $stats['territoires'][1]++;
        } else {
            $inserer->execute([':p' => $prov, ':n' => $t['nom']]);
            $mapTerritoire[(int) $t['id']] = (int) $pdo->lastInsertId();
            $stats['territoires'][0]++;
        }
    }

    // ---- Communes (parent : province ; ville conservée si déjà connue) ----
    $chercher = $pdo->prepare('SELECT id FROM communes WHERE province_id = :p AND nom = :n AND deleted_at IS NULL');
    $inserer = $pdo->prepare('INSERT INTO communes (province_id, nom) VALUES (:p, :n)');
    foreach ($pdoTmp->query("SELECT province_id, nom FROM `$bdTemp`.communes") as $c) {
        $prov = $mapProvince[(int) $c['province_id']];
        $chercher->execute([':p' => $prov, ':n' => $c['nom']]);
        if ($chercher->fetchColumn()) {
            $stats['communes'][1]++;
        } else {
            $inserer->execute([':p' => $prov, ':n' => $c['nom']]);
            $stats['communes'][0]++;
        }
    }

    // ---- Secteurs et chefferies (parent : territoire remappé) ----
    foreach (['secteurs', 'chefferies'] as $table) {
        $chercher = $pdo->prepare("SELECT id FROM `$table` WHERE territoire_id = :t AND nom = :n AND deleted_at IS NULL");
        $inserer = $pdo->prepare("INSERT INTO `$table` (territoire_id, nom) VALUES (:t, :n)");
        foreach ($pdoTmp->query("SELECT territoire_id, nom FROM `$bdTemp`.`$table`") as $s) {
            $terr = $mapTerritoire[(int) $s['territoire_id']];
            $chercher->execute([':t' => $terr, ':n' => $s['nom']]);
            if ($chercher->fetchColumn()) {
                $stats[$table][1]++;
            } else {
                $inserer->execute([':t' => $terr, ':n' => $s['nom']]);
                $stats[$table][0]++;
            }
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $pdoTmp->exec("DROP DATABASE `$bdTemp`");
    echo 'ERREUR : import annulé (transaction) : ' . $e->getMessage() . "\n";
    exit(1);
}

$pdoTmp->exec("DROP DATABASE `$bdTemp`");

echo "\n=== Résultat ===\n";
foreach ($stats as $table => [$inseres, $existants]) {
    printf("%-12s : %4d inséré(s), %3d déjà présent(s)\n", $table, $inseres, $existants);
}
echo "\n=== Totaux en base ===\n";
foreach (['provinces', 'villes', 'territoires', 'communes', 'secteurs', 'chefferies'] as $table) {
    printf("%-12s : %d\n", $table, (int) $pdo->query("SELECT COUNT(*) FROM `$table` WHERE deleted_at IS NULL")->fetchColumn());
}
echo "Import terminé.\n";
