<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $user = require_user();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $statement = $pdo->prepare('SELECT payload, updated_at FROM user_states WHERE user_id = ?');
        $statement->execute([$user['id']]);
        $row = $statement->fetch();
        json_response(['state' => $row ? json_decode((string)$row['payload'], true) : null, 'updatedAt' => $row['updated_at'] ?? null]);
    }
    require_csrf();
    $data = json_input();
    $state = $data['state'] ?? null;
    if (!is_array($state)) json_response(['error' => 'A valid state object is required.'], 422);
    $payload = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($payload === false || strlen($payload) > 800000) json_response(['error' => 'State payload is too large.'], 413);
    $statement = $pdo->prepare('INSERT INTO user_states (user_id, payload) VALUES (?, ?) ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = CURRENT_TIMESTAMP');
    $statement->execute([$user['id'], $payload]);
    json_response(['saved' => true]);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'Your account state could not be saved.'], 500);
}
