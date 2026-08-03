# ACEDE — Gestion nationale des membres (RDC)

Application web **PWA** de gestion des membres du parti **ACEDE**
(République démocratique du Congo), en **PHP natif**, **PDO + MySQL**,
API AJAX JSON et frontend **Bootstrap 5.3**.

## Prérequis

| Composant | Version |
|-----------|---------|
| WAMP / XAMPP | Apache 2.4 + `mod_rewrite` |
| PHP | 8.0+ (`pdo_mysql`, `gd`, `mbstring`, `json`, `fileinfo`) |
| MySQL | 8.0+ (MariaDB 10.6+ compatible) |

## Installation (WAMP)

1. Copier le projet dans `C:\wamp64\www\ACEDE`.
2. Démarrer Apache + MySQL.
3. Copier `.env.example` vers `.env` :

   ```ini
   APP_ENV=dev
   APP_URL=auto          # suit localhost ou l'IP du réseau local
   APP_FORCE_URL=0
   DB_HOST=127.0.0.1
   DB_NAME=acede_membres
   DB_USER=root
   DB_PASS=
   ```

4. Installer la base :

   ```powershell
   cd C:\wamp64\www\ACEDE
   php database\install.php
   ```

5. Importer le référentiel territorial (provinces, villes, territoires, communes, secteurs, chefferies) :

   ```powershell
   php database\importer_structures.php
   ```

6. Générer les icônes PWA (optionnel, nécessite GD) :

   ```powershell
   php database\generate_icons.php
   ```

7. Ouvrir <http://localhost/ACEDE/>  
   En réseau local : `http://IP_DU_PC/ACEDE/`

## Comptes de démonstration

Mot de passe : **`Acede@2026!`**

| Utilisateur | Rôle | Portée |
|-------------|------|--------|
| `president` | Président-fondateur | Nationale |
| `sg` | Secrétaire général | Nationale |
| `admin.tshopo` | Admin provincial | Tshopo |
| `ops.tshopo` | Opérateur de saisie | Tshopo |
| `admin.kinshasa` | Admin provincial | Kinshasa |
| `ops.kinshasa` | Opérateur de saisie | Kinshasa |

**Changer ces mots de passe avant toute mise en production.**

## Modules

- Tableau de bord (statistiques, graphiques)
- Membres (liste, fiche, statuts, export CSV)
- Adhésions (formulaire, cascade territoriale urbaine/rurale, doublons)
- Validation (workflow provincial → national, numérotation)
- Cartes de membre (génération, impression CR80 + QR, remise, vérification publique)
- Structures du parti
- Territoire (découpage hiérarchique)
- Utilisateurs (rôles, blocage, réinitialisation MDP)
- Rapports et journal d’audit
- Paramètres (identité, **logo**, **couleurs** appliquées à toute l’UI)
- Profil (mot de passe, sessions, notifications)

## Structure

```
ACEDE/
├── api/           # Endpoints AJAX JSON
├── assets/        # CSS, JS, icônes
├── config/        # Configuration (.env)
├── core/          # Database, Auth, Response, Audit, Csrf
├── database/      # schema, seed, install, structures, migrations
├── helpers/       # Fonctions utilitaires
├── middleware/    # Auth et permissions
├── modules/       # Pages métier
├── pwa/           # Manifest + service worker
├── templates/     # Layout admin
├── uploads/       # Logo et pièces jointes
├── index.php      # Tableau de bord
├── login.php      # Connexion
└── verifier.php   # Vérification publique des cartes (QR)
```

## Sécurité

- PDO préparé, bcrypt, CSRF, sessions sécurisées
- Verrouillage après échecs de connexion
- Portée provinciale côté session (jamais depuis le client)
- Soft-delete + journal d’audit
- `.htaccess` : pas d’exécution PHP dans `uploads/`, dossiers sensibles bloqués

## Déploiement Hostinger

Voir le guide détaillé : [`deploy/HOSTINGER.md`](deploy/HOSTINGER.md)

En résumé : sous-domaine + SSL, PHP 8.2+, MySQL, copier `deploy/htaccess.hostinger` → `.htaccess`, créer `.env` prod, importer `schema.sql` + `seed.sql`.

## Licence

Application interne ACEDE. Interface entièrement en français.
