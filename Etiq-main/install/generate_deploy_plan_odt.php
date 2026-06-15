<?php
declare(strict_types=1);

/**
 * Génère Plan_deploiement_Etiq.odt à la racine du projet.
 * Usage : php install/generate_deploy_plan_odt.php
 */

$appRoot = dirname(__DIR__);
$output = $appRoot . '/Plan_deploiement_Etiq.odt';
$today = date('d/m/Y');

require_once __DIR__ . '/odt_builder.php';

$parts = [];

$parts[] = odtH('Plan de déploiement — Application Étiq', 1);
$parts[] = odtP('Document opérationnel pour la mise en production et les mises à jour.');
$parts[] = odtP('Date : ' . $today);
$parts[] = odtP('Version API de référence : 2026-06-04-v4');
$parts[] = odtP(
    'Ce plan est agnostique de l\'hébergeur : adaptez les chemins, accès SSH/FTP et noms de bases '
    . 'selon votre environnement (mutualisé PHP, VPS, Alwaysdata, o2switch, etc.).'
);

$parts[] = odtH('1. Objectif', 2);
$parts[] = odtP(
    'Déployer ou mettre à jour l\'application Étiq (générateur d\'étiquettes) en production de façon '
    . 'sécurisée, reproductible et vérifiable. Le plan distingue une première installation et une mise '
    . 'à jour depuis une version déjà en ligne.'
);

$parts[] = odtH('2. Prérequis techniques', 2);
$parts[] = odtTable(
    ['Élément', 'Minimum recommandé', 'Notes'],
    [
        ['PHP', '8.1+', 'Extensions : PDO MySQL, json, mbstring, session, zlib (gzdeflate)'],
        ['MySQL / MariaDB', '5.7+ / 10.3+', 'Deux bases distinctes : projets + utilisateurs'],
        ['Serveur web', 'Apache recommandé', 'mod_rewrite, mod_authz_core ; .htaccess autorisés'],
        ['HTTPS', 'Obligatoire en production', 'HSTS envoyé par l\'application si TLS actif'],
        ['Accès', 'SSH ou FTP/SFTP', 'SSH requis pour migrations CLI et tests'],
        ['Espace disque', 'Selon volume uploads/', 'Quota compte à renseigner dans config.php'],
    ]
);

$parts[] = odtH('3. Informations à renseigner avant déploiement', 2);
$parts[] = odtP('Complétez ce tableau pour votre environnement :');
$parts[] = odtTable(
    ['Paramètre', 'Valeur (à remplir)', 'Exemple'],
    [
        ['URL publique', '[À REMPLIR]', 'https://etiq.example.com/'],
        ['Chemin racine sur le serveur', '[À REMPLIR]', '/home/compte/www/ ou ~/etiq/'],
        ['Base MySQL projets', '[À REMPLIR]', 'truc_etique'],
        ['Base MySQL utilisateurs', '[À REMPLIR]', 'truc_top'],
        ['Utilisateur MySQL', '[À REMPLIR]', 'compte_mysql'],
        ['Quota disque compte (Mo)', '[À REMPLIR]', '25600 pour 25 Go'],
        ['Type de déploiement', '[À REMPLIR]', 'Première install / Mise à jour'],
        ['Compte admin initial', '[À REMPLIR]', 'pseudo admin existant ou à créer'],
    ]
);

$parts[] = odtH('4. Architecture déployée', 2);
$parts[] = odtLi([
    'index.html — interface utilisateur (étiquettes, projets, CSV).',
    'admin.html — interface administration.',
    'api.php — point d\'entrée API JSON unique.',
    'config.php — configuration locale (jamais versionnée).',
    'includes/ — code PHP métier (protégé par .htaccess).',
    'install/ — migrations et schémas SQL (protégé, exécution CLI).',
    'uploads/ — fichiers projet PDF, CSV, polices (protégé, servis via API).',
    'cache/ — cache géolocalisation IP (optionnel si ALLOW_IP_GEOLOOKUP).',
]);

$parts[] = odtH('5. Première installation', 2);

$parts[] = odtH('5.1 Préparation des bases de données', 3);
$parts[] = odtLi([
    'Créer deux bases MySQL : une pour les projets, une pour les utilisateurs.',
    'Importer install/schemas/schema.sql dans la base projets.',
    'Importer install/schemas/schema_users.sql dans la base utilisateurs.',
    'Alternative utilisateurs : exécuter une fois install/setup_users_table.php puis le supprimer du serveur.',
]);

