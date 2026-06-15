<?php
declare(strict_types=1);

require_once __DIR__ . '/messaging.php';

function adminFormatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' o';
    }
    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024, 1) . ' Ko';
    }
    if ($bytes < 1024 * 1024 * 1024) {
        return round($bytes / (1024 * 1024), 2) . ' Mo';
    }

    return round($bytes / (1024 * 1024 * 1024), 2) . ' Go';
}

function adminDirectorySize(string $directory): int
{
    if (!is_dir($directory)) {
        return 0;
    }

    $total = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $total += (int)$file->getSize();
        }
    }

    return $total;
}

/** @return array<string, true> */
function adminCollectReferencedUploadPaths(): array
{
    $paths = [];
    $pdo = getPDO();

    $queries = [
        'SELECT file_path FROM project_templates WHERE file_path IS NOT NULL AND file_path != \'\'',
        'SELECT file_path FROM project_fonts WHERE file_path IS NOT NULL AND file_path != \'\'',
        'SELECT file_path FROM project_csv_imports WHERE file_path IS NOT NULL AND file_path != \'\'',
    ];

    foreach ($queries as $sql) {
        $stmt = $pdo->query($sql);
        foreach ($stmt->fetchAll() as $row) {
            $path = str_replace('\\', '/', ltrim((string)$row['file_path'], '/\\'));
            if ($path !== '') {
                $paths[$path] = true;
            }
        }
    }

    return $paths;
}

/** @return list<string> */
function adminShellAllowed(string $function): bool
{
    if (!function_exists($function)) {
        return false;
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));

    return !in_array($function, $disabled, true);
}

function adminDetectHostingRoot(): string
{
    if (defined('HOSTING_ROOT') && HOSTING_ROOT !== '') {
        $configured = realpath((string)HOSTING_ROOT);
        if ($configured !== false && is_dir($configured)) {
            return $configured;
        }
    }

    $home = getenv('HOME') ?: ($_SERVER['HOME'] ?? '');
    if ($home !== '') {
        $resolved = realpath($home);
        if ($resolved !== false && is_dir($resolved)) {
            return $resolved;
        }
    }

    $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
    $normalizedApp = str_replace('\\', '/', $appRoot);
    if (preg_match('#^(.*?/home/[^/]+)#', $normalizedApp, $matches) === 1) {
        $candidate = realpath($matches[1]);
        if ($candidate !== false && is_dir($candidate)) {
            return $candidate;
        }
    }

    return $appRoot;
}

function adminShellDuBytes(string $path): ?int
{
    if (!is_dir($path) || !adminShellAllowed('shell_exec')) {
        return null;
    }

    $escaped = escapeshellarg($path);
    $out = @shell_exec("du -sb {$escaped} 2>/dev/null");
    if (is_string($out) && preg_match('/^(\d+)/', trim($out), $matches) === 1) {
        return (int)$matches[1];
    }

    $out = @shell_exec("du -sk {$escaped} 2>/dev/null");
    if (is_string($out) && preg_match('/^(\d+)/', trim($out), $matches) === 1) {
        return (int)$matches[1] * 1024;
    }

    return null;
}

function adminParseSizeToBytes(string $value, string $unit): ?int
{
    $value = (float)str_replace(',', '.', trim($value));
    if ($value < 0) {
        return null;
    }

    return match (strtoupper($unit)) {
        'T' => (int)round($value * 1024 * 1024 * 1024 * 1024),
        'G' => (int)round($value * 1024 * 1024 * 1024),
        'M' => (int)round($value * 1024 * 1024),
        'K' => (int)round($value * 1024),
        default => (int)round($value),
    };
}

