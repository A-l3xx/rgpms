<?php
/** RG PMS — independent role authentication within one browser session. */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/session.php';

// The portal is selected from the trusted server-side PHP route, not a request parameter.
function portal_context(): ?string {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === '' || !str_ends_with(strtolower($script), '.php')) {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    }
    if (preg_match('~/(admin|client|personnel)/[^/]+\.php$~i', $script, $m)) return strtolower($m[1]);
    return null;
}

function portal_role(): ?string {
    // Protected admin/client/personnel routes always determine their own role.
    $context = portal_context();
    if ($context !== null) return $context;

    // Shared account pages need the role from the initiating dashboard.
    // This selects an existing authenticated session; it never grants a role.
    $path = basename((string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: ''));
    $sharedPages = ['profile.php', 'user_guide.php', 'notifications.php', 'password_change.php'];
    $requested = (string)($_GET['portal'] ?? $_POST['portal'] ?? '');
    if (in_array($path, $sharedPages, true)
        && in_array($requested, ['admin', 'personnel', 'client'], true)) {
        return $requested;
    }
    return $_SESSION['rgpms_last_role'] ?? null;
}

session_enforce_timeouts();

function current_user(): ?array {
    static $cache = [];
    $role = portal_role();
    if (!$role || !in_array($role, ['admin', 'personnel', 'client'], true)) return null;
    if (array_key_exists($role, $cache)) return $cache[$role];
    $uid = (int)($_SESSION['rgpms_logins'][$role] ?? 0);
    if (!$uid) return $cache[$role] = null;
    $stmt = db()->prepare('SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id=u.role_id WHERE u.id=? LIMIT 1');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
    if (!$user || $user['role_name'] !== $role || (isset($user['is_active']) && !$user['is_active'])) {
        unset($_SESSION['rgpms_logins'][$role]);
        return $cache[$role] = null;
    }
    return $cache[$role] = $user;
}

function rg_protected_no_cache(): void {
    if (!headers_sent()) {
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

function require_login(): void {
    rg_protected_no_cache();
    if (!current_user()) {
        flash_set('warning', 'Please sign in to continue.');
        $targetRole = portal_context();
        redirect('login.php' . ($targetRole ? '?as=' . rawurlencode($targetRole) . '&switch=1' : '?switch=1'));
    }
}

function require_role(string|array $roles): void {
    $roles = is_array($roles) ? $roles : [$roles];
    $context = portal_context();
    // A route for one role must never silently fall back to another role.
    if ($context && !in_array($context, $roles, true)) {
        http_response_code(403);
        exit('Access denied.');
    }
    require_login();
    $user = current_user();
    if (!$user || !in_array($user['role_name'], $roles, true)) {
        http_response_code(403);
        exit('Access denied.');
    }
}

function login_user(int $userId): void {
    $stmt = db()->prepare('SELECT r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? LIMIT 1');
    $stmt->execute([$userId]);
    $role = $stmt->fetchColumn();
    if (!in_array($role, ['admin', 'personnel', 'client'], true)) throw new RuntimeException('Invalid login role.');
    // Generic login.php starts in the public session. Never save an
    // authenticated role there: protected /admin, /personnel and /client
    // routes open separate session cookies and would not see that login.
    if (($GLOBALS['rg_session_scope'] ?? 'public') !== $role) {
        rg_switch_to_role_session($role);
    }
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not secure the login session. Please try again.');
    }
    // Keep other role sessions intact in separate browser tabs.
    $_SESSION['rgpms_logins'][$role] = $userId;
    $_SESSION['rgpms_last_role'] = $role;
    $_SESSION['__session_start'] ??= time();
    $_SESSION['__last_activity'] = time();
    $_SESSION['__last_regen'] = time();
    try { db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$userId]); }
    catch (Exception $e) { /* optional column */ }
}

function logout_user(?string $role = null): void {
    $role = $role ?? portal_role();
    if ($role && in_array($role, ['admin', 'personnel', 'client'], true)) {
        unset($_SESSION['rgpms_logins'][$role]);
        if (($_SESSION['rgpms_last_role'] ?? null) === $role) {
            $_SESSION['rgpms_last_role'] = null;
            foreach (['admin', 'personnel', 'client'] as $other) {
                if (!empty($_SESSION['rgpms_logins'][$other])) { $_SESSION['rgpms_last_role'] = $other; break; }
            }
        }
    }
    // Retain the shared PHP session and other role logins.
    @session_regenerate_id(true);
}
