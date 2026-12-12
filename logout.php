<?php
/** RGPMS — role-specific sign-out, protected against forged requests. */
require_once __DIR__ . '/includes/auth.php';

$allowedRoles = ['admin', 'personnel', 'client'];
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'POST') {
    // Verify request authenticity before changing any signed-in role.
    csrf_check();
    $role = (string)($_POST['role'] ?? '');
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(400);
        exit('Invalid account role. Return to the dashboard and try again.');
    }

    // Remove only this role, keeping the other two role logins intact.
    if (!empty($_SESSION['rgpms_logins'][$role])) {
        logout_user($role);
        flash_set('success', ucfirst($role) . ' account signed out successfully.');
    }

    // Return to the neutral login form. A role-specific URL such as
    // ?as=client would reject personnel credentials in the same tab.
    // Explicit switch mode allows a new login without touching other roles.
    redirect('login.php?switch=1');
}

// Support bookmarked or cached GET sign-out links without signing anyone out.
// Present a safe, one-click confirmation using a POST + CSRF token.
if ($method === 'GET') {
    $role = (string)($_GET['role'] ?? '');
    if (!in_array($role, $allowedRoles, true) || empty($_SESSION['rgpms_logins'][$role])) {
        redirect('login.php?switch=1');
    }
    $roleLabel = ucfirst($role);
    // POST to the same role-scoped endpoint so its CSRF token is validated
    // in the session that generated it (not the public session).
    $action = htmlspecialchars((string)BASE_URL . '/logout.php?role=' . rawurlencode($role), ENT_QUOTES, 'UTF-8');
    $roleSafe = htmlspecialchars($role, ENT_QUOTES, 'UTF-8');
    $dashboard = htmlspecialchars((string)BASE_URL . '/' . $role . '/dashboard.php', ENT_QUOTES, 'UTF-8');
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign out · RGPMS</title>
    <style>
    body{font-family:system-ui,-apple-system,sans-serif;background:#f4f7fc;color:#10223a;margin:0;display:grid;place-items:center;min-height:100vh}
    main{width:min(440px,calc(100% - 36px));box-sizing:border-box;background:white;padding:32px;border:1px solid #dfe6f0;border-radius:18px;box-shadow:0 20px 45px #0f172a12}
    h1{margin:0 0 10px;font-size:1.5rem}p{color:#52657d;line-height:1.6}
    button{background:#2563eb;color:white;font:inherit;font-weight:700;border:0;border-radius:9px;padding:12px 18px;cursor:pointer}
    a{color:#2563eb;font-weight:600;text-decoration:none;margin-left:16px}
    </style></head><body><main><h1>Sign out of <?= htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8') ?>?</h1>
    <p>This signs out only your <?= $roleSafe ?> account. Other roles remain signed in.</p>
    <form method="post" action="<?= $action ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="role" value="<?= $roleSafe ?>">
      <button type="submit">Sign out</button><a href="<?= $dashboard ?>">Cancel</a>
    </form></main></body></html>
    <?php
    exit;
}

http_response_code(405);
header('Allow: GET, POST');
exit('Method not allowed.');
