<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

const CHAT_MESSAGE_LIMIT = 2000;
const CHAT_PAGE_LIMIT = 100;
const CHAT_RATE_LIMIT_PER_MINUTE = 20;

function chat_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
}

function chat_excerpt(string $value, int $limit = 120): string
{
    if (chat_length($value) <= $limit) return $value;
    return (function_exists('mb_substr') ? mb_substr($value, 0, $limit - 1) : substr($value, 0, $limit - 1)) . '…';
}

function chat_assert_member(array $user): void
{
    if (!in_array((string)($user['role'] ?? ''), ['student', 'company', 'public'], true)) {
        json_response(['error' => 'Administrator accounts cannot participate in member conversations.'], 403);
    }
}

function chat_conversation_id(array $source): int
{
    return max(0, (int)($source['conversationId'] ?? $source['conversation_id'] ?? $source['id'] ?? 0));
}

function chat_message_text(array $source, bool $required = true): string
{
    $text = trim((string)($source['message'] ?? $source['text'] ?? $source['body'] ?? ''));
    if ($required && $text === '') json_response(['error' => 'Write a message before sending.'], 422);
    if ($text !== '' && chat_length($text) > CHAT_MESSAGE_LIMIT) {
        json_response(['error' => 'Messages can contain no more than 2,000 characters.'], 422);
    }
    return $text;
}

