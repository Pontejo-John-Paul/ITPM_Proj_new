<?php
// teacher-reset.php
// Opened via reset link: teacher-reset.php?token=XXXXXXXX
// Validates token from password_resets_teacher table.
// On success → updates teacher_password in kinder_db → teacher table.

require_once __DIR__ . '/mailer.php';

$error       = '';
$success     = false;
$token       = trim($_GET['token'] ?? $_POST['token'] ?? '');
$valid       = false;
$reset_email = '';

$pdo = null;
try {
    $pdo = getDB();
} catch (PDOException $e) {
    $error = 'Database error. Please try again later.';
}

// ── Step 1: Validate token ──
if ($pdo && $token && !$error) {
    $stmt = $pdo->prepare(
        "SELECT email, expires_at FROM password_resets_teacher
         WHERE token = :token
         LIMIT 1"
    );
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        // Use PHP time comparison to avoid timezone mismatch with MySQL
        if (strtotime($row['expires_at']) > time()) {
            $valid       = true;
            $reset_email = $row['email'];
        } else {
            $error = 'This reset link is invalid or has already expired.';
        }
    } else {
        $error = 'This reset link is invalid or has already expired.';
    }
}

// ── Step 2: Handle password reset submission ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo && $valid) {
    $new_password     = trim($_POST['new_password']     ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    if (!$new_password || !$confirm_password) {
        $error = 'Please fill in all fields.';
    } elseif (strlen($new_password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $hash = password_hash($new_password, PASSWORD_DEFAULT);

            // Update teacher_password in teacher table
            $pdo->prepare(
                "UPDATE teacher
                 SET teacher_password = :hash
                 WHERE teacher_email = :email"
            )->execute([':hash' => $hash, ':email' => $reset_email]);

            // Delete used token
            $pdo->prepare(
                "DELETE FROM password_resets_teacher WHERE email = :email"
            )->execute([':email' => $reset_email]);

            $success = true;

        } catch (PDOException $e) {
            $error = 'Database error. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — E-KINDER Teacher</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --green-dark:  #0d5407;
            --green-mid:   #1a7a0d;
            --green-light: #e8f5e2;
            --accent:      #f59e0b;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Nunito', sans-serif;
            min-height: 100vh;
            display: flex;
            background: #f0f7ee;
            overflow: hidden;
        }

        /* ── LEFT PANEL ── */
        .left-panel {
            width: 55%;
            background: var(--green-dark);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 60px 48px;
            position: relative;
            overflow: hidden;
        }
        .left-panel::before {
            content: '';
            position: absolute;
            top: -120px; right: -120px;
            width: 420px; height: 420px;
            border-radius: 50%;
            background: rgba(255,255,255,0.04);
        }
        .left-panel::after {
            content: '';
            position: absolute;
            bottom: -80px; left: -80px;
            width: 300px; height: 300px;
            border-radius: 50%;
            background: rgba(255,255,255,0.03);
        }
        .brand-name {
            font-family: 'Fredoka One', cursive;
            font-size: 3.2rem;
            color: #fff;
            letter-spacing: 2px;
            margin-bottom: 8px;
            text-shadow: 0 4px 16px rgba(0,0,0,0.2);
        }
        .brand-tagline {
            font-size: 1rem;
            color: rgba(255,255,255,0.65);
            font-weight: 600;
            margin-bottom: 52px;
            letter-spacing: 0.5px;
        }
        .float-cards {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            justify-content: center;
            position: relative;
            z-index: 1;
        }
        .float-card {
            background: rgba(255,255,255,0.1);
            border: 1.5px solid rgba(255,255,255,0.15);
            border-radius: 18px;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            backdrop-filter: blur(6px);
            animation: floatUp 3s ease-in-out infinite;
        }
        .float-card:nth-child(2) { animation-delay: 0.5s; }
        .float-card:nth-child(3) { animation-delay: 1s; }
        .float-card:nth-child(4) { animation-delay: 1.5s; }
        @keyframes floatUp {
            0%,100% { transform: translateY(0); }
            50%      { transform: translateY(-7px); }
        }
        .float-card-icon  { font-size: 1.5rem; }
        .float-card-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.88rem;
            color: rgba(255,255,255,0.9);
        }

        /* ── RIGHT PANEL ── */
        .right-panel {
            width: 45%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 48px 40px;
            background: #fff;
        }
        .login-box { width: 100%; max-width: 380px; }

        .back-link {
            display: inline-flex; align-items: center; gap: 6px;
            font-family: 'Fredoka One', cursive;
            font-size: 0.85rem; color: #aaa;
            text-decoration: none; margin-bottom: 28px;
            transition: color 0.2s;
        }
        .back-link:hover { color: var(--green-dark); }

        .login-greeting {
            font-family: 'Fredoka One', cursive;
            font-size: 2rem;
            color: var(--green-dark);
            margin-bottom: 6px;
        }
        .login-sub {
            font-size: 0.92rem;
            color: #aaa;
            font-weight: 600;
            margin-bottom: 36px;
            line-height: 1.6;
        }

        /* Success box */
        .success-box {
            background: #f0fdf4;
            border: 1.5px solid #86efac;
            border-radius: 16px;
            padding: 28px 24px;
            text-align: center;
            margin-bottom: 24px;
        }
        .success-box-icon  { font-size: 3rem; margin-bottom: 14px; display: block; }
        .success-box-title { font-family: 'Fredoka One', cursive; font-size: 1.4rem; color: var(--green-dark); margin-bottom: 8px; }
        .success-box-text  { font-size: 0.88rem; color: #888; font-weight: 700; line-height: 1.6; margin-bottom: 20px; }

        /* Invalid / expired box */
        .invalid-box {
            background: #fff0f0;
            border: 1.5px solid #fca5a5;
            border-radius: 16px;
            padding: 28px 24px;
            text-align: center;
            margin-bottom: 24px;
        }
        .invalid-box-icon  { font-size: 3rem; margin-bottom: 14px; display: block; }
        .invalid-box-title { font-family: 'Fredoka One', cursive; font-size: 1.4rem; color: #dc2626; margin-bottom: 8px; }
        .invalid-box-text  { font-size: 0.88rem; color: #888; font-weight: 700; line-height: 1.6; }

        .form-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.85rem; color: #555;
            margin-bottom: 6px; display: block;
        }
        .form-control-custom {
            width: 100%;
            padding: 13px 44px 13px 44px;
            border: 2px solid #e8e8e8;
            border-radius: 14px;
            font-family: 'Nunito', sans-serif;
            font-size: 0.95rem; font-weight: 700;
            color: #2d2d2d; background: #fafafa;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }
        .form-control-custom:focus {
            border-color: var(--green-dark); background: #fff;
            box-shadow: 0 0 0 4px rgba(13,84,7,0.08);
        }
        .form-control-custom::placeholder { color: #ccc; font-weight: 600; }

        .input-wrap {
            position: relative; margin-bottom: 20px;
        }
        .input-icon {
            position: absolute; left: 14px; top: 50%;
            transform: translateY(-50%);
            color: #ccc; font-size: 0.95rem;
            pointer-events: none; transition: color 0.2s;
        }
        .input-wrap:focus-within .input-icon { color: var(--green-dark); }

        .toggle-pass {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            color: #ccc; cursor: pointer;
            font-size: 0.9rem; padding: 0;
            transition: color 0.2s;
        }
        .toggle-pass:hover { color: var(--green-dark); }

        /* Password strength bar */
        .strength-bar-wrap {
            height: 6px; background: #f0f0f0;
            border-radius: 99px;
            margin-top: -14px; margin-bottom: 20px;
            overflow: hidden;
        }
        .strength-bar {
            height: 100%; width: 0%;
            border-radius: 99px;
            transition: width 0.3s, background 0.3s;
        }

        .btn-reset {
            width: 100%; padding: 14px;
            background: var(--green-dark); color: #fff;
            border: none; border-radius: 14px;
            font-family: 'Fredoka One', cursive; font-size: 1.1rem;
            cursor: pointer; margin-top: 8px;
            box-shadow: 0 6px 20px rgba(13,84,7,0.3);
            transition: transform 0.2s cubic-bezier(.34,1.56,.64,1), box-shadow 0.2s, background 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-reset:hover {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 10px 28px rgba(13,84,7,0.35);
            background: var(--green-mid);
        }
        .btn-reset:active { transform: scale(0.98); }

        .btn-go-login {
            width: 100%; padding: 14px;
            background: var(--green-dark); color: #fff;
            border: none; border-radius: 14px;
            font-family: 'Fredoka One', cursive; font-size: 1.05rem;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(13,84,7,0.28);
            display: flex; align-items: center; justify-content: center; gap: 8px;
            text-decoration: none;
            transition: transform 0.2s, background 0.2s;
        }
        .btn-go-login:hover { background: var(--green-mid); transform: translateY(-2px); color: #fff; }

        .error-msg {
            background: #fff0f0; border: 1.5px solid #fca5a5;
            border-radius: 12px; padding: 11px 14px;
            font-size: 0.85rem; font-weight: 700; color: #dc2626;
            margin-bottom: 20px;
            display: flex; align-items: center; gap: 8px;
            animation: shakeErr 0.4s ease;
        }
        @keyframes shakeErr {
            0%,100% { transform: translateX(0); }
            25%      { transform: translateX(-6px); }
            75%      { transform: translateX(6px); }
        }
        .divider { height: 1px; background: #f0f0f0; margin: 24px 0; }

        /* ══════════════════════════════════════
           CIRCULAR LOADING OVERLAY
        ══════════════════════════════════════ */
        .loading-overlay {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(8px);
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            gap: 24px;
            opacity: 0; pointer-events: none;
            transition: opacity 0.3s ease;
        }
        .loading-overlay.show { opacity: 1; pointer-events: all; }

        .circle-loader {
            position: relative;
            width: 90px; height: 90px;
        }
        .circle-loader svg {
            width: 90px; height: 90px;
            transform: rotate(-90deg);
        }
        .circle-track {
            fill: none;
            stroke: #e8f5e2;
            stroke-width: 6;
        }
        .circle-arc {
            fill: none;
            stroke: var(--green-dark);
            stroke-width: 6;
            stroke-linecap: round;
            stroke-dasharray: 220;
            stroke-dashoffset: 220;
            transition: stroke-dashoffset 5s linear;
        }
        .circle-arc.sending { stroke-dashoffset: 0; }

        .circle-inner {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.6rem;
        }
        .loading-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.4rem; color: var(--green-dark);
        }
        .loading-sub {
            font-size: 0.85rem; color: #aaa; font-weight: 700;
        }

        @media (max-width: 768px) {
            body { flex-direction: column; overflow: auto; }
            .left-panel { width: 100%; padding: 40px 24px; }
            .right-panel { width: 100%; padding: 40px 24px; }
            .float-cards { display: none; }
        }
    </style>
</head>
<body>

<!-- ══ CIRCULAR LOADING OVERLAY ══ -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="circle-loader">
        <svg viewBox="0 0 90 90">
            <circle class="circle-track" cx="45" cy="45" r="35"/>
            <circle class="circle-arc" id="circleArc" cx="45" cy="45" r="35"/>
        </svg>
        <div class="circle-inner">🔐</div>
    </div>
    <div class="loading-title">Resetting Password...</div>
    <div class="loading-sub" id="loadingSub">Please wait a moment</div>
</div>

<!-- LEFT -->
<div class="left-panel">
    <div class="brand-name">E-KINDER</div>
    <div class="brand-tagline">Teacher Management Portal</div>
    <div class="float-cards">
        <div class="float-card">
            <span class="float-card-icon">🦸</span>
            <span class="float-card-label">National Heroes</span>
        </div>
        <div class="float-card">
            <span class="float-card-icon">🫀</span>
            <span class="float-card-label">Human Body</span>
        </div>
        <div class="float-card">
            <span class="float-card-icon">🐾</span>
            <span class="float-card-label">Animals</span>
        </div>
        <div class="float-card">
            <span class="float-card-icon">✏️</span>
            <span class="float-card-label">Spelling</span>
        </div>
    </div>
</div>

<!-- RIGHT -->
<div class="right-panel">
    <div class="login-box">

        <?php if ($success): ?>

        <!-- ── SUCCESS ── -->
        <div class="success-box">
            <span class="success-box-icon">🎉</span>
            <div class="success-box-title">Password Reset!</div>
            <div class="success-box-text">
                Your password has been updated successfully.<br>
                You can now login with your new password.
            </div>
        </div>
        <a href="teacher-login.php" class="btn-go-login">
            <i class="fas fa-sign-in-alt"></i> Go to Login
        </a>

        <?php elseif (!$valid): ?>

        <!-- ── INVALID / EXPIRED TOKEN ── -->
        <div class="invalid-box">
            <span class="invalid-box-icon">⛔</span>
            <div class="invalid-box-title">Link Expired!</div>
            <div class="invalid-box-text">
                This reset link is invalid or has already expired.<br>
                Please request a new one.
            </div>
        </div>
        <a href="teacher-forgot.php" class="btn-go-login" style="background:var(--accent);box-shadow:0 6px 20px rgba(245,158,11,0.3);">
            <i class="fas fa-paper-plane"></i> Request New Link
        </a>

        <div class="divider"></div>
        <div style="text-align:center;">
            <a href="teacher-login.php"
               style="font-family:'Fredoka One',cursive; font-size:0.85rem; color:#aaa; text-decoration:none;"
               onmouseover="this.style.color='#0d5407'"
               onmouseout="this.style.color='#aaa'">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        </div>

        <?php else: ?>

        <!-- ── RESET FORM ── -->
        <a href="teacher-login.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>

        <div class="login-greeting">Reset Password</div>
        <div class="login-sub">Enter and confirm your new password below.</div>

        <?php if ($error): ?>
        <div class="error-msg">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="teacher-reset.php?token=<?php echo urlencode($token); ?>" autocomplete="off">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

            <label class="form-label" for="new_password">New Password</label>
            <div class="input-wrap">
                <i class="fas fa-lock input-icon"></i>
                <input type="password" id="new_password" name="new_password"
                       class="form-control-custom"
                       placeholder="Enter new password"
                       required autofocus
                       oninput="checkStrength(this.value)">
                <button type="button" class="toggle-pass" onclick="togglePass('new_password','eye1')">
                    <i class="fas fa-eye" id="eye1"></i>
                </button>
            </div>
            <!-- Password strength bar -->
            <div class="strength-bar-wrap">
                <div class="strength-bar" id="strengthBar"></div>
            </div>

            <label class="form-label" for="confirm_password">Confirm New Password</label>
            <div class="input-wrap">
                <i class="fas fa-lock input-icon"></i>
                <input type="password" id="confirm_password" name="confirm_password"
                       class="form-control-custom"
                       placeholder="Confirm new password"
                       required>
                <button type="button" class="toggle-pass" onclick="togglePass('confirm_password','eye2')">
                    <i class="fas fa-eye" id="eye2"></i>
                </button>
            </div>

            <button type="submit" class="btn-reset">
                <i class="fas fa-shield-alt"></i> Reset Password
            </button>
        </form>

        <?php endif; ?>

    </div>
</div>

<script>
function togglePass(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon  = document.getElementById(iconId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}

function checkStrength(val) {
    const bar = document.getElementById('strengthBar');
    if (!bar) return;
    let score = 0;
    if (val.length >= 6)           score++;
    if (val.length >= 10)          score++;
    if (/[A-Z]/.test(val))         score++;
    if (/[0-9]/.test(val))         score++;
    if (/[^A-Za-z0-9]/.test(val))  score++;

    const levels = [
        { w: '0%',   bg: 'transparent' },
        { w: '25%',  bg: '#ef4444' },
        { w: '50%',  bg: '#f59e0b' },
        { w: '75%',  bg: '#3b82f6' },
        { w: '90%',  bg: '#22c55e' },
        { w: '100%', bg: '#16a34a' },
    ];
    bar.style.width      = levels[score].w;
    bar.style.background = levels[score].bg;
}

// Show circular loading on reset form submit
document.querySelector('form[method="POST"]')?.addEventListener('submit', function (e) {
    const newPass     = document.getElementById('new_password').value;
    const confirmPass = document.getElementById('confirm_password').value;

    // ── Client-side validation BEFORE showing loading ──
    // Remove any existing JS error
    const existing = document.getElementById('js-error');
    if (existing) existing.remove();

    if (newPass.length < 6) {
        e.preventDefault();
        showJsError('Password must be at least 6 characters.');
        return;
    }

    if (newPass !== confirmPass) {
        e.preventDefault();
        showJsError('Your confirm password is incorrect.');
        return;
    }

    // ── Passwords match — prevent submit, show loading first ──
    e.preventDefault();

    const overlay = document.getElementById('loadingOverlay');
    const arc     = document.getElementById('circleArc');
    const sub     = document.getElementById('loadingSub');
    const form    = this;

    overlay.classList.add('show');

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            arc.classList.add('sending');
        });
    });

    setTimeout(() => {
        sub.textContent = 'Almost done...';
    }, 2500);

    // ── Submit after 5 seconds ──
    setTimeout(() => {
        form.submit();
    }, 5000);
});

function showJsError(msg) {
    const div = document.createElement('div');
    div.id = 'js-error';
    div.style.cssText = `
        background:#fff0f0; border:1.5px solid #fca5a5;
        border-radius:12px; padding:11px 14px;
        font-size:0.85rem; font-weight:700; color:#dc2626;
        margin-bottom:20px;
        display:flex; align-items:center; gap:8px;
        animation:shakeErr 0.4s ease;
    `;
    div.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + msg;

    // Insert before the form
    const form = document.querySelector('form[method="POST"]');
    form.parentNode.insertBefore(div, form);

    // Scroll to error
    div.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>
</body>
</html>