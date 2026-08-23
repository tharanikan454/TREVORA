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
        $where = ["l.status <> 'deleted'", "l.module IN ({$placeholders})"];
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
        $statement = $pdo->prepare("SELECT l.id, l.user_id, l.module, l.category, l.title, l.description, l.price, l.location, l.image_path AS image, l.status, l.created_at, l.updated_at, u.full_name AS owner, (l.user_id = ?) AS is_owned FROM listings l JOIN users u ON u.id = l.user_id WHERE " . implode(' AND ', $where) . " ORDER BY l.created_at DESC LIMIT {$limit}");
        $statement->execute($params);
        $rows = $statement->fetchAll();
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
        $allowed = $user['role'] === 'student' ? ['marketplace','services','accommodation','rides','gaming','events'] : ($user['role'] === 'company' ? ['internships','accommodation'] : ['accommodation']);
        if (!in_array($module, $allowed, true)) json_response(['error' => 'Your role cannot publish in this module.'], 403);
        if ($title === '' || $description === '') json_response(['error' => 'Title and description are required.'], 422);
        $statement = $pdo->prepare('INSERT INTO listings (user_id, module, category, title, description, price, location, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$user['id'], $module, (string)($data['category'] ?? 'Other'), $title, $description, (string)($data['price'] ?? ''), (string)($data['location'] ?? ''), (string)($data['image'] ?? '')]);
        $listingId = (int)$pdo->lastInsertId();
        log_activity($pdo, (int)$user['id'], 'listing_created', 'Created ' . $module . ' listing: ' . $title . '.', $module, (string)$listingId);
        create_notification($pdo, (int)$user['id'], 'system', 'Listing published', $title . ' is now live in ' . ucfirst($module) . '.', $module, (string)$listingId, $module . ':' . $listingId);
        json_response(['success' => true, 'id' => $listingId], 201);
    }
    if ($method === 'PUT' || $method === 'PATCH') {
        $data = json_input();
        $id = (int)($data['id'] ?? $_GET['id'] ?? 0);
        $lookup = $pdo->prepare('SELECT * FROM listings WHERE id = ? AND status <> \'deleted\' LIMIT 1');
        $lookup->execute([$id]);
        $current = $lookup->fetch();
        if (!$current) json_response(['error' => 'Listing was not found.'], 404);
        if ($user['role'] !== 'admin' && (int)$current['user_id'] !== (int)$user['id']) json_response(['error' => 'You can update only your own listing.'], 403);
        $action = (string)($data['action'] ?? 'update');
        if ($action === 'status' || $action === 'listing_status') {
            $allowedStatuses = $user['role'] === 'admin' ? ['active','hidden','sold','closed','deleted'] : ['active','sold','closed'];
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
        $statement = $pdo->prepare('UPDATE listings SET category=?,title=?,description=?,price=?,location=?,image_path=? WHERE id=?');
        $statement->execute([(string)($data['category'] ?? $current['category']), $title, $description, (string)($data['price'] ?? $current['price']), (string)($data['location'] ?? $current['location']), (string)($data['image'] ?? $current['image_path']), $id]);
        log_activity($pdo, (int)$user['id'], 'listing_updated', 'Updated listing: ' . $title . '.', (string)$current['module'], (string)$id);
        json_response(['success' => true, 'id' => $id]);
    }
    if ($method === 'DELETE') {
        $data = json_input();
        $id = (int)($data['id'] ?? 0);
        $statement = $pdo->prepare($user['role'] === 'admin' ? "UPDATE listings SET status = 'deleted' WHERE id = ?" : "UPDATE listings SET status = 'deleted' WHERE id = ? AND user_id = ?");
        $statement->execute($user['role'] === 'admin' ? [$id] : [$id, $user['id']]);
        if ($statement->rowCount() === 0) json_response(['error' => 'Listing was not found or you do not own it.'], 404);
        log_activity($pdo, (int)$user['id'], 'listing_deleted', 'Removed a listing.', null, (string)$id);
        json_response(['success' => true]);
    }
    json_response(['error' => 'Method not allowed.'], 405);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'Listing request could not be completed.'], 500);
}
