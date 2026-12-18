<?php
/**
 * ACEDE — Import du référentiel géographique RDC (groupements, quartiers,
 * villages) province par province. Réservé à l'administration nationale.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('territoire.gerer');
if (!Auth::estNational()) {
    http_response_code(403);
    exit('Accès réservé à l\'administration nationale.');
}

$titrePage = 'Référentiel géographique';
$pageActive = 'territoire';
require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Référentiel géographique RDC</h1>
        <p class="sous-titre-page mb-0">Import des groupements, quartiers et villages (avec position GPS) sous les secteurs, chefferies et communes d'ACEDE</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(route('territoire')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Territoire</a>
        <button type="button" class="btn btn-primary btn-sm" id="btnToutImporter"><i class="bi bi-cloud-download me-1"></i>Importer toutes les provinces</button>
    </div>
</div>

<div class="row g-3 mb-3" id="totaux">
    <div class="col-6 col-md-3"><div class="carte p-3"><div class="small text-muted">Groupements</div><div class="fs-4 fw-bold" data-total="groupements">—</div></div></div>
    <div class="col-6 col-md-3"><div class="carte p-3"><div class="small text-muted">Quartiers</div><div class="fs-4 fw-bold" data-total="quartiers">—</div></div></div>
    <div class="col-6 col-md-3"><div class="carte p-3"><div class="small text-muted">Villages</div><div class="fs-4 fw-bold" data-total="villages">—</div></div></div>
    <div class="col-6 col-md-3"><div class="carte p-3"><div class="small text-muted">Villages géolocalisés</div><div class="fs-4 fw-bold" data-total="villages_gps">—</div></div></div>
</div>

<div class="carte p-3 mb-3 d-none" id="blocProgression">
    <div class="d-flex justify-content-between small mb-1"><span id="texteProgression">—</span><span id="pctProgression">0 %</span></div>
    <div class="progress" style="height: 10px;"><div class="progress-bar" id="barreProgression" style="width: 0%"></div></div>
</div>

<div class="carte p-0">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Province</th>
                    <th class="text-end">Groupements / quartiers</th>
                    <th class="text-end">Villages</th>
                    <th>Dernier import</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="corpsProvinces"><tr><td colspan="5" class="text-center text-muted py-4">Chargement…</td></tr></tbody>
        </table>
    </div>
</div>

<p class="small text-muted mt-3 mb-0">
    Source : <strong>RDC Localités — 243Comunity</strong> (github.com/243Comunity/rdc-localites), licence CC BY 4.0.
    Base de travail ouverte, non certifiée par l'administration congolaise. L'import ne supprime ni ne renomme rien
    et peut être relancé sans créer de doublon. Kinshasa n'est pas concernée (la source ne donne pas ses quartiers).
</p>

<?php ob_start(); ?>
<script>
(function () {
    'use strict';
    var provinces = [];
    var URL_API = 'api/territoire/importer_referentiel.php';
    var nf = new Intl.NumberFormat('fr-FR');

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function resume(st) {
        if (!st) { return ''; }
        return nf.format(st.groupements_crees) + ' groupements, ' + nf.format(st.quartiers_crees) + ' quartiers, ' +
            nf.format(st.villages_crees) + ' villages ajoutés';
    }

    function charger() {
        return App.ajax(URL_API, { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            provinces = rep.data.provinces;
            Object.keys(rep.data.totaux || {}).forEach(function (k) {
                var el = document.querySelector('[data-total="' + k + '"]');
                if (el) { el.textContent = nf.format(rep.data.totaux[k]); }
            });
            document.getElementById('corpsProvinces').innerHTML = provinces.map(function (p) {
                var d = p.dernier_import;
                return '<tr data-fichier="' + esc(p.fichier) + '">' +
                    '<td class="fw-semibold">' + esc(p.province) + '</td>' +
                    '<td class="text-end">' + nf.format(p.groupements_quartiers) + '</td>' +
                    '<td class="text-end">' + nf.format(p.villages) + '</td>' +
                    '<td class="small">' + (d ? '<span class="badge bg-success-subtle text-success-emphasis">Importé</span> ' +
                        esc(d.le) + ' · ' + esc(d.par || '') + '<br><span class="text-muted">' + esc(resume(d.stats)) + '</span>'
                        : '<span class="text-muted">Pas encore importé</span>') + '</td>' +
                    '<td class="text-end text-nowrap">' +
                    '<button class="btn btn-outline-secondary btn-sm me-1" data-action="apercu">Aperçu</button>' +
                    '<button class="btn btn-primary btn-sm" data-action="importer">Importer</button></td></tr>';
            }).join('');
        });
    }

    function lancer(fichier, mode) {
        return App.ajax(URL_API, { method: 'POST', data: { fichier: fichier, mode: mode }, silencieux: true });
    }

    function detail(st) {
        var html = '<div class="text-start small">' +
            '<p class="mb-1"><b>' + nf.format(st.groupements_crees) + '</b> groupements à ajouter, ' + nf.format(st.groupements_existants) + ' déjà présents</p>' +
            '<p class="mb-1"><b>' + nf.format(st.quartiers_crees) + '</b> quartiers à ajouter, ' + nf.format(st.quartiers_existants) + ' déjà présents</p>' +
            '<p class="mb-1"><b>' + nf.format(st.villages_crees) + '</b> villages à ajouter, ' + nf.format(st.villages_existants) + ' déjà présents</p>' +
            '<p class="mb-1">Secteurs, chefferies et communes reconnus : ' + nf.format(st.entites_trouvees) + '</p>';
        if (st.entites_introuvables && st.entites_introuvables.length) {
            html += '<p class="mb-0 text-danger">Introuvables dans ACEDE (ignorés) : ' + esc(st.entites_introuvables.join(', ')) + '</p>';
        }
        return html + '</div>';
    }

    function progression(i, n, texte) {
        var bloc = document.getElementById('blocProgression');
        bloc.classList.remove('d-none');
        var pct = n ? Math.round(i * 100 / n) : 0;
        document.getElementById('barreProgression').style.width = pct + '%';
        document.getElementById('pctProgression').textContent = pct + ' %';
        document.getElementById('texteProgression').textContent = texte;
    }

    document.getElementById('corpsProvinces').addEventListener('click', function (e) {
        var bouton = e.target.closest('button[data-action]');
        if (!bouton) { return; }
        var ligne = bouton.closest('tr');
        var fichier = ligne.getAttribute('data-fichier');
        var nom = ligne.cells[0].textContent;
        var mode = bouton.getAttribute('data-action');
        var suite = mode === 'importer'
            ? App.confirmer('Importer ' + nom + ' ?', 'Les groupements, quartiers et villages manquants seront ajoutés. Rien n\'est supprimé.', 'Importer')
            : Promise.resolve(true);
        suite.then(function (ok) {
            if (!ok) { return; }
            bouton.disabled = true;
            bouton.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            lancer(fichier, mode).then(function (rep) {
                if (!rep.success) { Swal.fire({ icon: 'error', title: nom, text: rep.message }); return; }
                Swal.fire({ icon: mode === 'apercu' ? 'info' : 'success',
                    title: (mode === 'apercu' ? 'Aperçu — ' : 'Importé — ') + nom, html: detail(rep.data.stats) });
                if (mode === 'importer') { charger(); }
            }).finally(function () {
                bouton.disabled = false;
                bouton.textContent = mode === 'apercu' ? 'Aperçu' : 'Importer';
            });
        });
    });

    document.getElementById('btnToutImporter').addEventListener('click', function () {
        var aFaire = provinces.filter(function (p) { return !p.dernier_import; });
        if (!aFaire.length) { App.toast('info', 'Toutes les provinces ont déjà été importées.'); return; }
        App.confirmer('Importer ' + aFaire.length + ' provinces ?',
            'Les provinces sont importées l\'une après l\'autre. Gardez cette page ouverte jusqu\'à la fin.', 'Lancer l\'import')
        .then(function (ok) {
            if (!ok) { return; }
            var bouton = document.getElementById('btnToutImporter');
            bouton.disabled = true;
            var erreurs = [];
            var total = { groupements_crees: 0, quartiers_crees: 0, villages_crees: 0 };
            var chaine = Promise.resolve();
            aFaire.forEach(function (p, i) {
                chaine = chaine.then(function () {
                    progression(i, aFaire.length, 'Import de ' + p.province + ' (' + (i + 1) + '/' + aFaire.length + ')…');
                    return lancer(p.fichier, 'importer').then(function (rep) {
                        if (rep.success) {
                            Object.keys(total).forEach(function (k) { total[k] += rep.data.stats[k]; });
                        } else {
                            erreurs.push(p.province + ' : ' + rep.message);
                        }
                    }, function () { erreurs.push(p.province + ' : pas de réponse'); });
                });
            });
            chaine.then(function () {
                progression(1, 1, 'Terminé');
                bouton.disabled = false;
                charger();
                Swal.fire({ icon: erreurs.length ? 'warning' : 'success', title: 'Import terminé',
                    html: '<p>' + esc(resume(total)) + '.</p>' +
                        (erreurs.length ? '<p class="text-danger small">' + esc(erreurs.join(' — ')) + '</p>' : '') });
            });
        });
    });

    charger();
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
