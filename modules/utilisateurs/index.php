<?php
/**
 * ACEDE — Module Utilisateurs : comptes, rôles, blocage, réinitialisation
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('utilisateurs.voir');

$titrePage = 'Utilisateurs';
$pageActive = 'utilisateurs';
$peutCreer = Auth::peut('utilisateurs.creer');
$peutModifier = Auth::peut('utilisateurs.modifier');
$peutBloquer = Auth::peut('utilisateurs.bloquer');

$provinces = Database::getInstance()
    ->query('SELECT id, nom FROM provinces WHERE deleted_at IS NULL ORDER BY nom')
    ->fetchAll();
$provinceSession = Auth::provinceAutorisee();

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Utilisateurs</h1>
        <p class="sous-titre-page mb-0">Gestion des comptes d'accès à l'application</p>
    </div>
    <?php if ($peutCreer): ?>
        <button type="button" class="btn btn-primary btn-sm" id="btnNouveau">
            <i class="bi bi-person-plus me-1"></i>Nouvel utilisateur
        </button>
    <?php endif; ?>
</div>

<div class="carte p-3 mb-3">
    <div class="row g-2">
        <div class="col-12 col-md-4">
            <input type="search" class="form-control form-control-sm" id="filtreRecherche"
                   placeholder="Nom, identifiant, e-mail...">
        </div>
        <div class="col-6 col-md-3">
            <select class="form-select form-select-sm" id="filtreRole">
                <option value="">Tous les rôles</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select class="form-select form-select-sm" id="filtreActif">
                <option value="">Tous</option>
                <option value="1">Actifs</option>
                <option value="0">Inactifs</option>
            </select>
        </div>
    </div>
</div>

<div class="carte p-3" id="blocListe">
    <div class="contenu-skeleton skeleton-table">
        <?php for ($i = 0; $i < 6; $i++): ?>
            <div class="skeleton-ligne">
                <span class="skeleton" style="flex: 0 0 130px;"></span>
                <span class="skeleton"></span>
                <span class="skeleton" style="flex: 0 0 140px;"></span>
                <span class="skeleton" style="flex: 0 0 90px;"></span>
            </div>
        <?php endfor; ?>
    </div>

    <div class="contenu-reel d-none">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-2">
                <thead>
                    <tr>
                        <th>Identifiant</th>
                        <th>Nom complet</th>
                        <th>Rôle(s)</th>
                        <th>Province</th>
                        <th>Dernière connexion</th>
                        <th>État</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="corpsListe"></tbody>
            </table>
        </div>
        <div id="paginationListe"></div>
    </div>
</div>

<?php if ($peutCreer || $peutModifier): ?>
<!-- Modal création / modification -->
<div class="modal fade" id="modalUtilisateur" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formUtilisateur" autocomplete="off">
                <div class="modal-header">
                    <h5 class="modal-title" id="titreModalUtilisateur">Nouvel utilisateur</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="champId">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label">Nom <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="champNom" maxlength="80" required>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">Post-nom</label>
                            <input type="text" class="form-control" id="champPostnom" maxlength="80">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">Prénom</label>
                            <input type="text" class="form-control" id="champPrenom" maxlength="80">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">Identifiant <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="champUsername" maxlength="60" required
                                   pattern="[a-zA-Z0-9._-]{3,60}" placeholder="ex : admin.kivu">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">E-mail</label>
                            <input type="email" class="form-control" id="champEmail" maxlength="150">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">Téléphone</label>
                            <input type="tel" class="form-control" id="champTelephone" maxlength="30">
                        </div>
                        <div class="col-6 col-md-4" id="blocMdp">
                            <label class="form-label">Mot de passe initial <span class="text-danger">*</span></label>
                            <input type="password" class="form-control" id="champMdp" maxlength="100"
                                   placeholder="8+ caractères, Maj/min/chiffre">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label">Province</label>
                            <select class="form-select" id="champProvinceU" <?= $provinceSession !== null ? 'disabled' : '' ?>>
                                <option value="">— (rôle national)</option>
                                <?php foreach ($provinces as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"
                                        <?= $provinceSession === (int) $p['id'] ? 'selected' : '' ?>>
                                        <?= e($p['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Niveau de rattachement</label>
                            <select class="form-select" id="champEntiteType">
                                <option value="">Province entière (fédération)</option>
                                <option value="ville">Ville (niveau 3)</option>
                                <option value="territoire">Territoire (niveau 3)</option>
                                <option value="commune">Commune (niveau 4)</option>
                                <option value="secteur">Secteur (niveau 4)</option>
                                <option value="chefferie">Chefferie (niveau 4)</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4 d-none" id="blocEntiteTerritoire">
                            <label class="form-label">Territoire</label>
                            <select class="form-select" id="champEntiteTerritoire"><option value="">—</option></select>
                        </div>
                        <div class="col-12 col-md-4 d-none" id="blocEntiteId">
                            <label class="form-label" id="libelleEntiteId">Entité</label>
                            <select class="form-select" id="champEntiteId"><option value="">—</option></select>
                        </div>
                        <div class="col-12">
                            <div class="form-text mt-0" id="aideEntite">Un compte rattaché à une ville, un territoire, une commune ou un secteur ne voit que les membres enregistrés dans cette entité. Utilisez le rôle « Administrateur d'entité » ou « Opérateur de saisie ».</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Rôles <span class="text-danger">*</span></label>
                            <div id="listeRoles" class="d-flex flex-wrap gap-3"></div>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="champActif" checked>
                                <label class="form-check-label" for="champActif">Compte actif</label>
                            </div>
                        </div>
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
    var peutCreer = <?= $peutCreer ? 'true' : 'false' ?>;
    var peutModifier = <?= $peutModifier ? 'true' : 'false' ?>;
    var peutBloquer = <?= $peutBloquer ? 'true' : 'false' ?>;
    var estNational = <?= Auth::estNational() ? 'true' : 'false' ?>;
    var monId = <?= (int) Auth::id() ?>;
    var roles = [];

    function chargerListe() {
        App.montrerSkeleton('#blocListe');
        var qs = new URLSearchParams({ page: etat.page });
        var q = document.getElementById('filtreRecherche').value.trim();
        var role = document.getElementById('filtreRole').value;
        var actif = document.getElementById('filtreActif').value;
        if (q) { qs.append('q', q); }
        if (role) { qs.append('role', role); }
        if (actif !== '') { qs.append('actif', actif); }

        App.ajax('api/utilisateurs/liste.php?' + qs.toString()).then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }

            roles = rep.meta.roles || [];
            remplirRoles();

            var corps = document.getElementById('corpsListe');
            if (!rep.data.length) {
                corps.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Aucun utilisateur</td></tr>';
            } else {
                corps.innerHTML = rep.data.map(function (u) {
                    var etatBadge;
                    if (parseInt(u.est_bloque, 10)) { etatBadge = App.badge('Bloqué', '#ce1126'); }
                    else if (!parseInt(u.actif, 10)) { etatBadge = App.badge('Inactif', '#6c757d'); }
                    else { etatBadge = App.badge('Actif', '#198754'); }

                    var actions = '<div class="dropdown"><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown">'
                        + '<i class="bi bi-three-dots"></i></button><ul class="dropdown-menu dropdown-menu-end">';
                    if (peutModifier) {
                        actions += '<li><a class="dropdown-item js-modifier" href="#" '
                            + "data-utilisateur='" + JSON.stringify(u).replace(/'/g, '&#39;') + "'>"
                            + '<i class="bi bi-pencil me-2"></i>Modifier</a></li>'
                            + '<li><a class="dropdown-item js-action" href="#" data-id="' + u.id + '" data-action="reinitialiser">'
                            + '<i class="bi bi-key me-2"></i>Réinitialiser le mot de passe</a></li>';
                    }
                    if (peutBloquer && u.id !== monId) {
                        actions += parseInt(u.est_bloque, 10)
                            ? '<li><a class="dropdown-item js-action" href="#" data-id="' + u.id + '" data-action="debloquer">'
                              + '<i class="bi bi-unlock me-2"></i>Débloquer</a></li>'
                            : '<li><a class="dropdown-item js-action" href="#" data-id="' + u.id + '" data-action="bloquer">'
                              + '<i class="bi bi-lock me-2"></i>Bloquer</a></li>';
                    }
                    if (peutModifier && u.id !== monId) {
                        actions += '<li><hr class="dropdown-divider"></li>'
                            + '<li><a class="dropdown-item text-danger js-supprimer" href="#" data-id="' + u.id
                            + '" data-nom="' + App.esc(u.username) + '"><i class="bi bi-trash me-2"></i>Supprimer</a></li>';
                    }
                    actions += '</ul></div>';

                    return '<tr>'
                        + '<td class="fw-semibold">' + App.esc(u.username)
                        + (parseInt(u.doit_changer_mdp, 10) ? ' <i class="bi bi-key text-warning" title="Doit changer son mot de passe"></i>' : '')
                        + '</td>'
                        + '<td>' + App.esc([u.nom, u.postnom, u.prenom].filter(Boolean).join(' '))
                        + (u.email ? '<div class="small text-muted">' + App.esc(u.email) + '</div>' : '') + '</td>'
                        + '<td class="small">' + App.esc(u.roles_noms || '—') + '</td>'
                        + '<td>' + App.esc(u.province_nom || 'Nationale')
                        + (u.entite_nom ? '<div class="small text-muted">' + App.esc((LIBELLES_ENTITE[u.entite_type] || '') + ' ' + u.entite_nom) + '</div>' : '') + '</td>'
                        + '<td class="text-nowrap small">' + App.esc(u.derniere_connexion || 'Jamais') + '</td>'
                        + '<td>' + etatBadge + '</td>'
                        + '<td class="text-end">' + actions + '</td>'
                        + '</tr>';
                }).join('');
            }

            App.pagination('#paginationListe', rep.meta, function (p) { etat.page = p; chargerListe(); });
            App.cacherSkeleton('#blocListe');
            brancherActions();
        }).catch(function () { /* géré par App.ajax */ });
    }

    // ------------------------------------------------------------------
    // Entité de rattachement : ville, territoire, commune, secteur, chefferie
    // ------------------------------------------------------------------
    var NIVEAUX_ENTITE = { ville: 'villes', territoire: 'territoires', commune: 'communes', secteur: 'secteurs', chefferie: 'chefferies' };
    var LIBELLES_ENTITE = { ville: 'Ville', territoire: 'Territoire', commune: 'Commune', secteur: 'Secteur', chefferie: 'Chefferie' };

    function optionsEntite(select, niveau, parent, parentId, valeur) {
        select.innerHTML = '<option value="">—</option>';
        if (!parentId) { return Promise.resolve(); }
        return App.ajax('api/territoire/options.php?niveau=' + niveau + '&parent=' + parent + '&parent_id=' + encodeURIComponent(parentId), { silencieux: true })
            .then(function (rep) {
                (rep.data || []).forEach(function (o) {
                    var opt = document.createElement('option');
                    opt.value = o.id; opt.textContent = o.nom;
                    if (String(valeur) === String(o.id)) { opt.selected = true; }
                    select.appendChild(opt);
                });
            });
    }

    /** Affiche et remplit les listes selon le niveau choisi (valeurs facultatives à présélectionner). */
    function definirEntite(type, entiteId, territoireId) {
        var selType = document.getElementById('champEntiteType');
        var selTerr = document.getElementById('champEntiteTerritoire');
        var selId = document.getElementById('champEntiteId');
        var province = document.getElementById('champProvinceU').value;
        selType.value = type || '';
        var sousTerritoire = type === 'secteur' || type === 'chefferie';
        document.getElementById('blocEntiteTerritoire').classList.toggle('d-none', !sousTerritoire);
        document.getElementById('blocEntiteId').classList.toggle('d-none', !type);
        document.getElementById('libelleEntiteId').textContent = LIBELLES_ENTITE[type] || 'Entité';
        if (!type) { selId.innerHTML = '<option value="">—</option>'; return; }
        if (!sousTerritoire) {
            optionsEntite(selId, NIVEAUX_ENTITE[type], 'province_id', province, entiteId);
            return;
        }
        // Secteur / chefferie : retrouver le territoire de l'entité si besoin
        var chargerTerritoires = function (terrId) {
            optionsEntite(selTerr, 'territoires', 'province_id', province, terrId).then(function () {
                optionsEntite(selId, NIVEAUX_ENTITE[type], 'territoire_id', selTerr.value, entiteId);
            });
        };
        if (territoireId || !entiteId) { chargerTerritoires(territoireId); return; }
        App.ajax('api/territoire/liste.php?niveau=' + NIVEAUX_ENTITE[type] + '&id=' + encodeURIComponent(entiteId), { silencieux: true })
            .then(function (rep) {
                var ligne = (rep.data || []).find(function (l) { return String(l.id) === String(entiteId); });
                chargerTerritoires(ligne ? ligne.territoire_id : '');
            }).catch(function () { chargerTerritoires(''); });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('champEntiteType').addEventListener('change', function () { definirEntite(this.value, ''); });
        document.getElementById('champProvinceU').addEventListener('change', function () {
            definirEntite(document.getElementById('champEntiteType').value, '');
        });
        document.getElementById('champEntiteTerritoire').addEventListener('change', function () {
            var type = document.getElementById('champEntiteType').value;
            optionsEntite(document.getElementById('champEntiteId'), NIVEAUX_ENTITE[type], 'territoire_id', this.value, '');
        });
    });

    function remplirRoles() {
        var filtreRole = document.getElementById('filtreRole');
        var valeur = filtreRole.value;
        filtreRole.innerHTML = '<option value="">Tous les rôles</option>'
            + roles.map(function (r) { return '<option value="' + App.esc(r.code) + '">' + App.esc(r.nom) + '</option>'; }).join('');
        filtreRole.value = valeur;

        var listeRoles = document.getElementById('listeRoles');
        if (listeRoles) {
            listeRoles.innerHTML = roles
                .filter(function (r) { return estNational || r.portee !== 'national'; })
                .map(function (r) {
                    return '<div class="form-check">'
                        + '<input class="form-check-input js-role" type="checkbox" value="' + r.id + '" id="role' + r.id + '">'
                        + '<label class="form-check-label" for="role' + r.id + '">' + App.esc(r.nom)
                        + ' <span class="badge bg-light text-dark">' + (r.portee === 'national' ? 'National' : 'Provincial') + '</span></label>'
                        + '</div>';
                }).join('');
        }
    }

    function brancherActions() {
        document.querySelectorAll('.js-modifier').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                var u = JSON.parse(lien.dataset.utilisateur);
                document.getElementById('titreModalUtilisateur').textContent = 'Modifier : ' + u.username;
                document.getElementById('champId').value = u.id;
                document.getElementById('champNom').value = u.nom || '';
                document.getElementById('champPostnom').value = u.postnom || '';
                document.getElementById('champPrenom').value = u.prenom || '';
                document.getElementById('champUsername').value = u.username || '';
                document.getElementById('champEmail').value = u.email || '';
                document.getElementById('champTelephone').value = u.telephone || '';
                document.getElementById('champProvinceU').value = u.province_id || '';
                definirEntite(u.entite_type || '', u.entite_id || '', u.entite_territoire_id || '');
                document.getElementById('champActif').checked = parseInt(u.actif, 10) === 1;
                document.getElementById('blocMdp').classList.add('d-none');
                var codes = (u.roles_codes || '').split(',');
                document.querySelectorAll('.js-role').forEach(function (c) {
                    var role = roles.find(function (r) { return String(r.id) === c.value; });
                    c.checked = role ? codes.indexOf(role.code) !== -1 : false;
                });
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalUtilisateur')).show();
            });
        });

        document.querySelectorAll('.js-action').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                var action = lien.dataset.action;
                var libelles = {
                    bloquer: ['Bloquer ce compte ?', 'L\'utilisateur ne pourra plus se connecter.', true],
                    debloquer: ['Débloquer ce compte ?', '', false],
                    reinitialiser: ['Réinitialiser le mot de passe ?', 'Un mot de passe temporaire sera généré.', false]
                };
                var cfg = libelles[action];
                App.confirmer(cfg[0], cfg[1], 'Oui, confirmer', cfg[2]).then(function (ok) {
                    if (!ok) { return; }
                    App.ajax('api/utilisateurs/actions.php', {
                        method: 'POST', data: { id: parseInt(lien.dataset.id, 10), action: action }
                    }).then(function (rep) {
                        if (rep.success && rep.data && rep.data.mot_de_passe_temporaire) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Mot de passe réinitialisé',
                                html: rep.message + '<div class="mt-3 p-2 bg-light rounded fs-4 fw-bold">'
                                    + App.esc(rep.data.mot_de_passe_temporaire) + '</div>',
                                confirmButtonColor: App.couleur('primaire')
                            });
                        } else {
                            App.toast(rep.success ? 'success' : 'error', rep.message);
                        }
                        if (rep.success) { chargerListe(); }
                    });
                });
            });
        });

        document.querySelectorAll('.js-supprimer').forEach(function (lien) {
            lien.addEventListener('click', function (e) {
                e.preventDefault();
                Swal.fire({
                    icon: 'warning',
                    title: 'Supprimer le compte « ' + lien.dataset.nom + ' » ?',
                    input: 'text',
                    inputLabel: 'Motif de la suppression (obligatoire)',
                    showCancelButton: true,
                    confirmButtonText: 'Supprimer',
                    cancelButtonText: 'Annuler',
                    confirmButtonColor: App.couleur('accent'),
                    inputValidator: function (v) { if (!v || !v.trim()) { return 'Le motif est obligatoire.'; } }
                }).then(function (r) {
                    if (!r.isConfirmed) { return; }
                    App.ajax('api/utilisateurs/actions.php', {
                        method: 'POST',
                        data: { id: parseInt(lien.dataset.id, 10), action: 'supprimer', motif: r.value.trim() }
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
        document.getElementById('filtreRole').addEventListener('change', relancer);
        document.getElementById('filtreActif').addEventListener('change', relancer);

        var btnNouveau = document.getElementById('btnNouveau');
        if (btnNouveau) {
            btnNouveau.addEventListener('click', function () {
                document.getElementById('titreModalUtilisateur').textContent = 'Nouvel utilisateur';
                document.getElementById('formUtilisateur').reset();
                document.getElementById('champId').value = '';
                definirEntite('', '');
                document.getElementById('champActif').checked = true;
                document.getElementById('blocMdp').classList.remove('d-none');
                document.querySelectorAll('.js-role').forEach(function (c) { c.checked = false; });
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalUtilisateur')).show();
            });
        }

        var form = document.getElementById('formUtilisateur');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var roleIds = Array.prototype.slice.call(document.querySelectorAll('.js-role:checked'))
                    .map(function (c) { return parseInt(c.value, 10); });
                if (!roleIds.length) { App.toast('error', 'Sélectionnez au moins un rôle.'); return; }

                App.ajax('api/utilisateurs/enregistrer.php', {
                    method: 'POST',
                    data: {
                        id: parseInt(document.getElementById('champId').value, 10) || 0,
                        nom: document.getElementById('champNom').value,
                        postnom: document.getElementById('champPostnom').value,
                        prenom: document.getElementById('champPrenom').value,
                        username: document.getElementById('champUsername').value,
                        email: document.getElementById('champEmail').value,
                        telephone: document.getElementById('champTelephone').value,
                        province_id: document.getElementById('champProvinceU').value,
                        entite_type: document.getElementById('champEntiteType').value,
                        entite_id: document.getElementById('champEntiteId').value,
                        mot_de_passe: document.getElementById('champMdp').value,
                        role_ids: roleIds,
                        actif: document.getElementById('champActif').checked ? 1 : 0
                    }
                }).then(function (rep) {
                    if (!rep.success) {
                        var details = rep.errors ? Object.values(rep.errors).join('\n') : '';
                        Swal.fire({ icon: 'error', title: rep.message, text: details });
                        return;
                    }
                    App.toast('success', rep.message);
                    bootstrap.Modal.getInstance(document.getElementById('modalUtilisateur')).hide();
                    chargerListe();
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
