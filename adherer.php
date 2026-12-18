<?php
/**
 * ACEDE — Page PUBLIQUE d'adhésion en ligne (sans compte)
 * https://acede.cloud/adherer
 *
 * Le visiteur remplit sa demande ; elle arrive comme dossier « Soumis »
 * dans le circuit de validation de sa province (api/public/adhesion.php).
 */
require_once __DIR__ . '/config/config.php';

// Heure d'affichage : sert au contrôle anti-robots (délai minimal de remplissage)
$_SESSION['adhesion_publique_affiche'] = time();

$pdo = Database::getInstance();
$provinces = $pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')->fetchAll();
$nomParti = (string) param_systeme('nom_parti', 'Alliance des Congolais Engagés pour la Démocratie et l\'Émergence');
$sigle = (string) param_systeme('sigle_parti', 'ACEDE');
$couleur = (string) param_systeme('couleur_principale', '#0d47a1');
$couleur2 = (string) param_systeme('couleur_secondaire', '#ffd100');
$logoParti = param_systeme('logo_parti');
$logoUrl = ($logoParti && is_file(ROOT_PATH . '/' . ltrim((string) $logoParti, '/')))
    ? BASE_URL . '/' . ltrim((string) $logoParti, '/') : null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Adhérer à l'<?= e($sigle) ?> — Demande d'adhésion en ligne</title>
    <meta name="description" content="Rejoignez l'<?= e($sigle) ?> : demande d'adhésion en ligne, en quelques minutes, depuis votre téléphone.">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <link rel="manifest" href="<?= e(asset_url('pwa/manifest.json')) ?>">
    <?php if ($logoUrl): ?><link rel="icon" href="<?= e($logoUrl) ?>"><?php endif; ?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --principale: <?= e($couleur) ?>; --secondaire: <?= e($couleur2) ?>; }
        body { background: #f2f5fa; }
        .bandeau { background: linear-gradient(135deg, var(--principale), #08254f); color: #fff; padding: 28px 16px 60px; }
        .bandeau img { width: 64px; height: 64px; object-fit: contain; background: #fff; border-radius: 50%; padding: 4px; }
        .tricolore { height: 5px; background: linear-gradient(90deg, #007fff 33%, #f7d618 33% 66%, #ce1021 66%); }
        .carte-form { max-width: 760px; margin: -40px auto 32px; background: #fff; border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,.08); }
        .etape { display: flex; align-items: center; gap: 10px; margin: 26px 0 12px; }
        .etape span { width: 28px; height: 28px; border-radius: 50%; background: var(--principale); color: #fff; display: grid; place-items: center; font-weight: 700; font-size: .85rem; flex: none; }
        .etape h2 { font-size: 1.02rem; margin: 0; font-weight: 700; }
        .choix-carte { border: 2px solid #dde3ee; border-radius: 12px; padding: 12px; cursor: pointer; height: 100%; }
        .btn-check:checked + .choix-carte { border-color: var(--principale); background: #eef4ff; }
        .btn-principal { background: var(--principale); border-color: var(--principale); color: #fff; }
        .btn-principal:hover { filter: brightness(1.1); color: #fff; }
        .piege { position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden; }
        .photo-zone { border: 2px dashed #c4cede; border-radius: 12px; padding: 14px; text-align: center; cursor: pointer; }
        .photo-zone img { max-height: 140px; border-radius: 8px; }
        .form-label { font-weight: 600; font-size: .9rem; }
    </style>
</head>
<body>
<header class="bandeau text-center">
    <?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Logo <?= e($sigle) ?>" class="mb-2"><?php endif; ?>
    <div class="small text-uppercase opacity-75">République démocratique du Congo</div>
    <h1 class="h4 fw-bold mb-1">Adhérer à l'<?= e($sigle) ?></h1>
    <p class="mb-0 opacity-75 small"><?= e($nomParti) ?></p>
</header>
<div class="tricolore"></div>

<main class="carte-form p-3 p-md-4">
    <!-- Écran de confirmation -->
    <div id="confirmation" class="text-center py-4 d-none">
        <i class="bi bi-check-circle-fill text-success" style="font-size: 3.5rem;"></i>
        <h2 class="h4 fw-bold mt-2">Demande bien reçue !</h2>
        <p class="mb-1">Votre numéro de dossier :</p>
        <p class="fs-4 fw-bold" id="numeroDossier" style="color: var(--principale);"></p>
        <p class="text-muted">Notez-le. Un responsable de la province <strong id="provinceConfirmee"></strong>
            va vérifier votre demande et vous contacter au numéro indiqué.
            Après validation, vous recevrez votre numéro de membre et votre carte.</p>
        <a href="<?= e(route('suivi')) ?>" class="btn btn-outline-secondary"><i class="bi bi-search me-1"></i>Suivre ma demande</a>
    </div>

    <form id="formAdhesion" novalidate>
        <p class="text-muted small mb-0">Les champs marqués <span class="text-danger">*</span> sont obligatoires.
            Vos informations sont enregistrées directement dans le fichier officiel des membres.</p>
        <div class="piege" aria-hidden="true">
            <label for="siteWeb">Ne pas remplir</label><input type="text" id="siteWeb" name="site_web" tabindex="-1" autocomplete="off">
        </div>

        <div class="etape"><span>1</span><h2>Je souhaite adhérer comme…</h2></div>
        <div class="row g-2">
            <div class="col-6">
                <input type="radio" class="btn-check" name="categorie" id="catSympathisant" value="sympathisant" required>
                <label class="choix-carte d-block" for="catSympathisant"><strong>Sympathisant</strong>
                    <div class="small text-muted">Je soutiens le parti et ses idées</div></label>
            </div>
            <div class="col-6">
                <input type="radio" class="btn-check" name="categorie" id="catEffectif" value="effectif" checked>
                <label class="choix-carte d-block" for="catEffectif"><strong>Membre effectif</strong>
                    <div class="small text-muted">Je m'engage et participe aux activités</div></label>
            </div>
        </div>

        <div class="etape"><span>2</span><h2>Identité</h2></div>
        <div class="row g-3">
            <div class="col-12 col-md-4"><label class="form-label" for="nom">Nom <span class="text-danger">*</span></label>
                <input class="form-control" id="nom" name="nom" maxlength="80" required autocomplete="family-name"></div>
            <div class="col-12 col-md-4"><label class="form-label" for="postnom">Post-nom</label>
                <input class="form-control" id="postnom" name="postnom" maxlength="80"></div>
            <div class="col-12 col-md-4"><label class="form-label" for="prenom">Prénom <span class="text-danger">*</span></label>
                <input class="form-control" id="prenom" name="prenom" maxlength="80" required autocomplete="given-name"></div>
            <div class="col-6 col-md-4"><label class="form-label" for="sexe">Sexe <span class="text-danger">*</span></label>
                <select class="form-select" id="sexe" name="sexe" required><option value="">—</option><option value="M">Masculin</option><option value="F">Féminin</option></select></div>
            <div class="col-6 col-md-4"><label class="form-label" for="dateNaissance">Date de naissance <span class="text-danger">*</span></label>
                <input type="date" class="form-control" id="dateNaissance" name="date_naissance" required></div>
            <div class="col-12 col-md-4"><label class="form-label" for="lieuNaissance">Lieu de naissance</label>
                <input class="form-control" id="lieuNaissance" name="lieu_naissance" maxlength="150"></div>
            <div class="col-6 col-md-4"><label class="form-label" for="etatCivil">État civil</label>
                <select class="form-select" id="etatCivil" name="etat_civil"><option value="">—</option><option value="celibataire">Célibataire</option><option value="marie">Marié(e)</option><option value="veuf">Veuf / veuve</option><option value="divorce">Divorcé(e)</option></select></div>
            <div class="col-6 col-md-4"><label class="form-label" for="pieceType">Pièce d'identité</label>
                <select class="form-select" id="pieceType" name="piece_type"><option value="carte_electeur">Carte d'électeur</option><option value="carte_identite">Carte d'identité</option><option value="passeport">Passeport</option><option value="aucune">Aucune</option></select></div>
            <div class="col-12 col-md-4"><label class="form-label" for="pieceNumero">N° de la pièce</label>
                <input class="form-control" id="pieceNumero" name="piece_numero" maxlength="40"></div>
        </div>

        <div class="etape"><span>3</span><h2>Où vous inscrire</h2></div>
        <div class="row g-3">
            <div class="col-12 col-md-6"><label class="form-label" for="province">Province <span class="text-danger">*</span></label>
                <select class="form-select" id="province" name="province_id" required><option value="">Choisissez votre province</option>
                    <?php foreach ($provinces as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nom']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-12 col-md-6"><label class="form-label d-block">Milieu</label>
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="milieu" id="milieuUrbain" value="urbain" checked>
                    <label class="btn btn-outline-secondary" for="milieuUrbain"><i class="bi bi-buildings me-1"></i>Ville</label>
                    <input type="radio" class="btn-check" name="milieu" id="milieuRural" value="rural">
                    <label class="btn btn-outline-secondary" for="milieuRural"><i class="bi bi-tree me-1"></i>Territoire</label>
                </div></div>
            <div class="col-12 col-md-6 js-urbain"><label class="form-label" for="ville">Ville</label>
                <select class="form-select" id="ville" name="ville_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-urbain"><label class="form-label" for="commune">Commune</label>
                <select class="form-select" id="commune" name="commune_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-rural d-none"><label class="form-label" for="territoire">Territoire</label>
                <select class="form-select" id="territoire" name="territoire_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-rural d-none"><label class="form-label" for="secteurChefferie">Secteur / Chefferie</label>
                <select class="form-select" id="secteurChefferie" name="secteur_chefferie"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-urbain"><label class="form-label" for="quartierId">Quartier</label>
                <select class="form-select" id="quartierId" name="quartier_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-rural d-none"><label class="form-label" for="groupement">Groupement</label>
                <select class="form-select" id="groupement" name="groupement_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6 js-rural d-none"><label class="form-label" for="village">Village</label>
                <select class="form-select" id="village" name="village_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="quartier" id="libelleQuartier">Autre quartier (s'il n'est pas dans la liste)</label>
                <input class="form-control" id="quartier" name="quartier" maxlength="120"></div>
            <div class="col-8 col-md-4"><label class="form-label" for="avenue">Avenue</label>
                <input class="form-control" id="avenue" name="avenue" maxlength="150"></div>
            <div class="col-4 col-md-2"><label class="form-label" for="numero">N°</label>
                <input class="form-control" id="numero" name="numero" maxlength="20"></div>
        </div>

        <div class="etape"><span>4</span><h2>Origine</h2></div>
        <div class="row g-3">
            <div class="col-12 col-md-6"><label class="form-label" for="origineProvince">Province d'origine</label>
                <select class="form-select" id="origineProvince" name="origine_province_id"><option value="">—</option>
                    <?php foreach ($provinces as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nom']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-12 col-md-6"><label class="form-label" for="origineTerritoire">Territoire d'origine</label>
                <select class="form-select" id="origineTerritoire" name="origine_territoire_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-4"><label class="form-label" for="origineSC">Secteur / Chefferie</label>
                <select class="form-select" id="origineSC" name="origine_secteur_chefferie"><option value="">—</option></select></div>
            <div class="col-12 col-md-4"><label class="form-label" for="origineGroupement">Groupement</label>
                <select class="form-select" id="origineGroupement" name="origine_groupement_id"><option value="">—</option></select></div>
            <div class="col-12 col-md-4"><label class="form-label" for="origineVillage">Village</label>
                <select class="form-select" id="origineVillage" name="origine_village_id"><option value="">—</option></select></div>
        </div>

        <div class="etape"><span>5</span><h2>Contacts et activité</h2></div>
        <div class="row g-3">
            <div class="col-12 col-md-4"><label class="form-label" for="telephone">Téléphone <span class="text-danger">*</span></label>
                <input type="tel" class="form-control" id="telephone" name="telephone" required placeholder="+243…" autocomplete="tel"></div>
            <div class="col-12 col-md-4"><label class="form-label" for="whatsapp">WhatsApp</label>
                <input type="tel" class="form-control" id="whatsapp" name="whatsapp" placeholder="+243…"></div>
            <div class="col-12 col-md-4"><label class="form-label" for="email">E-mail</label>
                <input type="email" class="form-control" id="email" name="email" maxlength="150" autocomplete="email"></div>
            <div class="col-12 col-md-6"><label class="form-label" for="profession">Profession / activité</label>
                <input class="form-control" id="profession" name="profession" maxlength="150"></div>
            <div class="col-12 col-md-6"><label class="form-label" for="niveauEtudes">Niveau d'études</label>
                <select class="form-select" id="niveauEtudes" name="niveau_etudes"><option value="">—</option>
                    <option value="primaire">Primaire</option><option value="secondaire">Secondaire</option>
                    <option value="d4">D4</option><option value="diplome_etat">Diplôme d'État</option>
                    <option value="graduat">Graduat</option><option value="licence">Licence</option>
                    <option value="master">Master</option><option value="doctorat">Doctorat</option><option value="autre">Autre</option>
                </select></div>
        </div>

        <div class="etape"><span>6</span><h2>Photo d'identité <small class="text-muted fw-normal">(facultative)</small></h2></div>
        <label class="photo-zone d-block" for="photo" id="zonePhoto">
            <i class="bi bi-camera fs-3 text-muted"></i>
            <div class="small text-muted">Touchez pour prendre ou choisir une photo (visage de face, JPEG ou PNG, 2 Mo max.)</div>
        </label>
        <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="d-none">

        <div class="etape"><span>7</span><h2>Engagement</h2></div>
        <div class="alert alert-light border small mb-2">
            En envoyant ce formulaire, j'adhère aux statuts, au règlement intérieur et aux valeurs de l'<?= e($sigle) ?>.
            J'autorise le traitement de mes données personnelles pour la gestion des membres, les activités et les
            communications du parti. Je peux à tout moment demander l'accès, la rectification ou la suppression de mes
            données par écrit auprès de l'<?= e($sigle) ?>.
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="consentement" name="consentement" value="1" required>
            <label class="form-check-label fw-semibold" for="consentement">J'ai lu et j'accepte ces conditions <span class="text-danger">*</span></label>
        </div>

        <div class="alert alert-danger d-none" id="erreurs"></div>
        <button type="submit" class="btn btn-principal btn-lg w-100" id="btnEnvoyer"><i class="bi bi-send me-2"></i>Envoyer ma demande d'adhésion</button>
        <p class="text-center small text-muted mt-3 mb-0">Déjà membre ? Un responsable peut mettre à jour votre fiche.
            · <a href="<?= e(route('login')) ?>">Espace des responsables</a></p>
    </form>
</main>

<script>
(function () {
    'use strict';
    var base = <?= json_encode(BASE_URL) ?>;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var form = document.getElementById('formAdhesion');
    var $ = function (id) { return document.getElementById(id); };

    var aujourdhui = new Date();
    $('dateNaissance').max = (aujourdhui.getFullYear() - 16) + '-' + String(aujourdhui.getMonth() + 1).padStart(2, '0') + '-' + String(aujourdhui.getDate()).padStart(2, '0');

    function remplir(select, niveau, parentId, prefixe, libelle) {
        if (!parentId) { return Promise.resolve(); }
        return fetch(base + '/api/public/territoire.php?niveau=' + niveau + '&parent_id=' + encodeURIComponent(parentId))
            .then(function (r) { return r.json(); })
            .then(function (rep) {
                if (!rep.success || !rep.data.length) { return; }
                var cible = select;
                if (libelle) { cible = document.createElement('optgroup'); cible.label = libelle; select.appendChild(cible); }
                rep.data.forEach(function (o) {
                    var opt = document.createElement('option');
                    opt.value = (prefixe || '') + o.id;
                    opt.textContent = o.nom;
                    cible.appendChild(opt);
                });
            }).catch(function () {});
    }
    function vider(select) { select.innerHTML = '<option value="">—</option>'; }

    function rural() { return $('milieuRural').checked; }
    function majMilieu() {
        document.querySelectorAll('.js-urbain').forEach(function (el) { el.classList.toggle('d-none', rural()); });
        document.querySelectorAll('.js-rural').forEach(function (el) { el.classList.toggle('d-none', !rural()); });
        $('libelleQuartier').textContent = rural() ? 'Autre village / localité (s\'il n\'est pas dans la liste)' : 'Autre quartier (s\'il n\'est pas dans la liste)';
    }
    $('milieuUrbain').addEventListener('change', majMilieu);
    $('milieuRural').addEventListener('change', majMilieu);

    $('province').addEventListener('change', function () {
        [$('ville'), $('commune'), $('quartierId'), $('territoire'), $('secteurChefferie'), $('groupement'), $('village')].forEach(vider);
        var p = this.value;
        remplir($('ville'), 'villes', p);
        remplir($('commune'), 'communes', p);
        remplir($('territoire'), 'territoires', p);
        if (!$('origineProvince').value) { $('origineProvince').value = p; $('origineProvince').dispatchEvent(new Event('change')); }
    });
    // Secteur ou chefferie (valeur « s-12 » / « c-7 ») -> groupements -> villages
    function remplirGroupements(select, valeurSC) {
        var m = /^([sc])-(\d+)$/.exec(valeurSC || '');
        if (!m) { return Promise.resolve(); }
        return remplir(select, m[1] === 's' ? 'groupements_secteur' : 'groupements_chefferie', m[2]);
    }
    $('commune').addEventListener('change', function () {
        vider($('quartierId'));
        remplir($('quartierId'), 'quartiers', this.value);
    });
    $('secteurChefferie').addEventListener('change', function () {
        [$('groupement'), $('village')].forEach(vider);
        remplirGroupements($('groupement'), this.value);
    });
    $('groupement').addEventListener('change', function () {
        vider($('village'));
        remplir($('village'), 'villages', this.value);
    });
    $('origineTerritoire').addEventListener('change', function () {
        [$('origineSC'), $('origineGroupement'), $('origineVillage')].forEach(vider);
        var t = this.value;
        remplir($('origineSC'), 'secteurs', t, 's-', 'Secteurs').then(function () {
            return remplir($('origineSC'), 'chefferies', t, 'c-', 'Chefferies');
        });
    });
    $('origineSC').addEventListener('change', function () {
        [$('origineGroupement'), $('origineVillage')].forEach(vider);
        remplirGroupements($('origineGroupement'), this.value);
    });
    $('origineGroupement').addEventListener('change', function () {
        vider($('origineVillage'));
        remplir($('origineVillage'), 'villages', this.value);
    });
    $('ville').addEventListener('change', function () {
        [$('commune'), $('quartierId')].forEach(vider);
        if (this.value) { remplir($('commune'), 'communes_ville', this.value); } else { remplir($('commune'), 'communes', $('province').value); }
    });
    $('territoire').addEventListener('change', function () {
        [$('secteurChefferie'), $('groupement'), $('village')].forEach(vider);
        var t = this.value;
        remplir($('secteurChefferie'), 'secteurs', t, 's-', 'Secteurs').then(function () {
            return remplir($('secteurChefferie'), 'chefferies', t, 'c-', 'Chefferies');
        });
    });
    $('origineProvince').addEventListener('change', function () {
        [$('origineTerritoire'), $('origineSC'), $('origineGroupement'), $('origineVillage')].forEach(vider);
        remplir($('origineTerritoire'), 'territoires', this.value);
    });
    $('pieceType').addEventListener('change', function () { $('pieceNumero').disabled = this.value === 'aucune'; });

    $('photo').addEventListener('change', function () {
        var f = this.files && this.files[0];
        if (!f) { return; }
        if (f.size > 2 * 1024 * 1024) { alert('La photo dépasse 2 Mo.'); this.value = ''; return; }
        $('zonePhoto').innerHTML = '<img src="' + URL.createObjectURL(f) + '" alt="Aperçu de la photo"><div class="small text-muted mt-1">Touchez pour changer</div>';
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var erreurs = $('erreurs');
        erreurs.classList.add('d-none');
        if (!form.checkValidity()) {
            form.classList.add('was-validated');
            var premier = form.querySelector(':invalid');
            if (premier) { premier.focus(); premier.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            return;
        }
        var bouton = $('btnEnvoyer');
        bouton.disabled = true;
        bouton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Envoi en cours…';
        fetch(base + '/api/public/adhesion.php', {
            method: 'POST', body: new FormData(form), credentials: 'same-origin',
            headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (rep) {
            if (rep.success) {
                form.classList.add('d-none');
                $('numeroDossier').textContent = (rep.data && rep.data.numero_dossier) || '';
                $('provinceConfirmee').textContent = (rep.data && rep.data.province) || '';
                $('confirmation').classList.remove('d-none');
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            var details = rep.errors ? Object.values(rep.errors) : [];
            erreurs.innerHTML = '<strong>' + (rep.message || 'Erreur') + '</strong>'
                + (details.length ? '<ul class="mb-0 mt-1">' + details.map(function (t) {
                    var li = document.createElement('li'); li.textContent = t; return li.outerHTML; }).join('') + '</ul>' : '');
            erreurs.classList.remove('d-none');
            erreurs.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }).catch(function () {
            erreurs.textContent = 'Connexion impossible. Vérifiez votre réseau et réessayez.';
            erreurs.classList.remove('d-none');
        }).finally(function () {
            bouton.disabled = false;
            bouton.innerHTML = '<i class="bi bi-send me-2"></i>Envoyer ma demande d\'adhésion';
        });
    });
})();
</script>
</body>
</html>
