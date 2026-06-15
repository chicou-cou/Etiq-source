<?php
declare(strict_types=1);

/**
 * Migration rôles editor/viewer — exécuter une fois.
 * URL : https://votre-domaine/install/migrations/migrate_project_roles.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_project_roles.sql');
    echo "OK — colonnes role pretes.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
