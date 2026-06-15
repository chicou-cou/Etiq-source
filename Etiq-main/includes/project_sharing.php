<?php
declare(strict_types=1);

function projectSharingAvailable(): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        getPDO()->query('SELECT 1 FROM project_members LIMIT 1');
        getPDO()->query('SELECT 1 FROM project_invitations LIMIT 1');
        $cache = true;
    } catch (Throwable $e) {
        $cache = false;
    }

    return $cache;
}

function ensureProjectRolesSchema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = getPDO();
    if (!dbTableColumnExists($pdo, 'project_members', 'role')) {
        dbExecSchemaChange(
            $pdo,
            "ALTER TABLE project_members
             ADD COLUMN role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor' AFTER user_id",
            'ensureProjectRolesSchema members'
        );
    }
    if (!dbTableColumnExists($pdo, 'project_invitations', 'member_role')) {
        dbExecSchemaChange(
            $pdo,
            "ALTER TABLE project_invitations
             ADD COLUMN member_role ENUM('editor', 'viewer') NOT NULL DEFAULT 'editor' AFTER invitee_user_id",
            'ensureProjectRolesSchema invitations'
        );
    }
    $done = true;
}

function normalizeMemberRole(string $role): string
{
    $role = strtolower(trim($role));

    return $role === 'viewer' ? 'viewer' : 'editor';
}

function getCurrentUserProjectRole(int $projectId, ?int $userId = null): string
{
    if (isCurrentUserAdmin()) {
        return 'owner';
    }
    $userId = $userId ?? getCurrentUserId();
    if (userOwnsProject($projectId, $userId)) {
        return 'owner';
    }
    if (!projectSharingAvailable()) {
        return 'owner';
    }
    ensureProjectRolesSchema();
    $stmt = getPDO()->prepare(
        'SELECT role FROM project_members WHERE project_id = :pid AND user_id = :uid LIMIT 1'
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $userId]);
    $role = $stmt->fetchColumn();
    if ($role === false) {
        return 'viewer';
    }

    return normalizeMemberRole((string)$role);
}

function userCanEditProject(int $projectId, ?int $userId = null): bool
{
    if (isCurrentUserAdmin()) {
        return true;
    }
    $role = getCurrentUserProjectRole($projectId, $userId);

    return $role === 'owner' || $role === 'editor';
}

function assertProjectEditor(int $projectId): void
{
    assertProjectExists($projectId);
    if (!userCanEditProject($projectId)) {
        fail('Vous avez un acces lecture seule sur ce projet.', 403);
    }
}

function userOwnsProject(int $projectId, ?int $userId = null): bool
{
    if (isCurrentUserAdmin()) {
        return true;
    }
    $userId = $userId ?? getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT id FROM projects
         WHERE id = :id AND archived_at IS NULL AND owner_user_id = :uid
         LIMIT 1'
    );
    $stmt->execute(['id' => $projectId, 'uid' => $userId]);

    return (bool)$stmt->fetchColumn();
}

function userIsProjectMember(int $projectId, ?int $userId = null): bool
{
    if (!projectSharingAvailable()) {
        return false;
    }
    $userId = $userId ?? getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT 1 FROM project_members
         WHERE project_id = :pid AND user_id = :uid
         LIMIT 1'
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $userId]);

    return (bool)$stmt->fetchColumn();
}

function userCanAccessProject(int $projectId, ?int $userId = null): bool
{
    if (isCurrentUserAdmin()) {
        return true;
    }

    return userOwnsProject($projectId, $userId) || userIsProjectMember($projectId, $userId);
}

function assertProjectOwner(int $projectId): void
{
    if (isCurrentUserAdmin()) {
        $stmt = getPDO()->prepare(
            'SELECT id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
        );
        $stmt->execute(['id' => $projectId]);
        if (!$stmt->fetchColumn()) {
            fail('Projet introuvable.', 404);
        }

        return;
    }
    if (!userOwnsProject($projectId)) {
        fail('Seul le proprietaire du projet peut faire cette action.', 403);
    }
}

function fetchUsernamesByIds(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = getUsersPDO()->prepare(
        "SELECT id, username, display_name FROM users WHERE id IN ($placeholders)"
    );
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int)$row['id']] = [
            'username' => (string)$row['username'],
            'display_name' => $row['display_name'] !== null ? (string)$row['display_name'] : null,
        ];
    }

    return $map;
}

