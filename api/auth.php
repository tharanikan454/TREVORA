<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        json_response(['user' => session_user(), 'csrf' => $_SESSION['csrf']]);
    }
    if ($method !== 'POST') json_response(['error' => 'Method not allowed.'], 405);
    require_csrf();
    $data = json_input();
    $action = (string)($data['action'] ?? '');

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
        }
        session_destroy();
        json_response(['success' => true]);
    }

    $email = strtolower(trim((string)($data['email'] ?? '')));

    if ($action === 'forgot_password') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Enter the email address used for your TREVORA account.'], 422);
        $statement = $pdo->prepare("SELECT id FROM users WHERE email = ? AND status = 'active' LIMIT 1");
        $statement->execute([$email]);
        $accountId = $statement->fetchColumn();
        if ($accountId) {
            $recent = $pdo->prepare("SELECT id FROM password_reset_requests WHERE email = ? AND status = 'requested' AND requested_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) LIMIT 1");
            $recent->execute([$email]);
            if (!$recent->fetch()) {
                $insert = $pdo->prepare("INSERT INTO password_reset_requests (user_id, email, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
                $insert->execute([(int)$accountId, $email]);
                log_activity($pdo, (int)$accountId, 'security', 'Requested password recovery.');
                create_notification($pdo, (int)$accountId, 'system', 'Password recovery requested', 'A password recovery request was created for this account. If this was not you, contact TREVORA support.', 'profile', null, 'profile:security', 'important');
            }
        }
        json_response(['success' => true, 'message' => 'If an active TREVORA account uses that email, a recovery request has been recorded. Contact the TREVORA administrator to complete the reset.']);
    }

    $password = (string)($data['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        json_response(['error' => 'Enter a valid email address and password.'], 422);
    }

    if ($action === 'login' || $action === 'admin_login') {
        $statement = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $row = $statement->fetch();
        if (!$row || !password_verify($password, (string)$row['password_hash'])) {
            json_response(['error' => 'We could not verify that email and password.'], 401);
        }
        if ($row['status'] === 'suspended') json_response(['error' => 'This account is suspended. Contact TREVORA support for assistance.'], 403);
        if ($row['status'] !== 'active') json_response(['error' => 'This account is not currently active.'], 403);
        if ($action === 'admin_login' && (string)$row['role'] !== 'admin') {
            json_response(['error' => 'Administrator access is required.'], 403);
        }
        if (!in_array((string)$row['role'], ['student', 'company', 'public', 'admin'], true)) {
            json_response(['error' => 'This account does not have a valid TREVORA access role.'], 403);
        }
        if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
            $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = public_user($row);
        $_SESSION['user_id'] = (int)$row['id'];
        $_SESSION['role'] = (string)$row['role'];
        $_SESSION['name'] = (string)$row['full_name'];
        $_SESSION['profile_photo'] = (string)($_SESSION['user']['profile']['photo'] ?? '');
        $_SESSION['authenticated'] = true;
        log_activity($pdo, (int)$row['id'], 'login', 'Signed in to TREVORA.');
        if ((string)$row['role'] === 'admin') admin_audit($pdo, (int)$row['id'], 'Admin Login', 'session', session_id());
        json_response(['user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']]);
    }

    if ($action === 'register') {
        $role = (string)($data['role'] ?? '');
        if (!in_array($role, ['student', 'company', 'public'], true)) json_response(['error' => 'Choose a valid member role.'], 422);
        if (strlen($password) < 8) json_response(['error' => 'Password must contain at least 8 characters.'], 422);
        $profile = isset($data['profile']) && is_array($data['profile']) ? $data['profile'] : [];
        $name = trim((string)($profile['name'] ?? ''));
        if ($name === '') json_response(['error' => 'Full name is required.'], 422);
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);
        if ($check->fetch()) json_response(['error' => 'An account already exists for this email.'], 409);
        $phone = trim((string)($profile['phone'] ?? '')) ?: null;
        $insert = $pdo->prepare('INSERT INTO users (role, full_name, email, phone, password_hash, profile_json, status) VALUES (?, ?, ?, ?, ?, ?, \'active\')');
        $insert->execute([$role, $name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), json_encode($profile, JSON_UNESCAPED_UNICODE)]);
        $rowStatement = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $rowStatement->execute([(int)$pdo->lastInsertId()]);
        $row = $rowStatement->fetch();
        session_regenerate_id(true);
        $_SESSION['user'] = public_user($row);
        $_SESSION['user_id'] = (int)$row['id'];
        $_SESSION['role'] = (string)$row['role'];
        $_SESSION['name'] = (string)$row['full_name'];
        $_SESSION['profile_photo'] = (string)($_SESSION['user']['profile']['photo'] ?? '');
        $_SESSION['authenticated'] = true;
        create_notification($pdo, (int)$row['id'], 'system', 'Welcome to TREVORA', 'Your account has been created successfully. Complete your profile to get better recommendations.', 'profile', null, 'profile:details');
        log_activity($pdo, (int)$row['id'], 'account', 'Created a TREVORA account.');
        json_response(['user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']], 201);
    }

    json_response(['error' => 'Unsupported account action.'], 400);
} catch (Throwable $error) {
    error_log((string)$error);
    json_response(['error' => 'TREVORA could not connect to the local database. Start MySQL in XAMPP and refresh.'], 500);
}
