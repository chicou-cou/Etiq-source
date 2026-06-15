<?php
declare(strict_types=1);

const TEMPLATE_CHAT_MESSAGE_MAX_LEN = 2000;

function templateChatAvailable(bool $recheck = false): bool
{
    static $cache = null;
    if ($recheck) {
        $cache = null;
    }
    if ($cache === null) {
        try {
            getPDO()->query('SELECT 1 FROM template_chat_messages LIMIT 1');
            $cache = true;
        } catch (Throwable $e) {
            $cache = false;
        }
    }

    return $cache;
}

function tryInstallTemplateChatTables(): bool
{
    if (templateChatAvailable()) {
        return true;
    }

    $sqlFile = INSTALL_SCHEMAS_DIR . '/schema_template_chat.sql';
    if (!is_file($sqlFile)) {
        return false;
    }

    try {
        runSqlMigrationFile($sqlFile);
    } catch (Throwable $e) {
        error_log('tryInstallTemplateChatTables: ' . $e->getMessage());

        return false;
    }

    templateChatAvailable(true);

    return templateChatAvailable();
}

function countProjectMembersForChat(int $projectId): int
{
    assertProjectExists($projectId);
    $project = getProjectBrief($projectId);
    $count = $project['owner_user_id'] !== null ? 1 : 0;

    if (!projectSharingAvailable()) {
        return $count;
    }

    ensureProjectRolesSchema();
    $stmt = getPDO()->prepare(
        'SELECT COUNT(*) FROM project_members WHERE project_id = :pid'
    );
    $stmt->execute(['pid' => $projectId]);

    return $count + (int)$stmt->fetchColumn();
}

function templateChatEnabledForProject(int $projectId): bool
{
    if (!projectSharingAvailable()) {
        return false;
    }

    return countProjectMembersForChat($projectId) >= 2;
}

function assertTemplateInProject(int $projectId, int $templateId): void
{
    $stmt = getPDO()->prepare(
        'SELECT id FROM project_templates WHERE project_id = :pid AND id = :tid LIMIT 1'
    );
    $stmt->execute(['pid' => $projectId, 'tid' => $templateId]);
    if (!$stmt->fetchColumn()) {
        fail('Modele introuvable dans ce projet.', 404);
    }
}

function assertTemplateChatAccess(int $projectId, int $templateId): void
{
    requireUserAuth();
    assertProjectExists($projectId);
    if (!userCanAccessProject($projectId)) {
        fail('Acces refuse a ce projet.', 403);
    }
    if (!templateChatEnabledForProject($projectId)) {
        fail('La discussion est disponible lorsque le projet compte au moins deux membres.', 403);
    }
    assertTemplateInProject($projectId, $templateId);
    if (!templateChatAvailable() && !tryInstallTemplateChatTables()) {
        fail('Discussion par modele non active (migration SQL requise).', 503);
    }
}

/** @return list<array<string, mixed>> */
function listTemplateChatMessages(int $projectId, int $templateId, int $limit = 100): array
{
    assertTemplateChatAccess($projectId, $templateId);
    $me = getCurrentUserId();
    $limit = max(1, min(200, $limit));

    $stmt = getPDO()->prepare(
        'SELECT id, sender_id, body, created_at
         FROM template_chat_messages
         WHERE project_id = :pid AND template_id = :tid AND deleted_at IS NULL
         ORDER BY id ASC
         LIMIT ' . $limit
    );
    $stmt->execute(['pid' => $projectId, 'tid' => $templateId]);
    $rows = $stmt->fetchAll();

    $senderIds = [];
    foreach ($rows as $row) {
        $senderIds[] = (int)$row['sender_id'];
    }
    $names = fetchUsernamesByIds($senderIds);

    $messages = [];
    foreach ($rows as $row) {
        $senderId = (int)$row['sender_id'];
        $messages[] = [
            'id' => (int)$row['id'],
            'sender_id' => $senderId,
            'sender_username' => $names[$senderId]['username'] ?? '?',
            'body' => (string)$row['body'],
            'created_at' => (string)$row['created_at'],
            'mine' => $senderId === $me,
        ];
    }

    return $messages;
}

/** @return array<string, mixed> */
function sendTemplateChatMessage(int $projectId, int $templateId, string $body): array
{
    assertTemplateChatAccess($projectId, $templateId);
    $body = trim($body);
    if ($body === '') {
        fail('Message vide.', 422);
    }
    if (mb_strlen($body) > TEMPLATE_CHAT_MESSAGE_MAX_LEN) {
        fail('Message trop long.', 422);
    }

    $me = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'INSERT INTO template_chat_messages (project_id, template_id, sender_id, body)
         VALUES (:pid, :tid, :sid, :body)'
    );
    $stmt->execute([
        'pid' => $projectId,
        'tid' => $templateId,
        'sid' => $me,
        'body' => $body,
    ]);

    $id = (int)getPDO()->lastInsertId();
    $payload = getUsersPDO()->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
    $payload->execute(['id' => $me]);
    $username = (string)($payload->fetchColumn() ?: '?');

    return [
        'message' => [
            'id' => $id,
            'sender_id' => $me,
            'sender_username' => $username,
            'body' => $body,
            'created_at' => date('Y-m-d H:i:s'),
            'mine' => true,
        ],
    ];
}

function deleteTemplateChatMessage(int $projectId, int $templateId, int $messageId): void
{
    assertTemplateChatAccess($projectId, $templateId);
    $me = getCurrentUserId();

    $stmt = getPDO()->prepare(
        'SELECT id, sender_id FROM template_chat_messages
         WHERE id = :id AND project_id = :pid AND template_id = :tid AND deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute(['id' => $messageId, 'pid' => $projectId, 'tid' => $templateId]);
    $row = $stmt->fetch();

    if (!$row) {
        fail('Message introuvable.', 404);
    }
    if ((int)$row['sender_id'] !== $me && !isCurrentUserAdmin()) {
        fail('Vous ne pouvez supprimer que vos propres messages.', 403);
    }

    $del = getPDO()->prepare(
        'UPDATE template_chat_messages SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id'
    );
    $del->execute(['id' => $messageId]);
}

/**
 * @param array<int, int> $templateIdMap ancien id modèle → nouvel id modèle
 */
function duplicateProjectTemplateChats(int $sourceProjectId, int $destProjectId, array $templateIdMap): int
{
    if (!templateChatAvailable() || $templateIdMap === []) {
        return 0;
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'SELECT template_id, sender_id, body, created_at, deleted_at
         FROM template_chat_messages
         WHERE project_id = :pid
         ORDER BY id ASC'
    );
    $stmt->execute(['pid' => $sourceProjectId]);

    $ins = $pdo->prepare(
        'INSERT INTO template_chat_messages
            (project_id, template_id, sender_id, body, created_at, deleted_at)
         VALUES
            (:pid, :tid, :sid, :body, :created_at, :deleted_at)'
    );

    $copied = 0;
    foreach ($stmt->fetchAll() as $row) {
        $oldTemplateId = (int)$row['template_id'];
        if (!isset($templateIdMap[$oldTemplateId])) {
            continue;
        }
        $ins->execute([
            'pid' => $destProjectId,
            'tid' => $templateIdMap[$oldTemplateId],
            'sid' => (int)$row['sender_id'],
            'body' => (string)$row['body'],
            'created_at' => $row['created_at'],
            'deleted_at' => $row['deleted_at'],
        ]);
        $copied++;
    }

    return $copied;
}