$parts[] = odtH('5.2 Déploiement des fichiers', 3);
$parts[] = odtLi([
    'Transférer l\'intégralité du dépôt (FTP/SFTP/rsync/git) vers le chemin racine.',
    'Ne pas exposer config.php dans un dépôt public.',
    'Créer le dossier uploads/ s\'il n\'existe pas ; droits d\'écriture pour le serveur web.',
    'Créer le dossier cache/ si géolocalisation activée.',
    'Copier install/templates/uploads.htaccess vers uploads/.htaccess.',
    'Vérifier la présence des .htaccess : racine, install/, includes/, config/, uploads/.',
]);

$parts[] = odtH('5.3 Configuration', 3);
$parts[] = odtLi([
    'Copier config.example.php en config.php à la racine.',
    'Copier config/mysql.example.php en config/mysql.php (identifiants base projets).',
    'Copier config/mysql_users.example.php en config/mysql_users.php (base utilisateurs).',
    'Renseigner HOSTING_DISK_QUOTA_MB selon le quota du panneau hébergeur (0 = auto).',
    'Vérifier : APP_DEBUG = false, ALLOW_PUBLIC_REGISTER = false, ALLOW_IP_GEOLOOKUP = false.',
    'Incrémenter ASSETS_VERSION et synchroniser les ?v= dans index.html et admin.html.',
]);

$parts[] = odtH('5.4 Migrations (première install)', 3);
$parts[] = odtP('Exécuter en SSH depuis la racine du projet (une seule fois chacune) :');
$parts[] = odtTable(
    ['Ordre', 'Commande', 'Rôle'],
    [
        ['1', 'php install/migrations/migrate_user_tracking.php', 'Suivi connexions et sessions'],
        ['2', 'php install/migrations/migrate_project_sharing.php', 'Partage de projets'],
        ['3', 'php install/migrations/migrate_project_roles.php', 'Rôles éditeur / lecteur'],
        ['4', 'php install/migrations/migrate_messaging.php', 'Messagerie utilisateurs'],
        ['5', 'php install/migrations/migrate_messaging_delete.php', 'Suppression messages'],
        ['6', 'php install/migrations/migrate_template_chat.php', 'Chat par modèle PDF'],
        ['7', 'php install/migrations/migrate_admin_audit.php', 'Journal audit admin'],
        ['8', 'php install/migrations/migrate_admin_password.php', 'Supprime colonne MDP en clair (si absente, OK)'],
    ]
);
$parts[] = odtP(
    'Note : migrate_admin_password.php supprime admin_password_plain. Sur une nouvelle installation '
    . 'avec schema_users.sql à jour, la colonne n\'existe pas — le script confirme « déjà absente ».'
);

$parts[] = odtH('5.5 Compte administrateur', 3);
$parts[] = odtLi([
    'Si ALLOW_PUBLIC_REGISTER = false : créer le premier admin via admin.html (nécessite un accès temporaire) '
        . 'ou insérer un utilisateur en base avec password_hash PHP.',
    'Recommandé : créer le compte via l\'interface admin après bootstrap, ou script setup dédié.',
    'Conserver le mot de passe affiché une seule fois à la création (non stocké en clair).',
]);

$parts[] = odtH('5.6 Vérifications post-installation', 3);
$parts[] = odtLi([
    'Navigateur : https://[URL]/api.php?action=ping → {"ok":true,...}',
    'CLI : php install/check_health.php --strict (code sortie 0)',
    'CLI : php install/run_tests.php (nécessite un admin actif en base)',
    'Admin : connexion admin.html, tableau de bord sans alerte critique.',
    'Test upload CSV + PDF sur un projet test.',
    'Vérifier qu\'un fichier uploads/ n\'est pas accessible en URL directe.',
]);

$parts[] = odtH('6. Mise à jour depuis une version existante', 2);

$parts[] = odtH('6.1 Avant la mise à jour', 3);
$parts[] = odtLi([
    'Sauvegarder les deux bases MySQL (mysqldump).',
    'Sauvegarder le dossier uploads/ (PDF, CSV, polices).',
    'Sauvegarder config.php et config/mysql*.php (hors dépôt Git).',
    'Noter la version API actuelle (réponse ping ou CHANGELOG.md).',
    'Planifier une fenêtre de maintenance si volume d\'utilisateurs important.',
]);

