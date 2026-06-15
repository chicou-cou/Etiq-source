<?php
declare(strict_types=1);

const CHAT_MESSAGE_MAX_LEN = 2000;

function messagingAvailable(bool $recheck = false): bool
{
    static $cache = null;
    if ($recheck) {
        $cache = null;
    }
    if ($cache === null) {
        $cache = messagingTablesExistUncached();
    }

    return $cache;
}

function tryInstallMessagingTables(): bool
{
    if (messagingAvailable()) {
        return true;
    }

    $sqlFile = INSTALL_SCHEMAS_DIR . '/schema_messaging.sql';
    if (!is_file($sqlFile)) {
        return false;
    }

    try {
        runSqlMigrationFile($sqlFile);
    } catch (Throwable $e) {
        error_log('tryInstallMessagingTables: ' . $e->getMessage());

        return false;
    }

    messagingAvailable(true);

    return messagingAvailable();
}

function messagingTablesExistUncached(): bool
{
    try {
        getPDO()->query('SELECT 1 FROM contact_requests LIMIT 1');
        getPDO()->query('SELECT 1 FROM user_contacts LIMIT 1');
        getPDO()->query('SELECT 1 FROM chat_conversations LIMIT 1');
        getPDO()->query('SELECT 1 FROM chat_messages LIMIT 1');

        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function requireMessaging(): void
{
    if (!messagingAvailable()) {
        fail('La messagerie n est pas active (migration SQL requise).', 503);
    }
    ensureMessagingUserDeleteSchema();
}

function ensureMessagingUserDeleteSchema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = getPDO();
    if (!dbTableColumnExists($pdo, 'chat_messages', 'deleted_at')) {
        dbExecSchemaChange(
            $pdo,
            'ALTER TABLE chat_messages ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL',
            'ensureMessagingUserDeleteSchema deleted_at'
        );
    }
    if (!dbTableColumnExists($pdo, 'chat_conversation_hidden', 'user_id')) {
        dbExecSchemaChange(
            $pdo,
            'CREATE TABLE IF NOT EXISTS chat_conversation_hidden (
              user_id INT UNSIGNED NOT NULL,
              conversation_id INT UNSIGNED NOT NULL,
              hidden_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (user_id, conversation_id),
              KEY idx_conv_hidden_conv (conversation_id),
              CONSTRAINT fk_conv_hidden_conv
                FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id)
                ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'ensureMessagingUserDeleteSchema hidden'
        );
    }
    $done = true;
}

function isConversationHiddenForUser(int $userId, int $conversationId): bool
{
    ensureMessagingUserDeleteSchema();
    $stmt = getPDO()->prepare(
        'SELECT 1 FROM chat_conversation_hidden
         WHERE user_id = :uid AND conversation_id = :cid
         LIMIT 1'
    );
    $stmt->execute(['uid' => $userId, 'cid' => $conversationId]);

    return (bool)$stmt->fetchColumn();
}

function unhideConversationForUser(int $userId, int $conversationId): void
{
    ensureMessagingUserDeleteSchema();
    $stmt = getPDO()->prepare(
        'DELETE FROM chat_conversation_hidden WHERE user_id = :uid AND conversation_id = :cid'
    );
    $stmt->execute(['uid' => $userId, 'cid' => $conversationId]);
}

function userVisibleMessagesSql(): string
{
    ensureMessagingUserDeleteSchema();

    return 'deleted_at IS NULL';
}

function contactUserPair(int $a, int $b): array
{
    return $a < $b ? [$a, $b] : [$b, $a];
}

function usersAreContacts(int $userId, int $otherId): bool
{
    if (!messagingAvailable() || $userId === $otherId) {
        return false;
    }
    [$low, $high] = contactUserPair($userId, $otherId);
    $stmt = getPDO()->prepare(
        'SELECT 1 FROM user_contacts WHERE user_low_id = :l AND user_high_id = :h LIMIT 1'
    );
    $stmt->execute(['l' => $low, 'h' => $high]);

    return (bool)$stmt->fetchColumn();
}

function hasPendingContactRequest(int $fromId, int $toId): bool
{
    $stmt = getPDO()->prepare(
        'SELECT 1 FROM contact_requests
         WHERE from_user_id = :f AND to_user_id = :t AND status = \'pending\'
         LIMIT 1'
    );
    $stmt->execute(['f' => $fromId, 't' => $toId]);

    return (bool)$stmt->fetchColumn();
}

