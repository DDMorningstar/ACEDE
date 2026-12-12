<?php
/**
 * ACEDE — Formulaire d'adhésion imprimable pour le milieu rural
 *
 * Sans paramètre : page de choix (province, territoire).
 * Avec ?province_id=&territoire_id=&impression=1 : feuille A4 à imprimer,
 * centrée sur l'origine, avec les secteurs, chefferies et groupements du
 * territoire déjà listés (cases à cocher) pour la saisie sur le terrain.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.creer');

$pdo = Database::getInstance();
$provinceSession = provinceAutorisee();
$provinceId = $provinceSession ?? (int) ($_GET['province_id'] ?? 0);
$territoireId = (int) ($_GET['territoire_id'] ?? 0);
// Compte de territoire ou de secteur : son territoire est imposé
$entite = Auth::entite();
if ($entite !== null && in_array($entite['type'], ['territoire', 'secteur', 'chefferie'], true)) {
    if ($entite['type'] === 'territoire') {
        $territoireId = (int) $entite['id'];
    } else {
        $stmt = $pdo->prepare('SELECT territoire_id FROM `' . ($entite['type'] === 'secteur' ? 'secteurs' : 'chefferies') . '` WHERE id = :id');
        $stmt->execute([':id' => $entite['id']]);
        $territoireId = (int) $stmt->fetchColumn();
    }
}

// ---------------------------------------------------------------------------
// Page de choix
// ---------------------------------------------------------------------------
if (empty($_GET['impression'])) {
    $provinces = $pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')->fetchAll();
    $titrePage = 'Formulaire imprimable (milieu rural)';
    $pageActive = 'adhesions';
    require TEMPLATES_PATH . '/header.php';
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="titre-page">Formulaire d'adhésion imprimable — milieu rural</h1>
            <p class="sous-titre-page mb-0">Choisissez la province et le territoire : la feuille imprimée liste déjà les secteurs, chefferies et groupements à cocher</p>
        </div>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('adhesions')) ?>"><i class="bi bi-arrow-left me-1"></i>Retour aux dossiers</a>
    </div>
    <form class="carte p-3 p-md-4" method="get" action="<?= e(route('adhesions.imprimable')) ?>" target="_blank" style="max-width: 760px;">
        <input type="hidden" name="impression" value="1">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label">Province <span class="text-danger">*</span></label>
                <select class="form-select" name="province_id" id="choixProvince" required <?= $provinceSession !== null ? 'disabled' : '' ?>>
                    <option value="">—</option>
                    <?php foreach ($provinces as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $provinceId ? 'selected' : '' ?>><?= e($p['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($provinceSession !== null): ?><input type="hidden" name="province_id" value="<?= (int) $provinceSession ?>"><?php endif; ?>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label">Territoire</label>
                <select class="form-select" name="territoire_id" id="choixTerritoire" <?= $territoireId ? 'disabled' : '' ?>><option value="">— Tous / à préciser à la main —</option></select>
                <?php if ($territoireId): ?><input type="hidden" name="territoire_id" value="<?= (int) $territoireId ?>"><?php endif; ?>
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-printer me-1"></i>Ouvrir</button>
            </div>
        </div>
        <p class="text-muted small mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>La feuille s'ouvre dans un nouvel onglet ; utilisez ensuite « Imprimer » (format A4). Imprimez autant d'exemplaires que nécessaire.</p>
    </form>
    <?php ob_start(); ?>
    <script>
    (function () {
        'use strict';
        var selP = document.getElementById('choixProvince'), selT = document.getElementById('choixTerritoire');
        var territoireImpose = <?= (int) $territoireId ?>;
        function charger() {
            selT.innerHTML = '<option value="">— Tous / à préciser à la main —</option>';
            if (!selP.value) { return; }
            App.ajax('api/territoire/options.php?niveau=territoires&parent=province_id&parent_id=' + encodeURIComponent(selP.value), { silencieux: true })
                .then(function (rep) {
                    (rep.data || []).forEach(function (o) {
                        var opt = document.createElement('option');
                        opt.value = o.id; opt.textContent = o.nom;
                        if (+o.id === territoireImpose) { opt.selected = true; }
                        selT.appendChild(opt);
                    });
                });
        }
        selP.addEventListener('change', charger);
        charger();
    })();
    </script>
    <?php
    $scriptsSupplementaires = ob_get_clean();
    require TEMPLATES_PATH . '/footer.php';
    exit;
}

// ---------------------------------------------------------------------------
// Feuille imprimable
// ---------------------------------------------------------------------------
$stmt = $pdo->prepare('SELECT id, nom FROM provinces WHERE id = :id AND deleted_at IS NULL');
$stmt->execute([':id' => $provinceId]);
$province = $stmt->fetch();
if (!$province) {
    http_response_code(400);
    exit('Choisissez une province.');
}
$territoire = null;
$secteurs = $chefferies = [];
$groupements = [];
if ($territoireId > 0) {
    $stmt = $pdo->prepare('SELECT id, nom FROM territoires WHERE id = :id AND province_id = :p AND deleted_at IS NULL');
    $stmt->execute([':id' => $territoireId, ':p' => $provinceId]);
    $territoire = $stmt->fetch() ?: null;
}
if ($territoire) {
    foreach (['secteurs' => 'secteur_id', 'chefferies' => 'chefferie_id'] as $table => $colonne) {
        $stmt = $pdo->prepare("SELECT id, nom FROM `$table` WHERE territoire_id = :t AND deleted_at IS NULL ORDER BY nom");
        $stmt->execute([':t' => $territoireId]);
        $liste = $stmt->fetchAll();
        foreach ($liste as &$entite2) {
            $stmt = $pdo->prepare("SELECT nom FROM groupements WHERE `$colonne` = :id AND deleted_at IS NULL ORDER BY nom");
            $stmt->execute([':id' => $entite2['id']]);
            $entite2['groupements'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
        unset($entite2);
        if ($table === 'secteurs') { $secteurs = $liste; } else { $chefferies = $liste; }
    }
}
$autresTerritoires = [];
if (!$territoire) {
    $stmt = $pdo->prepare('SELECT nom FROM territoires WHERE province_id = :p AND deleted_at IS NULL ORDER BY nom');
    $stmt->execute([':p' => $provinceId]);
    $autresTerritoires = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

$nomParti = (string) param_systeme('nom_parti', 'Alliance des Congolais Engagés pour la Démocratie et l\'Émergence');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$pays = (string) param_systeme('pays_parti', 'République démocratique du Congo');
$couleur = (string) param_systeme('couleur_principale', '#0d47a1');
$logoParti = param_systeme('logo_parti');
$logoUrl = ($logoParti && is_file(ROOT_PATH . '/' . ltrim((string) $logoParti, '/'))) ? BASE_URL . '/' . ltrim((string) $logoParti, '/') : null;

Audit::log('adhesions', 'impression_formulaire_vierge', 'province', $provinceId, null,
    ['territoire_id' => $territoire['id'] ?? null]);

function case_a_cocher(string $libelle): string
{
    return '<span class="case"><span class="carre"></span>' . e($libelle) . '</span>';
}
function ligne_saisie(string $libelle, string $classe = ''): string
{
    return '<div class="saisie ' . e($classe) . '"><span class="l">' . e($libelle) . '</span><span class="pointilles"></span></div>';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche d'adhésion — <?= e($territoire['nom'] ?? $province['nom']) ?> — <?= e($sigle) ?></title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5pt; color: #111; margin: 0; background: #eef0f4; }
        .feuille { background: #fff; width: 210mm; min-height: 297mm; margin: 10px auto; padding: 12mm; }
        .barre { text-align: center; margin: 8px 0 14px; }
        .barre button { background: <?= e($couleur) ?>; color: #fff; border: 0; padding: 8px 18px; border-radius: 6px; font-size: 14px; cursor: pointer; }
        header { display: grid; grid-template-columns: 22mm 1fr 22mm; align-items: center; gap: 4mm; border-bottom: 2px solid <?= e($couleur) ?>; padding-bottom: 3mm; }
        header img { width: 20mm; height: 20mm; object-fit: contain; }
        header .centre { text-align: center; }
        header .pays { font-size: 8.5pt; letter-spacing: .08em; text-transform: uppercase; }
        header .parti { font-weight: bold; font-size: 11pt; }
        header h1 { font-size: 13pt; margin: 2mm 0 0; color: <?= e($couleur) ?>; }
        .photo { width: 22mm; height: 27mm; border: 1px dashed #888; font-size: 7pt; color: #888; display: grid; place-items: center; text-align: center; }
        .entete-info { display: flex; justify-content: space-between; font-size: 9pt; margin: 2mm 0 3mm; }
        h2 { font-size: 10.5pt; background: <?= e($couleur) ?>; color: #fff; padding: 1.2mm 2.5mm; margin: 4mm 0 2mm; border-radius: 1.5mm; }
        h3 { font-size: 9.5pt; margin: 2.5mm 0 1mm; }
        .grille { display: grid; grid-template-columns: 1fr 1fr; column-gap: 6mm; }
        .grille-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; column-gap: 5mm; }
        .saisie { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1mm 2mm; margin: 2.2mm 0; }
        .saisie .l { white-space: nowrap; }
        .saisie .pointilles { flex: 1; border-bottom: 1px dotted #555; height: 4.5mm; }
        .case { display: inline-flex; align-items: center; gap: 1.5mm; margin: 0.8mm 4mm 0.8mm 0; white-space: nowrap; }
        .carre { width: 3.2mm; height: 3.2mm; border: 1px solid #222; display: inline-block; }
        .liste-entites { columns: 2; column-gap: 6mm; font-size: 9pt; }
        .entite { break-inside: avoid; margin-bottom: 1.8mm; }
        .entite .nom { font-weight: bold; }
        .groupements { padding-left: 5mm; font-size: 8.5pt; }
        .note { font-size: 8pt; color: #555; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 10mm; margin-top: 6mm; }
        .signatures div { border-top: 1px solid #333; padding-top: 1.5mm; text-align: center; font-size: 9pt; height: 18mm; }
        footer { margin-top: 4mm; border-top: 1px solid #ccc; padding-top: 1.5mm; font-size: 7.5pt; color: #666; display: flex; justify-content: space-between; }
        @media print {
            body { background: #fff; }
            .barre { display: none; }
            .feuille { margin: 0; padding: 0; width: auto; min-height: auto; }
            h2 { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
<div class="barre"><button type="button" onclick="window.print()">🖨 Imprimer le formulaire</button></div>
<div class="feuille">
    <header>
        <div><?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Logo"><?php endif; ?></div>
        <div class="centre">
            <div class="pays"><?= e($pays) ?></div>
            <div class="parti"><?= e($nomParti) ?> (<?= e($sigle) ?>)</div>
            <h1>FICHE D'ADHÉSION — MILIEU RURAL</h1>
        </div>
        <div class="photo">Photo<br>du membre</div>
    </header>
    <div class="entete-info">
        <span>Province d'enregistrement : <strong><?= e($province['nom']) ?></strong></span>
        <span>Territoire : <strong><?= e($territoire['nom'] ?? '................................') ?></strong></span>
        <span>N° dossier (réservé) : ....................</span>
    </div>

    <h2>1. Identité</h2>
    <div class="grille-3">
        <?= ligne_saisie('Nom') ?><?= ligne_saisie('Post-nom') ?><?= ligne_saisie('Prénom') ?>
    </div>
    <div class="grille">
        <div class="saisie"><span class="l">Sexe :</span> <?= case_a_cocher('Masculin') ?><?= case_a_cocher('Féminin') ?></div>
        <?= ligne_saisie('Date de naissance (jj/mm/aaaa)') ?>
        <?= ligne_saisie('Lieu de naissance') ?>
        <?= ligne_saisie('Nationalité', '') ?>
    </div>
    <div class="saisie"><span class="l">État civil :</span>
        <?= case_a_cocher('Célibataire') ?><?= case_a_cocher('Marié(e)') ?><?= case_a_cocher('Veuf / veuve') ?><?= case_a_cocher('Divorcé(e)') ?>
    </div>
    <div class="saisie"><span class="l">Catégorie :</span>
        <?php foreach (categories_membre() as $libelle): ?><?= case_a_cocher($libelle) ?><?php endforeach; ?>
    </div>

    <h2>2. Origine du membre</h2>
    <div class="grille">
        <?= ligne_saisie('Province d\'origine') ?>
        <div class="saisie"><span class="l">Territoire d'origine :</span>
            <?= $territoire ? case_a_cocher($territoire['nom']) . ' <span class="l">autre :</span>' : '' ?><span class="pointilles"></span></div>
    </div>
    <?php if ($territoire && ($secteurs || $chefferies)): ?>
        <h3>Secteur ou chefferie d'origine, puis groupement (cocher)</h3>
        <div class="liste-entites">
            <?php foreach ([['Secteur', $secteurs], ['Chefferie', $chefferies]] as [$type, $liste]): ?>
                <?php foreach ($liste as $ent): ?>
                    <div class="entite">
                        <div class="nom"><?= case_a_cocher($type . ' ' . $ent['nom']) ?></div>
                        <?php if ($ent['groupements']): ?>
                            <div class="groupements">
                                <?php foreach ($ent['groupements'] as $g): ?><?= case_a_cocher($g) ?><?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <p class="note">Si l'entité d'origine n'est pas listée, l'écrire ci-dessous.</p>
    <?php elseif (!$territoire && $autresTerritoires): ?>
        <p class="note">Territoires de la province : <?= e(implode(' · ', $autresTerritoires)) ?></p>
    <?php endif; ?>
    <div class="grille">
        <?= ligne_saisie('Secteur / Chefferie (autre)') ?><?= ligne_saisie('Groupement (autre)') ?>
        <?= ligne_saisie('Village') ?><?= ligne_saisie('Clan / lignage (facultatif)') ?>
    </div>

    <h2>3. Lieu d'enregistrement et résidence</h2>
    <div class="saisie"><span class="l">Milieu :</span> <?= case_a_cocher('Rural') ?><?= case_a_cocher('Urbain') ?></div>
    <div class="grille">
        <?= ligne_saisie('Secteur / Chefferie d\'enregistrement') ?><?= ligne_saisie('Village / Localité de résidence') ?>
        <?= ligne_saisie('Ville / Commune (si urbain)') ?><?= ligne_saisie('Point de repère') ?>
    </div>

    <h2>4. Contacts, activité et études</h2>
    <div class="grille">
        <?= ligne_saisie('Téléphone') ?><?= ligne_saisie('WhatsApp') ?>
        <?= ligne_saisie('Profession / activité') ?><?= ligne_saisie('Secteur d\'activité') ?>
    </div>
    <div class="saisie"><span class="l">Niveau d'études :</span>
        <?= case_a_cocher('Primaire / CEP') ?><?= case_a_cocher('Secondaire / D4') ?><?= case_a_cocher('Diplôme d\'État') ?>
        <?= case_a_cocher('Graduat') ?><?= case_a_cocher('Licence') ?><?= case_a_cocher('Master / Doctorat') ?><?= case_a_cocher('Aucun') ?>
    </div>

    <h2>5. Parrainage et engagement</h2>
    <div class="grille">
        <?= ligne_saisie('Nom du parrain') ?><?= ligne_saisie('Téléphone du parrain') ?>
    </div>
    <p style="font-size: 9pt; margin: 2mm 0;">
        Je soussigné(e) déclare adhérer librement à l'<?= e($sigle) ?>, en accepter les statuts et le règlement intérieur,
        et certifie l'exactitude des informations ci-dessus.
    </p>
    <div class="saisie"><span class="l">Fait à</span><span class="pointilles"></span><span class="l">le</span><span class="pointilles"></span></div>
    <div class="signatures">
        <div>Signature ou empreinte du membre</div>
        <div>Nom et signature de l'agent recenseur</div>
    </div>
    <footer>
        <span><?= e($sigle) ?> · Formulaire d'adhésion rural · <?= e($province['nom']) ?><?= $territoire ? ' / ' . e($territoire['nom']) : '' ?></span>
        <span>À saisir ensuite dans l'application (Adhésions → Nouvelle adhésion)</span>
    </footer>
</div>
</body>
</html>
