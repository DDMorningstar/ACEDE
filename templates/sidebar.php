<?php
/**
 * ACEDE — Barre latérale de navigation
 * Chaque entrée n'est affichée que si l'utilisateur possède la permission
 * correspondante (permissions chargées en session à la connexion).
 *
 * $pageActive (string, optionnel) : identifiant de la page courante.
 */
$pageActive = $pageActive ?? 'dashboard';

/**
 * Éléments du menu : [id, libellé, icône, permission requise (null = tous),
 * URL (null = module d'une phase future)]
 */
$elementsMenu = [
    ['dashboard',    'Tableau de bord',     'bi-speedometer2',      null,                BASE_URL . '/index.php'],
    ['membres',      'Membres',             'bi-people',            'membres.voir',      BASE_URL . '/modules/membres/index.php'],
    ['adhesions',    'Adhésions',           'bi-person-plus',       'membres.creer',     BASE_URL . '/modules/adhesions/index.php'],
    ['validation',   'Validation',          'bi-clipboard-check',   'membres.valider',   BASE_URL . '/modules/validation/index.php'],
    ['cartes',       'Cartes de membre',    'bi-credit-card-2-front', 'cartes.generer',  BASE_URL . '/modules/cartes/index.php'],
    ['structures',   'Structures du parti', 'bi-diagram-3',         'structures.voir',   BASE_URL . '/modules/structures/index.php'],
    ['territoire',   'Territoire',          'bi-geo-alt',           'territoire.voir',   BASE_URL . '/modules/territoire/index.php'],
    ['utilisateurs', 'Utilisateurs',        'bi-person-gear',       'utilisateurs.voir', BASE_URL . '/modules/utilisateurs/index.php'],
    ['rapports',     'Rapports',            'bi-bar-chart-line',    'rapports.voir',     BASE_URL . '/modules/rapports/index.php'],
    ['audit',        'Journal d\'audit',    'bi-shield-check',      'audit.voir',        BASE_URL . '/modules/audit/index.php'],
    ['parametres',   'Paramètres',          'bi-gear',              'parametres.voir',   BASE_URL . '/modules/parametres/index.php'],
];
?>
<?php
$logoParti = param_systeme('logo_parti');
$logoParti = ($logoParti && is_file(ROOT_PATH . '/' . ltrim($logoParti, '/')))
    ? BASE_URL . '/' . ltrim($logoParti, '/') . '?v=' . filemtime(ROOT_PATH . '/' . ltrim($logoParti, '/'))
    : null;
$sigleParti = (string) (param_systeme('sigle_parti', 'ACEDE') ?: 'ACEDE');
?>
<aside class="app-sidebar" id="appSidebar">
    <!-- Marque -->
    <div class="sidebar-marque">
        <?php if ($logoParti): ?>
            <img src="<?= e($logoParti) ?>" alt="<?= e($sigleParti) ?>" class="logo-badge"
                 style="object-fit: contain; background: #fff; padding: 3px;">
        <?php else: ?>
            <div class="logo-badge"><?= e(mb_substr($sigleParti, 0, 2)) ?></div>
        <?php endif; ?>
        <div class="sidebar-marque-texte">
            <div class="titre"><?= e($sigleParti) ?></div>
            <div class="sous-titre">Gestion des membres</div>
        </div>
    </div>

    <div class="sidebar-section-titre">Navigation</div>

    <nav class="nav flex-column pb-4">
        <?php foreach ($elementsMenu as [$id, $libelle, $icone, $permission, $url]): ?>
            <?php if ($permission !== null && !Auth::peut($permission)) { continue; } ?>
            <a class="nav-link<?= $pageActive === $id ? ' active' : '' ?><?= $url === null ? ' js-phase-future' : '' ?>"
               href="<?= $url !== null ? e($url) : '#' ?>"
               title="<?= e($libelle) ?>">
                <i class="bi <?= e($icone) ?>"></i>
                <span class="libelle-menu"><?= e($libelle) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
