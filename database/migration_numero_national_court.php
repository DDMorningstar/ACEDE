<?php
/**
 * Migre le N° national vers le format court ACEDE-00001
 * et met à jour les paramètres de numérotation.
 *
 * Usage : php database/migration_numero_national_court.php
 */
require dirname(__DIR__) . '/config/config.php';

$pdo = Database::getInstance();
$sigle = strtoupper(trim((string) param_systeme('sigle_parti', 'ACEDE'))) ?: 'ACEDE';
$longueur = 5;

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        "UPDATE parametres_systeme SET valeur = :v WHERE cle = 'format_numero_membre'"
    );
    $stmt->execute([':v' => $sigle . '-{SEQUENCE}']);

    $stmt = $pdo->prepare(
        "UPDATE parametres_systeme SET valeur = :v WHERE cle = 'longueur_sequence_numero'"
    );
    $stmt->execute([':v' => (string) $longueur]);

    $membres = $pdo->query(
        'SELECT id, numero_national FROM membres
         WHERE numero_national IS NOT NULL AND numero_national <> "" AND deleted_at IS NULL
         ORDER BY id ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $upd = $pdo->prepare('UPDATE membres SET numero_national = :n WHERE id = :id');
    foreach ($membres as $m) {
        $ancien = (string) $m['numero_national'];
        if (preg_match('/(\d+)\s*$/', $ancien, $match)) {
            $nouveau = $sigle . '-' . str_pad((string) ((int) $match[1]), $longueur, '0', STR_PAD_LEFT);
        } else {
            $nouveau = $sigle . '-' . str_pad((string) $m['id'], $longueur, '0', STR_PAD_LEFT);
        }
        if ($nouveau !== $ancien) {
            $upd->execute([':n' => $nouveau, ':id' => $m['id']]);
            echo "Membre #{$m['id']}: {$ancien} → {$nouveau}\n";
        } else {
            echo "Membre #{$m['id']}: déjà au format {$ancien}\n";
        }
    }

    $pdo->commit();
    echo "OK — format = {$sigle}-{SEQUENCE}, longueur = {$longueur}\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'Erreur: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
