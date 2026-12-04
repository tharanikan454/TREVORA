<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    require_user(['admin']);
    $id = max(0, (int)($_GET['id'] ?? 0));
    $statement = $pdo->prepare('SELECT path,mime_type,status FROM upload_assets WHERE id=? LIMIT 1');
    $statement->execute([$id]);
    $asset = $statement->fetch();
    if (!$asset) json_response(['error' => 'Media upload was not found.'], 404);

    $paths = asset_storage_paths((string)$asset['path']);
    if (!$paths) json_response(['error' => 'Media path is invalid.'], 422);
    $file = (string)$asset['status'] === 'active' ? $paths['public'] : $paths['private'];
    if (!is_file($file)) json_response(['error' => 'The stored media file is unavailable.'], 404);

    header('Content-Type: ' . (string)$asset['mime_type']);
    header('Content-Length: ' . (string)filesize($file));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'Media preview could not be loaded.'], 500);
}
