<?php
/**
 * ACEDE — En-tête HTML commun (layout administratif)
 *
 * Variables attendues :
 *   $titrePage (string)  Titre de la page
 * Prérequis : config chargé + utilisateur authentifié (middleware/auth_check).
 */
$titrePage = $titrePage ?? 'Tableau de bord';
$utilisateurConnecte = Auth::utilisateur();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($titrePage) ?> — <?= e(APP_NAME) ?></title>

    <!-- Jetons et configuration pour app.js (aucune donnée sensible) -->
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="utilisateur-id" content="<?= (int) Auth::id() ?>">

    <!-- PWA -->
    <link rel="manifest" href="<?= e(asset_url('pwa/manifest.json')) ?>">

    <!-- Identité visuelle (logo/favicon, Open Graph, couleurs) pilotée par les paramètres -->
    <?= branding_head($titrePage) ?>

    <!-- Bibliothèques CSS (CDN) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet">

    <!-- Thème ACEDE -->
    <link href="<?= e(asset_url('assets/css/app.css')) ?>" rel="stylesheet">

    <!-- Couleurs des paramètres (après app.css pour l'emporter sur les défauts) -->
    <?= branding_styles() ?>

    <!-- Appliquer le thème mémorisé AVANT le rendu pour éviter le flash blanc -->
    <script>
        (function () {
            try {
                document.documentElement.setAttribute('data-theme', localStorage.getItem('acede_theme') || 'light');
            } catch (e) { /* stockage indisponible : thème clair par défaut */ }
        })();
    </script>
</head>
<body>
<?php require TEMPLATES_PATH . '/loader.php'; ?>
<div class="app-wrapper">

    <?php require TEMPLATES_PATH . '/sidebar.php'; ?>

    <div class="sidebar-voile" id="sidebarVoile"></div>

    <div class="app-contenu">
        <?php require TEMPLATES_PATH . '/topbar.php'; ?>

        <main class="app-main">
