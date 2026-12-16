<?php
// includes/auth.php - session, login, hak akses, CSRF, audit log
require_once __DIR__ . '/../config/db.php';

// URL folder public/ di localhost (sesuaikan jika nama folder berbeda)
define('BASE_URL', '/EDMS/public');
define('SESSION_TIMEOUT', 1800);   // logout otomatis setelah 30 menit tidak aktif
define('MAX_FAILED_LOGINS', 5);    // akun dikunci setelah 5 kali salah password

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// Pilihan bahasa antarmuka: t(), current_lang(), lang_switcher()
require_once __DIR__ . '/lang.php';

/* ---------- Helper ---------- */

// Escape output HTML (anti XSS). Contoh di template: echo e($nama);
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . BASE_URL . $path);
    exit;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

// Taruh di dalam setiap form method="post"
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

// Panggil di awal setiap proses POST
function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        die(e(t('Token keamanan tidak valid. Muat ulang halaman dan coba lagi.')));
    }
}

/* ---------- Audit log ---------- */

function audit_log(string $action, ?int $documentId = null, ?array $details = null, ?int $userId = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO audit_logs (user_id, document_id, action, ip_address, user_agent, details_json)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId ?? ($_SESSION['user']['id'] ?? null),
        $documentId,
        $action,
        $_SERVER['REMOTE_ADDR'] ?? null,
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
    ]);
}

/* ---------- Login / logout ---------- */

// Mengembalikan true jika berhasil, atau pesan error (string)
function attempt_login(string $email, string $password)
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        audit_log('login_failed', null, ['email' => $email]);
        return t('Email atau password salah.');
    }
    if (!$user['is_active']) {
        audit_log('login_blocked', null, ['reason' => 'inactive'], (int) $user['id']);
        return t('Akun Anda dinonaktifkan. Hubungi administrator.');
    }
    if ($user['failed_logins'] >= MAX_FAILED_LOGINS) {
        audit_log('login_blocked', null, ['reason' => 'locked'], (int) $user['id']);
        return t('Akun terkunci karena terlalu banyak percobaan gagal. Hubungi administrator.');
    }
    if (!password_verify($password, $user['password'])) {
        db()->prepare('UPDATE users SET failed_logins = failed_logins + 1 WHERE id = ?')
            ->execute([$user['id']]);
        audit_log('login_failed', null, ['email' => $email], (int) $user['id']);
        $left = MAX_FAILED_LOGINS - ($user['failed_logins'] + 1);
        return $left > 0
            ? t('Email atau password salah. Sisa percobaan: {left}.', ['left' => $left])
            : t('Akun terkunci karena terlalu banyak percobaan gagal. Hubungi administrator.');
    }

    // Berhasil: ganti session ID (cegah session fixation)
    session_regenerate_id(true);

    db()->prepare('UPDATE users SET failed_logins = 0, last_login_at = NOW() WHERE id = ?')
        ->execute([$user['id']]);

    // Perbarui hash jika algoritma PHP berubah
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    // Ambil role dan permission
    $stmt = db()->prepare(
        'SELECT r.name FROM roles r JOIN role_user ru ON ru.role_id = r.id WHERE ru.user_id = ?'
    );
    $stmt->execute([$user['id']]);
    $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = db()->prepare(
        'SELECT DISTINCT p.name FROM permissions p
         JOIN permission_role pr ON pr.permission_id = p.id
         JOIN role_user ru ON ru.role_id = pr.role_id
         WHERE ru.user_id = ?'
    );
    $stmt->execute([$user['id']]);
    $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $_SESSION['user'] = [
        'id'            => (int) $user['id'],
        'name'          => $user['name'],
        'email'         => $user['email'],
        'department_id' => $user['department_id'] !== null ? (int) $user['department_id'] : null,
        'roles'         => $roles,
        'permissions'   => $permissions,
        'must_change_password' => (int) $user['must_change_password'] == 1,
    ];
    $_SESSION['last_activity'] = time();

    audit_log('login');
    return true;
}

function logout(): void
{
    if (!empty($_SESSION['user'])) {
        audit_log('logout');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ---------- Proteksi halaman ---------- */

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// Panggil di awal setiap halaman yang butuh login
// Panggil di awal setiap halaman yang butuh login
function require_login(): void
{
    if (empty($_SESSION['user'])) {
        redirect('/login.php');
    }
    if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_TIMEOUT) {
        audit_log('session_timeout');
        logout();
        redirect('/login.php?timeout=1');
    }
    $_SESSION['last_activity'] = time();

    // Wajib ganti password: semua halaman lain diarahkan ke change_password.php
    $page = basename($_SERVER['SCRIPT_NAME']);
    if (!empty($_SESSION['user']['must_change_password'])
        && !in_array($page, ['change_password.php', 'logout.php'], true)) {
        redirect('/change_password.php');
    }
}

function has_role(string $role): bool
{
    return in_array($role, $_SESSION['user']['roles'] ?? [], true);
}

function has_permission(string $permission): bool
{
    return in_array($permission, $_SESSION['user']['permissions'] ?? [], true);
}

// Contoh: require_permission('document.upload');
function require_permission(string $permission): void
{
    require_login();
    if (!has_permission($permission)) {
        audit_log('access_denied', null, ['permission' => $permission, 'page' => $_SERVER['REQUEST_URI'] ?? '']);
        http_response_code(403);
        die(e(t('403 - Anda tidak memiliki akses ke halaman ini.')));
    }
}