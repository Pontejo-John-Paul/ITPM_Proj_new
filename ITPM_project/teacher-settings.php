<?php
session_start();
if (!isset($_SESSION['teacher_logged_in']) || !$_SESSION['teacher_logged_in']) {
    header('Location: teacher-login.php');
    exit;
}
$teacher_name = $_SESSION['teacher_name'] ?? 'Teacher';
$teacher_id   = $_SESSION['teacher_id']   ?? 0;

$conn = new mysqli('localhost', 'root', '', 'kinder_db');
if ($conn->connect_error) die('Connection failed: ' . $conn->connect_error);

$success = '';
$error   = '';

// ── Handle Change Display Name ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_name') {
    $new_name = trim($_POST['display_name'] ?? '');
    if (strlen($new_name) < 2) {
        $error = 'Display name must be at least 2 characters.';
    } else {
        $upd = $conn->prepare("UPDATE teacher SET teacher_fname = ? WHERE teacher_id = ?");
        $upd->bind_param('si', $new_name, $teacher_id);
        $upd->execute();
        $upd->close();
        $_SESSION['teacher_name'] = $new_name;
        $teacher_name = $new_name;
        $success = 'Display name updated successfully!';
    }
}

// ── Fetch teacher info for Account Info card ──
$t_info = $conn->query("SELECT teacher_uname, teacher_fname, teacher_lname, teacher_email FROM teacher WHERE teacher_id = $teacher_id")->fetch_assoc();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings — E-KINDER</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --green-dark: #0d5407; --green-mid: #1a7a0d; --sidebar-w: 260px; --nav-h: 64px; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Nunito', sans-serif; background: #f4f6f8; min-height: 100vh; display: flex; overflow-x: hidden; max-width: 100vw; }

        /* ── SIDEBAR ── */
        .sidebar { width: var(--sidebar-w); background: var(--green-dark); min-height: 100vh; position: fixed; top: 0; left: 0; display: flex; flex-direction: column; z-index: 200; transition: transform 0.3s ease; }
        .sidebar-brand { padding: 28px 24px 20px; display: flex; align-items: center; gap: 12px; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .sidebar-brand-icon { width: 44px; height: 44px; background: rgba(255,255,255,0.12); border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; color: #fff; border: 1.5px solid rgba(255,255,255,0.15); flex-shrink: 0; }
        .sidebar-brand-text { font-family: 'Fredoka One', cursive; font-size: 1.4rem; color: #fff; letter-spacing: 1px; }
        .sidebar-brand-sub { font-size: 0.68rem; color: rgba(255,255,255,0.5); font-weight: 700; letter-spacing: 0.5px; }
        .sidebar-section-label { font-size: 0.65rem; font-weight: 800; letter-spacing: 1.5px; color: rgba(255,255,255,0.35); text-transform: uppercase; padding: 20px 24px 8px; }
        .sidebar-nav { flex: 1; padding: 8px 12px; }
        .nav-item { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-radius: 12px; cursor: pointer; color: rgba(255,255,255,0.65); font-family: 'Fredoka One', cursive; font-size: 0.95rem; transition: background 0.2s, color 0.2s, transform 0.15s; text-decoration: none; margin-bottom: 2px; }
        .nav-item:hover { background: rgba(255,255,255,0.08); color: #fff; transform: translateX(3px); }
        .nav-item.active { background: rgba(255,255,255,0.15); color: #fff; }
        .nav-item .nav-icon { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; background: rgba(255,255,255,0.08); flex-shrink: 0; transition: background 0.2s; }
        .nav-item.active .nav-icon, .nav-item:hover .nav-icon { background: rgba(255,255,255,0.18); }
        .sidebar-footer { padding: 16px 12px; border-top: 1px solid rgba(255,255,255,0.08); }
        .teacher-profile { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; background: rgba(255,255,255,0.07); margin-bottom: 8px; }
        .teacher-avatar { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,0.2); display: flex; align-items: center; justify-content: center; font-size: 0.9rem; color: #fff; flex-shrink: 0; }
        .teacher-name-text { font-family: 'Fredoka One', cursive; font-size: 0.88rem; color: #fff; }
        .teacher-role { font-size: 0.68rem; color: rgba(255,255,255,0.45); font-weight: 700; }
        .btn-logout { display: flex; align-items: center; justify-content: center; gap: 7px; width: 100%; padding: 9px; background: rgba(255,100,100,0.15); border: 1.5px solid rgba(255,100,100,0.25); border-radius: 10px; color: #ff8a8a; font-family: 'Fredoka One', cursive; font-size: 0.85rem; cursor: pointer; text-decoration: none; transition: background 0.2s, color 0.2s; }
        .btn-logout:hover { background: rgba(255,100,100,0.25); color: #ffb3b3; }

        /* ── MAIN ── */
        .main-wrap { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; min-height: 100vh; min-width: 0; overflow-x: hidden; width: calc(100% - var(--sidebar-w)); }
        .topbar { height: var(--nav-h); background: #fff; border-bottom: 1px solid #f0f0f0; display: flex; align-items: center; padding: 0 32px; gap: 16px; position: sticky; top: 0; z-index: 100; box-shadow: 0 2px 12px rgba(0,0,0,0.04); }
        .topbar-title { font-family: 'Fredoka One', cursive; font-size: 1.15rem; color: var(--green-dark); flex: 1; }
        .topbar-date { font-size: 0.8rem; color: #aaa; font-weight: 700; white-space: nowrap; }
        .main-content { padding: 32px; flex: 1; overflow-x: hidden; }

        /* ── PAGE BANNER ── */
        .page-banner { background: linear-gradient(135deg, #0d5407 0%, #1f8c10 60%, #2da619 100%); border-radius: 24px; padding: 28px 32px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px; position: relative; overflow: hidden; box-shadow: 0 8px 28px rgba(13,84,7,0.2); }
        .page-banner::before { content: ''; position: absolute; top: -60px; right: -60px; width: 200px; height: 200px; border-radius: 50%; background: rgba(255,255,255,0.05); }
        .banner-title { font-family: 'Fredoka One', cursive; font-size: 1.7rem; color: #fff; margin-bottom: 4px; position: relative; z-index: 1; }
        .banner-sub { font-size: 0.85rem; color: rgba(255,255,255,0.65); font-weight: 600; position: relative; z-index: 1; }
        .banner-icon { width: 60px; height: 60px; background: rgba(255,255,255,0.12); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; color: #fff; border: 1.5px solid rgba(255,255,255,0.2); position: relative; z-index: 1; }

        /* ── SETTINGS LAYOUT ── */
        .settings-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 900px) { .settings-grid { grid-template-columns: 1fr; } }

        .settings-card { background: #fff; border-radius: 20px; padding: 28px; box-shadow: 0 3px 14px rgba(0,0,0,0.05); border: 1.5px solid #f0f0f0; }
        .settings-card-title { font-family: 'Fredoka One', cursive; font-size: 1.1rem; color: #1a1a2e; margin-bottom: 4px; display: flex; align-items: center; gap: 8px; }
        .settings-card-sub { font-size: 0.78rem; color: #bbb; font-weight: 700; margin-bottom: 22px; }
        .settings-divider { height: 1px; background: #f0f0f0; margin: 0 0 22px; }

        .form-label-custom { font-family: 'Fredoka One', cursive; font-size: 0.82rem; color: #555; display: block; margin-bottom: 6px; }
        .form-input { width: 100%; padding: 11px 14px; border: 2px solid #e8e8e8; border-radius: 12px; font-family: 'Nunito', sans-serif; font-size: 0.9rem; font-weight: 700; color: #2d2d2d; background: #fafafa; outline: none; transition: border-color 0.2s, box-shadow 0.2s; margin-bottom: 14px; }
        .form-input:focus { border-color: var(--green-dark); background: #fff; box-shadow: 0 0 0 4px rgba(13,84,7,0.08); }
        .input-group-custom { position: relative; margin-bottom: 14px; }
        .input-group-custom .form-input { margin-bottom: 0; padding-right: 44px; }
        .toggle-pass { position: absolute; right: 13px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #ccc; cursor: pointer; font-size: 0.9rem; padding: 0; transition: color 0.2s; }
        .toggle-pass:hover { color: var(--green-dark); }

        .btn-save { padding: 11px 24px; background: var(--green-dark); color: #fff; border: none; border-radius: 12px; font-family: 'Fredoka One', cursive; font-size: 0.95rem; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; box-shadow: 0 4px 14px rgba(13,84,7,0.25); transition: transform 0.2s, box-shadow 0.2s; }
        .btn-save:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(13,84,7,0.3); }

        .alert-success { background: #e8f5e2; border: 1.5px solid #86efac; border-radius: 12px; padding: 12px 16px; font-size: 0.85rem; font-weight: 700; color: #166534; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
        .alert-error   { background: #fff0f0; border: 1.5px solid #fca5a5; border-radius: 12px; padding: 12px 16px; font-size: 0.85rem; font-weight: 700; color: #dc2626; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }

        .info-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid #f5f5f5; }
        .info-row:last-child { border-bottom: none; }
        .info-label { font-size: 0.82rem; color: #aaa; font-weight: 700; }
        .info-value { font-family: 'Fredoka One', cursive; font-size: 0.9rem; color: #1a1a2e; }

        /* ── AUDIT LOG SECTION ── */
        .audit-section { background: #fff; border-radius: 20px; padding: 28px; box-shadow: 0 3px 14px rgba(0,0,0,0.05); border: 1.5px solid #f0f0f0; margin-top: 20px; }
        .audit-section-title { font-family: 'Fredoka One', cursive; font-size: 1.1rem; color: #1a1a2e; display: flex; align-items: center; gap: 8px; margin-bottom: 4px; }
        .audit-section-sub { font-size: 0.78rem; color: #bbb; font-weight: 700; margin-bottom: 22px; }
        .audit-divider { height: 1px; background: #f0f0f0; margin: 0 0 22px; }

        /* ── FILTER BAR ── */
        .audit-filter-bar {
            display: flex; align-items: flex-end; gap: 12px;
            flex-wrap: wrap; margin-bottom: 20px;
            background: #f8faf8; border: 1.5px solid #eeeeee;
            border-radius: 16px; padding: 18px 20px;
        }
        .filter-group { display: flex; flex-direction: column; gap: 5px; }
        .filter-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.75rem; color: #888; letter-spacing: 0.5px;
        }
        .filter-input {
            padding: 9px 13px; border: 2px solid #e8e8e8; border-radius: 11px;
            font-family: 'Nunito', sans-serif; font-size: 0.88rem; font-weight: 700;
            color: #2d2d2d; background: #fff; outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            cursor: pointer;
        }
        .filter-input:focus { border-color: var(--green-dark); box-shadow: 0 0 0 3px rgba(13,84,7,0.08); }
        .filter-select {
            padding: 9px 13px; border: 2px solid #e8e8e8; border-radius: 11px;
            font-family: 'Nunito', sans-serif; font-size: 0.88rem; font-weight: 700;
            color: #2d2d2d; background: #fff; outline: none; cursor: pointer;
            transition: border-color 0.2s;
        }
        .filter-select:focus { border-color: var(--green-dark); }
        .btn-filter {
            padding: 9px 18px; background: var(--green-dark); color: #fff;
            border: none; border-radius: 11px;
            font-family: 'Fredoka One', cursive; font-size: 0.88rem;
            cursor: pointer; display: flex; align-items: center; gap: 6px;
            transition: background 0.2s, transform 0.15s;
            white-space: nowrap;
        }
        .btn-filter:hover { background: var(--green-mid); transform: translateY(-1px); }
        .btn-clear {
            padding: 9px 14px; background: #fff; color: #aaa;
            border: 2px solid #e8e8e8; border-radius: 11px;
            font-family: 'Fredoka One', cursive; font-size: 0.82rem;
            cursor: pointer; display: flex; align-items: center; gap: 5px;
            transition: border-color 0.2s, color 0.2s;
            white-space: nowrap;
        }
        .btn-clear:hover { border-color: #ccc; color: #666; }

        /* ── ACTIVE FILTER CHIPS ── */
        .filter-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
        .filter-chip {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 4px 12px; background: #e8f5e2; border: 1.5px solid #a5d6a7;
            border-radius: 50px; font-size: 0.75rem; font-weight: 800; color: #0d5407;
        }
        .filter-chip i { font-size: 0.6rem; }

        /* ── LOG TABLE ── */
        .log-table-wrap { overflow-x: auto; border-radius: 14px; border: 1.5px solid #f0f0f0; }
        .log-table { width: 100%; border-collapse: collapse; min-width: 560px; }
        .log-table thead tr { background: #f8faf8; border-bottom: 2px solid #f0f0f0; }
        .log-table thead th { padding: 12px 18px; font-family: 'Fredoka One', cursive; font-size: 0.78rem; color: #888; text-transform: uppercase; letter-spacing: 1px; font-weight: 400; white-space: nowrap; text-align: left; }
        .log-table tbody tr { border-bottom: 1px solid #f5f5f5; transition: background 0.15s; }
        .log-table tbody tr:last-child { border-bottom: none; }
        .log-table tbody tr:hover { background: #f9fdf9; }
        .log-table tbody td { padding: 13px 18px; font-size: 0.85rem; font-weight: 600; color: #2d2d2d; vertical-align: middle; white-space: nowrap; }

        /* Action badges */
        .action-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 13px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; white-space: nowrap; }
        .badge-login    { background: #e7f5ff; color: #1565C0; }
        .badge-logout   { background: #f5f5f5; color: #666; }
        .badge-truncate { background: #fff0f0; color: #dc2626; }

        .log-id-cell { font-family: 'Fredoka One', cursive; font-size: 0.78rem; color: #ccc; }
        .log-detail  { font-size: 0.78rem; color: #aaa; font-weight: 700; max-width: 260px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .log-date    { font-family: 'Fredoka One', cursive; font-size: 0.82rem; color: #555; }
        .log-time    { font-size: 0.72rem; color: #bbb; font-weight: 700; margin-top: 2px; }

        .log-empty { text-align: center; padding: 52px 24px; color: #ccc; }
        .log-empty i { font-size: 2.2rem; display: block; margin-bottom: 10px; }
        .log-empty p { font-family: 'Fredoka One', cursive; font-size: 0.95rem; }

        .log-count { font-size: 0.78rem; color: #aaa; font-weight: 700; margin-bottom: 12px; }
        .log-count span { font-family: 'Fredoka One', cursive; color: var(--green-dark); font-size: 0.88rem; }

        /* ── MOBILE TOGGLE ── */
        .mobile-toggle { display: none; position: fixed; top: 12px; right: 16px; width: 44px; height: 44px; background: var(--green-dark); color: #fff; border: none; border-radius: 50%; font-size: 1rem; cursor: pointer; z-index: 400; box-shadow: 0 4px 16px rgba(13,84,7,0.35); align-items: center; justify-content: center; }
        .sidebar-backdrop { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 199; }

        /* ── PHONE (≤768px) ── */
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .main-wrap { margin-left: 0; width: 100%; }
            .mobile-toggle { display: flex; }
            .topbar { padding: 0 16px; padding-right: 68px; }
            .topbar-date { display: none; }
            .main-content { padding: 16px; }
            .page-banner { padding: 20px; margin-bottom: 18px; border-radius: 18px; }
            .banner-title { font-size: 1.3rem; }
            .banner-sub { font-size: 0.78rem; }
            .banner-icon { width: 48px; height: 48px; font-size: 1.2rem; }
            .settings-grid { grid-template-columns: 1fr; gap: 14px; }
            .settings-card { padding: 20px; }
            .audit-filter-bar { padding: 14px; gap: 10px; }
            .filter-group { width: 100%; }
            .filter-input, .filter-select { width: 100%; }
        }

        /* ── TABLET (769px–1024px) ── */
        @media (min-width: 769px) and (max-width: 1024px) {
            .main-content { padding: 20px 24px; }
            .settings-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-brand-icon"><i class="fas fa-chalkboard-teacher"></i></div>
        <div>
            <div class="sidebar-brand-text">E-KINDER</div>
            <div class="sidebar-brand-sub">TEACHER PORTAL</div>
        </div>
    </div>
    <div class="sidebar-nav">
        <div class="sidebar-section-label">Main</div>
        <a href="teacher-dashboard.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-home"></i></div> Dashboard
        </a>
        <div class="sidebar-section-label">Monitor</div>
        <a href="teacher-students.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-users"></i></div> All Students
        </a>
        <a href="teacher-progress.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-chart-line"></i></div> Progress Overview
        </a>
        <div class="sidebar-section-label">Settings</div>
        <a href="teacher-settings.php" class="nav-item active">
            <div class="nav-icon"><i class="fas fa-cog"></i></div> Settings
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="teacher-profile">
            <div class="teacher-avatar"><i class="fas fa-user"></i></div>
            <div>
                <div class="teacher-name-text"><?php echo htmlspecialchars($teacher_name); ?></div>
                <div class="teacher-role">Teacher · E-KINDER</div>
            </div>
        </div>
        <a href="teacher-logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

<div class="main-wrap">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-cog" style="color:#0d5407;margin-right:8px;font-size:0.9rem;"></i> Settings</div>
        <div class="topbar-date"><i class="far fa-calendar-alt" style="margin-right:5px;"></i><?php echo date('F j, Y'); ?></div>
    </div>
    <div class="main-content">

        <div class="page-banner">
            <div>
                <div class="banner-title">Settings</div>
                <div class="banner-sub">Manage your account and activity logs</div>
            </div>
            <div class="banner-icon"><i class="fas fa-cog"></i></div>
        </div>

        <?php if ($success): ?>
        <div class="alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="settings-grid">

            <!-- Account Info -->
            <div class="settings-card">
                <div class="settings-card-title"><i class="fas fa-user" style="color:#0d5407;"></i> Account Info</div>
                <div class="settings-card-sub">Your current account details</div>
                <div class="settings-divider"></div>
                <div class="info-row">
                    <span class="info-label">Username</span>
                    <span class="info-value"><?php echo htmlspecialchars($t_info['teacher_uname'] ?? '—'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Full Name</span>
                    <span class="info-value"><?php echo htmlspecialchars($teacher_name); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Email</span>
                    <span class="info-value"><?php echo htmlspecialchars($t_info['teacher_email'] ?? '—'); ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Role</span>
                    <span class="info-value">Teacher</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Portal</span>
                    <span class="info-value">E-KINDER</span>
                </div>
            </div>

            <!-- Change Display Name -->
            <div class="settings-card">
                <div class="settings-card-title"><i class="fas fa-id-badge" style="color:#1565C0;"></i> Display Name</div>
                <div class="settings-card-sub">Change how your name appears in the portal</div>
                <div class="settings-divider"></div>
                <form method="POST">
                    <input type="hidden" name="action" value="change_name">
                    <label class="form-label-custom" for="display_name">Display Name</label>
                    <input type="text" id="display_name" name="display_name" class="form-input"
                           value="<?php echo htmlspecialchars($teacher_name); ?>"
                           placeholder="Enter display name" required>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Name</button>
                </form>
            </div>

        </div>

        <!-- ══ AUDIT LOGS ══ -->
        <div class="audit-section" id="auditSection">
            <div class="audit-section-title">
                <i class="fas fa-scroll" style="color:#6d28d9;"></i> Activity Audit Logs
            </div>
            <div class="audit-section-sub">Track all teacher login, logout, and student data reset activities</div>
            <div class="audit-divider"></div>

            <!-- Filter Bar -->
            <div class="audit-filter-bar">
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-calendar-day" style="margin-right:4px;"></i> Specific Date</span>
                    <input type="date" id="filter_date" class="filter-input" onchange="clearOtherDateFilters('date')">
                </div>
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-calendar-week" style="margin-right:4px;"></i> Month</span>
                    <input type="month" id="filter_month" class="filter-input" onchange="clearOtherDateFilters('month')">
                </div>
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-calendar" style="margin-right:4px;"></i> Year</span>
                    <input type="number" id="filter_year" class="filter-input" style="width:100px;" min="2020" max="2099" placeholder="e.g. 2025" onchange="clearOtherDateFilters('year')">
                </div>
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-tag" style="margin-right:4px;"></i> Action</span>
                    <select id="filter_action" class="filter-select">
                        <option value="">All Actions</option>
                        <option value="login">Login</option>
                        <option value="logout">Logout</option>
                        <option value="truncate_students">Reset Students</option>
                    </select>
                </div>
                <button type="button" class="btn-filter" onclick="loadAuditLogs()">
                    <i class="fas fa-magnifying-glass"></i> Filter
                </button>
                <button type="button" class="btn-clear" id="btnClear" style="display:none;" onclick="clearFilters()">
                    <i class="fas fa-rotate-left"></i> Clear
                </button>
            </div>

            <!-- Active Filter Chips -->
            <div class="filter-chips" id="filterChips"></div>

            <!-- Log Count + Table (populated by AJAX) -->
            <div id="auditLogsContent">
                <div style="text-align:center;padding:40px;color:#bbb;">
                    <i class="fas fa-spinner fa-spin" style="font-size:1.5rem;"></i>
                    <p style="margin-top:10px;font-family:'Fredoka One',cursive;">Loading logs...</p>
                </div>
            </div>
        </div>

    </div>
</div>

<button class="mobile-toggle" id="mobileToggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>

<script>
/* ── Prevent multiple date filters being active at once ── */
function clearOtherDateFilters(active) {
    if (active !== 'date')  document.getElementById('filter_date').value  = '';
    if (active !== 'month') document.getElementById('filter_month').value = '';
    if (active !== 'year')  document.getElementById('filter_year').value  = '';
}

/* ── Load audit logs via AJAX ── */
function loadAuditLogs() {
    const date   = document.getElementById('filter_date').value;
    const month  = document.getElementById('filter_month').value;
    const year   = document.getElementById('filter_year').value;
    const action = document.getElementById('filter_action').value;

    // Show/hide Clear button
    const hasFilter = date || month || year || action;
    document.getElementById('btnClear').style.display = hasFilter ? 'flex' : 'none';

    // Update filter chips
    const chipsEl = document.getElementById('filterChips');
    chipsEl.innerHTML = '';
    if (date)   chipsEl.innerHTML += `<span class="filter-chip"><i class="fas fa-circle"></i> Date: ${date}</span>`;
    if (month)  chipsEl.innerHTML += `<span class="filter-chip"><i class="fas fa-circle"></i> Month: ${month}</span>`;
    if (year)   chipsEl.innerHTML += `<span class="filter-chip"><i class="fas fa-circle"></i> Year: ${year}</span>`;
    if (action) chipsEl.innerHTML += `<span class="filter-chip"><i class="fas fa-circle"></i> Action: ${action}</span>`;

    // Show loading spinner inside the logs content area only
    const content = document.getElementById('auditLogsContent');
    content.innerHTML = `
        <div style="text-align:center;padding:40px;color:#bbb;">
            <i class="fas fa-spinner fa-spin" style="font-size:1.5rem;"></i>
            <p style="margin-top:10px;font-family:'Fredoka One',cursive;">Loading logs...</p>
        </div>`;

    const params = new URLSearchParams();
    if (date)   params.set('filter_date',   date);
    if (month)  params.set('filter_month',  month);
    if (year)   params.set('filter_year',   year);
    if (action) params.set('filter_action', action);

    fetch('fetch_audit_logs.php?' + params.toString())
        .then(r => r.text())
        .then(html => { content.innerHTML = html; })
        .catch(() => {
            content.innerHTML = `<div style="text-align:center;padding:30px;color:#dc2626;font-family:'Fredoka One',cursive;">
                <i class="fas fa-exclamation-circle"></i> Failed to load logs. Please try again.
            </div>`;
        });
}

function clearFilters() {
    document.getElementById('filter_date').value   = '';
    document.getElementById('filter_month').value  = '';
    document.getElementById('filter_year').value   = '';
    document.getElementById('filter_action').value = '';
    loadAuditLogs();
}

/* ── Sidebar toggle ── */
function toggleSidebar() {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const isOpen   = sidebar.classList.toggle('open');
    backdrop.style.display = isOpen ? 'block' : 'none';
}
document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('sidebar');
    const toggle  = document.getElementById('mobileToggle');
    if (window.innerWidth <= 768 && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
        sidebar.classList.remove('open');
        document.getElementById('sidebarBackdrop').style.display = 'none';
    }
});

// Load logs on page ready
document.addEventListener('DOMContentLoaded', loadAuditLogs);
</script>
</body>
</html>