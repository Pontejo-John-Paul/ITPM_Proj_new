<?php
session_start();

// ── DATABASE CONNECTION ──────────────────────────────────────────────
$host   = 'localhost';
$dbname = 'kinder_db';
$dbuser = 'root';
$dbpass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// ── LOGIN LOGIC ──────────────────────────────────────────────────────
$error        = '';
$login_success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['username'] ?? '');
    $pass  = trim($_POST['password'] ?? '');

    if ($login !== '' && $pass !== '') {
        $stmt = $pdo->prepare("
            SELECT * FROM teacher
            WHERE teacher_uname = :login OR teacher_email = :login
            LIMIT 1
        ");
        $stmt->execute([':login' => $login]);
        $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($teacher && password_verify($pass, $teacher['teacher_password'])) {
            // ✅ Successful login — set session
            $_SESSION['teacher_logged_in'] = true;
            $_SESSION['teacher_id']        = $teacher['teacher_id'];
            $_SESSION['teacher_name']      = $teacher['teacher_fname'] . ' ' . $teacher['teacher_lname'];

            // ── Audit log: login ──
            $full_name  = $teacher['teacher_fname'] . ' ' . $teacher['teacher_lname'];
            $log_stmt   = $pdo->prepare("
                INSERT INTO audit_logs_table (teacher_id, teacher_fullname, action, action_detail)
                VALUES (:tid, :fname, 'login', 'Teacher logged in')
            ");
            $log_stmt->execute([
                ':tid'   => $teacher['teacher_id'],
                ':fname' => $full_name,
            ]);

            // Show loading overlay first, then redirect via JS
            $login_success = true;
        } else {
            $error = 'Invalid username/email or password. Please try again.';
        }
    } else {
        $error = 'Please fill in all fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Login — E-KINDER</title>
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
        }
        .form-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.85rem;
            color: #555;
            margin-bottom: 6px;
            display: block;
        }
        .form-control-custom {
            width: 100%;
            padding: 13px 16px 13px 44px;
            border: 2px solid #e8e8e8;
            border-radius: 14px;
            font-family: 'Nunito', sans-serif;
            font-size: 0.95rem;
            font-weight: 700;
            color: #2d2d2d;
            background: #fafafa;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }
        .form-control-custom:focus {
            border-color: var(--green-dark);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(13,84,7,0.08);
        }
        .input-wrap {
            position: relative;
            margin-bottom: 20px;
        }
        .input-icon {
            position: absolute;
            left: 14px; top: 50%;
            transform: translateY(-50%);
            color: #ccc;
            font-size: 0.95rem;
            pointer-events: none;
            transition: color 0.2s;
        }
        .input-wrap:focus-within .input-icon { color: var(--green-dark); }
        .toggle-pass {
            position: absolute;
            right: 14px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            color: #ccc; cursor: pointer;
            font-size: 0.9rem; padding: 0;
            transition: color 0.2s;
        }
        .toggle-pass:hover { color: var(--green-dark); }
        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--green-dark);
            color: #fff;
            border: none;
            border-radius: 14px;
            font-family: 'Fredoka One', cursive;
            font-size: 1.1rem;
            cursor: pointer;
            margin-top: 8px;
            box-shadow: 0 6px 20px rgba(13,84,7,0.3);
            transition: transform 0.2s cubic-bezier(.34,1.56,.64,1), box-shadow 0.2s, background 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-login:hover {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 10px 28px rgba(13,84,7,0.35);
            background: var(--green-mid);
        }
        .btn-login:active { transform: scale(0.98); }
        .error-msg {
            background: #fff0f0;
            border: 1.5px solid #fca5a5;
            border-radius: 12px;
            padding: 11px 14px;
            font-size: 0.85rem;
            font-weight: 700;
            color: #dc2626;
            margin-bottom: 20px;
            display: flex; align-items: center; gap: 8px;
            animation: shakeErr 0.4s ease;
        }
        @keyframes shakeErr {
            0%,100% { transform: translateX(0); }
            25%      { transform: translateX(-6px); }
            75%      { transform: translateX(6px); }
        }
        .divider { height: 1px; background: #f0f0f0; margin: 28px 0; }

        /* ══════════════════════════════════════
           LOADING OVERLAY
        ══════════════════════════════════════ */
        .loading-overlay {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(10px);
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            gap: 18px;
            opacity: 0; pointer-events: none;
            transition: opacity 0.35s ease;
        }
        .loading-overlay.show {
            opacity: 1; pointer-events: all;
        }

        .loading-logo {
            width: 80px; height: 80px;
            background: linear-gradient(135deg, #0d5407, #2da619);
            border-radius: 24px;
            display: flex; align-items: center; justify-content: center;
            font-size: 2rem; color: #fff;
            box-shadow: 0 8px 32px rgba(13,84,7,0.3);
            animation: popIn 0.5s cubic-bezier(.34,1.56,.64,1) both;
        }
        @keyframes popIn {
            from { transform: scale(0.5); opacity: 0; }
            to   { transform: scale(1);   opacity: 1; }
        }

        /* Spinner → Checkmark swap */
        .spinner-wrap {
            position: relative;
            width: 52px; height: 52px;
        }
        .spinner {
            width: 52px; height: 52px;
            border: 4px solid #e8f5e2;
            border-top-color: #0d5407;
            border-radius: 50%;
            animation: spin 0.75s linear infinite;
            position: absolute; top: 0; left: 0;
            transition: opacity 0.3s;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        .check-circle {
            width: 52px; height: 52px;
            background: linear-gradient(135deg, #0d5407, #2da619);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.4rem; color: #fff;
            position: absolute; top: 0; left: 0;
            opacity: 0;
            transform: scale(0.5);
            transition: opacity 0.3s, transform 0.4s cubic-bezier(.34,1.56,.64,1);
        }
        .check-circle.show {
            opacity: 1; transform: scale(1);
        }
        .spinner.hide { opacity: 0; }

        .loading-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.5rem; color: #0d5407;
            animation: fadeUp 0.4s ease 0.15s both;
        }
        .loading-sub {
            font-size: 0.88rem; color: #aaa; font-weight: 700;
            animation: fadeUp 0.4s ease 0.25s both;
            transition: opacity 0.3s;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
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

<!-- ══ LOADING OVERLAY ══ -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-logo">🎓</div>
    <div class="spinner-wrap">
        <div class="spinner" id="spinner"></div>
        <div class="check-circle" id="checkCircle"><i class="fas fa-check"></i></div>
    </div>
    <div class="loading-title" id="loadingTitle">Logging in...</div>
    <div class="loading-sub"  id="loadingSub">Please wait a moment</div>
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
        <div class="login-greeting">Welcome back!</div>
        <div class="login-sub">Sign in to your teacher account</div>

        <?php if ($error): ?>
        <div class="error-msg">
            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off" id="loginForm">
            <label class="form-label" for="username">Username</label>
            <div class="input-wrap">
                <i class="fas fa-user input-icon"></i>
                <input type="text" id="username" name="username"
                       class="form-control-custom"
                       placeholder="Enter your username"
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                       required autofocus>
            </div>

            <label class="form-label" for="password">Password</label>
            <div class="input-wrap">
                <i class="fas fa-lock input-icon"></i>
                <input type="password" id="password" name="password"
                       class="form-control-custom"
                       placeholder="Enter your password"
                       required>
                <button type="button" class="toggle-pass" onclick="togglePass()">
                    <i class="fas fa-eye" id="eyeIcon"></i>
                </button>
            </div>

            <button type="submit" class="btn-login" id="submitBtn">
                <i class="fas fa-sign-in-alt"></i> Sign In
            </button>

            <div style="text-align:center; margin-top:16px;">
                <a href="teacher-forgot.php"
                   style="font-family:'Fredoka One',cursive; font-size:0.82rem; color:#aaa; text-decoration:none; transition:color 0.2s;"
                   onmouseover="this.style.color='#0d5407'"
                   onmouseout="this.style.color='#aaa'">
                    <i class="fas fa-key" style="margin-right:5px;"></i>Forgot your password?
                </a>
            </div>
        </form>

        <div class="divider"></div>
    </div>
</div>

<script>
/* ── Password Toggle ── */
function togglePass() {
    const input = document.getElementById('password');
    const icon  = document.getElementById('eyeIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}

/* ── Show loading on form submit ── */
document.getElementById('loginForm').addEventListener('submit', function () {
    const overlay  = document.getElementById('loadingOverlay');
    overlay.classList.add('show');
    // Disable button to prevent double submit
    document.getElementById('submitBtn').disabled = true;
});

<?php if ($login_success): ?>
/* ── Login success → show checkmark → redirect ── */
window.addEventListener('DOMContentLoaded', function () {
    const overlay   = document.getElementById('loadingOverlay');
    const spinner   = document.getElementById('spinner');
    const check     = document.getElementById('checkCircle');
    const title     = document.getElementById('loadingTitle');
    const sub       = document.getElementById('loadingSub');

    // Show overlay immediately
    overlay.classList.add('show');

    // After 1.2s → swap spinner for checkmark + update text
    setTimeout(function () {
        spinner.classList.add('hide');
        check.classList.add('show');
        title.textContent = 'Successfully Logged In!';
        sub.textContent   = 'Redirecting to dashboard...';
    }, 1200);

    // After 2.2s → redirect
    setTimeout(function () {
        window.location.href = 'teacher-dashboard.php';
    }, 2200);
});
<?php endif; ?>
</script>
</body>
</html>