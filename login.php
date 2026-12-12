<?php
require_once __DIR__ . '/includes/layout.php';

// Keep the original single sign-in form. Do not redirect just because
// another role is already signed in using this browser.

// Session-end messages (idle timeout / logout / expired)
$endReason = $_COOKIE['rgpms_session_end'] ?? '';
if ($endReason === 'idle_timeout') {
    flash_set('warning', 'You were signed out after a period of inactivity.');
} elseif ($endReason === 'absolute_timeout') {
    flash_set('warning', 'Your session has expired. Please sign in again.');
} elseif ($endReason === 'logout') {
    flash_set('success', 'You have been signed out.');
} elseif ($endReason === 'user_removed') {
    flash_set('error', 'Your account is no longer active.');
}
if ($endReason !== '') {
    setcookie('rgpms_session_end', '', time() - 3600, '/');
}

$requestedRole = (string)($_GET['as'] ?? $_POST['login_role'] ?? '');
if (!in_array($requestedRole, ['admin', 'personnel', 'client'], true)) $requestedRole = '';
$roleTitles = ['admin' => 'Administrator', 'personnel' => 'Personnel', 'client' => 'Client'];
$roleDashboards = [
    'admin' => 'admin/dashboard.php',
    'personnel' => 'personnel/dashboard.php',
    'client' => 'client/dashboard.php',
];

// Login entry points should recognise the existing login for the selected role.
// Role selection is verified against the database: a session flag alone is not
// enough to grant access. ?switch=1 explicitly opens the form to add another role.
function rg_login_role_is_active(string $role): bool {
    $uid = (int)($_SESSION['rgpms_logins'][$role] ?? 0);
    if ($uid <= 0) return false;
    $stmt = db()->prepare('SELECT r.name AS role_name, u.is_active FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? LIMIT 1');
    $stmt->execute([$uid]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    return $record && $record['role_name'] === $role && (int)$record['is_active'] === 1;
}

// Only a role-specific sign-in entry point may redirect a user to that
// role's already-authenticated dashboard. The generic login page must
// always display the sign-in form: otherwise a stale public-session role
// creates an endless login <-> dashboard redirect loop.
if ($_SERVER['REQUEST_METHOD'] === 'GET'
    && $requestedRole !== ''
    && ($_GET['switch'] ?? '') !== '1'
    && rg_login_role_is_active($requestedRole)) {
    redirect($roleDashboards[$requestedRole]);
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash']) && (!$requestedRole || $user['role_name'] === $requestedRole)) {
        if (isset($user['is_active']) && !$user['is_active']) {
            $error = 'This account has been deactivated. Please contact the administrator.';
        } elseif ($user['role_name'] === 'client' && (function() use ($user) {
            // Legacy clients have no verification-status row; do not lock them out.
            $st=db()->prepare('SELECT phone_verified_at FROM client_verification_status WHERE user_id=?');
            $st->execute([(int)$user['id']]);
            $verified=$st->fetchColumn();
            return $verified === false ? false : !$verified;
        })()) {
            $error='Please verify your phone number before signing in.';
        } else {
            login_user((int)$user['id']);
            flash_set('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect(match ($user['role_name']) {
                'admin'     => 'admin/dashboard.php',
                'personnel' => 'personnel/dashboard.php',
                default     => 'client/dashboard.php',
            });
        }
    } else {
        $error = 'Invalid email or password.';
    }
}

page_header('Sign in', 'login');
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="card-body p-4 p-md-5">
      <div class="text-center mb-4">
        <img src="<?= BASE_URL ?>/assets/img/logo-full.png" alt="<?= APP_NAME ?> logo" style="max-width:180px;height:auto;margin:0 auto .75rem;display:block">
        <h4 class="fw-semibold mb-0"><?= $requestedRole ? e($roleTitles[$requestedRole] . ' Sign In') : 'Sign in to ' . e(APP_SYSTEM_NAME) ?></h4>
        <p class="text-muted small mb-0"><?= APP_NAME ?></p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="login_role" value="<?= e($requestedRole) ?>">
        <div class="mb-3">
          <label class="form-label required">Email address</label>
          <input type="email" name="email" class="form-control" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
        </div>
        <div class="mb-4">
          <label class="form-label required">Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button class="btn btn-brand w-100 py-2">Sign in</button>
      </form>

      <p class="small text-muted text-center mt-3 mb-0">Sign in with your account credentials to access your dashboard.</p>
      <?php if ($requestedRole === '' && !empty($_SESSION['rgpms_logins'])): ?>
        <p class="text-center small mt-2"><a href="<?= BASE_URL ?>/login.php?switch=1">Sign in to another account</a></p>
      <?php endif; ?>
      <hr class="my-4">
      <p class="text-center small text-muted mb-0">New client? <a href="<?= BASE_URL ?>/register.php">Create an account</a> to save design ideas and explore company templates.</p>
    </div>
  </div>
</div>
<?php page_footer(); ?>