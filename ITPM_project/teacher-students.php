<?php
session_start();
if (!isset($_SESSION['teacher_logged_in']) || !$_SESSION['teacher_logged_in']) {
    header('Location: teacher-login.php');
    exit;
}
$teacher_name = $_SESSION['teacher_name'] ?? 'Teacher';
$teacher_id   = $_SESSION['teacher_id']   ?? 0;

// ── DB Connection ──
$conn = new mysqli('localhost', 'root', '', 'kinder_db');
if ($conn->connect_error) die('Connection failed: ' . $conn->connect_error);

// ── AJAX: Verify password then truncate ──
if (
    isset($_POST['action']) &&
    $_POST['action'] === 'verify_and_reset' &&
    !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
) {
    header('Content-Type: application/json');

    $input_pass = trim($_POST['confirm_password'] ?? '');

    if ($input_pass === '') {
        echo json_encode(['success' => false, 'message' => 'Please enter your password.']);
        exit;
    }

    // Fetch teacher record to verify password
    $stmt = $conn->prepare("SELECT teacher_password, teacher_fname, teacher_lname FROM teacher WHERE teacher_id = ?");
    $stmt->bind_param('i', $teacher_id);
    $stmt->execute();
    $stmt->bind_result($hashed, $fname, $lname);
    $stmt->fetch();
    $stmt->close();

    if (!$hashed || !password_verify($input_pass, $hashed)) {
        echo json_encode(['success' => false, 'message' => 'Incorrect password. Please try again.']);
        exit;
    }

    // Password OK — truncate tables
    $tables = [
        'final_exam_result',
        'students',
        'students_badge_table',
        'student_activity_progress',
        'student_progress',
    ];

    $conn->query("SET FOREIGN_KEY_CHECKS = 0");
    $failed = null;
    foreach ($tables as $tbl) {
        if (!$conn->query("TRUNCATE TABLE `$tbl`")) {
            $failed = $tbl;
            break;
        }
    }
    $conn->query("SET FOREIGN_KEY_CHECKS = 1");

    if ($failed) {
        echo json_encode(['success' => false, 'message' => "Failed to truncate table: $failed."]);
        exit;
    }

    // ── Audit log: truncate_students ──
    $full_name   = $fname . ' ' . $lname;
    $detail      = 'Truncated tables: ' . implode(', ', $tables);
    $log = $conn->prepare("
        INSERT INTO audit_logs_table (teacher_id, teacher_fullname, action, action_detail)
        VALUES (?, ?, 'truncate_students', ?)
    ");
    $log->bind_param('iss', $teacher_id, $full_name, $detail);
    $log->execute();
    $log->close();

    echo json_encode(['success' => true, 'message' => 'All student data has been successfully cleared.']);
    exit;
}


// ── Total lessons & total quizzes ──
$total_lessons = (int)$conn->query("SELECT COUNT(*) as cnt FROM lessons")->fetch_assoc()['cnt'];
$total_quizzes = (int)$conn->query("SELECT COUNT(*) as cnt FROM quizzes")->fetch_assoc()['cnt'];

// ── Fetch all students ──
//
// Status:
//   Done        = completed ALL final exams (one per lesson) AND ALL quizzes
//   In Progress = has at least 1 quiz or exam record but not fully done
//   Not Started = zero records in both tables
//
// Overall avg: AVG of all scored quiz attempts (score > 0) + all final exam scores
// If not complete → show "Incomplete" tag beside the %
// If no data at all → show "—"

$students_result = $conn->query("
    SELECT
        s.student_id,
        s.section_id,
        CONCAT(s.student_fname, ' ', s.student_lname) AS full_name,

        ROUND(
            (
                COALESCE((SELECT SUM(sap.score) FROM student_activity_progress sap WHERE sap.student_id = s.student_id AND sap.score > 0), 0)
                +
                COALESCE((SELECT SUM(fe.score)  FROM final_exam_result fe  WHERE fe.student_id  = s.student_id), 0)
            )
            /
            NULLIF(
                (
                    COALESCE((SELECT COUNT(*) FROM student_activity_progress sap WHERE sap.student_id = s.student_id AND sap.score > 0), 0)
                    +
                    COALESCE((SELECT COUNT(*) FROM final_exam_result fe  WHERE fe.student_id  = s.student_id), 0)
                ), 0
            )
        , 1) AS overall_avg,

        (SELECT COUNT(DISTINCT lesson_id) FROM final_exam_result WHERE student_id = s.student_id) AS lessons_done,

        COALESCE((SELECT COUNT(*) FROM student_activity_progress sap WHERE sap.student_id = s.student_id AND sap.score > 0), 0) AS quiz_count,
        COALESCE((SELECT COUNT(*) FROM final_exam_result fe WHERE fe.student_id = s.student_id), 0) AS exam_count

    FROM students s
    ORDER BY s.section_id ASC, full_name ASC
");

$students = [];
while ($row = $students_result->fetch_assoc()) {
    $quiz_count   = (int)$row['quiz_count'];
    $exam_count   = (int)$row['exam_count'];
    $lessons_done = (int)$row['lessons_done'];
    $total_act    = $quiz_count + $exam_count;

    if ($total_act === 0) {
        $row['status']      = 'not_started';
        $row['is_complete'] = false;
    } elseif ($lessons_done >= $total_lessons && $quiz_count >= $total_quizzes) {
        $row['status']      = 'done';
        $row['is_complete'] = true;
    } else {
        $row['status']      = 'in_progress';
        $row['is_complete'] = false;
    }

    $students[] = $row;
}

$sec1_count = count(array_filter($students, fn($s) => $s['section_id'] == 1));
$sec2_count = count(array_filter($students, fn($s) => $s['section_id'] == 2));

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Students — E-KINDER</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --green-dark: #0d5407; --green-mid: #1a7a0d; --sidebar-w: 260px; --nav-h: 64px; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Nunito', sans-serif; background: #f4f6f8; min-height: 100vh; display: flex; overflow-x: hidden; max-width: 100vw; }

        /* SIDEBAR */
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

        /* MAIN */
        .main-wrap { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; min-height: 100vh; min-width: 0; overflow-x: hidden; width: calc(100% - var(--sidebar-w)); }
        .topbar { height: var(--nav-h); background: #fff; border-bottom: 1px solid #f0f0f0; display: flex; align-items: center; padding: 0 32px; gap: 16px; position: sticky; top: 0; z-index: 100; box-shadow: 0 2px 12px rgba(0,0,0,0.04); }
        .topbar-title { font-family: 'Fredoka One', cursive; font-size: 1.15rem; color: var(--green-dark); flex: 1; }
        .topbar-date { font-size: 0.8rem; color: #aaa; font-weight: 700; white-space: nowrap; }
        .main-content { padding: 32px; flex: 1; overflow-x: hidden; }

        /* PAGE BANNER */
        .page-banner { background: linear-gradient(135deg, #0d5407 0%, #1f8c10 60%, #2da619 100%); border-radius: 24px; padding: 28px 32px; display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px; position: relative; overflow: hidden; box-shadow: 0 8px 28px rgba(13,84,7,0.2); }
        .page-banner::before { content: ''; position: absolute; top: -60px; right: -60px; width: 200px; height: 200px; border-radius: 50%; background: rgba(255,255,255,0.05); }
        .banner-title { font-family: 'Fredoka One', cursive; font-size: 1.7rem; color: #fff; margin-bottom: 4px; position: relative; z-index: 1; }
        .banner-sub { font-size: 0.85rem; color: rgba(255,255,255,0.65); font-weight: 600; position: relative; z-index: 1; }
        .banner-icon { width: 60px; height: 60px; background: rgba(255,255,255,0.12); border-radius: 18px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; color: #fff; border: 1.5px solid rgba(255,255,255,0.2); position: relative; z-index: 1; }

        /* TOOLBAR */
        .toolbar { display: flex; align-items: center; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .search-group { position: relative; flex: 1; min-width: 220px; display: flex; }
        .search-group .search-icon-abs { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: #ccc; font-size: 0.9rem; pointer-events: none; z-index: 1; }
        .search-group input { flex: 1; padding: 10px 16px 10px 40px; border: 2px solid #e8e8e8; border-right: none; border-radius: 12px 0 0 12px; font-family: 'Nunito', sans-serif; font-size: 0.9rem; font-weight: 600; color: #2d2d2d; background: #fff; outline: none; transition: border-color 0.2s, box-shadow 0.2s; }
        .search-group input:focus { border-color: var(--green-dark); box-shadow: 0 0 0 4px rgba(13,84,7,0.08); }
        .btn-search { padding: 10px 18px; background: var(--green-dark); color: #fff; border: 2px solid var(--green-dark); border-radius: 0 12px 12px 0; font-family: 'Fredoka One', cursive; font-size: 0.88rem; cursor: pointer; display: flex; align-items: center; gap: 6px; white-space: nowrap; transition: background 0.2s; }
        .btn-search:hover { background: var(--green-mid); border-color: var(--green-mid); }
        .filter-select { padding: 10px 14px; border: 2px solid #e8e8e8; border-radius: 12px; font-family: 'Nunito', sans-serif; font-size: 0.88rem; font-weight: 700; color: #555; background: #fff; outline: none; cursor: pointer; transition: border-color 0.2s; }
        .filter-select:focus { border-color: var(--green-dark); }
        .btn-reset { padding: 10px 14px; background: #fff; color: #aaa; border: 2px solid #e8e8e8; border-radius: 12px; font-family: 'Fredoka One', cursive; font-size: 0.82rem; cursor: pointer; display: flex; align-items: center; gap: 5px; transition: border-color 0.2s, color 0.2s; }
        .btn-reset:hover { border-color: #ccc; color: #666; }

        /* TABLE */
        .table-card { background: #fff; border-radius: 20px; box-shadow: 0 3px 14px rgba(0,0,0,0.05); border: 1.5px solid #f0f0f0; overflow: hidden; margin-bottom: 32px; }
        .table-card table { width: 100%; border-collapse: collapse; }
        .table-card thead tr { background: #f8faf8; border-bottom: 2px solid #f0f0f0; }
        .table-card thead th { padding: 14px 20px; font-family: 'Fredoka One', cursive; font-size: 0.82rem; color: #888; text-transform: uppercase; letter-spacing: 1px; font-weight: 400; white-space: nowrap; }
        .table-card tbody tr { border-bottom: 1px solid #f5f5f5; transition: background 0.15s; }
        .table-card tbody tr:last-child { border-bottom: none; }
        .table-card tbody tr:hover { background: #f9fdf9; }
        .table-card tbody td { padding: 14px 20px; font-size: 0.88rem; font-weight: 600; color: #2d2d2d; vertical-align: middle; white-space: nowrap; }

        .student-avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--avatar-bg, #e8f5e2); display: flex; align-items: center; justify-content: center; font-family: 'Fredoka One', cursive; font-size: 0.85rem; color: var(--avatar-color, #0d5407); flex-shrink: 0; }
        .student-info { display: flex; align-items: center; gap: 12px; }
        .student-name { font-weight: 800; color: #1a1a2e; }

        /* Progress bar */
        .progress-wrap { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .progress-bar-sm { flex: 1; height: 6px; background: #f0f0f0; border-radius: 99px; overflow: hidden; min-width: 70px; }
        .progress-bar-sm-fill { height: 100%; border-radius: 99px; transition: width 0.6s ease; }
        .progress-pct { font-family: 'Fredoka One', cursive; font-size: 0.82rem; white-space: nowrap; }
        .tag-incomplete { font-size: 0.62rem; font-weight: 800; color: #c47b00; background: #fff3cd; padding: 2px 8px; border-radius: 20px; border: 1px solid #ffe08a; white-space: nowrap; }
        .progress-na { font-family: 'Fredoka One', cursive; font-size: 0.82rem; color: #d0d0d0; }

        /* Status badges */
        .status-badge { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; white-space: nowrap; }
        .status-done        { background: #ebfbee; color: #1a7a0d; }
        .status-in_progress { background: #fff9db; color: #c47b00; }
        .status-not_started { background: #f5f5f5; color: #aaa; }

        /* Section badges */
        .section-badge { display: inline-flex; align-items: center; padding: 5px 14px; border-radius: 50px; font-family: 'Fredoka One', cursive; font-size: 0.78rem; white-space: nowrap; }
        .sec-1 { background: #e7f5ff; color: #1565C0; }
        .sec-2 { background: #f3e5f5; color: #6B21A8; }
        .sec-0 { background: #f5f5f5; color: #aaa; }

        .empty-state { text-align: center; padding: 60px 24px; color: #ccc; }
        .empty-state i { font-size: 2.5rem; margin-bottom: 12px; display: block; }
        .empty-state p { font-family: 'Fredoka One', cursive; font-size: 1rem; }

        /* SECTION CARDS */
        .section-cards-title { font-family: 'Fredoka One', cursive; font-size: 1.15rem; color: var(--green-dark); margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
        .section-cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 32px; }

        .section-card { background: #fff; border-radius: 20px; box-shadow: 0 3px 14px rgba(0,0,0,0.05); border: 1.5px solid #f0f0f0; overflow: hidden; }

        .section-card-header { padding: 18px 24px; display: flex; align-items: center; justify-content: space-between; cursor: pointer; user-select: none; }
        .section-card-header.sec1 { background: linear-gradient(135deg, #e7f5ff, #dbeeff); }
        .section-card-header.sec2 { background: linear-gradient(135deg, #f3e5f5, #ecdcf7); }
        .section-card-header.sec1:hover { background: linear-gradient(135deg, #cfe2ff, #bdd5f7); }
        .section-card-header.sec2:hover { background: linear-gradient(135deg, #e8d3f5, #d9c2ef); }

        .sc-header-left { display: flex; align-items: center; gap: 14px; }
        .sc-icon { width: 44px; height: 44px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
        .sc-icon.sec1 { background: rgba(21,101,192,0.12); color: #1565C0; }
        .sc-icon.sec2 { background: rgba(107,33,168,0.12); color: #6B21A8; }
        .sc-title { font-family: 'Fredoka One', cursive; font-size: 1.1rem; }
        .sc-title.sec1 { color: #1565C0; }
        .sc-title.sec2 { color: #6B21A8; }
        .sc-sub { font-size: 0.72rem; font-weight: 700; margin-top: 2px; }
        .sc-sub.sec1 { color: rgba(21,101,192,0.6); }
        .sc-sub.sec2 { color: rgba(107,33,168,0.6); }
        .sc-chevron { font-size: 0.85rem; transition: transform 0.3s ease; }
        .sc-chevron.sec1 { color: #1565C0; }
        .sc-chevron.sec2 { color: #6B21A8; }
        .sc-chevron.open { transform: rotate(180deg); }

        /* Collapsible */
        .sc-body { max-height: 0; overflow: hidden; transition: max-height 0.4s ease; }
        .sc-body.open { max-height: 1400px; }
        .sc-body-inner { padding: 16px 24px 20px; }

        .sec-stat { display: flex; align-items: center; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f5f5f5; }
        .sec-stat:last-of-type { border-bottom: none; }
        .sec-stat-label { font-size: 0.8rem; color: #888; font-weight: 700; display: flex; align-items: center; gap: 6px; }
        .sec-stat-value { font-family: 'Fredoka One', cursive; font-size: 0.95rem; color: #1a1a2e; }

        .sec-list-sep { font-size: 0.65rem; font-weight: 800; letter-spacing: 1.2px; color: #ccc; text-transform: uppercase; margin: 14px 0 8px; }
        .sec-student-list { display: flex; flex-direction: column; gap: 7px; }
        .sec-stu-item { display: flex; align-items: center; justify-content: space-between; padding: 9px 12px; border-radius: 12px; background: #f9f9f9; }
        .sec-stu-left { display: flex; align-items: center; gap: 10px; }
        .sec-stu-name { font-size: 0.82rem; font-weight: 800; color: #1a1a2e; }
        .sec-stu-sub { font-size: 0.68rem; color: #bbb; font-weight: 700; margin-top: 1px; }
        .mini-av { width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-family: 'Fredoka One', cursive; font-size: 0.65rem; flex-shrink: 0; }
        .sec-stu-score { font-family: 'Fredoka One', cursive; font-size: 0.82rem; }

        /* SEARCH SUGGESTIONS */
        .search-suggestions { position: absolute; top: calc(100% + 4px); left: 0; right: 0; background: #fff; border: 2px solid var(--green-dark); border-radius: 14px; box-shadow: 0 8px 28px rgba(13,84,7,0.13); z-index: 500; overflow: hidden; max-height: 260px; overflow-y: auto; display: none; }
        .search-suggestions.active { display: block; }
        .suggest-item { display: flex; align-items: center; gap: 12px; padding: 10px 16px; cursor: pointer; transition: background 0.15s; border-bottom: 1px solid #f5f5f5; }
        .suggest-item:last-child { border-bottom: none; }
        .suggest-item:hover, .suggest-item.focused { background: #f4fdf2; }
        .suggest-avatar { width: 30px; height: 30px; border-radius: 50%; background: #e8f5e2; color: #0d5407; display: flex; align-items: center; justify-content: center; font-family: 'Fredoka One', cursive; font-size: 0.7rem; flex-shrink: 0; }
        .suggest-info { flex: 1; }
        .suggest-name { font-weight: 800; font-size: 0.85rem; color: #1a1a2e; }
        .suggest-meta { font-size: 0.72rem; color: #aaa; font-weight: 700; margin-top: 1px; }
        .suggest-match { color: var(--green-dark); }
        .suggest-empty { padding: 18px 16px; text-align: center; font-family: 'Fredoka One', cursive; color: #ccc; font-size: 0.88rem; }

        /* ── MOBILE TOGGLE — top right ── */
        .mobile-toggle { display: none; position: fixed; top: 12px; right: 16px; width: 44px; height: 44px; background: var(--green-dark); color: #fff; border: none; border-radius: 50%; font-size: 1rem; cursor: pointer; z-index: 400; box-shadow: 0 4px 16px rgba(13,84,7,0.35); align-items: center; justify-content: center; }

        /* ── SIDEBAR BACKDROP ── */
        .sidebar-backdrop { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.45); z-index: 199; }

        /* ── TABLE SCROLL WRAPPER ── */
        .table-scroll-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .table-scroll-wrap table { min-width: 620px; }
        .table-scroll-hint { display: none; font-size: 0.7rem; color: #bbb; font-weight: 700; text-align: right; padding: 6px 16px 0; }
        .table-scroll-hint i { margin-right: 3px; }

        /* ── RESET BUTTON in banner ── */
        .btn-reset-students {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 18px;
            background: rgba(255,255,255,0.12);
            border: 1.5px solid rgba(255,100,100,0.45);
            border-radius: 12px;
            color: #ffb3b3;
            font-family: 'Fredoka One', cursive;
            font-size: 0.88rem;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s, color 0.2s;
            white-space: nowrap;
            position: relative; z-index: 1;
        }
        .btn-reset-students:hover {
            background: rgba(255,100,100,0.22);
            border-color: rgba(255,100,100,0.75);
            color: #fff;
        }

        /* ── MODAL OVERLAY ── */
        .modal-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.52);
            z-index: 9000;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }

        .modal-box {
            background: #fff;
            border-radius: 24px;
            padding: 36px 32px 28px;
            max-width: 420px;
            width: 90%;
            text-align: center;
            box-shadow: 0 24px 60px rgba(0,0,0,0.22);
            animation: modalPop 0.25s ease;
        }
        @keyframes modalPop {
            from { transform: scale(0.88); opacity: 0; }
            to   { transform: scale(1);    opacity: 1; }
        }

        .modal-icon-warn {
            width: 68px; height: 68px; border-radius: 50%;
            background: #fff3e0; border: 2.5px solid #ffcc80;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #e65100;
            margin: 0 auto 18px;
        }
        .modal-icon-ok {
            width: 68px; height: 68px; border-radius: 50%;
            background: #e8f5e2; border: 2.5px solid #a5d6a7;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #1a7a0d;
            margin: 0 auto 18px;
        }
        .modal-icon-lock {
            width: 68px; height: 68px; border-radius: 50%;
            background: #ede9fe; border: 2.5px solid #c4b5fd;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: #6d28d9;
            margin: 0 auto 18px;
        }
        .modal-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.3rem; color: #1a1a2e; margin-bottom: 10px;
        }
        .modal-body {
            font-size: 0.85rem; font-weight: 600; color: #666;
            line-height: 1.7; margin-bottom: 20px;
        }
        .modal-body strong { color: #c0392b; }
        .modal-actions { display: flex; gap: 10px; justify-content: center; }
        .modal-btn-cancel {
            flex: 1; padding: 11px 0;
            background: #f5f5f5; color: #888;
            border: 2px solid #e8e8e8; border-radius: 12px;
            font-family: 'Fredoka One', cursive; font-size: 0.92rem;
            cursor: pointer; transition: background 0.2s;
        }
        .modal-btn-cancel:hover { background: #eee; color: #555; }
        .modal-btn-danger {
            flex: 1; padding: 11px 0;
            background: #dc2626; color: #fff;
            border: 2px solid #dc2626; border-radius: 12px;
            font-family: 'Fredoka One', cursive; font-size: 0.92rem;
            cursor: pointer; transition: background 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 7px;
        }
        .modal-btn-danger:hover { background: #b91c1c; border-color: #b91c1c; }
        .modal-btn-danger:disabled { opacity: 0.6; cursor: not-allowed; }
        .modal-btn-ok {
            padding: 11px 36px;
            background: var(--green-dark); color: #fff;
            border: 2px solid var(--green-dark); border-radius: 12px;
            font-family: 'Fredoka One', cursive; font-size: 0.92rem;
            cursor: pointer; transition: background 0.2s;
        }
        .modal-btn-ok:hover { background: var(--green-mid); border-color: var(--green-mid); }

        .modal-table-list {
            background: #fafafa; border: 1.5px solid #f0f0f0;
            border-radius: 12px; padding: 10px 16px;
            text-align: left; margin: 0 0 18px;
            font-size: 0.78rem; font-weight: 700; color: #888;
            line-height: 2;
        }
        .modal-table-list i { color: #e53e3e; margin-right: 6px; font-size: 0.65rem; }

        /* ── LOGIN MODAL (security verify) ── */
        .modal-login-wrap {
            background: #fafafa;
            border: 1.5px solid #ede9fe;
            border-radius: 16px;
            padding: 18px 20px;
            margin: 0 0 20px;
            text-align: left;
        }
        .modal-login-label {
            font-family: 'Fredoka One', cursive;
            font-size: 0.82rem; color: #555;
            margin-bottom: 6px; display: block;
        }
        .modal-login-input-wrap { position: relative; }
        .modal-login-input {
            width: 100%; padding: 11px 42px 11px 14px;
            border: 2px solid #e8e8e8; border-radius: 12px;
            font-family: 'Nunito', sans-serif; font-size: 0.92rem;
            font-weight: 700; color: #2d2d2d; background: #fff;
            outline: none; transition: border-color 0.2s, box-shadow 0.2s;
        }
        .modal-login-input:focus {
            border-color: #6d28d9;
            box-shadow: 0 0 0 4px rgba(109,40,217,0.09);
        }
        .modal-login-input.error-input { border-color: #dc2626; }
        .modal-toggle-pass {
            position: absolute; right: 12px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none; color: #ccc;
            cursor: pointer; font-size: 0.88rem; padding: 0;
            transition: color 0.2s;
        }
        .modal-toggle-pass:hover { color: #6d28d9; }
        .modal-login-error {
            display: none;
            margin-top: 8px;
            padding: 8px 12px;
            background: #fff0f0; border: 1.5px solid #fca5a5;
            border-radius: 10px; font-size: 0.78rem; font-weight: 700;
            color: #dc2626;
            animation: shakeModal 0.35s ease;
        }
        .modal-login-error.show { display: block; }
        @keyframes shakeModal {
            0%,100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        .modal-spinner {
            display: inline-block; width: 16px; height: 16px;
            border: 2.5px solid rgba(255,255,255,0.4);
            border-top-color: #fff; border-radius: 50%;
            animation: spin 0.65s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── PHONE (≤768px) ── */
        @media (max-width: 768px) {
            body { overflow-x: hidden; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .main-wrap { margin-left: 0; width: 100%; overflow-x: hidden; }
            .mobile-toggle { display: flex; }
            .topbar { padding: 0 16px; padding-right: 68px; }
            .topbar-date { display: none; }
            .main-content { padding: 16px; }
            .page-banner { padding: 20px 20px; margin-bottom: 18px; border-radius: 18px; }
            .banner-title { font-size: 1.3rem; }
            .banner-sub { font-size: 0.78rem; }
            .banner-icon { width: 48px; height: 48px; font-size: 1.2rem; }
            .toolbar { flex-direction: column; align-items: stretch; gap: 8px; }
            .search-group { min-width: unset; }
            .filter-select { width: 100%; }
            .btn-reset { width: 100%; justify-content: center; }
            .table-card { margin-bottom: 20px; }
            .table-scroll-hint { display: block; }
            .section-cards-grid { grid-template-columns: 1fr; gap: 14px; }
            .table-card tbody td { padding: 10px 14px; font-size: 0.82rem; }
            .table-card thead th { padding: 10px 14px; }
            .progress-bar-sm { min-width: 50px; }
        }

        /* ── TABLET (769px–1024px) ── */
        @media (min-width: 769px) and (max-width: 1024px) {
            .main-wrap { margin-left: var(--sidebar-w); width: calc(100% - var(--sidebar-w)); overflow-x: hidden; }
            .main-content { padding: 20px 24px; }
            .table-scroll-hint { display: block; }
            .section-cards-grid { grid-template-columns: 1fr; }
        }

        /* ── LARGE DESKTOP (>1300px) ── */
        @media (min-width: 1301px) {
            .table-card tbody td { white-space: nowrap; }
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
        <a href="teacher-students.php" class="nav-item active">
            <div class="nav-icon"><i class="fas fa-users"></i></div> All Students
        </a>
        <a href="teacher-progress.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-chart-line"></i></div> Progress Overview
        </a>
        <div class="sidebar-section-label">Settings</div>
        <a href="teacher-settings.php" class="nav-item">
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
        <div class="topbar-title"><i class="fas fa-users" style="color:#0d5407;margin-right:8px;font-size:0.9rem;"></i> All Students</div>
        <div class="topbar-date"><i class="far fa-calendar-alt" style="margin-right:5px;"></i><?php echo date('F j, Y'); ?></div>
    </div>
    <div class="main-content">

        <div class="page-banner">
            <div>
                <div class="banner-title">All Students</div>
                <div class="banner-sub">View and manage all enrolled students</div>
            </div>
            <div style="display:flex;align-items:center;gap:14px;position:relative;z-index:1;">
                <button class="btn-reset-students" onclick="openResetModal()" title="Reset all student data">
                    <i class="fas fa-trash-can"></i> Reset All Students
                </button>
                <div class="banner-icon"><i class="fas fa-users"></i></div>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="toolbar">
            <div class="search-group" style="position:relative;">
                <i class="fas fa-search search-icon-abs"></i>
                <input type="text" id="searchInput" placeholder="Search by name or student ID..."
                       onkeydown="if(event.key==='Enter'){hideSuggestions();doSearch();}"
                       oninput="liveSearch(this.value)"
                       autocomplete="off">
                <button class="btn-search" onclick="hideSuggestions();doSearch()">
                    <i class="fas fa-search"></i> Search
                </button>
                <div class="search-suggestions" id="searchSuggestions"></div>
            </div>
            <select class="filter-select" id="statusFilter" onchange="doSearch()">
                <option value="">All Status</option>
                <option value="done">Done</option>
                <option value="in_progress">In Progress</option>
                <option value="not_started">Not Started</option>
            </select>
            <select class="filter-select" id="sectionFilter" onchange="doSearch()">
                <option value="">All Sections</option>
                <option value="1">Section 1</option>
                <option value="2">Section 2</option>
            </select>
            <button class="btn-reset" onclick="resetFilters()">
                <i class="fas fa-rotate-left"></i> Reset
            </button>
        </div>

        <!-- Table -->
        <div class="table-card">
            <div class="table-scroll-hint"><i class="fas fa-arrows-left-right"></i> Swipe to see more</div>
            <div class="table-scroll-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Student ID</th>
                        <th>Overall Progress</th>
                        <th>Lessons Done</th>
                        <th>Status</th>
                        <th>Section</th>
                    </tr>
                </thead>
                <tbody id="tableBody"></tbody>
            </table>
            </div>
            <div class="empty-state" id="emptyState" style="display:none;">
                <i class="fas fa-user-slash"></i>
                <p>No students found.</p>
            </div>
        </div>

        <!-- Section Cards -->
        <div class="section-cards-title">
            <i class="fas fa-layer-group" style="color:#0d5407;"></i> Students by Section
        </div>
        <div class="section-cards-grid">

            <!-- Section 1 -->
            <div class="section-card">
                <div class="section-card-header sec1" onclick="toggleCard(1)">
                    <div class="sc-header-left">
                        <div class="sc-icon sec1"><i class="fas fa-users"></i></div>
                        <div>
                            <div class="sc-title sec1">Section 1</div>
                            <div class="sc-sub sec1"><?php echo $sec1_count; ?> student<?php echo $sec1_count != 1 ? 's' : ''; ?> enrolled · tap to expand</div>
                        </div>
                    </div>
                    <i class="fas fa-chevron-down sc-chevron sec1" id="chev-1"></i>
                </div>
                <div class="sc-body" id="sc-body-1">
                    <div class="sc-body-inner">
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-circle-check" style="color:#1a7a0d;"></i> Done</span>
                            <span class="sec-stat-value" id="s1-done">—</span>
                        </div>
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-spinner" style="color:#c47b00;"></i> In Progress</span>
                            <span class="sec-stat-value" id="s1-inp">—</span>
                        </div>
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-minus-circle" style="color:#aaa;"></i> Not Started</span>
                            <span class="sec-stat-value" id="s1-ns">—</span>
                        </div>

                        <div class="sec-list-sep">Students</div>
                        <div class="sec-student-list" id="s1-list"></div>
                    </div>
                </div>
            </div>

            <!-- Section 2 -->
            <div class="section-card">
                <div class="section-card-header sec2" onclick="toggleCard(2)">
                    <div class="sc-header-left">
                        <div class="sc-icon sec2"><i class="fas fa-users"></i></div>
                        <div>
                            <div class="sc-title sec2">Section 2</div>
                            <div class="sc-sub sec2"><?php echo $sec2_count; ?> student<?php echo $sec2_count != 1 ? 's' : ''; ?> enrolled · tap to expand</div>
                        </div>
                    </div>
                    <i class="fas fa-chevron-down sc-chevron sec2" id="chev-2"></i>
                </div>
                <div class="sc-body" id="sc-body-2">
                    <div class="sc-body-inner">
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-circle-check" style="color:#1a7a0d;"></i> Done</span>
                            <span class="sec-stat-value" id="s2-done">—</span>
                        </div>
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-spinner" style="color:#c47b00;"></i> In Progress</span>
                            <span class="sec-stat-value" id="s2-inp">—</span>
                        </div>
                        <div class="sec-stat">
                            <span class="sec-stat-label"><i class="fas fa-minus-circle" style="color:#aaa;"></i> Not Started</span>
                            <span class="sec-stat-value" id="s2-ns">—</span>
                        </div>

                        <div class="sec-list-sep">Students</div>
                        <div class="sec-student-list" id="s2-list"></div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<button class="mobile-toggle" id="mobileToggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>

<script>
const students     = <?php echo json_encode($students, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const totalLessons = <?php echo $total_lessons; ?>;

const avatarPalette = [
    { bg: '#e8f5e2', color: '#0d5407' },
    { bg: '#e7f5ff', color: '#1565C0' },
    { bg: '#fff3e0', color: '#E65100' },
    { bg: '#f3e5f5', color: '#6B21A8' },
    { bg: '#fce4ec', color: '#880E4F' },
];

function getInitials(name) {
    return name.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase();
}

function pctColor(pct) {
    if (pct >= 80) return '#2da619';
    if (pct >= 50) return '#f59f00';
    return '#fa5252';
}

function esc(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function statusBadge(status) {
    if (status === 'done')
        return `<span class="status-badge status-done"><i class="fas fa-circle-check" style="font-size:0.55rem;"></i> Done</span>`;
    if (status === 'in_progress')
        return `<span class="status-badge status-in_progress"><i class="fas fa-spinner" style="font-size:0.55rem;"></i> In Progress</span>`;
    return `<span class="status-badge status-not_started"><i class="fas fa-minus" style="font-size:0.55rem;"></i> Not Started</span>`;
}

// ── Render table ──
function renderTable(data) {
    const tbody = document.getElementById('tableBody');
    const empty = document.getElementById('emptyState');
    tbody.innerHTML = '';

    if (!data.length) { empty.style.display = 'block'; return; }
    empty.style.display = 'none';

    data.forEach((s, i) => {
        const av  = avatarPalette[i % avatarPalette.length];
        const avg = s.overall_avg !== null ? parseFloat(s.overall_avg) : null;

        // Build progress cell
        let progressCell;
        if (s.status === 'not_started' || avg === null) {
            progressCell = `<span class="progress-na">—</span>`;
        } else {
            const color = pctColor(avg);
            const incTag = !s.is_complete
                ? `<span class="tag-incomplete"><i class="fas fa-hourglass-half" style="font-size:0.55rem;"></i> Incomplete</span>`
                : '';
            progressCell = `
                <div class="progress-wrap">
                    <div class="progress-bar-sm">
                        <div class="progress-bar-sm-fill" style="width:${avg}%;background:${color};"></div>
                    </div>
                    <span class="progress-pct" style="color:${color};">${avg}%</span>
                    ${incTag}
                </div>`;
        }

        // Section badge
        let secBadge;
        if (s.section_id == 1)      secBadge = `<span class="section-badge sec-1">Section 1</span>`;
        else if (s.section_id == 2) secBadge = `<span class="section-badge sec-2">Section 2</span>`;
        else                        secBadge = `<span class="section-badge sec-0">Unassigned</span>`;

        const row = document.createElement('tr');
        row.setAttribute('data-status',  s.status);
        row.setAttribute('data-section', s.section_id);
        row.setAttribute('data-name',    s.full_name.toLowerCase());
        row.setAttribute('data-id',      s.student_id);

        row.innerHTML = `
            <td>
                <div class="student-info">
                    <div class="student-avatar" style="--avatar-bg:${av.bg};--avatar-color:${av.color};">${getInitials(s.full_name)}</div>
                    <div class="student-name">${esc(s.full_name)}</div>
                </div>
            </td>
            <td><span style="font-family:'Fredoka One',cursive;color:#aaa;font-size:0.82rem;">#${s.student_id}</span></td>
            <td>${progressCell}</td>
            <td><span style="font-family:'Fredoka One',cursive;">${s.lessons_done} / ${totalLessons}</span></td>
            <td>${statusBadge(s.status)}</td>
            <td>${secBadge}</td>
        `;
        tbody.appendChild(row);
    });
}

// ── Search & filter ──
function doSearch() {
    const q       = document.getElementById('searchInput').value.trim().toLowerCase();
    const status  = document.getElementById('statusFilter').value;
    const section = document.getElementById('sectionFilter').value;

    const filtered = students.filter(s => {
        const matchQ   = !q       || s.full_name.toLowerCase().includes(q) || String(s.student_id).includes(q);
        const matchSt  = !status  || s.status === status;
        const matchSec = !section || String(s.section_id) === section;
        return matchQ && matchSt && matchSec;
    });
    renderTable(filtered);
}

function resetFilters() {
    document.getElementById('searchInput').value   = '';
    document.getElementById('statusFilter').value  = '';
    document.getElementById('sectionFilter').value = '';
    renderTable(students);
}

// ── Section card toggle (collapsible) ──
function toggleCard(sec) {
    const body  = document.getElementById(`sc-body-${sec}`);
    const chev  = document.getElementById(`chev-${sec}`);
    const open  = body.classList.contains('open');
    body.classList.toggle('open', !open);
    chev.classList.toggle('open', !open);
}

// ── Build section card data ──
function buildSectionCards() {
    [1, 2].forEach(sec => {
        const group = students.filter(s => s.section_id == sec);
        const p     = sec === 1 ? 's1' : 's2';

        if (!group.length) {
            document.getElementById(`${p}-done`).textContent    = '0';
            document.getElementById(`${p}-inp`).textContent     = '0';
            document.getElementById(`${p}-ns`).textContent      = '0';
            document.getElementById(`${p}-lessons`).textContent = '—';
            document.getElementById(`${p}-avg`).textContent     = '—';
            return;
        }

        const doneCount = group.filter(s => s.status === 'done').length;
        const inpCount  = group.filter(s => s.status === 'in_progress').length;
        const nsCount   = group.filter(s => s.status === 'not_started').length;

        document.getElementById(`${p}-done`).textContent    = `${doneCount} / ${group.length}`;
        document.getElementById(`${p}-inp`).textContent     = `${inpCount} / ${group.length}`;
        document.getElementById(`${p}-ns`).textContent      = `${nsCount} / ${group.length}`;

        // Mini student list sorted by avg desc
        const sorted = [...group].sort((a, b) => (parseFloat(b.overall_avg) || 0) - (parseFloat(a.overall_avg) || 0));
        const list   = document.getElementById(`${p}-list`);
        list.innerHTML = '';

        sorted.forEach((s, i) => {
            const av    = avatarPalette[i % avatarPalette.length];
            const avg   = s.overall_avg !== null ? parseFloat(s.overall_avg) : null;
            const color = avg !== null ? pctColor(avg) : '#d0d0d0';
            const label = avg !== null ? avg + '%' : '—';

            // Dot color per status
            const dotColor = s.status === 'done' ? '#2da619' : s.status === 'in_progress' ? '#f59f00' : '#d0d0d0';
            const dotTitle = s.status === 'done' ? 'Done' : s.status === 'in_progress' ? 'In Progress' : 'Not Started';

            list.innerHTML += `
                <div class="sec-stu-item">
                    <div class="sec-stu-left">
                        <div class="mini-av" style="background:${av.bg};color:${av.color};">${getInitials(s.full_name)}</div>
                        <div>
                            <div class="sec-stu-name">
                                ${esc(s.full_name)}
                                <i class="fas fa-circle" title="${dotTitle}" style="color:${dotColor};font-size:0.36rem;vertical-align:middle;margin-left:3px;"></i>
                            </div>
                            <div class="sec-stu-sub">${s.lessons_done} / ${totalLessons} lessons</div>
                        </div>
                    </div>
                    <span class="sec-stu-score" style="color:${color};">${label}</span>
                </div>`;
        });
    });
}

// ── Init ──
renderTable(students);
buildSectionCards();

// ── Live search suggestions (from in-memory students array) ──
let suggestFocusIdx = -1;

function highlight(text, query) {
    if (!query) return esc(text);
    const idx = text.toLowerCase().indexOf(query.toLowerCase());
    if (idx === -1) return esc(text);
    return esc(text.substring(0, idx))
        + `<span class="suggest-match">${esc(text.substring(idx, idx + query.length))}</span>`
        + esc(text.substring(idx + query.length));
}

function liveSearch(val) {
    const q = val.trim();
    const box = document.getElementById('searchSuggestions');
    suggestFocusIdx = -1;

    // Also filter table in real-time as user types
    doSearch();

    if (q.length === 0) { hideSuggestions(); return; }

    const isNumeric = /^\d+$/.test(q);
    const matches = students.filter(s => {
        if (isNumeric) return String(s.student_id).includes(q);
        return s.full_name.toLowerCase().includes(q.toLowerCase());
    }).slice(0, 8);

    if (!matches.length) {
        box.innerHTML = `<div class="suggest-empty"><i class="fas fa-user-slash" style="margin-right:6px;"></i>No students found</div>`;
        box.classList.add('active');
        return;
    }

    const avatarColors = [
        { bg:'#e8f5e2', color:'#0d5407' },
        { bg:'#e7f5ff', color:'#1565C0' },
        { bg:'#fff3e0', color:'#E65100' },
        { bg:'#f3e5f5', color:'#6B21A8' },
        { bg:'#fce4ec', color:'#880E4F' },
    ];

    box.innerHTML = matches.map((s, i) => {
        const av = avatarColors[i % avatarColors.length];
        const nameHtml = isNumeric ? esc(s.full_name) : highlight(s.full_name, q);
        const idHtml   = isNumeric ? highlight(String(s.student_id), q) : esc(String(s.student_id));
        const secLabel = s.section_id == 1 ? 'Section 1' : s.section_id == 2 ? 'Section 2' : 'Unassigned';
        return `<div class="suggest-item" 
                    onmousedown="selectSuggestion(${JSON.stringify(s.full_name)})"
                    data-idx="${i}">
                    <div class="suggest-avatar" style="background:${av.bg};color:${av.color};">${getInitials(s.full_name)}</div>
                    <div class="suggest-info">
                        <div class="suggest-name">${nameHtml}</div>
                        <div class="suggest-meta">ID: ${idHtml} · ${secLabel}</div>
                    </div>
                </div>`;
    }).join('');

    box.classList.add('active');
}

function selectSuggestion(name) {
    document.getElementById('searchInput').value = name;
    hideSuggestions();
    doSearch();
}

function hideSuggestions() {
    const box = document.getElementById('searchSuggestions');
    box.classList.remove('active');
    suggestFocusIdx = -1;
}

// Keyboard navigation for suggestions
document.getElementById('searchInput').addEventListener('keydown', function(e) {
    const box   = document.getElementById('searchSuggestions');
    const items = box.querySelectorAll('.suggest-item');
    if (!items.length) return;
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        suggestFocusIdx = Math.min(suggestFocusIdx + 1, items.length - 1);
        items.forEach((el, i) => el.classList.toggle('focused', i === suggestFocusIdx));
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        suggestFocusIdx = Math.max(suggestFocusIdx - 1, 0);
        items.forEach((el, i) => el.classList.toggle('focused', i === suggestFocusIdx));
    } else if (e.key === 'Enter' && suggestFocusIdx >= 0) {
        items[suggestFocusIdx].dispatchEvent(new MouseEvent('mousedown'));
    } else if (e.key === 'Escape') {
        hideSuggestions();
    }
});

// Hide suggestions when clicking outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.search-group')) hideSuggestions();
});

// ── Sidebar mobile ──
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const isOpen = sidebar.classList.toggle('open');
    backdrop.style.display = isOpen ? 'block' : 'none';
}
document.addEventListener('click', function(e) {
    const sb = document.getElementById('sidebar');
    const tg = document.getElementById('mobileToggle');
    if (window.innerWidth <= 768 && !sb.contains(e.target) && !tg.contains(e.target)) {
        sb.classList.remove('open');
        document.getElementById('sidebarBackdrop').style.display = 'none';
    }
});
</script>
<!-- ══ STEP 1: CONFIRM RESET MODAL ══ -->
<div class="modal-overlay" id="resetConfirmModal">
    <div class="modal-box">
        <div class="modal-icon-warn"><i class="fas fa-triangle-exclamation"></i></div>
        <div class="modal-title">Reset All Student Data?</div>
        <div class="modal-body">
            Are you sure you want to delete <strong>all student information</strong>?
            This will permanently clear the following tables:
        </div>
        <div class="modal-table-list">
            <div><i class="fas fa-circle"></i> final_exam_result</div>
            <div><i class="fas fa-circle"></i> students</div>
            <div><i class="fas fa-circle"></i> students_badge_table</div>
            <div><i class="fas fa-circle"></i> student_activity_progress</div>
            <div><i class="fas fa-circle"></i> student_progress</div>
        </div>
        <div class="modal-body" style="margin-bottom:22px;">
            <strong>This action cannot be undone.</strong>
        </div>
        <div class="modal-actions">
            <button class="modal-btn-cancel" onclick="closeResetModal()">
                <i class="fas fa-xmark" style="margin-right:5px;"></i> No, Cancel
            </button>
            <button class="modal-btn-danger" onclick="proceedToLogin()">
                <i class="fas fa-shield-halved" style="margin-right:5px;"></i> Yes, Proceed
            </button>
        </div>
    </div>
</div>

<!-- ══ STEP 2: LOGIN VERIFY MODAL ══ -->
<div class="modal-overlay" id="resetLoginModal">
    <div class="modal-box">
        <div class="modal-icon-lock"><i class="fas fa-lock"></i></div>
        <div class="modal-title">Confirm Your Identity</div>
        <div class="modal-body" style="margin-bottom:16px;">
            For security, please enter your password to authorize this action.
        </div>
        <div class="modal-login-wrap">
            <label class="modal-login-label" for="confirmPassInput">
                <i class="fas fa-key" style="margin-right:5px;color:#6d28d9;"></i> Password
            </label>
            <div class="modal-login-input-wrap">
                <input type="password" id="confirmPassInput" class="modal-login-input"
                       placeholder="Enter your password"
                       onkeydown="if(event.key==='Enter') submitVerify()">
                <button type="button" class="modal-toggle-pass" onclick="toggleConfirmPass()" tabindex="-1">
                    <i class="fas fa-eye" id="confirmPassEye"></i>
                </button>
            </div>
            <div class="modal-login-error" id="verifyError"></div>
        </div>
        <div class="modal-actions">
            <button class="modal-btn-cancel" onclick="closeLoginModal()">
                <i class="fas fa-xmark" style="margin-right:5px;"></i> Cancel
            </button>
            <button class="modal-btn-danger" id="verifyBtn" onclick="submitVerify()">
                <i class="fas fa-trash-can" style="margin-right:5px;"></i> Delete All
            </button>
        </div>
    </div>
</div>

<!-- ══ STEP 3: SUCCESS MODAL ══ -->
<div class="modal-overlay" id="resetSuccessModal">
    <div class="modal-box">
        <div class="modal-icon-ok"><i class="fas fa-circle-check"></i></div>
        <div class="modal-title">Successfully Truncated!</div>
        <div class="modal-body">
            All student data has been cleared from the database.<br>
            The system is now ready for a new school year. 🎉
        </div>
        <div class="modal-actions" style="justify-content:center;">
            <button class="modal-btn-ok" onclick="reloadPage()">
                <i class="fas fa-check" style="margin-right:6px;"></i> Done
            </button>
        </div>
    </div>
</div>

<script>
/* ══ MODAL CONTROLS ══ */
function openResetModal() {
    document.getElementById('resetConfirmModal').classList.add('active');
}
function closeResetModal() {
    document.getElementById('resetConfirmModal').classList.remove('active');
}
function proceedToLogin() {
    document.getElementById('resetConfirmModal').classList.remove('active');
    // Small delay for smooth transition
    setTimeout(() => {
        document.getElementById('resetLoginModal').classList.add('active');
        document.getElementById('confirmPassInput').value = '';
        document.getElementById('verifyError').classList.remove('show');
        document.getElementById('confirmPassInput').classList.remove('error-input');
        setTimeout(() => document.getElementById('confirmPassInput').focus(), 150);
    }, 180);
}
function closeLoginModal() {
    document.getElementById('resetLoginModal').classList.remove('active');
    document.getElementById('confirmPassInput').value = '';
    document.getElementById('verifyError').classList.remove('show');
    document.getElementById('confirmPassInput').classList.remove('error-input');
}
function toggleConfirmPass() {
    const inp  = document.getElementById('confirmPassInput');
    const icon = document.getElementById('confirmPassEye');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        inp.type = 'password';
        icon.className = 'fas fa-eye';
    }
}
function reloadPage() {
    window.location.href = window.location.pathname;
}

/* ══ AJAX VERIFY + TRUNCATE ══ */
async function submitVerify() {
    const passInput = document.getElementById('confirmPassInput');
    const errDiv    = document.getElementById('verifyError');
    const btn       = document.getElementById('verifyBtn');
    const pass      = passInput.value;

    errDiv.classList.remove('show');
    passInput.classList.remove('error-input');

    if (!pass) {
        errDiv.textContent = 'Please enter your password.';
        errDiv.classList.add('show');
        passInput.classList.add('error-input');
        passInput.focus();
        return;
    }

    // Show loading state
    btn.disabled = true;
    btn.innerHTML = '<span class="modal-spinner"></span> Verifying...';

    try {
        const formData = new FormData();
        formData.append('action', 'verify_and_reset');
        formData.append('confirm_password', pass);

        const res  = await fetch(window.location.href, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData,
        });
        const data = await res.json();

        if (data.success) {
            // Close login modal → open success modal
            document.getElementById('resetLoginModal').classList.remove('active');
            setTimeout(() => {
                document.getElementById('resetSuccessModal').classList.add('active');
            }, 200);
        } else {
            // Show error inside modal
            errDiv.textContent = data.message || 'An error occurred.';
            errDiv.classList.add('show');
            passInput.classList.add('error-input');
            passInput.value = '';
            passInput.focus();
        }
    } catch (err) {
        errDiv.textContent = 'Network error. Please try again.';
        errDiv.classList.add('show');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-trash-can" style="margin-right:5px;"></i> Delete All';
    }
}

/* Close modals on overlay click */
document.getElementById('resetConfirmModal').addEventListener('click', function(e) {
    if (e.target === this) closeResetModal();
});
document.getElementById('resetLoginModal').addEventListener('click', function(e) {
    if (e.target === this) closeLoginModal();
});
</script>

</body>
</html>