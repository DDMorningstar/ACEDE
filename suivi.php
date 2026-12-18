<?php
/**
 * ACEDE — Page PUBLIQUE de suivi d'une demande d'adhésion
 * https://acede.cloud/suivi
 *
 * Le demandeur saisit son numéro de dossier ET le téléphone donné lors de la
 * demande. Seul l'état du dossier est affiché (aucune donnée personnelle
 * au-delà du prénom). Tentatives limitées par session et journalisées.
 */
require_once __DIR__ . '/config/config.php';

$nomParti = (string) param_systeme('nom_parti', 'ACEDE');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$couleur = (string) param_systeme('couleur_principale', '#0d47a1');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $couleur)) { $couleur = '#0d47a1'; }
$logoParti = param_systeme('logo_parti');
$logoUrl = ($logoParti && is_file(ROOT_PATH . '/' . ltrim((string) $logoParti, '/')))
    ? BASE_URL . '/' . ltrim((string) $logoParti, '/') : null;

$dossier = strtoupper(trim(substr((string) ($_POST['dossier'] ?? $_GET['dossier'] ?? ''), 0, 40)));
$resultat = null;
$erreur = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Limite : 10 recherches par quart d'heure et par session
    $tentatives = array_filter($_SESSION['suivi_tentatives'] ?? [], fn ($t) => $t > time() - 900);
    if (!Csrf::verifier($_POST['_csrf'] ?? null)) {
        $erreur = 'La page a expiré. Rechargez-la puis recommencez.';
    } elseif (count($tentatives) >= 10) {
        $erreur = 'Trop de recherches. Réessayez dans un quart d\'heure.';
    } else {
        $tentatives[] = time();
        $_SESSION['suivi_tentatives'] = array_values($tentatives);
        $telephone = preg_replace('/\D/', '', (string) ($_POST['telephone'] ?? ''));
        if ($dossier === '' || strlen($telephone) < 9) {
            $erreur = 'Indiquez votre numéro de dossier et votre numéro de téléphone.';
        } else {
            try {
                $pdo = Database::getInstance();
                $stmt = $pdo->prepare(
                    "SELECT a.numero_dossier, a.soumis_le, a.updated_at, s.code, s.libelle, s.couleur,
                            m.id AS membre_id, m.prenom, m.nom, m.numero_national
                     FROM adhesions a
                     INNER JOIN membres m ON m.id = a.membre_id AND m.deleted_at IS NULL
                     LEFT JOIN statuts_adhesion s ON s.id = a.statut_id
                     WHERE a.numero_dossier = :dossier
                       AND EXISTS (SELECT 1 FROM membre_contacts mc
                                   WHERE mc.membre_id = m.id AND mc.deleted_at IS NULL
                                     AND mc.type IN ('telephone', 'whatsapp')
                                     AND RIGHT(REPLACE(REPLACE(REPLACE(mc.valeur, '+', ''), ' ', ''), '-', ''), 9) = :tel)
                     LIMIT 1"
                );
                $stmt->execute([':dossier' => $dossier, ':tel' => substr($telephone, -9)]);
                $resultat = $stmt->fetch() ?: null;
                if ($resultat) {
                    $stmt = $pdo->prepare(
                        "SELECT statut FROM cartes_membres WHERE membre_id = ? AND deleted_at IS NULL
                         AND statut NOT IN ('annulee', 'remplacee') ORDER BY id DESC LIMIT 1"
                    );
                    $stmt->execute([$resultat['membre_id']]);
                    $resultat['carte'] = $stmt->fetchColumn() ?: null;
                } else {
                    $erreur = 'Aucune demande ne correspond à ce numéro de dossier et ce téléphone.';
                }
                Audit::log('adhesions', 'suivi_public', 'adhesions', null, null,
                    ['dossier' => $dossier, 'trouve' => (bool) $resultat, 'ip' => client_ip()]);
            } catch (Throwable $e) {
                error_log('[suivi.php] ' . $e->getMessage());
                $erreur = 'Service momentanément indisponible.';
            }
        }
    }
}

