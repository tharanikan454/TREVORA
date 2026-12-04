<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $user = require_user();
    require_csrf();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method === 'DELETE') {
        $data = json_input();
        $assetId = max(0, (int)($data['assetId'] ?? $data['id'] ?? 0));
        $pdo->beginTransaction();
        $lookup = $pdo->prepare("SELECT id,path FROM upload_assets WHERE id=? AND user_id=? AND related_type IS NULL AND status='active' FOR UPDATE");
        $lookup->execute([$assetId, $user['id']]);
        $asset = $lookup->fetch();
        if (!$asset) { $pdo->rollBack(); json_response(['error' => 'Unused upload was not found or cannot be removed.'], 404); }
        if (!quarantine_asset_file((string)$asset['path'])) { $pdo->rollBack(); json_response(['error' => 'The unused upload could not be moved into protected storage.'], 500); }
        $statement = $pdo->prepare("UPDATE upload_assets SET status='deleted' WHERE id=?");
        $statement->execute([$assetId]);
        $pdo->commit();
        json_response(['success' => true]);
    }
    if ($method !== 'POST') json_response(['error' => 'Method not allowed.'], 405);
    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) json_response(['error' => 'Choose an image to upload.'], 422);
    $file = $_FILES['image'];
    if ((int)$file['error'] !== UPLOAD_ERR_OK) json_response(['error' => 'The image upload did not complete.'], 422);
    $limitMb = (int)platform_setting($pdo, 'upload_limit_mb', '5');
    if (!in_array($limitMb, [2,5,10], true)) $limitMb = 5;
    if ((int)$file['size'] > $limitMb * 1024 * 1024) json_response(['error' => 'Image must be ' . $limitMb . ' MB or smaller.'], 413);
    $quota = $pdo->prepare("SELECT COUNT(*) asset_count,COALESCE(SUM(byte_size),0) used_bytes,(SELECT COUNT(*) FROM upload_assets WHERE user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)) recent_count FROM upload_assets WHERE user_id=? AND status='active'");
    $quota->execute([$user['id'],$user['id']]);
    $usage = $quota->fetch() ?: [];
    if ((int)($usage['asset_count']??0) >= 100 || (int)($usage['used_bytes']??0) + (int)$file['size'] > 100 * 1024 * 1024) json_response(['error' => 'Your 100-file or 100 MB media quota has been reached. Remove unused uploads or contact support.'], 429);
    if ((int)($usage['recent_count']??0) >= 30) json_response(['error' => 'Upload limit reached for this hour. Please try again later.'], 429);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) json_response(['error' => 'Only JPG, PNG and WebP images are accepted.'], 415);
    $dimensions = @getimagesize((string)$file['tmp_name']);
    if (!$dimensions || (int)$dimensions[0] < 120 || (int)$dimensions[1] < 120) json_response(['error' => 'Image dimensions must be at least 120 × 120 pixels.'], 422);
    if ((int)$dimensions[0] > 7000 || (int)$dimensions[1] > 7000) json_response(['error' => 'Image dimensions are too large.'], 422);
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $requestedCategory = strtolower(trim((string)($_POST['category'] ?? 'profiles')));
    $categoryMap = [
        'profiles'=>'profiles','profile'=>'profiles','marketplace'=>'marketplace','accommodation'=>'accommodation','roommates'=>'accommodation',
        'services'=>'services','internships'=>'companies','companies'=>'companies','events'=>'events','gaming'=>'events',
        'rides'=>'marketplace','reports'=>'reports','support'=>'support',
    ];
    if (!isset($categoryMap[$requestedCategory])) json_response(['error' => 'Choose a valid upload category.'], 422);
    $category = $categoryMap[$requestedCategory];
    $allowedCategories = match ((string)$user['role']) {
        'student' => ['profiles','marketplace','services','accommodation','rides','events'],
        'company' => ['profiles','companies','accommodation'],
        'public' => ['profiles','accommodation'],
        'admin' => ['profiles','reports','support'],
        default => [],
    };
    if (!in_array($category, $allowedCategories, true)) json_response(['error' => 'Your account role cannot upload media for this category.'], 403);
    $directory = dirname(__DIR__) . '/uploads/' . $category;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('Upload directory unavailable.');
    $target = $directory . '/' . $name;
    if (!move_uploaded_file((string)$file['tmp_name'], $target)) throw new RuntimeException('Upload move failed.');
    $url = 'uploads/' . $category . '/' . $name;
    try {
        $statement = $pdo->prepare('INSERT INTO upload_assets(user_id,category,path,mime_type,byte_size,width,height) VALUES(?,?,?,?,?,?,?)');
        $statement->execute([$user['id'],$category,$url,$mime,(int)$file['size'],(int)$dimensions[0],(int)$dimensions[1]]);
    } catch (Throwable $databaseError) {
        if (is_file($target)) @unlink($target);
        throw $databaseError;
    }
    json_response(['url' => $url, 'category' => $category, 'assetId' => (int)$pdo->lastInsertId(), 'limitMb' => $limitMb], 201);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'The image could not be uploaded.'], 500);
}