function searchUsersForChat(string $query): array
{
    requireMessaging();
    $me = getCurrentUserId();
    $results = [];

    foreach (searchUsersByUsername($query, $me, 12) as $row) {
        $uid = $row['id'];
        if (usersAreContacts($me, $uid)) {
            continue;
        }
        if (hasPendingContactRequest($me, $uid) || hasPendingContactRequest($uid, $me)) {
            continue;
        }
        $results[] = $row;
    }

    return $results;
}

function sendContactRequest(int $toUserId, string $intro): array
{
    requireMessaging();
    $me = getCurrentUserId();
    if ($toUserId === $me) {
        fail('Action impossible.', 422);
    }

    $stmt = getUsersPDO()->prepare(
        'SELECT id, username FROM users WHERE id = :id AND is_active = 1 LIMIT 1'
    );
    $stmt->execute(['id' => $toUserId]);
    $target = $stmt->fetch();
    if (!$target) {
        fail('Utilisateur introuvable.', 404);
    }

    if (usersAreContacts($me, $toUserId)) {
        fail('Vous discutez deja avec cet utilisateur.', 422);
    }

    if (hasPendingContactRequest($me, $toUserId)) {
        fail('Une demande est deja en attente.', 422);
    }

    if (hasPendingContactRequest($toUserId, $me)) {
        fail('Cet utilisateur vous a deja envoye une demande (voir la boite de reception).', 422);
    }

    $intro = trim($intro);
    if (mb_strlen($intro) > 500) {
        fail('Message d introduction trop long (500 caracteres max).', 422);
    }

    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO contact_requests (from_user_id, to_user_id, intro_message, status)
         VALUES (:f, :t, :msg, \'pending\')'
    );
    $stmt->execute([
        'f' => $me,
        't' => $toUserId,
        'msg' => $intro !== '' ? $intro : null,
    ]);

    return [
        'request_id' => (int)$pdo->lastInsertId(),
        'to_username' => (string)$target['username'],
    ];
}

function listContactRequestsForUser(): array
{
    requireMessaging();
    $me = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT id, from_user_id, intro_message, created_at
         FROM contact_requests
         WHERE to_user_id = :me AND status = \'pending\'
         ORDER BY created_at DESC'
    );
    $stmt->execute(['me' => $me]);
    $rows = $stmt->fetchAll();
    $ids = array_map(static fn (array $r): int => (int)$r['from_user_id'], $rows);
    $names = fetchUsernamesByIds($ids);

    return array_map(static function (array $row) use ($names): array {
        $fromId = (int)$row['from_user_id'];

        return [
            'id' => (int)$row['id'],
            'from_user_id' => $fromId,
            'from_username' => $names[$fromId]['username'] ?? '?',
            'intro_message' => $row['intro_message'] !== null ? (string)$row['intro_message'] : '',
            'created_at' => $row['created_at'],
        ];
    }, $rows);
}

function countPendingContactRequests(): int
{
    if (!messagingAvailable()) {
        return 0;
    }
    $stmt = getPDO()->prepare(
        'SELECT COUNT(*) FROM contact_requests
         WHERE to_user_id = :me AND status = \'pending\''
    );
    $stmt->execute(['me' => getCurrentUserId()]);

    return (int)$stmt->fetchColumn();
}

function addContactPair(int $userId, int $otherId): void
{
    [$low, $high] = contactUserPair($userId, $otherId);
    $stmt = getPDO()->prepare(
        'INSERT IGNORE INTO user_contacts (user_low_id, user_high_id) VALUES (:l, :h)'
    );
    $stmt->execute(['l' => $low, 'h' => $high]);
}

function ensureConversation(int $userId, int $otherId): int
{
    if (!usersAreContacts($userId, $otherId)) {
        fail('Contact introuvable.', 403);
    }

    [$low, $high] = contactUserPair($userId, $otherId);
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'SELECT id FROM chat_conversations WHERE user_low_id = :l AND user_high_id = :h LIMIT 1'
    );
    $stmt->execute(['l' => $low, 'h' => $high]);
    $id = $stmt->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }

    $ins = $pdo->prepare(
        'INSERT INTO chat_conversations (user_low_id, user_high_id) VALUES (:l, :h)'
    );
    $ins->execute(['l' => $low, 'h' => $high]);

    return (int)$pdo->lastInsertId();
}

function assertConversationAccess(int $conversationId, ?int $userId = null, bool $allowHidden = false): array
{
    requireMessaging();
    $userId = $userId ?? getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT id, user_low_id, user_high_id FROM chat_conversations WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $conversationId]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Conversation introuvable.', 404);
    }
    $low = (int)$row['user_low_id'];
    $high = (int)$row['user_high_id'];
    if ($userId !== $low && $userId !== $high) {
        fail('Conversation introuvable.', 404);
    }

    if (!$allowHidden && isConversationHiddenForUser($userId, $conversationId)) {
        fail('Conversation introuvable.', 404);
    }

    $otherId = $userId === $low ? $high : $low;

    return [
        'id' => (int)$row['id'],
        'other_user_id' => $otherId,
    ];
}

