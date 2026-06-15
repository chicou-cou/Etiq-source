<?php
declare(strict_types=1);

require_once __DIR__ . '/messaging.php';

function adminListProjectGroups(): array
{
    if (!function_exists('projectSharingAvailable') || !projectSharingAvailable()) {
        return [
            'enabled' => false,
            'message' => 'Partage de projets non active (tables project_members / project_invitations).',
            'groups' => [],
            'invitations_summary' => [],
        ];
    }

    $pdo = getPDO();
    $projectsStmt = $pdo->query(
        'SELECT id, name, owner_user_id, created_at, updated_at
         FROM projects
         WHERE archived_at IS NULL
         ORDER BY updated_at DESC, id DESC'
    );
    $projects = $projectsStmt->fetchAll();

    ensureProjectRolesSchema();
    $membersStmt = $pdo->query(
        'SELECT project_id, user_id, role, joined_at
         FROM project_members
         ORDER BY joined_at ASC'
    );
    $membersByProject = [];
    foreach ($membersStmt->fetchAll() as $row) {
        $pid = (int)$row['project_id'];
        $membersByProject[$pid][] = $row;
    }

    $invStmt = $pdo->query(
        'SELECT id, project_id, inviter_user_id, invitee_user_id, status, created_at, responded_at
         FROM project_invitations
         ORDER BY created_at DESC
         LIMIT 300'
    );
    $invitations = $invStmt->fetchAll();
    $invByProject = [];
    $invSummary = ['pending' => 0, 'accepted' => 0, 'declined' => 0];
    foreach ($invitations as $row) {
        $status = (string)$row['status'];
        if (isset($invSummary[$status])) {
            $invSummary[$status]++;
        }
        $pid = (int)$row['project_id'];
        $invByProject[$pid][] = $row;
    }

    $userIds = [];
    foreach ($projects as $p) {
        if ($p['owner_user_id'] !== null) {
            $userIds[] = (int)$p['owner_user_id'];
        }
    }
    foreach ($membersByProject as $rows) {
        foreach ($rows as $row) {
            $userIds[] = (int)$row['user_id'];
        }
    }
    foreach ($invitations as $row) {
        $userIds[] = (int)$row['inviter_user_id'];
        $userIds[] = (int)$row['invitee_user_id'];
    }
    $names = fetchUsernamesByIds($userIds);

    $groups = [];
    foreach ($projects as $p) {
        $pid = (int)$p['id'];
        $ownerId = $p['owner_user_id'] !== null ? (int)$p['owner_user_id'] : null;
        $memberRows = $membersByProject[$pid] ?? [];
        $invRows = $invByProject[$pid] ?? [];

        $members = [];
        if ($ownerId !== null) {
            $members[] = [
                'user_id' => $ownerId,
                'username' => $names[$ownerId]['username'] ?? '?',
                'role' => 'owner',
                'joined_at' => null,
                'is_owner' => true,
            ];
        }

        foreach ($memberRows as $row) {
            $uid = (int)$row['user_id'];
            if ($ownerId !== null && $uid === $ownerId) {
                continue;
            }
            $members[] = [
                'user_id' => $uid,
                'username' => $names[$uid]['username'] ?? '?',
                'role' => normalizeMemberRole((string)($row['role'] ?? 'editor')),
                'joined_at' => $row['joined_at'],
                'is_owner' => false,
            ];
        }

        $projectInvites = array_map(static function (array $row) use ($names): array {
            $inviterId = (int)$row['inviter_user_id'];
            $inviteeId = (int)$row['invitee_user_id'];

            return [
                'id' => (int)$row['id'],
                'status' => (string)$row['status'],
                'inviter_username' => $names[$inviterId]['username'] ?? '?',
                'invitee_username' => $names[$inviteeId]['username'] ?? '?',
                'created_at' => $row['created_at'],
                'responded_at' => $row['responded_at'],
            ];
        }, $invRows);

        $groups[] = [
            'project_id' => $pid,
            'project_name' => (string)$p['name'],
            'owner_user_id' => $ownerId,
            'owner_username' => $ownerId !== null ? ($names[$ownerId]['username'] ?? '?') : null,
            'member_count' => count($members),
            'participant_count' => count($members),
            'members' => $members,
            'invitations' => $projectInvites,
            'updated_at' => $p['updated_at'],
        ];
    }

    usort($groups, static function (array $a, array $b): int {
        $cmp = $b['member_count'] <=> $a['member_count'];
        if ($cmp !== 0) {
            return $cmp;
        }

        return strcmp((string)$b['updated_at'], (string)$a['updated_at']);
    });

    return [
        'enabled' => true,
        'groups' => $groups,
        'invitations_summary' => $invSummary,
        'projects_with_members' => count(array_filter($groups, static fn (array $g): bool => $g['member_count'] > 0)),
    ];
}

