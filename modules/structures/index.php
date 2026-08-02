<?php
/**
 * ACEDE — Module Structures du parti : hiérarchie des organes
 * (comité national, fédérations, coordinations, sections, cellules)
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('structures.voir');

$titrePage = 'Structures du parti';
$pageActive = 'structures';
$peutGerer = Auth::peut('structures.gerer');

$provinces = Database::getInstance()
    ->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')
    ->fetchAll();

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Structures du parti</h1>
        <p class="sous-titre-page mb-0">Organisation hiérarchique : comité national, fédérations, sections, cellules...</p>
    </div>
    <?php if ($peutGerer): ?>
        <button type="button" class="btn btn-primary btn-sm" id="btnNouvelle">
            <i class="bi bi-plus-lg me-1"></i>Nouvelle structure
        </button>
    <?php endif; ?>
</div>

<div class="carte p-3 mb-3">
    <div class="row g-2">
        <div class="col-12 col-md-5">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Nom ou code de la structure...">
        </div>
        <div class="col-8 col-md-4">
            <select class="form-select form-select-sm" id="filtreType">
                <option value="">Tous les types</option>
            </select>
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 90px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 140px;"></span>
                <span class="skeleton" style="flex: 0 0 100px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Structure</th>
                        <th>Type</th>
                        <th>Rattachement</th>
                        <th>Province</th>
                        <th>État</th>
                        <?php if ($peutGerer): ?><th class="text-end">Actions</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php if ($peutGerer): ?>
<!-- Modal création / modification -->
<div class="modal fade" id="modalStructure" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formStructure">
                <div class="modal-header">
                    <h5 class="modal-title" id="titreModalStructure">Nouvelle structure</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="champId">
                    <div class="mb-3">
                        <label class="form-label">Type de structure <span class="text-danger">*</span></label>
                        <select class="form-select" id="champType" required></select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nom <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="champNom" maxlength="150" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-5 mb-3">
                            <label class="form-label">Code</label>
                            <input type="text" class="form-control" id="champCode" maxlength="30"
                                   placeholder="Ex : FED-KIN">
                        </div>
                        <div class="col-7 mb-3">
                            <label class="form-label">Structure parente</label>
                            <select class="form-select" id="champParent">
                                <option value="">— Aucune (niveau national)</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Province</label>
                        <select class="form-select" id="champProvince">
                            <option value="">— Nationale (aucune province)</option>
                            <?php foreach ($provinces as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"><?= e($p['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Adresse</label>
                        <input type="text" class="form-control" id="champAdresse" maxlength="255">
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="champActive" checked>
                        <label class="form-check-label" for="champActive">Structure active</label>
                    </div>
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

    var etat = { page: 1 };
    var peutGerer = <?= $peutGerer ? 'true' : 'false' ?>;
    var referentiels = { types: [], parents: [] };

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        var typeId = document.getElementById('filtreType').value;
        if (q) { qs.append('q', q); }
        if (typeId) { qs.append('type_id', typeId); }

        App.ajax('api/structures/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }

            referentiels.types = rep.meta.types || [];
            referentiels.parents = rep.meta.parents || [];
            remplirReferentiels();

            var corps = document.getElementById('corpsListe');
            var nbColonnes = peutGerer ? 7 : 6;
            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="' + nbColonnes + '" class="text-center text-muted py-4">Aucune structure</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (s) {
                    var actions = '';
                    if (peutGerer) {
                        actions = '<td class="text-end"><div class="btn-group btn-group-sm">'
                            + '<button type="button" class="btn btn-outline-primary js-modifier" title="Modifier" '
                            + "data-structure='" + JSON.stringify(s).replace(/'/g, '&#39;') + "'>"
                            + '<i class="bi bi-pencil"></i></button>'
                            + '<button type="button" class="btn btn-outline-danger js-supprimer" title="Supprimer" '
                            + 'data-id="' + s.id + '" data-nom="' + App.esc(s.nom) + '">'
                            + '<i class="bi bi-trash"></i></button></div></td>';
                    }
                    return '<tr>'
                        + '<td class="fw-semibold">' + App.esc(s.code || '—') + '</td>'
                        + '<td>' + App.esc(s.nom)
                        + (parseInt(s.nb_enfants, 10) > 0 ? ' <span class="badge bg-light text-dark">' + s.nb_enfants + ' sous-structure(s)</span>' : '')
                        + '</td>'
                        + '<td>' + App.esc(s.type_nom) + '</td>'
                        + '<td>' + App.esc(s.parent_nom || '—') + '</td>'
                        + '<td>' + App.esc(s.province_nom || 'Nationale') + '</td>'
                        + '<td>' + App.badge(parseInt(s.est_active, 10) ? 'Active' : 'Inactive',
                                             parseInt(s.est_active, 10) ? '#198754' : '#6c757d') + '</td>'
                        + actions
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
            brancherActions();
        }).catch(function () { /* géré par App.ajax */ });
    }

    function remplirReferentiels() {
        var filtreType = document.getElementById('filtreType');
        var valeurActuelle = filtreType.value;
        filtreType.innerHTML = '<option value="">Tous les types</option>'
            + referentiels.types.map(function (t) {
                return '<option value="' + t.id + '">' + App.esc(t.nom) + '</option>';
            }).join('');
        filtreType.value = valeurActuelle;

        var champType = document.getElementById('champType');
        if (champType) {
            champType.innerHTML = referentiels.types.map(function (t) {
                return '<option value="' + t.id + '">' + App.esc(t.nom) + '</option>';
            }).join('');
        }
        var champParent = document.getElementById('champParent');
        if (champParent) {
            champParent.innerHTML = '<option value="">— Aucune (niveau national)</option>'
                + referentiels.parents.map(function (p) {
                    return '<option value="' + p.id + '">' + App.esc(p.nom) + '</option>';
                }).join('');
        }
    }

    function brancherActions() {
        if (!peutGerer) { return; }
        document.querySelectorAll('.js-modifier').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var s = JSON.parse(btn.dataset.structure);
                document.getElementById('titreModalStructure').textContent = 'Modifier : ' + s.nom;
                document.getElementById('champId').value = s.id;
                document.getElementById('champType').value = s.type_structure_id;
                document.getElementById('champNom').value = s.nom;
                document.getElementById('champCode').value = s.code || '';
                document.getElementById('champParent').value = s.parent_id || '';
                document.getElementById('champProvince').value = s.province_id || '';
                document.getElementById('champAdresse').value = s.adresse || '';
                document.getElementById('champActive').checked = parseInt(s.est_active, 10) === 1;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalStructure')).show();
            });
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
                    App.ajax('api/structures/supprimer.php', {
                        method: 'POST', data: { id: parseInt(btn.dataset.id, 10), motif: r.value.trim() }
                    }).then(function (rep) {
                        App.toast(rep.success ? 'success' : 'error', rep.message);
                        if (rep.success) { chargerListe(); }
                    });
                });
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var relancer = function () { etat.page = 1; chargerListe(); };
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(relancer));
        document.getElementById('filtreType').addEventListener('change', relancer);

        var btnNouvelle = document.getElementById('btnNouvelle');
        if (btnNouvelle) {
            btnNouvelle.addEventListener('click', function () {
                document.getElementById('titreModalStructure').textContent = 'Nouvelle structure';
                document.getElementById('formStructure').reset();
                document.getElementById('champId').value = '';
                document.getElementById('champActive').checked = true;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalStructure')).show();
            });
        }

        var form = document.getElementById('formStructure');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                App.ajax('api/structures/enregistrer.php', {
                    method: 'POST',
                    data: {
                        id: parseInt(document.getElementById('champId').value, 10) || 0,
                        type_structure_id: document.getElementById('champType').value,
                        nom: document.getElementById('champNom').value,
                        code: document.getElementById('champCode').value,
                        parent_id: document.getElementById('champParent').value,
                        province_id: document.getElementById('champProvince').value,
                        adresse: document.getElementById('champAdresse').value,
                        est_active: document.getElementById('champActive').checked ? 1 : 0
                    }
                }).then(function (rep) {
                    App.toast(rep.success ? 'success' : 'error', rep.message);
                    if (rep.success) {
                        bootstrap.Modal.getInstance(document.getElementById('modalStructure')).hide();
                        chargerListe();
                    }
                });
            });
        }

        chargerListe();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