function acceptContactRequest(int $requestId): array
{
    requireMessaging();
    $me = getCurrentUserId();
    $pdo = getPDO();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, from_user_id, to_user_id, status
             FROM contact_requests WHERE id = :id FOR UPDATE'
        );
        $stmt->execute(['id' => $requestId]);
        $req = $stmt->fetch();
        if (!$req || (int)$req['to_user_id'] !== $me) {
            fail('Demande introuvable.', 404);
        }
        if ($req['status'] !== 'pending') {
            fail('Cette demande n est plus valide.', 422);
        }

        $fromId = (int)$req['from_user_id'];
        addContactPair($me, $fromId);

        $upd = $pdo->prepare(
            'UPDATE contact_requests
             SET status = \'accepted\', responded_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $upd->execute(['id' => $requestId]);

        $conversationId = ensureConversation($me, $fromId);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $names = fetchUsernamesByIds([$fromId]);

    return [
        'contact' => [
            'user_id' => $fromId,
            'username' => $names[$fromId]['username'] ?? '?',
            'conversation_id' => $conversationId,
        ],
        'pending_requests' => countPendingContactRequests(),
    ];
}

function declineContactRequest(int $requestId): void
{
    requireMessaging();
    $me = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'UPDATE contact_requests
         SET status = \'declined\', responded_at = CURRENT_TIMESTAMP
         WHERE id = :id AND to_user_id = :me AND status = \'pending\''
    );
    $stmt->execute(['id' => $requestId, 'me' => $me]);
    if ($stmt->rowCount() === 0) {
        fail('Demande introuvable.', 404);
    }
}

function listChatContacts(): array
{
    requireMessaging();
    $me = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT user_low_id, user_high_id, created_at
         FROM user_contacts
         WHERE user_low_id = :me OR user_high_id = :me2
         ORDER BY created_at DESC'
    );
    $stmt->execute(['me' => $me, 'me2' => $me]);
    $contactIds = [];
    foreach ($stmt->fetchAll() as $row) {
        $low = (int)$row['user_low_id'];
        $high = (int)$row['user_high_id'];
        $contactIds[] = $low === $me ? $high : $low;
    }

    if ($contactIds === []) {
        return [];
    }

    $names = fetchUsernamesByIds($contactIds);
    $list = [];

    foreach ($contactIds as $otherId) {
        $conversationId = null;
        $lastMessage = null;
        $lastAt = null;
        [$low, $high] = contactUserPair($me, $otherId);
        $cStmt = getPDO()->prepare(
            'SELECT id FROM chat_conversations WHERE user_low_id = :l AND user_high_id = :h LIMIT 1'
        );
        $cStmt->execute(['l' => $low, 'h' => $high]);
        $convRow = $cStmt->fetchColumn();
        if ($convRow !== false) {
            $conversationId = (int)$convRow;
        }
        if ($conversationId !== null && isConversationHiddenForUser($me, $conversationId)) {
            continue;
        }

        if ($conversationId !== null) {
            $vis = userVisibleMessagesSql();
            $mStmt = getPDO()->prepare(
                "SELECT body, sender_id, created_at
                 FROM chat_messages
                 WHERE conversation_id = :cid AND {$vis}
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $mStmt->execute(['cid' => $conversationId]);
            $last = $mStmt->fetch();
            if ($last) {
                $lastMessage = (string)$last['body'];
                if (mb_strlen($lastMessage) > 60) {
                    $lastMessage = mb_substr($lastMessage, 0, 57) . '…';
                }
                $lastAt = $last['created_at'];
            }
        }

        $list[] = [
            'user_id' => $otherId,
            'username' => $names[$otherId]['username'] ?? '?',
            'display_name' => $names[$otherId]['display_name'] ?? null,
            'conversation_id' => $conversationId,
            'last_message' => $lastMessage,
            'last_at' => $lastAt,
        ];
    }

    usort($list, static function (array $a, array $b): int {
        $ta = $a['last_at'] ?? $a['user_id'];
        $tb = $b['last_at'] ?? $b['user_id'];

        return strcmp((string)$tb, (string)$ta);
    });

    return $list;
}

