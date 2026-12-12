
<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/infobip_otp.php';

// Keep registration accessible even when another portal is signed in.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
}

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();

    $name = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phoneInput = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');

    // SMS is the only verification channel.
    $channel = 'sms';

    // Normalize South African mobile numbers.
    $compactPhone = preg_replace('/[\s().-]+/', '', $phoneInput);
    $phone = '';

    if (preg_match('/^0[6-8][0-9]{8}$/', $compactPhone)) {
        $phone = '+27' . substr($compactPhone, 1);
    } elseif (preg_match('/^27[6-8][0-9]{8}$/', $compactPhone)) {
        $phone = '+' . $compactPhone;
    } elseif (preg_match('/^\+27[6-8][0-9]{8}$/', $compactPhone)) {
        $phone = $compactPhone;
    }

    // Validate registration details.
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $error = 'Please enter your full name (2 to 120 characters).';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) {
        $error = 'Please enter a valid email address.';
    } elseif ($phone === '') {
        $error = 'Please enter a valid South African mobile number.';
    } elseif (
        strlen($password) < 8 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password)
    ) {
        $error = 'Password must be at least 8 characters with uppercase, lowercase and a number.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            // Get client role.
            $roleStatement = $pdo->query(
                "SELECT id FROM roles WHERE name = 'client' LIMIT 1"
            );

            $roleId = $roleStatement->fetchColumn();

            if (!$roleId) {
                throw new RuntimeException('Client role is missing.');
            }

            // Create an inactive account until SMS verification.
            $userStatement = $pdo->prepare(
                'INSERT INTO users
                (role_id, full_name, email, phone, password_hash, is_active)
                VALUES (?, ?, ?, ?, ?, 0)'
            );

            $userStatement->execute([
                $roleId,
                $name,
                $email,
                $phone,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $userId = (int)$pdo->lastInsertId();

            // Create client profile.
            $clientStatement = $pdo->prepare(
                'INSERT INTO clients
                (user_id, company_name, contact_person, phone, email)
                VALUES (?, ?, ?, ?, ?)'
            );

            $clientStatement->execute([
                $userId,
                $name,
                $name,
                $phone,
                $email
            ]);

            $pdo->commit();

            // Track the account awaiting SMS verification.
            $_SESSION['pending_phone_user'] = $userId;

            try {
                rg_issue_phone_otp(
                    $pdo,
                    $userId,
                    $phone,
                    $channel
                );

                flash_set(
                    'success',
                    'A six-digit verification code has been requested. Please check your SMS messages.'
                );
            } catch (Throwable $sendError) {
                error_log(
                    'RGPMS OTP delivery failed: ' .
                    $sendError->getMessage()
                );

                flash_set(
                    'warning',
                    'Your account was created, but the verification SMS could not be sent. Please request another code.'
                );
            }

            // Automatically open the OTP verification page.
            redirect('verify_phone.php');

        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('RGPMS registration database error: ' . $e->getMessage());

            $error = $e->getCode() === '23000'
                ? 'An account with this email already exists.'
                : 'Registration unavailable. Please try again.';

        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('RGPMS registration error: ' . $e->getMessage());

            $error = 'Registration unavailable. Please contact the administrator.';
        }
    }
}

page_header('Create account', 'register');
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <div class="card-body p-4 p-md-5">

            <h2 class="h4 fw-bold">Create your client account</h2>

            <p class="text-muted">
                Explore company designs, save your ideas and
                upload inspiration photographs.
                You do not need an active project.
            </p>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post">
                <?= csrf_field() ?>

                <label class="form-label">Full name</label>
                <input
                    class="form-control mb-3"
                    name="full_name"
                    required
                    maxlength="120"
                    autocomplete="name"
                    value="<?= e($_POST['full_name'] ?? '') ?>"
                >

                <label class="form-label">Email address</label>
                <input
                    class="form-control mb-3"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    value="<?= e($_POST['email'] ?? '') ?>"
                >

                <label class="form-label">Mobile number</label>
                <input
                    class="form-control mb-3"
                    name="phone"
                    type="tel"
                    inputmode="tel"
                    autocomplete="tel"
                    maxlength="24"
                    required
                    pattern="(?:0[6-8][0-9]{8}|(?:\+?27)[6-8][0-9]{8})"
                    title="Enter a South African mobile number"
                    placeholder="Enter mobile number"
                    value="<?= e($_POST['phone'] ?? '') ?>"
                >

                <p class="small text-muted mb-3">
                    We will send a six-digit verification code by SMS.
                </p>

                <label class="form-label">Password</label>
                <div class="input-group mb-2">
                    <input
                        id="rg-register-password"
                        type="password"
                        class="form-control"
                        name="password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                    <button
                        class="btn btn-outline-secondary"
                        type="button"
                        data-password-toggle="rg-register-password"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        Show
                    </button>
                </div>

                <p class="small text-muted">
                    8+ characters, uppercase, lowercase and a number.
                </p>

                <label class="form-label">Confirm password</label>
                <div class="input-group mb-4">
                    <input
                        id="rg-register-confirm"
                        type="password"
                        class="form-control"
                        name="confirm"
                        autocomplete="new-password"
                        required
                    >
                    <button
                        class="btn btn-outline-secondary"
                        type="button"
                        data-password-toggle="rg-register-confirm"
                        aria-label="Show confirmation password"
                        aria-pressed="false"
                    >
                        Show
                    </button>
                </div>

                <button class="btn btn-brand w-100" type="submit">
                    Create account
                </button>
            </form>

            <p class="small text-center mt-3">
                Already registered?
                <a href="<?= BASE_URL ?>/login.php">Sign In</a>
            </p>

        </div>
    </div>
</div>

<script
    src="<?= BASE_URL ?>/assets/js/password-visibility.js"
    defer>
</script>

<?php page_footer(); ?>
