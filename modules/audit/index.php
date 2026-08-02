<?php
/**
 * ACEDE — Module Journal d'audit : consultation filtrée des actions
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('audit.voir');

$titrePage = 'Journal d\'audit';
$pageActive = 'audit';

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Journal d'audit</h1>
        <p class="sous-titre-page mb-0">Traçabilité de toutes les actions réalisées dans l'application</p>
    </div>
</div>

<div class="carte p-3 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label small mb-1">Recherche</label>
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Utilisateur, objet...">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Module</label>
            <select class="form-select form-select-sm" id="filtreModule"><option value="">Tous</option></select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Action</label>
            <select class="form-select form-select-sm" id="filtreAction"><option value="">Toutes</option></select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Du</label>
            <input type="text" class="form-control form-control-sm" id="filtreDebut" placeholder="AAAA-MM-JJ">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small mb-1">Au</label>
            <input type="text" class="form-control form-control-sm" id="filtreFin" placeholder="AAAA-MM-JJ">
        </div>
        <div class="col-12 col-md-1">
            <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="btnReinitialiser" title="Réinitialiser">
                <i class="bi bi-x-circle"></i>
            </button>
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 10; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 140px;"></span>
                <span class="skeleton" style="flex: 0 0 110px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 110px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <th>Date et heure</th>
                        <th>Utilisateur</th>
                        <th>Module</th>
                        <th>Action</th>
                        <th>Objet</th>
                        <th>Province</th>
                        <th>IP / appareil</th>
                        <th class="text-end">Détail</th>
                    </tr>
                </thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<!-- Modal détail (anciennes / nouvelles valeurs) -->
<div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-shield-check me-2"></i>Détail de l'entrée d'audit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body" id="contenuDetail"></div>
        </div>
    </div>
</div>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var etat = { page: 1 };
    var referentielsCharges = false;

    flatpickr('#filtreDebut', { locale: 'fr', dateFormat: 'Y-m-d', allowInput: true });
    flatpickr('#filtreFin', { locale: 'fr', dateFormat: 'Y-m-d', allowInput: true });

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ page: etat.page });
        [['q', 'filtreRecherche'], ['module', 'filtreModule'], ['action', 'filtreAction'],
         ['date_debut', 'filtreDebut'], ['date_fin', 'filtreFin']].forEach(function (f) {
            var v = document.getElementById(f[1]).value.trim();
            if (v) { qs.append(f[0], v); }
        });

        App.ajax('api/audit/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }

            if (!referentielsCharges) {
                referentielsCharges = true;
                document.getElementById('filtreModule').innerHTML = '<option value="">Tous</option>'
                    + (rep.meta.modules || []).map(function (m) {
                        return '<option value="' + App.esc(m) + '">' + App.esc(m) + '</option>';
                    }).join('');
                document.getElementById('filtreAction').innerHTML = '<option value="">Toutes</option>'
                    + (rep.meta.actions || []).map(function (a) {
                        return '<option value="' + App.esc(a) + '">' + App.esc(a) + '</option>';
                    }).join('');
            }

            var corps = document.getElementById('corpsListe');
            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">Aucune entrée trouvée</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (j) {
                    var objet = [j.type_objet, j.objet_id].filter(Boolean).join(' #');
                    var aDetail = j.ancienne_valeur || j.nouvelle_valeur;
                    return '<tr>'
                        + '<td class="text-nowrap small">' + App.esc(j.date) + '</td>'
                        + '<td class="fw-semibold">' + App.esc(j.username || 'Système')
                        + (j.role_code ? '<div class="small text-muted">' + App.esc(j.role_code) + '</div>' : '') + '</td>'
                        + '<td>' + App.badge(j.module, App.couleur('primaire')) + '</td>'
                        + '<td>' + App.esc(j.action) + '</td>'
                        + '<td class="small">' + App.esc(objet || '—') + '</td>'
                        + '<td class="small">' + App.esc(j.province_nom || '—') + '</td>'
                        + '<td class="small">' + App.esc(j.ip || '—')
                        + '<div class="text-muted">' + App.esc([j.appareil, j.navigateur].filter(Boolean).join(' · ')) + '</div></td>'
                        + '<td class="text-end">' + (aDetail
                            ? '<button type="button" class="btn btn-sm btn-outline-secondary js-detail" '
                              + "data-entree='" + JSON.stringify(j).replace(/'/g, '&#39;') + "'><i class=\"bi bi-eye\"></i></button>"
                            : '') + '</td>'
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');

            document.querySelectorAll('.js-detail').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var j = JSON.parse(btn.dataset.entree);
                    var formater = function (json) {
                        if (!json) { return '<em class="text-muted">—</em>'; }
                        try { return '<pre class="small bg-light p-2 rounded mb-0">'
                            + App.esc(JSON.stringify(JSON.parse(json), null, 2)) + '</pre>'; }
                        catch (e) { return '<pre class="small bg-light p-2 rounded mb-0">' + App.esc(json) + '</pre>'; }
                    };
                    document.getElementById('contenuDetail').innerHTML =
                        '<div class="row g-3">'
                        + '<div class="col-12 col-md-6"><h6>Ancienne valeur</h6>' + formater(j.ancienne_valeur) + '</div>'
                        + '<div class="col-12 col-md-6"><h6>Nouvelle valeur</h6>' + formater(j.nouvelle_valeur) + '</div>'
                        + '</div>';
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalDetail')).show();
                });
            });
        }).catch(function () { /* géré par App.ajax */ });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var relancer = function () { etat.page = 1; chargerListe(); };
        document.getElementById('filtreRecherche').addEventListener('input', App.debounce(relancer));
        ['filtreModule', 'filtreAction', 'filtreDebut', 'filtreFin'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', relancer);
        });
        document.getElementById('btnReinitialiser').addEventListener('click', function () {
            ['filtreRecherche', 'filtreModule', 'filtreAction', 'filtreDebut', 'filtreFin'].forEach(function (id) {
                document.getElementById(id).value = '';
            });
            relancer();
        });
        chargerListe();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
