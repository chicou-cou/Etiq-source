<?php
declare(strict_types=1);

function dbTableColumnExists(PDO $pdo, string $table, string $column): bool
{
    try {
        $pdo->query("SELECT `{$column}` FROM `{$table}` LIMIT 1");

        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function dbExecSchemaChange(PDO $pdo, string $sql, string $logContext): void
{
    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        if (stripos($e->getMessage(), 'Duplicate') !== false) {
            return;
        }
        error_log($logContext . ': ' . $e->getMessage());
    }
}

function runSqlMigrationFile(string $path): void
{
    if (!is_file($path)) {
        throw new RuntimeException('Fichier SQL introuvable : ' . $path);
    }

    $pdo = getPDO();
    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Lecture SQL impossible : ' . $path);
    }

    $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: []));
    foreach ($statements as $statement) {
        if ($statement === '' || str_starts_with($statement, '--') || str_starts_with(strtoupper($statement), 'SET ')) {
            continue;
        }
        try {
            $pdo->exec($statement);
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate') !== false) {
                continue;
            }
            throw $e;
        }
    }
}