function listProjectsForCurrentUser(): array
{
    $uid = getCurrentUserId();
    if (!projectSharingAvailable()) {
        $stmt = getPDO()->prepare(
            'SELECT id, name, created_at, updated_at, owner_user_id
             FROM projects
             WHERE archived_at IS NULL AND owner_user_id = :owner_id
             ORDER BY updated_at DESC, id DESC'
        );
        $stmt->execute(['owner_id' => $uid]);
        $rows = $stmt->fetchAll();
    } else {
        ensureProjectRolesSchema();
        $stmt = getPDO()->prepare(
            'SELECT DISTINCT p.id, p.name, p.created_at, p.updated_at, p.owner_user_id,
                    CASE
                      WHEN p.owner_user_id = :me THEN \'owner\'
                      ELSE COALESCE(pm.role, \'editor\')
                    END AS my_role
             FROM projects p
             LEFT JOIN project_members pm ON pm.project_id = p.id AND pm.user_id = :me2
             WHERE p.archived_at IS NULL
               AND (p.owner_user_id = :me3 OR pm.user_id = :me4)
             ORDER BY p.updated_at DESC, p.id DESC'
        );
        $stmt->execute([
            'me' => $uid,
            'me2' => $uid,
            'me3' => $uid,
            'me4' => $uid,
        ]);
        $rows = $stmt->fetchAll();
    }

    $ownerIds = [];
    foreach ($rows as $row) {
        if ($row['owner_user_id'] !== null) {
            $ownerIds[] = (int)$row['owner_user_id'];
        }
    }
    $usernames = fetchUsernamesByIds($ownerIds);

    return array_map(static function (array $row) use ($uid, $usernames): array {
        $ownerId = $row['owner_user_id'] !== null ? (int)$row['owner_user_id'] : null;
        $myRole = $row['my_role'] ?? ($ownerId === $uid ? 'owner' : 'owner');

        return [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'owner_user_id' => $ownerId,
            'owner_username' => $ownerId !== null ? ($usernames[$ownerId]['username'] ?? null) : null,
            'my_role' => $myRole,
            'is_shared' => $myRole !== 'owner',
            'can_edit' => in_array($myRole, ['owner', 'editor'], true),
        ];
    }, $rows);
}

function searchUsersForInvite(string $query, int $projectId): array
{
    requireProjectSharing();
    assertProjectOwner($projectId);

    $results = [];
    foreach (searchUsersByUsername($query, getCurrentUserId(), 15) as $row) {
        $userId = $row['id'];
        if (userAlreadyInProject($projectId, $userId) || hasPendingInvitation($projectId, $userId)) {
            continue;
        }
        $results[] = $row;
    }

    return $results;
}

function userAlreadyInProject(int $projectId, int $userId): bool
{
    $stmt = getPDO()->prepare(
        'SELECT owner_user_id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
    );
    $stmt->execute(['id' => $projectId]);
    $ownerId = $stmt->fetchColumn();
    if ($ownerId !== false && (int)$ownerId === $userId) {
        return true;
    }

    return userIsProjectMember($projectId, $userId);
}

function hasPendingInvitation(int $projectId, int $userId): bool
{
    $stmt = getPDO()->prepare(
        'SELECT 1 FROM project_invitations
         WHERE project_id = :pid AND invitee_user_id = :uid AND status = \'pending\'
         LIMIT 1'
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $userId]);

    return (bool)$stmt->fetchColumn();
}

function requireProjectSharing(): void
{
    if (!projectSharingAvailable()) {
        fail('Le partage de projets n est pas active (migration SQL requise).', 503);
    }
}

