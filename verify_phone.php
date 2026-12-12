
<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/infobip_otp.php';

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');

$uid = (int)($_SESSION['pending_phone_user'] ?? 0);

if (!$uid) {
    redirect('register.php');
}

$pdo = db();

$stmt = $pdo->prepare(
    "SELECT u.id, u.phone, u.is_active, r.name AS role_name
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE u.id = ?
     LIMIT 1"
);

$stmt->execute([$uid]);
$client = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$client || $client['role_name'] !== 'client') {
    unset($_SESSION['pending_phone_user']);
    redirect('register.php');
}

if ((int)$client['is_active'] === 1) {
    unset($_SESSION['pending_phone_user']);
    redirect('login.php?as=client');
}

$error = '';
$success = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();

    $action = (string)($_POST['action'] ?? 'verify');

    if ($action === 'resend') {
        try {
            rg_issue_phone_otp(
                $pdo,
                $uid,
                $client['phone'],
                'sms'
            );

            $success = 'A new verification code has been requested. Please check your SMS messages.';

        } catch (Throwable $e) {
            error_log('RGPMS SMS resend error: ' . $e->getMessage());

            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to send a new code. Please try again.';
        }

    } elseif ($action === 'verify') {
        $code = trim((string)($_POST['otp'] ?? ''));

        if (!preg_match('/^[0-9]{6}$/', $code)) {
            $error = 'Please enter the complete six-digit verification code.';
        } else {
            try {
                $pdo->beginTransaction();

                $s = $pdo->prepare(
                    'SELECT *
                     FROM client_phone_otps
                     WHERE user_id = ?
                     FOR UPDATE'
                );

                $s->execute([$uid]);
                $otp = $s->fetch(PDO::FETCH_ASSOC);

                if (!$otp) {
                    $error = 'No verification code found. Please request a new code.';

                } elseif (
                    (new DateTimeImmutable(
                        $otp['expires_at'],
                        new DateTimeZone('UTC')
                    ))->getTimestamp() <= time()
                ) {
                    $error = 'Your verification code has expired. Please request a new one.';

                } elseif ((int)$otp['attempt_count'] >= 5) {
                    $error = 'Too many verification attempts. Please request a new code.';

                } else {
                    $pdo->prepare(
                        'UPDATE client_phone_otps
                         SET attempt_count = attempt_count + 1
                         WHERE user_id = ?'
                    )->execute([$uid]);

                    if (!password_verify($code, $otp['code_hash'])) {
                        $error = 'Incorrect verification code. Please try again.';
                    } else {
                        // Record successful phone verification.
                        $pdo->prepare(
                            'INSERT INTO client_verification_status
                             (user_id, phone_verified_at)
                             VALUES (?, UTC_TIMESTAMP())
                             ON DUPLICATE KEY UPDATE
                             phone_verified_at = UTC_TIMESTAMP()'
                        )->execute([$uid]);

                        // Activate the client account.
                        $pdo->prepare(
                            'UPDATE users
                             SET is_active = 1
                             WHERE id = ?'
                        )->execute([$uid]);

                        // Remove the used OTP.
                        $pdo->prepare(
                            'DELETE FROM client_phone_otps
                             WHERE user_id = ?'
                        )->execute([$uid]);
                    }
                }

                $pdo->commit();

                if ($error === '') {
                    // The OTP was verified and the account activated.
                    // Clear the public-session verification marker before
                    // switching to the independent client session.
                    unset($_SESSION['pending_phone_user']);

                    // Use the same authentication helper as login.php.
                    // It creates the rgpms_client session without affecting
                    // any admin or personnel sessions in other tabs.
                    login_user($uid);

                    flash_set(
                        'success',
                        'Your phone number is verified. Welcome to RGPMS!'
                    );

                    redirect('client/dashboard.php');
                }

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('RGPMS phone verification error: ' . $e->getMessage());

                $error = 'Verification is temporarily unavailable. Please try again.';
            }
        }

    } else {
        $error = 'Invalid verification action.';
    }
}

page_header('Verify phone', 'register');
?>

