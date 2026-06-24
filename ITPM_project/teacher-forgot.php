<?php
// teacher-forgot.php
// Standalone forgot password page for teachers.
// Looks up teacher_email in kinder_db → teacher table.
// Generates a reset token, saves to password_resets_teacher table,
// and sends reset link via PHPMailer.
//
// Required SQL — run once in your DB:
// CREATE TABLE password_resets_teacher (
//     id         INT AUTO_INCREMENT PRIMARY KEY,
//     email      VARCHAR(255) NOT NULL,
//     token      VARCHAR(255) NOT NULL,
//     expires_at DATETIME     NOT NULL,
//     INDEX (email),
//     INDEX (token)
// );

require_once __DIR__ . '/mailer.php';

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            $pdo = getDB();

            $stmt = $pdo->prepare(
                "SELECT teacher_id, teacher_fname, teacher_lname
                 FROM teacher
                 WHERE teacher_email = :email
                 LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$teacher) {
                // ── Email not found — show error ──
                $error = 'Sorry, your input email is not registered.';
            } else {
                $token      = bin2hex(random_bytes(32));
                $expires    = date('Y-m-d H:i:s', strtotime('+24 hours'));
                $reset_link = SITE_URL . '/teacher-reset.php?token=' . $token;
                $full_name  = $teacher['teacher_fname'] . ' ' . $teacher['teacher_lname'];

                $pdo->prepare("DELETE FROM password_resets_teacher WHERE email = :email")
                    ->execute([':email' => $email]);

                $pdo->prepare(
                    "INSERT INTO password_resets_teacher (email, token, expires_at)
                     VALUES (:email, :token, :expires)"
                )->execute([':email' => $email, ':token' => $token, ':expires' => $expires]);

                $subject = '🔑 Reset Your E-KINDER Teacher Password';
                $body    = mailTemplate_TeacherPasswordReset($full_name, $reset_link);
                sendMail($email, $full_name, $subject, $body);

                $success = true;
            }

        } catch (PDOException $e) {
            $error = 'Database error. Please try again later.';
        }
    }
}