function adminListConversations(): array
{
    if (!function_exists('messagingAvailable') || !messagingAvailable()) {
        return [
            'enabled' => false,
            'message' => 'Messagerie non active (tables contact_requests / chat_*).',
            'conversations' => [],
            'contacts_count' => 0,
            'pending_contact_requests' => 0,
        ];
    }

    $pdo = getPDO();

    $contactsCount = (int)$pdo->query('SELECT COUNT(*) FROM user_contacts')->fetchColumn();
    $pendingReq = (int)$pdo->query(
        'SELECT COUNT(*) FROM contact_requests WHERE status = \'pending\''
    )->fetchColumn();

    $hasDeletedCol = false;
    try {
        $pdo->query('SELECT deleted_at FROM chat_messages LIMIT 1');
        $hasDeletedCol = true;
    } catch (Throwable $e) {
    }
    $stmt = $pdo->query(
        'SELECT c.id, c.user_low_id, c.user_high_id, c.updated_at,
                (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id = c.id) AS message_count,
                (SELECT COUNT(*) FROM chat_messages m WHERE m.conversation_id = c.id'
        . ($hasDeletedCol ? ' AND m.deleted_at IS NOT NULL' : '') . ') AS deleted_message_count,
                (SELECT body FROM chat_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                (SELECT created_at FROM chat_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_at
         FROM chat_conversations c
         ORDER BY c.updated_at DESC
         LIMIT 200'
    );
    $rows = $stmt->fetchAll();

    $userIds = [];
    foreach ($rows as $row) {
        $userIds[] = (int)$row['user_low_id'];
        $userIds[] = (int)$row['user_high_id'];
    }
    $names = fetchUsernamesByIds($userIds);

    $conversations = array_map(static function (array $row) use ($names): array {
        $low = (int)$row['user_low_id'];
        $high = (int)$row['user_high_id'];
        $lastBody = $row['last_body'] !== null ? (string)$row['last_body'] : '';
        if (mb_strlen($lastBody) > 80) {
            $lastBody = mb_substr($lastBody, 0, 77) . '…';
        }

        return [
            'id' => (int)$row['id'],
            'user_a_id' => $low,
            'user_a_username' => $names[$low]['username'] ?? '?',
            'user_b_id' => $high,
            'user_b_username' => $names[$high]['username'] ?? '?',
            'message_count' => (int)$row['message_count'],
            'deleted_message_count' => (int)($row['deleted_message_count'] ?? 0),
            'last_body' => $lastBody,
            'last_at' => $row['last_at'],
            'updated_at' => $row['updated_at'],
        ];
    }, $rows);

    return [
        'enabled' => true,
        'conversations' => $conversations,
        'contacts_count' => $contactsCount,
        'pending_contact_requests' => $pendingReq,
    ];
}

function adminGetConversationMessages(int $conversationId, int $limit = 100): array
{
    if (!function_exists('messagingAvailable') || !messagingAvailable()) {
        fail('Messagerie non active.', 503);
    }

    $limit = max(20, min(200, $limit));
    $stmt = getPDO()->prepare(
        'SELECT id, user_low_id, user_high_id FROM chat_conversations WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $conversationId]);
    $conv = $stmt->fetch();
    if (!$conv) {
        fail('Conversation introuvable.', 404);
    }

    $low = (int)$conv['user_low_id'];
    $high = (int)$conv['user_high_id'];
    $names = fetchUsernamesByIds([$low, $high]);

    $hasDeleted = false;
    try {
        getPDO()->query('SELECT deleted_at FROM chat_messages LIMIT 1');
        $hasDeleted = true;
    } catch (Throwable $e) {
    }

    $cols = $hasDeleted
        ? 'id, sender_id, body, created_at, deleted_at'
        : 'id, sender_id, body, created_at';
    $mStmt = getPDO()->prepare(
        "SELECT {$cols}
         FROM chat_messages
         WHERE conversation_id = :cid
         ORDER BY id ASC
         LIMIT " . $limit
    );
    $mStmt->execute(['cid' => $conversationId]);

    $hiddenStmt = getPDO()->prepare(
        'SELECT user_id, hidden_at FROM chat_conversation_hidden WHERE conversation_id = :cid'
    );
    $hiddenRows = [];
    try {
        $hiddenStmt->execute(['cid' => $conversationId]);
        $hiddenRows = $hiddenStmt->fetchAll();
    } catch (Throwable $e) {
    }
    $hiddenBy = [];
    foreach ($hiddenRows as $hr) {
        $uid = (int)$hr['user_id'];
        $hiddenBy[] = [
            'user_id' => $uid,
            'username' => $names[$uid]['username'] ?? '?',
            'hidden_at' => $hr['hidden_at'],
        ];
    }

    return [
        'conversation' => [
            'id' => $conversationId,
            'user_a_username' => $names[$low]['username'] ?? '?',
            'user_b_username' => $names[$high]['username'] ?? '?',
            'hidden_by' => $hiddenBy,
        ],
        'messages' => array_map(static function (array $row) use ($names, $hasDeleted): array {
            $sid = (int)$row['sender_id'];
            $deletedAt = $hasDeleted && !empty($row['deleted_at']) ? (string)$row['deleted_at'] : null;

            return [
                'id' => (int)$row['id'],
                'sender_id' => $sid,
                'sender_username' => $names[$sid]['username'] ?? '?',
                'body' => (string)$row['body'],
                'created_at' => $row['created_at'],
                'deleted_at' => $deletedAt,
                'user_deleted' => $deletedAt !== null,
            ];
        }, $mStmt->fetchAll()),
    ];
}

function adminDeclinePendingInvitationsForUser(int $projectId, int $userId): void
{
    $stmt = getPDO()->prepare(
        'UPDATE project_invitations
         SET status = \'declined\', responded_at = CURRENT_TIMESTAMP
         WHERE project_id = :pid AND invitee_user_id = :uid AND status = \'pending\''
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $userId]);
}

/** @return array<string, mixed> */
function adminAddProjectMember(int $projectId, int $userId, string $role = 'editor'): array
{
    if (!projectSharingAvailable()) {
        fail('Le partage de projets n’est pas activé.', 503);
    }

    assertProjectExists($projectId);
    assertAdminUserExists($userId);
    ensureProjectRolesSchema();

    $project = getProjectBrief($projectId);
    $ownerId = $project['owner_user_id'];
    if ($ownerId !== null && $ownerId === $userId) {
        fail('Cet utilisateur est déjà propriétaire du projet.', 422);
    }

    if (userIsProjectMember($projectId, $userId)) {
        fail('Cet utilisateur fait déjà partie du projet.', 422);
    }

    $role = normalizeMemberRole($role);
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_members (project_id, user_id, role)
         VALUES (:pid, :uid, :role)'
    );
    $stmt->execute([
        'pid' => $projectId,
        'uid' => $userId,
        'role' => $role,
    ]);

    adminDeclinePendingInvitationsForUser($projectId, $userId);
    touchProject($projectId);

    $names = fetchUsernamesByIds([$userId]);

    adminAuditLog('project_member_add', 'project', $projectId, [
        'user_id' => $userId,
        'role' => $role,
    ]);

    return [
        'user_id' => $userId,
        'username' => $names[$userId]['username'] ?? '?',
        'role' => $role,
        'joined_at' => date('Y-m-d H:i:s'),
        'is_owner' => false,
    ];
}

function adminRemoveProjectMember(int $projectId, int $userId): void
{
    if (!projectSharingAvailable()) {
        fail('Le partage de projets n’est pas activé.', 503);
    }

    assertProjectExists($projectId);
    $project = getProjectBrief($projectId);
    if ($project['owner_user_id'] !== null && (int)$project['owner_user_id'] === $userId) {
        fail('Impossible de retirer le propriétaire du projet.', 422);
    }

    $stmt = getPDO()->prepare(
        'DELETE FROM project_members WHERE project_id = :pid AND user_id = :uid'
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $userId]);

    if ($stmt->rowCount() === 0) {
        fail('Membre introuvable sur ce projet.', 404);
    }

    adminAuditLog('project_member_remove', 'project', $projectId, [
        'user_id' => $userId,
    ]);

    touchProject($projectId);
}

/** @return list<array{id: int, username: string, display_name: ?string}> */
function adminSearchUsersForProjectMember(int $projectId, string $query): array
{
    if (!projectSharingAvailable()) {
        return [];
    }

    assertProjectExists($projectId);
    $results = [];
    foreach (searchUsersByUsername($query, 0, 20) as $row) {
        $userId = (int)$row['id'];
        if (userAlreadyInProject($projectId, $userId)) {
            continue;
        }
        $results[] = $row;
    }

    return $results;
}
