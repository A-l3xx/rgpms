<?php
require_once __DIR__ . '/includes/layout.php';
require_login();
$user = current_user();
$errors = [];
$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!password_verify($current, (string)$user['password_hash'])) $errors[] = 'Current password is incorrect.';
    if (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/[0-9]/', $new)) $errors[] = 'New password must have at least 8 characters with uppercase, lowercase and a number.';
    if ($new !== $confirm) $errors[] = 'Passwords do not match.';
    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), (int)$user['id']]);
        $success = true;
    }
}
page_header('Change password','profile');
?>
<div class="container py-4"><div class="card shadow-sm mx-auto" style="max-width:580px"><div class="card-body p-4">
<h1 class="h4 mb-3">Change your password</h1>
<p class="text-muted">Confirm your current password to choose a new one. No verification code is required.</p>
<?php if ($success): ?><div class="alert alert-success">Password changed successfully.</div><?php endif; ?>
<?php foreach($errors as $error): ?><div class="alert alert-danger"><?=e($error)?></div><?php endforeach; ?>
<form method="post" action="<?=BASE_URL?>/password_change.php?portal=<?=urlencode((string)portal_role())?>" autocomplete="off"><?=csrf_field()?>
<label class="form-label" for="current_password">Current password</label><div class="input-group mb-3"><input class="form-control" type="password" id="current_password" name="current_password" required autocomplete="current-password"><button class="btn btn-outline-secondary" type="button" data-password-toggle="current_password">Show</button></div>
<label class="form-label" for="new_password">New password</label><div class="input-group mb-3"><input class="form-control" type="password" id="new_password" name="new_password" minlength="8" required autocomplete="new-password"><button class="btn btn-outline-secondary" type="button" data-password-toggle="new_password">Show</button></div>
<label class="form-label" for="confirm_password">Confirm new password</label><div class="input-group mb-4"><input class="form-control" type="password" id="confirm_password" name="confirm_password" minlength="8" required autocomplete="new-password"><button class="btn btn-outline-secondary" type="button" data-password-toggle="confirm_password">Show</button></div>
<button class="btn btn-brand">Update password</button> <a class="btn btn-outline-secondary" href="<?=BASE_URL?>/profile.php?portal=<?=urlencode((string)portal_role())?>">Cancel</a>
</form></div></div></div>
<script src="<?=BASE_URL?>/assets/js/password-visibility.js" defer></script>
<?php page_footer(); ?>
