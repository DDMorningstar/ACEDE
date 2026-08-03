<?php
/**
 * ACEDE — Module Paramètres système : consultation et modification
 */
require_once dirname(__DIR__, 2) . '/config/config.php';
require MIDDLEWARE_PATH . '/auth_check.php';
require_once MIDDLEWARE_PATH . '/permission_check.php';

requirePermission('parametres.voir');

$titrePage = 'Paramètres';
$pageActive = 'parametres';
$peutModifier = Auth::peut('parametres.modifier');

require TEMPLATES_PATH . '/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="titre-page">Paramètres système</h1>
        <p class="sous-titre-page mb-0">
            Configuration générale de l'application
            <?= $peutModifier ? '' : ' (consultation seule)' ?>
        </p>
    </div>
    <?php if ($peutModifier): ?>
        <button type="button" class="btn btn-primary btn-sm" id="btnEnregistrer" disabled>
            <i class="bi bi-save me-1"></i>Enregistrer les modifications
        </button>
    <?php endif; ?>
</div>

<div id="blocParametres">
    <div class="contenu-skeleton">
        <div class="carte p-3 mb-3"><div class="skeleton" style="height: 140px;"></div></div>
        <div class="carte p-3 mb-3"><div class="skeleton" style="height: 140px;"></div></div>
    </div>
    <div class="contenu-reel d-none" id="conteneurGroupes"></div>
</div>

