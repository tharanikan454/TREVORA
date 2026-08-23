<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $row = $pdo->query("SELECT id, title, message, notice_type, priority, published_at FROM notices WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY is_pinned DESC, published_at DESC LIMIT 1")->fetch();
        json_response(['notice' => $row ?: null]);
    }
    require_csrf();
    $user = require_user(['admin']);
    $data = json_input();
    $title = trim((string)($data['title'] ?? ''));
    $message = trim((string)($data['message'] ?? ''));
    if ($title === '' || $message === '') json_response(['error' => 'Notice title and message are required.'], 422);
    $pdo->beginTransaction();
    $pdo->exec('UPDATE notices SET is_pinned = 0');
    $insert = $pdo->prepare('INSERT INTO notices (title, message, notice_type, priority, is_active, is_pinned, created_by) VALUES (?, ?, ?, ?, 1, 1, ?)');
    $insert->execute([$title, $message, (string)($data['type'] ?? 'General'), (string)($data['priority'] ?? 'Normal'), $user['id']]);
    $pdo->commit();
    json_response(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Notice request could not be completed.'], 500);
}
