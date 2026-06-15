# Publication sur GitHub

Ce dossier contient **uniquement** les fichiers sûrs et nécessaires pour versionner l'application Étiq.

## Inclus

- Code applicatif : `api.php`, `index.html`, `admin.html`, `includes/`, `assets/`, `lib/`
- Installation : `install/` (schémas SQL, migrations, scripts CLI, templates)
- Exemples de configuration : `config.example.php`, `config/mysql.example.php`, `config/mysql_users.example.php`
- Documentation : `README.md`, `CHANGELOG.md`, `Rapport_securite_Etiq.odt`, `Plan_deploiement_Etiq.odt`
- Protection Apache : `.htaccess` (racine, `config/`, `includes/`, `install/`, `uploads/`)

## Exclu (à créer sur le serveur, jamais sur GitHub)

| Élément | Action sur le serveur |
|---------|----------------------|
| `config.php` | Copier depuis `config.example.php` |
| `config/mysql.php` | Copier depuis `config/mysql.example.php` |
| `config/mysql_users.php` | Copier depuis `config/mysql_users.example.php` |
| Contenu `uploads/` | Créé automatiquement à l'usage |
| Contenu `cache/` | Créé si géolocalisation activée |

## Premier push Git

```bash
cd Etiq-github
git init
git add .
git commit -m "Initial commit — Étiq v2026-06-04-v4"
git remote add origin https://github.com/VOTRE_COMPTE/VOTRE_REPO.git
git branch -M main
git push -u origin main
```

## Après clonage (déploiement)

1. Copier les fichiers `*.example.php` vers leurs noms réels (sans `.example`).
2. Renseigner identifiants MySQL et constantes dans `config.php`.
3. Suivre `Plan_deploiement_Etiq.odt` ou la checklist du `README.md`.
