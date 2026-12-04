<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Colombo');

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

    $server = server_pdo();
    $server->exec("CREATE DATABASE IF NOT EXISTS trevora_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $host = getenv('TREVORA_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TREVORA_DB_PORT') ?: '3306';
    $user = getenv('TREVORA_DB_USER') ?: 'root';
    $pass = getenv('TREVORA_DB_PASSWORD') ?: '';
    $pdo = new PDO("mysql:host={$host};port={$port};dbname=trevora_db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+05:30'");
    bootstrap_schema($pdo);
    return $pdo;
}

function platform_setting(PDO $pdo, string $key, string $default = ''): string
{
    $statement = $pdo->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
    $statement->execute([$key]);
    $value = $statement->fetchColumn();
    return $value === false ? $default : (string)$value;
}

function asset_storage_paths(string $relativePath): ?array
{
    $normalized = str_replace('\\', '/', trim($relativePath));
    if (!preg_match('#^uploads/([a-z0-9_-]{1,80})/([a-f0-9]{32}\.(?:jpg|png|webp))$#', $normalized, $matches)) return null;
    $projectRoot = dirname(__DIR__);
    $privateRoot = dirname($projectRoot) . DIRECTORY_SEPARATOR . 'trevora-private-uploads';
    $suffix = $matches[1] . DIRECTORY_SEPARATOR . $matches[2];
    return [
        'public' => $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $suffix,
        'private' => $privateRoot . DIRECTORY_SEPARATOR . $suffix,
    ];
}

function quarantine_asset_file(string $relativePath): bool
{
    $paths = asset_storage_paths($relativePath);
    if (!$paths) return false;
    if (is_file($paths['private'])) return true;
    if (!is_file($paths['public'])) return false;
    $directory = dirname($paths['private']);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) return false;
    return rename($paths['public'], $paths['private']);
}

function restore_asset_file(string $relativePath): bool
{
    $paths = asset_storage_paths($relativePath);
    if (!$paths) return false;
    if (is_file($paths['public'])) return true;
    if (!is_file($paths['private'])) return false;
    $directory = dirname($paths['public']);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) return false;
    return rename($paths['private'], $paths['public']);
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

    $pdo->exec("CREATE TABLE IF NOT EXISTS upload_assets (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        category VARCHAR(80) NOT NULL,
        path VARCHAR(500) NOT NULL UNIQUE,
        mime_type VARCHAR(100) NOT NULL,
        byte_size BIGINT UNSIGNED NOT NULL,
        width INT UNSIGNED NOT NULL,
        height INT UNSIGNED NOT NULL,
        status ENUM('active','quarantined','deleted') NOT NULL DEFAULT 'active',
        related_type VARCHAR(60) DEFAULT NULL,
        related_id VARCHAR(100) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_upload_assets_owner (user_id, status, created_at),
        INDEX idx_upload_assets_relation (related_type, related_id),
        CONSTRAINT fk_upload_asset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_conversations (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        listing_id BIGINT UNSIGNED NOT NULL,
        owner_user_id BIGINT UNSIGNED NOT NULL,
        interested_user_id BIGINT UNSIGNED NOT NULL,
        status ENUM('active','closed') NOT NULL DEFAULT 'active',
        owner_last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        interested_last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        owner_last_read_at DATETIME DEFAULT NULL,
        interested_last_read_at DATETIME DEFAULT NULL,
        owner_left_at DATETIME DEFAULT NULL,
        interested_left_at DATETIME DEFAULT NULL,
        last_message_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_chat_listing_interested (listing_id, interested_user_id),
        INDEX idx_chat_owner_activity (owner_user_id, owner_left_at, last_message_at),
        INDEX idx_chat_interested_activity (interested_user_id, interested_left_at, last_message_at),
        CONSTRAINT fk_chat_conversation_listing FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_conversation_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_conversation_interested FOREIGN KEY (interested_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_messages (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        conversation_id BIGINT UNSIGNED NOT NULL,
        sender_user_id BIGINT UNSIGNED NOT NULL,
        body TEXT NOT NULL,
        message_type ENUM('text','system') NOT NULL DEFAULT 'text',
        client_token VARCHAR(80) DEFAULT NULL,
        deleted_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_chat_message_client_token (conversation_id, sender_user_id, client_token),
        INDEX idx_chat_messages_thread (conversation_id, id),
        INDEX idx_chat_messages_unread (conversation_id, sender_user_id, deleted_at, created_at),
        CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
        CONSTRAINT fk_chat_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    migrate_chat_schema($pdo);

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

    // Demo accounts require an explicit password from the local PHP environment.
    $accessAccounts = [
        ['student', 'TREVORA Student', 'tstudent@example.test'],
        ['company', 'TREVORA Company', 'tcompany@example.test'],
        ['public', 'TREVORA Public', 'tpublic@example.test'],
        ['admin', 'TREVORA Administrator', 'trevora@example.test'],
    ];
    $find = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $insert = $pdo->prepare('INSERT IGNORE INTO users (role, full_name, email, password_hash, profile_json, status) VALUES (?, ?, ?, ?, ?, \'active\')');
    foreach ($accessAccounts as [$role, $name, $email]) {
        $password = getenv('TREVORA_DEMO_' . strtoupper($role) . '_PASSWORD');
        if ($password === false || strlen($password) < 12) continue;
        $find->execute([$email]);
        if (!$find->fetch()) {
            $insert->execute([$role, $name, $email, password_hash($password, PASSWORD_DEFAULT), json_encode(['bio' => 'TREVORA local access account'], JSON_UNESCAPED_UNICODE)]);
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

function migrate_chat_schema(PDO $pdo): void
{
    $schema = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $column = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $column->execute([$schema, 'chat_conversations', 'owner_last_read_message_id']);
    if (!$column->fetchColumn()) {
        $pdo->exec('ALTER TABLE chat_conversations ADD owner_last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER status');
    }
    $column->execute([$schema, 'chat_conversations', 'interested_last_read_message_id']);
    if (!$column->fetchColumn()) {
        $pdo->exec('ALTER TABLE chat_conversations ADD interested_last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER owner_last_read_message_id');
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
    if (!$user || empty($user['id'])) json_response(['error' => 'Authentication required.'], 401);
    $pdo = db();
    $statement = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int)$user['id']]);
    $row = $statement->fetch();
    if (!$row || (string)$row['status'] !== 'active') {
        unset($_SESSION['user'], $_SESSION['user_id'], $_SESSION['role'], $_SESSION['name'], $_SESSION['profile_photo'], $_SESSION['authenticated']);
        json_response(['error' => 'This account is not currently active. Sign in again or contact TREVORA support.'], 403);
    }
    $user = public_user($row);
    $_SESSION['user'] = $user;
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['role'] = (string)$user['role'];
    $_SESSION['name'] = (string)$user['name'];
    if ((string)$user['role'] !== 'admin' && platform_setting($pdo, 'maintenance_mode', '0') === '1') {
        json_response(['error' => 'TREVORA is currently in maintenance mode. Please try again later.'], 503);
    }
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
