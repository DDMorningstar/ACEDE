<?php
/**
 * ACEDE — Barre supérieure fixe
 * Toggle sidebar, recherche globale, indicateur de connexion,
 * notifications, bascule clair/sombre, menu profil.
 */
$u = Auth::utilisateur();

// Initiales pour l'avatar (2 premières lettres du nom complet)
$initiales = '';
foreach (preg_split('/\s+/', trim($u['nom_complet'] ?? '')) as $mot) {
    if ($mot !== '' && mb_strlen($initiales) < 2) {
        $initiales .= mb_strtoupper(mb_substr($mot, 0, 1));
    }
}
?>
<header class="app-topbar">
    <!-- Bouton d'ouverture/réduction de la sidebar -->
    <button type="button" class="btn-icone" id="btnToggleSidebar" title="Afficher / masquer le menu" aria-label="Basculer le menu">
        <i class="bi bi-list"></i>
    </button>

    <!-- Recherche globale -->
    <div class="recherche-globale">
        <div class="input-group">
            <input type="search" class="form-control" id="rechercheGlobale"
                   placeholder="Rechercher un membre, un dossier, un numéro..." aria-label="Recherche globale">
        </div>
    </div>

    <div class="ms-auto d-flex align-items-center gap-2">

        <!-- Indicateur en ligne / hors ligne -->
        <span class="indicateur-connexion me-1" id="indicateurConnexion" title="État de la connexion Internet">
            <span class="point"></span>
            <span class="texte">En ligne</span>
        </span>

        <!-- Notifications -->
        <div class="dropdown">
            <button type="button" class="btn-icone" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
                <i class="bi bi-bell"></i>
                <span class="badge-notification d-none" id="badgeNotifications">0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0" style="min-width: 300px;">
                <div class="p-3 border-bottom fw-semibold">Notifications</div>
                <div class="p-4 text-center text-muted small" id="listeNotifications">
                    <i class="bi bi-bell-slash fs-4 d-block mb-2"></i>
                    Aucune notification pour le moment
                </div>
            </div>
        </div>

        <!-- Bascule mode clair / sombre -->
        <button type="button" class="btn-icone" id="btnToggleTheme" title="Basculer le mode clair / sombre">
            <i class="bi bi-moon-stars" id="iconeTheme"></i>
        </button>

        <!-- Menu profil -->
        <div class="dropdown">
            <button type="button" class="btn border-0 d-flex align-items-center gap-2 p-1"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <span class="avatar"><?= e($initiales ?: '?') ?></span>
                <span class="profil-infos d-none d-md-block">
                    <span class="nom d-block"><?= e($u['nom_complet']) ?></span>
                    <span class="role d-block">
                        <?= e($u['role_libelle']) ?><?= $u['province_nom'] ? ' — ' . e($u['province_nom']) : '' ?>
                    </span>
                </span>
                <i class="bi bi-chevron-down small text-muted d-none d-md-block"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2">
                    <div class="fw-semibold"><?= e($u['nom_complet']) ?></div>
                    <div class="small text-muted"><?= e($u['email'] ?? $u['username']) ?></div>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item" href="<?= e(BASE_URL) ?>/modules/profil/index.php">
                        <i class="bi bi-person me-2"></i>Mon profil
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="#" id="btnDeconnexion">
                        <i class="bi bi-box-arrow-right me-2"></i>Se déconnecter
                    </a>
                </li>
            </ul>
        </div>
    </div>
</header>