// Étapes affichées au demandeur
$etapes = ['Demande reçue', 'Vérification', 'Validation', 'Carte de membre'];
$etape = 0;
$message = '';
if ($resultat) {
    $code = (string) $resultat['code'];
    if (in_array($code, ['en_verification', 'retourne_correction', 'corrige', 'incomplet'], true)) { $etape = 1; }
    if (in_array($code, ['valide_provincial', 'attente_validation_nationale'], true)) { $etape = 2; }
    if ($code === 'valide_national') { $etape = $resultat['carte'] ? 3 : 2; }
    $message = [
        'brouillon' => 'Votre demande est enregistrée et sera bientôt transmise.',
        'soumis' => 'Votre demande est arrivée. Elle sera vérifiée par votre fédération.',
        'incomplet' => 'Il manque des informations : votre fédération va vous contacter.',
        'en_verification' => 'Votre fédération vérifie votre demande.',
        'retourne_correction' => 'Votre dossier est en cours de correction par votre fédération.',
        'corrige' => 'Votre dossier corrigé est en cours de vérification.',
        'valide_provincial' => 'Votre demande est validée par votre fédération provinciale.',
        'attente_validation_nationale' => 'Votre demande attend la validation nationale.',
        'valide_national' => 'Félicitations ! Vous êtes membre de l\'' . $sigle . '.',
        'rejete' => 'Votre demande n\'a pas été retenue. Rapprochez-vous de votre fédération.',
    ][$code] ?? 'Votre demande est en cours de traitement.';
    if ($code === 'valide_national' && $resultat['carte']) {
        $message .= ' ' . ($resultat['carte'] === 'delivree' ? 'Votre carte de membre vous a été remise.'
            : 'Votre carte de membre est en préparation : votre fédération vous contactera pour la remise.');
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivre ma demande d'adhésion — <?= e($sigle) ?></title>
    <meta name="robots" content="noindex">
    <link rel="manifest" href="<?= e(asset_url('pwa/manifest.json')) ?>">
    <?php if ($logoUrl): ?><link rel="icon" href="<?= e($logoUrl) ?>"><?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --principale: <?= e($couleur) ?>; }
        body { background: #f2f5fa; }
        .bandeau { background: linear-gradient(135deg, var(--principale), #08254f); color: #fff; padding: 28px 16px 60px; }
        .bandeau img { width: 64px; height: 64px; object-fit: contain; background: #fff; border-radius: 50%; padding: 4px; }
        .tricolore { height: 5px; background: linear-gradient(90deg, #007fff 33%, #f7d618 33% 66%, #ce1021 66%); }
        .carte-form { max-width: 560px; margin: -40px auto 32px; background: #fff; border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,.08); }
        .btn-principal { background: var(--principale); border-color: var(--principale); color: #fff; }
        .btn-principal:hover { filter: brightness(1.1); color: #fff; }
        .frise { display: flex; justify-content: space-between; position: relative; margin: 24px 0 8px; }
        .frise::before { content: ''; position: absolute; top: 15px; left: 12%; right: 12%; height: 3px; background: #dde3ee; }
        .frise div { text-align: center; flex: 1; position: relative; font-size: .78rem; color: #8a94a6; }
        .frise span { width: 32px; height: 32px; border-radius: 50%; background: #dde3ee; color: #fff; display: grid; place-items: center; margin: 0 auto 6px; }
        .frise .fait span { background: #198754; } .frise .fait { color: #198754; font-weight: 600; }
        .frise .actuel span { background: var(--principale); } .frise .actuel { color: var(--principale); font-weight: 700; }
        .frise .rejet span { background: #dc3545; } .frise .rejet { color: #dc3545; font-weight: 700; }
    </style>
</head>
<body>
<header class="bandeau text-center">
    <?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Logo <?= e($sigle) ?>" class="mb-2"><?php endif; ?>
    <h1 class="h4 fw-bold mb-1">Suivre ma demande d'adhésion</h1>
    <div class="small opacity-75"><?= e($nomParti) ?></div>
</header>
<div class="tricolore"></div>

<main class="carte-form p-4">
    <?php if ($resultat): ?>
        <div class="text-center">
            <div class="small text-muted">Dossier <?= e($resultat['numero_dossier']) ?></div>
            <h2 class="h5 fw-bold mt-1">Bonjour <?= e($resultat['prenom'] ?: $resultat['nom']) ?></h2>
            <div class="frise">
                <?php foreach ($etapes as $i => $libelle):
                    $classe = $resultat['code'] === 'rejete' ? ($i === 2 ? 'rejet' : ($i < 2 ? 'fait' : ''))
                        : ($i < $etape ? 'fait' : ($i === $etape ? 'actuel' : ''));
                    if ($resultat['code'] === 'valide_national' && $i <= $etape) { $classe = 'fait'; } ?>
                    <div class="<?= $classe ?>"><span><?= $classe === 'fait' ? '✓' : ($classe === 'rejet' ? '✕' : $i + 1) ?></span><?= e($libelle) ?></div>
                <?php endforeach; ?>
            </div>
            <div class="alert alert-light border mt-3 mb-2"><strong><?= e($resultat['libelle'] ?? '') ?></strong><br><?= e($message) ?></div>
            <?php if ($resultat['code'] === 'valide_national' && $resultat['numero_national']): ?>
                <p class="mb-2">Votre numéro de membre : <strong><?= e($resultat['numero_national']) ?></strong></p>
            <?php endif; ?>
            <a href="<?= e(route('suivi')) ?>" class="btn btn-outline-secondary btn-sm mt-2">Nouvelle recherche</a>
        </div>
    <?php else: ?>
        <p class="text-muted small">Saisissez le numéro de dossier reçu à la fin de votre demande (ex. DOS-2026-000012) et le téléphone que vous aviez indiqué.</p>
        <?php if ($erreur): ?><div class="alert alert-warning py-2 small"><?= e($erreur) ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
            <?= Csrf::champ() ?>
            <div class="mb-3"><label class="form-label fw-semibold" for="dossier">Numéro de dossier</label>
                <input class="form-control" id="dossier" name="dossier" required maxlength="40" value="<?= e($dossier) ?>" placeholder="DOS-2026-000012"></div>
            <div class="mb-3"><label class="form-label fw-semibold" for="telephone">Téléphone</label>
                <input type="tel" class="form-control" id="telephone" name="telephone" required placeholder="+243…"></div>
            <button class="btn btn-principal w-100"><i class="bi bi-search me-1"></i>Voir l'état de ma demande</button>
        </form>
    <?php endif; ?>
    <p class="text-center small text-muted mt-4 mb-0">
        <a href="<?= e(route('adherer')) ?>">Faire une demande d'adhésion</a> · <a href="<?= e(route('verifier')) ?>">Vérifier une carte</a>
    </p>
</main>
</body>
</html>
