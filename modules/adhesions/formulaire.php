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
                        <label class="form-label">Pays de nationalité</label>
                        <select class="form-select" name="pays_id">
                            <?php foreach ($paysListe as $pays): ?>
                                <option value="<?= (int) $pays['id'] ?>"><?= e($pays['nom']) ?></option>
                            <?php endforeach; ?>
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

        <!-- Champs masqués (conservés pour réactivation) -->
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
                <p class="text-muted small mb-0">Choisissez le milieu, puis précisez le lieu</p>
            </div>
        </div>

        <div class="milieu-switch mb-3" role="group" aria-label="Milieu de résidence">
            <input type="radio" class="btn-check" name="milieu" id="milieuUrbain" value="urbain" checked>
            <label class="milieu-option" for="milieuUrbain">
                <i class="bi bi-buildings"></i>
                <span>Urbain</span>
                <small>Ville · commune · quartier</small>
            </label>
            <input type="radio" class="btn-check" name="milieu" id="milieuRural" value="rural">
            <label class="milieu-option" for="milieuRural">
                <i class="bi bi-tree"></i>
                <span>Rural</span>
                <small>Territoire · secteur / chefferie</small>
            </label>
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

        <div class="row g-3 d-none" id="blocRural">
            <div class="col-12 col-md-6">
                <label class="form-label">Territoire</label>
                <select class="form-select" id="champTerritoire"><option value="">—</option></select>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label">Secteur / Chefferie</label>
                <select class="form-select" id="champSecteurChefferie"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-6">
                <label class="form-label">Groupement</label>
                <select class="form-select" id="champGroupement"><option value="">—</option></select>
            </div>
            <div class="col-6 col-md-6">
                <label class="form-label">Village</label>
                <select class="form-select" id="champVillage"><option value="">—</option></select>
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
        var qs = 'niveau=' + niveau + (parent ? '&parent=' + parent + '&parent_id=' + parentId : '');
        return App.ajax('api/territoire/options.php?' + qs).then(function (rep) {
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
    var blocUrbain = document.getElementById('blocUrbain');
    var blocRural = document.getElementById('blocRural');

    function milieuActuel() {
        return document.getElementById('milieuRural').checked ? 'rural' : 'urbain';
    }

    function afficherMilieu() {
        var rural = milieuActuel() === 'rural';
        blocUrbain.classList.toggle('d-none', rural);
        blocRural.classList.toggle('d-none', !rural);
    }

    // Secteurs ET chefferies d'un territoire, fusionnés dans une seule liste
    // (valeurs préfixées s-/c- pour distinguer les deux tables).
    function chargerSecteursChefferies(territoireId, valeurSelectionnee) {
        selSecteurChefferie.innerHTML = '<option value="">—</option>';
        if (!territoireId) { return Promise.resolve(); }
        var charger = function (niveau, prefixe, libelle) {
            return App.ajax('api/territoire/options.php?niveau=' + niveau
                + '&parent=territoire_id&parent_id=' + territoireId).then(function (rep) {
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

    function surChangementProvince(pre) {
        pre = pre || {};
        var pid = selProvince.value;
        var preSecChef = pre.secteur_id ? 's-' + pre.secteur_id : (pre.chefferie_id ? 'c-' + pre.chefferie_id : '');
        return Promise.all([
            chargerOptions(selVille, 'villes', 'province_id', pid, pre.ville_id),
            chargerOptions(selCommune, 'communes', 'province_id', pid, pre.commune_id),
            chargerOptions(selTerritoire, 'territoires', 'province_id', pid, pre.territoire_id)
        ]).then(function () {
            return chargerSecteursChefferies(selTerritoire.value, preSecChef);
        }).then(function () {
            var v = selSecteurChefferie.value;
            var parent = v.indexOf('s-') === 0 ? 'secteur_id' : 'chefferie_id';
            return Promise.all([
                chargerOptions(selQuartier, 'quartiers', 'commune_id', selCommune.value, pre.quartier_id),
                chargerOptions(selGroupement, 'groupements', parent, v.slice(2), pre.groupement_id)
            ]);
        }).then(function () {
            return chargerOptions(selVillage, 'villages', 'groupement_id', selGroupement.value, pre.village_id);
        });
    }

    document.getElementById('milieuUrbain').addEventListener('change', afficherMilieu);
    document.getElementById('milieuRural').addEventListener('change', afficherMilieu);

    selProvince.addEventListener('change', function () { surChangementProvince(); });

    // Cascade urbaine (commune rattachée à la province ; la ville est indicative)
    selCommune.addEventListener('change', function () {
        chargerOptions(selQuartier, 'quartiers', 'commune_id', selCommune.value);
    });

    // Cascade rurale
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
            if (selProvince.value) { surChangementProvince(); }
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
            if (a.territoire_id) {
                document.getElementById('milieuRural').checked = true;
            }
            afficherMilieu();
            surChangementProvince({
                ville_id: a.ville_id, commune_id: a.commune_id, quartier_id: a.quartier_id,
                territoire_id: a.territoire_id, secteur_id: a.secteur_id, chefferie_id: a.chefferie_id,
                groupement_id: a.groupement_id, village_id: a.village_id
            });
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
        var rural = milieuActuel() === 'rural';
        var sc = selSecteurChefferie.value;
        var adresse = {
            ville_id: rural ? '' : selVille.value,
            commune_id: rural ? '' : selCommune.value,
            quartier_id: rural ? '' : selQuartier.value,
            territoire_id: rural ? selTerritoire.value : '',
            secteur_id: rural && sc.indexOf('s-') === 0 ? sc.slice(2) : '',
            chefferie_id: rural && sc.indexOf('c-') === 0 ? sc.slice(2) : '',
            groupement_id: rural ? selGroupement.value : '',
            village_id: rural ? selVillage.value : '',
            avenue_texte: document.getElementById('champAvenue').value,
            numero: document.getElementById('champNumero').value,
            reference: document.getElementById('champReference').value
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

        var photo = document.getElementById('champPhoto');
        if (photo && photo.files && photo.files[0]) {
            fd.append('photo', photo.files[0]);
        }
        return fd;
    }

    var envoiEnCours = false;
    function envoyer(action) {
        if (envoiEnCours) { return; }
        if (!form.reportValidity()) { return; }
        envoiEnCours = true;
        document.getElementById('btnBrouillon').disabled = true;
        document.getElementById('btnSoumettre').disabled = true;

        App.ajax('api/adhesions/enregistrer.php', { method: 'POST', data: collecter(action) }).then(function (rep) {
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
        }).catch(function () {
            envoiEnCours = false;
            document.getElementById('btnBrouillon').disabled = false;
            document.getElementById('btnSoumettre').disabled = false;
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