// ── Teacher reset email template ──
function mailTemplate_TeacherPasswordReset(string $full_name, string $reset_link): string {
    return '
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f0f9eb;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f9eb;padding:40px 0;">
  <tr><td align="center">
    <table width="560" cellpadding="0" cellspacing="0"
           style="background:#fff;border-radius:24px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.08);">
      <tr>
        <td style="background:linear-gradient(135deg,#0d5407,#2da619);padding:40px;text-align:center;">
          <div style="font-size:3rem;margin-bottom:10px;">🔑</div>
          <h1 style="font-size:2rem;color:#fff;margin:0;letter-spacing:1px;">E-KINDER</h1>
          <p style="color:rgba(255,255,255,0.75);margin:6px 0 0;font-size:0.9rem;">Teacher Management Portal</p>
        </td>
      </tr>
      <tr>
        <td style="padding:36px 40px 28px;">
          <h2 style="color:#0d5407;font-size:1.4rem;margin:0 0 12px;">Hi, ' . htmlspecialchars($full_name) . '! 👋</h2>
          <p style="color:#555;font-size:0.95rem;line-height:1.7;margin:0 0 24px;">
            We received a request to reset your E-KINDER teacher account password.
            Click the button below to set a new password. This link expires in <strong>24 hours</strong>.
          </p>
          <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
            <tr><td align="center">
              <a href="' . htmlspecialchars($reset_link) . '"
                 style="display:inline-block;background:#f59e0b;color:#fff;text-decoration:none;
                        padding:16px 44px;border-radius:50px;font-size:1rem;font-weight:bold;
                        box-shadow:0 6px 20px rgba(245,158,11,0.4);">
                🔐 Reset My Password
              </a>
            </td></tr>
          </table>
          <table width="100%" cellpadding="0" cellspacing="0"
                 style="background:#fafafa;border:1.5px solid #e8e8e8;border-radius:12px;margin-bottom:24px;">
            <tr><td style="padding:16px 20px;">
              <p style="margin:0 0 6px;color:#888;font-size:0.78rem;font-weight:bold;
                         text-transform:uppercase;letter-spacing:1px;">Or copy this link:</p>
              <p style="margin:0;color:#0d5407;font-size:0.78rem;word-break:break-all;">
                ' . htmlspecialchars($reset_link) . '
              </p>
            </td></tr>
          </table>
          <p style="color:#aaa;font-size:0.82rem;line-height:1.6;margin:0;">
            ⚠️ If you did not request this, you can safely ignore this email.
          </p>
        </td>
      </tr>
      <tr>
        <td style="background:#f9fafb;border-top:1px solid #f0f0f0;padding:20px 40px;text-align:center;">
          <p style="color:#bbb;font-size:0.78rem;margin:0;">
            © ' . date('Y') . ' E-KINDER. All rights reserved.<br>
            This link expires in 24 hours for your security.
          </p>
        </td>
      </tr>
    </table>
  </td></tr>
</table>
</body>
</html>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — E-KINDER Teacher</title>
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

        .success-box {
            background: #f0fdf4;
            border: 1.5px solid #86efac;
            border-radius: 16px;
            padding: 28px 24px;
            text-align: center;
            margin-bottom: 24px;
        }
        .success-box-icon  { font-size: 3rem; margin-bottom: 14px; display: block; }
        .success-box-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.4rem; color: var(--green-dark); margin-bottom: 8px;
        }
        .success-box-text {
            font-size: 0.88rem; color: #888; font-weight: 700; line-height: 1.6;
        }

        .form-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.85rem; color: #555;
            margin-bottom: 6px; display: block;
        }
        .form-control-custom {
            width: 100%;
            padding: 13px 16px 13px 44px;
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
        .input-wrap { position: relative; margin-bottom: 20px; }
        .input-icon {
            position: absolute; left: 14px; top: 50%;
            transform: translateY(-50%);
            color: #ccc; font-size: 0.95rem;
            pointer-events: none; transition: color 0.2s;
        }
        .input-wrap:focus-within .input-icon { color: var(--green-dark); }

        .btn-send {
            width: 100%; padding: 14px;
            background: var(--accent); color: #fff;
            border: none; border-radius: 14px;
            font-family: 'Fredoka One', cursive; font-size: 1.1rem;
            cursor: pointer; margin-top: 8px;
            box-shadow: 0 6px 20px rgba(245,158,11,0.35);
            transition: transform 0.2s cubic-bezier(.34,1.56,.64,1), box-shadow 0.2s, filter 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-send:hover {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 10px 28px rgba(245,158,11,0.45);
            filter: brightness(1.05);
        }
        .btn-send:active { transform: scale(0.98); }
        .btn-send:disabled {
            opacity: 0.7; cursor: not-allowed;
            transform: none !important;
        }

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
            transition: stroke-dashoffset 4s linear;
        }
        .circle-arc.sending {
            stroke-dashoffset: 0;
        }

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
        <div class="circle-inner">📧</div>
    </div>
    <div class="loading-title">Sending Reset Link...</div>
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

        <a href="teacher-login.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>

        <?php if ($success): ?>

        <!-- ── SUCCESS STATE ── -->
        <div class="success-box">
            <span class="success-box-icon">📬</span>
            <div class="success-box-title">Check Your Email!</div>
            <div class="success-box-text">
                We've sent a password reset link to your email.<br>
                Please check your inbox (and spam folder).<br><br>
                The link will expire in <strong>24 hours</strong>.
            </div>
        </div>
        <a href="teacher-login.php"
           style="display:block; text-align:center; font-family:'Fredoka One',cursive;
                  font-size:0.9rem; color:var(--green-dark); text-decoration:none;">
            <i class="fas fa-sign-in-alt"></i> Back to Login
        </a>

        <?php else: ?>

        <!-- ── FORM ── -->
        <div class="login-greeting">Forgot Password?</div>
        <div class="login-sub">
            Enter your registered email address and we'll send you a link to reset your password.
        </div>

        <?php if ($error): ?>
        <div class="error-msg">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off" id="forgotForm">
            <label class="form-label" for="email">Email Address</label>
            <div class="input-wrap">
                <i class="fas fa-envelope input-icon"></i>
                <input type="email" id="email" name="email"
                       class="form-control-custom"
                       placeholder="Enter your registered email"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                       required autofocus>
            </div>

            <button type="submit" class="btn-send" id="sendBtn">
                <i class="fas fa-paper-plane"></i> Send Reset Link
            </button>
        </form>

        <div class="divider"></div>
        <div style="text-align:center;">
            <a href="teacher-login.php"
               style="font-family:'Fredoka One',cursive; font-size:0.85rem; color:#aaa; text-decoration:none;"
               onmouseover="this.style.color='#0d5407'"
               onmouseout="this.style.color='#aaa'">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        </div>

        <?php endif; ?>

    </div>
</div>

<script>
document.getElementById('forgotForm')?.addEventListener('submit', function () {
    const overlay = document.getElementById('loadingOverlay');
    const arc     = document.getElementById('circleArc');
    const sub     = document.getElementById('loadingSub');
    const btn     = document.getElementById('sendBtn');

    btn.disabled = true;
    overlay.classList.add('show');

    // Start arc fill — 6 seconds
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            arc.classList.add('sending');
        });
    });

    // Midpoint message at 2s
    setTimeout(() => {
        sub.textContent = 'Almost done...';
    }, 2000);
});
</script>
</body>
</html>