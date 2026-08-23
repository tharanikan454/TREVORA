<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_name('TREVORASESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function trevora_local_runtime(): bool
{
    $host = strtolower((string)($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? ''));
    $host = trim($host, '[]');
    if ($host === '::1') return true;
    $host = (string)preg_replace('/:\d+$/', '', $host);
    return in_array($host, ['localhost','127.0.0.1','::1'], true);
}

function trevora_database_name(): string
{
    $name = trim((string)(getenv('TREVORA_DB_NAME') ?: 'trevora_db'));
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) throw new RuntimeException('Invalid TREVORA database name.');
    return $name;
}

function trevora_env_enabled(string $key, bool $default): bool
{
    $value = getenv($key);
    if ($value === false || trim((string)$value) === '') return $default;
    return in_array(strtolower(trim((string)$value)), ['1','true','yes','on'], true);
}

function server_pdo(): PDO
{
    $host = getenv('TREVORA_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TREVORA_DB_PORT') ?: '3306';
    $user = getenv('TREVORA_DB_USER') ?: 'root';
    $pass = getenv('TREVORA_DB_PASSWORD') ?: '';
    return new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $database = trevora_database_name();
    if (trevora_env_enabled('TREVORA_DB_AUTO_CREATE', trevora_local_runtime())) {
        $server = server_pdo();
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
    $host = getenv('TREVORA_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TREVORA_DB_PORT') ?: '3306';
    $user = getenv('TREVORA_DB_USER') ?: 'root';
    $pass = getenv('TREVORA_DB_PASSWORD') ?: '';
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    bootstrap_schema($pdo);
    return $pdo;
}

function bootstrap_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        role ENUM('student','company','public','admin') NOT NULL,
        full_name VARCHAR(160) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE,
        phone VARCHAR(40) DEFAULT NULL,
        password_hash VARCHAR(255) NOT NULL,
        profile_json LONGTEXT NOT NULL,
        status ENUM('active','suspended','blocked','deactivated','pending') NOT NULL DEFAULT 'active',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_users_role_status (role, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notices (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(220) NOT NULL,
        message LONGTEXT NOT NULL,
        notice_type VARCHAR(60) NOT NULL DEFAULT 'General',
        priority VARCHAR(30) NOT NULL DEFAULT 'Normal',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        is_pinned TINYINT(1) NOT NULL DEFAULT 0,
        published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME DEFAULT NULL,
        created_by BIGINT UNSIGNED DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_notices_opening (is_active, is_pinned, published_at),
        CONSTRAINT fk_notices_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS user_states (
        user_id BIGINT UNSIGNED PRIMARY KEY,
        payload LONGTEXT NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_state_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS listings (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        module VARCHAR(60) NOT NULL,
        category VARCHAR(80) NOT NULL,
        title VARCHAR(220) NOT NULL,
        description TEXT NOT NULL,
        price VARCHAR(80) DEFAULT NULL,
        location VARCHAR(180) DEFAULT NULL,
        image_path VARCHAR(500) DEFAULT NULL,
        status ENUM('active','hidden','sold','closed','deleted') NOT NULL DEFAULT 'active',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_listings_module_status (module, status, created_at),
        INDEX idx_listings_owner (user_id, status),
        CONSTRAINT fk_listing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS support_tickets (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        reference_code VARCHAR(40) NOT NULL UNIQUE,
        ticket_type VARCHAR(80) NOT NULL,
        subject VARCHAR(220) NOT NULL,
        message TEXT NOT NULL,
        priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal',
        status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_tickets_status (status, created_at),
        CONSTRAINT fk_ticket_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS support_messages (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ticket_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        is_admin TINYINT(1) NOT NULL DEFAULT 0,
        message TEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_support_messages_ticket (ticket_id, created_at),
        CONSTRAINT fk_support_message_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
        CONSTRAINT fk_support_message_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reports (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        reporter_user_id BIGINT UNSIGNED DEFAULT NULL,
        target_type VARCHAR(60) NOT NULL,
        target_id VARCHAR(100) DEFAULT NULL,
        reason VARCHAR(180) NOT NULL,
        description TEXT NOT NULL,
        priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal',
        status ENUM('submitted','under_review','resolved','rejected') NOT NULL DEFAULT 'submitted',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_reports_status_priority (status, priority, created_at),
        CONSTRAINT fk_report_user FOREIGN KEY (reporter_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_audit_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        admin_user_id BIGINT UNSIGNED NOT NULL,
        action VARCHAR(100) NOT NULL,
        target_type VARCHAR(60) DEFAULT NULL,
        target_id VARCHAR(100) DEFAULT NULL,
        reason VARCHAR(500) DEFAULT NULL,
        metadata_json LONGTEXT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_admin_audit_created (created_at),
        INDEX idx_admin_audit_admin (admin_user_id, created_at),
        CONSTRAINT fk_admin_audit_user FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS platform_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value LONGTEXT NOT NULL,
        updated_by BIGINT UNSIGNED DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_platform_setting_admin FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    migrate_admin_schema($pdo);

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        actor_user_id BIGINT UNSIGNED DEFAULT NULL,
        notification_type VARCHAR(60) NOT NULL DEFAULT 'system',
        title VARCHAR(220) NOT NULL,
        message VARCHAR(600) NOT NULL,
        related_module VARCHAR(60) DEFAULT NULL,
        related_id VARCHAR(100) DEFAULT NULL,
        target VARCHAR(255) DEFAULT NULL,
        priority ENUM('normal','important','critical') NOT NULL DEFAULT 'normal',
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        is_deleted TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        read_at DATETIME DEFAULT NULL,
        INDEX idx_notifications_user (user_id, is_deleted, is_read, created_at),
        INDEX idx_notifications_type (notification_type, created_at),
        CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_notification_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        activity_type VARCHAR(70) NOT NULL,
        description VARCHAR(500) NOT NULL,
        related_module VARCHAR(60) DEFAULT NULL,
        related_id VARCHAR(100) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_activity_user (user_id, created_at),
        CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reviews (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        reviewed_user_id BIGINT UNSIGNED NOT NULL,
        reviewer_user_id BIGINT UNSIGNED NOT NULL,
        rating TINYINT UNSIGNED NOT NULL,
        comment VARCHAR(800) NOT NULL,
        related_module VARCHAR(60) DEFAULT NULL,
        related_id VARCHAR(100) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_reviews_profile (reviewed_user_id, created_at),
        CONSTRAINT fk_reviewed_user FOREIGN KEY (reviewed_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_reviewer_user FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_requests (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED DEFAULT NULL,
        email VARCHAR(190) NOT NULL,
        status ENUM('requested','completed','expired') NOT NULL DEFAULT 'requested',
        requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        INDEX idx_password_reset_email (email, status, requested_at),
        CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $find = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $insert = $pdo->prepare('INSERT INTO users (role, full_name, email, password_hash, profile_json, status) VALUES (?, ?, ?, ?, ?, \'active\')');
    if (trevora_env_enabled('TREVORA_SEED_DEMO_ACCOUNTS', trevora_local_runtime())) {
        $demoAccounts = [
            ['student', 'TREVORA Student', 'tstudent@gmail.com', 'student454'],
            ['company', 'TREVORA Company', 'tcompany@gmail.com', 'company454'],
            ['public', 'TREVORA Public', 'tpublic@gmail.com', 'public454'],
            ['admin', 'TREVORA Administrator', 'trevora@gmail.com', 'trevora454'],
        ];
        foreach ($demoAccounts as [$role, $name, $email, $password]) {
            $find->execute([$email]);
            if (!$find->fetch()) {
                $insert->execute([$role, $name, $email, password_hash($password, PASSWORD_DEFAULT), json_encode(['bio' => 'Internal localhost test account'], JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    $productionAdminEmail = strtolower(trim((string)(getenv('TREVORA_ADMIN_EMAIL') ?: '')));
    $productionAdminPassword = (string)(getenv('TREVORA_ADMIN_PASSWORD') ?: '');
    $productionAdminName = trim((string)(getenv('TREVORA_ADMIN_NAME') ?: 'TREVORA Administrator'));
    if (filter_var($productionAdminEmail, FILTER_VALIDATE_EMAIL) && strlen($productionAdminPassword) >= 12) {
        $find->execute([$productionAdminEmail]);
        if (!$find->fetch()) {
            $insert->execute(['admin', $productionAdminName, $productionAdminEmail, password_hash($productionAdminPassword, PASSWORD_DEFAULT), json_encode(['bio' => 'TREVORA platform administrator'], JSON_UNESCAPED_UNICODE)]);
        }
    }

    $noticeCount = (int)$pdo->query('SELECT COUNT(*) FROM notices')->fetchColumn();
    if ($noticeCount === 0) {
        $adminId = (int)$pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
        $statement = $pdo->prepare('INSERT INTO notices (title, message, notice_type, priority, is_active, is_pinned, created_by) VALUES (?, ?, ?, ?, 1, 1, ?)');
        $statement->execute([
            'Welcome to the TREVORA community',
            "TREVORA connects students, universities, trusted companies and accommodation providers in one safe, modern digital ecosystem. Discover opportunities, exchange campus essentials, find services and accommodation, join activities and communicate with your community from one place.\n\nPlease keep your account information private, verify listing details before making a commitment and use the report tools whenever something does not feel right.",
            'General', 'Important', $adminId ?: null,
        ]);
    }

    $notificationCount = (int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    if ($notificationCount === 0) {
        $users = $pdo->query('SELECT id, role FROM users')->fetchAll();
        $insertNotification = $pdo->prepare('INSERT INTO notifications (user_id, notification_type, title, message, related_module, related_id, target, priority, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? MINUTE))');
        foreach ($users as $account) {
            $userId = (int)$account['id'];
            $role = (string)$account['role'];
            $insertNotification->execute([$userId, 'system', 'Welcome to your TREVORA account', 'Your secure campus workspace is ready. Review your profile and notification preferences.', 'profile', null, 'profile:details', 'normal', 4]);
            $insertNotification->execute([$userId, 'announcement', 'Community safety reminder', 'Verify listing details before payments and meet other members in suitable public locations.', 'announcements', null, 'announcements', 'important', 65]);
            if ($role === 'student') {
                $insertNotification->execute([$userId, 'message', 'New message from Nimali', 'The mathematics book set is still available for collection.', 'messages', 'c1', 'messages:c1', 'normal', 9]);
                $insertNotification->execute([$userId, 'internship', 'Internship match available', 'A Software Engineering Intern role matches your interests.', 'internships', 'i1', 'internships:i1', 'normal', 38]);
                $insertNotification->execute([$userId, 'event', 'AI Summit begins tomorrow', 'Your saved Campus Innovation & AI Summit starts at 9:00 AM.', 'events', 'e1', 'events:e1', 'normal', 190]);
            } elseif ($role === 'company') {
                $insertNotification->execute([$userId, 'internship', 'Internship workspace ready', 'You can now publish internships and review applicant activity.', 'internships', null, 'internships', 'normal', 25]);
            } elseif ($role === 'public') {
                $insertNotification->execute([$userId, 'accommodation', 'New accommodation listings', 'Fresh student-friendly accommodation is now available.', 'accommodation', 'a1', 'accommodation:a1', 'normal', 44]);
            }
        }
    }
}

function log_activity(PDO $pdo, int $userId, string $type, string $description, ?string $module = null, ?string $relatedId = null): void
{
    $statement = $pdo->prepare('INSERT INTO activity_logs (user_id, activity_type, description, related_module, related_id) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$userId, $type, $description, $module, $relatedId]);
}

function create_notification(PDO $pdo, int $userId, string $type, string $title, string $message, ?string $module = null, ?string $relatedId = null, ?string $target = null, string $priority = 'normal'): void
{
    $statement = $pdo->prepare('INSERT INTO notifications (user_id, notification_type, title, message, related_module, related_id, target, priority) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $statement->execute([$userId, $type, $title, $message, $module, $relatedId, $target, in_array($priority, ['normal','important','critical'], true) ? $priority : 'normal']);
}

function migrate_admin_schema(PDO $pdo): void
{
    $schema = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $column = $pdo->prepare('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $column->execute([$schema, 'users', 'status']);
    $userStatus = (string)$column->fetchColumn();
    if (!str_contains($userStatus, "'blocked'")) {
        $pdo->exec("ALTER TABLE users MODIFY status ENUM('active','suspended','blocked','deactivated','pending') NOT NULL DEFAULT 'active'");
    }
    $column->execute([$schema, 'listings', 'status']);
    $listingStatus = (string)$column->fetchColumn();
    if (!str_contains($listingStatus, "'hidden'")) {
        $pdo->exec("ALTER TABLE listings MODIFY status ENUM('active','hidden','sold','closed','deleted') NOT NULL DEFAULT 'active'");
    }
    $column->execute([$schema, 'support_tickets', 'priority']);
    if (!$column->fetchColumn()) {
        $pdo->exec("ALTER TABLE support_tickets ADD priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal' AFTER message");
    }
}

function admin_audit(PDO $pdo, int $adminId, string $action, ?string $targetType = null, ?string $targetId = null, ?string $reason = null, array $metadata = []): void
{
    $statement = $pdo->prepare('INSERT INTO admin_audit_logs (admin_user_id, action, target_type, target_id, reason, metadata_json) VALUES (?, ?, ?, ?, ?, ?)');
    $statement->execute([$adminId, $action, $targetType, $targetId, $reason, json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}

function json_input(): array
{
    static $decoded = null;
    if (is_array($decoded)) return $decoded;
    $raw = file_get_contents('php://input');
    $data = ($raw === false || trim($raw) === '') ? [] : json_decode($raw, true);
    if (!is_array($data)) $data = [];
    if (defined('TREVORA_DEFAULT_ACTION') && !isset($data['action'])) $data['action'] = TREVORA_DEFAULT_ACTION;
    if (defined('TREVORA_DEFAULT_MODULE') && !isset($data['module'])) $data['module'] = TREVORA_DEFAULT_MODULE;
    $decoded = $data;
    return $decoded;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals((string)$_SESSION['csrf'], $token)) {
        json_response(['error' => 'Your secure session expired. Refresh the page and try again.'], 419);
    }
}

function session_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_user(?array $roles = null): array
{
    $user = session_user();
    if (!$user) json_response(['error' => 'Authentication required.'], 401);
    if ($roles !== null && !in_array($user['role'], $roles, true)) {
        json_response(['error' => 'You do not have permission to perform this action.'], 403);
    }
    return $user;
}

function public_user(array $row): array
{
    $profile = json_decode((string)($row['profile_json'] ?? '{}'), true);
    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['full_name'],
        'email' => (string)$row['email'],
        'role' => (string)$row['role'],
        'phone' => $row['phone'] ?? null,
        'status' => (string)($row['status'] ?? 'active'),
        'createdAt' => $row['created_at'] ?? null,
        'profile' => is_array($profile) ? $profile : [],
    ];
}
