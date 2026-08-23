<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    require_user();
    require_csrf();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['error' => 'Method not allowed.'], 405);
    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) json_response(['error' => 'Choose an image to upload.'], 422);
    $file = $_FILES['image'];
    if ((int)$file['error'] !== UPLOAD_ERR_OK) json_response(['error' => 'The image upload did not complete.'], 422);
    if ((int)$file['size'] > 5 * 1024 * 1024) json_response(['error' => 'Image must be 5 MB or smaller.'], 413);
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
    $category = $categoryMap[$requestedCategory] ?? 'profiles';
    $directory = dirname(__DIR__) . '/uploads/' . $category;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('Upload directory unavailable.');
    if (!move_uploaded_file((string)$file['tmp_name'], $directory . '/' . $name)) throw new RuntimeException('Upload move failed.');
    json_response(['url' => 'uploads/' . $category . '/' . $name, 'category' => $category], 201);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'The image could not be uploaded.'], 500);
}
