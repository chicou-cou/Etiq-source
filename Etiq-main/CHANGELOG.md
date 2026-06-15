# Changelog API — Étiq

Les réponses JSON incluent `version` (constante `API_VERSION` dans `api.php`).
En cas de changement incompatible, incrémenter `API_VERSION` et documenter ici.

## 2026-06-04-v4 (sécurité)

### Sécurité
- **Suppression des mots de passe en clair** : colonne `admin_password_plain` retirée. Migration : `php install/migrations/migrate_admin_password.php`.
- Les MDP définis par l'admin (création, modification, import, réinit.) sont renvoyés **une seule fois** dans la réponse API (`one_time_password` ou liste `reset` / `updated`), jamais stockés.
- `admin_reset_unknown_passwords` cible les comptes **actifs jamais connectés** (`last_login_at IS NULL`).
- **Géolocalisation IP** : désactivée par défaut (`ALLOW_IP_GEOLOOKUP = false`). Si activée, les IP sont envoyées à ip-api.com.
- Template `install/templates/uploads.htaccess` à copier dans `uploads/` pour bloquer l'accès direct.

### Changements de réponse
- `admin_list_users` / fiches utilisateur : plus de champ `password_plain`.
- `admin_create_user` / `admin_update_user` (si MDP changé) : champ optionnel `one_time_password`.

### Configuration
- `ALLOW_IP_GEOLOOKUP` (défaut `false`)

---

## 2026-06-04-v3 (phase 4)

### Nouvelles actions
| Action | Méthode | Description |
|--------|---------|-------------|
| `admin_health` | GET | Santé du site (BDD, uploads, quota, alertes). |

### Scripts CLI (hors API web)
- `php install/run_tests.php` — suite de tests admin
- `php install/check_health.php` — surveillance quota / ping BDD

### Configuration
- `HEALTH_QUOTA_WARNING_PERCENT` (défaut `80`)
- `ASSETS_VERSION` — version cache JS/CSS à synchroniser avec les `?v=` HTML

---

## 2026-06-04-v2 (phase 2–3)

### Sécurité
- CSRF obligatoire sur les requêtes POST (header `X-CSRF-Token` ou champ `csrf_token`).
- Fichiers projet servis via `api.php?action=project_file` (plus d'URL directe `uploads/`).
- Mots de passe : minimum 10 caractères, lettre + chiffre.

### Nouvelles actions
| Action | Méthode | Description |
|--------|---------|-------------|
| `duplicate_project` | POST | Options `copy_members`, `copy_chat` (booléens, défaut `true`). |
| `transfer_project_owner` | POST | `new_owner_user_id` — propriétaire courant devient éditeur. |
| `admin_audit_log` | GET | `limit` (1–500) — lecture du journal admin. |
| `admin_export_users` | GET | Export CSV utilisateurs sans mots de passe. |
| `admin_health` | GET | État de santé (BDD, uploads, quota, alertes). |

### Changements de réponse
- `admin_maintenance_overview` renvoie `{ overview, dashboard }` au lieu de l'objet `overview` seul.
  - Clients anciens : utiliser `data.overview || data` pour compatibilité.

### Upload CSV
- `upload_csv` accepte en POST : `delimiter`, `headers_json`, `row_count` (métadonnées optionnelles).

---

## Versions antérieures

- **Avant v2** : inscription publique possible, fichiers en URL directe, pas de CSRF.
- Consulter l'historique Git pour le détail des migrations (`install/migrations/`).

## Déploiement

À chaque release :
1. Incrémenter `API_VERSION` si le contrat API change.
2. Incrémenter `ASSETS_VERSION` dans `config.php` et les `?v=` dans `index.html` / `admin.html`.
3. Lancer `php install/run_tests.php` (SSH).
4. Lancer `php install/check_health.php --strict` (cron ou manuel).
