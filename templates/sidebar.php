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
    ['dashboard',    'Tableau de bord',     'bi-speedometer2',      null,                route('dashboard')],
    ['membres',      'Membres',             'bi-people',            'membres.voir',      route('membres')],
    ['adhesions',    'Adhésions',           'bi-person-plus',       'membres.creer',     route('adhesions')],
    ['validation',   'Validation',          'bi-clipboard-check',   'membres.valider',   route('validation')],
    ['cartes',       'Cartes de membre',    'bi-credit-card-2-front', 'cartes.generer',  route('cartes')],
    ['cotisations',  'Cotisations',         'bi-cash-coin',         'cotisations.voir',  route('cotisations')],
    ['structures',   'Structures du parti', 'bi-diagram-3',         'structures.voir',   route('structures')],
    ['affectations', 'Affectations',        'bi-person-badge',      'structures.voir',   route('affectations')],
    ['territoire',   'Territoire',          'bi-geo-alt',           'territoire.voir',   route('territoire')],
    ['utilisateurs', 'Utilisateurs',        'bi-person-gear',       'utilisateurs.voir', route('utilisateurs')],
    // Analyse par province : vue nationale, ou fiche de sa propre province
    Auth::estNational()
        ? ['provinces', 'Provinces',        'bi-map',               'rapports.voir',     route('provinces')]
        : ['provinces', 'Ma province',      'bi-map',               'rapports.voir',
           route('provinces.fiche', ['id' => (int) (Auth::utilisateur()['province_id'] ?? 0)])],
    ['rapports',     'Rapports',            'bi-bar-chart-line',    'rapports.voir',     route('rapports')],
];
// Comptes de ville, territoire ou commune : ni rapports ni fiche province (données de toute la province)
if (Auth::entite() !== null) {
    $elementsMenu = array_values(array_filter($elementsMenu, fn ($el) => !in_array($el[0], ['provinces', 'rapports'], true)));
}
$elementsMenu = [
    ...$elementsMenu,
    ['audit',        'Journal d\'audit',    'bi-shield-check',      'audit.voir',        route('audit')],
    ['parametres',   'Paramètres',          'bi-gear',              'parametres.voir',   route('parametres')],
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
        <?php foreach ($elementsMenu as [$idMenu, $libelle, $icone, $permission, $url]): ?>
            <?php if ($permission !== null && !Auth::peut($permission)) { continue; } ?>
            <a class="nav-link<?= $pageActive === $idMenu ? ' active' : '' ?><?= $url === null ? ' js-phase-future' : '' ?>"
               href="<?= $url !== null ? e($url) : '#' ?>"
               title="<?= e($libelle) ?>">
                <i class="bi <?= e($icone) ?>"></i>
                <span class="libelle-menu"><?= e($libelle) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
