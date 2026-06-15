<?php
declare(strict_types=1);

/**
 * Migration partage de projets — exécuter une fois.
 * URL : https://votre-domaine/install/migrations/migrate_project_sharing.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_project_sharing.sql');
    echo "OK — tables project_members et project_invitations pretes.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
