<?php
declare(strict_types=1);

/**
 * Supprime la colonne admin_password_plain (mots de passe en clair).
 * Exécuter une fois après mise à jour : php install/migrations/migrate_admin_password.php
 */
$appRoot = dirname(__DIR__, 2);
require_once $appRoot . '/config.php';
require_once $appRoot . '/includes/schema_util.php';

header('Content-Type: text/plain; charset=utf-8');

$pdo = getUsersPDO();

if (!dbTableColumnExists($pdo, 'users', 'admin_password_plain')) {
    echo "OK — colonne admin_password_plain déjà absente.\n";
    exit(0);
}

dbExecSchemaChange(
    $pdo,
    'ALTER TABLE users DROP COLUMN admin_password_plain',
    'migrate_drop_admin_password_plain'
);

if (dbTableColumnExists($pdo, 'users', 'admin_password_plain')) {
    fwrite(STDERR, "Échec — la colonne est toujours présente. Vérifiez les droits MySQL.\n");
    exit(1);
}

echo "OK — colonne admin_password_plain supprimée. Les mots de passe ne sont plus stockés en clair.\n";