$parts[] = odtH('6.2 Déploiement du code', 3);
$parts[] = odtLi([
    'Mettre en maintenance l\'application si nécessaire (page statique ou restriction IP).',
    'Déployer les nouveaux fichiers (conserver config.php et uploads/).',
    'Comparer config.example.php avec config.php : ajouter les nouvelles constantes manquantes.',
    'Incrémenter ASSETS_VERSION dans config.php ET les ?v= dans index.html / admin.html.',
]);

$parts[] = odtH('6.3 Migrations à appliquer selon l\'historique', 3);
$parts[] = odtP('Exécuter uniquement les migrations non encore appliquées. Chaque script est idempotent ou affiche un message « déjà présent ».');
$parts[] = odtTable(
    ['Migration', 'Indicateur « à faire »', 'Commande'],
    [
        ['Suivi connexions', 'Pas de colonnes last_login_*', 'php install/migrations/migrate_user_tracking.php'],
        ['Partage projets', 'Tables project_members absentes', 'php install/migrations/migrate_project_sharing.php'],
        ['Rôles projet', 'Colonne role absente', 'php install/migrations/migrate_project_roles.php'],
        ['Messagerie', 'Tables messaging absentes', 'php install/migrations/migrate_messaging.php'],
        ['Suppression messages', 'Colonne deleted_at absente', 'php install/migrations/migrate_messaging_delete.php'],
        ['Chat modèle', 'Tables template_chat absentes', 'php install/migrations/migrate_template_chat.php'],
        ['Audit admin', 'Table admin_audit_log absente', 'php install/migrations/migrate_admin_audit.php'],
        ['MDP en clair', 'Colonne admin_password_plain présente', 'php install/migrations/migrate_admin_password.php'],
    ]
);

$parts[] = odtH('6.4 Après la mise à jour', 3);
$parts[] = odtLi([
    'php install/check_health.php --strict',
    'php install/run_tests.php',
    'Test connexion utilisateur existant (comptes créés avant politique MDP stricte).',
    'Test admin : création compte, import CSV MDP, journal audit.',
    'Vider le cache navigateur ou vérifier les ?v= des assets.',
]);

$parts[] = odtH('7. Configuration de production (config.php)', 2);
$parts[] = odtTable(
    ['Constante', 'Production', 'Description'],
    [
        ['APP_DEBUG', 'false', 'Pas de messages détaillés ni copy() upload'],
        ['ALLOW_PUBLIC_REGISTER', 'false', 'Comptes créés par l\'admin'],
        ['ALLOW_IP_GEOLOOKUP', 'false', 'Pas d\'envoi IP vers ip-api.com'],
        ['PASSWORD_MIN_LENGTH', '10', 'Nouveaux MDP uniquement (pas à la connexion)'],
        ['LOGIN_RATE_LIMIT_MAX', '5', 'Anti brute-force'],
        ['LOGIN_RATE_LIMIT_WINDOW_SEC', '900', 'Fenêtre 15 minutes'],
        ['HEALTH_QUOTA_WARNING_PERCENT', '80', 'Alerte espace disque admin'],
        ['HOSTING_DISK_QUOTA_MB', 'quota panneau', 'Affichage exact dans admin'],
        ['ASSETS_VERSION', 'incrémenté', 'Cache-busting JS/CSS'],
    ]
);

$parts[] = odtH('8. Sécurité post-déploiement', 2);
$parts[] = odtLi([
    'config.php et config/mysql*.php : permissions restrictives, hors Git.',
    'install/ et includes/ : inaccessibles via HTTP (.htaccess Require all denied).',
    'uploads/ : .htaccess deny ; fichiers via api.php?action=project_file uniquement.',
    'Supprimer install/setup_users_table.php après usage.',
    'Ne pas laisser APP_DEBUG = true en production.',
    'HTTPS actif ; vérifier en-têtes CSP/HSTS (outils type securityheaders.com).',
]);

$parts[] = odtH('9. Sauvegardes et restauration', 2);

$parts[] = odtH('9.1 Sauvegardes recommandées', 3);
$parts[] = odtTable(
    ['Élément', 'Fréquence', 'Méthode'],
    [
        ['Base projets', 'Quotidienne', 'mysqldump ou export panneau hébergeur'],
        ['Base utilisateurs', 'Quotidienne', 'mysqldump'],
        ['Dossier uploads/', 'Hebdomadaire ou quotidienne', 'rsync, archive tar, sauvegarde compte'],
        ['config.php', 'À chaque modification', 'Copie chiffrée hors serveur'],
    ]
);

