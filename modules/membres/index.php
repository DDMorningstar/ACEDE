<?php
/**
 * ACEDE — Module Membres : liste, recherche, fiche détaillée, actions
 * (modification via le formulaire d'adhésion, suspension, suppression, export)
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('membres.voir');

$titrePage = 'Membres';
$pageActive = 'membres';

// Provinces pour le filtre (comptes nationaux uniquement)
$provinces = [];
if (Auth::estNational()) {
    $provinces = Database::getInstance()
        ->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')
        ->fetchAll();
}

$rechercheInitiale = nettoyer((string) ($_GET['q'] ?? ''));

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Membres</h1>
        <p class="sous-titre-page mb-0">Consultation et gestion du fichier des membres</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (Auth::peut('membres.exporter')): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnExporter">
                <i class="bi bi-download me-1"></i>Exporter CSV
            </button>
        <?php endif; ?>
        <?php if (Auth::peut('membres.creer')): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(route('adhesions.formulaire')) ?>">
                <i class="bi bi-person-plus me-1"></i>Nouvelle adhésion
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filtres -->
<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label small mb-1">Recherche</label>
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   value="<?= e($rechercheInitiale) ?>"
                   placeholder="Nom, numéro national/provincial, téléphone...">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Statut</label>
            <select class="form-select form-select-sm" id="filtreStatut">
                <option value="">Tous</option>
                <option value="en_cours">En cours</option>
                <option value="actif">Actif</option>
                <option value="suspendu">Suspendu</option>
                <option value="radie">Radié</option>
                <option value="decede">Décédé</option>
                <option value="archive">Archivé</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Sexe</label>
            <select class="form-select form-select-sm" id="filtreSexe">
                <option value="">Tous</option>
                <option value="M">Hommes</option>
                <option value="F">Femmes</option>
            </select>
        </div>
        <?php if (!empty($provinces)): ?>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1">Province</label>
                <select class="form-select form-select-sm" id="filtreProvince">
                    <option value="">Toutes</option>
                    <option value="aucune">— Sans province —</option>
                    <?php foreach ($provinces as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= e($p['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-6 col-md-2">
            <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="btnReinitialiser">
                <i class="bi bi-x-circle me-1"></i>Réinitialiser
            </button>
        </div>
    </div>
</div>

<!-- Tableau -->
<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 130px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 80px;"></span>
                <span class="skeleton" style="flex: 0 0 110px;"></span>
                <span class="skeleton" style="flex: 0 0 90px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <?php if (Auth::peut('membres.modifier')): ?>
            <div class="d-none align-items-center flex-wrap gap-2 p-2 mb-2 rounded border bg-light" id="barreGroupee">
                <span class="small"><strong id="nbSelection">0</strong> membre(s) sélectionné(s)</span>
                <span class="small text-muted">· Catégorie :</span>
                <select class="form-select form-select-sm w-auto" id="categorieGroupee" aria-label="Nouvelle catégorie">
                    <?php foreach (categories_membre() as $code => $libelle): ?>
                        <option value="<?= e($code) ?>"><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-sm btn-primary" id="btnAppliquerCategorie"><i class="bi bi-tags me-1"></i>Appliquer</button>
                <button type="button" class="btn btn-sm btn-link" id="btnDeselectionner">Désélectionner</button>
            </div>
            <?php endif; ?>
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <?php if (Auth::peut('membres.modifier')): ?>
                            <th style="width:32px"><input class="form-check-input" type="checkbox" id="toutSelectionner" aria-label="Sélectionner la page"></th>
                        <?php endif; ?>
                        <th>N° national / provincial</th>
                        <th>Membre</th>
                        <th>Sexe</th>
                        <th>Téléphone</th>
                        <th>Province</th>
                        <th>Statut</th>
                        <th>Enregistré le</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php
ob_start();
?>
<script src="<?= e(asset_url('assets/js/fiche-membre.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/affectations.js')) ?>"></script>
<script>
(function () {
    'use strict';

    var etat = { page: 1 };
    var peutModifier = <?= Auth::peut('membres.modifier') ? 'true' : 'false' ?>;
    var CATEGORIES = <?= json_encode(categories_membre(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    var peutSuspendre = <?= Auth::peut('membres.suspendre') ? 'true' : 'false' ?>;
    var peutSupprimer = <?= Auth::peut('membres.supprimer') ? 'true' : 'false' ?>;
    var libellesStatut = App.libellesStatutMembre;

    function filtres() {
        var f = {
            q: document.getElementById('filtreRecherche').value.trim(),
            statut: document.getElementById('filtreStatut').value,
            sexe: document.getElementById('filtreSexe').value
        };
        var selProvince = document.getElementById('filtreProvince');
        if (selProvince) { f.province_id = selProvince.value; }
        return f;
    }

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var f = filtres();
        var qs = new URLSearchParams({ page: etat.page });
        Object.keys(f).forEach(function (k) { if (f[k]) { qs.append(k, f[k]); } });

        App.ajax('api/membres/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var corps = document.getElementById('corpsListe');

            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="' + (peutModifier ? 9 : 8) + '" class="text-center text-muted py-4">Aucun membre trouvé</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (m) {
                    var s = libellesStatut[m.statut] || [m.statut, '#6c757d'];
                    var numeros = (m.numero_national ? '<div class="fw-semibold">' + App.esc(m.numero_national) + '</div>' : '')
                        + (m.numero_provincial ? '<div class="small text-muted">' + App.esc(m.numero_provincial) + '</div>' : '');
                    if (!numeros) { numeros = '<span class="text-muted">—</span>'; }

                    var actions = '<div class="d-inline-flex flex-nowrap gap-1 justify-content-end">'
                        + '<button type="button" class="btn btn-sm btn-outline-primary js-voir" data-id="' + m.id + '" title="Voir la fiche">'
                        + '<i class="bi bi-eye"></i></button>'
                        + '<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" title="Imprimer la fiche"'
                        + ' href="<?= e(route('membres')) ?>/imprimer/' + m.id + '">'
                        + '<i class="bi bi-printer"></i></a>';
                    if (peutModifier) {
                        actions += '<a class="btn btn-sm btn-outline-secondary" title="Modifier"'
                            + ' href="<?= e(route('adhesions.formulaire')) ?>/' + m.id + '">'
                            + '<i class="bi bi-pencil"></i></a>';
                    }
                    if (peutSuspendre) {
                        if (m.statut === 'actif') {
                            actions += '<button type="button" class="btn btn-sm btn-outline-warning js-statut" data-id="' + m.id
                                + '" data-action="suspendre" title="Suspendre"><i class="bi bi-pause-circle"></i></button>';
                        }
                        if (m.statut === 'suspendu' || m.statut === 'radie') {
                            actions += '<button type="button" class="btn btn-sm btn-outline-success js-statut" data-id="' + m.id
                                + '" data-action="reactiver" title="Réactiver"><i class="bi bi-play-circle"></i></button>';
                        }
                        if (m.statut !== 'decede' && m.statut !== 'radie') {
                            actions += '<button type="button" class="btn btn-sm btn-outline-secondary js-statut" data-id="' + m.id
                                + '" data-action="radier" title="Radier"><i class="bi bi-person-x"></i></button>'
                                + '<button type="button" class="btn btn-sm btn-outline-dark js-statut" data-id="' + m.id
                                + '" data-action="decede" title="Déclarer décédé"><i class="bi bi-heart"></i></button>';
                        }
                    }
                    if (peutSupprimer) {
                        actions += '<button type="button" class="btn btn-sm btn-outline-danger js-supprimer" data-id="' + m.id
                            + '" title="Supprimer"><i class="bi bi-trash"></i></button>';
                    }
                    actions += '</div>';

                    var photo = m.photo
                        ? '<img src="' + App.esc(App.baseUrl + '/api/membres/photo?id=' + encodeURIComponent(m.id)) + '" alt=""'
                            + ' class="rounded border me-2" style="width:36px;height:42px;object-fit:cover;">'
                        : '<span class="d-inline-flex align-items-center justify-content-center rounded border text-muted me-2"'
                            + ' style="width:36px;height:42px;"><i class="bi bi-person"></i></span>';

                    var categorie = m.categorie && m.categorie !== 'effectif'
                        ? '<div class="small text-primary"><i class="bi bi-tag me-1"></i>' + App.esc(CATEGORIES[m.categorie] || m.categorie) + '</div>' : '';
                    return '<tr>'
                        + (peutModifier ? '<td><input class="form-check-input js-selection" type="checkbox" value="' + (+m.id) + '" aria-label="Sélectionner"></td>' : '')
                        + '<td>' + numeros + '</td>'
                        + '<td><div class="d-flex align-items-center">' + photo
                        + '<div><span class="fw-semibold">' + App.esc([m.nom, m.postnom, m.prenom].filter(Boolean).join(' '))
                        + '</span>' + categorie + '</div></div></td>'
                        + '<td>' + (m.sexe === 'M' ? 'H' : 'F') + '</td>'
                        + '<td>' + App.esc(m.telephone || '—') + '</td>'
                        + '<td>' + App.esc(m.province || '—') + '</td>'
                        + '<td>' + App.badge(s[0], s[1]) + '</td>'
                        + '<td class="text-nowrap">' + App.esc(m.date_enregistrement) + '</td>'
                        + '<td class="text-end text-nowrap">' + actions + '</td>'
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
            document.dispatchEvent(new CustomEvent('acede:liste-chargee'));
            brancherActions();
        }).catch(function () { /* géré par App.ajax */ });
    }

    function brancherActions() {
        document.querySelectorAll('.js-voir').forEach(function (btn) {
            btn.addEventListener('click', function () { App.ouvrirFicheMembre(btn.dataset.id); });
        });
        document.querySelectorAll('.js-statut').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var libelles = {
                    suspendre: 'suspendre ce membre',
                    reactiver: 'réactiver ce membre',
                    radier: 'radier ce membre',
                    decede: 'déclarer ce membre décédé'
                };
                App.confirmer(
                    'Confirmation',
                    'Voulez-vous vraiment ' + libelles[btn.dataset.action] + ' ?',
                    'Oui, confirmer',
                    btn.dataset.action !== 'reactiver'
                ).then(function (ok) {
                    if (!ok) { return; }
                    App.ajax('api/membres/statut.php', {
                        method: 'POST',
                        data: { id: parseInt(btn.dataset.id, 10), action: btn.dataset.action }
                    }).then(function (rep) {
                        App.toast(rep.success ? 'success' : 'error', rep.message);
                        if (rep.success) { chargerListe(); }
                    });
                });
            });
        });
        document.querySelectorAll('.js-supprimer').forEach(function (btn) {
            btn.addEventListener('click', function () {
                Swal.fire({
                    icon: 'warning',
                    title: 'Supprimer ce membre ?',
                    input: 'text',
                    inputLabel: 'Motif de la suppression (obligatoire)',
                    inputPlaceholder: 'Ex : doublon confirmé, demande du membre...',
                    showCancelButton: true,
                    confirmButtonText: 'Supprimer',
                    cancelButtonText: 'Annuler',
                    confirmButtonColor: App.couleur('accent'),
                    inputValidator: function (v) { if (!v || !v.trim()) { return 'Le motif est obligatoire.'; } }
                }).then(function (r) {
                    if (!r.isConfirmed) { return; }
                    App.ajax('api/membres/supprimer.php', {
                        method: 'POST',
                        data: { id: parseInt(btn.dataset.id, 10), motif: r.value.trim() }
                    }).then(function (rep) {
                        App.toast(rep.success ? 'success' : 'error', rep.message);
                        if (rep.success) { chargerListe(); }
                    });
                });
            });
        });
    }

    // ------------------------------------------------------------------
    // Événements des filtres et boutons
    // ------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', function () {
        var relancer = function () { etat.page = 1; chargerListe(); };
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(relancer));
        document.getElementById('filtreStatut').addEventListener('change', relancer);
        document.getElementById('filtreSexe').addEventListener('change', relancer);
        var selProvince = document.getElementById('filtreProvince');
        if (selProvince) { selProvince.addEventListener('change', relancer); }

        document.getElementById('btnReinitialiser').addEventListener('click', function () {
            document.getElementById('filtreRecherche').value = '';
            document.getElementById('filtreStatut').value = '';
            document.getElementById('filtreSexe').value = '';
            if (selProvince) { selProvince.value = ''; }
            relancer();
        });

        // Sélection multiple + changement groupé de catégorie
        var barre = document.getElementById('barreGroupee');
        if (barre) {
            var selection = function () {
                return Array.from(document.querySelectorAll('.js-selection:checked')).map(function (c) { return +c.value; });
            };
            var majBarre = function () {
                var nb = selection().length;
                document.getElementById('nbSelection').textContent = nb;
                barre.classList.toggle('d-none', nb === 0);
                barre.classList.toggle('d-flex', nb > 0);
            };
            document.getElementById('corpsListe').addEventListener('change', function (e) {
                if (e.target.classList.contains('js-selection')) { majBarre(); }
            });
            document.getElementById('toutSelectionner').addEventListener('change', function () {
                var coche = this.checked;
                document.querySelectorAll('.js-selection').forEach(function (c) { c.checked = coche; });
                majBarre();
            });
            document.getElementById('btnDeselectionner').addEventListener('click', function () {
                document.querySelectorAll('.js-selection').forEach(function (c) { c.checked = false; });
                document.getElementById('toutSelectionner').checked = false;
                majBarre();
            });
            document.getElementById('btnAppliquerCategorie').addEventListener('click', function () {
                var ids = selection();
                var sel = document.getElementById('categorieGroupee');
                Swal.fire({
                    icon: 'question',
                    title: 'Passer ' + ids.length + ' membre(s) en « ' + sel.options[sel.selectedIndex].text + ' » ?',
                    showCancelButton: true, confirmButtonText: 'Appliquer', cancelButtonText: 'Annuler',
                    confirmButtonColor: App.couleur('primaire')
                }).then(function (r) {
                    if (!r.isConfirmed) { return; }
                    App.ajax('api/membres/categorie.php', { method: 'POST', data: { membre_ids: ids, categorie: sel.value } })
                        .then(function (rep) {
                            App.toast(rep.success ? 'success' : 'error', rep.message);
                            if (rep.success) {
                                document.getElementById('toutSelectionner').checked = false;
                                majBarre();
                                chargerListe();
                            }
                        });
                });
            });
            // La liste est rechargée : la sélection repart de zéro
            document.addEventListener('acede:liste-chargee', function () {
                document.getElementById('toutSelectionner').checked = false;
                majBarre();
            });
        }
        document.addEventListener('acede:membre-modifie', function () { chargerListe(); });

        // Filtres transmis dans l'URL (ex. depuis la fiche d'une province)
        var parametresUrl = new URLSearchParams(window.location.search);
        if (selProvince && parametresUrl.get('province_id')) { selProvince.value = parametresUrl.get('province_id'); }
        if (parametresUrl.get('statut')) { document.getElementById('filtreStatut').value = parametresUrl.get('statut'); }

        var btnExporter = document.getElementById('btnExporter');
        if (btnExporter) {
            btnExporter.addEventListener('click', function () {
                var f = filtres();
                var qs = new URLSearchParams();
                Object.keys(f).forEach(function (k) { if (f[k]) { qs.append(k, f[k]); } });
                window.location.href = App.baseUrl + '/api/membres/exporter.php?' + qs.toString();
            });
        }

        chargerListe();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