function adminParseQuotaLimitBytes(): ?int
{
    if (!adminShellAllowed('shell_exec')) {
        return null;
    }

    $out = @shell_exec('quota -s 2>/dev/null');
    if (!is_string($out) || trim($out) === '') {
        return null;
    }

    foreach (explode("\n", $out) as $line) {
        $line = trim($line);
        if ($line === '' || stripos($line, 'filesystem') !== false) {
            continue;
        }
        if (preg_match(
            '/(\d+(?:[.,]\d+)?)([KMGT]?)\s+(\d+(?:[.,]\d+)?)([KMGT]?)\s+(\d+(?:[.,]\d+)?)([KMGT]?)/i',
            $line,
            $matches
        ) === 1) {
            $limit = adminParseSizeToBytes($matches[5], $matches[6] !== '' ? $matches[6] : 'K');
            if ($limit !== null && $limit > 0) {
                return $limit;
            }
        }
    }

    return null;
}

function adminConfiguredQuotaBytes(): ?int
{
    if (!defined('HOSTING_DISK_QUOTA_MB') || (int)HOSTING_DISK_QUOTA_MB <= 0) {
        return null;
    }

    return (int)HOSTING_DISK_QUOTA_MB * 1024 * 1024;
}

function adminIsSharedHostingVolume(?int $diskTotalBytes): bool
{
    return $diskTotalBytes !== null && $diskTotalBytes > 400 * 1024 * 1024 * 1024;
}

/** @return array<string, mixed> */
function adminHostingDiskStats(): array
{
    $root = adminDetectHostingRoot();
    $usedBytes = adminShellDuBytes($root);
    if ($usedBytes === null) {
        $usedBytes = adminDirectorySize($root);
    }

    $diskTotal = function_exists('disk_total_space') ? @disk_total_space($root) : false;
    $diskFree = function_exists('disk_free_space') ? @disk_free_space($root) : false;
    $diskTotalBytes = $diskTotal !== false ? (int)$diskTotal : null;
    $diskFreeBytes = $diskFree !== false ? (int)$diskFree : null;

    $quotaBytes = adminConfiguredQuotaBytes();
    $quotaSource = $quotaBytes !== null ? 'config' : null;
    if ($quotaBytes === null) {
        $quotaBytes = adminParseQuotaLimitBytes();
        if ($quotaBytes !== null) {
            $quotaSource = 'quota';
        }
    }

    if ($quotaBytes !== null) {
        $freeBytes = max(0, $quotaBytes - $usedBytes);

        return [
            'mode' => 'account',
            'hosting_root' => $root,
            'used_bytes' => $usedBytes,
            'used_label' => adminFormatBytes($usedBytes),
            'total_bytes' => $quotaBytes,
            'total_label' => adminFormatBytes($quotaBytes),
            'free_bytes' => $freeBytes,
            'free_label' => adminFormatBytes($freeBytes),
            'quota_source' => $quotaSource,
            'setup_hint' => null,
        ];
    }

    if (!adminIsSharedHostingVolume($diskTotalBytes)) {
        if ($diskTotalBytes !== null && $diskFreeBytes !== null) {
            $serverUsed = max(0, $diskTotalBytes - $diskFreeBytes);

            return [
                'mode' => 'server',
                'hosting_root' => $root,
                'used_bytes' => $serverUsed,
                'used_label' => adminFormatBytes($serverUsed),
                'total_bytes' => $diskTotalBytes,
                'total_label' => adminFormatBytes($diskTotalBytes),
                'free_bytes' => $diskFreeBytes,
                'free_label' => adminFormatBytes($diskFreeBytes),
                'quota_source' => 'disk',
                'setup_hint' => null,
            ];
        }
    }

    return [
        'mode' => 'partial',
        'hosting_root' => $root,
        'used_bytes' => $usedBytes,
        'used_label' => adminFormatBytes($usedBytes),
        'total_bytes' => null,
        'total_label' => null,
        'free_bytes' => null,
        'free_label' => null,
        'quota_source' => null,
        'setup_hint' => 'Définissez HOSTING_DISK_QUOTA_MB dans config.php avec le quota de votre compte (Alwaysdata : panneau > Espace disque).',
    ];
}

function adminScanUploadFiles(string $baseDir): array
{
    $files = [];
    if (!is_dir($baseDir)) {
        return $files;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
    );
    $root = rtrim(str_replace('\\', '/', realpath($baseDir) ?: $baseDir), '/');
    $uploadRoot = rtrim(str_replace('\\', '/', realpath(UPLOAD_ROOT) ?: UPLOAD_ROOT), '/');

    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $abs = str_replace('\\', '/', $file->getPathname());
        $relative = ltrim(substr($abs, strlen($uploadRoot)), '/');
        if ($relative !== '') {
            $files[] = $relative;
        }
    }

    return $files;
}