function inviteUserToProject(int $projectId, int $inviteeUserId, string $memberRole = 'editor'): array
{
    requireProjectSharing();
    assertProjectOwner($projectId);
    assertProjectExists($projectId);
    ensureProjectRolesSchema();
    $memberRole = normalizeMemberRole($memberRole);

    $me = getCurrentUserId();
    if ($inviteeUserId === $me) {
        fail('Vous ne pouvez pas vous inviter vous-meme.', 422);
    }

    $stmt = getUsersPDO()->prepare(
        'SELECT id, username FROM users WHERE id = :id AND is_active = 1 LIMIT 1'
    );
    $stmt->execute(['id' => $inviteeUserId]);
    $invitee = $stmt->fetch();
    if (!$invitee) {
        fail('Utilisateur introuvable.', 404);
    }

    if (userAlreadyInProject($projectId, $inviteeUserId)) {
        fail('Cet utilisateur fait deja partie du projet.', 422);
    }

    if (hasPendingInvitation($projectId, $inviteeUserId)) {
        fail('Une invitation est deja en attente pour cet utilisateur.', 422);
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO project_invitations (project_id, inviter_user_id, invitee_user_id, member_role, status)
         VALUES (:pid, :inviter, :invitee, :member_role, \'pending\')'
    );
    $stmt->execute([
        'pid' => $projectId,
        'inviter' => $me,
        'invitee' => $inviteeUserId,
        'member_role' => $memberRole,
    ]);

    $project = getProjectBrief($projectId);
    $inviterName = (string)$_SESSION[USER_SESSION_NAME_KEY];

    return [
        'invitation_id' => (int)$pdo->lastInsertId(),
        'invitee_username' => (string)$invitee['username'],
        'project_name' => $project['name'],
        'inviter_username' => $inviterName,
        'member_role' => $memberRole,
    ];
}

function getProjectBrief(int $projectId): array
{
    $stmt = getPDO()->prepare(
        'SELECT id, name, owner_user_id FROM projects WHERE id = :id AND archived_at IS NULL LIMIT 1'
    );
    $stmt->execute(['id' => $projectId]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Projet introuvable.', 404);
    }

    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'owner_user_id' => $row['owner_user_id'] !== null ? (int)$row['owner_user_id'] : null,
    ];
}

function listInvitationsForUser(): array
{
    requireProjectSharing();
    ensureProjectRolesSchema();
    $uid = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT i.id, i.project_id, i.inviter_user_id, i.created_at,
                COALESCE(i.member_role, \'editor\') AS member_role,
                p.name AS project_name
         FROM project_invitations i
         INNER JOIN projects p ON p.id = i.project_id AND p.archived_at IS NULL
         WHERE i.invitee_user_id = :uid AND i.status = \'pending\'
         ORDER BY i.created_at DESC'
    );
    $stmt->execute(['uid' => $uid]);
    $rows = $stmt->fetchAll();

    $inviterIds = array_map(static fn (array $r): int => (int)$r['inviter_user_id'], $rows);
    $names = fetchUsernamesByIds($inviterIds);

    return array_map(static function (array $row) use ($names): array {
        $inviterId = (int)$row['inviter_user_id'];

        return [
            'id' => (int)$row['id'],
            'project_id' => (int)$row['project_id'],
            'project_name' => (string)$row['project_name'],
            'inviter_user_id' => $inviterId,
            'inviter_username' => $names[$inviterId]['username'] ?? '?',
            'created_at' => $row['created_at'],
            'member_role' => normalizeMemberRole((string)($row['member_role'] ?? 'editor')),
        ];
    }, $rows);
}

function countPendingInvitations(): int
{
    if (!projectSharingAvailable()) {
        return 0;
    }
    $stmt = getPDO()->prepare(
        'SELECT COUNT(*) FROM project_invitations
         WHERE invitee_user_id = :uid AND status = \'pending\''
    );
    $stmt->execute(['uid' => getCurrentUserId()]);

    return (int)$stmt->fetchColumn();
}

