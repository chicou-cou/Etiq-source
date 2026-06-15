<?php
declare(strict_types=1);

/**
 * Journal d'audit admin — exécuter une fois.
 * URL bloquée par .htaccess ; en CLI : php install/migrations/migrate_admin_audit.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    runSqlMigrationFile($appRoot . '/install/schemas/schema_admin_audit.sql');
    echo "OK — table admin_audit_log prete.\n";
} catch (Throwable $e) {
    echo 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
