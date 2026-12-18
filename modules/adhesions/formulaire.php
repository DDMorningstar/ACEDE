<?php
/**
 * ACEDE — Formulaire d'adhésion : enregistrement / modification d'un membre
 * (identité, adresse, contacts, profession, études, parrain)
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.creer');

$membreId = (int) ($_GET['membre_id'] ?? 0);
$titrePage = $membreId > 0 ? 'Modifier un dossier d\'adhésion' : 'Nouvelle adhésion';
$pageActive = 'adhesions';

$pdo = Database::getInstance();
$paysListe = $pdo->query('SELECT id, nom FROM pays ORDER BY id = 1 DESC, nom')->fetchAll();
$provinces = $pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')->fetchAll();

$provinceSession = Auth::provinceAutorisee(); // null = national

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page"><?= e($titrePage) ?></h1>
        <p class="sous-titre-page mb-0">Renseignez la fiche du membre puis enregistrez le dossier</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('adhesions')) ?>">
        <i class="bi bi-arrow-left me-1"></i>Retour aux dossiers
    </a>
</div>

<?php if (!$membreId): ?>
<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 small" id="bandeauHorsLigne">
    <span id="texteHorsLigne"><i class="bi bi-wifi me-1"></i>Saisie possible sans réseau sur cet appareil.</span>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnMajHorsLigne"><i class="bi bi-arrow-repeat me-1"></i>Mettre à jour les listes</button>
</div>
<?php endif; ?>

<form id="formAdhesion" class="formulaire-adhesion" autocomplete="off">

    <!-- 1. Identité -->
    <section class="carte p-3 p-md-4 mb-3">
        <div class="formulaire-section-titre">
            <span class="formulaire-etape">1</span>
            <div>
                <h2 class="h6 fw-semibold mb-0">Identité</h2>
                <p class="text-muted small mb-0">Informations personnelles du membre</p>
            </div>
        </div>
        <div class="row g-3 align-items-start">
            <div class="col-12 col-sm-auto">
                <label class="form-label">Photo <span class="text-muted small">(facultatif)</span></label>
                <label class="photo-upload" for="champPhoto" title="Choisir une photo">
                    <div id="apercuPhoto" class="photo-upload-apercu">
                        <i class="bi bi-camera text-muted"></i>
                        <span class="photo-upload-aide">Ajouter</span>
                    </div>
                </label>
                <input type="file" class="d-none" id="champPhoto" name="photo"
                       accept="image/jpeg,image/png,image/webp">
                <div class="text-muted mt-1" style="font-size:.7rem;max-width:120px;">JPEG, PNG, WebP · 2 Mo</div>
            </div>
            <div class="col">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label">Nom <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nom" maxlength="80" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Post-nom</label>
                        <input type="text" class="form-control" name="postnom" maxlength="80">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Prénom</label>
                        <input type="text" class="form-control" name="prenom" maxlength="80">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Sexe <span class="text-danger">*</span></label>
                        <select class="form-select" name="sexe" required>
                            <option value="">—</option>
                            <option value="M">Masculin</option>
                            <option value="F">Féminin</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label">Date de naissance</label>
                        <input type="text" class="form-control" name="date_naissance" id="champDateNaissance" placeholder="AAAA-MM-JJ">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label">Lieu de naissance</label>
                        <input type="text" class="form-control" name="lieu_naissance" maxlength="150">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label">État civil</label>
                        <select class="form-select" name="etat_civil">
                            <option value="">—</option>
                            <option value="celibataire">Célibataire</option>
                            <option value="marie">Marié(e)</option>
                            <option value="veuf">Veuf / veuve</option>
                            <option value="divorce">Divorcé(e)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Nationalité</label>
                        <input type="text" class="form-control" name="nationalite" maxlength="80" value="Congolaise">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Province d'enregistrement <span class="text-danger">*</span></label>
                        <select class="form-select" name="province_id" id="champProvince"
                                <?= $provinceSession !== null ? 'disabled' : 'required' ?>>
                            <option value="">—</option>
                            <?php foreach ($provinces as $prov): ?>
                                <option value="<?= (int) $prov['id'] ?>"
                                    <?= $provinceSession === (int) $prov['id'] ? 'selected' : '' ?>>
                                    <?= e($prov['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label">Catégorie du membre <span class="text-danger">*</span></label>
                        <select class="form-select" name="categorie" required>
                            <?php foreach (categories_membre() as $codeCategorie => $libelleCategorie): ?>
                                <option value="<?= e($codeCategorie) ?>"><?= e($libelleCategorie) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lieu d'enregistrement (niveaux 3 et 4 de l'administration) -->
        <hr class="formulaire-separateur">
        <div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
            <h3 class="h6 fw-semibold mb-0">Lieu d'enregistrement</h3>
            <span class="text-muted small">Entité (ville/commune ou territoire/secteur) qui suit ce membre dans la province d'enregistrement</span>
        </div>
        <div class="btn-group btn-group-sm mb-2" role="group" aria-label="Milieu d'enregistrement" id="groupeMilieuEnr">
            <input type="radio" class="btn-check" name="enr_milieu" id="enrUrbain" value="urbain" checked>
            <label class="btn btn-outline-primary" for="enrUrbain"><i class="bi bi-buildings me-1"></i>Urbain</label>
            <input type="radio" class="btn-check" name="enr_milieu" id="enrRural" value="rural">
            <label class="btn btn-outline-primary" for="enrRural"><i class="bi bi-tree me-1"></i>Rural</label>
        </div>
        <div class="row g-3" id="blocEnrUrbain">
            <div class="col-12 col-md-4">
                <label class="form-label">Ville</label>
                <select class="form-select" id="champEnrVille"><option value="">—</option></select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Commune</label>
                <select class="form-select" id="champEnrCommune"><option value="">—</option></select>
            </div>
        </div>
        <div class="row g-3 d-none" id="blocEnrRural">
            <div class="col-12 col-md-4">
                <label class="form-label">Territoire</label>
                <select class="form-select" id="champEnrTerritoire"><option value="">—</option></select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Secteur / Chefferie</label>
                <select class="form-select" id="champEnrSecteurChefferie"><option value="">—</option></select>
            </div>
        </div>

        <!-- Origine (indépendante de la province d'enregistrement et de la résidence) -->
        <hr class="formulaire-separateur">
        <div class="d-flex align-items-baseline gap-2 mb-2">
            <h3 class="h6 fw-semibold mb-0">Origine</h3>
            <span class="text-muted small">Province et entité d'origine, qui peuvent différer de la province d'enregistrement</span>
        </div>
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <label class="form-label">Province d'origine</label>
                <select class="form-select" id="champOrigineProvince">
                    <option value="">—</option>
                    <?php foreach ($provinces as $prov): ?>
                        <option value="<?= (int) $prov['id'] ?>"><?= e($prov['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Territoire</label>
                <select class="form-select" id="champTerritoire"><option value="">—</option></select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Secteur / Chefferie</label>
                <select class="form-select" id="champSecteurChefferie"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label">Groupement</label>
                <select class="form-select" id="champGroupement"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label">Village</label>
                <select class="form-select" id="champVillage"><option value="">—</option></select>
            </div>
        </div>

        <!-- Champs masqués (conservés pour réactivation) -->
        <div class="d-none" data-champ-masque="pays_id">
            <select class="form-select" name="pays_id">
                <?php foreach ($paysListe as $pays): ?>
                    <option value="<?= (int) $pays['id'] ?>" <?= (int) $pays['id'] === 1 ? 'selected' : '' ?>><?= e($pays['nom']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="d-none" data-champ-masque="nombre_enfants">
            <input type="number" class="form-control" name="nombre_enfants" min="0" max="50" value="">
        </div>
        <div class="d-none" data-champ-masque="groupe_sanguin">
            <select class="form-select" name="groupe_sanguin">
                <option value="">—</option>
                <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $gs): ?>
                    <option value="<?= e($gs) ?>"><?= e($gs) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="d-none" data-champ-masque="signe_particulier">
            <input type="text" class="form-control" name="signe_particulier" maxlength="255">
        </div>
    </section>

    <!-- 2. Adresse -->
    <section class="carte p-3 p-md-4 mb-3">
        <div class="formulaire-section-titre">
            <span class="formulaire-etape">2</span>
            <div>
                <h2 class="h6 fw-semibold mb-0">Adresse de résidence</h2>
                <p class="text-muted small mb-0">Lieu où le membre habite actuellement, dans la province d'enregistrement</p>
            </div>
        </div>

        <div class="row g-3" id="blocUrbain">
            <div class="col-12 col-md-4">
                <label class="form-label">Ville <span class="text-muted small">(optionnel)</span></label>
                <select class="form-select" id="champVille"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label">Commune</label>
                <select class="form-select" id="champCommune"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label">Quartier</label>
                <select class="form-select" id="champQuartier"><option value="">—</option></select>
            </div>
        </div>

        <hr class="formulaire-separateur">
        <div class="row g-3">
            <div class="col-8 col-md-6">
                <label class="form-label">Avenue</label>
                <input type="text" class="form-control" id="champAvenue" maxlength="150">
            </div>
            <div class="col-4 col-md-2">
                <label class="form-label">N°</label>
                <input type="text" class="form-control" id="champNumero" maxlength="20">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Point de repère</label>
                <input type="text" class="form-control" id="champReference" maxlength="255" placeholder="Ex. près du marché">
            </div>
        </div>
    </section>

    <!-- 3. Contacts + activité -->
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-5">
            <section class="carte p-3 p-md-4 h-100">
                <div class="formulaire-section-titre">
                    <span class="formulaire-etape">3</span>
                    <div>
                        <h2 class="h6 fw-semibold mb-0">Contacts</h2>
                        <p class="text-muted small mb-0">Coordonnées joignables</p>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Téléphone</label>
                        <input type="tel" class="form-control" name="telephone" maxlength="30" placeholder="+243…">
                    </div>
                    <div class="col-12">
                        <label class="form-label">WhatsApp</label>
                        <input type="tel" class="form-control" name="whatsapp" maxlength="30" placeholder="+243…">
                    </div>
                    <div class="col-12">
                        <label class="form-label">E-mail</label>
                        <input type="email" class="form-control" name="email" maxlength="150">
                    </div>
                </div>
            </section>
        </div>
        <div class="col-12 col-lg-7">
            <section class="carte p-3 p-md-4 h-100">
                <div class="formulaire-section-titre">
                    <span class="formulaire-etape">4</span>
                    <div>
                        <h2 class="h6 fw-semibold mb-0">Profession et études</h2>
                        <p class="text-muted small mb-0">Parcours professionnel et scolaire</p>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">Profession</label>
                        <input type="text" class="form-control" name="profession" maxlength="150">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Secteur d'activité</label>
                        <input type="text" class="form-control" name="secteur_activite" maxlength="100">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Niveau d'études</label>
                        <select class="form-select" name="niveau_etudes">
                            <option value="">—</option>
                            <option value="certificat_etudes_primaires">Certificat d'études primaire</option>
                            <option value="d4">D4</option>
                            <option value="diplome_etat">Diplôme d'État</option>
                            <option value="graduat">Graduat</option>
                            <option value="licence">Licence</option>
                            <option value="master">Master</option>
                            <option value="doctorat">Doctorat</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Filière</label>
                        <input type="text" class="form-control" name="filiere" maxlength="150">
                    </div>
                </div>

                <!-- Champs masqués (conservés pour réactivation) -->
                <div class="d-none" data-champ-masque="employeur">
                    <input type="text" class="form-control" name="employeur" maxlength="150">
                </div>
                <div class="d-none" data-champ-masque="etablissement">
                    <input type="text" class="form-control" name="etablissement" maxlength="150">
                </div>
                <div class="d-none" data-champ-masque="diplome">
                    <input type="text" class="form-control" name="diplome" maxlength="150">
                </div>
            </section>
        </div>
    </div>

    <!-- Parrain masqué (conservé) -->
    <div class="d-none" data-champ-masque="parrain">
        <input type="text" class="form-control" name="nom_parrain" maxlength="150">
        <input type="tel" class="form-control" name="telephone_parrain" maxlength="30">
        <input type="text" class="form-control" name="lien_parrain" maxlength="100">
    </div>

    <!-- Actions -->
    <div class="formulaire-actions carte p-3">
        <div class="text-muted small d-none d-md-block">
            Les champs marqués <span class="text-danger">*</span> sont obligatoires
        </div>
        <div class="d-flex flex-wrap gap-2 justify-content-end ms-auto">
            <button type="button" class="btn btn-outline-secondary" id="btnBrouillon">
                <i class="bi bi-save me-1"></i>Brouillon
            </button>
            <button type="submit" class="btn btn-primary" id="btnSoumettre">
                <i class="bi bi-send me-1"></i>Enregistrer et soumettre
            </button>
        </div>
    </div>
</form>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var membreId = <?= $membreId ?>;
    var form = document.getElementById('formAdhesion');

    // ------------------------------------------------------------------
    // Sélecteurs territoriaux en cascade
    // ------------------------------------------------------------------
    function chargerOptions(select, niveau, parent, parentId, valeurSelectionnee) {
        select.innerHTML = '<option value="">—</option>';
        if (parent && !parentId) { return Promise.resolve(); }
        // Serveur si possible, sinon référentiel gardé sur l'appareil (hors ligne)
        return HorsLigne.options(niveau, parent, parentId).then(function (rep) {
            if (!rep.success) { return; }
            rep.data.forEach(function (o) {
                var opt = document.createElement('option');
                opt.value = o.id;
                opt.textContent = o.nom;
                if (valeurSelectionnee && String(valeurSelectionnee) === String(o.id)) { opt.selected = true; }
                select.appendChild(opt);
            });
        });
    }

    var selProvince = document.getElementById('champProvince');
    var selVille = document.getElementById('champVille');
    var selCommune = document.getElementById('champCommune');
    var selQuartier = document.getElementById('champQuartier');
    var selTerritoire = document.getElementById('champTerritoire');
    var selSecteurChefferie = document.getElementById('champSecteurChefferie');
    var selGroupement = document.getElementById('champGroupement');
    var selVillage = document.getElementById('champVillage');
    var selOrigineProvince = document.getElementById('champOrigineProvince');

    // ------------------------------------------------------------------
    // Lieu d'enregistrement : ville → commune (urbain) ou territoire →
    // secteur/chefferie (rural). Verrouillé pour les comptes d'entité.
    // ------------------------------------------------------------------
    var ENTITE_COMPTE = <?= json_encode(Auth::entite(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    var selEnrVille = document.getElementById('champEnrVille');
    var selEnrCommune = document.getElementById('champEnrCommune');
    var selEnrTerritoire = document.getElementById('champEnrTerritoire');
    var selEnrSecChef = document.getElementById('champEnrSecteurChefferie');

    function milieuEnr() { return document.getElementById('enrRural').checked ? 'rural' : 'urbain'; }
    function afficherMilieuEnr() {
        var rural = milieuEnr() === 'rural';
        document.getElementById('blocEnrUrbain').classList.toggle('d-none', rural);
        document.getElementById('blocEnrRural').classList.toggle('d-none', !rural);
    }

    function chargerSecChef(select, territoireId, valeur) {
        select.innerHTML = '<option value="">—</option>';
        if (!territoireId) { return Promise.resolve(); }
        var charger = function (niveau, prefixe, libelle) {
            return HorsLigne.options(niveau, 'territoire_id', territoireId)
                .then(function (rep) {
                    if (!rep.success || !rep.data.length) { return; }
                    var groupe = document.createElement('optgroup');
                    groupe.label = libelle;
                    rep.data.forEach(function (o) {
                        var opt = document.createElement('option');
                        opt.value = prefixe + o.id; opt.textContent = o.nom;
                        if (valeur === opt.value) { opt.selected = true; }
                        groupe.appendChild(opt);
                    });
                    select.appendChild(groupe);
                });
        };
        return charger('secteurs', 's-', 'Secteurs').then(function () { return charger('chefferies', 'c-', 'Chefferies'); });
    }

    function chargerEnregistrement(pre) {
        pre = pre || {};
        // Compte de ville ou de territoire : ses sous-entités seulement
        if (ENTITE_COMPTE && ENTITE_COMPTE.type === 'ville' && !pre.ville_id) { pre.ville_id = ENTITE_COMPTE.id; }
        if (ENTITE_COMPTE && ENTITE_COMPTE.type === 'territoire' && !pre.territoire_id) { pre.territoire_id = ENTITE_COMPTE.id; }
        var pid = selProvince.value;
        var preSecChef = pre.secteur_id ? 's-' + pre.secteur_id : (pre.chefferie_id ? 'c-' + pre.chefferie_id : '');
        return Promise.all([
            chargerOptions(selEnrVille, 'villes', 'province_id', pid, pre.ville_id),
            chargerOptions(selEnrTerritoire, 'territoires', 'province_id', pid, pre.territoire_id)
        ]).then(function () {
            return Promise.all([
                selEnrVille.value
                    ? chargerOptions(selEnrCommune, 'communes', 'ville_id', selEnrVille.value, pre.commune_id)
                    : chargerOptions(selEnrCommune, 'communes', 'province_id', pid, pre.commune_id),
                chargerSecChef(selEnrSecChef, selEnrTerritoire.value, preSecChef)
            ]);
        }).then(verrouillerEntite);
    }

    /** Comptes de ville/territoire/commune/secteur : impose leur entité. */
    function verrouillerEntite() {
        if (!ENTITE_COMPTE) { return; }
        var t = ENTITE_COMPTE.type, id = String(ENTITE_COMPTE.id);
        var rural = t === 'territoire' || t === 'secteur' || t === 'chefferie';
        document.getElementById(rural ? 'enrRural' : 'enrUrbain').checked = true;
        document.querySelectorAll('#groupeMilieuEnr input').forEach(function (r) { r.disabled = true; });
        afficherMilieuEnr();
        var fixer = function (select, valeur) {
            if (!Array.prototype.some.call(select.options, function (o) { return o.value === valeur; })) {
                var opt = document.createElement('option');
                opt.value = valeur; opt.textContent = ENTITE_COMPTE.nom;
                select.appendChild(opt);
            }
            select.value = valeur;
            select.disabled = true;
        };
        if (t === 'ville') { fixer(selEnrVille, id); }
        if (t === 'territoire') { fixer(selEnrTerritoire, id); }
        if (t === 'commune') { fixer(selEnrCommune, id); selEnrVille.disabled = true; }
        if (t === 'secteur') { fixer(selEnrSecChef, 's-' + id); selEnrTerritoire.disabled = true; }
        if (t === 'chefferie') { fixer(selEnrSecChef, 'c-' + id); selEnrTerritoire.disabled = true; }
    }

    document.getElementById('enrUrbain').addEventListener('change', afficherMilieuEnr);
    document.getElementById('enrRural').addEventListener('change', afficherMilieuEnr);
    selEnrVille.addEventListener('change', function () {
        chargerOptions(selEnrCommune, 'communes', selEnrVille.value ? 'ville_id' : 'province_id',
                       selEnrVille.value || selProvince.value);
    });
    selEnrTerritoire.addEventListener('change', function () { chargerSecChef(selEnrSecChef, selEnrTerritoire.value); });
    selProvince.addEventListener('change', function () { chargerEnregistrement(); });

    // Secteurs ET chefferies d'un territoire, fusionnés dans une seule liste
    // (valeurs préfixées s-/c- pour distinguer les deux tables).
    function chargerSecteursChefferies(territoireId, valeurSelectionnee) {
        selSecteurChefferie.innerHTML = '<option value="">—</option>';
        if (!territoireId) { return Promise.resolve(); }
        var charger = function (niveau, prefixe, libelle) {
            return HorsLigne.options(niveau, 'territoire_id', territoireId).then(function (rep) {
                if (!rep.success || !rep.data.length) { return; }
                var groupe = document.createElement('optgroup');
                groupe.label = libelle;
                rep.data.forEach(function (o) {
                    var opt = document.createElement('option');
                    opt.value = prefixe + o.id;
                    opt.textContent = o.nom;
                    if (valeurSelectionnee && valeurSelectionnee === opt.value) { opt.selected = true; }
                    groupe.appendChild(opt);
                });
                selSecteurChefferie.appendChild(groupe);
            });
        };
        return charger('secteurs', 's-', 'Secteurs').then(function () {
            return charger('chefferies', 'c-', 'Chefferies');
        });
    }

    // Adresse de résidence : dans la province d'enregistrement
    function surChangementProvince(pre) {
        pre = pre || {};
        var pid = selProvince.value;
        return Promise.all([
            chargerOptions(selVille, 'villes', 'province_id', pid, pre.ville_id),
            chargerOptions(selCommune, 'communes', 'province_id', pid, pre.commune_id)
        ]).then(function () {
            return chargerOptions(selQuartier, 'quartiers', 'commune_id', selCommune.value, pre.quartier_id);
        });
    }

    // Origine : province d'origine -> territoire -> secteur/chefferie -> groupement -> village
    function surChangementOrigine(pre) {
        pre = pre || {};
        var preSecChef = pre.secteur_id ? 's-' + pre.secteur_id : (pre.chefferie_id ? 'c-' + pre.chefferie_id : '');
        return chargerOptions(selTerritoire, 'territoires', 'province_id', selOrigineProvince.value, pre.territoire_id)
            .then(function () {
                return chargerSecteursChefferies(selTerritoire.value, preSecChef);
            }).then(function () {
                var v = selSecteurChefferie.value;
                var parent = v.indexOf('s-') === 0 ? 'secteur_id' : 'chefferie_id';
                return chargerOptions(selGroupement, 'groupements', parent, v.slice(2), pre.groupement_id);
            }).then(function () {
                return chargerOptions(selVillage, 'villages', 'groupement_id', selGroupement.value, pre.village_id);
            });
    }

    selProvince.addEventListener('change', function () { surChangementProvince(); });
    selOrigineProvince.addEventListener('change', function () { surChangementOrigine(); });

    // Cascade de résidence (commune rattachée à la province ; la ville est indicative)
    selCommune.addEventListener('change', function () {
        chargerOptions(selQuartier, 'quartiers', 'commune_id', selCommune.value);
    });

    // Cascade de l'origine
    selTerritoire.addEventListener('change', function () {
        chargerSecteursChefferies(selTerritoire.value).then(function () {
            chargerOptions(selGroupement, 'groupements', 'secteur_id', '');
            chargerOptions(selVillage, 'villages', 'groupement_id', '');
        });
    });
    selSecteurChefferie.addEventListener('change', function () {
        var v = selSecteurChefferie.value;
        var parent = v.indexOf('s-') === 0 ? 'secteur_id' : 'chefferie_id';
        chargerOptions(selGroupement, 'groupements', parent, v ? v.slice(2) : '').then(function () {
            chargerOptions(selVillage, 'villages', 'groupement_id', '');
        });
    });
    selGroupement.addEventListener('change', function () {
        chargerOptions(selVillage, 'villages', 'groupement_id', selGroupement.value);
    });

    // Sélecteur de date (flatpickr, français)
    flatpickr('#champDateNaissance', { locale: 'fr', dateFormat: 'Y-m-d', maxDate: 'today', allowInput: true });

    // Aperçu de la photo de profil
    function afficherApercuPhoto(url) {
        var conteneur = document.getElementById('apercuPhoto');
        if (!url) {
            conteneur.innerHTML = '<i class="bi bi-camera text-muted"></i><span class="photo-upload-aide">Ajouter</span>';
            conteneur.classList.remove('a-photo');
            return;
        }
        conteneur.innerHTML = '<img src="' + App.esc(url) + '" alt="Photo">';
        conteneur.classList.add('a-photo');
    }
    document.getElementById('champPhoto').addEventListener('change', function () {
        var fichier = this.files && this.files[0];
        if (!fichier) { return; }
        if (fichier.size > 2 * 1024 * 1024) {
            App.toast('warning', 'La photo ne doit pas dépasser 2 Mo.');
            this.value = '';
            return;
        }
        afficherApercuPhoto(URL.createObjectURL(fichier));
    });

    // ------------------------------------------------------------------
    // Pré-remplissage en modification
    // ------------------------------------------------------------------
    function prefixer() {
        if (!membreId) {
            if (selProvince.value) { surChangementProvince(); chargerEnregistrement(); }
            else { verrouillerEntite(); }
            return;
        }
        App.ajax('api/membres/detail.php?id=' + membreId).then(function (rep) {
            if (!rep.success) {
                Swal.fire({ icon: 'error', title: 'Erreur', text: rep.message })
                    .then(function () { window.location.href = App.baseUrl + '/adhesions'; });
                return;
            }
            var d = rep.data, m = d.membre;
            ['nom', 'postnom', 'prenom', 'lieu_naissance', 'nationalite', 'signe_particulier'].forEach(function (c) {
                if (form.elements[c]) { form.elements[c].value = m[c] || ''; }
            });
            form.elements['sexe'].value = m.sexe || '';
            form.elements['date_naissance'].value = m.date_naissance || '';
            form.elements['etat_civil'].value = m.etat_civil || '';
            form.elements['nombre_enfants'].value = m.nombre_enfants != null ? m.nombre_enfants : '';
            form.elements['pays_id'].value = m.pays_id || 1;
            form.elements['groupe_sanguin'].value = m.groupe_sanguin || '';
            form.elements['categorie'].value = m.categorie || 'effectif';
            if (m.photo) {
                afficherApercuPhoto(App.baseUrl + '/api/membres/photo?id=' + encodeURIComponent(m.id) + '&v=' + Date.now());
            }
            if (m.province_id) {
                selProvince.value = m.province_id;
            }

            var a = d.adresses[0] || {};
            surChangementProvince({
                ville_id: a.ville_id, commune_id: a.commune_id, quartier_id: a.quartier_id
            });

            if (m.enr_milieu === 'rural') { document.getElementById('enrRural').checked = true; }
            afficherMilieuEnr();
            chargerEnregistrement({
                ville_id: m.enr_ville_id, commune_id: m.enr_commune_id, territoire_id: m.enr_territoire_id,
                secteur_id: m.enr_secteur_id, chefferie_id: m.enr_chefferie_id
            });

            var o = d.origine || {};
            if (o.province_id) {
                selOrigineProvince.value = o.province_id;
                surChangementOrigine({
                    territoire_id: o.territoire_id, secteur_id: o.secteur_id, chefferie_id: o.chefferie_id,
                    groupement_id: o.groupement_id, village_id: o.village_id
                });
            }
            document.getElementById('champAvenue').value = a.avenue_texte || '';
            document.getElementById('champNumero').value = a.numero || '';
            document.getElementById('champReference').value = a.reference || '';

            (d.contacts || []).forEach(function (c) {
                if (c.type === 'telephone') { form.elements['telephone'].value = c.valeur; }
                if (c.type === 'whatsapp') { form.elements['whatsapp'].value = c.valeur; }
                if (c.type === 'email') { form.elements['email'].value = c.valeur; }
            });
            if (d.profession) {
                form.elements['profession'].value = d.profession.profession || '';
                form.elements['employeur'].value = d.profession.employeur || '';
                form.elements['secteur_activite'].value = d.profession.secteur_activite || '';
            }
            if (d.etudes) {
                form.elements['niveau_etudes'].value = d.etudes.niveau || '';
                form.elements['etablissement'].value = d.etudes.etablissement || '';
                form.elements['filiere'].value = d.etudes.filiere || '';
                form.elements['diplome'].value = d.etudes.diplome || '';
            }
            if (d.parrain) {
                form.elements['nom_parrain'].value = d.parrain.nom_parrain || d.parrain.parrain_membre_nom || '';
                form.elements['telephone_parrain'].value = d.parrain.telephone_parrain || '';
                form.elements['lien_parrain'].value = d.parrain.lien || '';
            }
        }).catch(function () { /* géré par App.ajax */ });
    }

    // ------------------------------------------------------------------
    // Envoi du formulaire (multipart pour permettre l'upload de photo)
    // ------------------------------------------------------------------
    function collecter(action) {
        var sc = selSecteurChefferie.value;
        var adresse = {
            ville_id: selVille.value,
            commune_id: selCommune.value,
            quartier_id: selQuartier.value,
            avenue_texte: document.getElementById('champAvenue').value,
            numero: document.getElementById('champNumero').value,
            reference: document.getElementById('champReference').value
        };
        var origine = {
            province_id: selOrigineProvince.value,
            territoire_id: selTerritoire.value,
            secteur_id: sc.indexOf('s-') === 0 ? sc.slice(2) : '',
            chefferie_id: sc.indexOf('c-') === 0 ? sc.slice(2) : '',
            groupement_id: selGroupement.value,
            village_id: selVillage.value
        };

        var fd = new FormData();
        if (membreId) { fd.append('membre_id', String(membreId)); }
        fd.append('action', action);
        [
            'nom', 'postnom', 'prenom', 'sexe', 'date_naissance', 'lieu_naissance',
            'etat_civil', 'nombre_enfants', 'nationalite', 'pays_id', 'groupe_sanguin', 'categorie',
            'signe_particulier', 'telephone', 'whatsapp', 'email', 'profession',
            'employeur', 'secteur_activite', 'niveau_etudes', 'etablissement',
            'filiere', 'diplome', 'nom_parrain', 'telephone_parrain', 'lien_parrain'
        ].forEach(function (c) {
            if (form.elements[c]) { fd.append(c, form.elements[c].value || ''); }
        });
        fd.append('province_id', selProvince.value);
        fd.append('adresse', JSON.stringify(adresse));
        fd.append('origine', JSON.stringify(origine));
        var enrRural = milieuEnr() === 'rural';
        var scEnr = selEnrSecChef.value;
        fd.append('enregistrement', JSON.stringify({
            milieu: milieuEnr(),
            ville_id: enrRural ? '' : selEnrVille.value,
            commune_id: enrRural ? '' : selEnrCommune.value,
            territoire_id: enrRural ? selEnrTerritoire.value : '',
            secteur_id: enrRural && scEnr.indexOf('s-') === 0 ? scEnr.slice(2) : '',
            chefferie_id: enrRural && scEnr.indexOf('c-') === 0 ? scEnr.slice(2) : ''
        }));

        var photo = document.getElementById('champPhoto');
        if (photo && photo.files && photo.files[0]) {
            fd.append('photo', photo.files[0]);
        }
        return fd;
    }

    // ------------------------------------------------------------------
    // Hors ligne : référentiel des provinces choisies gardé sur l'appareil,
    // et adhésion mise en file d'attente si le réseau manque.
    // ------------------------------------------------------------------
    function majBandeauHorsLigne() {
        var bandeau = document.getElementById('bandeauHorsLigne');
        if (!bandeau || !window.HorsLigne) { return; }
        HorsLigne.provincesPreparees().then(function (liste) {
            var noms = liste.map(function (p) { return p.province; }).join(', ');
            bandeau.classList.toggle('alert-warning', !navigator.onLine);
            bandeau.classList.toggle('alert-light', navigator.onLine);
            document.getElementById('texteHorsLigne').innerHTML = (navigator.onLine
                ? '<i class="bi bi-wifi me-1"></i>En ligne. '
                : '<i class="bi bi-wifi-off me-1"></i><strong>Hors ligne</strong> : la saisie continue, l\'adhésion sera envoyée au retour du réseau. ')
                + (noms ? 'Listes disponibles sans réseau : ' + App.esc(noms) + '.'
                        : 'Choisissez une province (en ligne) pour garder ses listes sur cet appareil.');
        });
    }
    function preparer(provinceId) {
        if (window.HorsLigne && provinceId) { HorsLigne.preparerProvince(provinceId).then(majBandeauHorsLigne); }
    }
    selProvince.addEventListener('change', function () { preparer(selProvince.value); });
    selOrigineProvince.addEventListener('change', function () { preparer(selOrigineProvince.value); });
    window.addEventListener('online', majBandeauHorsLigne);
    window.addEventListener('offline', majBandeauHorsLigne);
    document.addEventListener('DOMContentLoaded', function () {
        majBandeauHorsLigne();
        if (selProvince.value) { preparer(selProvince.value); }
        var maj = document.getElementById('btnMajHorsLigne');
        if (maj) {
            maj.addEventListener('click', function () {
                if (!navigator.onLine) { App.toast('warning', 'Connexion nécessaire pour mettre à jour les listes.'); return; }
                var ids = [selProvince.value, selOrigineProvince.value].filter(Boolean);
                if (!ids.length) { App.toast('info', 'Choisissez d\'abord une province.'); return; }
                Promise.all(ids.map(function (id) { return HorsLigne.preparerProvince(id, true); })).then(function () {
                    App.toast('success', 'Listes mises à jour sur cet appareil.');
                    majBandeauHorsLigne();
                });
            });
        }
    });

    function resumeDossier() {
        return [form.elements['nom'].value, form.elements['postnom'].value, form.elements['prenom'].value]
            .filter(Boolean).join(' ') + (form.elements['telephone'].value ? ' — ' + form.elements['telephone'].value : '');
    }
    function enregistrerHorsLigne(action) {
        if (membreId) {
            Swal.fire({ icon: 'warning', title: 'Hors ligne', text: 'La modification d\'un dossier existant demande une connexion. Seules les nouvelles adhésions peuvent être saisies sans réseau.' });
            return Promise.resolve(false);
        }
        return HorsLigne.mettreEnFile(collecter(action), resumeDossier()).then(function () {
            Swal.fire({ icon: 'success', title: 'Enregistrée sur l\'appareil',
                text: 'Pas de réseau : l\'adhésion est gardée sur ce téléphone et sera envoyée automatiquement dès le retour de la connexion.',
                confirmButtonText: 'Nouvelle adhésion' }).then(function () { window.location.reload(); });
            return true;
        }, function () {
            Swal.fire({ icon: 'error', title: 'Enregistrement impossible', text: 'Le stockage de cet appareil est indisponible.' });
            return false;
        });
    }

    var envoiEnCours = false;
    function envoyer(action) {
        if (envoiEnCours) { return; }
        if (!form.reportValidity()) { return; }
        if (!navigator.onLine && window.HorsLigne) { enregistrerHorsLigne(action); return; }
        envoiEnCours = true;
        document.getElementById('btnBrouillon').disabled = true;
        document.getElementById('btnSoumettre').disabled = true;

        App.ajax('api/adhesions/enregistrer.php', { method: 'POST', data: collecter(action) }).then(function (rep) {
            if (!rep.success && window.HorsLigne && HorsLigne.horsLigne(rep)) {
                envoiEnCours = false;
                document.getElementById('btnBrouillon').disabled = false;
                document.getElementById('btnSoumettre').disabled = false;
                enregistrerHorsLigne(action);
                return;
            }
            if (!rep.success) {
                envoiEnCours = false;
                document.getElementById('btnBrouillon').disabled = false;
                document.getElementById('btnSoumettre').disabled = false;
                var details = rep.errors ? Object.values(rep.errors).join('\n') : '';
                Swal.fire({ icon: 'error', title: rep.message, text: details });
                return;
            }
            var suite = function () { window.location.href = App.baseUrl + '/adhesions'; };
            if (rep.data.doublons && rep.data.doublons.length) {
                var liste = rep.data.doublons.map(function (x) {
                    return '• ' + x.nom_complet + (x.date_naissance ? ' (né(e) le ' + x.date_naissance + ')' : '')
                        + ' — similarité ' + x.score + '%';
                }).join('\n');
                Swal.fire({
                    icon: 'warning',
                    title: 'Doublons potentiels détectés',
                    text: rep.message + '\n\n' + liste,
                    confirmButtonColor: App.couleur('primaire')
                }).then(suite);
            } else {
                App.toast('success', rep.message);
                setTimeout(suite, 900);
            }
        }).catch(function (err) {
            envoiEnCours = false;
            document.getElementById('btnBrouillon').disabled = false;
            document.getElementById('btnSoumettre').disabled = false;
            // Réseau coupé pendant l'envoi (sans réponse du serveur) : garder sur l'appareil
            if (window.HorsLigne && !(err && err.meta)) { enregistrerHorsLigne(action); }
        });
    }

    document.getElementById('btnBrouillon').addEventListener('click', function () { envoyer('brouillon'); });
    form.addEventListener('submit', function (e) { e.preventDefault(); envoyer('soumettre'); });

    document.addEventListener('DOMContentLoaded', prefixer);
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