function adminStorageSummary(): array
{
    $uploadRoot = UPLOAD_ROOT;
    $exists = is_dir($uploadRoot);
    $writable = $exists ? is_writable($uploadRoot) : is_writable(dirname($uploadRoot));

    $totalBytes = $exists ? adminDirectorySize($uploadRoot) : 0;
    $referenced = adminCollectReferencedUploadPaths();
    $onDisk = $exists ? adminScanUploadFiles($uploadRoot) : [];

    $orphanFiles = [];
    $orphanBytes = 0;
    foreach ($onDisk as $relative) {
        if (!isset($referenced[$relative])) {
            $full = $uploadRoot . '/' . $relative;
            $size = is_file($full) ? (int)filesize($full) : 0;
            $orphanFiles[] = ['path' => $relative, 'size' => $size];
            $orphanBytes += $size;
        }
    }

    $pdo = getPDO();
    $projectRows = $pdo->query(
        'SELECT id, name FROM projects WHERE archived_at IS NULL ORDER BY updated_at DESC'
    )->fetchAll();

    $hosting = adminHostingDiskStats();

    return [
        'upload_root' => $uploadRoot,
        'exists' => $exists,
        'writable' => $writable,
        'total_bytes' => $totalBytes,
        'total_label' => adminFormatBytes($totalBytes),
        'file_count' => count($onDisk),
        'referenced_count' => count($referenced),
        'orphan_count' => count($orphanFiles),
        'orphan_bytes' => $orphanBytes,
        'orphan_label' => adminFormatBytes($orphanBytes),
        'hosting' => $hosting,
        'project_count' => count($projectRows),
        'ownerless_project_count' => adminCountOwnerlessProjects(),
    ];
}

function adminOwnerlessProjectsSql(): string
{
    return 'archived_at IS NULL AND (owner_user_id IS NULL OR owner_user_id = 0)';
}

function adminCountOwnerlessProjects(): int
{
    return (int)getPDO()->query(
        'SELECT COUNT(*) FROM projects WHERE ' . adminOwnerlessProjectsSql()
    )->fetchColumn();
}

/** @return list<int> */
function adminListOwnerlessProjectIds(): array
{
    $stmt = getPDO()->query(
        'SELECT id FROM projects WHERE ' . adminOwnerlessProjectsSql() . ' ORDER BY id ASC'
    );

    return array_map(static fn (array $row): int => (int)$row['id'], $stmt->fetchAll());
}

/** @return array{deleted_count: int, project_ids: list<int>} */
function adminCleanupOwnerlessProjects(): array
{
    $ids = adminListOwnerlessProjectIds();
    if ($ids === []) {
        return ['deleted_count' => 0, 'project_ids' => []];
    }

    foreach ($ids as $id) {
        adminDeleteProject($id);
    }

    return ['deleted_count' => count($ids), 'project_ids' => $ids];
}