function acceptProjectInvitation(int $invitationId): array
{
    requireProjectSharing();
    $uid = getCurrentUserId();
    $memberRole = 'editor';
    $pdo = getPDO();
    $pdo->beginTransaction();
    try {
        ensureProjectRolesSchema();
        $stmt = $pdo->prepare(
            'SELECT id, project_id, invitee_user_id, status, COALESCE(member_role, \'editor\') AS member_role
             FROM project_invitations
             WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $invitationId]);
        $inv = $stmt->fetch();
        if (!$inv || (int)$inv['invitee_user_id'] !== $uid) {
            fail('Invitation introuvable.', 404);
        }
        if ($inv['status'] !== 'pending') {
            fail('Cette invitation n est plus valide.', 422);
        }

        $projectId = (int)$inv['project_id'];
        $memberRole = normalizeMemberRole((string)($inv['member_role'] ?? 'editor'));
        getProjectBrief($projectId);

        if (!userAlreadyInProject($projectId, $uid)) {
            $ins = $pdo->prepare(
                'INSERT INTO project_members (project_id, user_id, role)
                 VALUES (:pid, :uid, :role)
                 ON DUPLICATE KEY UPDATE role = VALUES(role)'
            );
            $ins->execute(['pid' => $projectId, 'uid' => $uid, 'role' => $memberRole]);
        }

        $upd = $pdo->prepare(
            'UPDATE project_invitations
             SET status = \'accepted\', responded_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $upd->execute(['id' => $invitationId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $project = getProjectBrief($projectId);

    return [
        'project' => [
            'id' => $project['id'],
            'name' => $project['name'],
            'my_role' => $memberRole,
            'is_shared' => true,
            'can_edit' => $memberRole === 'editor',
        ],
    ];
}

function declineProjectInvitation(int $invitationId): void
{
    requireProjectSharing();
    $uid = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'UPDATE project_invitations
         SET status = \'declined\', responded_at = CURRENT_TIMESTAMP
         WHERE id = :id AND invitee_user_id = :uid AND status = \'pending\''
    );
    $stmt->execute(['id' => $invitationId, 'uid' => $uid]);
    if ($stmt->rowCount() === 0) {
        fail('Invitation introuvable.', 404);
    }
}

function listProjectMembers(int $projectId): array
{
    requireProjectSharing();
    assertProjectExists($projectId);

    $project = getProjectBrief($projectId);
    $ownerId = $project['owner_user_id'];
    $ids = $ownerId !== null ? [$ownerId] : [];

    ensureProjectRolesSchema();
    $stmt = getPDO()->prepare(
        'SELECT user_id, role, joined_at FROM project_members WHERE project_id = :pid ORDER BY joined_at ASC'
    );
    $stmt->execute(['pid' => $projectId]);
    $members = [];
    foreach ($stmt->fetchAll() as $row) {
        $ids[] = (int)$row['user_id'];
        $members[] = $row;
    }

    $names = fetchUsernamesByIds($ids);
    $list = [];

    if ($ownerId !== null) {
        $list[] = [
            'user_id' => $ownerId,
            'username' => $names[$ownerId]['username'] ?? '?',
            'role' => 'owner',
            'joined_at' => null,
        ];
    }

    foreach ($members as $row) {
        $uid = (int)$row['user_id'];
        $list[] = [
            'user_id' => $uid,
            'username' => $names[$uid]['username'] ?? '?',
            'role' => normalizeMemberRole((string)($row['role'] ?? 'editor')),
            'joined_at' => $row['joined_at'],
        ];
    }

    return $list;
}

function updateProjectMemberRole(int $projectId, int $memberUserId, string $role): void
{
    requireProjectSharing();
    assertProjectOwner($projectId);
    ensureProjectRolesSchema();
    $role = normalizeMemberRole($role);

    $project = getProjectBrief($projectId);
    if ($project['owner_user_id'] === $memberUserId) {
        fail('Le role du proprietaire ne peut pas etre modifie.', 422);
    }

    $stmt = getPDO()->prepare(
        'UPDATE project_members SET role = :role WHERE project_id = :pid AND user_id = :uid'
    );
    $stmt->execute(['role' => $role, 'pid' => $projectId, 'uid' => $memberUserId]);

    if ($stmt->rowCount() === 0) {
        fail('Membre introuvable.', 404);
    }
}

function listProjectPendingInvitations(int $projectId): array
{
    requireProjectSharing();
    assertProjectOwner($projectId);
    ensureProjectRolesSchema();

    $stmt = getPDO()->prepare(
        'SELECT id, invitee_user_id, COALESCE(member_role, \'editor\') AS member_role, created_at
         FROM project_invitations
         WHERE project_id = :pid AND status = \'pending\'
         ORDER BY created_at DESC'
    );
    $stmt->execute(['pid' => $projectId]);
    $rows = $stmt->fetchAll();
    if ($rows === []) {
        return [];
    }

    $ids = array_map(static fn (array $r): int => (int)$r['invitee_user_id'], $rows);
    $names = fetchUsernamesByIds($ids);

    return array_map(static function (array $row) use ($names): array {
        $uid = (int)$row['invitee_user_id'];

        return [
            'id' => (int)$row['id'],
            'invitee_user_id' => $uid,
            'invitee_username' => $names[$uid]['username'] ?? '?',
            'member_role' => normalizeMemberRole((string)$row['member_role']),
            'created_at' => $row['created_at'],
        ];
    }, $rows);
}