<div class="auth-wrap">
    <div class="card auth-card">
        <div class="card-body p-4 p-md-5">

            <div class="text-center mb-4">
                <div
                    class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                    style="width:64px;height:64px;background:rgba(30,85,170,.08);"
                    aria-hidden="true"
                >
                    <svg width="30" height="30" viewBox="0 0 24 24"
                         fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round"
                         stroke-linejoin="round">
                        <rect x="5" y="2" width="14" height="20" rx="2"/>
                        <path d="M11 18h2"/>
                        <path d="M8 6h8"/>
                    </svg>
                </div>

                <h2 class="h4 fw-bold mb-2">
                    Verify your mobile number
                </h2>

                <p class="text-muted mb-1">
                    Enter the six-digit verification code sent by SMS to
                </p>

                <p class="fw-semibold mb-2">
                    <?= e($client['phone']) ?>
                </p>

                <p class="small text-muted">
                    Your code expires in five minutes.
                </p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success" role="status">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <form method="post" id="otp-verification-form" class="mb-4">
                <?= csrf_field() ?>

                <input type="hidden" name="action" value="verify">
                <input type="hidden" name="otp" id="otp-value" value="">

                <label class="form-label fw-semibold d-block text-center mb-3">
                    Verification code
                </label>

                <div class="rg-otp-inputs" role="group" aria-label="Six-digit verification code">
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <input
                            class="rg-otp-digit"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]"
                            maxlength="1"
                            autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>"
                            aria-label="Digit <?= $i + 1 ?>"
                            data-otp-index="<?= $i ?>"
                        >
                    <?php endfor; ?>
                </div>

                <p class="small text-muted text-center mt-3 mb-4">
                    Enter the code you received by SMS.
                </p>

                <button
                    class="btn btn-brand w-100"
                    type="submit"
                    id="verify-otp-button"
                >
                    Verify Code
                </button>
            </form>

            <div class="text-center">
                <p class="small text-muted mb-2">
                    Didn't receive your verification code?
                </p>

                <form method="post" id="resend-otp-form">
                    <?= csrf_field() ?>

                    <input type="hidden" name="action" value="resend">

                    <button
                        class="btn btn-outline-secondary w-100"
                        type="submit"
                        id="resend-otp-button"
                    >
                        Resend SMS Code
                    </button>
                </form>

                <p class="small text-muted mt-3 mb-0">
                    You can request another code after 60 seconds.
                </p>
            </div>

        </div>
    </div>
</div>

<style>
.rg-otp-inputs {
    display: flex;
    justify-content: center;
    gap: 9px;
    width: 100%;
}

.rg-otp-digit {
    width: 48px;
    height: 56px;
    min-width: 0;
    border: 1px solid #d5dbe4;
    border-radius: 10px;
    background: #fff;
    color: #172033;
    text-align: center;
    font-size: 24px;
    font-weight: 700;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}

.rg-otp-digit:focus {
    border-color: #2865b4;
    box-shadow: 0 0 0 3px rgba(40,101,180,.12);
}

@media (max-width: 420px) {
    .rg-otp-inputs {
        gap: 6px;
    }

    .rg-otp-digit {
        width: 42px;
        height: 52px;
        font-size: 21px;
    }
}

@media (max-width: 350px) {
    .rg-otp-digit {
        width: 38px;
        height: 48px;
        font-size: 19px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = Array.from(
        document.querySelectorAll('.rg-otp-digit')
    );

    const form = document.getElementById('otp-verification-form');
    const hiddenOtp = document.getElementById('otp-value');
    const verifyButton = document.getElementById('verify-otp-button');
    const resendForm = document.getElementById('resend-otp-form');
    const resendButton = document.getElementById('resend-otp-button');

    function updateHiddenOtp() {
        hiddenOtp.value = inputs.map(input => input.value).join('');
    }

    function fillDigits(value, startIndex = 0) {
        const digits = value.replace(/\D/g, '');

        digits.split('').forEach((digit, offset) => {
            const target = inputs[startIndex + offset];

            if (target) {
                target.value = digit;
            }
        });

        updateHiddenOtp();

        const nextIndex = Math.min(
            startIndex + digits.length,
            inputs.length - 1
        );

        inputs[nextIndex].focus();
    }

    inputs.forEach((input, index) => {
        input.addEventListener('input', function () {
            const value = input.value.replace(/\D/g, '');

            if (value.length > 1) {
                fillDigits(value, index);
                return;
            }

            input.value = value;
            updateHiddenOtp();

            if (value && index < inputs.length - 1) {
                inputs[index + 1].focus();
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Backspace' && !input.value && index > 0) {
                inputs[index - 1].focus();
                inputs[index - 1].value = '';
                updateHiddenOtp();
            }

            if (event.key === 'ArrowLeft' && index > 0) {
                event.preventDefault();
                inputs[index - 1].focus();
            }

            if (event.key === 'ArrowRight' && index < inputs.length - 1) {
                event.preventDefault();
                inputs[index + 1].focus();
            }
        });

        input.addEventListener('paste', function (event) {
            event.preventDefault();

            const pasted = (
                event.clipboardData || window.clipboardData
            ).getData('text');

            fillDigits(pasted, index);
        });
    });

    form.addEventListener('submit', function (event) {
        updateHiddenOtp();

        if (!/^[0-9]{6}$/.test(hiddenOtp.value)) {
            event.preventDefault();
            alert('Please enter all six digits of your verification code.');

            const emptyInput = inputs.find(input => !input.value);
            (emptyInput || inputs[0]).focus();
            return;
        }

        verifyButton.disabled = true;
        verifyButton.textContent = 'Verifying...';
    });

    resendForm.addEventListener('submit', function () {
        resendButton.disabled = true;
        resendButton.textContent = 'Sending SMS...';
    });

    if (inputs.length) {
        inputs[0].focus();
    }
});
</script>

<?php page_footer(); ?>
