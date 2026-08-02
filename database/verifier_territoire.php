<?php
/**
 * Vérification des tables territoriales : effectifs, relations et orphelins.
 * Usage : php database/verifier_territoire.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();

$attendus = [
    'provinces'   => 26,
    'villes'      => 34, // 33 du référentiel + la ville de Kinshasa (ville-province)
    'territoires' => 145,
    'communes'    => 313,
    'secteurs'    => 477,
    'chefferies'  => 259,
];

echo "=== Effectifs ===\n";
foreach ($attendus as $table => $attendu) {
    try {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        $etat = $n === $attendu ? 'OK' : "ECART (attendu $attendu)";
        printf("%-13s : %5d  %s\n", $table, $n, $etat);
    } catch (Throwable $e) {
        printf("%-13s : TABLE ABSENTE\n", $table);
    }
}

echo "\n=== Colonnes de rattachement ===\n";
$colonnes = $pdo->query(
    "SELECT TABLE_NAME, COLUMN_NAME
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME IN ('villes','territoires','communes','secteurs','chefferies')
       AND COLUMN_NAME LIKE '%_id'
     ORDER BY TABLE_NAME, COLUMN_NAME"
)->fetchAll(PDO::FETCH_ASSOC);
foreach ($colonnes as $c) {
    printf("%-13s . %s\n", $c['TABLE_NAME'], $c['COLUMN_NAME']);
}

echo "\n=== Clés étrangères déclarées ===\n";
$fks = $pdo->query(
    "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
     FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME IN ('villes','territoires','communes','secteurs','chefferies')
       AND REFERENCED_TABLE_NAME IS NOT NULL
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_ASSOC);
if (!$fks) {
    echo "(aucune clé étrangère déclarée)\n";
}
foreach ($fks as $fk) {
    printf("%-13s . %-14s -> %s.%s\n", $fk['TABLE_NAME'], $fk['COLUMN_NAME'], $fk['REFERENCED_TABLE_NAME'], $fk['REFERENCED_COLUMN_NAME']);
}

echo "\n=== Intégrité (lignes orphelines) ===\n";
$verifs = [
    ['villes',      'province_id',   'provinces'],
    ['territoires', 'province_id',   'provinces'],
    ['communes',    'province_id',   'provinces'],
    ['secteurs',    'territoire_id', 'territoires'],
    ['chefferies',  'territoire_id', 'territoires'],
];

// Cohérence commune -> ville : si une ville est renseignée, elle doit être dans la même province
$n = (int) $pdo->query(
    'SELECT COUNT(*) FROM communes c INNER JOIN villes v ON v.id = c.ville_id
     WHERE v.province_id <> c.province_id'
)->fetchColumn();
printf("%-13s . %-14s : %s\n", 'communes', 'ville/province', $n === 0 ? 'OK (cohérent)' : "$n INCOHERENCE(S)");
foreach ($verifs as [$table, $colonne, $parent]) {
    try {
        $n = (int) $pdo->query(
            "SELECT COUNT(*) FROM `$table` t
             WHERE t.`$colonne` IS NULL
                OR NOT EXISTS (SELECT 1 FROM `$parent` p WHERE p.id = t.`$colonne`)"
        )->fetchColumn();
        printf("%-13s . %-14s : %s\n", $table, $colonne, $n === 0 ? 'OK (0 orphelin)' : "$n ORPHELIN(S)");
    } catch (Throwable $e) {
        printf("%-13s . %-14s : ERREUR (%s)\n", $table, $colonne, $e->getMessage());
    }
}