/** @return list<array<string, mixed>> */
function adminStorageByProject(): array
{
    $pdo = getPDO();
    $projects = $pdo->query(
        'SELECT id, name, owner_user_id, updated_at FROM projects WHERE archived_at IS NULL ORDER BY updated_at DESC'
    )->fetchAll();

    $ownerIds = [];
    foreach ($projects as $p) {
        if ($p['owner_user_id'] !== null) {
            $ownerIds[] = (int)$p['owner_user_id'];
        }
    }
    $names = fetchUsernamesByIds($ownerIds);

    $result = [];
    foreach ($projects as $p) {
        $pid = (int)$p['id'];
        $dir = UPLOAD_ROOT . '/projects/' . $pid;
        $diskBytes = adminDirectorySize($dir);

        $tplStmt = $pdo->prepare('SELECT COUNT(*) AS c, COALESCE(SUM(file_size), 0) AS s FROM project_templates WHERE project_id = :pid');
        $tplStmt->execute(['pid' => $pid]);
        $tpl = $tplStmt->fetch();

        $fontStmt = $pdo->prepare('SELECT COUNT(*) AS c, COALESCE(SUM(file_size), 0) AS s FROM project_fonts WHERE project_id = :pid');
        $fontStmt->execute(['pid' => $pid]);
        $font = $fontStmt->fetch();

        $csvStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM project_csv_imports WHERE project_id = :pid');
        $csvStmt->execute(['pid' => $pid]);
        $csvCount = (int)$csvStmt->fetchColumn();

        $ownerId = function_exists('normalizeProjectOwnerId')
            ? normalizeProjectOwnerId($p['owner_user_id'])
            : ($p['owner_user_id'] !== null && (int)$p['owner_user_id'] > 0 ? (int)$p['owner_user_id'] : null);
        $result[] = [
            'project_id' => $pid,
            'project_name' => (string)$p['name'],
            'owner_user_id' => $ownerId,
            'ownerless' => $ownerId === null,
            'owner_username' => $ownerId !== null ? ($names[$ownerId]['username'] ?? '?') : null,
            'disk_bytes' => $diskBytes,
            'disk_label' => adminFormatBytes($diskBytes),
            'template_count' => (int)$tpl['c'],
            'font_count' => (int)$font['c'],
            'csv_count' => $csvCount,
            'updated_at' => $p['updated_at'],
        ];
    }

    usort($result, static fn (array $a, array $b): int => $b['disk_bytes'] <=> $a['disk_bytes']);

    return $result;
}

/** @return array{deleted_count: int, freed_bytes: int} */
function adminCleanupOrphanUploads(): array
{
    $referenced = adminCollectReferencedUploadPaths();
    $onDisk = adminScanUploadFiles(UPLOAD_ROOT);
    $deleted = 0;
    $freed = 0;

    foreach ($onDisk as $relative) {
        if (isset($referenced[$relative])) {
            continue;
        }
        $full = UPLOAD_ROOT . '/' . $relative;
        if (!is_file($full)) {
            continue;
        }
        $size = (int)filesize($full);
        if (@unlink($full)) {
            $deleted++;
            $freed += $size;
        }
    }

    adminPruneEmptyUploadDirs(UPLOAD_ROOT . '/projects');

    return ['deleted_count' => $deleted, 'freed_bytes' => $freed, 'freed_label' => adminFormatBytes($freed)];
}

function adminPruneEmptyUploadDirs(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    foreach (scandir($directory) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $directory . '/' . $item;
        if (is_dir($path)) {
            adminPruneEmptyUploadDirs($path);
            if (@scandir($path) === ['.', '..']) {
                @rmdir($path);
            }
        }
    }
}

