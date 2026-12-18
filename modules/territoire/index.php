<?php
/**
 * ACEDE — Module Territoire : découpage territorial de la RDC
 * Provinces > Villes/Territoires > Communes/Secteurs/Chefferies >
 * Quartiers/Groupements > Avenues/Villages
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('territoire.voir');

$titrePage = 'Territoire';
$pageActive = 'territoire';
$peutGerer = Auth::peut('territoire.gerer');

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Découpage territorial</h1>
        <p class="sous-titre-page mb-0">Provinces, villes, communes, quartiers, territoires, secteurs, chefferies, groupements, villages et avenues</p>
    </div>
    <?php if ($peutGerer): ?>
        <div class="d-flex gap-2">
        <?php if (Auth::estNational()): ?>
            <a href="<?= e(route('territoire.referentiel')) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-cloud-download me-1"></i>Référentiel RDC
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" id="btnAjouter" disabled>
            <i class="bi bi-plus-lg me-1"></i>Ajouter
        </button>
        </div>
    <?php endif; ?>
</div>

<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-6 col-md-3">
            <label class="form-label small mb-1">Niveau</label>
            <select class="form-select form-select-sm" id="selNiveau">
                <option value="provinces" selected>Provinces</option>
                <option value="villes">Villes</option>
                <option value="territoires">Territoires</option>
                <option value="communes">Communes</option>
                <option value="quartiers">Quartiers</option>
                <option value="secteurs">Secteurs</option>
                <option value="chefferies">Chefferies</option>
                <option value="groupements">Groupements</option>
                <option value="villages">Villages</option>
                <option value="avenues">Avenues</option>
            </select>
        </div>
        <div class="col-6 col-md-3 d-none" id="blocVariante">
            <label class="form-label small mb-1">Rattachement</label>
            <select class="form-select form-select-sm" id="selVariante"></select>
        </div>
        <div class="col-12 col-md-6" id="blocCascade">
            <div class="row g-2" id="conteneurCascade"></div>
        </div>
    </div>
    <div class="row g-2 mt-1">
        <div class="col-12 col-md-6">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche" placeholder="Rechercher par nom...">
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 160px;"></span>
                <span class="skeleton" style="flex: 0 0 100px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead id="enteteListe"></thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php if ($peutGerer): ?>
<!-- Modal ajout / modification -->
<div class="modal fade" id="modalEntite" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formEntite">
                <div class="modal-header">
                    <h5 class="modal-title" id="titreModalEntite">Ajouter</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="champEntiteId">
                    <div class="mb-3">
                        <label class="form-label">Nom <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="champEntiteNom" maxlength="150" required>
                    </div>
                    <div class="row g-2 d-none" id="blocChampsProvince">
                        <div class="col-4 mb-3">
                            <label class="form-label">Code <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="champEntiteCode" maxlength="5" placeholder="Ex : KIN">
                        </div>
                        <div class="col-8 mb-3">
                            <label class="form-label">Chef-lieu</label>
                            <input type="text" class="form-control" id="champEntiteChefLieu" maxlength="100">
                        </div>
                    </div>
                    <div class="small text-muted" id="rappelRattachement"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var peutGerer = <?= $peutGerer ? 'true' : 'false' ?>;
    var etat = { page: 1, niveau: 'provinces', variante: null };

    // ------------------------------------------------------------------
    // Configuration : pour chaque niveau, une ou plusieurs variantes de
    // rattachement. Chaque variante = chaîne de sélecteurs (étapes) menant
    // au parent direct (parentCol).
    // ------------------------------------------------------------------
    var E = function (niveau, parent, libelle) { return { niveau: niveau, parent: parent, libelle: libelle }; };
    var CONFIG = {
        provinces:  { 'Standard': { etapes: [], parentCol: null } },
        villes:     { 'Standard': { etapes: [E('provinces', null, 'Province')], parentCol: 'province_id' } },
        territoires:{ 'Standard': { etapes: [E('provinces', null, 'Province')], parentCol: 'province_id' } },
        communes: {
            'Par province': { etapes: [E('provinces', null, 'Province')], parentCol: 'province_id' },
            'Par ville':    { etapes: [E('provinces', null, 'Province'), E('villes', 'province_id', 'Ville')], parentCol: 'ville_id' }
        },
        quartiers:  { 'Standard': { etapes: [E('provinces', null, 'Province'),
                                             E('communes', 'province_id', 'Commune')], parentCol: 'commune_id' } },
        secteurs:   { 'Standard': { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire')], parentCol: 'territoire_id' } },
        chefferies: { 'Standard': { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire')], parentCol: 'territoire_id' } },
        groupements: {
            'Secteur':   { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire'),
                                    E('secteurs', 'territoire_id', 'Secteur')], parentCol: 'secteur_id' },
            'Chefferie': { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire'),
                                    E('chefferies', 'territoire_id', 'Chefferie')], parentCol: 'chefferie_id' }
        },
        villages: {
            'Secteur':   { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire'),
                                    E('secteurs', 'territoire_id', 'Secteur'), E('groupements', 'secteur_id', 'Groupement')], parentCol: 'groupement_id' },
            'Chefferie': { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire'),
                                    E('chefferies', 'territoire_id', 'Chefferie'), E('groupements', 'chefferie_id', 'Groupement')], parentCol: 'groupement_id' }
        },
        avenues: {
            'Quartier (urbain)': { etapes: [E('provinces', null, 'Province'), E('communes', 'province_id', 'Commune'),
                                            E('quartiers', 'commune_id', 'Quartier')], parentCol: 'quartier_id' },
            'Village (rural)':   { etapes: [E('provinces', null, 'Province'), E('territoires', 'province_id', 'Territoire'),
                                            E('secteurs', 'territoire_id', 'Secteur'), E('groupements', 'secteur_id', 'Groupement'),
                                            E('villages', 'groupement_id', 'Village')], parentCol: 'village_id' }
        }
    };

    function config() {
        var variantes = CONFIG[etat.niveau];
        var cles = Object.keys(variantes);
        if (!etat.variante || cles.indexOf(etat.variante) === -1) { etat.variante = cles[0]; }
        return variantes[etat.variante];
    }

    // ------------------------------------------------------------------
    // Cascade de sélecteurs
    // ------------------------------------------------------------------
    function construireCascade() {
        var cfg = config();
        var conteneur = document.getElementById('conteneurCascade');
        conteneur.innerHTML = '';

        cfg.etapes.forEach(function (etape, index) {
            var col = document.createElement('div');
            col.className = 'col';
            col.innerHTML = '<label class="form-label small mb-1">' + App.esc(etape.libelle) + '</label>'
                + '<select class="form-select form-select-sm js-cascade" data-index="' + index + '"><option value="">—</option></select>';
            conteneur.appendChild(col);
        });

        conteneur.querySelectorAll('.js-cascade').forEach(function (sel) {
            sel.addEventListener('change', function () {
                var index = parseInt(sel.dataset.index, 10);
                chargerEtape(index + 1).then(function () {
                    etat.page = 1;
                    chargerListe();
                });
            });
        });

        return chargerEtape(0);
    }

    /** Charge les options de l'étape donnée puis vide les étapes suivantes. */
    function chargerEtape(index) {
        var cfg = config();
        var selects = document.querySelectorAll('#conteneurCascade .js-cascade');
        for (var i = index; i < selects.length; i++) {
            selects[i].innerHTML = '<option value="">—</option>';
        }
        if (index >= cfg.etapes.length) { return Promise.resolve(); }

        var etape = cfg.etapes[index];
        var qs = 'niveau=' + etape.niveau;
        if (etape.parent) {
            var parentValeur = index > 0 ? selects[index - 1].value : '';
            if (!parentValeur) { return Promise.resolve(); }
            qs += '&parent=' + etape.parent + '&parent_id=' + parentValeur;
        }
        return App.ajax('api/territoire/options.php?' + qs).then(function (rep) {
            if (!rep.success) { return; }
            rep.data.forEach(function (o) {
                var opt = document.createElement('option');
                opt.value = o.id;
                opt.textContent = o.nom;
                selects[index].appendChild(opt);
            });
        });
    }

    /** Valeur du parent direct sélectionné (dernière étape de la cascade). */
    function parentSelectionne() {
        var cfg = config();
        if (!cfg.parentCol) { return null; }
        var selects = document.querySelectorAll('#conteneurCascade .js-cascade');
        var dernier = selects[selects.length - 1];
        return dernier && dernier.value ? dernier.value : null;
    }

    // ------------------------------------------------------------------
    // Liste
    // ------------------------------------------------------------------
    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var cfg = config();
        var qs = new URLSearchParams({ niveau: etat.niveau, page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        if (q) { qs.append('q', q); }
        var parentId = parentSelectionne();
        if (cfg.parentCol && parentId) {
            qs.append('parent', cfg.parentCol);
            qs.append('parent_id', parentId);
        }

        App.ajax('api/territoire/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }

            var estProvinces = etat.niveau === 'provinces';
            document.getElementById('enteteListe').innerHTML = '<tr>'
                + (estProvinces ? '<th>Code</th>' : '')
                + '<th>Nom</th>'
                + (estProvinces ? '<th>Chef-lieu</th>' : '<th>Rattachement</th>')
                + '<th>Créé le</th>'
                + (peutGerer ? '<th class="text-end">Actions</th>' : '')
                + '</tr>';

            var corps = document.getElementById('corpsListe');
            var nbColonnes = 3 + (estProvinces ? 1 : 0) + (peutGerer ? 1 : 0);
            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="' + nbColonnes + '" class="text-center text-muted py-4">'
                    + 'Aucune entité à ce niveau' + (config().parentCol && !parentSelectionne()
                        ? ' — sélectionnez d\'abord le rattachement ci-dessus' : '') + '</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (t) {
                    var parents = Object.keys(t).filter(function (k) { return k.endsWith('_nom') && t[k]; })
                        .map(function (k) { return t[k]; }).join(' / ');
                    var actions = '';
                    if (peutGerer) {
                        actions = '<td class="text-end"><div class="btn-group btn-group-sm">'
                            + '<button type="button" class="btn btn-outline-primary js-modifier" title="Modifier" '
                            + "data-entite='" + JSON.stringify(t).replace(/'/g, '&#39;') + "'>"
                            + '<i class="bi bi-pencil"></i></button>'
                            + '<button type="button" class="btn btn-outline-danger js-supprimer" title="Supprimer" '
                            + 'data-id="' + t.id + '" data-nom="' + App.esc(t.nom) + '">'
                            + '<i class="bi bi-trash"></i></button></div></td>';
                    }
                    return '<tr>'
                        + (estProvinces ? '<td class="fw-semibold">' + App.esc(t.code || '—') + '</td>' : '')
                        + '<td class="fw-semibold">' + App.esc(t.nom) + '</td>'
                        + (estProvinces ? '<td>' + App.esc(t.chef_lieu || '—') + '</td>'
                                        : '<td>' + App.esc(parents || '—') + '</td>')
                        + '<td class="text-nowrap">' + App.esc(t.cree_le) + '</td>'
                        + actions
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
            majBoutonAjouter();
            brancherActions();
        }).catch(function () { /* géré par App.ajax */ });
    }

    function majBoutonAjouter() {
        var btn = document.getElementById('btnAjouter');
        if (!btn) { return; }
        var cfg = config();
        btn.disabled = !!(cfg.parentCol && !parentSelectionne());
        btn.title = btn.disabled ? 'Sélectionnez d\'abord le rattachement dans la cascade' : '';
    }

    // ------------------------------------------------------------------
    // Ajout / modification / suppression
    // ------------------------------------------------------------------
    function ouvrirModal(entite) {
        var estProvinces = etat.niveau === 'provinces';
        document.getElementById('titreModalEntite').textContent =
            (entite ? 'Modifier' : 'Ajouter') + ' — ' + etat.niveau;
        document.getElementById('champEntiteId').value = entite ? entite.id : '';
        document.getElementById('champEntiteNom').value = entite ? entite.nom : '';
        document.getElementById('blocChampsProvince').classList.toggle('d-none', !estProvinces);
        document.getElementById('champEntiteCode').value = entite && entite.code ? entite.code : '';
        document.getElementById('champEntiteChefLieu').value = entite && entite.chef_lieu ? entite.chef_lieu : '';

        var rappel = document.getElementById('rappelRattachement');
        var cfg = config();
        if (cfg.parentCol && !entite) {
            var selects = document.querySelectorAll('#conteneurCascade .js-cascade');
            var dernier = selects[selects.length - 1];
            rappel.textContent = 'Rattachement : ' + (dernier.options[dernier.selectedIndex] || {}).text;
        } else {
            rappel.textContent = '';
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEntite')).show();
    }

    function brancherActions() {
        if (!peutGerer) { return; }
        document.querySelectorAll('.js-modifier').forEach(function (btn) {
            btn.addEventListener('click', function () { ouvrirModal(JSON.parse(btn.dataset.entite)); });
        });
        document.querySelectorAll('.js-supprimer').forEach(function (btn) {
            btn.addEventListener('click', function () {
                Swal.fire({
                    icon: 'warning',
                    title: 'Supprimer « ' + btn.dataset.nom + ' » ?',
                    input: 'text',
                    inputLabel: 'Motif de la suppression (obligatoire)',
                    showCancelButton: true,
                    confirmButtonText: 'Supprimer',
                    cancelButtonText: 'Annuler',
                    confirmButtonColor: App.couleur('accent'),
                    inputValidator: function (v) { if (!v || !v.trim()) { return 'Le motif est obligatoire.'; } }
                }).then(function (r) {
                    if (!r.isConfirmed) { return; }
                    App.ajax('api/territoire/supprimer.php', {
                        method: 'POST',
                        data: { niveau: etat.niveau, id: parseInt(btn.dataset.id, 10), motif: r.value.trim() }
                    }).then(function (rep) {
                        App.toast(rep.success ? 'success' : 'error', rep.message);
                        if (rep.success) { chargerListe(); }
                    });
                });
            });
        });
    }

    // ------------------------------------------------------------------
    // Initialisation
    // ------------------------------------------------------------------
    function changerNiveau() {
        etat.niveau = document.getElementById('selNiveau').value;
        etat.variante = null;
        etat.page = 1;

        // Sélecteur de variante si plusieurs rattachements possibles
        var variantes = Object.keys(CONFIG[etat.niveau]);
        var blocVariante = document.getElementById('blocVariante');
        var selVariante = document.getElementById('selVariante');
        if (variantes.length > 1) {
            blocVariante.classList.remove('d-none');
            selVariante.innerHTML = variantes.map(function (v) {
                return '<option value="' + App.esc(v) + '">' + App.esc(v) + '</option>';
            }).join('');
        } else {
            blocVariante.classList.add('d-none');
        }

        construireCascade().then(chargerListe);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('selNiveau').addEventListener('change', changerNiveau);
        document.getElementById('selVariante').addEventListener('change', function () {
            etat.variante = document.getElementById('selVariante').value;
            etat.page = 1;
            construireCascade().then(chargerListe);
        });
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(function () {
            etat.page = 1;
            chargerListe();
        }));

        var btnAjouter = document.getElementById('btnAjouter');
        if (btnAjouter) {
            btnAjouter.addEventListener('click', function () { ouvrirModal(null); });
        }
        var form = document.getElementById('formEntite');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var cfg = config();
                var donnees = {
                    niveau: etat.niveau,
                    id: parseInt(document.getElementById('champEntiteId').value, 10) || 0,
                    nom: document.getElementById('champEntiteNom').value,
                    code: document.getElementById('champEntiteCode').value,
                    chef_lieu: document.getElementById('champEntiteChefLieu').value
                };
                if (cfg.parentCol && !donnees.id) {
                    donnees[cfg.parentCol] = parentSelectionne();
                }
                App.ajax('api/territoire/enregistrer.php', { method: 'POST', data: donnees }).then(function (rep) {
                    App.toast(rep.success ? 'success' : 'error', rep.message);
                    if (rep.success) {
                        bootstrap.Modal.getInstance(document.getElementById('modalEntite')).hide();
                        chargerListe();
                    }
                });
            });
        }

        changerNiveau();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