function cancelProjectInvitation(int $projectId, int $invitationId): void
{
    requireProjectSharing();
    assertProjectOwner($projectId);

    $stmt = getPDO()->prepare(
        'DELETE FROM project_invitations
         WHERE id = :id AND project_id = :pid AND status = \'pending\''
    );
    $stmt->execute(['id' => $invitationId, 'pid' => $projectId]);

    if ($stmt->rowCount() === 0) {
        fail('Invitation introuvable.', 404);
    }
}

function removeProjectMember(int $projectId, int $memberUserId): void
{
    requireProjectSharing();
    assertProjectOwner($projectId);

    $project = getProjectBrief($projectId);
    if ($project['owner_user_id'] === $memberUserId) {
        fail('Impossible de retirer le proprietaire.', 422);
    }

    $stmt = getPDO()->prepare(
        'DELETE FROM project_members WHERE project_id = :pid AND user_id = :uid'
    );
    $stmt->execute(['pid' => $projectId, 'uid' => $memberUserId]);

    if ($stmt->rowCount() === 0) {
        fail('Membre introuvable.', 404);
    }
}

function duplicateProjectMembers(int $sourceProjectId, int $destProjectId, int $destOwnerId): int
{
    if (!projectSharingAvailable()) {
        return 0;
    }

    ensureProjectRolesSchema();
    $pdo = getPDO();
    $source = getProjectBrief($sourceProjectId);
    $sourceOwnerId = $source['owner_user_id'];

    $ins = $pdo->prepare(
        'INSERT INTO project_members (project_id, user_id, role)
         VALUES (:pid, :uid, :role)
         ON DUPLICATE KEY UPDATE role = VALUES(role)'
    );

    $copied = 0;

    // Si un membre (non propriétaire) duplique, l'ancien propriétaire doit rester sur la copie.
    if ($sourceOwnerId !== null && $sourceOwnerId !== $destOwnerId) {
        $ins->execute([
            'pid' => $destProjectId,
            'uid' => $sourceOwnerId,
            'role' => 'editor',
        ]);
        $copied++;
    }

    $stmt = $pdo->prepare(
        'SELECT user_id, role FROM project_members WHERE project_id = :pid'
    );
    $stmt->execute(['pid' => $sourceProjectId]);

    foreach ($stmt->fetchAll() as $row) {
        $userId = (int)$row['user_id'];
        if ($userId === $destOwnerId) {
            continue;
        }
        $ins->execute([
            'pid' => $destProjectId,
            'uid' => $userId,
            'role' => normalizeMemberRole((string)($row['role'] ?? 'editor')),
        ]);
        $copied++;
    }

    return $copied;
}

function transferProjectOwnership(int $projectId, int $newOwnerUserId): void
{
    requireProjectSharing();
    assertProjectOwner($projectId);

    $currentOwnerId = getCurrentUserId();
    if ($newOwnerUserId === $currentOwnerId) {
        fail('Vous etes deja proprietaire.', 422);
    }

    if (!userIsProjectMember($projectId, $newOwnerUserId)) {
        fail('Le nouveau proprietaire doit deja etre membre du projet.', 422);
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'UPDATE projects SET owner_user_id = :uid WHERE id = :pid AND archived_at IS NULL'
    );
    $stmt->execute(['uid' => $newOwnerUserId, 'pid' => $projectId]);

    $pdo->prepare(
        'DELETE FROM project_members WHERE project_id = :pid AND user_id = :uid'
    )->execute(['pid' => $projectId, 'uid' => $newOwnerUserId]);

    $pdo->prepare(
        'INSERT INTO project_members (project_id, user_id, role)
         VALUES (:pid, :uid, :role)
         ON DUPLICATE KEY UPDATE role = VALUES(role)'
    )->execute([
        'pid' => $projectId,
        'uid' => $currentOwnerId,
        'role' => 'editor',
    ]);

    touchProject($projectId);
}