function templateChatAdminAvailable(): bool
{
    try {
        getPDO()->query('SELECT 1 FROM template_chat_messages LIMIT 1');

        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function adminMessagesSummary(): array
{
    $legacy = adminListConversations();
    $template = [
        'enabled' => templateChatAdminAvailable(),
        'thread_count' => 0,
        'message_count' => 0,
        'deleted_count' => 0,
    ];

    if ($template['enabled']) {
        $pdo = getPDO();
        $template['message_count'] = (int)$pdo->query(
            'SELECT COUNT(*) FROM template_chat_messages WHERE deleted_at IS NULL'
        )->fetchColumn();
        $template['deleted_count'] = (int)$pdo->query(
            'SELECT COUNT(*) FROM template_chat_messages WHERE deleted_at IS NOT NULL'
        )->fetchColumn();
        $template['thread_count'] = (int)$pdo->query(
            'SELECT COUNT(*) FROM (
                SELECT 1 FROM template_chat_messages
                WHERE deleted_at IS NULL
                GROUP BY project_id, template_id
             ) t'
        )->fetchColumn();
    }

    return [
        'template_chat' => $template,
        'legacy_chat' => [
            'enabled' => $legacy['enabled'],
            'conversation_count' => count($legacy['conversations'] ?? []),
            'contacts_count' => $legacy['contacts_count'] ?? 0,
            'pending_contact_requests' => $legacy['pending_contact_requests'] ?? 0,
        ],
    ];
}

/** @return list<array<string, mixed>> */
function adminListTemplateChatThreads(int $limit = 150): array
{
    if (!templateChatAdminAvailable()) {
        return [];
    }

    $limit = max(1, min(300, $limit));
    $stmt = getPDO()->query(
        'SELECT m.project_id, m.template_id,
                COUNT(*) AS message_count,
                SUM(CASE WHEN m.deleted_at IS NULL THEN 1 ELSE 0 END) AS active_count,
                MAX(m.created_at) AS last_at,
                (SELECT body FROM template_chat_messages m2
                 WHERE m2.project_id = m.project_id AND m2.template_id = m.template_id
                   AND m2.deleted_at IS NULL
                 ORDER BY m2.id DESC LIMIT 1) AS last_body,
                p.name AS project_name,
                t.name AS template_name
         FROM template_chat_messages m
         JOIN projects p ON p.id = m.project_id
         JOIN project_templates t ON t.id = m.template_id AND t.project_id = m.project_id
         GROUP BY m.project_id, m.template_id, p.name, t.name
         ORDER BY last_at DESC
         LIMIT ' . $limit
    );
    $rows = $stmt->fetchAll();

    return array_map(static function (array $row): array {
        $body = (string)($row['last_body'] ?? '');
        if (mb_strlen($body) > 80) {
            $body = mb_substr($body, 0, 77) . '…';
        }

        return [
            'project_id' => (int)$row['project_id'],
            'template_id' => (int)$row['template_id'],
            'project_name' => (string)$row['project_name'],
            'template_name' => (string)$row['template_name'],
            'message_count' => (int)$row['message_count'],
            'active_count' => (int)$row['active_count'],
            'last_body' => $body,
            'last_at' => $row['last_at'],
        ];
    }, $rows);
}

/** @return array<string, mixed> */
function adminGetTemplateChatMessages(int $projectId, int $templateId, int $limit = 150): array
{
    if (!templateChatAdminAvailable()) {
        fail('Discussion par modele non active.', 503);
    }

    $limit = max(20, min(300, $limit));
    $pdo = getPDO();

    $scope = $pdo->prepare(
        'SELECT p.name AS project_name, t.name AS template_name
         FROM projects p
         JOIN project_templates t ON t.project_id = p.id AND t.id = :tid
         WHERE p.id = :pid LIMIT 1'
    );
    $scope->execute(['pid' => $projectId, 'tid' => $templateId]);
    $meta = $scope->fetch();
    if (!$meta) {
        fail('Fil introuvable.', 404);
    }

    $stmt = $pdo->prepare(
        'SELECT id, sender_id, body, created_at, deleted_at
         FROM template_chat_messages
         WHERE project_id = :pid AND template_id = :tid
         ORDER BY id ASC
         LIMIT ' . $limit
    );
    $stmt->execute(['pid' => $projectId, 'tid' => $templateId]);
    $rows = $stmt->fetchAll();

    $senderIds = array_map(static fn (array $r): int => (int)$r['sender_id'], $rows);
    $names = fetchUsernamesByIds($senderIds);

    return [
        'thread' => [
            'project_id' => $projectId,
            'template_id' => $templateId,
            'project_name' => (string)$meta['project_name'],
            'template_name' => (string)$meta['template_name'],
        ],
        'messages' => array_map(static function (array $row) use ($names): array {
            $sid = (int)$row['sender_id'];

            return [
                'id' => (int)$row['id'],
                'sender_id' => $sid,
                'sender_username' => $names[$sid]['username'] ?? '?',
                'body' => (string)$row['body'],
                'created_at' => $row['created_at'],
                'deleted_at' => $row['deleted_at'],
                'user_deleted' => $row['deleted_at'] !== null,
            ];
        }, $rows),
    ];
}

function adminPurgeTemplateChatThread(int $projectId, int $templateId): int
{
    if (!templateChatAdminAvailable()) {
        fail('Discussion par modele non active.', 503);
    }

    $stmt = getPDO()->prepare(
        'DELETE FROM template_chat_messages WHERE project_id = :pid AND template_id = :tid'
    );
    $stmt->execute(['pid' => $projectId, 'tid' => $templateId]);

    return $stmt->rowCount();
}

function adminPurgeLegacyConversation(int $conversationId): void
{
    if (!messagingAvailable()) {
        fail('Messagerie legacy non active.', 503);
    }

    $pdo = getPDO();
    $check = $pdo->prepare('SELECT id FROM chat_conversations WHERE id = :id LIMIT 1');
    $check->execute(['id' => $conversationId]);
    if (!$check->fetchColumn()) {
        fail('Conversation introuvable.', 404);
    }

    $pdo->prepare('DELETE FROM chat_messages WHERE conversation_id = :id')->execute(['id' => $conversationId]);
    try {
        $pdo->prepare('DELETE FROM chat_conversation_hidden WHERE conversation_id = :id')->execute(['id' => $conversationId]);
    } catch (Throwable $e) {
    }
    $pdo->prepare('DELETE FROM chat_conversations WHERE id = :id')->execute(['id' => $conversationId]);
}

function adminMaintenanceOverview(): array
{
    return [
        'storage' => adminStorageSummary(),
        'messages' => adminMessagesSummary(),
        'inactive' => adminInactiveUsersSummary(90),
    ];
}

function adminDashboardStats(): array
{
    require_once __DIR__ . '/admin_audit.php';
    require_once __DIR__ . '/site_health.php';
    $pdo = getPDO();
    $projects = (int)$pdo->query(
        'SELECT COUNT(*) FROM projects WHERE archived_at IS NULL'
    )->fetchColumn();

    $usersPdo = getUsersPDO();
    $users = (int)$usersPdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $activeUsers = (int)$usersPdo->query(
        'SELECT COUNT(*) FROM users WHERE is_active = 1'
    )->fetchColumn();

    $overview = adminMaintenanceOverview();
    $audit = [
        'available' => adminAuditAvailable(),
        'total' => 0,
        'recent_24h' => 0,
    ];
    if ($audit['available']) {
        $audit['total'] = (int)$pdo->query('SELECT COUNT(*) FROM admin_audit_log')->fetchColumn();
        $audit['recent_24h'] = (int)$pdo->query(
            'SELECT COUNT(*) FROM admin_audit_log
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)'
        )->fetchColumn();
    }

    return [
        'projects' => $projects,
        'ownerless_projects' => adminCountOwnerlessProjects(),
        'users' => $users,
        'active_users' => $activeUsers,
        'inactive_accounts' => (int)($overview['inactive']['total'] ?? 0),
        'storage_label' => $overview['storage']['total_label'] ?? null,
        'audit' => $audit,
        'health' => adminSiteHealth(),
    ];
}

