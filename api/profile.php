<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $sessionUser = require_user();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $statement = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $statement->execute([(int)$sessionUser['id']]);
        $row = $statement->fetch();
        if (!$row) json_response(['error' => 'Profile was not found.'], 404);

        $countStatement = $pdo->prepare("SELECT module, COUNT(*) AS total FROM listings WHERE user_id = ? AND status <> 'deleted' GROUP BY module");
        $countStatement->execute([(int)$sessionUser['id']]);
        $counts = [];
        foreach ($countStatement->fetchAll() as $count) $counts[(string)$count['module']] = (int)$count['total'];

        $activityStatement = $pdo->prepare('SELECT id, activity_type, description, related_module, related_id, created_at FROM activity_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 40');
        $activityStatement->execute([(int)$sessionUser['id']]);

        $reviewStatement = $pdo->prepare('SELECT r.id, r.rating, r.comment, r.related_module, r.related_id, r.created_at, u.full_name AS reviewer_name FROM reviews r JOIN users u ON u.id = r.reviewer_user_id WHERE r.reviewed_user_id = ? ORDER BY r.created_at DESC LIMIT 40');
        $reviewStatement->execute([(int)$sessionUser['id']]);
        $reviews = $reviewStatement->fetchAll();
        $rating = count($reviews) ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 0;

        json_response([
            'profile' => public_user($row),
            'counts' => $counts,
            'activity' => $activityStatement->fetchAll(),
            'reviews' => $reviews,
            'rating' => $rating,
            'reviewCount' => count($reviews),
        ]);
    }

    if ($method !== 'PUT' && $method !== 'POST') json_response(['error' => 'Method not allowed.'], 405);
    require_csrf();
    $data = json_input();
    $action = (string)($data['action'] ?? 'update');
    $userId = (int)$sessionUser['id'];

    $rowStatement = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $rowStatement->execute([$userId]);
    $current = $rowStatement->fetch();
    if (!$current) json_response(['error' => 'Profile was not found.'], 404);

    if ($action === 'change_password') {
        $currentPassword = (string)($data['currentPassword'] ?? '');
        $newPassword = (string)($data['newPassword'] ?? '');
        if (!password_verify($currentPassword, (string)$current['password_hash'])) json_response(['error' => 'Current password is incorrect.'], 422);
        if (strlen($newPassword) < 8) json_response(['error' => 'New password must contain at least 8 characters.'], 422);
        $statement = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $statement->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        log_activity($pdo, $userId, 'security', 'Changed account password.');
        create_notification($pdo, $userId, 'system', 'Password changed', 'Your TREVORA password was changed successfully.', 'profile', null, 'profile:security', 'important');
        json_response(['success' => true]);
    }

    if ($action === 'deactivate' || $action === 'delete_account') {
        if ((string)$sessionUser['role'] === 'admin') json_response(['error' => 'Administrator accounts cannot disable themselves. Create a protected administrator transfer workflow first.'], 403);
        $password = (string)($data['password'] ?? '');
        if (!password_verify($password, (string)$current['password_hash'])) json_response(['error' => 'Password confirmation is incorrect.'], 422);
        $newStatus = $action === 'delete_account' ? 'deactivated' : 'suspended';
        $profile = json_decode((string)$current['profile_json'], true);
        if (!is_array($profile)) $profile = [];
        $profile['accountAction'] = $action;
        $profile['accountActionAt'] = date(DATE_ATOM);
        $pdo->beginTransaction();
        $assetStatement = $pdo->prepare("SELECT id,path FROM upload_assets WHERE user_id=? AND status='active' FOR UPDATE");
        $assetStatement->execute([$userId]);
        foreach ($assetStatement->fetchAll() as $asset) {
            if (!quarantine_asset_file((string)$asset['path'])) throw new RuntimeException('Account media could not be secured.');
        }
        $pdo->prepare("UPDATE listings SET status='hidden' WHERE user_id=? AND status='active'")->execute([$userId]);
        $pdo->prepare("UPDATE upload_assets SET status='quarantined' WHERE user_id=? AND status='active'")->execute([$userId]);
        $statement = $pdo->prepare('UPDATE users SET status = ?, profile_json = ? WHERE id = ?');
        $statement->execute([$newStatus, json_encode($profile, JSON_UNESCAPED_UNICODE), $userId]);
        log_activity($pdo, $userId, 'security', $action === 'delete_account' ? 'Requested account deletion.' : 'Deactivated account access.', 'profile');
        $pdo->commit();
        $_SESSION = [];
        session_destroy();
        json_response(['success' => true, 'signedOut' => true]);
    }

    if ($action !== 'update') json_response(['error' => 'Unsupported profile action.'], 400);

    $name = trim((string)($data['name'] ?? $current['full_name']));
    $email = strtolower(trim((string)($data['email'] ?? $current['email'])));
    $phone = trim((string)($data['phone'] ?? ($current['phone'] ?? '')));
    if ($name === '') json_response(['error' => 'Full name is required.'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Enter a valid email address.'], 422);
    if (mb_strlen($name)>160 || mb_strlen($email)>190 || mb_strlen($phone)>40) json_response(['error' => 'One or more profile fields are too long.'], 422);
    $pdo->beginTransaction();
    $lockStatement = $pdo->prepare('SELECT * FROM users WHERE id=? LIMIT 1 FOR UPDATE');
    $lockStatement->execute([$userId]);
    $current = $lockStatement->fetch();
    if (!$current) { $pdo->rollBack(); json_response(['error' => 'Profile was not found.'], 404); }
    $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
    $emailCheck->execute([$email, $userId]);
    if ($emailCheck->fetch()) json_response(['error' => 'That email address is already used by another account.'], 409);

    $existingProfile = json_decode((string)$current['profile_json'], true);
    if (!is_array($existingProfile)) $existingProfile = [];
    $oldPhoto = trim((string)($existingProfile['photo'] ?? ''));
    $newPhoto = array_key_exists('photo', $data) ? trim((string)$data['photo']) : $oldPhoto;
    $photoAssetId = max(0, (int)($data['photoAssetId'] ?? 0));
    if ($newPhoto !== $oldPhoto && $newPhoto !== '') {
        if ($photoAssetId <= 0) json_response(['error' => 'The selected profile photo is missing its verified upload reference.'], 422);
        $assetStatement = $pdo->prepare("SELECT id,path,category FROM upload_assets WHERE id=? AND user_id=? AND status='active' AND related_type IS NULL LIMIT 1 FOR UPDATE");
        $assetStatement->execute([$photoAssetId,$userId]);
        $asset = $assetStatement->fetch();
        if (!$asset || (string)$asset['path'] !== $newPhoto || (string)$asset['category'] !== 'profiles') json_response(['error' => 'The selected profile upload is not available.'], 422);
    }
    $allowedFields = ['university','faculty','department','semester','studentId','dateOfBirth','address','bio','skills','photo','companyName','designation','industry','website','companyLogo','phoneVisible','emailVisible','profileVisible','activityVisible'];
    foreach ($allowedFields as $field) {
        if (array_key_exists($field, $data)) $existingProfile[$field] = $data[$field];
    }
    $existingProfile['name'] = $name;
    $statement = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, profile_json = ? WHERE id = ?');
    $statement->execute([$name, $email, $phone !== '' ? $phone : null, json_encode($existingProfile, JSON_UNESCAPED_UNICODE), $userId]);
    if ($newPhoto !== $oldPhoto) {
        if ($oldPhoto !== '') {
            $oldAsset=$pdo->prepare("SELECT path FROM upload_assets WHERE user_id=? AND path=? AND related_type='profile' FOR UPDATE");$oldAsset->execute([$userId,$oldPhoto]);$oldAssetRow=$oldAsset->fetch();
            if($oldAssetRow&&!quarantine_asset_file((string)$oldAssetRow['path']))throw new RuntimeException('Previous profile media could not be secured.');
            $pdo->prepare("UPDATE upload_assets SET status='deleted' WHERE user_id=? AND path=? AND related_type='profile'")->execute([$userId,$oldPhoto]);
        }
        if ($photoAssetId > 0) {
            $attach=$pdo->prepare("UPDATE upload_assets SET related_type='profile',related_id=? WHERE id=? AND user_id=? AND status='active' AND related_type IS NULL");
            $attach->execute([(string)$userId,$photoAssetId,$userId]);
            if($attach->rowCount()!==1)throw new RuntimeException('Profile upload attachment changed before it could be saved.');
        }
    }
    log_activity($pdo, $userId, 'profile', 'Updated profile information.', 'profile');
    $pdo->commit();

    $freshStatement = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $freshStatement->execute([$userId]);
    $fresh = $freshStatement->fetch();
    $_SESSION['user'] = public_user($fresh);
    $_SESSION['name'] = (string)$fresh['full_name'];
    $_SESSION['profile_photo'] = (string)($_SESSION['user']['profile']['photo'] ?? '');
    json_response(['success' => true, 'profile' => $_SESSION['user']]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Profile request could not be completed. Please try again.'], 500);
}