$parts[] = odtH('9.2 Procédure de rollback', 3);
$parts[] = odtLi([
    'Restaurer les sauvegardes BDD (projets + utilisateurs).',
    'Restaurer uploads/ si fichiers corrompus ou perdus.',
    'Redéployer la version précédente du code (tag Git ou archive).',
    'Restaurer config.php sauvegardé.',
    'Vérifier php install/check_health.php et accès utilisateur.',
]);

$parts[] = odtH('10. Surveillance et maintenance', 2);
$parts[] = odtP('Exemple de tâche cron quotidienne (adapter le chemin) :');
$parts[] = odtP('0 7 * * * cd /chemin/vers/etiq && php install/check_health.php --strict >> ~/logs/etiq-health.log 2>&1');
$parts[] = odtLi([
    'Consulter régulièrement admin > Tableau de bord (quota, alertes).',
    'Consulter admin > Journal audit après opérations sensibles.',
    'Après chaque déploiement : php install/run_tests.php.',
    'Surveiller les logs PHP/Apache de l\'hébergeur.',
]);

$parts[] = odtH('11. Checklist finale', 2);
$parts[] = odtTable(
    ['#', 'Contrôle', 'OK'],
    [
        ['1', 'config.php présent, APP_DEBUG = false', '[ ]'],
        ['2', 'Identifiants MySQL configurés (2 bases)', '[ ]'],
        ['3', 'HOSTING_DISK_QUOTA_MB renseigné', '[ ]'],
        ['4', 'Migrations exécutées selon historique', '[ ]'],
        ['5', 'migrate_admin_password.php exécuté si MDP clair', '[ ]'],
        ['6', 'uploads/.htaccess déployé', '[ ]'],
        ['7', 'install/ inaccessible via web', '[ ]'],
        ['8', 'ALLOW_PUBLIC_REGISTER = false', '[ ]'],
        ['9', 'ALLOW_IP_GEOLOOKUP = false', '[ ]'],
        ['10', 'ASSETS_VERSION et ?v= HTML synchronisés', '[ ]'],
        ['11', 'api.php?action=ping OK', '[ ]'],
        ['12', 'php install/run_tests.php OK', '[ ]'],
        ['13', 'php install/check_health.php --strict OK', '[ ]'],
        ['14', 'Sauvegardes BDD + uploads planifiées', '[ ]'],
        ['15', 'Compte admin opérationnel', '[ ]'],
    ]
);

$parts[] = odtH('12. Dépannage courant', 2);
$parts[] = odtTable(
    ['Symptôme', 'Cause probable', 'Action'],
    [
        ['Impossible de se connecter (ancien compte)', 'Politique MDP sur login (corrigé v4)', 'Mettre à jour includes/security.php ; assertLoginPasswordPresent'],
        ['403 CSRF', 'Jeton absent ou session expirée', 'Recharger la page, se reconnecter'],
        ['503 migration MDP', 'Colonne admin_password_plain encore là', 'php install/migrations/migrate_admin_password.php'],
        ['Fichier PDF inaccessible', 'URL directe uploads/', 'Passer par API project_file ; vérifier .htaccess'],
        ['Tests CLI échouent', 'Pas d\'admin actif', 'Créer/activer un compte administrateur'],
        ['Alerte quota disque', 'HOSTING_DISK_QUOTA_MB incorrect', 'Ajuster selon panneau hébergeur'],
        ['Assets obsolètes', 'Cache navigateur', 'Incrémenter ?v= et ASSETS_VERSION'],
    ]
);

$parts[] = odtH('13. Références', 2);
$parts[] = odtLi([
    'README.md — installation et sécurité.',
    'CHANGELOG.md — versions API et changements incompatibles.',
    'Rapport_securite_Etiq.odt — audit sécurité détaillé.',
    'install/run_tests.php — tests automatisés.',
    'install/check_health.php — contrôle de santé.',
]);

$parts[] = odtP('— Fin du plan de déploiement —');

odtWriteFile($output, 'Plan de déploiement — Application Étiq', $parts);

echo 'OK — ' . $output . ' (' . filesize($output) . " octets)\n";
