<?php
declare(strict_types=1);

function adminAuditAvailable(bool $recheck = false): bool
{
    static $cache = null;
    if ($recheck) {
        $cache = null;
    }
    if ($cache === null) {
        try {
            getPDO()->query('SELECT 1 FROM admin_audit_log LIMIT 1');
            $cache = true;
        } catch (Throwable $e) {
            $cache = false;
        }
    }

    return $cache;
}

function tryInstallAdminAuditTable(): bool
{
    if (adminAuditAvailable()) {
        return true;
    }

    $sqlFile = INSTALL_SCHEMAS_DIR . '/schema_admin_audit.sql';
    if (!is_file($sqlFile)) {
        return false;
    }

    try {
        runSqlMigrationFile($sqlFile);
    } catch (Throwable $e) {
        error_log('tryInstallAdminAuditTable: ' . $e->getMessage());

        return false;
    }

    adminAuditAvailable(true);

    return adminAuditAvailable();
}

function adminAuditLog(
    string $action,
    ?string $targetType = null,
    ?int $targetId = null,
    array $details = []
): void {
    if (!adminAuditAvailable() && !tryInstallAdminAuditTable()) {
        return;
    }

    try {
        $detailsJson = $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE);
        if ($detailsJson !== null && strlen($detailsJson) > 65535) {
            $detailsJson = substr($detailsJson, 0, 65535);
        }

        getPDO()->prepare(
            'INSERT INTO admin_audit_log
                (admin_user_id, action, target_type, target_id, details_json, ip_address)
             VALUES
                (:admin_user_id, :action, :target_type, :target_id, :details_json, :ip_address)'
        )->execute([
            'admin_user_id' => getCurrentUserId(),
            'action' => substr($action, 0, 80),
            'target_type' => $targetType !== null ? substr($targetType, 0, 40) : null,
            'target_id' => $targetId,
            'details_json' => $detailsJson,
            'ip_address' => function_exists('authClientIp') ? authClientIp() : null,
        ]);
    } catch (Throwable $e) {
        error_log('adminAuditLog: ' . $e->getMessage());
    }
}

/** @return array{available: bool, entries: list<array<string, mixed>>} */
function listAdminAuditLog(int $limit = 100): array
{
    if (!adminAuditAvailable() && !tryInstallAdminAuditTable()) {
        return ['available' => false, 'entries' => []];
    }

    $limit = max(1, min(500, $limit));
    $stmt = getPDO()->query(
        'SELECT id, admin_user_id, action, target_type, target_id, details_json, ip_address, created_at
         FROM admin_audit_log
         ORDER BY id DESC
         LIMIT ' . $limit
    );
    $rows = $stmt->fetchAll();
    $adminIds = array_values(array_unique(array_map(
        static fn (array $row): int => (int)$row['admin_user_id'],
        $rows
    )));
    $names = fetchUsernamesByIds($adminIds);

    $entries = [];
    foreach ($rows as $row) {
        $details = null;
        if (!empty($row['details_json'])) {
            $decoded = json_decode((string)$row['details_json'], true);
            $details = is_array($decoded) ? $decoded : (string)$row['details_json'];
        }
        $adminId = (int)$row['admin_user_id'];
        $entries[] = [
            'id' => (int)$row['id'],
            'admin_user_id' => $adminId,
            'admin_username' => $names[$adminId]['username'] ?? '?',
            'action' => (string)$row['action'],
            'target_type' => $row['target_type'] !== null ? (string)$row['target_type'] : null,
            'target_id' => $row['target_id'] !== null ? (int)$row['target_id'] : null,
            'details' => $details,
            'ip_address' => $row['ip_address'] !== null ? (string)$row['ip_address'] : null,
            'created_at' => (string)$row['created_at'],
        ];
    }

    return ['available' => true, 'entries' => $entries];
}