<?php
ob_start();
?>
<script>
(function () {
    'use strict';

    var peutModifier = <?= $peutModifier ? 'true' : 'false' ?>;
    var LIBELLES_GROUPES = {
        identite: ['Identité du parti', 'bi-flag'],
        apparence: ['Apparence', 'bi-palette'],
        numerotation: ['Numérotation', 'bi-123'],
        cartes: ['Cartes de membre', 'bi-credit-card-2-front'],
        securite: ['Sécurité', 'bi-shield-lock'],
        general: ['Général', 'bi-gear']
    };

    function champHtml(p) {
        var attrs = 'class="form-control form-control-sm js-parametre" data-cle="' + App.esc(p.cle) + '"';
        if (!peutModifier || !parseInt(p.modifiable, 10)) { attrs += ' disabled'; }
        var valeur = p.valeur == null ? '' : p.valeur;

        if (p.cle === 'logo_parti') {
            var apercu = valeur
                ? '<img src="' + App.esc(App.baseUrl + '/' + valeur) + '?v=' + Date.now()
                    + '" alt="Logo" class="border rounded p-1 me-2" style="height:48px;max-width:120px;object-fit:contain;background:#fff;">'
                : '<span class="text-muted small me-2">Aucun logo</span>';
            var controle = peutModifier
                ? '<input type="file" class="form-control form-control-sm" id="champLogoFichier" style="max-width:260px;"'
                    + ' accept="image/png,image/jpeg,image/webp,image/gif,.png,.jpg,.jpeg,.webp,.gif">'
                    + '<button type="button" class="btn btn-outline-primary btn-sm text-nowrap" id="btnUploadLogo">'
                    + '<i class="bi bi-upload me-1"></i>Envoyer</button>'
                : '';
            return '<div class="d-flex align-items-center flex-wrap gap-2" id="blocLogo">' + apercu + controle + '</div>'
                + '<div class="text-muted mt-1" style="font-size:.75rem;">PNG, JPEG, WebP ou GIF, 8 Mo max. '
                + 'Les images trop grandes sont automatiquement redimensionnées. '
                + 'Utilisé comme logo, favicon et image de partage (Open Graph).</div>';
        }
        if (p.type === 'couleur') {
            return '<input type="color" ' + attrs.replace('form-control-sm', 'form-control-color form-control-sm')
                + ' value="' + App.esc(valeur || '#000000') + '">';
        }
        if (p.type === 'nombre') {
            return '<input type="number" ' + attrs + ' value="' + App.esc(valeur) + '">';
        }
        if (p.type === 'booleen') {
            var sel = 'class="form-select form-select-sm js-parametre" data-cle="' + App.esc(p.cle) + '"'
                + (!peutModifier || !parseInt(p.modifiable, 10) ? ' disabled' : '');
            return '<select ' + sel + '>'
                + '<option value="1"' + (valeur === '1' ? ' selected' : '') + '>Oui</option>'
                + '<option value="0"' + (valeur !== '1' ? ' selected' : '') + '>Non</option></select>';
        }
        return '<input type="text" ' + attrs + ' value="' + App.esc(valeur) + '">';
    }

    function charger() {
        App.montrerSkeleton('#blocParametres');
        App.ajax('api/parametres/liste.php').then(function (rep) {
            if (!rep.success) { App.toast('error', rep.message); return; }

            var conteneur = document.getElementById('conteneurGroupes');
            conteneur.innerHTML = Object.keys(rep.data).map(function (groupe) {
                var info = LIBELLES_GROUPES[groupe] || [groupe, 'bi-gear'];
                var lignes = rep.data[groupe].map(function (p) {
                    return '<div class="row align-items-center py-2 border-bottom">'
                        + '<div class="col-12 col-md-5">'
                        + '<div class="fw-semibold small">' + App.esc(p.libelle || p.cle) + '</div>'
                        + '<div class="text-muted" style="font-size:.75rem;">' + App.esc(p.cle)
                        + (parseInt(p.modifiable, 10) ? '' : ' · <i class="bi bi-lock"></i> non modifiable') + '</div>'
                        + '</div>'
                        + '<div class="col-12 col-md-7">' + champHtml(p) + '</div>'
                        + '</div>';
                }).join('');
                return '<div class="carte p-3 mb-3">'
                    + '<h2 class="h6 fw-semibold mb-2"><i class="bi ' + info[1] + ' me-2"></i>' + App.esc(info[0]) + '</h2>'
                    + lignes + '</div>';
            }).join('');

            App.cacherSkeleton('#blocParametres');

            if (peutModifier) {
                document.querySelectorAll('.js-parametre').forEach(function (champ) {
                    champ.addEventListener('input', function () {
                        document.getElementById('btnEnregistrer').disabled = false;
                    });
                    champ.addEventListener('change', function () {
                        document.getElementById('btnEnregistrer').disabled = false;
                    });
                });

                var btnLogo = document.getElementById('btnUploadLogo');
                if (btnLogo) {
                    btnLogo.addEventListener('click', function () {
                        var champ = document.getElementById('champLogoFichier');
                        if (!champ.files.length) {
                            App.toast('warning', 'Choisissez d\'abord un fichier image.');
                            return;
                        }
                        var fichier = champ.files[0];
                        var typesOk = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/gif'];
                        if (fichier.type && typesOk.indexOf(fichier.type) === -1) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Format non supporté',
                                text: 'Utilisez une image PNG, JPEG, WebP ou GIF (pas de SVG ni PDF).'
                            });
                            return;
                        }
                        if (fichier.size > 8 * 1024 * 1024) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Fichier trop volumineux',
                                text: 'Maximum 8 Mo. Compressez le logo ou exportez-le en PNG/JPEG plus léger.'
                            });
                            return;
                        }
                        btnLogo.disabled = true;
                        var fd = new FormData();
                        fd.append('logo', fichier);
                        App.ajax('api/parametres/upload_logo.php', { method: 'POST', data: fd }).then(function (rep) {
                            btnLogo.disabled = false;
                            if (!rep.success) {
                                var details = rep.errors ? Object.values(rep.errors).join('\n') : '';
                                Swal.fire({
                                    icon: 'error',
                                    title: rep.message || 'Échec de l\'envoi',
                                    text: details || 'Réessayez avec une image plus légère (PNG/JPEG).'
                                });
                                return;
                            }
                            App.toast('success', rep.message);
                            setTimeout(function () { window.location.reload(); }, 900);
                        }).catch(function () {
                            btnLogo.disabled = false;
                        });
                    });
                }
            }
        }).catch(function () { /* géré par App.ajax */ });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('btnEnregistrer');
        if (btn) {
            btn.addEventListener('click', function () {
                var parametres = {};
                document.querySelectorAll('.js-parametre:not(:disabled)').forEach(function (champ) {
                    parametres[champ.dataset.cle] = champ.value;
                });
                App.ajax('api/parametres/enregistrer.php', {
                    method: 'POST', data: { parametres: parametres }
                }).then(function (rep) {
                    if (!rep.success) {
                        var details = rep.errors ? Object.keys(rep.errors).map(function (k) {
                            return k + ' : ' + rep.errors[k];
                        }).join('\n') : '';
                        Swal.fire({ icon: 'error', title: rep.message, text: details });
                        return;
                    }
                    App.toast('success', rep.message);
                    btn.disabled = true;
                    // Rechargement pour appliquer immédiatement les couleurs / identité
                    setTimeout(function () { window.location.reload(); }, 700);
                });
            });
        }
        charger();
    });
})();
</script>
<?php
$scriptsSupplementaires = ob_get_clean();
require TEMPLATES_PATH . '/footer.php';
