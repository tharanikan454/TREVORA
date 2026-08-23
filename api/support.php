<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $user = require_user();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        $id = max(0, (int)($_GET['id'] ?? 0));
        if ($id > 0) {
            $statement = $pdo->prepare($user['role'] === 'admin' ? 'SELECT t.*,u.full_name user_name,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?' : 'SELECT t.* FROM support_tickets t WHERE t.id=? AND t.user_id=?');
            $statement->execute($user['role'] === 'admin' ? [$id] : [$id, $user['id']]);
            $ticket = $statement->fetch();
            if (!$ticket) json_response(['error' => 'Support ticket was not found.'], 404);
            $messages = $pdo->prepare('SELECT m.id,m.user_id,m.is_admin,m.message,m.created_at,u.full_name author FROM support_messages m JOIN users u ON u.id=m.user_id WHERE m.ticket_id=? ORDER BY m.created_at');
            $messages->execute([$id]);
            json_response(['ticket' => $ticket, 'messages' => $messages->fetchAll()]);
        }
        $statement = $pdo->prepare($user['role'] === 'admin' ? 'SELECT t.*,u.full_name user_name,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC LIMIT 100' : 'SELECT * FROM support_tickets WHERE user_id=? ORDER BY created_at DESC LIMIT 100');
        $statement->execute($user['role'] === 'admin' ? [] : [$user['id']]);
        json_response(['tickets' => $statement->fetchAll()]);
    }
    if (!in_array($method, ['POST','PUT','PATCH'], true)) json_response(['error' => 'Method not allowed.'], 405);
    require_csrf();
    $data = json_input();
    $action = (string)($data['action'] ?? 'create');
    if ($action === 'reply') {
        $id = (int)($data['id'] ?? $data['ticketId'] ?? 0);
        $message = trim((string)($data['message'] ?? ''));
        if ($message === '') json_response(['error' => 'Reply message is required.'], 422);
        $ticket = $pdo->prepare($user['role'] === 'admin' ? 'SELECT id,user_id,reference_code FROM support_tickets WHERE id=?' : 'SELECT id,user_id,reference_code FROM support_tickets WHERE id=? AND user_id=?');
        $ticket->execute($user['role'] === 'admin' ? [$id] : [$id,$user['id']]);
        $row = $ticket->fetch();
        if (!$row) json_response(['error' => 'Support ticket was not found.'], 404);
        $insert = $pdo->prepare('INSERT INTO support_messages(ticket_id,user_id,is_admin,message) VALUES(?,?,?,?)');
        $insert->execute([$id,$user['id'],$user['role']==='admin'?1:0,$message]);
        if ($user['role'] !== 'admin') $pdo->prepare("UPDATE support_tickets SET status='open' WHERE id=?")->execute([$id]);
        json_response(['success' => true, 'id' => (int)$pdo->lastInsertId()]);
    }
    if ($action === 'status') {
        $id = (int)($data['id'] ?? 0);
        $status = (string)($data['status'] ?? '');
        $allowed = $user['role'] === 'admin' ? ['open','in_progress','resolved','closed'] : ['open','closed'];
        if (!in_array($status, $allowed, true)) json_response(['error' => 'Choose a valid ticket status.'], 422);
        $statement = $pdo->prepare($user['role'] === 'admin' ? 'UPDATE support_tickets SET status=? WHERE id=?' : 'UPDATE support_tickets SET status=? WHERE id=? AND user_id=?');
        $statement->execute($user['role'] === 'admin' ? [$status,$id] : [$status,$id,$user['id']]);
        if (!$statement->rowCount()) json_response(['error' => 'Ticket was not found or already has that status.'], 404);
        json_response(['success' => true, 'status' => $status]);
    }
    if ($action !== 'create') json_response(['error' => 'Unsupported support action.'], 400);
    $subject = trim((string)($data['subject'] ?? ''));
    $message = trim((string)($data['message'] ?? ''));
    if ($subject === '' || $message === '') json_response(['error' => 'Subject and message are required.'], 422);
    $reference = 'TVR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $statement = $pdo->prepare('INSERT INTO support_tickets (user_id, reference_code, ticket_type, subject, message) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$user['id'], $reference, (string)($data['type'] ?? 'General question'), $subject, $message]);
    log_activity($pdo, (int)$user['id'], 'support', 'Submitted support request ' . $reference . '.');
    create_notification($pdo, (int)$user['id'], 'system', 'Support request received', 'We received your request ' . $reference . ' and will keep you updated.', 'support', $reference, 'support', 'normal');
    json_response(['success' => true, 'reference' => $reference], 201);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'Support ticket could not be created.'], 500);
}