function adminCsvEscapeField(string $value): string
{
    if (str_contains($value, ';') || str_contains($value, '"') || str_contains($value, "\n") || str_contains($value, "\r")) {
        return '"' . str_replace('"', '""', $value) . '"';
    }

    return $value;
}

/** @return array{filename: string, csv: string, count: int} */
function adminExportUsersPayload(): array
{
    $stmt = getUsersPDO()->query(
        'SELECT username, display_name, is_active, is_admin, created_at, last_login_at
         FROM users
         ORDER BY username ASC'
    );
    $lines = ['pseudo;nom_affiche;actif;admin;creé_le;derniere_connexion'];
    foreach ($stmt->fetchAll() as $row) {
        $lines[] = implode(';', [
            adminCsvEscapeField((string)$row['username']),
            adminCsvEscapeField((string)($row['display_name'] ?? '')),
            !empty($row['is_active']) ? '1' : '0',
            !empty($row['is_admin']) ? '1' : '0',
            adminCsvEscapeField((string)($row['created_at'] ?? '')),
            adminCsvEscapeField((string)($row['last_login_at'] ?? '')),
        ]);
    }

    return [
        'filename' => 'utilisateurs-' . date('Y-m-d') . '.csv',
        'csv' => implode("\n", $lines) . "\n",
        'count' => max(0, count($lines) - 1),
    ];
}

