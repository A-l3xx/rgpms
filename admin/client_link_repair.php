<?php
/** Repair legacy client profiles not linked to their portal user.
 * Only an administrator can explicitly approve an unambiguous email match.
 */
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$pdo = db();
$errors = [];
$messages = [];
$cols = $pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('user_id', $cols, true)) {
    http_response_code(500);
    exit('Database update required: clients.user_id column is missing. Back up the database and update its schema before repairing client links.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $clientId = filter_input(INPUT_POST, 'client_id', FILTER_VALIDATE_INT);
    $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    if (!$clientId || !$userId) $errors[] = 'Invalid client or account.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $check = $pdo->prepare("SELECT c.id FROM clients c JOIN users u
                ON LOWER(TRIM(u.email)) = LOWER(TRIM(c.email))
                JOIN roles r ON r.id = u.role_id AND r.name = 'client'
                WHERE c.id = ? AND u.id = ? AND c.user_id IS NULL
                  AND u.is_active = 1 AND c.email IS NOT NULL AND TRIM(c.email) <> ''
                  AND (SELECT COUNT(*) FROM users u2 JOIN roles r2 ON r2.id=u2.role_id
                       WHERE LOWER(TRIM(u2.email))=LOWER(TRIM(c.email)) AND r2.name='client' AND u2.is_active=1)=1
                  AND NOT EXISTS (SELECT 1 FROM clients other WHERE other.user_id=u.id)
                FOR UPDATE");
            $check->execute([$clientId, $userId]);
            if (!$check->fetchColumn()) throw new RuntimeException('Link is not eligible. Refresh and verify the account email and ownership.');
            $upd = $pdo->prepare('UPDATE clients SET user_id = ? WHERE id = ? AND user_id IS NULL');
            $upd->execute([$userId, $clientId]);
            if ($upd->rowCount() !== 1) throw new RuntimeException('The client profile changed. Refresh and retry.');
            $pdo->commit();
            $messages[] = 'Client portal account linked. Existing projects for this client are now visible after the client signs in again.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Link not changed: ' . $e->getMessage();
        }
    }
}
// Suggest only unique active client-role user matches with no existing client profile.
$rows = $pdo->query("SELECT c.id AS client_id, c.company_name, c.email, u.id AS user_id, u.full_name
    FROM clients c JOIN users u ON LOWER(TRIM(u.email))=LOWER(TRIM(c.email))
    JOIN roles r ON r.id=u.role_id AND r.name='client'
    WHERE c.user_id IS NULL AND u.is_active=1 AND c.email IS NOT NULL AND TRIM(c.email)<>''
      AND (SELECT COUNT(*) FROM users u2 JOIN roles r2 ON r2.id=u2.role_id
           WHERE LOWER(TRIM(u2.email))=LOWER(TRIM(c.email)) AND r2.name='client' AND u2.is_active=1)=1
      AND NOT EXISTS (SELECT 1 FROM clients other WHERE other.user_id=u.id)
    ORDER BY c.company_name")->fetchAll(PDO::FETCH_ASSOC);
page_header('Repair client links', 'clients');
page_heading('Repair client links', 'Connect existing client profiles to their portal accounts');
?>
<div class="container py-3">
<p>Review each suggested match carefully. A matching email alone is not proof of ownership. Only link accounts after confirming the client identity. Existing projects will remain attached to their current client profile.</p>
<?php foreach ($errors as $msg): ?><div class="alert alert-danger"><?= e($msg) ?></div><?php endforeach; ?>
<?php foreach ($messages as $msg): ?><div class="alert alert-success"><?= e($msg) ?></div><?php endforeach; ?>
<?php if (!$rows): ?><div class="alert alert-info">No eligible unlinked profiles were found. If a project is still missing, verify that the client signed into the correct email account and that the project's assigned client is correct.</div><?php endif; ?>
<?php foreach ($rows as $row): ?>
<div class="card mb-3"><div class="card-body">
<strong><?= e($row['company_name']) ?></strong> — <?= e($row['email']) ?><br>
Portal account: <?= e($row['full_name']) ?> (ID <?= (int)$row['user_id'] ?>)
<form method="post" class="mt-2">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
<input type="hidden" name="user_id" value="<?= (int)$row['user_id'] ?>">
<button class="btn btn-primary" type="submit">Confirm identity and link account</button>
</form></div></div>
<?php endforeach; ?>
</div>
<?php page_footer(); ?>