function chat_summary_select(): string
{
    return "SELECT c.*,
        l.title AS listing_title,l.module AS listing_module,l.category AS listing_category,
        l.location AS listing_location,l.status AS listing_status,
        owner.full_name AS owner_name,owner.email AS owner_email,owner.phone AS owner_phone,
        owner.role AS owner_role,owner.status AS owner_status,owner.profile_json AS owner_profile_json,
        interested.full_name AS interested_name,interested.email AS interested_email,
        interested.phone AS interested_phone,interested.role AS interested_role,
        interested.status AS interested_status,interested.profile_json AS interested_profile_json,
        (SELECT m.id FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message_id,
        (SELECT m.body FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message_body,
        (SELECT m.sender_user_id FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message_sender_id,
        (SELECT m.deleted_at FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message_deleted_at,
        (SELECT m.created_at FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_message_created_at,
        (SELECT COUNT(*) FROM chat_messages unread
            WHERE unread.conversation_id=c.id
              AND unread.sender_user_id<>?
              AND unread.deleted_at IS NULL
              AND unread.id > IF(c.owner_user_id=?,c.owner_last_read_message_id,c.interested_last_read_message_id)
        ) AS unread_count
        FROM chat_conversations c
        JOIN listings l ON l.id=c.listing_id
        JOIN users owner ON owner.id=c.owner_user_id
        JOIN users interested ON interested.id=c.interested_user_id";
}

function chat_find_summary(PDO $pdo, int $conversationId, int $userId, bool $lock = false): ?array
{
    $sql = chat_summary_select() . ' WHERE c.id=? LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
    $statement = $pdo->prepare($sql);
    $statement->execute([$userId, $userId, $conversationId]);
    $row = $statement->fetch();
    return $row ?: null;
}

function chat_participant_side(array $conversation, int $userId): string
{
    if ((int)$conversation['owner_user_id'] === $userId) return 'owner';
    if ((int)$conversation['interested_user_id'] === $userId) return 'interested';
    json_response(['error' => 'Conversation was not found.'], 404);
}

function chat_profile(array $conversation, string $side): array
{
    $decoded = json_decode((string)($conversation[$side . '_profile_json'] ?? '{}'), true);
    return is_array($decoded) ? $decoded : [];
}

function chat_other_member(array $conversation, int $userId): array
{
    $side = (int)$conversation['owner_user_id'] === $userId ? 'interested' : 'owner';
    $profile = chat_profile($conversation, $side);
    $emailVisible = !array_key_exists('emailVisible', $profile) || (bool)$profile['emailVisible'];
    $phoneVisible = !array_key_exists('phoneVisible', $profile) || (bool)$profile['phoneVisible'];
    $profileVisible = !array_key_exists('profileVisible', $profile) || (bool)$profile['profileVisible'];
    return [
        'id' => (int)$conversation[$side . '_user_id'],
        'name' => (string)$conversation[$side . '_name'],
        'role' => (string)$conversation[$side . '_role'],
        'status' => (string)$conversation[$side . '_status'],
        'email' => $emailVisible ? (string)$conversation[$side . '_email'] : null,
        'phone' => $phoneVisible ? ($conversation[$side . '_phone'] ?: null) : null,
        'emailVisible' => $emailVisible,
        'phoneVisible' => $phoneVisible,
        'address' => $profileVisible ? ($profile['address'] ?? null) : null,
        'university' => $profileVisible ? ($profile['university'] ?? null) : null,
        'companyName' => $profileVisible ? ($profile['companyName'] ?? null) : null,
        'designation' => $profileVisible ? ($profile['designation'] ?? null) : null,
        'photo' => $profileVisible ? ($profile['photo'] ?? null) : null,
    ];
}

function chat_format_message(array $message, int $userId): array
{
    $deleted = !empty($message['deleted_at']);
    $createdAt = (string)$message['created_at'];
    $timestamp = strtotime($createdAt) ?: time();
    return [
        'id' => (string)$message['id'],
        'conversationId' => (string)$message['conversation_id'],
        'senderId' => (int)$message['sender_user_id'],
        'mine' => (int)$message['sender_user_id'] === $userId,
        'text' => $deleted ? 'This message was removed.' : (string)$message['body'],
        'type' => (string)$message['message_type'],
        'deleted' => $deleted,
        'createdAt' => $createdAt,
        'time' => date('H:i', $timestamp),
    ];
}

function chat_format_conversation(array $conversation, int $userId): array
{
    $side = chat_participant_side($conversation, $userId);
    $other = chat_other_member($conversation, $userId);
    $leftAt = $conversation[$side . '_left_at'] ?? null;
    $lastDeleted = !empty($conversation['last_message_deleted_at']);
    $lastBody = $conversation['last_message_id'] === null
        ? ''
        : ($lastDeleted ? 'This message was removed.' : (string)$conversation['last_message_body']);
    return [
        'id' => (string)$conversation['id'],
        'conversationId' => (string)$conversation['id'],
        'name' => $other['name'],
        'role' => ucfirst((string)$other['role']) . ' member',
        'participantRole' => $side,
        'status' => (string)$conversation['status'],
        'left' => $leftAt !== null,
        'unread' => (int)($conversation['unread_count'] ?? 0),
        'unreadCount' => (int)($conversation['unread_count'] ?? 0),
        'lastMessage' => $conversation['last_message_id'] === null ? null : [
            'id' => (string)$conversation['last_message_id'],
            'text' => $lastBody,
            'mine' => (int)$conversation['last_message_sender_id'] === $userId,
            'deleted' => $lastDeleted,
            'createdAt' => $conversation['last_message_created_at'],
        ],
        'listing' => [
            'id' => (string)$conversation['listing_id'],
            'title' => (string)$conversation['listing_title'],
            'module' => (string)$conversation['listing_module'],
            'category' => (string)$conversation['listing_category'],
            'location' => $conversation['listing_location'] ?: null,
            'status' => (string)$conversation['listing_status'],
        ],
        'otherUser' => $other,
        'createdAt' => (string)$conversation['created_at'],
        'updatedAt' => (string)$conversation['updated_at'],
        'lastMessageAt' => (string)$conversation['last_message_at'],
    ];
}

function chat_total_unread(PDO $pdo, int $userId): int
{
    $statement = $pdo->prepare("SELECT COUNT(*)
        FROM chat_messages m
        JOIN chat_conversations c ON c.id=m.conversation_id
        WHERE m.sender_user_id<>?
          AND m.deleted_at IS NULL
          AND ((c.owner_user_id=? AND c.owner_left_at IS NULL AND m.id>c.owner_last_read_message_id)
            OR (c.interested_user_id=? AND c.interested_left_at IS NULL AND m.id>c.interested_last_read_message_id))");
    $statement->execute([$userId, $userId, $userId]);
    return (int)$statement->fetchColumn();
}

function chat_list_filter(int $userId, string $search): array
{
    $where = ["((c.owner_user_id=? AND c.owner_left_at IS NULL) OR (c.interested_user_id=? AND c.interested_left_at IS NULL))"];
    $params = [$userId, $userId];
    if ($search !== '') {
        $where[] = '(l.title LIKE ? OR owner.full_name LIKE ? OR interested.full_name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like);
    }
    return ['where' => implode(' AND ', $where), 'params' => $params];
}

function chat_list(PDO $pdo, int $userId, string $search, int $limit, int $offset): array
{
    $filter = chat_list_filter($userId, $search);
    $sql = chat_summary_select() . ' WHERE ' . $filter['where']
        . " ORDER BY c.last_message_at DESC,c.id DESC LIMIT {$limit} OFFSET {$offset}";
    $statement = $pdo->prepare($sql);
    $statement->execute(array_merge([$userId, $userId], $filter['params']));
    return array_map(fn(array $row): array => chat_format_conversation($row, $userId), $statement->fetchAll());
}

function chat_list_total(PDO $pdo, int $userId, string $search): int
{
    $filter = chat_list_filter($userId, $search);
    $statement = $pdo->prepare("SELECT COUNT(*)
        FROM chat_conversations c
        JOIN listings l ON l.id=c.listing_id
        JOIN users owner ON owner.id=c.owner_user_id
        JOIN users interested ON interested.id=c.interested_user_id
        WHERE {$filter['where']}");
    $statement->execute($filter['params']);
    return (int)$statement->fetchColumn();
}

function chat_messages(PDO $pdo, int $conversationId, int $userId, int $limit, int $beforeId): array
{
    $where = 'conversation_id=?';
    $params = [$conversationId];
    if ($beforeId > 0) {
        $where .= ' AND id<?';
        $params[] = $beforeId;
    }
    $fetchLimit = $limit + 1;
    $statement = $pdo->prepare("SELECT id,conversation_id,sender_user_id,body,message_type,deleted_at,created_at
        FROM chat_messages WHERE {$where} ORDER BY id DESC LIMIT {$fetchLimit}");
    $statement->execute($params);
    $rows = $statement->fetchAll();
    $hasMore = count($rows) > $limit;
    if ($hasMore) array_pop($rows);
    $rows = array_reverse($rows);
    return [
        'messages' => array_map(fn(array $row): array => chat_format_message($row, $userId), $rows),
        'hasMore' => $hasMore,
        'nextBeforeId' => $hasMore && $rows ? (string)$rows[0]['id'] : null,
    ];
}

function chat_validate_other_member(PDO $pdo, array $conversation, int $userId): array
{
    $otherId = (int)$conversation['owner_user_id'] === $userId
        ? (int)$conversation['interested_user_id']
        : (int)$conversation['owner_user_id'];
    $statement = $pdo->prepare('SELECT id,full_name,role,status FROM users WHERE id=? LIMIT 1');
    $statement->execute([$otherId]);
    $other = $statement->fetch();
    if (!$other || (string)$other['status'] !== 'active' || !in_array((string)$other['role'], ['student', 'company', 'public'], true)) {
        json_response(['error' => 'This member is not currently available for messaging.'], 409);
    }
    return $other;
}

function chat_insert_message(PDO $pdo, array $conversation, int $userId, string $text, ?string $clientToken): array
{
    $conversationId = (int)$conversation['id'];
    if ($clientToken !== null) {
        $existing = $pdo->prepare('SELECT id,conversation_id,sender_user_id,body,message_type,deleted_at,created_at FROM chat_messages WHERE conversation_id=? AND sender_user_id=? AND client_token=? LIMIT 1');
        $existing->execute([$conversationId, $userId, $clientToken]);
        $row = $existing->fetch();
        if ($row) return ['message' => chat_format_message($row, $userId), 'duplicate' => true];
    }

    $rate = $pdo->prepare('SELECT COUNT(*) FROM chat_messages WHERE sender_user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 MINUTE)');
    $rate->execute([$userId]);
    if ((int)$rate->fetchColumn() >= CHAT_RATE_LIMIT_PER_MINUTE) {
        json_response(['error' => 'You are sending messages too quickly. Wait a moment and try again.'], 429);
    }

    $insert = $pdo->prepare('INSERT INTO chat_messages (conversation_id,sender_user_id,body,client_token) VALUES (?,?,?,?)');
    $insert->execute([$conversationId, $userId, $text, $clientToken]);
    $messageId = (int)$pdo->lastInsertId();
    $side = chat_participant_side($conversation, $userId);
    $readColumn = $side === 'owner' ? 'owner_last_read_message_id' : 'interested_last_read_message_id';
    $readAtColumn = $side === 'owner' ? 'owner_last_read_at' : 'interested_last_read_at';
    $update = $pdo->prepare("UPDATE chat_conversations SET last_message_at=NOW(),{$readColumn}=?,{$readAtColumn}=NOW() WHERE id=?");
    $update->execute([$messageId, $conversationId]);

    $other = chat_validate_other_member($pdo, $conversation, $userId);
    $senderName = (int)$conversation['owner_user_id'] === $userId
        ? (string)$conversation['owner_name']
        : (string)$conversation['interested_name'];
    create_notification(
        $pdo,
        (int)$other['id'],
        'message',
        'New message from ' . $senderName,
        chat_excerpt($text),
        'messages',
        (string)$conversationId,
        'messages:' . $conversationId,
        'normal'
    );
    log_activity($pdo, $userId, 'message', 'Sent a message about ' . (string)$conversation['listing_title'] . '.', 'messages', (string)$conversationId);

    $message = $pdo->prepare('SELECT id,conversation_id,sender_user_id,body,message_type,deleted_at,created_at FROM chat_messages WHERE id=?');
    $message->execute([$messageId]);
    return ['message' => chat_format_message((array)$message->fetch(), $userId), 'duplicate' => false];
}

try {
    $pdo = db();
    $user = require_user();
    chat_assert_member($user);
    $userId = (int)$user['id'];
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'GET') {
        $conversationId = chat_conversation_id($_GET);
        if ($conversationId > 0) {
            $conversation = chat_find_summary($pdo, $conversationId, $userId);
            if (!$conversation) json_response(['error' => 'Conversation was not found.'], 404);
            chat_participant_side($conversation, $userId);
            $limit = min(CHAT_PAGE_LIMIT, max(1, (int)($_GET['limit'] ?? 50)));
            $beforeId = max(0, (int)($_GET['beforeId'] ?? $_GET['before_id'] ?? 0));
            $page = chat_messages($pdo, $conversationId, $userId, $limit, $beforeId);
            json_response([
                'conversation' => chat_format_conversation($conversation, $userId),
                'messages' => $page['messages'],
                'hasMore' => $page['hasMore'],
                'nextBeforeId' => $page['nextBeforeId'],
                'unreadCount' => chat_total_unread($pdo, $userId),
            ]);
        }
        $search = trim((string)($_GET['q'] ?? $_GET['search'] ?? ''));
        if (chat_length($search) > 100) json_response(['error' => 'Conversation search is too long.'], 422);
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 30)));
        $offset = min(5000, max(0, (int)($_GET['offset'] ?? 0)));
        $conversations = chat_list($pdo, $userId, $search, $limit, $offset);
        $count = count($conversations);
        $total = chat_list_total($pdo, $userId, $search);
        $hasMore = $count > 0 && $offset + $count < $total;
        json_response([
            'conversations' => $conversations,
            'count' => $count,
            'total' => $total,
            'hasMore' => $hasMore,
            'nextOffset' => $hasMore ? $offset + $count : null,
            'unreadCount' => chat_total_unread($pdo, $userId),
        ]);
    }

    if (!in_array($method, ['POST', 'DELETE'], true)) {
        header('Allow: GET, POST, DELETE');
        json_response(['error' => 'Method not allowed.'], 405);
    }
    require_csrf();
    $data = json_input();
    $action = strtolower(trim((string)($data['action'] ?? '')));

    if ($method === 'POST' && $action === '') {
        $action = !empty($data['listingId']) || !empty($data['listing_id']) ? 'start' : 'send';
    }
    if ($method === 'DELETE' && $action === '') {
        $action = !empty($data['messageId']) || !empty($data['message_id']) ? 'delete_message' : 'leave';
    }

    if ($method === 'POST' && $action === 'start') {
        $listingId = max(0, (int)($data['listingId'] ?? $data['listing_id'] ?? 0));
        if ($listingId < 1) json_response(['error' => 'Choose a valid listing before contacting its owner.'], 422);
        $text = chat_message_text($data, false);
        $clientToken = trim((string)($data['clientToken'] ?? $data['client_token'] ?? '')) ?: null;
        if ($clientToken !== null && !preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $clientToken)) {
            json_response(['error' => 'Invalid message request token.'], 422);
        }

        $pdo->beginTransaction();
        $listingQuery = $pdo->prepare("SELECT l.id,l.user_id,l.title,l.status,u.full_name,u.role,u.status AS owner_status
            FROM listings l JOIN users u ON u.id=l.user_id WHERE l.id=? LIMIT 1 FOR UPDATE");
        $listingQuery->execute([$listingId]);
        $listing = $listingQuery->fetch();
        if (!$listing || (string)$listing['status'] !== 'active' || (string)$listing['owner_status'] !== 'active') {
            $pdo->rollBack();
            json_response(['error' => 'This listing is no longer available for new conversations.'], 404);
        }
        $ownerId = (int)$listing['user_id'];
        if ($ownerId === $userId) {
            $pdo->rollBack();
            json_response(['error' => 'You cannot start a conversation with yourself.'], 422);
        }
        if (!in_array((string)$listing['role'], ['student', 'company', 'public'], true)) {
            $pdo->rollBack();
            json_response(['error' => 'This listing owner cannot receive member messages.'], 409);
        }

        $find = $pdo->prepare('SELECT id,owner_left_at,interested_left_at FROM chat_conversations WHERE listing_id=? AND interested_user_id=? LIMIT 1 FOR UPDATE');
        $find->execute([$listingId, $userId]);
        $existing = $find->fetch();
        $created = false;
        if ($existing) {
            if ($existing['owner_left_at'] !== null) {
                $pdo->rollBack();
                json_response(['error' => 'The listing owner has left this conversation and is not available here.'], 409);
            }
            $conversationId = (int)$existing['id'];
            $restore = $pdo->prepare("UPDATE chat_conversations SET status='active',interested_left_at=NULL WHERE id=?");
            $restore->execute([$conversationId]);
        } else {
            $insert = $pdo->prepare('INSERT INTO chat_conversations (listing_id,owner_user_id,interested_user_id,interested_last_read_at) VALUES (?,?,?,NOW())');
            $insert->execute([$listingId, $ownerId, $userId]);
            $conversationId = (int)$pdo->lastInsertId();
            $created = true;
            log_activity($pdo, $userId, 'conversation_started', 'Started a conversation about ' . (string)$listing['title'] . '.', 'messages', (string)$conversationId);
        }
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) throw new RuntimeException('Created conversation could not be loaded.');
        $sendResult = null;
        if ($text !== '') $sendResult = chat_insert_message($pdo, $conversation, $userId, $text, $clientToken);
        $pdo->commit();
        $fresh = chat_find_summary($pdo, $conversationId, $userId);
        json_response([
            'success' => true,
            'created' => $created,
            'conversationId' => (string)$conversationId,
            'conversation' => chat_format_conversation((array)$fresh, $userId),
            'message' => $sendResult['message'] ?? null,
            'duplicate' => $sendResult['duplicate'] ?? false,
            'unreadCount' => chat_total_unread($pdo, $userId),
        ], $created ? 201 : 200);
    }

    if ($method === 'POST' && $action === 'send') {
        $conversationId = chat_conversation_id($data);
        if ($conversationId < 1) json_response(['error' => 'Choose a conversation before sending.'], 422);
        $text = chat_message_text($data);
        $clientToken = trim((string)($data['clientToken'] ?? $data['client_token'] ?? '')) ?: null;
        if ($clientToken !== null && !preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $clientToken)) {
            json_response(['error' => 'Invalid message request token.'], 422);
        }
        $pdo->beginTransaction();
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) {
            $pdo->rollBack();
            json_response(['error' => 'Conversation was not found.'], 404);
        }
        $side = chat_participant_side($conversation, $userId);
        if ((string)$conversation['status'] !== 'active') {
            $pdo->rollBack();
            json_response(['error' => 'This conversation is closed.'], 409);
        }
        if ($conversation[$side . '_left_at'] !== null) {
            $pdo->rollBack();
            json_response(['error' => 'Reopen this conversation before sending a new message.'], 409);
        }
        $otherSide = $side === 'owner' ? 'interested' : 'owner';
        if ($conversation[$otherSide . '_left_at'] !== null) {
            $pdo->rollBack();
            json_response(['error' => 'The other member has left this conversation.'], 409);
        }
        chat_validate_other_member($pdo, $conversation, $userId);
        $result = chat_insert_message($pdo, $conversation, $userId, $text, $clientToken);
        $pdo->commit();
        json_response([
            'success' => true,
            'conversationId' => (string)$conversationId,
            'message' => $result['message'],
            'duplicate' => $result['duplicate'],
            'unreadCount' => chat_total_unread($pdo, $userId),
        ], $result['duplicate'] ? 200 : 201);
    }

    if ($method === 'POST' && $action === 'mark_read') {
        $conversationId = chat_conversation_id($data);
        if ($conversationId < 1) json_response(['error' => 'Choose a valid conversation.'], 422);
        $pdo->beginTransaction();
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) {
            $pdo->rollBack();
            json_response(['error' => 'Conversation was not found.'], 404);
        }
        $side = chat_participant_side($conversation, $userId);
        $last = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE conversation_id=?');
        $last->execute([$conversationId]);
        $lastMessageId = (int)$last->fetchColumn();
        $idColumn = $side === 'owner' ? 'owner_last_read_message_id' : 'interested_last_read_message_id';
        $atColumn = $side === 'owner' ? 'owner_last_read_at' : 'interested_last_read_at';
        $mark = $pdo->prepare("UPDATE chat_conversations SET {$idColumn}=?,{$atColumn}=NOW() WHERE id=?");
        $mark->execute([$lastMessageId, $conversationId]);
        $notifications = $pdo->prepare("UPDATE notifications SET is_read=1,read_at=COALESCE(read_at,NOW())
            WHERE user_id=? AND related_module='messages' AND related_id=? AND is_deleted=0 AND is_read=0");
        $notifications->execute([$userId, (string)$conversationId]);
        $pdo->commit();
        json_response(['success' => true, 'conversationId' => (string)$conversationId, 'unreadCount' => chat_total_unread($pdo, $userId)]);
    }

    if ($method === 'POST' && $action === 'reopen') {
        $conversationId = chat_conversation_id($data);
        if ($conversationId < 1) json_response(['error' => 'Choose a valid conversation.'], 422);
        $pdo->beginTransaction();
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) {
            $pdo->rollBack();
            json_response(['error' => 'Conversation was not found.'], 404);
        }
        $side = chat_participant_side($conversation, $userId);
        chat_validate_other_member($pdo, $conversation, $userId);
        $column = $side === 'owner' ? 'owner_left_at' : 'interested_left_at';
        $reopen = $pdo->prepare("UPDATE chat_conversations SET status='active',{$column}=NULL WHERE id=?");
        $reopen->execute([$conversationId]);
        $pdo->commit();
        $fresh = chat_find_summary($pdo, $conversationId, $userId);
        json_response(['success' => true, 'conversation' => chat_format_conversation((array)$fresh, $userId)]);
    }

    if ($method === 'DELETE' && $action === 'delete_message') {
        $conversationId = chat_conversation_id($data);
        $messageId = max(0, (int)($data['messageId'] ?? $data['message_id'] ?? 0));
        if ($conversationId < 1 || $messageId < 1) json_response(['error' => 'Choose a valid message to delete.'], 422);
        $pdo->beginTransaction();
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) {
            $pdo->rollBack();
            json_response(['error' => 'Conversation was not found.'], 404);
        }
        chat_participant_side($conversation, $userId);
        $message = $pdo->prepare('SELECT id,sender_user_id,deleted_at FROM chat_messages WHERE id=? AND conversation_id=? LIMIT 1 FOR UPDATE');
        $message->execute([$messageId, $conversationId]);
        $row = $message->fetch();
        if (!$row || (int)$row['sender_user_id'] !== $userId) {
            $pdo->rollBack();
            json_response(['error' => 'Message was not found or does not belong to you.'], 404);
        }
        if ($row['deleted_at'] !== null) {
            $pdo->rollBack();
            json_response(['error' => 'This message was already removed.'], 409);
        }
        $delete = $pdo->prepare("UPDATE chat_messages SET body='',deleted_at=NOW() WHERE id=? AND sender_user_id=?");
        $delete->execute([$messageId, $userId]);
        log_activity($pdo, $userId, 'message_deleted', 'Removed one of your messages.', 'messages', (string)$conversationId);
        $pdo->commit();
        json_response(['success' => true, 'conversationId' => (string)$conversationId, 'messageId' => (string)$messageId]);
    }

    if ($method === 'DELETE' && $action === 'leave') {
        $conversationId = chat_conversation_id($data);
        if ($conversationId < 1) json_response(['error' => 'Choose a valid conversation.'], 422);
        $pdo->beginTransaction();
        $conversation = chat_find_summary($pdo, $conversationId, $userId, true);
        if (!$conversation) {
            $pdo->rollBack();
            json_response(['error' => 'Conversation was not found.'], 404);
        }
        $side = chat_participant_side($conversation, $userId);
        $column = $side === 'owner' ? 'owner_left_at' : 'interested_left_at';
        $leave = $pdo->prepare("UPDATE chat_conversations SET {$column}=NOW() WHERE id=?");
        $leave->execute([$conversationId]);
        $notifications = $pdo->prepare("UPDATE notifications SET is_read=1,read_at=COALESCE(read_at,NOW())
            WHERE user_id=? AND related_module='messages' AND related_id=? AND is_deleted=0 AND is_read=0");
        $notifications->execute([$userId, (string)$conversationId]);
        log_activity($pdo, $userId, 'conversation_left', 'Left a member conversation.', 'messages', (string)$conversationId);
        $pdo->commit();
        json_response(['success' => true, 'conversationId' => (string)$conversationId, 'unreadCount' => chat_total_unread($pdo, $userId)]);
    }

    json_response(['error' => 'Unsupported message action.'], 422);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Message request could not be completed.'], 500);
}
