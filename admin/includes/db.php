<?php
// ══════════════════════════════════════════════════════════
//  VELOSSA ADMIN — includes/db.php
//  Shared DB connection, auth, and utility functions
// ══════════════════════════════════════════════════════════

// ── Database config (match index.php) ────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'velossa_db');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ── Admin credentials (change before deploying) ──────────
define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'velossa2026');   // plain-text for simplicity; swap with password_hash in production

// ── PDO connection (lazy singleton) ──────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// ── Session + auth ────────────────────────────────────────
function session_start_once(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
}

function is_logged_in(): bool {
    session_start_once();
    return !empty($_SESSION['admin_logged_in']);
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . admin_url('login.php'));
        exit;
    }
}

function admin_login(string $user, string $pass): bool {
    // For production: use password_verify($pass, $stored_hash)
    return ($user === ADMIN_USER && $pass === ADMIN_PASS);
}

function admin_logout(): void {
    session_start_once();
    session_destroy();
}

// ── Flash messages ────────────────────────────────────────
function flash_set(string $type, string $msg): void {
    session_start_once();
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): ?array {
    session_start_once();
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ── Output helpers ────────────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_url(string $page = ''): string {
    // Works whether admin/ is at root or in a sub-folder
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    return $base . '/' . ltrim($page, '/');
}

// ── CSRF token ────────────────────────────────────────────
function csrf_token(): string {
    session_start_once();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void {
    if (!hash_equals(csrf_token(), $_POST['_csrf'] ?? '')) {
        http_response_code(403);
        die('CSRF validation failed.');
    }
}