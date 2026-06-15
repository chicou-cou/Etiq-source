# Generateur d'etiquettes (Etiq)

Application PHP/JavaScript pour importer des CSV ou JSON, gerer des modeles PDF par projet, placer les informations et exporter des etiquettes.

## Structure du projet

```
/
├── index.html, admin.html    # Pages web
├── api.php                   # API JSON (point d'entree)
├── config.php                # Config locale (non versionnee)
├── assets/
│   ├── css/                  # styles.css, admin.css
│   └── js/                   # app.js, admin.js, shared.js
├── lib/                      # Bibliotheques tierces (PDF.js, pdf-lib…)
├── includes/                 # Code PHP metier (non accessible via URL)
├── install/
│   ├── setup_users_table.php
│   ├── migrations/           # Scripts a executer une fois
│   └── schemas/              # Fichiers SQL (proteges)
├── config/                   # Identifiants MySQL
├── uploads/                  # Fichiers projets (PDF, CSV, polices)
└── cache/                    # Cache geolocalisation IP
```

## Installation

1. Importer `install/schemas/schema.sql` dans la base MySQL des projets.
2. Importer `install/schemas/schema_users.sql` dans la base utilisateurs, ou executer une fois `install/setup_users_table.php` puis le supprimer.
3. Copier `config.example.php` en `config.php` et renseigner `config/mysql.php` et `config/mysql_users.php`. Sur Alwaysdata, ajoutez aussi `HOSTING_DISK_QUOTA_MB` (quota affiché dans le panneau > Espace disque, ex. `25600` pour 25 Go) pour l'affichage exact dans l'admin.
4. Deployer les fichiers sur un hebergement PHP.
5. Migrations optionnelles (une fois, en SSH) : `php install/migrations/migrate_project_sharing.php`, etc.
6. Tester : `https://votre-domaine/api.php?action=ping`

## Securite

### Phase 1
- `ALLOW_PUBLIC_REGISTER` : `false` par defaut (comptes crees par l'admin uniquement).
- `install/` et `uploads/` proteges par `.htaccess` (migrations en CLI : `php install/migrations/...`).
- Rate limiting login : 5 tentatives / 15 min par IP (`LOGIN_RATE_LIMIT_*` dans config.php).
- Comptes desactives et droits admin reverifies en base a chaque requete API.

### Phase 2
- **CSRF** : jeton session (`csrf_token` dans `auth_status`), header `X-CSRF-Token` sur les POST JSON.
- **Fichiers projets** : plus d'acces direct a `uploads/` ; telechargement via `api.php?action=project_file` (auth requise).
- **CSP + HSTS** : en-tetes de securite dans `sendSecurityHeaders()`.
- **Mots de passe** : min. 10 caracteres, lettre + chiffre (`PASSWORD_MIN_LENGTH` dans config.php). **Jamais stockes en clair** — migration `php install/migrations/migrate_admin_password.php` si mise a jour depuis une version anterieure.
- **Géolocalisation IP** : desactivee par defaut (`ALLOW_IP_GEOLOOKUP = false` dans config.php).
- **Journal admin** : table `admin_audit_log` (migration : `php install/migrations/migrate_admin_audit.php`).

### Phase 4 — Qualite et maintenance

#### Tests automatises (CLI)
```bash
php install/run_tests.php          # suite complete (smoke tests)
php install/run_tests.php --json   # sortie JSON
```
Necessite un compte administrateur actif en base. Code de sortie `0` = succes, `1` = echec.

#### Surveillance (CLI / cron)
```bash
php install/check_health.php                # BDD, uploads, quota
php install/check_health.php --strict       # code 1 si alertes (ex. disque > 80 %)
php install/check_health.php --json
```
Configurer `HEALTH_QUOTA_WARNING_PERCENT` (defaut `80`) et `HOSTING_DISK_QUOTA_MB` dans `config.php`.

Exemple cron Alwaysdata (tous les jours a 7 h) :
```cron
0 7 * * * cd ~/etiq && php install/check_health.php --strict >> ~/logs/etiq-health.log 2>&1
```

#### Cache navigateur
Incrementer `ASSETS_VERSION` dans `config.php` **et** les parametres `?v=` dans `index.html` / `admin.html` a chaque deploiement.

#### Versioning API
Voir [CHANGELOG.md](CHANGELOG.md) pour les changements de `API_VERSION`.

#### Sauvegardes (recommande)
- Base projets (`truc_etique`) et base utilisateurs (`truc_top`) : export mysqldump quotidien via le panneau Alwaysdata ou cron.
- Dossier `uploads/` : copie periodique ou sauvegarde fichiers du compte.
- Apres chaque deploiement : `php install/run_tests.php` puis verification admin > Tableau de bord.

## Checklist deploiement Alwaysdata

1. [ ] `config.php` present (jamais commite) avec chemins `includes/` corrects
2. [ ] `HOSTING_DISK_QUOTA_MB` renseigne (quota du panneau Espace disque)
3. [ ] Migrations executees en SSH (`php install/migrations/...`)
4. [ ] `install/` inaccessible via le web (`.htaccess` present)
5. [ ] `uploads/` protege (copier `install/templates/uploads.htaccess` vers `uploads/.htaccess`)
6. [ ] `php install/migrations/migrate_admin_password.php` si mise a jour (supprime MDP en clair)
7. [ ] `ALLOW_PUBLIC_REGISTER = false` si usage interne
8. [ ] `APP_DEBUG = false` en production
9. [ ] `ALLOW_IP_GEOLOOKUP = false` sauf besoin explicite
10. [ ] `ASSETS_VERSION` et `?v=` HTML incrementes
11. [ ] `php install/run_tests.php` — tous les tests passent
12. [ ] `php install/check_health.php --strict` — pas d'alerte bloquante
13. [ ] Sauvegarde BDD + `uploads/` planifiee

- Le dossier `includes/` et `install/schemas/` sont proteges par `.htaccess`.
