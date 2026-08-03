# Déploiement ACEDE sur Hostinger

Guide pas à pas pour publier l’application sur un hébergement **Hostinger** (hPanel).

## Déploiement via GitHub (recommandé)

Le code est sur : https://github.com/DDMorningstar/ACEDE

1. **hPanel** → site / sous-domaine → **Git** (Advanced → Git).
2. Connecte le dépôt `DDMorningstar/ACEDE` (branche `main`).
3. Dossier de déploiement = **racine du sous-domaine** (`public_html` du sous-domaine), pas un sous-dossier.
4. Clique **Deploy** / Pull.
5. Crée manuellement le fichier **`.env`** (il n’est pas dans Git — normal).
6. Importe la base (`schema.sql` + `seed.sql`) via phpMyAdmin.
7. Droits d’écriture sur `uploads/`, `logs/`, `storage/`.

Le `.htaccess` du dépôt est déjà la version **Hostinger** (`RewriteBase /`).

En local WAMP après un pull :
```powershell
Copy-Item -Force deploy\htaccess.wamp .htaccess
```

## 1. Préparer Hostinger

1. Connecte-toi à **hPanel**.
2. Crée un **sous-domaine** recommandé : `membres.votredomaine.cd`  
   (plus propre qu’un sous-dossier `/ACEDE`).
3. Active le **SSL gratuit** (Let’s Encrypt) sur ce sous-domaine.
4. Dans **PHP Configuration** :
   - Version **PHP 8.2** ou **8.3**
   - Extensions : `pdo_mysql`, `gd`, `mbstring`, `fileinfo`, `zip` (souvent déjà actives)
5. Dans **Bases de données MySQL** :
   - Créer une base (ex. `u123456789_acede`)
   - Créer un utilisateur MySQL dédié + mot de passe fort
   - Associer l’utilisateur à la base (tous les privilèges)

Note les identifiants : `DB_HOST` (souvent `localhost`), `DB_NAME`, `DB_USER`, `DB_PASS`.

## 2. Préparer les fichiers en local

1. Garde ton `.env` local tel quel (ne l’uploade **pas**).
2. Pour Hostinger, prépare un `.env` **prod** (à créer sur le serveur, voir §4).
3. Remplace le `.htaccess` racine par la version Hostinger :

```powershell
cd C:\wamp64\www\ACEDE
Copy-Item -Force deploy\htaccess.hostinger .htaccess
```

> Pour revenir en WAMP ensuite :
> `Copy-Item -Force deploy\htaccess.wamp .htaccess`

4. Ne pas uploader :
   - `.env` local
   - `uploads/` (ou uploader vide avec `.gitkeep`)
   - `logs/*.log`
   - dossiers `.git` (optionnel)

## 3. Envoyer le code

### Option A — Gestionnaire de fichiers / FTP

1. Ouvre le **File Manager** du sous-domaine (souvent `public_html` du sous-domaine).
2. Upload **tout le projet à la racine** du docroot (pas dans un sous-dossier `ACEDE`).
3. Vérifie que `.htaccess` (version Hostinger) est bien présent.

### Option B — Git (si activé sur Hostinger)

```bash
git clone https://github.com/DDMorningstar/ACEDE.git .
cp deploy/htaccess.hostinger .htaccess
```

## 4. Configurer `.env` sur Hostinger

Dans le File Manager, crée `.env` à la racine :

```ini
APP_ENV=prod
APP_URL=https://membres.votredomaine.cd
APP_FORCE_URL=1

DB_HOST=localhost
DB_PORT=3306
DB_NAME=u123456789_acede
DB_USER=u123456789_acede
DB_PASS=TonMotDePasseFort

SESSION_LIFETIME=30
MAX_LOGIN_ATTEMPTS=5
LOCKOUT_MINUTES=15
```

## 5. Installer la base

### Via phpMyAdmin (Hostinger)

1. Importe `database/schema.sql`
2. Importe `database/seed.sql`
3. (Optionnel) Importe / exécute le référentiel territorial :
   - si trop lourd via web, utilise SSH/CLI Hostinger :

```bash
php database/importer_structures.php
php database/migration_numero_national_court.php
```

### Via SSH (si ton offre le permet)

```bash
cd ~/domains/membres.votredomaine.cd/public_html
php database/install.php
php database/importer_structures.php
```

> `database/` est protégé en HTTP : l’install **web** est bloquée. Préfère CLI ou phpMyAdmin.

## 6. Droits des dossiers

Assure-toi que ces dossiers sont **inscriptibles** (chmod `755` ou `775`) :

- `uploads/`
- `uploads/branding/`
- `uploads/membres/`
- `uploads/cartes/`
- `logs/`
- `storage/`

## 7. Checklist de test

Ouvre `https://membres.votredomaine.cd/connexion`

- [ ] Page de connexion OK (HTTPS)
- [ ] Login `president` / change immédiatement le mot de passe
- [ ] Menu : Membres, Adhésions, Validation, Cartes
- [ ] Création / validation d’un membre
- [ ] Téléchargement ZIP carte
- [ ] `/verifier?jeton=...` public
- [ ] Impression fiche membre
- [ ] Upload logo (Paramètres)
- [ ] URLs propres : `/membres`, `/cartes` (pas de `index.php`)

## 8. Sécurité obligatoire après mise en ligne

1. Changer **tous** les mots de passe démo (`Acede@2026!`)
2. Vérifier `APP_ENV=prod`
3. Ne jamais committer le `.env` prod
4. Activer les **sauvegardes** Hostinger (base + fichiers)
5. Limiter les comptes admin nationaux

## 9. Dépannage rapide

| Problème | Cause probable | Action |
|----------|----------------|--------|
| 404 sur `/membres` | Mauvais `.htaccess` ou RewriteBase | Recopier `deploy/htaccess.hostinger` |
| Page blanche | PHP < 8 ou erreur | Logs hPanel / `logs/php_errors.log` |
| Erreur BDD | Mauvais `.env` | Recheck DB_* Hostinger |
| Upload logo échoue | Limite PHP | Vérifier `.user.ini` (8M/12M) |
| QR / carte KO | Extension GD absente | Activer `gd` dans PHP Config |
| CSS/JS en 404 | Mauvais `APP_URL` | Mettre l’URL HTTPS + `APP_FORCE_URL=1` |

## 10. Retour au local WAMP

```powershell
Copy-Item -Force deploy\htaccess.wamp .htaccess
```

Garde ton `.env` local en `APP_ENV=dev` et `APP_URL=auto`.
