<?php
// student-signup.php
// Loaded inside an iframe on index.php.
// Database: kinder_db → students table
// Columns:  section_id, student_uname, student_email, student_password,
//           student_fname, student_mname, student_lname,
//           student_age, student_sex, parent_number

session_start();
require_once __DIR__ . '/mailer.php';

$error   = '';
$success = false;
$registered_name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname    = trim($_POST['student_fname']    ?? '');
    $mname    = trim($_POST['student_mname']    ?? '');
    $lname    = trim($_POST['student_lname']    ?? '');
    $uname    = trim($_POST['student_uname']    ?? '');   // auto-generated, passed via hidden field
    $email    = trim($_POST['student_email']    ?? '');
    $age      = trim($_POST['student_age']      ?? '');
    $sex      = trim($_POST['student_sex']      ?? '');
    $parent   = trim($_POST['parent_number']    ?? '');
    $section  = trim($_POST['section_id']       ?? '');
    $password = trim($_POST['student_password'] ?? '');
    $confirm  = trim($_POST['confirm_password'] ?? '');

    // ── Validation ──
    if (!$fname || !$lname || !$uname || !$email || !$age || !$sex || !$parent || !$section || !$password || !$confirm) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!is_numeric($age) || $age < 3 || $age > 10) {
        $error = 'Please enter a valid age (3–10).';
    } elseif (!in_array($section, ['1', '2'])) {
        $error = 'Please select a valid section (1 or 2).';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $pdo = getDB();

            // Check if username or email already exists
            $check = $pdo->prepare(
                "SELECT student_id FROM students
                 WHERE student_uname = :uname OR student_email = :email
                 LIMIT 1"
            );
            $check->execute([':uname' => $uname, ':email' => $email]);

            if ($check->fetch()) {
                $error = 'Username or email is already taken. Please try again.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $insert = $pdo->prepare(
                    "INSERT INTO students
                        (section_id, student_uname, student_email, student_password,
                         student_fname, student_mname, student_lname,
                         student_age, student_sex, parent_number)
                     VALUES
                        (:section_id, :uname, :email, :password,
                         :fname, :mname, :lname,
                         :age, :sex, :parent)"
                );
                $insert->execute([
                    ':section_id' => $section,
                    ':uname'      => $uname,
                    ':email'      => $email,
                    ':password'   => $hash,
                    ':fname'      => $fname,
                    ':mname'      => $mname,
                    ':lname'      => $lname,
                    ':age'        => $age,
                    ':sex'        => $sex,
                    ':parent'     => $parent,
                ]);

                // ── Send welcome email ──
                $full_name = $fname . ' ' . $lname;
                $subject   = '🎉 Welcome to E-KINDER, ' . $full_name . '!';
                $body      = mailTemplate_Welcome($full_name, $uname);
                sendMail($email, $full_name, $subject, $body);

                // ── Show success state then redirect ──
                $success          = true;
                $registered_name  = $fname;
                $registered_uname = $uname;
            }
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
    <title>Student Sign Up — E-KINDER</title>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --green-dark:  #0d5407;
            --green-mid:   #1a7a0d;
            --green-light: #e8f5e2;
            --accent:      #f59e0b;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {
            margin: 0; padding: 0;
            height: 100%;
            overflow-y: auto;
            background: #fff;
        }
        body {
            font-family: 'Nunito', sans-serif;
            display: flex;
            align-items: flex-start;
            justify-content: center;
        }

        .sl-modal {
            background: #fff;
            border-radius: 28px;
            padding: 28px 32px 24px;
            width: 100%;
            text-align: center;
        }

        .sl-title {
            font-family: 'Fredoka One', cursive; font-size: 1.6rem;
            color: var(--green-dark); margin-bottom: 3px;
        }
        .sl-sub {
            font-size: 0.82rem; color: #aaa; font-weight: 700;
            margin-bottom: 16px;
        }

        /* ── Error alert (red shake) ── */
        .sl-alert {
            background: #fff0f0; border: 1.5px solid #fca5a5;
            border-radius: 12px; padding: 10px 14px;
            font-size: 0.82rem; font-weight: 700; color: #dc2626;
            margin-bottom: 14px;
            display: flex; align-items: center; gap: 8px;
            animation: shakeErr 0.4s ease;
            text-align: left;
        }
        /* ── DB / server warning (amber) ── */
        .sl-alert-db {
            background: #fffbeb; border: 1.5px solid #fcd34d;
            border-radius: 12px; padding: 10px 14px;
            font-size: 0.82rem; font-weight: 700; color: #b45309;
            margin-bottom: 14px;
            display: flex; align-items: center; gap: 8px;
            animation: shakeErr 0.4s ease;
            text-align: left;
        }
        @keyframes shakeErr {
            0%,100% { transform: translateX(0); }
            25%      { transform: translateX(-6px); }
            75%      { transform: translateX(6px); }
        }

        /* ── Success state ── */
        .sl-success {
            background: #f0fdf4; border: 1.5px solid #86efac;
            border-radius: 20px; padding: 32px 24px 28px;
            text-align: center; margin-top: 8px;
        }
        .sl-success-icon { font-size: 3.5rem; display: block; margin-bottom: 14px; }
        .sl-success-title {
            font-family: 'Fredoka One', cursive; font-size: 1.5rem;
            color: var(--green-dark); margin-bottom: 8px;
        }
        .sl-success-text {
            font-size: 0.84rem; color: #666; font-weight: 700; line-height: 1.7;
            margin-bottom: 20px;
        }
        .sl-success-uname {
            display: inline-block;
            background: var(--green-light); color: var(--green-dark);
            border-radius: 10px; padding: 6px 18px;
            font-family: 'Fredoka One', cursive; font-size: 1rem;
            margin-bottom: 20px;
        }
        .btn-go {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 12px 32px;
            background: var(--green-dark); color: #fff;
            border: none; border-radius: 12px;
            font-family: 'Fredoka One', cursive; font-size: 1rem;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(13,84,7,0.28);
            text-decoration: none;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-go:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(13,84,7,0.35); }

        /* ── Username display badge ── */
        .uname-badge {
            display: flex; align-items: center; gap: 10px;
            background: var(--green-light); border: 1.5px solid #c3e6b0;
            border-radius: 12px; padding: 9px 14px;
            margin-bottom: 10px; text-align: left;
        }
        .uname-badge-icon { color: var(--green-dark); font-size: 0.9rem; }
        .uname-badge-label {
            font-family: 'Fredoka One', cursive; font-size: 0.72rem;
            color: #888; display: block; margin-bottom: 1px;
        }
        .uname-badge-value {
            font-family: 'Fredoka One', cursive; font-size: 1rem;
            color: var(--green-dark);
        }
        .uname-badge-btn {
            margin-left: auto; background: none; border: none;
            color: var(--green-dark); cursor: pointer; font-size: 0.8rem;
            font-family: 'Fredoka One', cursive;
            display: flex; align-items: center; gap: 4px;
            opacity: 0.7; transition: opacity 0.2s;
        }
        .uname-badge-btn:hover { opacity: 1; }

        /* ── Section dividers ── */
        .section-divider {
            font-family: 'Fredoka One', cursive; font-size: 0.72rem;
            color: #bbb; text-align: left;
            margin: 4px 0 8px;
            display: flex; align-items: center; gap: 8px;
        }
        .section-divider::after {
            content: ''; flex: 1; height: 1px; background: #f0f0f0;
        }

        .form-row   { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; }

        .form-label {
            font-family: 'Fredoka One', cursive; font-size: 0.78rem;
            color: #555; display: block; margin-bottom: 4px; text-align: left;
        }
        .input-wrap { position: relative; margin-bottom: 10px; }
        .input-icon {
            position: absolute; left: 12px; top: 50%;
            transform: translateY(-50%);
            color: #d1d5db; font-size: 0.85rem; pointer-events: none;
            transition: color 0.2s;
        }
        .input-wrap:focus-within .input-icon { color: var(--green-dark); }
        .form-input {
            width: 100%; padding: 10px 12px 10px 36px;
            border: 2px solid #e8e8e8; border-radius: 12px;
            font-family: 'Nunito', sans-serif; font-size: 0.88rem;
            font-weight: 700; color: #1a1a2e; background: #fafafa;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
            appearance: none; -webkit-appearance: none;
        }
        .form-input:focus {
            border-color: var(--green-dark); background: #fff;
            box-shadow: 0 0 0 3px rgba(13,84,7,0.08);
        }
        .form-input::placeholder { color: #c4c4c4; font-weight: 600; }

        /* select chevron */
        .select-wrap { position: relative; }
        .select-wrap::after {
            content: '\f107';
            font-family: 'Font Awesome 6 Free'; font-weight: 900;
            position: absolute; right: 12px; top: 50%;
            transform: translateY(-50%);
            color: #aaa; pointer-events: none; font-size: 0.8rem;
        }
        select.form-input { padding-left: 36px; cursor: pointer; }

        .toggle-pass {
            position: absolute; right: 10px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none; color: #d1d5db;
            cursor: pointer; font-size: 0.85rem; padding: 3px;
            transition: color 0.2s;
        }
        .toggle-pass:hover { color: var(--green-dark); }

        .btn-submit {
            width: 100%; padding: 12px;
            background: var(--green-dark); color: #fff;
            border: none; border-radius: 12px;
            font-family: 'Fredoka One', cursive; font-size: 1rem;
            cursor: pointer; margin-top: 6px;
            box-shadow: 0 6px 20px rgba(13,84,7,0.28);
            display: flex; align-items: center; justify-content: center; gap: 8px;
            transition: transform 0.2s cubic-bezier(.34,1.56,.64,1), box-shadow 0.2s, background 0.2s;
        }
        .btn-submit:hover {
            transform: translateY(-2px) scale(1.02);
            box-shadow: 0 10px 28px rgba(13,84,7,0.35);
            background: #1a7a0d;
        }
        .btn-submit:active { transform: scale(0.98); }
        .btn-submit:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }

        .divider {
            display: flex; align-items: center; gap: 12px;
            margin: 14px 0 10px;
        }
        .divider-line { flex: 1; height: 1px; background: #f0f0f0; }
        .divider-text { font-family: 'Fredoka One', cursive; font-size: 0.72rem; color: #ddd; }

        .sl-footer-hint { font-size: 0.76rem; color: #ccc; font-weight: 700; }
        .sl-footer-hint a { color: var(--green-dark); text-decoration: none; font-weight: 800; }
        .sl-footer-hint a:hover { text-decoration: underline; }

        /* ══════════════════════════════════════
           CIRCULAR LOADING OVERLAY
        ══════════════════════════════════════ */
        .loading-overlay {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(8px);
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            gap: 20px;
            opacity: 0; pointer-events: none;
            transition: opacity 0.3s ease;
        }
        .loading-overlay.show { opacity: 1; pointer-events: all; }

        .circle-loader {
            position: relative; width: 84px; height: 84px;
        }
        .circle-loader svg {
            width: 84px; height: 84px;
            transform: rotate(-90deg);
        }
        .circle-track {
            fill: none; stroke: #e8f5e2; stroke-width: 6;
        }
        .circle-arc {
            fill: none;
            stroke: var(--green-dark);
            stroke-width: 6;
            stroke-linecap: round;
            stroke-dasharray: 204;
            stroke-dashoffset: 204;
            transition: stroke-dashoffset 5s linear;
        }
        .circle-arc.sending { stroke-dashoffset: 0; }
        .circle-inner {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
        }

        .loading-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.3rem; color: var(--green-dark);
        }
        .loading-sub {
            font-size: 0.82rem; color: #aaa; font-weight: 700;
        }
        .loading-dots::after {
            content: '';
            animation: dots 1.4s steps(4, end) infinite;
        }
        @keyframes dots {
            0%   { content: ''; }
            25%  { content: '.'; }
            50%  { content: '..'; }
            75%  { content: '...'; }
        }

        @media(max-width:480px) {
            .sl-modal { padding: 24px 18px 20px; }
            .form-row-3 { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>

<!-- ══ CIRCULAR LOADING OVERLAY ══ -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="circle-loader">
        <svg viewBox="0 0 84 84">
            <circle class="circle-track" cx="42" cy="42" r="33"/>
            <circle class="circle-arc" id="circleArc" cx="42" cy="42" r="33"/>
        </svg>
        <div class="circle-inner">🎒</div>
    </div>
    <div class="loading-title">Creating Your Account...</div>
    <div class="loading-sub loading-dots" id="loadingSub">Please wait a moment</div>
</div>

<div class="sl-modal">

<?php if ($success): ?>

    <!-- ══ SUCCESS STATE ══ -->
    <div class="sl-success">
        <span class="sl-success-icon">🎉</span>
        <div class="sl-success-title">Welcome, <?php echo htmlspecialchars($registered_name); ?>!</div>
        <div class="sl-success-text">
            Your E-KINDER account has been created successfully.<br>
            A welcome email has been sent to your inbox.<br><br>
            Your username is:
        </div>
        <div class="sl-success-uname">
            @<?php echo htmlspecialchars($registered_uname); ?>
        </div><br>
        <button class="btn-go" onclick="window.parent.location.href='index.php'">
            <i class="fas fa-right-to-bracket"></i> Go to Login
        </button>
    </div>

<?php else: ?>

    <!-- ══ FORM ══ -->
    <div class="sl-title">Create Account</div>
    <div class="sl-sub">Join E-KINDER and start learning today!</div>

    <?php if ($error): ?>
        <?php if (str_contains($error, 'Database')): ?>
        <div class="sl-alert-db">
            <i class="fas fa-triangle-exclamation"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php else: ?>
        <div class="sl-alert">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="POST" action="student-signup.php" autocomplete="off" id="signupForm">

        <!-- Hidden field for auto-generated username -->
        <input type="hidden" id="ss_uname_hidden" name="student_uname" value="<?php echo htmlspecialchars($_POST['student_uname'] ?? ''); ?>">

        <!-- ── Full Name ── -->
        <div class="section-divider">Full Name</div>
        <div class="form-row-3">
            <div>
                <label class="form-label" for="ss_fname">First Name *</label>
                <div class="input-wrap">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" id="ss_fname" name="student_fname" class="form-input"
                        placeholder="First"
                        value="<?php echo htmlspecialchars($_POST['student_fname'] ?? ''); ?>"
                        required autofocus>
                </div>
            </div>
            <div>
                <label class="form-label" for="ss_mname">Middle Name</label>
                <div class="input-wrap">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" id="ss_mname" name="student_mname" class="form-input"
                        placeholder="Middle"
                        value="<?php echo htmlspecialchars($_POST['student_mname'] ?? ''); ?>">
                </div>
            </div>
            <div>
                <label class="form-label" for="ss_lname">Last Name *</label>
                <div class="input-wrap">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" id="ss_lname" name="student_lname" class="form-input"
                        placeholder="Last"
                        value="<?php echo htmlspecialchars($_POST['student_lname'] ?? ''); ?>"
                        required>
                </div>
            </div>
        </div>

        <!-- ── Auto-generated Username Preview ── -->
        <div class="section-divider">Username</div>
        <div class="uname-badge" id="unameBadge" style="display:none;">
            <i class="fas fa-at uname-badge-icon"></i>
            <div>
                <span class="uname-badge-label">Auto-generated Username</span>
                <span class="uname-badge-value" id="unameDisplay">—</span>
            </div>
            <button type="button" class="uname-badge-btn" onclick="regenerateUsername()" title="Generate new username">
                <i class="fas fa-rotate-right"></i> Regenerate
            </button>
        </div>
        <div id="unameEmpty" style="font-size:0.78rem;color:#ccc;font-weight:700;text-align:left;margin-bottom:10px;">
            Fill in First &amp; Last Name to generate a username automatically.
        </div>

        <!-- ── Account Info ── -->
        <div class="section-divider">Account Info</div>
        <div class="input-wrap">
            <i class="fas fa-envelope input-icon"></i>
            <label class="form-label" for="ss_email" style="display:none;">Email *</label>
            <input type="email" id="ss_email" name="student_email" class="form-input"
                placeholder="Email Address"
                value="<?php echo htmlspecialchars($_POST['student_email'] ?? ''); ?>"
                required>
        </div>

        <!-- ── Personal Info ── -->
        <div class="section-divider">Personal Info</div>
        <div class="form-row-3">
            <div>
                <label class="form-label" for="ss_age">Age *</label>
                <div class="input-wrap">
                    <i class="fas fa-birthday-cake input-icon"></i>
                    <input type="number" id="ss_age" name="student_age" class="form-input"
                        placeholder="Age" min="3" max="10"
                        value="<?php echo htmlspecialchars($_POST['student_age'] ?? ''); ?>"
                        required>
                </div>
            </div>
            <div>
                <label class="form-label" for="ss_sex">Sex *</label>
                <div class="input-wrap select-wrap">
                    <i class="fas fa-venus-mars input-icon"></i>
                    <select id="ss_sex" name="student_sex" class="form-input" required>
                        <option value="" disabled <?php echo empty($_POST['student_sex']) ? 'selected' : ''; ?>>Select</option>
                        <option value="Male"   <?php echo (($_POST['student_sex'] ?? '') === 'Male')   ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo (($_POST['student_sex'] ?? '') === 'Female') ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="form-label" for="ss_section">Section *</label>
                <div class="input-wrap select-wrap">
                    <i class="fas fa-school input-icon"></i>
                    <select id="ss_section" name="section_id" class="form-input" required>
                        <option value="" disabled <?php echo empty($_POST['section_id']) ? 'selected' : ''; ?>>Select</option>
                        <option value="1" <?php echo (($_POST['section_id'] ?? '') === '1') ? 'selected' : ''; ?>>1</option>
                        <option value="2" <?php echo (($_POST['section_id'] ?? '') === '2') ? 'selected' : ''; ?>>2</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- ── Parent/Guardian ── -->
        <div class="section-divider">Parent / Guardian</div>
        <label class="form-label" for="ss_parent">Contact Number *</label>
        <div class="input-wrap">
            <i class="fas fa-phone input-icon"></i>
            <input type="tel" id="ss_parent" name="parent_number" class="form-input"
                placeholder="e.g. 09171234567"
                value="<?php echo htmlspecialchars($_POST['parent_number'] ?? ''); ?>"
                required>
        </div>

        <!-- ── Password ── -->
        <div class="section-divider">Password</div>
        <div class="form-row">
            <div>
                <label class="form-label" for="ss_password">Password *</label>
                <div class="input-wrap">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" id="ss_password" name="student_password"
                        class="form-input" placeholder="Password" required>
                    <button type="button" class="toggle-pass" onclick="togglePass('ss_password','eye1')">
                        <i class="fas fa-eye" id="eye1"></i>
                    </button>
                </div>
            </div>
            <div>
                <label class="form-label" for="ss_confirm">Confirm *</label>
                <div class="input-wrap">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" id="ss_confirm" name="confirm_password"
                        class="form-input" placeholder="Confirm" required>
                    <button type="button" class="toggle-pass" onclick="togglePass('ss_confirm','eye2')">
                        <i class="fas fa-eye" id="eye2"></i>
                    </button>
                </div>
            </div>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">
            <i class="fas fa-user-plus"></i> Create Account
        </button>
    </form>

    <div class="divider">
        <div class="divider-line"></div>
        <div class="divider-text">OR</div>
        <div class="divider-line"></div>
    </div>
    <div class="sl-footer-hint">
        Already have an account?
        <a href="#" onclick="window.parent.postMessage('openLogin','*'); return false;">Login here</a>
    </div>

<?php endif; ?>

</div>

<script>
/* ══ USERNAME AUTO-GENERATE ══ */
let currentUsername = '';
let usernameCounter = 0; // increments on regenerate to avoid duplicates

function slugify(str) {
    return str.toLowerCase()
              .replace(/\s+/g, '_')   // spaces → underscore
              .replace(/[^a-z0-9_]/g, ''); // remove special chars
}

function generateUsername(counter = 0) {
    const fnameRaw = document.getElementById('ss_fname').value.trim();
    const lnameRaw = document.getElementById('ss_lname').value.trim();
    if (!fnameRaw || !lnameRaw) return '';

    // Remove middle names — keep only first word of fname
    const fname = slugify(fnameRaw.split(/\s+/).join('')); // e.g. "johnpaul" from "John Paul"
    const lname = slugify(lnameRaw.split(/\s+/)[0]);       // e.g. "pontejo"

    // Base: johnpaul_pontejo
    // On regenerate (counter > 0): johnpaul_pontejo2, johnpaul_pontejo3, ...
    const suffix = counter > 0 ? counter + 1 : '';
    return fname + '_' + lname + suffix;
}

function updateUsernameBadge() {
    const fname = document.getElementById('ss_fname').value.trim();
    const lname = document.getElementById('ss_lname').value.trim();
    const badge  = document.getElementById('unameBadge');
    const empty  = document.getElementById('unameEmpty');
    const display = document.getElementById('unameDisplay');
    const hidden  = document.getElementById('ss_uname_hidden');

    if (fname && lname) {
        usernameCounter = 0; // reset counter when name changes
        currentUsername = generateUsername(0);
        display.textContent = currentUsername;
        hidden.value = currentUsername;
        badge.style.display = 'flex';
        empty.style.display = 'none';
    } else {
        badge.style.display = 'none';
        empty.style.display = 'block';
        hidden.value = '';
    }
}

function regenerateUsername() {
    const fname = document.getElementById('ss_fname').value.trim();
    const lname = document.getElementById('ss_lname').value.trim();
    if (!fname || !lname) return;

    usernameCounter++;
    currentUsername = generateUsername(usernameCounter);
    document.getElementById('unameDisplay').textContent = currentUsername;
    document.getElementById('ss_uname_hidden').value = currentUsername;

    // Flash badge
    const badge = document.getElementById('unameBadge');
    badge.style.opacity = '0.4';
    setTimeout(() => badge.style.opacity = '1', 200);
}

// Bind to name fields
['ss_fname', 'ss_lname'].forEach(id => {
    document.getElementById(id)?.addEventListener('blur', updateUsernameBadge);
    document.getElementById(id)?.addEventListener('input', () => {
        // Debounced update
        clearTimeout(window._unameTimer);
        window._unameTimer = setTimeout(updateUsernameBadge, 400);
    });
});

// Restore username display on page reload (after POST validation error)
window.addEventListener('DOMContentLoaded', () => {
    const existingUname = document.getElementById('ss_uname_hidden').value;
    if (existingUname) {
        currentUsername = existingUname;
        document.getElementById('unameDisplay').textContent = existingUname;
        document.getElementById('unameBadge').style.display = 'flex';
        document.getElementById('unameEmpty').style.display = 'none';
    }
});

/* ══ LOADING OVERLAY on submit ══ */
document.getElementById('signupForm')?.addEventListener('submit', function () {
    const overlay = document.getElementById('loadingOverlay');
    const arc     = document.getElementById('circleArc');
    const sub     = document.getElementById('loadingSub');
    const btn     = document.getElementById('submitBtn');

    btn.disabled = true;
    overlay.classList.add('show');

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            arc.classList.add('sending');
        });
    });

    setTimeout(() => {
        sub.textContent = 'Almost done';
        sub.classList.add('loading-dots');
    }, 2500);
});

/* ══ PASSWORD TOGGLE ══ */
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
</script>
</body>
</html>