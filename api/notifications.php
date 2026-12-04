<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $user = require_user();
    $userId = (int)$user['id'];
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET') {
        $type = trim((string)($_GET['type'] ?? ''));
        $status = trim((string)($_GET['status'] ?? 'all'));
        $search = trim((string)($_GET['search'] ?? ''));
        $sort = (string)($_GET['sort'] ?? 'newest') === 'oldest' ? 'ASC' : 'DESC';
        $limit = max(1, min(50, (int)($_GET['limit'] ?? 30)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $where = ['n.user_id = ?', 'n.is_deleted = 0'];
        $params = [$userId];
        if ($type !== '' && $type !== 'all') { $where[] = 'n.notification_type = ?'; $params[] = $type; }
        if ($status === 'unread') $where[] = 'n.is_read = 0';
        if ($status === 'read') $where[] = 'n.is_read = 1';
        if ($search !== '') { $where[] = '(n.title LIKE ? OR n.message LIKE ?)'; $params[] = '%' . $search . '%'; $params[] = '%' . $search . '%'; }
        $sql = 'SELECT n.id, n.notification_type AS type, n.title, n.message, n.related_module, n.related_id, n.target, n.priority, n.is_read, n.created_at, a.full_name AS actor_name FROM notifications n LEFT JOIN users a ON a.id = n.actor_user_id WHERE ' . implode(' AND ', $where) . " ORDER BY n.created_at {$sort} LIMIT {$limit} OFFSET {$offset}";
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $countStatement = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_deleted = 0 AND is_read = 0');
        $countStatement->execute([$userId]);
        $rows = $statement->fetchAll();
        json_response(['notifications' => $rows, 'unreadCount' => (int)$countStatement->fetchColumn(), 'hasMore' => count($rows) === $limit]);
    }

    if ($method !== 'POST' && $method !== 'DELETE') json_response(['error' => 'Method not allowed.'], 405);
    require_csrf();
    $data = json_input();
    $action = (string)($data['action'] ?? '');

    if ($action === 'mark_all_read') {
        if ($method !== 'POST') json_response(['error' => 'Mark-all-read requires POST.'], 405);
        $statement = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_deleted = 0 AND is_read = 0');
        $statement->execute([$userId]);
        json_response(['success' => true, 'updated' => $statement->rowCount(), 'unreadCount' => 0]);
    }

    if ($action === 'send' && $user['role'] === 'admin') {
        if ($method !== 'POST') json_response(['error' => 'Announcement publishing requires POST.'], 405);
        if (platform_setting($pdo, 'announcements_enabled', '1') !== '1') json_response(['error' => 'Announcement broadcasting is disabled in System Settings.'], 403);
        $title = trim((string)($data['title'] ?? ''));
        $message = trim((string)($data['message'] ?? ''));
        $targetRole = (string)($data['targetRole'] ?? 'all');
        if ($title === '' || $message === '') json_response(['error' => 'Notification title and message are required.'], 422);
        if (mb_strlen($title) > 220 || mb_strlen($message) > 600) json_response(['error' => 'The announcement title or message is too long.'], 422);
        $roles = ['student','company','public','admin'];
        $targetUsers = $targetRole === 'all' ? $pdo->query("SELECT id FROM users WHERE status = 'active'")->fetchAll() : [];
        if ($targetRole !== 'all') {
            if (!in_array($targetRole, $roles, true)) json_response(['error' => 'Choose a valid target audience.'], 422);
            $targetStatement = $pdo->prepare("SELECT id FROM users WHERE role = ? AND status = 'active'");
            $targetStatement->execute([$targetRole]);
            $targetUsers = $targetStatement->fetchAll();
        }
        $pdo->beginTransaction();
        foreach ($targetUsers as $targetUser) create_notification($pdo, (int)$targetUser['id'], 'announcement', $title, $message, 'announcements', null, 'announcements', (string)($data['priority'] ?? 'normal'));
        admin_audit($pdo,$userId,'Announcement Published','announcement',null,null,['title'=>$title,'audience'=>$targetRole,'recipients'=>count($targetUsers)]);
        $pdo->commit();
        json_response(['success' => true, 'sent' => count($targetUsers)]);
    }

    $id = (int)($data['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'A valid notification is required.'], 422);
    if ($action === 'mark_read' || $action === 'mark_unread') {
        if ($method !== 'POST') json_response(['error' => 'Notification read-state changes require POST.'], 405);
        $read = $action === 'mark_read' ? 1 : 0;
        $statement = $pdo->prepare('UPDATE notifications SET is_read = ?, read_at = ? WHERE id = ? AND user_id = ? AND is_deleted = 0');
        $statement->execute([$read, $read ? date('Y-m-d H:i:s') : null, $id, $userId]);
        if ($statement->rowCount() === 0) {
            $exists=$pdo->prepare('SELECT id FROM notifications WHERE id=? AND user_id=? AND is_deleted=0');
            $exists->execute([$id,$userId]);
            if(!$exists->fetchColumn())json_response(['error'=>'Notification was not found.'],404);
        }
    } elseif ($action === 'delete') {
        if ($method !== 'DELETE') json_response(['error' => 'Notification deletion requires DELETE.'], 405);
        $statement = $pdo->prepare("UPDATE notifications SET is_deleted = 1 WHERE id = ? AND user_id = ? AND priority <> 'critical'");
        $statement->execute([$id, $userId]);
    } else {
        json_response(['error' => 'Unsupported notification action.'], 400);
    }
    if ($action === 'delete' && $statement->rowCount() === 0) json_response(['error' => 'Notification was not found or cannot be changed.'], 404);
    $countStatement = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_deleted = 0 AND is_read = 0');
    $countStatement->execute([$userId]);
    json_response(['success' => true, 'unreadCount' => (int)$countStatement->fetchColumn()]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$error);
    json_response(['error' => 'Notifications could not be loaded. Please try again.'], 500);
}
