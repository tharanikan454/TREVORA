<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

function chat_state(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare('SELECT payload FROM user_states WHERE user_id=?');
    $statement->execute([$userId]);
    $state = json_decode((string)($statement->fetchColumn() ?: '{}'), true);
    return is_array($state) ? $state : [];
}

function save_chat_state(PDO $pdo, int $userId, array $state): void
{
    $payload = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false || strlen($payload) > 800000) json_response(['error' => 'Message history is too large.'], 413);
    $statement = $pdo->prepare('INSERT INTO user_states(user_id,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_at=CURRENT_TIMESTAMP');
    $statement->execute([$userId,$payload]);
}

try {
    $pdo = db();
    $user = require_user();
    $userId = (int)$user['id'];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $state = chat_state($pdo, $userId);
    $conversations = isset($state['conversations']) && is_array($state['conversations']) ? $state['conversations'] : [];
    if ($method === 'GET') {
        $conversationId = (string)($_GET['conversationId'] ?? $_GET['conversation_id'] ?? '');
        if ($conversationId === '') json_response(['conversations' => $conversations]);
        foreach ($conversations as $conversation) if ((string)($conversation['id'] ?? '') === $conversationId) json_response(['conversation' => $conversation, 'messages' => $conversation['messages'] ?? []]);
        json_response(['error' => 'Conversation was not found.'], 404);
    }
    if (!in_array($method, ['POST','DELETE'], true)) json_response(['error' => 'Method not allowed.'], 405);
    require_csrf();
    $data = json_input();
    if ($method === 'POST') {
        $text = trim((string)($data['message'] ?? $data['text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 2000) json_response(['error' => 'Enter a message containing no more than 2,000 characters.'], 422);
        $conversationId = trim((string)($data['conversationId'] ?? $data['conversation_id'] ?? '')) ?: 'c-' . bin2hex(random_bytes(5));
        $index = null;
        foreach ($conversations as $position => $conversation) if ((string)($conversation['id'] ?? '') === $conversationId) { $index = $position; break; }
        if ($index === null) {
            $conversations[] = ['id'=>$conversationId,'name'=>trim((string)($data['name'] ?? 'New conversation')) ?: 'New conversation','role'=>(string)($data['role'] ?? 'TREVORA member'),'messages'=>[]];
            $index = array_key_last($conversations);
        }
        $message = ['id'=>'msg-' . bin2hex(random_bytes(5)),'mine'=>true,'text'=>$text,'time'=>date('H:i'),'createdAt'=>date(DATE_ATOM)];
        $conversations[$index]['messages'][] = $message;
        $state['conversations'] = $conversations;
        save_chat_state($pdo,$userId,$state);
        log_activity($pdo,$userId,'message','Sent a TREVORA message.','messages',$conversationId);
        json_response(['success'=>true,'conversationId'=>$conversationId,'message'=>$message],201);
    }
    $messageId = (string)($data['id'] ?? $data['messageId'] ?? '');
    $conversationId = (string)($data['conversationId'] ?? $data['conversation_id'] ?? '');
    $changed = false;
    foreach ($conversations as &$conversation) {
        if ($conversationId !== '' && (string)($conversation['id'] ?? '') !== $conversationId) continue;
        $before = count($conversation['messages'] ?? []);
        $conversation['messages'] = array_values(array_filter($conversation['messages'] ?? [], fn(array $message): bool => (string)($message['id'] ?? '') !== $messageId || empty($message['mine'])));
        if (count($conversation['messages']) !== $before) $changed = true;
    }
    unset($conversation);
    if (!$changed) json_response(['error' => 'Message was not found or cannot be deleted.'], 404);
    $state['conversations'] = $conversations;
    save_chat_state($pdo,$userId,$state);
    json_response(['success'=>true]);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'Message request could not be completed.'], 500);
}
