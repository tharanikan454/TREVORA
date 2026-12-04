<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $enabled = platform_setting($pdo, 'opening_notices_enabled', '1') === '1';
        if (!$enabled) json_response(['enabled' => false, 'notice' => null]);
        $row = $pdo->query("SELECT id, title, message, notice_type, priority, published_at FROM notices WHERE is_active = 1 AND published_at <= NOW() AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY is_pinned DESC, published_at DESC LIMIT 1")->fetch();
        json_response(['enabled' => true, 'notice' => $row ?: null]);
    }
    json_response(['error' => 'Use Admin Opening Notices for audited notice changes.'], 405);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Notice request could not be completed.'], 500);
}
