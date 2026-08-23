<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';
$target = (session_user()['role'] ?? '') === 'admin' ? 'index.php?admin=1' : 'index.php?signin=1';
header('Location: ' . $target, true, 302);
exit;
