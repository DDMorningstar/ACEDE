<?php
/**
 * ACEDE — Cotisations : situation des membres, encaissements, tarifs par
 * catégorie et supervision par province.
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';
require_once HELPERS_PATH . '/cotisations.php';

requirePermission('cotisations.voir');

$pdo = Database::getInstance();
$national = Auth::estNational();
$provinces = $national ? $pdo->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')->fetchAll() : [];
$anneeCourante = (int) date('Y');

$titrePage = 'Cotisations';
$pageActive = 'cotisations';
require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="titre-page">Cotisations</h1>
        <p class="sous-titre-page mb-0">
            <?= $national ? 'Supervision nationale : toutes les provinces et entités' : 'Membres de votre entité' ?>
            — montant fixé par catégorie de membre
        </p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <?php if ($national): ?>
            <select class="form-select form-select-sm" id="filtreProvince" style="width:auto">
                <option value="">Toutes les provinces</option>
                <?php foreach ($provinces as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nom']) ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
        <select class="form-select form-select-sm" id="filtreAnnee" style="width:auto">
            <?php for ($a = $anneeCourante + 1; $a >= $anneeCourante - 4; $a--): ?>
                <option value="<?= $a ?>" <?= $a === $anneeCourante ? 'selected' : '' ?>><?= $a ?></option>
            <?php endfor; ?>
        </select>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="carte p-3"><div class="small text-muted">À jour</div><div class="fs-4 fw-bold text-success" data-t="a_jour">—</div></div></div>
    <div class="col-6 col-lg-3"><div class="carte p-3"><div class="small text-muted">Paiement partiel</div><div class="fs-4 fw-bold text-warning" data-t="partiel">—</div></div></div>
    <div class="col-6 col-lg-3"><div class="carte p-3"><div class="small text-muted">Non payé</div><div class="fs-4 fw-bold text-danger" data-t="impaye">—</div></div></div>
    <div class="col-6 col-lg-3"><div class="carte p-3"><div class="small text-muted">Encaissé / attendu</div><div class="fw-bold" data-t="montants">—</div></div></div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#ongletSituation" type="button">Situation des membres</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ongletPaiements" type="button" id="btnOngletPaiements">Paiements</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ongletProvinces" type="button" id="btnOngletProvinces"><?= $national ? 'Par province' : 'Synthèse' ?></button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#ongletTarifs" type="button" id="btnOngletTarifs">Montants par catégorie</button></li>
</ul>

<div class="tab-content">
    <!-- Situation -->
    <div class="tab-pane fade show active" id="ongletSituation">
        <div class="carte p-3 mb-3">
            <div class="row g-2">
                <div class="col-12 col-md-5"><input type="search" class="form-control form-control-sm" id="rechercheSituation" placeholder="Nom ou n° de membre…"></div>
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="filtreStatut">
                        <option value="">Tous les statuts</option>
                        <option value="a_jour">À jour</option>
                        <option value="partiel">Partiel</option>
                        <option value="impaye">Non payé</option>
                        <option value="exempte">Exempté (montant 0)</option>
                    </select>
                </div>
                <div class="col-6 col-md-4">
                    <select class="form-select form-select-sm" id="filtreCategorie">
                        <option value="">Toutes les catégories</option>
                        <?php foreach (categories_membre() as $code => $lib): ?><option value="<?= e($code) ?>"><?= e($lib) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <div class="carte p-0"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Membre</th><th>Catégorie</th><th>Province</th><th class="text-end">Dû</th><th class="text-end">Payé</th><th class="text-end">Reste</th><th>Statut</th><th></th></tr></thead>
                <tbody id="corpsSituation"></tbody>
            </table>
        </div></div>
        <div class="d-flex justify-content-between align-items-center mt-2 small" id="paginationSituation"></div>
    </div>

    <!-- Paiements -->
    <div class="tab-pane fade" id="ongletPaiements">
        <div class="carte p-3 mb-3 d-flex flex-wrap gap-2 align-items-center">
            <input type="search" class="form-control form-control-sm" id="recherchePaiements" placeholder="Nom, n° de membre ou n° de reçu…" style="max-width:340px">
            <div class="form-check form-switch ms-2">
                <input class="form-check-input" type="checkbox" id="voirAnnulees">
                <label class="form-check-label small" for="voirAnnulees">Afficher les annulés</label>
            </div>
        </div>
        <div class="carte p-0"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Reçu</th><th>Date</th><th>Membre</th><th>Période</th><th class="text-end">Montant</th><th>Mode</th><th>Encaissé par</th><th></th></tr></thead>
                <tbody id="corpsPaiements"></tbody>
            </table>
        </div></div>
        <div class="d-flex justify-content-between align-items-center mt-2 small" id="paginationPaiements"></div>
    </div>

    <!-- Synthèse par province -->
    <div class="tab-pane fade" id="ongletProvinces">
        <div class="carte p-0"><div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Province</th><th class="text-end">Membres</th><th class="text-end">À jour</th><th class="text-end">Partiel</th><th class="text-end">Non payé</th><th class="text-end">Encaissé</th><th class="text-end">Attendu</th><th style="width:160px">Taux</th></tr></thead>
                <tbody id="corpsProvinces"></tbody>
            </table>
        </div></div>
    </div>

    <!-- Tarifs -->
    <div class="tab-pane fade" id="ongletTarifs">
        <div class="carte p-3">
            <p class="small text-muted" id="aideTarifs"></p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Catégorie</th><th style="width:160px">Montant</th><th style="width:110px">Devise</th><th style="width:170px">Périodicité</th><th class="text-end">Dû par an</th></tr></thead>
                    <tbody id="corpsTarifs"></tbody>
                </table>
            </div>
            <div class="text-end mt-3 d-none" id="blocEnregistrerTarifs">
                <button class="btn btn-primary btn-sm" id="btnEnregistrerTarifs"><i class="bi bi-check-lg me-1"></i>Enregistrer les montants</button>
            </div>
        </div>
    </div>
</div>

<!-- Encaissement -->
<div class="modal fade" id="modalEncaisser" tabindex="-1">
    <div class="modal-dialog"><form class="modal-content" id="formEncaisser">
        <div class="modal-header"><h5 class="modal-title">Encaisser une cotisation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" id="encMembreId">
            <p class="mb-2"><strong id="encMembreNom"></strong><br><span class="small text-muted" id="encMembreInfo"></span></p>
            <div class="row g-2">
                <div class="col-6"><label class="form-label small">Année</label><input type="number" class="form-control" id="encAnnee" min="2000" required></div>
                <div class="col-6"><label class="form-label small">Mois (si mensuelle)</label>
                    <select class="form-select" id="encMois"><option value="">—</option>
                        <?php foreach (['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'] as $i => $m): ?>
                            <option value="<?= $i + 1 ?>"><?= $m ?></option>
                        <?php endforeach; ?>
                    </select></div>
                <div class="col-6"><label class="form-label small">Montant (<span id="encDevise">CDF</span>)</label><input type="number" class="form-control" id="encMontant" min="0.01" step="0.01" required></div>
                <div class="col-6"><label class="form-label small">Date du paiement</label><input type="date" class="form-control" id="encDate" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-6"><label class="form-label small">Mode</label>
                    <select class="form-select" id="encMode">
                        <?php foreach (cotisation_modes() as $code => $lib): ?><option value="<?= e($code) ?>"><?= e($lib) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="col-6"><label class="form-label small">Référence <span class="text-muted">(Mobile Money)</span></label><input class="form-control" id="encReference" maxlength="100"></div>
                <div class="col-12"><label class="form-label small">Observation</label><input class="form-control" id="encObservation" maxlength="255"></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary">Enregistrer le paiement</button></div>
    </form></div>
</div>

<?php ob_start(); ?>
<script>
(function () {
    'use strict';
    var nf = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
    var URL_RECU = <?= json_encode(route('cotisations.recu')) ?>;
    var etat = { pageS: 1, pageP: 1, peutEncaisser: <?= Auth::peut('cotisations.encaisser') ? 'true' : 'false' ?> };
    var $ = function (id) { return document.getElementById(id); };
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function nomComplet(r) { return [r.nom, r.postnom, r.prenom].filter(Boolean).join(' '); }
    function filtres() {
        var p = 'annee=' + $('filtreAnnee').value;
        if ($('filtreProvince') && $('filtreProvince').value) { p += '&province_id=' + $('filtreProvince').value; }
        return p;
    }
    var BADGES = { a_jour: ['À jour', 'success'], partiel: ['Partiel', 'warning'], impaye: ['Non payé', 'danger'], exempte: ['Exempté', 'secondary'] };
    function badge(s) { var b = BADGES[s] || [s, 'secondary']; return '<span class="badge bg-' + b[1] + '-subtle text-' + b[1] + '-emphasis">' + b[0] + '</span>'; }
    function pagination(el, meta, cb) {
        el.innerHTML = '<span class="text-muted">' + nf.format(meta.total) + ' ligne(s)</span>' +
            '<span><button class="btn btn-sm btn-outline-secondary me-1" ' + (meta.page <= 1 ? 'disabled' : '') + ' data-p="-1">‹</button>' +
            'Page ' + meta.page + ' / ' + Math.max(1, meta.pages) +
            '<button class="btn btn-sm btn-outline-secondary ms-1" ' + (meta.page >= meta.pages ? 'disabled' : '') + ' data-p="1">›</button></span>';
        el.querySelectorAll('button[data-p]').forEach(function (b) { b.onclick = function () { cb(parseInt(b.dataset.p, 10)); }; });
    }

    // ---- Situation ----
    var lignesSituation = [];
    function chargerSituation() {
        var url = 'api/cotisations/situation.php?' + filtres() + '&page=' + etat.pageS +
            '&q=' + encodeURIComponent($('rechercheSituation').value) + '&statut=' + $('filtreStatut').value +
            '&categorie=' + $('filtreCategorie').value;
        App.ajax(url, { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            lignesSituation = rep.data;
            var t = rep.meta.totaux;
            ['a_jour', 'partiel', 'impaye'].forEach(function (k) { document.querySelector('[data-t="' + k + '"]').textContent = nf.format(t[k]); });
            document.querySelector('[data-t="montants"]').innerHTML = Object.keys(t.montants).map(function (dv) {
                return nf.format(t.montants[dv].paye) + ' / ' + nf.format(t.montants[dv].du) + ' ' + esc(dv);
            }).join('<br>') || '—';
            $('corpsSituation').innerHTML = rep.data.length ? rep.data.map(function (r, i) {
                return '<tr><td><div class="fw-semibold">' + esc(nomComplet(r)) + '</div><div class="small text-muted">' + esc(r.numero_national || '') + '</div></td>' +
                    '<td class="small">' + esc(r.categorie_libelle) + '</td><td class="small">' + esc(r.province || '—') + '</td>' +
                    '<td class="text-end">' + nf.format(r.du) + ' ' + esc(r.devise) + '</td>' +
                    '<td class="text-end">' + nf.format(r.paye) + '</td><td class="text-end">' + nf.format(r.reste) + '</td>' +
                    '<td>' + badge(r.statut_cotisation) + '</td>' +
                    '<td class="text-end text-nowrap">' +
                    (etat.peutEncaisser && r.statut_cotisation !== 'exempte' ? '<button class="btn btn-primary btn-sm" data-enc="' + i + '"><i class="bi bi-cash-coin me-1"></i>Encaisser</button>' : '') +
                    '</td></tr>';
            }).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">Aucun membre</td></tr>';
            pagination($('paginationSituation'), rep.meta, function (d) { etat.pageS += d; chargerSituation(); });
        });
    }
    $('corpsSituation').addEventListener('click', function (e) {
        var b = e.target.closest('[data-enc]');
        if (!b) { return; }
        var r = lignesSituation[parseInt(b.dataset.enc, 10)];
        $('encMembreId').value = r.id;
        $('encMembreNom').textContent = nomComplet(r);
        $('encMembreInfo').textContent = (r.numero_national || '') + ' · ' + r.categorie_libelle + ' · reste ' + nf.format(r.reste) + ' ' + r.devise;
        $('encDevise').textContent = r.devise;
        $('encAnnee').value = $('filtreAnnee').value;
        $('encMontant').value = r.reste > 0 ? r.reste : '';
        $('encReference').value = ''; $('encObservation').value = ''; $('encMois').value = '';
        bootstrap.Modal.getOrCreateInstance($('modalEncaisser')).show();
    });
    $('formEncaisser').addEventListener('submit', function (e) {
        e.preventDefault();
        App.ajax('api/cotisations/enregistrer.php', { method: 'POST', data: {
            membre_id: parseInt($('encMembreId').value, 10), annee: parseInt($('encAnnee').value, 10),
            mois: $('encMois').value, montant: parseFloat($('encMontant').value), mode: $('encMode').value,
            reference: $('encReference').value, date_paiement: $('encDate').value, observation: $('encObservation').value
        } }).then(function (rep) {
            if (!rep.success) {
                var msg = rep.errors ? Object.values(rep.errors).join(' ') : rep.message;
                Swal.fire({ icon: 'error', title: 'Paiement non enregistré', text: msg });
                return;
            }
            bootstrap.Modal.getInstance($('modalEncaisser')).hide();
            Swal.fire({ icon: 'success', title: 'Paiement enregistré', text: rep.message,
                showCancelButton: true, confirmButtonText: 'Imprimer le reçu', cancelButtonText: 'Fermer'
            }).then(function (r) { if (r.isConfirmed) { window.open(URL_RECU + '?id=' + rep.data.id, '_blank'); } });
            chargerSituation();
        });
    });

    // ---- Paiements ----
    var lignesPaiements = [];
    function chargerPaiements() {
        var url = 'api/cotisations/paiements.php?' + filtres() + '&page=' + etat.pageP +
            '&q=' + encodeURIComponent($('recherchePaiements').value) + ($('voirAnnulees').checked ? '&annulees=1' : '');
        App.ajax(url, { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            lignesPaiements = rep.data;
            $('corpsPaiements').innerHTML = rep.data.length ? rep.data.map(function (r, i) {
                var annule = !!r.annule_le;
                return '<tr class="' + (annule ? 'text-decoration-line-through text-muted' : '') + '">' +
                    '<td class="small fw-semibold">' + esc(r.numero_recu) + '</td><td class="small">' + esc(r.date_paiement) + '</td>' +
                    '<td><div>' + esc(nomComplet(r)) + '</div><div class="small text-muted">' + esc(r.numero_national || '') + ' · ' + esc(r.province || '') + '</div></td>' +
                    '<td class="small">' + esc(r.annee) + (r.mois ? ' / ' + String(r.mois).padStart(2, '0') : '') + '</td>' +
                    '<td class="text-end">' + nf.format(r.montant) + ' ' + esc(r.devise) + '</td>' +
                    '<td class="small">' + esc(r.mode_libelle) + (r.reference ? '<br><span class="text-muted">' + esc(r.reference) + '</span>' : '') + '</td>' +
                    '<td class="small">' + esc(r.encaisse_par || '') + '</td>' +
                    '<td class="text-end text-nowrap">' +
                    (annule ? '<span class="small" title="' + esc(r.motif_annulation) + '">Annulé</span>' :
                        '<a class="btn btn-outline-secondary btn-sm me-1" target="_blank" href="' + URL_RECU + '?id=' + r.id + '" title="Reçu"><i class="bi bi-printer"></i></a>' +
                        (rep.meta.peut_encaisser ? '<button class="btn btn-outline-danger btn-sm" data-annuler="' + i + '" title="Annuler"><i class="bi bi-x-lg"></i></button>' : '')) +
                    '</td></tr>';
            }).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">Aucun paiement</td></tr>';
            pagination($('paginationPaiements'), rep.meta, function (d) { etat.pageP += d; chargerPaiements(); });
        });
    }
    $('corpsPaiements').addEventListener('click', function (e) {
        var b = e.target.closest('[data-annuler]');
        if (!b) { return; }
        var r = lignesPaiements[parseInt(b.dataset.annuler, 10)];
        Swal.fire({ icon: 'warning', title: 'Annuler le reçu ' + r.numero_recu + ' ?', input: 'text',
            inputLabel: 'Motif (obligatoire)', showCancelButton: true, confirmButtonText: 'Annuler le reçu', cancelButtonText: 'Retour',
            inputValidator: function (v) { return (!v || v.trim().length < 5) ? 'Indiquez un motif.' : null; }
        }).then(function (res) {
            if (!res.isConfirmed) { return; }
            App.ajax('api/cotisations/annuler.php', { method: 'POST', data: { id: r.id, motif: res.value } }).then(function (rep) {
                App.toast(rep.success ? 'success' : 'error', rep.message);
                if (rep.success) { chargerPaiements(); chargerSituation(); }
            });
        });
    });

    // ---- Synthèse par province ----
    function chargerProvinces() {
        App.ajax('api/cotisations/synthese.php?annee=' + $('filtreAnnee').value, { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            $('corpsProvinces').innerHTML = rep.data.length ? rep.data.map(function (r) {
                var taux = r.du > 0 ? Math.min(100, Math.round(r.paye * 100 / r.du)) : 0;
                return '<tr><td class="fw-semibold">' + esc(r.province) + '</td><td class="text-end">' + nf.format(r.membres) + '</td>' +
                    '<td class="text-end text-success">' + nf.format(r.a_jour) + '</td><td class="text-end text-warning">' + nf.format(r.partiel) + '</td>' +
                    '<td class="text-end text-danger">' + nf.format(r.impaye) + '</td>' +
                    '<td class="text-end">' + nf.format(r.paye) + ' ' + esc(r.devise) + '</td><td class="text-end">' + nf.format(r.du) + ' ' + esc(r.devise) + '</td>' +
                    '<td><div class="progress" style="height:8px"><div class="progress-bar bg-success" style="width:' + taux + '%"></div></div><div class="small text-muted">' + taux + ' %</div></td></tr>';
            }).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">Aucune donnée</td></tr>';
        });
    }

    // ---- Tarifs ----
    function chargerTarifs() {
        App.ajax('api/cotisations/tarifs.php', { silencieux: true }).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }
            var mod = rep.meta && rep.meta.modifiable;
            $('blocEnregistrerTarifs').classList.toggle('d-none', !mod);
            $('aideTarifs').textContent = mod
                ? 'Montant demandé à chaque membre selon sa catégorie. Un montant de 0 exempte la catégorie. Les entités encaissent ; ces montants s\'appliquent partout.'
                : 'Montants fixés par l\'administration nationale.';
            var dis = mod ? '' : ' disabled';
            $('corpsTarifs').innerHTML = rep.data.map(function (t) {
                return '<tr data-cat="' + esc(t.categorie) + '"><td class="fw-semibold">' + esc(t.libelle) + '</td>' +
                    '<td><input type="number" class="form-control form-control-sm" min="0" step="0.01" value="' + t.montant + '" data-f="montant"' + dis + '></td>' +
                    '<td><select class="form-select form-select-sm" data-f="devise"' + dis + '>' + ['CDF', 'USD'].map(function (d) { return '<option' + (d === t.devise ? ' selected' : '') + '>' + d + '</option>'; }).join('') + '</select></td>' +
                    '<td><select class="form-select form-select-sm" data-f="periodicite"' + dis + '>' +
                    [['mensuelle', 'Mensuelle'], ['trimestrielle', 'Trimestrielle'], ['annuelle', 'Annuelle']].map(function (p) { return '<option value="' + p[0] + '"' + (p[0] === t.periodicite ? ' selected' : '') + '>' + p[1] + '</option>'; }).join('') +
                    '</select></td><td class="text-end">' + nf.format(t.du_annuel) + ' ' + esc(t.devise) + '</td></tr>';
            }).join('');
        });
    }
    $('btnEnregistrerTarifs').addEventListener('click', function () {
        var tarifs = Array.prototype.map.call(document.querySelectorAll('#corpsTarifs tr'), function (tr) {
            return { categorie: tr.dataset.cat, montant: parseFloat(tr.querySelector('[data-f="montant"]').value) || 0,
                devise: tr.querySelector('[data-f="devise"]').value, periodicite: tr.querySelector('[data-f="periodicite"]').value };
        });
        App.ajax('api/cotisations/tarifs.php', { method: 'POST', data: { tarifs: tarifs } }).then(function (rep) {
            App.toast(rep.success ? 'success' : 'error', rep.success ? rep.message : (rep.errors ? Object.values(rep.errors).join(' ') : rep.message));
            if (rep.success) { chargerTarifs(); chargerSituation(); }
        });
    });

    // ---- Événements ----
    var minuterie;
    function differer(fn) { clearTimeout(minuterie); minuterie = setTimeout(fn, 350); }
    $('rechercheSituation').addEventListener('input', function () { etat.pageS = 1; differer(chargerSituation); });
    $('recherchePaiements').addEventListener('input', function () { etat.pageP = 1; differer(chargerPaiements); });
    ['filtreStatut', 'filtreCategorie'].forEach(function (id) { $(id).addEventListener('change', function () { etat.pageS = 1; chargerSituation(); }); });
    $('voirAnnulees').addEventListener('change', function () { etat.pageP = 1; chargerPaiements(); });
    function toutRecharger() { etat.pageS = 1; etat.pageP = 1; chargerSituation(); chargerPaiements(); chargerProvinces(); }
    $('filtreAnnee').addEventListener('change', toutRecharger);
    if ($('filtreProvince')) { $('filtreProvince').addEventListener('change', toutRecharger); }
    $('btnOngletPaiements').addEventListener('shown.bs.tab', chargerPaiements);
    $('btnOngletProvinces').addEventListener('shown.bs.tab', chargerProvinces);
    $('btnOngletTarifs').addEventListener('shown.bs.tab', chargerTarifs);

    chargerSituation();
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
