<?php
/**
 * ACEDE — Affectations : organigramme des structures du parti
 *
 * On part de la structure, pas du membre :
 *   1. choisir une structure (direction nationale, fédérations, sections…) ;
 *   2. voir tous ses postes, pourvus ou vacants ;
 *   3. cliquer sur un poste → Nommer / Remplacer / Terminer.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requireOnePermission(['structures.voir', 'membres.voir']);

$titrePage = 'Affectations';
$pageActive = 'affectations';
require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="titre-page">Affectations</h1>
        <p class="sous-titre-page mb-0">Choisissez une structure, puis nommez, remplacez ou terminez les titulaires de ses postes</p>
    </div>
</div>

<div class="row g-3">
    <!-- 1. Structures -->
    <div class="col-12 col-lg-4">
        <div class="carte p-3 h-100" id="blocStructures">
            <h2 class="h6 fw-semibold mb-2"><span class="badge rounded-pill text-bg-primary me-1">1</span>Structure</h2>
            <input type="search" class="form-control form-control-sm mb-2" id="filtreStructures" placeholder="Filtrer : nom, province…">
            <div class="contenu-skeleton"><div class="skeleton skeleton-chart"></div></div>
            <div class="contenu-reel d-none overflow-auto" style="max-height: 70vh;" id="listeStructures"></div>
        </div>
    </div>

    <!-- 2. Organigramme -->
    <div class="col-12 col-lg-8">
        <div class="carte p-3" id="blocOrganigramme">
            <div id="enteteStructure" class="mb-3">
                <h2 class="h6 fw-semibold mb-0"><span class="badge rounded-pill text-bg-primary me-1">2</span>Postes</h2>
                <p class="text-muted small mb-0">Sélectionnez une structure à gauche.</p>
            </div>
            <div id="postes"></div>
            <div id="historique" class="mt-3"></div>
        </div>
    </div>
</div>

<!-- Modal : nommer / remplacer -->
<div class="modal fade" id="modalNommer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" id="formNommer" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title" id="titreNommer">Nommer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="contexteNommer"></div>
                <div class="alert alert-warning py-2 small d-none" id="alerteRemplacement"></div>
                <label class="form-label small mb-1" for="rechercheNommer">Membre à nommer</label>
                <input type="search" class="form-control" id="rechercheNommer" placeholder="Nom, post-nom, prénom ou numéro…">
                <div class="list-group mt-1" id="resultatsNommer"></div>
                <div class="border rounded p-2 mt-2 d-none" id="membreChoisi"></div>
                <label class="form-label small mb-1 mt-3" for="dateNommer">Prise de fonction le</label>
                <input type="date" class="form-control" id="dateNommer" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" id="btnConfirmerNommer" disabled>Nommer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal : terminer une fonction -->
<div class="modal fade" id="modalTerminer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="formTerminer">
            <div class="modal-header">
                <h5 class="modal-title">Mettre fin à la fonction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3" id="contexteTerminer"></p>
                <label class="form-label small mb-1" for="dateTerminer">Fin de fonction le</label>
                <input type="date" class="form-control" id="dateTerminer" required>
                <label class="form-label small mb-1 mt-3" for="motifTerminer">Motif (facultatif)</label>
                <input type="text" class="form-control" id="motifTerminer" maxlength="255" placeholder="Fin de mandat, démission, décès…">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-danger">Terminer la fonction</button>
            </div>
        </form>
    </div>
</div>

<?php ob_start(); ?>
<script src="<?= e(asset_url('assets/js/fiche-membre.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/affectations.js')) ?>"></script>
<script>
(function () {
    'use strict';

    var structures = [], courante = null, peutGerer = false, afficherTout = false;
    var nommer = { fonctionId: null, membreId: null, remplacer: false };
    var terminerId = null;

    function aujourdhui() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function lienMembre(id, nom) { return '<a href="#" class="js-fiche fw-semibold" data-membre="' + (+id) + '">' + App.esc(nom) + '</a>'; }

    // ------------------------------------------------------------------
    // 1. Liste des structures, groupées : Direction nationale puis provinces
    // ------------------------------------------------------------------
    function dessinerStructures() {
        var filtre = document.getElementById('filtreStructures').value.trim().toLowerCase();
        var groupes = {};
        structures.forEach(function (s) {
            var groupe = s.nationale ? 'Direction nationale' : s.province;
            if (filtre && (s.nom + ' ' + groupe + ' ' + (s.type || '')).toLowerCase().indexOf(filtre) === -1) { return; }
            (groupes[groupe] = groupes[groupe] || []).push(s);
        });
        var noms = Object.keys(groupes);
        document.getElementById('listeStructures').innerHTML = noms.length ? noms.map(function (g) {
            return '<div class="small text-uppercase text-muted fw-semibold mt-2 mb-1">' + App.esc(g) + '</div>'
                + '<div class="list-group mb-1">' + groupes[g].map(function (s) {
                    var complet = s.postes > 0 && s.postes_pourvus >= s.postes;
                    return '<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center js-structure'
                        + (courante && courante.id === +s.id ? ' active' : '') + '" data-id="' + (+s.id) + '">'
                        + '<span><span class="d-block">' + App.esc(s.nom) + '</span><span class="small opacity-75">' + App.esc(s.type || '') + '</span></span>'
                        + '<span class="text-end small"><span class="badge ' + (complet ? 'text-bg-success' : 'text-bg-light border') + '" title="Postes clés pourvus">'
                        + s.postes_pourvus + ' / ' + s.postes + '</span><span class="d-block opacity-75">' + s.effectif + ' membre(s)</span></span></button>';
                }).join('') + '</div>';
        }).join('') : '<p class="text-muted small">Aucune structure. Créez-en dans « Structures du parti ».</p>';
    }

    function chargerStructures(puis) {
        App.montrerSkeleton('#blocStructures');
        App.ajax('api/affectations/structures.php', { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            structures = rep.data.structures;
            peutGerer = rep.data.peut_gerer;
            dessinerStructures();
            App.cacherSkeleton('#blocStructures');
            if (puis) { puis(); }
        });
    }

    // ------------------------------------------------------------------
    // 2. Organigramme de la structure choisie
    // ------------------------------------------------------------------
    function ouvrirStructure(id) {
        App.ajax('api/affectations/organigramme.php?structure_id=' + encodeURIComponent(id)).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            courante = rep.data.structure;
            courante.id = +courante.id;
            courante.peut_gerer = rep.data.peut_gerer;
            history.replaceState(null, '', '?structure=' + courante.id);
            dessinerStructures();
            dessinerOrganigramme(rep.data);
        });
    }

    function dessinerOrganigramme(d) {
        var s = d.structure;
        var postesPrincipaux = d.postes.filter(function (p) { return p.principal; });
        var uniques = postesPrincipaux.filter(function (p) { return p.unique; });
        var pourvus = uniques.filter(function (p) { return p.titulaires.length; }).length;
        document.getElementById('enteteStructure').innerHTML =
            '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">'
            + '<div><h2 class="h5 fw-semibold mb-0">' + App.esc(s.nom) + '</h2>'
            + '<div class="small text-muted">' + App.esc(s.type || '') + ' · ' + (s.nationale ? 'Niveau national' : 'Province ' + App.esc(s.province))
            + (s.parent ? ' · rattachée à ' + App.esc(s.parent) : '') + '</div></div>'
            + '<div class="text-end"><span class="badge text-bg-' + (pourvus === uniques.length ? 'success' : 'warning') + ' fs-6">'
            + pourvus + ' / ' + uniques.length + ' postes pourvus</span>'
            + (d.postes.length > postesPrincipaux.length
                ? '<div class="form-check form-switch small mt-1"><input class="form-check-input" type="checkbox" id="afficherTout"' + (afficherTout ? ' checked' : '')
                  + '><label class="form-check-label" for="afficherTout">Afficher aussi les fonctions locales</label></div>' : '')
            + '</div></div>'
            + (!d.peut_gerer ? '<div class="small text-muted mt-1"><i class="bi bi-lock me-1"></i>Consultation seulement : vous ne pouvez pas modifier cette structure.</div>' : '');

        var visibles = d.postes.filter(function (p) { return p.principal || afficherTout || p.titulaires.length; });
        document.getElementById('postes').innerHTML = '<div class="table-responsive"><table class="table align-middle mb-0">'
            + '<thead><tr><th>Poste</th><th>Titulaire</th><th>Depuis</th><th class="text-end">Actions</th></tr></thead><tbody>'
            + visibles.map(function (p) {
                var actions = '';
                if (d.peut_gerer && p.unique) {
                    actions = p.titulaires.length
                        ? '<button type="button" class="btn btn-sm btn-outline-primary js-nommer" data-fonction="' + p.fonction_id + '" data-remplacer="1">Remplacer</button> '
                          + '<button type="button" class="btn btn-sm btn-outline-danger js-terminer" data-affectation="' + p.titulaires[0].affectation_id + '">Terminer</button>'
                        : '<button type="button" class="btn btn-sm btn-primary js-nommer" data-fonction="' + p.fonction_id + '">Nommer</button>';
                } else if (d.peut_gerer) {
                    actions = '<button type="button" class="btn btn-sm btn-outline-primary js-nommer" data-fonction="' + p.fonction_id + '">Ajouter</button>';
                }
                var titulaires = p.titulaires.length ? p.titulaires.map(function (t) {
                    return '<div class="d-flex justify-content-between align-items-center gap-2">' + '<span>' + lienMembre(t.membre_id, t.membre)
                        + '<span class="small text-muted"> · ' + App.esc(t.province || 'sans province') + '</span></span>'
                        + (d.peut_gerer && !p.unique ? '<button type="button" class="btn btn-sm btn-link text-danger p-0 js-terminer" data-affectation="'
                            + t.affectation_id + '" title="Terminer"><i class="bi bi-x-circle"></i></button>' : '') + '</div>';
                }).join('') : '<span class="badge text-bg-light border text-danger">Vacant</span>';
                return '<tr data-fonction="' + p.fonction_id + '" data-libelle="' + App.esc(p.fonction) + '">'
                    + '<td class="fw-semibold">' + App.esc(p.fonction)
                    + (p.unique ? '' : '<div class="small text-muted fw-normal">plusieurs titulaires possibles</div>') + '</td>'
                    + '<td>' + titulaires + '</td>'
                    + '<td class="small text-nowrap">' + p.titulaires.map(function (t) { return App.esc(t.depuis); }).join('<br>') + '</td>'
                    + '<td class="text-end text-nowrap">' + actions + '</td></tr>';
            }).join('') + '</tbody></table></div>';

        document.getElementById('historique').innerHTML = d.historique.length
            ? '<details><summary class="small text-muted">Anciens titulaires (' + d.historique.length + ')</summary>'
              + '<table class="table table-sm small mt-2 mb-0"><tbody>' + d.historique.map(function (h) {
                  return '<tr><td>' + App.esc(h.fonction) + '</td><td>' + lienMembre(h.membre_id, h.membre) + '</td><td>'
                      + App.esc(h.debut) + ' → ' + App.esc(h.fin) + '</td></tr>';
              }).join('') + '</tbody></table></details>'
            : '';

        var bascule = document.getElementById('afficherTout');
        if (bascule) { bascule.addEventListener('change', function () { afficherTout = bascule.checked; dessinerOrganigramme(d); }); }
        dernierOrganigramme = d;
    }
    var dernierOrganigramme = null;

    function rafraichir() {
        chargerStructures(function () { if (courante) { ouvrirStructure(courante.id); } });
    }

    // ------------------------------------------------------------------
    // 3. Nommer / remplacer
    // ------------------------------------------------------------------
    function ouvrirNommer(fonctionId, remplacer) {
        var poste = dernierOrganigramme.postes.find(function (p) { return p.fonction_id === fonctionId; });
        nommer = { fonctionId: fonctionId, membreId: null, remplacer: remplacer };
        document.getElementById('titreNommer').textContent = (remplacer ? 'Remplacer : ' : (poste.unique ? 'Nommer : ' : 'Ajouter : ')) + poste.fonction;
        document.getElementById('contexteNommer').textContent = courante.nom + (courante.nationale ? '' : ' · seuls les membres de ' + courante.province + ' sont proposés');
        var alerte = document.getElementById('alerteRemplacement');
        alerte.classList.toggle('d-none', !remplacer);
        if (remplacer) {
            alerte.textContent = poste.titulaires[0].membre + ' terminera sa fonction la veille de la prise de fonction du nouveau titulaire.';
        }
        document.getElementById('rechercheNommer').value = '';
        document.getElementById('resultatsNommer').innerHTML = '';
        document.getElementById('membreChoisi').classList.add('d-none');
        document.getElementById('dateNommer').value = aujourdhui();
        document.getElementById('dateNommer').max = aujourdhui();
        var btn = document.getElementById('btnConfirmerNommer');
        btn.disabled = true;
        btn.textContent = remplacer ? 'Remplacer' : 'Nommer';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNommer')).show();
        setTimeout(function () { document.getElementById('rechercheNommer').focus(); }, 400);
    }

    function chercherMembre() {
        var q = document.getElementById('rechercheNommer').value.trim();
        var zone = document.getElementById('resultatsNommer');
        if (q.length < 2) { zone.innerHTML = ''; return; }
        var url = 'api/membres/liste.php?par_page=8&q=' + encodeURIComponent(q)
            + (courante.nationale ? '' : '&province_id=' + encodeURIComponent(courante.province_id));
        App.ajax(url, { silencieux: true }).then(function (rep) {
            if (!rep.success) { return; }
            zone.innerHTML = rep.data.length ? rep.data.map(function (m) {
                var nom = [m.nom, m.postnom, m.prenom].filter(Boolean).join(' ');
                return '<button type="button" class="list-group-item list-group-item-action py-1 js-choisir" data-id="' + (+m.id) + '" data-nom="' + App.esc(nom)
                    + '" data-info="' + App.esc((m.numero_national || 'sans numéro') + ' · ' + (m.province || 'sans province')) + '">'
                    + '<strong>' + App.esc(nom) + '</strong> <span class="small text-muted">' + App.esc(m.numero_national || '') + ' · '
                    + App.esc(m.province || 'sans province') + '</span></button>';
            }).join('') : '<div class="list-group-item small text-muted">Aucun membre trouvé</div>';
        });
    }

    // ------------------------------------------------------------------
    // Événements
    // ------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', function () {
        var depart = +(new URLSearchParams(location.search).get('structure') || 0);
        chargerStructures(function () {
            var premiere = depart || (structures[0] && +structures[0].id);
            if (premiere) { ouvrirStructure(premiere); }
        });

        document.getElementById('filtreStructures').addEventListener('input', dessinerStructures);
        document.getElementById('listeStructures').addEventListener('click', function (e) {
            var b = e.target.closest('.js-structure');
            if (b) { afficherTout = false; ouvrirStructure(+b.dataset.id); }
        });

        document.getElementById('blocOrganigramme').addEventListener('click', function (e) {
            var fiche = e.target.closest('.js-fiche');
            if (fiche) { e.preventDefault(); App.ouvrirFicheMembre(fiche.dataset.membre); return; }
            var bNommer = e.target.closest('.js-nommer');
            if (bNommer) { ouvrirNommer(+bNommer.dataset.fonction, bNommer.dataset.remplacer === '1'); return; }
            var bTerminer = e.target.closest('.js-terminer');
            if (bTerminer) {
                terminerId = +bTerminer.dataset.affectation;
                var tr = bTerminer.closest('tr');
                document.getElementById('contexteTerminer').textContent = tr.dataset.libelle + ' — ' + courante.nom;
                document.getElementById('dateTerminer').value = aujourdhui();
                document.getElementById('dateTerminer').max = aujourdhui();
                document.getElementById('motifTerminer').value = '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTerminer')).show();
            }
        });

        document.getElementById('rechercheNommer').addEventListener('input', App.debounce(chercherMembre));
        document.getElementById('resultatsNommer').addEventListener('click', function (e) {
            var c = e.target.closest('.js-choisir');
            if (!c) { return; }
            nommer.membreId = +c.dataset.id;
            var choisi = document.getElementById('membreChoisi');
            choisi.innerHTML = '<i class="bi bi-person-check text-success me-1"></i><strong>' + App.esc(c.dataset.nom) + '</strong>'
                + '<div class="small text-muted">' + App.esc(c.dataset.info) + '</div>';
            choisi.classList.remove('d-none');
            document.getElementById('resultatsNommer').innerHTML = '';
            document.getElementById('btnConfirmerNommer').disabled = false;
        });

        document.getElementById('formNommer').addEventListener('submit', function (e) {
            e.preventDefault();
            if (!nommer.membreId) { return; }
            App.ajax('api/affectations/enregistrer.php', { method: 'POST', data: {
                membre_id: nommer.membreId, structure_id: courante.id, fonction_id: nommer.fonctionId,
                date_debut: document.getElementById('dateNommer').value, remplacer: nommer.remplacer
            } }).then(function (r) {
                var erreurs = r.errors ? Object.values(r.errors).join(' ') : '';
                App.toast(r.success ? 'success' : 'error', r.success ? r.message : (erreurs || r.message));
                if (r.success) {
                    bootstrap.Modal.getInstance(document.getElementById('modalNommer')).hide();
                    rafraichir();
                }
            });
        });

        document.getElementById('formTerminer').addEventListener('submit', function (e) {
            e.preventDefault();
            App.ajax('api/affectations/terminer.php', { method: 'POST', data: {
                id: terminerId, date_fin: document.getElementById('dateTerminer').value, motif: document.getElementById('motifTerminer').value
            } }).then(function (r) {
                App.toast(r.success ? 'success' : 'error', r.message);
                if (r.success) {
                    bootstrap.Modal.getInstance(document.getElementById('modalTerminer')).hide();
                    rafraichir();
                }
            });
        });
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
