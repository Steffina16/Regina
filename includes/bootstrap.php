<?php
/**
 * Shared setup loaded by every page: settings, session, database,
 * security helpers and small utilities.
 */
if (defined('APP_BOOTSTRAPPED')) return;
define('APP_BOOTSTRAPPED', true);
define('APP_ROOT', dirname(__DIR__));

$CONFIG = require APP_ROOT . '/config.php';
if (is_file(APP_ROOT . '/config.local.php')) {           // optional override for local testing
    $CONFIG = array_replace_recursive($CONFIG, require APP_ROOT . '/config.local.php');
}

date_default_timezone_set($CONFIG['timezone'] ?? 'Asia/Manila');
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');

/* ---------- Session (stay logged in for 30 days) ---------- */
if (session_status() === PHP_SESSION_NONE) {
    $life = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string)$life);
    session_set_cookie_params([
        'lifetime' => $life,
        'path'     => '/',
        'httponly' => true,
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------- Relative path from the current page to the site root ---------- */
function compute_base(): string
{
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $root   = realpath(APP_ROOT) ?: APP_ROOT;
    if ($script !== '' && strpos($script, $root) === 0) {
        $rel = trim(str_replace('\\', '/', substr(dirname($script), strlen($root))), '/');
        return $rel === '' ? '' : str_repeat('../', substr_count($rel, '/') + 1);
    }
    return '';
}
define('BASE', compute_base());

/** URL for a path relative to the site root (encodes spaces etc.). */
function url(string $path): string
{
    $path = ltrim(str_replace('\\', '/', $path), '/');
    $hash = '';
    if (($p = strpos($path, '#')) !== false) { $hash = substr($path, $p); $path = substr($path, 0, $p); }
    $query = '';
    if (($p = strpos($path, '?')) !== false) { $query = substr($path, $p); $path = substr($path, 0, $p); }
    $parts = array_map('rawurlencode', explode('/', $path));
    return BASE . implode('/', $parts) . $query . $hash;
}

/** Absolute filesystem path for a site-relative path. */
function fs(string $path): string
{
    return APP_ROOT . '/' . ltrim(str_replace('\\', '/', $path), '/');
}

function cfg(string $key, $default = null)
{
    global $CONFIG;
    return $CONFIG[$key] ?? $default;
}

/* ---------- Database ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg('db');
    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
        if (!empty($c['dsn'])) {                       // local testing (sqlite)
            $pdo = new PDO($c['dsn'], $c['user'] ?? null, $c['pass'] ?? null, $opts);
        } else {
            // utf8mb4 = emojis are saved correctly (the old "utf8" turned them into ????)
            $pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $opts);
        }
    } catch (PDOException $e) {
        error_log('DB connection failed: ' . $e->getMessage());
        http_response_code(500);
        if (is_api()) json_out(['ok' => false, 'error' => 'Database is not reachable right now. Please try again.'], 500);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center"><h2>We can\'t reach the database right now 😢</h2><p>Please refresh in a minute.</p></div>');
    }
    return $pdo;
}

/* ---------- Output helpers ---------- */
function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_api(): bool
{
    return strpos(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? ''), '/api/') !== false
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }

/* ---------- CSRF protection ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && $t !== '' && hash_equals(csrf_token(), $t);
}

function require_csrf(): void
{
    if (!csrf_ok()) {
        if (is_api()) json_out(['ok' => false, 'error' => 'Your session expired. Please refresh the page and try again.'], 419);
        flash('Your session expired. Please try again.', 'error');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('index.php')));
        exit;
    }
}

/* ---------- Users ---------- */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    $id = $_SESSION['user_id'] ?? null;
    if (!$id && !empty($_SESSION['username'])) {                 // sessions from the old site
        $st = db()->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $st->execute([$_SESSION['username']]);
        $id = $st->fetchColumn() ?: null;
    }
    if ($id) {
        $st = db()->prepare('SELECT id, username, email, avatar, created_at FROM users WHERE id = ? LIMIT 1');
        $st->execute([(int)$id]);
        $user = $st->fetch() ?: null;
        if ($user) {
            $_SESSION['user_id']  = (int)$user['id'];
            $_SESSION['username'] = $user['username'];
        } else {
            unset($_SESSION['user_id'], $_SESSION['username']);
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if ($u) return $u;
    if (is_api()) json_out(['ok' => false, 'error' => 'Please log in first.'], 401);
    $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
    flash('Please log in first 💕', 'info');
    redirect('login/login.php');
    return [];
}

function is_admin(): bool
{
    $u = current_user();
    return $u && in_array(strtolower($u['username']), array_map('strtolower', cfg('admins', [])), true);
}

/** Avatar <img> or a coloured initial when the picture is missing. */
function avatar_html(?array $u, string $class = 'avatar'): string
{
    $name = $u['username'] ?? '?';
    $path = $u['avatar'] ?? '';
    if ($path && strpos($path, 'default.png') === false && is_file(fs($path))) {
        return '<img class="' . e($class) . '" src="' . e(url(webp_or($path))) . '" alt="' . e($name) . '" loading="lazy" decoding="async">';
    }
    $hue = crc32(strtolower($name)) % 360;
    $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1));
    return '<span class="' . e($class) . ' avatar-initial" style="--h:' . $hue . '" aria-label="' . e($name) . '">' . e($initial) . '</span>';
}

function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) return '';
    $d = time() - $ts;
    if ($d < 0) $d = 0;
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    if ($d < 86400 * 7) return floor($d / 86400) . 'd ago';
    return date(date('Y', $ts) === date('Y') ? 'M j' : 'M j, Y', $ts);
}

/** Bytes from php.ini shorthand like "10M". */
function ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '') return 0;
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return $n;
}

function max_upload_bytes(): int
{
    $a = ini_bytes((string)ini_get('upload_max_filesize'));
    $b = ini_bytes((string)ini_get('post_max_size'));
    $vals = array_filter([$a, $b]);
    return $vals ? min($vals) : 10 * 1024 * 1024;
}

require_once __DIR__ . '/images.php';
