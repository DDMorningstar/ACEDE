<?php
/**
 * ACEDE — Impression officielle de la fiche membre
 * GET /modules/membres/imprimer.php?id=N
 *
 * Document institutionnel sécurisé (filigranes, en-tête RDC / logo, référence HMAC).
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/carte_membre.php';

requirePermission('membres.voir');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Identifiant du membre manquant.');
}

$pdo = Database::getInstance();
$membre = charger_membre_autorise($pdo, $id);
if (!$membre) {
    http_response_code(404);
    exit('Membre introuvable ou hors de votre portée.');
}

$nomParti = (string) param_systeme('nom_parti', 'Alliance Congolaise pour l\'Émergence et le Développement');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$devise = (string) param_systeme('devise_parti', 'Unité - Travail - Progrès');
$pays = (string) param_systeme('pays_parti', 'République démocratique du Congo');
$couleurPrincipale = (string) param_systeme('couleur_principale', '#0033A0');
$couleurSecondaire = (string) param_systeme('couleur_secondaire', '#FFD100');
$couleurAccent = (string) param_systeme('couleur_accent', '#CE1126');

$logoParti = param_systeme('logo_parti');
$logoUrl = null;
if ($logoParti && is_file(ROOT_PATH . '/' . ltrim((string) $logoParti, '/'))) {
    $logoAbs = ROOT_PATH . '/' . ltrim((string) $logoParti, '/');
    $logoUrl = BASE_URL . '/' . ltrim((string) $logoParti, '/') . '?v=' . filemtime($logoAbs);
}

$drapeauUrl = BASE_URL . '/assets/img/drapeau-rdc.svg';

$stmt = $pdo->prepare('SELECT nom FROM provinces WHERE id = :id');
$stmt->execute([':id' => $membre['province_id']]);
$provinceNom = (string) ($stmt->fetchColumn() ?: '—');

$stmt = $pdo->prepare(
    'SELECT ma.*, p.nom AS province_nom, v.nom AS ville_nom, c.nom AS commune_nom,
            q.nom AS quartier_nom, t.nom AS territoire_nom,
            sec.nom AS secteur_nom, chf.nom AS chefferie_nom,
            grp.nom AS groupement_nom, vil.nom AS village_nom
     FROM membre_adresses ma
     LEFT JOIN provinces p ON p.id = ma.province_id
     LEFT JOIN villes v ON v.id = ma.ville_id
     LEFT JOIN communes c ON c.id = ma.commune_id
     LEFT JOIN quartiers q ON q.id = ma.quartier_id
     LEFT JOIN territoires t ON t.id = ma.territoire_id
     LEFT JOIN secteurs sec ON sec.id = ma.secteur_id
     LEFT JOIN chefferies chf ON chf.id = ma.chefferie_id
     LEFT JOIN groupements grp ON grp.id = ma.groupement_id
     LEFT JOIN villages vil ON vil.id = ma.village_id
     WHERE ma.membre_id = :id AND ma.deleted_at IS NULL
     ORDER BY ma.est_principale DESC, ma.id ASC'
);
$stmt->execute([':id' => $id]);
$adresses = $stmt->fetchAll();

// Origine du membre (province d'origine, distincte de la province d'enregistrement)
$stmt = $pdo->prepare(
    'SELECT p.nom AS province_nom, t.nom AS territoire_nom, sec.nom AS secteur_nom,
            chf.nom AS chefferie_nom, grp.nom AS groupement_nom, vil.nom AS village_nom
     FROM membre_origines mo
     LEFT JOIN provinces p ON p.id = mo.province_id
     LEFT JOIN territoires t ON t.id = mo.territoire_id
     LEFT JOIN secteurs sec ON sec.id = mo.secteur_id
     LEFT JOIN chefferies chf ON chf.id = mo.chefferie_id
     LEFT JOIN groupements grp ON grp.id = mo.groupement_id
     LEFT JOIN villages vil ON vil.id = mo.village_id
     WHERE mo.membre_id = :id
     ORDER BY mo.id DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$origine = $stmt->fetch() ?: null;

// Structure du parti où le membre est affecté (affectation en cours)
$stmt = $pdo->prepare(
    'SELECT s.nom FROM affectations_politiques ap
     INNER JOIN structures_parti s ON s.id = ap.structure_id AND s.deleted_at IS NULL
     WHERE ap.membre_id = :id AND ap.deleted_at IS NULL
       AND (ap.date_fin IS NULL OR ap.date_fin >= CURDATE())
     ORDER BY ap.date_debut DESC, ap.id DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$structureAffectation = (string) ($stmt->fetchColumn() ?: '');

$stmt = $pdo->prepare(
    'SELECT type, valeur, est_principal FROM membre_contacts
     WHERE membre_id = :id AND deleted_at IS NULL ORDER BY est_principal DESC, id ASC'
);
$stmt->execute([':id' => $id]);
$contacts = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT profession, employeur, secteur_activite FROM membre_professions
     WHERE membre_id = :id ORDER BY est_actuelle DESC, id DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$profession = $stmt->fetch() ?: null;

$stmt = $pdo->prepare(
    'SELECT niveau, etablissement, filiere, annee_obtention, diplome
     FROM membre_etudes WHERE membre_id = :id ORDER BY id DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$etudes = $stmt->fetch() ?: null;

$stmt = $pdo->prepare(
    'SELECT mp.nom_parrain, mp.telephone_parrain, mp.lien,
            CONCAT_WS(" ", pm.nom, pm.postnom, pm.prenom) AS parrain_membre_nom
     FROM membre_parrains mp
     LEFT JOIN membres pm ON pm.id = mp.parrain_membre_id
     WHERE mp.membre_id = :id ORDER BY mp.id DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$parrain = $stmt->fetch() ?: null;

$stmt = $pdo->prepare(
    'SELECT a.numero_dossier, a.date_adhesion, a.motif_rejet,
            s.libelle AS statut_libelle, s.couleur AS statut_couleur,
            DATE_FORMAT(a.created_at, "%d/%m/%Y") AS cree_le
     FROM adhesions a
     INNER JOIN statuts_adhesion s ON s.id = a.statut_id
     WHERE a.membre_id = :id AND a.deleted_at IS NULL
     ORDER BY a.created_at DESC LIMIT 1'
);
$stmt->execute([':id' => $id]);
$adhesion = $stmt->fetch() ?: null;

$stmt = $pdo->prepare(
    "SELECT numero_carte, statut, jeton_qr,
            DATE_FORMAT(date_emission, '%d/%m/%Y') AS emission,
            DATE_FORMAT(date_expiration, '%d/%m/%Y') AS expiration
     FROM cartes_membres
     WHERE membre_id = :id AND deleted_at IS NULL AND statut IN ('generee','imprimee','delivree')
     ORDER BY created_at DESC LIMIT 1"
);
$stmt->execute([':id' => $id]);
$carte = $stmt->fetch() ?: null;

$categorieMembre = libelle_categorie_membre($membre['categorie'] ?? null);

$libellesStatut = [
    'en_cours' => 'En cours',
    'actif' => 'Actif',
    'suspendu' => 'Suspendu',
    'radie' => 'Radié',
    'decede' => 'Décédé',
    'archive' => 'Archivé',
];
$libellesEtatCivil = [
    'celibataire' => 'Célibataire',
    'marie' => 'Marié(e)',
    'veuf' => 'Veuf(ve)',
    'divorce' => 'Divorcé(e)',
];
$libellesNiveau = [
    'certificat_etudes_primaires' => 'Certificat d\'études primaire',
    'd4' => 'D4',
    'diplome_etat' => 'Diplôme d\'État',
    'graduat' => 'Graduat',
    'licence' => 'Licence',
    'master' => 'Master',
    'doctorat' => 'Doctorat',
    'autre' => 'Autre',
    'primaire' => 'Primaire',
    'secondaire' => 'Secondaire',
];

$nomComplet = trim(implode(' ', array_filter([
    $membre['nom'] ?? '',
    $membre['postnom'] ?? '',
    $membre['prenom'] ?? '',
])));
$numeroAffiche = $membre['numero_national'] ?: ($membre['numero_provincial'] ?: 'SANS-NUMERO');
$statutLibelle = $libellesStatut[$membre['statut'] ?? ''] ?? (string) ($membre['statut'] ?? '—');

$photoUrl = null;
if (!empty($membre['photo']) && is_file(ROOT_PATH . '/' . ltrim($membre['photo'], '/'))) {
    $photoUrl = url('api/membres/photo', [
        'id' => (int) $membre['id'],
        'v'  => filemtime(ROOT_PATH . '/' . ltrim($membre['photo'], '/')),
    ]);
}

// Référence de sécurité (document contrôlé)
$secret = (string) (getenv('ACEDE_SECRET') ?: (defined('DB_PASS') ? DB_PASS : 'ACEDE-FICHE'));
$empreinte = strtoupper(substr(hash_hmac('sha256', $id . '|' . $numeroAffiche . '|' . ($membre['updated_at'] ?? ''), $secret), 0, 16));
$refDocument = substr($empreinte, 0, 4) . '-' . substr($empreinte, 4, 4) . '-' . substr($empreinte, 8, 4) . '-' . substr($empreinte, 12, 4);
$emittedAt = date('d/m/Y H:i');
$u = Auth::utilisateur() ?? [];
$operateur = $u['nom_complet'] ?? ($u['username'] ?? 'opérateur');

$urlVerif = null;
$qrDataUri = null;
if ($carte && !empty($carte['jeton_qr'])) {
    $urlVerif = route('verifier', ['jeton' => $carte['jeton_qr']]);
    $qr = carte_creer_qr($urlVerif, 140);
    if ($qr) {
        ob_start();
        imagepng($qr);
        $bin = ob_get_clean();
        imagedestroy($qr);
        $qrDataUri = 'data:image/png;base64,' . base64_encode($bin);
    }
}

function fiche_adresse_lisible(array $a): string
{
    $parties = array_filter([
        !empty($a['avenue_texte']) ? ('Av. ' . $a['avenue_texte'] . (!empty($a['numero']) ? ' n°' . $a['numero'] : '')) : null,
        !empty($a['quartier_nom']) ? 'Q. ' . $a['quartier_nom'] : null,
        !empty($a['commune_nom']) ? 'C. ' . $a['commune_nom'] : null,
        $a['ville_nom'] ?? null,
        !empty($a['village_nom']) ? 'Vil. ' . $a['village_nom'] : null,
        !empty($a['groupement_nom']) ? 'Grpt ' . $a['groupement_nom'] : null,
        !empty($a['secteur_nom']) ? 'Sect. ' . $a['secteur_nom'] : null,
        !empty($a['chefferie_nom']) ? 'Chef. ' . $a['chefferie_nom'] : null,
        !empty($a['territoire_nom']) ? 'Terr. ' . $a['territoire_nom'] : null,
        $a['province_nom'] ?? null,
    ]);
    $txt = implode(', ', $parties);
    if (!empty($a['reference'])) {
        $txt .= ($txt ? ' — ' : '') . $a['reference'];
    }
    return $txt !== '' ? $txt : '—';
}

try {
    Audit::log('membres', 'impression_fiche', 'membre', $id, null, [
        'reference' => $refDocument,
        'numero' => $numeroAffiche,
    ]);
} catch (Throwable $e) {
    // ne bloque pas l'impression
}

$retour = route('membres');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche officielle — <?= e($nomComplet) ?> — <?= e($sigle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bleu: <?= e($couleurPrincipale) ?>;
            --or: <?= e($couleurSecondaire) ?>;
            --rouge: <?= e($couleurAccent) ?>;
            --encre: #142033;
            --mute: #5a6a82;
            --papier: #f7f4ec;
            --carte: #fffdf8;
            --ligne: rgba(20, 32, 51, .14);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Source Sans 3", "Segoe UI", sans-serif;
            color: var(--encre);
            background:
                radial-gradient(1200px 600px at 10% -10%, rgba(0,51,160,.18), transparent 55%),
                radial-gradient(900px 500px at 100% 0%, rgba(206,17,38,.12), transparent 50%),
                #d9e0ec;
            min-height: 100vh;
            padding: 20px 12px 40px;
        }
        .toolbar {
            max-width: 210mm;
            margin: 0 auto 14px;
            display: flex; gap: 8px; flex-wrap: wrap; justify-content: center;
        }
        .toolbar button, .toolbar a {
            border: 0; border-radius: 10px; padding: 11px 18px;
            font: 700 14px/1 "Source Sans 3", sans-serif;
            cursor: pointer; text-decoration: none; color: #fff;
            background: var(--bleu);
            box-shadow: 0 6px 16px rgba(0,51,160,.22);
        }
        .toolbar a.sec, .toolbar button.sec { background: #5b677a; box-shadow: none; }

        .sheet {
            position: relative;
            width: min(100%, 210mm);
            min-height: 297mm;
            margin: 0 auto;
            background: var(--carte);
            border-radius: 4px;
            box-shadow: 0 18px 50px rgba(15, 28, 52, .22);
            overflow: hidden;
            padding: 0 0 18px;
        }

        /* Filigranes */
        .sheet::before {
            content: "<?= e(strtoupper($sigle)) ?>";
            position: absolute;
            inset: 0;
            display: grid;
            place-items: center;
            font-family: "Cormorant Garamond", Georgia, serif;
            font-size: clamp(72px, 18vw, 140px);
            font-weight: 700;
            letter-spacing: .18em;
            color: rgba(0, 51, 160, .055);
            transform: rotate(-28deg) scale(1.15);
            pointer-events: none;
            z-index: 0;
            white-space: nowrap;
        }
        .filigrane-grille {
            position: absolute; inset: 0; pointer-events: none; z-index: 0;
            opacity: .045;
            background-image:
                repeating-linear-gradient(0deg, var(--bleu) 0 1px, transparent 1px 28px),
                repeating-linear-gradient(90deg, var(--bleu) 0 1px, transparent 1px 28px);
        }
        .filigrane-sceau {
            position: absolute;
            left: 50%; top: 46%;
            width: 280px; height: 280px;
            transform: translate(-50%, -50%);
            border: 3px solid rgba(0,51,160,.07);
            border-radius: 50%;
            pointer-events: none; z-index: 0;
        }
        .filigrane-sceau::before, .filigrane-sceau::after {
            content: "";
            position: absolute; inset: 14px;
            border: 1px dashed rgba(206,17,38,.08);
            border-radius: 50%;
        }
        .filigrane-sceau::after { inset: 28px; border-style: solid; border-color: rgba(247,214,24,.12); }

        .contenu { position: relative; z-index: 1; }

        /* Microtexte de sécurité */
        .microbande {
            height: 16px;
            overflow: hidden;
            background: linear-gradient(90deg, var(--bleu), #0a4fd6 40%, var(--rouge));
            color: rgba(255,255,255,.55);
            font-size: 7px;
            letter-spacing: .35em;
            white-space: nowrap;
            line-height: 16px;
            text-transform: uppercase;
        }

        .entete {
            display: grid;
            grid-template-columns: 72px 1fr 72px;
            gap: 14px;
            align-items: center;
            padding: 16px 22px 12px;
            border-bottom: 1px solid var(--ligne);
            background:
                linear-gradient(180deg, rgba(255,255,255,.92), rgba(247,244,236,.65));
        }
        .blason, .logo-wrap {
            width: 72px; height: 72px;
            display: grid; place-items: center;
            border-radius: 12px;
            background: #fff;
            box-shadow: inset 0 0 0 1px var(--ligne), 0 4px 12px rgba(0,0,0,.06);
            overflow: hidden;
        }
        .blason img, .logo-wrap img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .logo-fallback {
            width: 100%; height: 100%; display: grid; place-items: center;
            font-family: "Cormorant Garamond", Georgia, serif;
            font-weight: 700; font-size: 22px; color: var(--bleu);
            background: linear-gradient(145deg, #fff, #eef3ff);
        }
        .identite-org { text-align: center; min-width: 0; }
        .identite-org .pays {
            font-size: 11px; letter-spacing: .18em; text-transform: uppercase;
            color: var(--mute); font-weight: 700; margin-bottom: 4px;
        }
        .identite-org .nom-long {
            font-family: "Cormorant Garamond", Georgia, serif;
            font-size: clamp(15px, 2.4vw, 20px);
            font-weight: 700; line-height: 1.15; color: var(--bleu);
            margin: 0;
        }
        .identite-org .nom-court {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 12px;
            border-radius: 999px;
            font-size: 12px; font-weight: 700; letter-spacing: .22em;
            color: #1a1400;
            background: linear-gradient(90deg, #ffe566, var(--or), #ffe566);
            box-shadow: inset 0 0 0 1px rgba(0,0,0,.08);
        }

        .tricolore {
            height: 5px;
            background: linear-gradient(90deg, var(--bleu) 0 34%, var(--or) 34% 66%, var(--rouge) 66% 100%);
        }

        .titre-doc {
            display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap;
            align-items: flex-end;
            padding: 14px 22px 8px;
        }
        .titre-doc h1 {
            margin: 0;
            font-family: "Cormorant Garamond", Georgia, serif;
            font-size: 26px; font-weight: 700; letter-spacing: .04em;
            color: var(--bleu);
        }
        .titre-doc .sous {
            margin: 2px 0 0; font-size: 12px; color: var(--mute); letter-spacing: .04em;
        }
        .secu-box {
            text-align: right;
            font-size: 10px; color: var(--mute); line-height: 1.45;
        }
        .secu-box strong {
            display: block;
            font-family: ui-monospace, "Cascadia Mono", Consolas, monospace;
            font-size: 12px; letter-spacing: .08em; color: var(--encre);
        }
        .badge-controle {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border: 1px solid rgba(206,17,38,.35);
            color: var(--rouge);
            font-size: 9px; font-weight: 700; letter-spacing: .14em;
            text-transform: uppercase;
        }

        .hero {
            display: grid;
            grid-template-columns: 128px 1fr auto;
            gap: 16px;
            padding: 10px 22px 16px;
            align-items: stretch;
        }
        .photo-cadre {
            width: 128px; height: 158px;
            border-radius: 10px;
            padding: 5px;
            background:
                linear-gradient(135deg, var(--bleu), #1a56d4 40%, var(--or) 70%, var(--rouge));
            box-shadow: 0 8px 20px rgba(0,51,160,.18);
        }
        .photo-cadre .inner {
            width: 100%; height: 100%;
            border-radius: 7px;
            overflow: hidden;
            background: #e8edf5;
            display: grid; place-items: center;
        }
        .photo-cadre img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .photo-placeholder { color: var(--mute); font-size: 11px; text-align: center; padding: 8px; }

        .nom-bloc h2 {
            margin: 0 0 6px;
            font-family: "Cormorant Garamond", Georgia, serif;
            font-size: 28px; line-height: 1.1; font-weight: 700;
            text-transform: uppercase;
        }
        .meta-ligne {
            display: flex; flex-wrap: wrap; gap: 8px; align-items: center;
            margin-bottom: 10px;
        }
        .chip {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 4px 10px; border-radius: 999px;
            font-size: 11px; font-weight: 700;
            background: rgba(0,51,160,.08); color: var(--bleu);
        }
        .chip.ok { background: rgba(25,135,84,.12); color: #146c43; }
        .chip.warn { background: rgba(253,126,20,.15); color: #9a3412; }
        .chip.bad { background: rgba(206,17,38,.12); color: var(--rouge); }
        .numeros { display: grid; gap: 4px; font-size: 13px; }
        .numeros span { color: var(--mute); font-size: 11px; display: block; }
        .numeros strong { font-family: ui-monospace, Consolas, monospace; letter-spacing: .03em; }

        .qr-bloc {
            width: 118px;
            text-align: center;
            border: 1px solid var(--ligne);
            border-radius: 10px;
            padding: 8px;
            background: rgba(255,255,255,.7);
        }
        .qr-bloc img { width: 96px; height: 96px; display: block; margin: 0 auto 6px; }
        .qr-bloc small { font-size: 9px; color: var(--mute); line-height: 1.3; display: block; }

        .grille {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            padding: 0 22px 8px;
        }
        .section {
            border: 1px solid var(--ligne);
            border-radius: 12px;
            background: rgba(255,255,255,.55);
            padding: 12px 14px 10px;
            position: relative;
            overflow: hidden;
        }
        .section.full { grid-column: 1 / -1; }
        .section h3 {
            margin: 0 0 10px;
            font-size: 11px; font-weight: 700; letter-spacing: .16em;
            text-transform: uppercase; color: var(--bleu);
            display: flex; align-items: center; gap: 8px;
        }
        .section h3::after {
            content: "";
            flex: 1; height: 1px;
            background: linear-gradient(90deg, rgba(0,51,160,.25), transparent);
        }
        .champs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 12px;
        }
        .champ { min-width: 0; }
        .champ .l {
            font-size: 10px; text-transform: uppercase; letter-spacing: .08em;
            color: var(--mute); font-weight: 700; margin-bottom: 2px;
        }
        .champ .v {
            font-size: 13px; font-weight: 600; line-height: 1.25;
            word-break: break-word;
        }
        .champ.wide { grid-column: 1 / -1; }

        .pied {
            margin: 14px 22px 0;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px dashed rgba(0,51,160,.28);
            background: linear-gradient(135deg, rgba(0,51,160,.04), rgba(206,17,38,.04));
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 12px;
            align-items: center;
        }
        .pied .devise {
            font-family: "Cormorant Garamond", Georgia, serif;
            font-size: 16px; font-weight: 700; font-style: italic; color: var(--bleu);
            margin: 0 0 4px;
        }
        .pied .mentions {
            font-size: 10px; color: var(--mute); line-height: 1.45;
        }
        .cachet {
            width: 92px; height: 92px;
            border-radius: 50%;
            border: 2px solid var(--rouge);
            display: grid; place-items: center;
            text-align: center;
            transform: rotate(-8deg);
            color: var(--rouge);
            font-size: 9px; font-weight: 700; letter-spacing: .08em;
            text-transform: uppercase;
            background: rgba(255,255,255,.55);
            box-shadow: inset 0 0 0 4px rgba(247,214,24,.45);
        }
        .cachet span { display: block; font-size: 11px; margin-top: 2px; }

        .coins span {
            position: absolute; width: 14px; height: 14px; z-index: 2;
            border: 1.5px solid rgba(0,51,160,.35);
        }
        .coins .tl { top: 22px; left: 10px; border-right: 0; border-bottom: 0; }
        .coins .tr { top: 22px; right: 10px; border-left: 0; border-bottom: 0; }
        .coins .bl { bottom: 10px; left: 10px; border-right: 0; border-top: 0; }
        .coins .br { bottom: 10px; right: 10px; border-left: 0; border-top: 0; }

        @media (max-width: 720px) {
            .entete { grid-template-columns: 56px 1fr 56px; gap: 8px; padding: 12px; }
            .blason, .logo-wrap { width: 56px; height: 56px; }
            .hero { grid-template-columns: 100px 1fr; }
            .qr-bloc { grid-column: 1 / -1; width: 100%; display: flex; gap: 12px; align-items: center; text-align: left; }
            .qr-bloc img { margin: 0; }
            .grille { grid-template-columns: 1fr; padding: 0 12px; }
            .titre-doc, .pied { padding-left: 12px; padding-right: 12px; margin-left: 12px; margin-right: 12px; }
            .pied { grid-template-columns: 1fr; }
        }

        @media print {
            @page { size: A4; margin: 8mm; }
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet {
                width: 100%; min-height: auto;
                box-shadow: none; border-radius: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .sheet::before { color: rgba(0, 51, 160, .07); }
            a { color: inherit; text-decoration: none; }
        }
    </style>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
    <div class="toolbar">
        <button type="button" id="btnImprimer">Imprimer / PDF</button>
        <a class="sec" href="<?= e($retour) ?>">Retour aux membres</a>
    </div>

    <article class="sheet" aria-label="Fiche officielle de membre">
        <div class="filigrane-grille" aria-hidden="true"></div>
        <div class="filigrane-sceau" aria-hidden="true"></div>
        <div class="coins" aria-hidden="true">
            <span class="tl"></span><span class="tr"></span>
            <span class="bl"></span><span class="br"></span>
        </div>

        <div class="contenu">
            <div class="microbande" aria-hidden="true">
                <?php for ($i = 0; $i < 8; $i++): ?>
                    <?= e($sigle) ?> · DOCUMENT CONTRÔLÉ · <?= e($refDocument) ?> · <?= e($pays) ?> ·
                <?php endfor; ?>
            </div>

            <header class="entete">
                <div class="blason">
                    <img src="<?= e($drapeauUrl) ?>" alt="Drapeau de la RDC">
                </div>
                <div class="identite-org">
                    <div class="pays"><?= e($pays) ?></div>
                    <p class="nom-long"><?= e($nomParti) ?></p>
                    <div class="nom-court"><?= e($sigle . ($structureAffectation !== '' ? ' - ' . $structureAffectation : '')) ?></div>
                </div>
                <div class="logo-wrap">
                    <?php if ($logoUrl): ?>
                        <img src="<?= e($logoUrl) ?>" alt="Logo <?= e($sigle) ?>">
                    <?php else: ?>
                        <div class="logo-fallback"><?= e(mb_substr($sigle, 0, 2)) ?></div>
                    <?php endif; ?>
                </div>
            </header>

            <div class="tricolore" aria-hidden="true"></div>

            <div class="titre-doc">
                <div>
                    <h1>Fiche officielle de membre</h1>
                    <p class="sous">Profil institutionnel · Exemplaire sécurisé pour usage interne</p>
                </div>
                <div class="secu-box">
                    Référence de sécurité
                    <strong><?= e($refDocument) ?></strong>
                    <span class="badge-controle">Contrôlé · Traçable</span>
                </div>
            </div>

            <section class="hero">
                <div class="photo-cadre">
                    <div class="inner">
                        <?php if ($photoUrl): ?>
                            <img src="<?= e($photoUrl) ?>" alt="Photo de <?= e($nomComplet) ?>">
                        <?php else: ?>
                            <div class="photo-placeholder">Photo<br>non fournie</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="nom-bloc">
                    <h2><?= e($nomComplet) ?></h2>
                    <div class="meta-ligne">
                        <?php
                        $chipClass = 'chip';
                        if (($membre['statut'] ?? '') === 'actif') {
                            $chipClass .= ' ok';
                        } elseif (in_array($membre['statut'] ?? '', ['suspendu', 'en_cours'], true)) {
                            $chipClass .= ' warn';
                        } elseif (in_array($membre['statut'] ?? '', ['radie', 'decede', 'archive'], true)) {
                            $chipClass .= ' bad';
                        }
                        ?>
                        <span class="<?= e($chipClass) ?>">Statut · <?= e($statutLibelle) ?></span>
                        <span class="chip">Province · <?= e($provinceNom) ?></span>
                        <?php if (!empty($membre['sexe'])): ?>
                            <span class="chip"><?= e($membre['sexe'] === 'M' ? 'Masculin' : 'Féminin') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="numeros">
                        <div>
                            <?php if (!empty($membre['numero_national'])): ?>
                                <span>N° national</span>
                                <strong><?= e($membre['numero_national']) ?></strong>
                            <?php elseif (!empty($membre['numero_provincial'])): ?>
                                <span>N° provincial</span>
                                <strong><?= e($membre['numero_provincial']) ?></strong>
                            <?php else: ?>
                                <span>N° membre</span>
                                <strong>—</strong>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <aside class="qr-bloc">
                    <?php if ($qrDataUri): ?>
                        <img src="<?= e($qrDataUri) ?>" alt="QR de vérification">
                        <small>Scan pour vérifier l’authenticité de la carte liée</small>
                    <?php else: ?>
                        <div style="height:96px;display:grid;place-items:center;border:1px dashed var(--ligne);border-radius:8px;font-size:10px;color:var(--mute);padding:8px;">
                            QR carte<br>non disponible
                        </div>
                        <small>La vérification QR apparaît après validation nationale</small>
                    <?php endif; ?>
                </aside>
            </section>

            <div class="grille">
                <section class="section">
                    <h3>Identité</h3>
                    <div class="champs">
                        <div class="champ">
                            <div class="l">Date de naissance</div>
                            <div class="v"><?= e(format_date_fr($membre['date_naissance'] ?? null)) ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Lieu de naissance</div>
                            <div class="v"><?= e($membre['lieu_naissance'] ?: '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">État civil</div>
                            <div class="v"><?= e($libellesEtatCivil[$membre['etat_civil'] ?? ''] ?? ($membre['etat_civil'] ?: '—')) ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Nationalité</div>
                            <div class="v"><?= e($membre['nationalite'] ?: '—') ?></div>
                        </div>
                        <?php if (!empty($membre['groupe_sanguin'])): ?>
                        <div class="champ">
                            <div class="l">Groupe sanguin</div>
                            <div class="v"><?= e($membre['groupe_sanguin']) ?></div>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($membre['nombre_enfants']) && $membre['nombre_enfants'] !== null && $membre['nombre_enfants'] !== ''): ?>
                        <div class="champ">
                            <div class="l">Nombre d’enfants</div>
                            <div class="v"><?= e((string) $membre['nombre_enfants']) ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="section">
                    <h3>Contacts</h3>
                    <div class="champs">
                        <?php if ($contacts): ?>
                            <?php foreach ($contacts as $c): ?>
                                <div class="champ">
                                    <div class="l"><?= e(ucfirst((string) $c['type'])) ?><?= !empty($c['est_principal']) ? ' · principal' : '' ?></div>
                                    <div class="v"><?= e($c['valeur']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="champ wide"><div class="v">—</div></div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="section full">
                    <h3>Adresse &amp; origine</h3>
                    <div class="champs">
                        <div class="champ wide">
                            <div class="l">Origine</div>
                            <div class="v"><?= e($origine ? fiche_adresse_lisible($origine) : '—') ?></div>
                        </div>
                        <?php if ($adresses): ?>
                            <?php foreach ($adresses as $i => $a): ?>
                                <div class="champ wide">
                                    <div class="l"><?= !empty($a['est_principale']) ? 'Adresse de résidence' : ('Adresse ' . ($i + 1)) ?></div>
                                    <div class="v"><?= e(fiche_adresse_lisible($a)) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="champ wide"><div class="v">—</div></div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="section">
                    <h3>Profession &amp; études</h3>
                    <div class="champs">
                        <div class="champ">
                            <div class="l">Profession</div>
                            <div class="v"><?= e($profession['profession'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Secteur</div>
                            <div class="v"><?= e($profession['secteur_activite'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Employeur</div>
                            <div class="v"><?= e($profession['employeur'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Niveau d’études</div>
                            <div class="v"><?= e($libellesNiveau[$etudes['niveau'] ?? ''] ?? ($etudes['niveau'] ?? '—')) ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Filière</div>
                            <div class="v"><?= e($etudes['filiere'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Établissement</div>
                            <div class="v"><?= e($etudes['etablissement'] ?? '—') ?></div>
                        </div>
                    </div>
                </section>

                <section class="section">
                    <h3>Adhésion &amp; carte</h3>
                    <div class="champs">
                        <div class="champ">
                            <div class="l">N° dossier</div>
                            <div class="v"><?= e($adhesion['numero_dossier'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Statut dossier</div>
                            <div class="v"><?= e($adhesion['statut_libelle'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Date d’adhésion</div>
                            <div class="v"><?= e(!empty($adhesion['date_adhesion']) ? format_date_fr($adhesion['date_adhesion']) : ($adhesion['cree_le'] ?? '—')) ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">N° carte</div>
                            <div class="v"><?= e($carte['numero_carte'] ?? '—') ?></div>
                        </div>
                        <div class="champ">
                            <div class="l">Catégorie du membre</div>
                            <div class="v"><?= e($categorieMembre) ?></div>
                        </div>
                        <?php if ($parrain): ?>
                        <div class="champ wide">
                            <div class="l">Parrain</div>
                            <div class="v">
                                <?= e($parrain['parrain_membre_nom'] ?: ($parrain['nom_parrain'] ?: '—')) ?>
                                <?php if (!empty($parrain['telephone_parrain'])): ?>
                                    · <?= e($parrain['telephone_parrain']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <footer class="pied">
                <div>
                    <p class="devise">« <?= e($devise) ?> »</p>
                    <div class="mentions">
                        Document généré le <strong><?= e($emittedAt) ?></strong>
                        par <strong><?= e((string) $operateur) ?></strong>
                        via <?= e($sigle) ?> Membres.<br>
                        Toute reproduction non autorisée est interdite. Vérifiez l’authenticité
                        avec la référence <strong><?= e($refDocument) ?></strong>
                        <?php if ($urlVerif): ?>
                            ou le QR de la carte.
                        <?php else: ?>
                            .
                        <?php endif; ?>
                    </div>
                </div>
                <div class="cachet" aria-hidden="true">
                    Sceau<br><?= e($sigle) ?>
                    <span>Officiel</span>
                </div>
            </footer>

            <div class="microbande" style="margin-top:14px;" aria-hidden="true">
                <?php for ($i = 0; $i < 8; $i++): ?>
                    <?= e($refDocument) ?> · <?= e(strtoupper($sigle)) ?> · NE PAS FALSIFIER ·
                <?php endfor; ?>
            </div>
        </div>
    </article>

    <script>
        document.getElementById('btnImprimer').addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
