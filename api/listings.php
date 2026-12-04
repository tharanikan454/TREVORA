<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $user = require_user();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        $viewAllowed = match ($user['role']) {
            'student' => ['marketplace','services','internships','accommodation','roommates','rides','gaming','events'],
            'company', 'public' => ['internships','accommodation'],
            'admin' => ['marketplace','services','internships','accommodation','roommates','rides','gaming','events'],
            default => [],
        };
        $requestedModule = trim((string)($_GET['module'] ?? ''));
        if ($requestedModule !== '' && !in_array($requestedModule, $viewAllowed, true)) {
            json_response(['error' => 'Your account role cannot access this module.'], 403);
        }
        $selectedModules = $requestedModule !== '' ? [$requestedModule] : $viewAllowed;
        if ($selectedModules === []) json_response(['listings' => []]);
        $placeholders = implode(',', array_fill(0, count($selectedModules), '?'));
        $where = [$user['role'] === 'admin' ? "l.status <> 'deleted'" : "l.status = 'active'", "u.status = 'active'", "l.module IN ({$placeholders})"];
        $params = [(int)$user['id'], ...$selectedModules];
        $id = max(0, (int)($_GET['id'] ?? 0));
        $search = trim((string)($_GET['q'] ?? $_GET['search'] ?? ''));
        if ($id > 0) { $where[] = 'l.id = ?'; $params[] = $id; }
        if ($search !== '') {
            $where[] = '(l.title LIKE ? OR l.description LIKE ? OR l.category LIKE ? OR l.location LIKE ?)';
            $needle = '%' . $search . '%';
            array_push($params, $needle, $needle, $needle, $needle);
        }
        $limit = $id > 0 ? 1 : 100;
        $statement = $pdo->prepare("SELECT l.id, l.user_id, l.module, l.category, l.title, l.description, l.price, l.location, l.image_path AS image, l.status, l.created_at, l.updated_at, u.full_name AS owner, u.role AS owner_role, u.email AS owner_email, u.phone AS owner_phone, u.profile_json AS owner_profile_json, (l.user_id = ?) AS is_owned FROM listings l JOIN users u ON u.id = l.user_id WHERE " . implode(' AND ', $where) . " ORDER BY l.created_at DESC LIMIT {$limit}");
        $statement->execute($params);
        $rows = $statement->fetchAll();
        foreach ($rows as &$row) {
            $ownerProfile = json_decode((string)($row['owner_profile_json'] ?? '{}'), true);
            if (!is_array($ownerProfile)) $ownerProfile = [];
            $isOwner = (int)($row['is_owned'] ?? 0) === 1;
            $isAdmin = (string)$user['role'] === 'admin';
            $phoneVisible = $isOwner || $isAdmin || !array_key_exists('phoneVisible', $ownerProfile) || (bool)$ownerProfile['phoneVisible'];
            $emailVisible = $isOwner || $isAdmin || !array_key_exists('emailVisible', $ownerProfile) || (bool)$ownerProfile['emailVisible'];
            $profileVisible = $isOwner || $isAdmin || !array_key_exists('profileVisible', $ownerProfile) || (bool)$ownerProfile['profileVisible'];
            $row['owner_phone'] = $phoneVisible ? (string)($row['owner_phone'] ?? '') : '';
            $row['owner_email'] = $emailVisible ? (string)($row['owner_email'] ?? '') : '';
            $row['owner_phone_hidden'] = !$phoneVisible;
            $row['owner_email_hidden'] = !$emailVisible;
            $row['owner_organization'] = $profileVisible ? (string)($ownerProfile['companyName'] ?? $ownerProfile['university'] ?? '') : '';
            $row['owner_bio'] = $profileVisible ? (string)($ownerProfile['bio'] ?? '') : '';
            $row['owner_photo'] = $profileVisible ? (string)($ownerProfile['photo'] ?? $ownerProfile['companyLogo'] ?? '') : '';
            // Prefer the voluntarily published listing meeting area, then the visible profile address.
            // Never expose or infer live GPS data.
            $listingLocation = trim((string)($row['location'] ?? ''));
            $profileLocation = $profileVisible ? trim((string)($ownerProfile['address'] ?? '')) : '';
            $row['owner_location'] = $listingLocation !== '' ? $listingLocation : $profileLocation;
            unset($row['owner_profile_json']);
        }
        unset($row);
        if ($id > 0) {
            if (!$rows) json_response(['error' => 'Listing was not found.'], 404);
            json_response(['listing' => $rows[0]]);
        }
        json_response(['listings' => $rows]);
    }
    require_csrf();
    if ($method === 'POST') {
        $data = json_input();
        $module = trim((string)($data['module'] ?? ''));
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $allowed = match ((string)$user['role']) {
            'student' => ['marketplace','services','accommodation','roommates','rides','gaming','events'],
            'company' => ['internships','accommodation'],
            'public' => ['accommodation'],
            default => [],
        };
        if (!in_array($module, $allowed, true)) json_response(['error' => 'Your role cannot publish in this module.'], 403);
        if ($title === '' || $description === '') json_response(['error' => 'Title and description are required.'], 422);
        if (mb_strlen($title) > 220 || mb_strlen($description) > 5000) json_response(['error' => 'The listing title or description is too long.'], 422);
        $category = trim((string)($data['category'] ?? 'Other'));
        $price = trim((string)($data['price'] ?? ''));
        $location = trim((string)($data['location'] ?? ''));
        if ($category === '' || mb_strlen($category) > 80 || mb_strlen($price) > 80 || mb_strlen($location) > 180) json_response(['error' => 'One or more listing fields are too long or invalid.'], 422);
        $image = trim((string)($data['image'] ?? ''));
        $assetId = max(0, (int)($data['assetId'] ?? 0));
        $expectedAssetCategory = match ($module) {
            'internships' => 'companies',
            'roommates', 'accommodation' => 'accommodation',
            'gaming', 'events' => 'events',
            'rides' => 'marketplace',
            default => $module,
        };
        $pdo->beginTransaction();
        if ($assetId > 0) {
            $assetStatement = $pdo->prepare("SELECT id,path,category FROM upload_assets WHERE id=? AND user_id=? AND status='active' AND related_type IS NULL LIMIT 1 FOR UPDATE");
            $assetStatement->execute([$assetId, $user['id']]);
            $asset = $assetStatement->fetch();
            if (!$asset || (string)$asset['path'] !== $image || (string)$asset['category'] !== $expectedAssetCategory) {
                $pdo->rollBack();
                json_response(['error' => 'The selected upload is not available for this listing or module.'], 422);
            }
        } elseif ($image !== '') {
            $pdo->rollBack();
            json_response(['error' => 'Uploaded listing images must include a verified asset reference.'], 422);
        }
        $statement = $pdo->prepare('INSERT INTO listings (user_id, module, category, title, description, price, location, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $module, $category, $title, $description, $price, $location, $image]);
        $listingId = (int)$pdo->lastInsertId();
        if ($assetId > 0) {
            $attach = $pdo->prepare("UPDATE upload_assets SET related_type='listing',related_id=? WHERE id=? AND user_id=? AND status='active' AND related_type IS NULL");
            $attach->execute([(string)$listingId,$assetId,$user['id']]);
            if ($attach->rowCount() !== 1) throw new RuntimeException('Upload attachment changed before the listing could be published.');
        }
        log_activity($pdo, (int)$user['id'], 'listing_created', 'Created ' . $module . ' listing: ' . $title . '.', $module, (string)$listingId);
        create_notification($pdo, (int)$user['id'], 'system', 'Listing published', $title . ' is now live in ' . ucfirst($module) . '.', $module, (string)$listingId, $module . ':' . $listingId);
        $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND status='active'")->fetchAll();
        foreach ($admins as $admin) create_notification($pdo, (int)$admin['id'], 'system', 'New ' . ucfirst((string)$user['role']) . ' upload', $title . ' was published in ' . ucfirst($module) . ' and is available in Content Management.', 'admin-content', (string)$listingId, 'admin-content:' . $listingId, 'normal');
        $pdo->commit();
        json_response(['success' => true, 'id' => $listingId], 201);
    }
    if ($method === 'PUT' || $method === 'PATCH') {
        $data = json_input();
        $id = (int)($data['id'] ?? $_GET['id'] ?? 0);
        $lookup = $pdo->prepare('SELECT * FROM listings WHERE id = ? AND status <> \'deleted\' LIMIT 1');
        $lookup->execute([$id]);
        $current = $lookup->fetch();
        if (!$current) json_response(['error' => 'Listing was not found.'], 404);
        if ($user['role'] === 'admin') json_response(['error' => 'Use Admin Content Management for audited content changes.'], 403);
        if ((int)$current['user_id'] !== (int)$user['id']) json_response(['error' => 'You can update only your own listing.'], 403);
        if ((string)$current['status'] === 'hidden') json_response(['error' => 'This listing is locked for administrator review. Contact support if you need help.'], 423);
        $action = (string)($data['action'] ?? 'update');
        if ($action === 'status' || $action === 'listing_status') {
            $allowedStatuses = ['active','sold','closed'];
            $status = (string)($data['status'] ?? '');
            if (!in_array($status, $allowedStatuses, true)) json_response(['error' => 'Choose a valid listing status.'], 422);
            $statement = $pdo->prepare('UPDATE listings SET status = ? WHERE id = ?');
            $statement->execute([$status, $id]);
            log_activity($pdo, (int)$user['id'], 'listing_status', 'Changed a listing status to ' . $status . '.', (string)$current['module'], (string)$id);
            json_response(['success' => true, 'status' => $status]);
        }
        if ($action !== 'update') json_response(['error' => 'Unsupported listing action.'], 400);
        $title = trim((string)($data['title'] ?? $current['title']));
        $description = trim((string)($data['description'] ?? $current['description']));
        if ($title === '' || $description === '') json_response(['error' => 'Title and description are required.'], 422);
        $category = trim((string)($data['category'] ?? $current['category']));
        $price = trim((string)($data['price'] ?? $current['price']));
        $location = trim((string)($data['location'] ?? $current['location']));
        if (mb_strlen($title)>220 || mb_strlen($description)>5000 || $category==='' || mb_strlen($category)>80 || mb_strlen($price)>80 || mb_strlen($location)>180) json_response(['error' => 'One or more listing fields are too long or invalid.'], 422);
        if (array_key_exists('image', $data) && trim((string)$data['image']) !== (string)$current['image_path']) json_response(['error' => 'Replace listing media through the verified upload workflow.'], 422);
        $statement = $pdo->prepare('UPDATE listings SET category=?,title=?,description=?,price=?,location=?,image_path=? WHERE id=?');
        $statement->execute([$category, $title, $description, $price, $location, (string)$current['image_path'], $id]);
        log_activity($pdo, (int)$user['id'], 'listing_updated', 'Updated listing: ' . $title . '.', (string)$current['module'], (string)$id);
        json_response(['success' => true, 'id' => $id]);
    }
    if ($method === 'DELETE') {
        $data = json_input();
        $id = (int)($data['id'] ?? 0);
        if ($user['role'] === 'admin') json_response(['error' => 'Use Admin Content Management for audited content deletion.'], 403);
        $pdo->beginTransaction();
        $lookup = $pdo->prepare("SELECT id FROM listings WHERE id=? AND user_id=? AND status NOT IN ('hidden','deleted') FOR UPDATE");
        $lookup->execute([$id,$user['id']]);
        if (!$lookup->fetch()) { $pdo->rollBack(); json_response(['error' => 'Listing was not found, locked for review, or you do not own it.'], 404); }
        $assets = $pdo->prepare("SELECT id,path FROM upload_assets WHERE related_type='listing' AND related_id=? AND status='active' FOR UPDATE");
        $assets->execute([(string)$id]);
        foreach ($assets->fetchAll() as $asset) {
            if (!quarantine_asset_file((string)$asset['path'])) throw new RuntimeException('Linked media could not be secured.');
        }
        $statement = $pdo->prepare("UPDATE listings SET status = 'deleted' WHERE id = ?");
        $statement->execute([$id]);
        $pdo->prepare("UPDATE upload_assets SET status='deleted' WHERE related_type='listing' AND related_id=?")->execute([(string)$id]);
        log_activity($pdo, (int)$user['id'], 'listing_deleted', 'Removed a listing.', null, (string)$id);
        $pdo->commit();
        json_response(['success' => true]);
    }
    json_response(['error' => 'Method not allowed.'], 405);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Listing request could not be completed.'], 500);
}