function adminInactiveUsersSummary(int $days = 90): array
{
    $days = max(1, min(3650, $days));
    $list = adminListInactiveUsers($days, 'all');

    return [
        'days' => $days,
        'total' => count($list),
        'disabled' => count(array_filter($list, static fn (array $u): bool => $u['reason'] === 'disabled')),
        'never_logged' => count(array_filter($list, static fn (array $u): bool => $u['reason'] === 'never_logged')),
        'inactive_days' => count(array_filter($list, static fn (array $u): bool => $u['reason'] === 'inactive_days')),
    ];
}

/** @return list<array<string, mixed>> */
function adminListInactiveUsers(int $days = 90, string $mode = 'all'): array
{
    $days = max(1, min(3650, $days));
    $tracking = userTrackingAvailable();

    $sql = $tracking
        ? 'SELECT id, username, display_name, is_active, is_admin, created_at, last_login_at,
                  last_login_device, last_login_country, last_login_city,
                  (SELECT COUNT(*) FROM user_sessions s
                   WHERE s.user_id = users.id AND s.expires_at > CURRENT_TIMESTAMP) AS active_session_count
           FROM users
           ORDER BY username ASC'
        : 'SELECT id, username, display_name, is_active, is_admin, created_at, last_login_at
           FROM users
           ORDER BY username ASC';

    $stmt = getUsersPDO()->query($sql);
    $rows = $stmt->fetchAll();
    $counts = projectCountByOwner();
    $cutoff = (new DateTimeImmutable())->modify('-' . $days . ' days')->format('Y-m-d H:i:s');

    $result = [];
    foreach ($rows as $row) {
        $payload = adminUserRowToPayload($row, $counts, $tracking);
        if ($payload['is_admin']) {
            continue;
        }

        $reason = null;
        if (!$payload['is_active']) {
            $reason = 'disabled';
        } elseif (empty($row['last_login_at'])) {
            if ((string)$row['created_at'] < $cutoff) {
                $reason = 'never_logged';
            }
        } elseif ((string)$row['last_login_at'] < $cutoff) {
            $reason = 'inactive_days';
        }

        if ($reason === null) {
            continue;
        }

        if ($mode !== 'all' && $mode !== $reason) {
            continue;
        }

        $payload['inactive_reason'] = $reason;
        $payload['inactive_label'] = $reason === 'disabled'
            ? 'Compte désactivé'
            : ($reason === 'never_logged' ? 'Jamais connecté' : 'Inactif depuis ' . $days . ' j');
        $result[] = $payload;
    }

    return $result;
}

/** @param list<int> $userIds */
function adminBulkDeactivateUsers(array $userIds): int
{
    $currentId = getCurrentUserId();
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        fail('Aucun utilisateur selectionne.', 422);
    }

    $updated = 0;
    $stmt = getUsersPDO()->prepare(
        'UPDATE users SET is_active = 0 WHERE id = :id AND is_admin = 0 AND id != :me'
    );
    foreach ($ids as $id) {
        if ($id === $currentId) {
            continue;
        }
        $stmt->execute(['id' => $id, 'me' => $currentId]);
        $updated += $stmt->rowCount();
    }

    return $updated;
}

/** @param list<int> $userIds */
function adminBulkDeleteInactiveUsers(array $userIds, bool $deleteProjects): int
{
    $currentId = getCurrentUserId();
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        fail('Aucun utilisateur selectionne.', 422);
    }

    $deleted = 0;
    foreach ($ids as $id) {
        if ($id === $currentId) {
            continue;
        }
        $check = getUsersPDO()->prepare(
            'SELECT is_active, is_admin FROM users WHERE id = :id LIMIT 1'
        );
        $check->execute(['id' => $id]);
        $row = $check->fetch();
        if (!$row || (int)$row['is_admin'] === 1 || (int)$row['is_active'] === 1) {
            continue;
        }
        adminDeleteUser($id, $deleteProjects);
        $deleted++;
    }

    return $deleted;
}
