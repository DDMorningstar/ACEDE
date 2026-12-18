<?php
/**
 * ACEDE — Page de connexion
 * Formulaire soumis en AJAX vers /api/auth/login.php (SweetAlert2 pour
 * les erreurs, spinner sur le bouton pendant la requête).
 */
require_once __DIR__ . '/config/config.php';

// Déjà connecté ? Direction le tableau de bord.
if (Auth::verifier()) {
    rediriger('dashboard');
}
$jetonCsrf = Csrf::token();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion — <?= e(APP_NAME) ?></title>

    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e($jetonCsrf) ?>">

    <link rel="manifest" href="<?= e(asset_url('pwa/manifest.json')) ?>">
    <?= branding_head('Connexion') ?>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset_url('assets/css/app.css')) ?>" rel="stylesheet">
    <?= branding_styles() ?>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
<div class="page-connexion">
    <div class="carte-connexion">
        <div class="entete">
            <?php
            $logoParti = param_systeme('logo_parti');
            $logoParti = ($logoParti && is_file(ROOT_PATH . '/' . ltrim($logoParti, '/')))
                ? BASE_URL . '/' . ltrim($logoParti, '/') . '?v=' . filemtime(ROOT_PATH . '/' . ltrim($logoParti, '/'))
                : null;
            $sigleParti = (string) (param_systeme('sigle_parti', 'ACEDE') ?: 'ACEDE');
            ?>
            <?php if ($logoParti): ?>
                <img src="<?= e($logoParti) ?>" alt="<?= e($sigleParti) ?>" class="logo-rond"
                     style="object-fit: contain; background: #fff; padding: 4px;">
            <?php else: ?>
                <div class="logo-rond"><?= e(mb_substr($sigleParti, 0, 2)) ?></div>
            <?php endif; ?>
            <h1 class="h5 mb-1 fw-bold"><?= e($sigleParti) ?></h1>
            <p class="mb-0 small opacity-75">Gestion nationale des membres<br><?= e((string) param_systeme('pays_parti', 'République démocratique du Congo')) ?></p>
        </div>

        <div class="corps">
            <h2 class="h6 fw-semibold mb-3">Connexion à votre espace</h2>

            <form id="formConnexion" autocomplete="off" novalidate>
                <input type="hidden" name="_csrf" value="<?= e($jetonCsrf) ?>">

                <div class="mb-3">
                    <label for="username" class="form-label small fw-semibold">Nom d'utilisateur</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username"
                               placeholder="ex : admin.tshopo" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label small fw-semibold">Mot de passe</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="Votre mot de passe" required>
                        <button type="button" class="btn btn-outline-secondary" id="btnVoirMdp" tabindex="-1"
                                title="Afficher / masquer le mot de passe">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" id="btnConnexion">
                    <span class="libelle"><i class="bi bi-box-arrow-in-right me-2"></i>Se connecter</span>
                    <span class="chargement d-none">
                        <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                        Connexion en cours...
                    </span>
                </button>
            </form>

            <p class="text-center small mt-4 mb-0" style="color: var(--texte-secondaire);">
                <i class="bi bi-shield-lock me-1"></i>Accès réservé aux responsables autorisés du parti
            </p>
            <p class="text-center small mt-2 mb-0">
                Pas encore membre ? <a href="<?= e(route('adherer')) ?>" class="fw-semibold">Adhérer en ligne</a>
                · <a href="<?= e(route('suivi')) ?>">Suivre ma demande</a>
            </p>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
// PWA : enregistrer le service worker dès la page de connexion, pour que
// le navigateur propose l'installation de l'application avant même la connexion
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register(<?= json_encode(BASE_URL . '/pwa/service-worker.js') ?>, { scope: <?= json_encode(BASE_URL . '/') ?> })
            .catch(function (e) { console.warn('Service worker non enregistré :', e); });
    });
}
</script>
<script>
(function () {
    'use strict';

    var baseUrl = document.querySelector('meta[name="base-url"]').content;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var couleurPrimaire = (document.querySelector('meta[name="acede-couleur-primaire"]') || {}).content || '#0033a0';
    var formulaire = document.getElementById('formConnexion');
    var bouton = document.getElementById('btnConnexion');

    // Afficher / masquer le mot de passe
    document.getElementById('btnVoirMdp').addEventListener('click', function () {
        var champ = document.getElementById('password');
        var visible = champ.type === 'text';
        champ.type = visible ? 'password' : 'text';
        this.querySelector('i').className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
    });

    function chargement(actif) {
        bouton.disabled = actif;
        bouton.querySelector('.libelle').classList.toggle('d-none', actif);
        bouton.querySelector('.chargement').classList.toggle('d-none', !actif);
    }

    formulaire.addEventListener('submit', function (e) {
        e.preventDefault();

        var username = document.getElementById('username').value.trim();
        var password = document.getElementById('password').value;

        if (!username || !password) {
            Swal.fire({
                icon: 'warning',
                title: 'Champs requis',
                text: 'Veuillez saisir votre nom d\'utilisateur et votre mot de passe.',
                confirmButtonColor: couleurPrimaire
            });
            return;
        }

        chargement(true);
        var topLoader = document.getElementById('acedeTopLoader');
        if (topLoader) { topLoader.classList.add('is-on'); }

        fetch(baseUrl + '/api/auth/login', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json; charset=utf-8',
                'X-CSRF-Token': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin',
            body: JSON.stringify({ username: username, password: password })
        })
        .then(function (reponse) { return reponse.json(); })
        .then(function (json) {
            if (json.success) {
                document.documentElement.classList.add('acede-page-leaving');
                Swal.fire({
                    icon: 'success',
                    title: 'Bienvenue !',
                    text: json.message,
                    timer: 1200,
                    showConfirmButton: false
                }).then(function () {
                    window.location.href = json.data.redirect;
                });
            } else {
                chargement(false);
                if (topLoader) { topLoader.classList.remove('is-on'); }
                Swal.fire({
                    icon: 'error',
                    title: 'Échec de connexion',
                    text: json.message || 'Identifiants incorrects.',
                    confirmButtonColor: couleurPrimaire
                });
            }
        })
        .catch(function () {
            chargement(false);
            if (topLoader) { topLoader.classList.remove('is-on'); }
            Swal.fire({
                icon: 'error',
                title: 'Erreur de communication',
                text: 'Impossible de joindre le serveur. Vérifiez votre connexion.',
                confirmButtonColor: couleurPrimaire
            });
        });
    });
})();
</script>
</body>
</html>