function listChatMessages(int $conversationId, ?int $beforeId = null, int $limit = 80): array
{
    $conv = assertConversationAccess($conversationId);
    $limit = max(10, min(100, $limit));
    $vis = userVisibleMessagesSql();

    if ($beforeId !== null && $beforeId > 0) {
        $stmt = getPDO()->prepare(
            "SELECT id, sender_id, body, created_at
             FROM chat_messages
             WHERE conversation_id = :cid AND {$vis} AND id < :before
             ORDER BY id DESC
             LIMIT " . $limit
        );
        $stmt->execute(['cid' => $conversationId, 'before' => $beforeId]);
        $rows = array_reverse($stmt->fetchAll());
    } else {
        $stmt = getPDO()->prepare(
            "SELECT id, sender_id, body, created_at
             FROM chat_messages
             WHERE conversation_id = :cid AND {$vis}
             ORDER BY id DESC
             LIMIT " . $limit
        );
        $stmt->execute(['cid' => $conversationId]);
        $rows = array_reverse($stmt->fetchAll());
    }

    $me = getCurrentUserId();
    $otherNames = fetchUsernamesByIds([$conv['other_user_id'], $me]);

    return [
        'conversation_id' => $conversationId,
        'other_user' => [
            'id' => $conv['other_user_id'],
            'username' => $otherNames[$conv['other_user_id']]['username'] ?? '?',
        ],
        'messages' => array_map(static function (array $row) use ($me): array {
            return [
                'id' => (int)$row['id'],
                'sender_id' => (int)$row['sender_id'],
                'body' => (string)$row['body'],
                'created_at' => $row['created_at'],
                'mine' => (int)$row['sender_id'] === $me,
            ];
        }, $rows),
    ];
}

function sendChatMessage(int $conversationId, string $body): array
{
    $conv = assertConversationAccess($conversationId);
    $body = trim($body);
    if ($body === '') {
        fail('Message vide.', 422);
    }
    if (mb_strlen($body) > CHAT_MESSAGE_MAX_LEN) {
        fail('Message trop long.', 422);
    }

    $me = getCurrentUserId();
    unhideConversationForUser($me, $conversationId);
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'INSERT INTO chat_messages (conversation_id, sender_id, body) VALUES (:cid, :sid, :body)'
    );
    $stmt->execute([
        'cid' => $conversationId,
        'sid' => $me,
        'body' => $body,
    ]);
    $msgId = (int)$pdo->lastInsertId();

    $pdo->prepare('UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = :id')
        ->execute(['id' => $conversationId]);

    return [
        'message' => [
            'id' => $msgId,
            'conversation_id' => $conversationId,
            'sender_id' => $me,
            'body' => $body,
            'created_at' => date('Y-m-d H:i:s'),
            'mine' => true,
        ],
        'other_user_id' => $conv['other_user_id'],
    ];
}

function openChatWithUser(int $contactUserId): array
{
    requireMessaging();
    $me = getCurrentUserId();
    if (!usersAreContacts($me, $contactUserId)) {
        fail('Ajoutez cet utilisateur via une demande acceptee.', 403);
    }

    $conversationId = ensureConversation($me, $contactUserId);
    $data = listChatMessages($conversationId);

    return $data;
}

function deleteChatMessage(int $messageId): void
{
    requireMessaging();
    $me = getCurrentUserId();
    $stmt = getPDO()->prepare(
        'SELECT id, conversation_id, sender_id, deleted_at
         FROM chat_messages WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $messageId]);
    $row = $stmt->fetch();
    if (!$row) {
        fail('Message introuvable.', 404);
    }
    if ((int)$row['sender_id'] !== $me) {
        fail('Vous ne pouvez supprimer que vos propres messages.', 403);
    }
    assertConversationAccess((int)$row['conversation_id'], $me, true);
    if ($row['deleted_at'] !== null) {
        return;
    }
    $upd = getPDO()->prepare(
        'UPDATE chat_messages SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id'
    );
    $upd->execute(['id' => $messageId]);
}

function hideChatConversation(int $conversationId): void
{
    requireMessaging();
    $me = getCurrentUserId();
    assertConversationAccess($conversationId, $me, true);
    $stmt = getPDO()->prepare(
        'INSERT INTO chat_conversation_hidden (user_id, conversation_id)
         VALUES (:uid, :cid)
         ON DUPLICATE KEY UPDATE hidden_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute(['uid' => $me, 'cid' => $conversationId]);
}

function getMessagingSummary(): array
{
    if (!messagingAvailable()) {
        tryInstallMessagingTables();
    }

    messagingAvailable(true);
    $enabled = messagingAvailable();
    if ($enabled) {
        ensureMessagingUserDeleteSchema();
    }

    return [
        'enabled' => $enabled,
        'pending_requests' => $enabled ? countPendingContactRequests() : 0,
    ];
}
